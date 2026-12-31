<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two-step verification: turning it on, signing in with a code, recovery codes, turning it off.
 */
class TwoStepTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-test-password';

    private function user(): User
    {
        return User::factory()->create(['email' => 'lawyer@firm.test', 'password' => self::PASSWORD]);
    }

    /** Turns two-step verification on and gives back the key and the recovery codes. */
    private function turnOn(User $user): array
    {
        $secret = str_replace(' ', '', $this->actingAs($user)->postJson('/account/2fa/start')->assertOk()->json('secret'));
        $codes = $this->postJson('/account/2fa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk()->json('codes');
        $this->post('/logout');

        return [$secret, $codes];
    }

    public function test_a_code_matches_its_own_half_minute_and_the_ones_beside_it(): void
    {
        // The key and codes published with the standard (RFC 6238), so any authenticator app agrees.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));

        $now = 1111111109;
        $step = Totp::step($now);
        $this->assertSame($step, Totp::match($secret, '081 804', null, $now));
        $this->assertSame($step - 1, Totp::match($secret, Totp::code($secret, $step - 1), null, $now));
        $this->assertSame($step + 1, Totp::match($secret, Totp::code($secret, $step + 1), null, $now));
        $this->assertNull(Totp::match($secret, Totp::code($secret, $step - 2), null, $now));
        $this->assertNull(Totp::match($secret, 'abcdef', null, $now));
        // A code that was used already is refused, so one seen over a shoulder cannot be used again.
        $this->assertNull(Totp::match($secret, '081804', $step, $now));

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::secret());
        $codes = Totp::recoveryCodes();
        $this->assertCount(8, array_unique($codes));
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $codes[0]);
        $this->assertStringStartsWith('otpauth://totp/', Totp::uri($secret, 'lawyer@firm.test', 'Sample & Partners'));
    }

    public function test_it_is_turned_on_only_with_a_right_code(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/account/2fa/confirm', ['code' => '123456'])->assertStatus(422);
        $start = $this->postJson('/account/2fa/start')->assertOk()->json();
        $secret = str_replace(' ', '', $start['secret']);
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $wrong = Totp::code($secret, Totp::step() + 50);
        $this->postJson('/account/2fa/confirm', ['code' => $wrong])->assertStatus(422)->assertJsonPath('errors.code.0', 'That code is not right. Enter the 6 digits the app shows now.');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->postJson('/account/2fa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk()->assertJsonCount(8, 'codes');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->postJson('/account/2fa/start')->assertStatus(409);

        // The key is kept encrypted, never as it is.
        $this->assertDatabaseMissing('users', ['two_factor_secret' => $secret]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Turned on two-step verification']);
        $this->get('/')->assertSee('"twofa":true', false)->assertDontSee($secret);
    }

    public function test_sign_in_asks_for_the_code_and_refuses_a_wrong_or_used_one(): void
    {
        $user = $this->user();
        [$secret] = $this->turnOn($user);
        $this->assertGuest();

        // Nobody is half-way through signing in yet.
        $this->get('/login/code')->assertRedirect('/login');

        $this->post('/login', ['email' => 'lawyer@firm.test', 'password' => self::PASSWORD])->assertRedirect('/login/code');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');
        $this->get('/login/code')->assertOk()->assertSee('Enter your code');

        $this->post('/login/code', ['code' => ''])->assertSessionHasErrors('code');
        $this->post('/login/code', ['code' => Totp::code($secret, Totp::step() + 50)])->assertSessionHasErrors('code');
        // The code that turned it on was used, so it does not also sign in.
        $this->post('/login/code', ['code' => Totp::code($secret, Totp::step())])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/login/code', ['code' => Totp::code($secret, Totp::step() + 1)])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Signed in', 'detail' => 'This device. With a code from the app']);
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = $this->user();
        [, $codes] = $this->turnOn($user);

        $this->post('/login', ['email' => 'lawyer@firm.test', 'password' => self::PASSWORD]);
        $this->post('/login/code', ['code' => strtolower(str_replace('-', ' ', $codes[2]))])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_codes);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Signed in', 'detail' => 'This device. With a recovery code, 7 left']);
        $this->post('/logout');

        $this->post('/login', ['email' => 'lawyer@firm.test', 'password' => self::PASSWORD]);
        $this->post('/login/code', ['code' => $codes[2]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_too_many_wrong_codes_pause_the_sign_in(): void
    {
        $user = $this->user();
        [$secret] = $this->turnOn($user);
        $this->post('/login', ['email' => 'lawyer@firm.test', 'password' => self::PASSWORD]);

        foreach (range(1, config('firm.login_attempts')) as $try) {
            $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        // Even the right code is refused now, and the half-finished sign-in is dropped.
        $this->post('/login/code', ['code' => Totp::code($secret, Totp::step() + 1)])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->get('/login/code')->assertRedirect('/login');
        $this->assertDatabaseHas('activity_logs', ['action' => 'Sign-in paused', 'detail' => config('firm.login_attempts').' wrong codes']);
    }

    public function test_codes_are_shown_and_renewed_only_with_the_password(): void
    {
        $user = $this->user();
        [, $codes] = $this->turnOn($user);

        $this->actingAs($user)->postJson('/account/2fa/codes', ['password' => 'wrong'])->assertStatus(422)->assertJsonPath('errors.password.0', 'That password is not right.');
        $this->postJson('/account/2fa/codes', ['password' => self::PASSWORD])->assertOk()->assertJsonPath('codes', $codes);

        $new = $this->postJson('/account/2fa/codes', ['password' => self::PASSWORD, 'new' => true])->assertOk()->json('codes');
        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($codes, $new));
        $this->assertSame($new, $user->fresh()->two_factor_codes);
    }

    public function test_it_is_turned_off_by_the_person_or_by_an_admin(): void
    {
        $user = $this->user();
        $this->turnOn($user);

        $this->actingAs($user)->postJson('/account/2fa/off', ['password' => 'wrong'])->assertStatus(422);
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->postJson('/account/2fa/off', ['password' => self::PASSWORD])->assertOk();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->post('/logout');
        $this->post('/login', ['email' => 'lawyer@firm.test', 'password' => self::PASSWORD])->assertRedirect('/');
        $this->post('/logout');

        // A lost phone: an admin turns it off for the person.
        $this->turnOn($user->fresh());
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->putJson('/people/'.$user->id, ['twofa_off' => true])->assertOk()->assertJsonPath('twofa', false);
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Changed a person', 'detail' => $user->name.': two-step verification turned off']);
    }
}

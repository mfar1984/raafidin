<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email' => 'lawyer@firm.test', 'password' => 'a-long-test-password']);
    }

    public function test_a_visitor_is_sent_to_the_sign_in_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/ping')->assertRedirect('/login');
    }

    public function test_the_sign_in_page_shows_the_form_without_forgot_password(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in')
            ->assertSee('Keep me signed in on this device')
            ->assertDontSee('Forgot')
            ->assertDontSee('Enter your code');
    }

    public function test_empty_fields_are_explained(): void
    {
        $this->post('/login', [])->assertSessionHasErrors([
            'email' => 'Enter your email address.',
            'password' => 'Enter your password.',
        ]);

        $this->post('/login', ['email' => 'not-an-email', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => 'Enter an email address like name@firm.com.']);
    }

    public function test_the_right_password_signs_in_and_is_logged(): void
    {
        $user = $this->user();

        $this->post('/login', ['email' => 'Lawyer@Firm.test', 'password' => 'a-long-test-password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Signed in', 'detail' => 'This device']);

        $this->get('/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('data-user="lawyer@firm.test"', false)
            ->assertSee('id="logout-form"', false);
    }

    public function test_keep_me_signed_in_sets_the_remember_cookie(): void
    {
        $user = $this->user();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'a-long-test-password', 'remember' => '1']);

        $response->assertRedirect('/');
        $this->assertNotNull($user->fresh()->remember_token);
        $this->assertDatabaseHas('activity_logs', ['action' => 'Signed in', 'detail' => 'This device, kept signed in']);
    }

    public function test_a_wrong_password_says_how_many_attempts_are_left(): void
    {
        $user = $this->user();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['login' => 'The email address or password is not right. You have 4 attempts left before sign-in is paused for 15 minutes.']);

        $this->assertGuest();
    }

    public function test_an_unknown_email_gets_the_same_message_as_a_wrong_password(): void
    {
        $this->post('/login', ['email' => 'nobody@firm.test', 'password' => 'whatever'])
            ->assertSessionHasErrors(['login' => 'The email address or password is not right. You have 4 attempts left before sign-in is paused for 15 minutes.']);
    }

    public function test_five_wrong_passwords_pause_sign_in_even_for_the_right_one(): void
    {
        $user = $this->user();

        foreach ([4, 3, 2, 1] as $left) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['login' => 'The email address or password is not right. You have '.$left.' '.($left === 1 ? 'attempt' : 'attempts').' left before sign-in is paused for 15 minutes.']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['login' => 'Too many attempts. Sign-in is paused. Try again in 15 minutes.']);

        $this->post('/login', ['email' => $user->email, 'password' => 'a-long-test-password'])
            ->assertSessionHasErrors(['login' => 'Too many attempts. Sign-in is paused. Try again in 15 minutes.']);

        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['who' => 'Unknown', 'action' => 'Sign-in paused']);

        $this->travel(16)->minutes();

        $this->post('/login', ['email' => $user->email, 'password' => 'a-long-test-password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_signing_out_ends_the_session_and_says_so(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/logout')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'You have signed out.');

        $this->assertGuest();
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Signed out', 'detail' => 'This device']);
    }

    public function test_an_idle_sign_out_gives_the_reason(): void
    {
        $this->actingAs($this->user())->post('/logout', ['reason' => 'idle'])
            ->assertSessionHas('status', 'You were signed out after 30 minutes without activity.');

        $this->assertDatabaseHas('activity_logs', ['action' => 'Signed out', 'detail' => 'Idle for 30 minutes']);
    }

    public function test_signing_out_everywhere_ends_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->user();
        $user->setRememberToken('old-token');
        $user->save();
        DB::table('sessions')->insert(['id' => 'another-browser', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->post('/logout', ['reason' => 'everywhere'])
            ->assertSessionHas('status', 'You are signed out on every device.');

        $this->assertDatabaseMissing('sessions', ['id' => 'another-browser']);
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }

    public function test_someone_signed_in_does_not_see_the_sign_in_page(): void
    {
        $this->actingAs($this->user())->get('/login')->assertRedirect('/');
    }

    public function test_the_activity_log_keeps_the_time(): void
    {
        $this->actingAs($this->user())->post('/logout');

        $this->assertNotNull(ActivityLog::first()->created_at);
    }
}

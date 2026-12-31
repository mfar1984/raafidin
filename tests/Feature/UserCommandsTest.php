<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_create_adds_someone_who_can_sign_in(): void
    {
        $this->artisan('user:create', ['email' => 'New@Firm.test', '--name' => 'New Lawyer'])
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-test-password')
            ->expectsQuestion('Type it again', 'a-long-test-password')
            ->assertSuccessful();

        $user = User::where('email', 'new@firm.test')->firstOrFail();
        $this->assertSame('New Lawyer', $user->name);
        $this->assertTrue(Hash::check('a-long-test-password', $user->password));
    }

    public function test_user_create_refuses_a_short_password_and_a_mismatch(): void
    {
        $this->artisan('user:create', ['email' => 'a@firm.test'])
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->assertFailed();

        $this->artisan('user:create', ['email' => 'a@firm.test'])
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-test-password')
            ->expectsQuestion('Type it again', 'a-different-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_create_refuses_an_email_already_in_use(): void
    {
        User::factory()->create(['email' => 'taken@firm.test']);

        $this->artisan('user:create', ['email' => 'taken@firm.test'])->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_password_sets_a_new_password(): void
    {
        $user = User::factory()->create(['email' => 'lawyer@firm.test', 'password' => 'the-old-test-password']);

        $this->artisan('user:password', ['email' => 'lawyer@firm.test'])
            ->expectsQuestion('New password (at least 12 characters)', 'the-new-test-password')
            ->expectsQuestion('Type it again', 'the-new-test-password')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('the-new-test-password', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Password changed']);

        $this->artisan('user:password', ['email' => 'nobody@firm.test'])->assertFailed();
    }
}

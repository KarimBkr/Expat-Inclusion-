<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_admin_with_an_unknown_password_and_sends_the_reset_email(): void
    {
        Notification::fake();

        $this->artisan('admin:create', ['email' => 'Claire@Exemple.com', 'name' => 'Claire Martin'])
            ->expectsOutputToContain('created')
            ->assertSuccessful();

        $admin = User::where('email', 'claire@exemple.com')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('Claire Martin', $admin->name);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::isHashed($admin->password));
        foreach (['', 'password', 'admin', 'Claire Martin'] as $guess) {
            $this->assertFalse(Hash::check($guess, $admin->password));
        }
        Notification::assertSentTo($admin, ResetPasswordNotification::class);
    }

    public function test_promotes_an_existing_user_without_touching_her_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'nadia@exemple.com', 'name' => 'Nadia', 'role' => 'parent', 'password' => 'Secret-123!']);

        $this->artisan('admin:create', ['email' => 'nadia@exemple.com', 'name' => 'Autre nom'])->assertSuccessful();

        $user->refresh();
        $this->assertSame('admin', $user->role);
        $this->assertSame('Nadia', $user->name);
        $this->assertTrue(Hash::check('Secret-123!', $user->password));
        $this->assertSame(1, User::where('email', 'nadia@exemple.com')->count());
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_running_twice_keeps_a_single_admin(): void
    {
        Notification::fake();

        $this->artisan('admin:create', ['email' => 'claire@exemple.com', 'name' => 'Claire'])->assertSuccessful();
        $hash = User::where('email', 'claire@exemple.com')->value('password');
        // Second run within a minute: the reset broker throttles, the first email still stands.
        $this->artisan('admin:create', ['email' => 'claire@exemple.com', 'name' => 'Claire'])
            ->expectsOutputToContain('already sent')
            ->assertSuccessful();

        $this->assertSame(1, User::where('email', 'claire@exemple.com')->count());
        $this->assertSame($hash, User::where('email', 'claire@exemple.com')->value('password'));
        $this->assertSame('admin', User::where('email', 'claire@exemple.com')->value('role'));
    }

    public function test_rejects_an_invalid_email(): void
    {
        Notification::fake();

        $this->artisan('admin:create', ['email' => 'not-an-email', 'name' => 'X'])->assertFailed();

        $this->assertSame(0, User::count());
        Notification::assertNothingSent();
    }
}

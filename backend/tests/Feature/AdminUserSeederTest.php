<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        putenv('ADMIN_SEED_PASSWORD');
        unset($_ENV['ADMIN_SEED_PASSWORD'], $_SERVER['ADMIN_SEED_PASSWORD']);
        parent::tearDown();
    }

    private function seedAs(string $env, ?string $password): void
    {
        $this->app['env'] = $env;
        if ($password !== null) {
            putenv("ADMIN_SEED_PASSWORD=$password");
            $_ENV['ADMIN_SEED_PASSWORD'] = $_SERVER['ADMIN_SEED_PASSWORD'] = $password;
        }
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
    }

    public function test_production_seeding_creates_no_user(): void
    {
        $this->seedAs('production', 'some-local-password');

        $this->assertSame(0, User::count());
    }

    public function test_local_seeding_uses_the_password_from_the_environment(): void
    {
        $this->seedAs('local', 'local-only-pass-42');

        $admin = User::where('email', 'admin@expat-inclusion.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('local-only-pass-42', $admin->password));
    }

    public function test_local_seeding_without_password_creates_no_admin(): void
    {
        $this->app['env'] = 'local';
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(0, User::count());
    }
}

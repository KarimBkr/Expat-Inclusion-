<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Protection de l'espace admin : la liste des routes est lue dans le routeur
 * (une route admin ajoutée plus tard est couverte d'office), et les rôles
 * non admin s'authentifient avec un vrai jeton Sanctum (en-tête Bearer).
 */
class AdminRoutesProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{0: string, 1: string}> [méthode, url] de chaque route sous api/admin */
    private function adminRoutes(): array
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/admin/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = [$method, '/'.preg_replace('/\{[^}]+\}/', '999', $route->uri())];
            }
        }

        return $routes;
    }

    public function test_chaque_route_admin_refuse_invite_parent_et_aesh(): void
    {
        $routes = $this->adminRoutes();
        $this->assertGreaterThanOrEqual(20, count($routes), 'Routes admin introuvables.');

        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertStatus(401);
        }

        foreach (['parent', 'aesh'] as $role) {
            $token = User::factory()->create(['role' => $role])->createToken('test')->plainTextToken;
            foreach ($routes as [$method, $url]) {
                $this->app['auth']->forgetGuards();
                $this->withToken($token)->json($method, $url)
                    ->assertStatus(403, "{$method} {$url} doit répondre 403 au rôle {$role}.");
            }
        }
    }

    public function test_un_jeton_admin_passe_le_controle_d_acces(): void
    {
        $token = User::factory()->create(['role' => 'admin'])->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/admin/users')->assertOk();
    }

    public function test_les_mots_de_passe_sont_stockes_haches(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Camille Bernard',
            'email' => 'camille@example.test',
            'password' => 'Inscription-Valide1',
            'password_confirmation' => 'Inscription-Valide1',
            'role' => 'parent',
        ])->assertCreated();

        $stored = User::where('email', 'camille@example.test')->value('password');
        $this->assertNotSame('Inscription-Valide1', $stored);
        $this->assertContains(Hash::info($stored)['algoName'], ['bcrypt', 'argon2i', 'argon2id']);
        $this->assertTrue(Hash::check('Inscription-Valide1', $stored));

        $admin = User::factory()->create(['role' => 'admin', 'password' => 'Admin-Secret1']);
        $this->assertContains(Hash::info($admin->getRawOriginal('password'))['algoName'], ['bcrypt', 'argon2i', 'argon2id']);
    }

    public function test_la_connexion_admin_est_limitee_meme_avec_le_bon_mot_de_passe(): void
    {
        User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test', 'password' => 'Admin-Secret1']);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'admin@example.test', 'password' => 'Mauvais-Mot1'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'admin@example.test', 'password' => 'Admin-Secret1'])
            ->assertStatus(429);
    }
}

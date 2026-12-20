<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ProductionModeTest extends TestCase
{
    /** Loads a config file as it would be read with the given environment variables. */
    private function configWith(string $file, array $vars): array
    {
        $saved = [];
        foreach ($vars as $k => $v) {
            $saved[$k] = [$_SERVER[$k] ?? null, $_ENV[$k] ?? null, getenv($k)];
            $_SERVER[$k] = $_ENV[$k] = $v;
            putenv("$k=$v");
        }
        try {
            return require config_path($file);
        } finally {
            foreach ($saved as $k => [$server, $env, $put]) {
                if ($server === null) { unset($_SERVER[$k]); } else { $_SERVER[$k] = $server; }
                if ($env === null) { unset($_ENV[$k]); } else { $_ENV[$k] = $env; }
                putenv($put === false ? $k : "$k=$put");
            }
        }
    }

    private function actAsProduction(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => $this->configWith('app.php', ['APP_ENV' => 'production', 'APP_DEBUG' => 'true'])['debug']]);
    }

    public function test_le_mode_debug_est_coupe_en_production_meme_si_app_debug_vaut_true(): void
    {
        $this->assertFalse($this->configWith('app.php', ['APP_ENV' => 'production', 'APP_DEBUG' => 'true'])['debug']);
        $this->assertTrue($this->configWith('app.php', ['APP_ENV' => 'local', 'APP_DEBUG' => 'true'])['debug']);
    }

    public function test_une_exception_en_production_renvoie_un_json_generique_sans_trace(): void
    {
        $this->actAsProduction();
        Route::get('/api/_boom', fn () => throw new RuntimeException('secret detail /var/www/app'));

        $response = $this->getJson('/api/_boom');

        $response->assertStatus(500)->assertExactJson(['message' => 'Server Error']);
        $this->assertStringNotContainsString('secret detail', $response->getContent());
        $this->assertStringNotContainsString('trace', $response->getContent());
    }

    public function test_le_cookie_de_session_est_securise_par_defaut_en_production(): void
    {
        $this->assertTrue($this->configWith('session.php', ['APP_ENV' => 'production'])['secure']);
        $this->assertFalse($this->configWith('session.php', ['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'false'])['secure']);
        $this->assertFalse($this->configWith('session.php', ['APP_ENV' => 'local'])['secure']);
    }

    public function test_les_urls_generees_sont_en_https_en_production(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', url('/api/aesh'));
    }

    public function test_l_api_envoie_les_en_tetes_de_securite_et_hsts_en_production(): void
    {
        $this->getJson('/api/aesh')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->actAsProduction();
        $this->getJson('/api/aesh')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}

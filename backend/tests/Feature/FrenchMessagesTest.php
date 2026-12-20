<?php

namespace Tests\Feature;

use App\Jobs\SendContactEmail;
use App\Mail\ContactReceived;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FrenchMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('fr');
    }

    public function test_lien_de_reinitialisation_expire_en_francais(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => 'jeton-invalide',
            'password' => 'nouveau123',
            'password_confirmation' => 'nouveau123',
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Ce lien de réinitialisation est invalide'));
    }

    public function test_mot_de_passe_sans_chiffre_explique_en_francais(): void
    {
        $this->postJson('/api/reset-password', [
            'email' => 'a@exemple.com',
            'token' => 'x',
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
        ])->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Le champ mot de passe doit contenir au moins un chiffre.');
    }

    public function test_trop_de_tentatives_en_francais(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'x@exemple.com', 'password' => 'faux12345']);
        }

        $this->postJson('/api/login', ['email' => 'x@exemple.com', 'password' => 'faux12345'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Trop de tentatives. Veuillez réessayer dans quelques minutes.');
    }

    public function test_message_de_contact_envoye_a_la_boite_configuree(): void
    {
        Mail::fake();
        config(['mail.contact_recipient' => 'cliente@exemple.com', 'mail.from.address' => 'noreply@exemple.com']);

        (new SendContactEmail(['name' => 'A', 'email' => 'a@exemple.com', 'role' => 'parent', 'subject' => 'S', 'message' => 'M']))->handle();

        Mail::assertSent(ContactReceived::class, fn ($mail) => $mail->hasTo('cliente@exemple.com'));
    }
}

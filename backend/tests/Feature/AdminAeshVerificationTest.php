<?php

namespace Tests\Feature;

use App\Models\AeshDocument;
use App\Models\AeshProfile;
use App\Models\User;
use App\Notifications\InterviewInvitationNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAeshVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AeshProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create(['role' => 'admin']);

        $aesh = User::factory()->create(['role' => 'aesh', 'name' => 'Samira AESH']);
        $this->profile = AeshProfile::create([
            'user_id'             => $aesh->id,
            'verification_status' => AeshProfile::STATUS_PENDING,
            'bio'                 => 'AESH expatriée, 10 ans d\'expérience.',
        ]);
    }

    public function test_admin_peut_lister_les_profils_en_attente(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/aesh-profiles?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.verification_status', 'pending');
    }

    public function test_admin_peut_approuver_un_profil(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved');
    }

    public function test_admin_peut_rejeter_un_profil(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/reject", [
                'rejection_reason' => 'Documents incomplets.',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected');
    }

    public function test_admin_peut_retirer_un_profil_publie_en_le_rejetant(): void
    {
        $this->profile->update(['verification_status' => 'published', 'published_at' => now()]);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/reject", [
                'rejection_reason' => 'Signalement vérifié.',
            ])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected');

        $this->assertNull($this->profile->fresh()->published_at);
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/reject", [
                'rejection_reason' => 'Encore.',
            ])
            ->assertStatus(422);
    }

    public function test_admin_peut_publier_un_profil_approuve(): void
    {
        $this->profile->update(['verification_status' => AeshProfile::STATUS_APPROVED]);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'published');
    }

    public function test_admin_peut_ajouter_une_note_interne(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/notes", [
                'body' => 'Vérifier le diplôme lors du prochain échange.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.body', 'Vérifier le diplôme lors du prochain échange.');
    }

    public function test_parent_ne_peut_pas_verifier_les_profils_aesh(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($parent)
            ->getJson('/api/admin/aesh-profiles')
            ->assertStatus(403);
    }

    public function test_publication_echoue_si_profil_non_approuve(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/publish")
            ->assertStatus(422);
    }

    /**
     * La vérification par entretien est orthogonale au statut de candidature :
     * accordable même sur un profil encore `pending`, sans dépendre d'une
     * approbation ou d'une publication préalable.
     */
    public function test_admin_peut_accorder_la_verification_par_entretien(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-verify")
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.interview_verified_at', fn ($value) => $value !== null);

        $this->assertNotNull($this->profile->fresh()->interview_verified_at);
    }

    public function test_admin_peut_retirer_la_verification_par_entretien(): void
    {
        $this->profile->update(['interview_verified_at' => now()]);

        $this->actingAs($this->admin)
            ->deleteJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-verify")
            ->assertOk()
            ->assertJsonPath('data.interview_verified_at', null);

        $this->assertNull($this->profile->fresh()->interview_verified_at);
    }

    public function test_parent_ne_peut_pas_accorder_la_verification_par_entretien(): void
    {
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($parent)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-verify")
            ->assertStatus(403);
    }

    public function test_admin_envoie_une_invitation_a_entretien(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'https://teams.microsoft.com/l/meetup-join/abc123',
                'message'      => 'Merci de préparer un exemple concret d’accompagnement TSA.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.body', fn ($body) => str_contains($body, 'teams.microsoft.com'));

        Notification::assertSentTo(
            $this->profile->user,
            InterviewInvitationNotification::class,
        );
    }

    public function test_invitation_echoue_sans_lien_valide(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'pas-une-url',
            ])
            ->assertStatus(422);

        Notification::assertNothingSent();
    }

    public function test_invitation_laisse_une_trace_dans_les_notes_internes(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'https://meet.google.com/abc-defg-hij',
            ]);

        $this->actingAs($this->admin)
            ->getJson("/api/admin/aesh-profiles/{$this->profile->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.admin_notes');
    }

    /**
     * Le lien de planification (page de réservation Google Calendar,
     * Microsoft Bookings…) est mémorisé sur le compte admin après le premier
     * envoi : il n'a plus besoin d'être recopié à chaque invitation — seul
     * un lien réellement différent remplace le précédent.
     */
    public function test_le_lien_de_planification_est_memorise_apres_le_premier_envoi(): void
    {
        Notification::fake();
        $this->assertNull($this->admin->scheduling_link);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'https://calendar.app.google/reservation-admin',
            ])
            ->assertStatus(201);

        $this->assertSame(
            'https://calendar.app.google/reservation-admin',
            $this->admin->fresh()->scheduling_link,
        );
    }

    public function test_un_nouveau_lien_remplace_le_lien_memorise(): void
    {
        Notification::fake();
        $this->admin->update(['scheduling_link' => 'https://ancien-lien.test']);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'https://nouveau-lien.test',
            ])
            ->assertStatus(201);

        $this->assertSame('https://nouveau-lien.test', $this->admin->fresh()->scheduling_link);
    }

    public function test_parent_ne_peut_pas_envoyer_d_invitation_a_entretien(): void
    {
        Notification::fake();
        $parent = User::factory()->create(['role' => 'parent']);

        $this->actingAs($parent)
            ->postJson("/api/admin/aesh-profiles/{$this->profile->id}/interview-invitation", [
                'meeting_link' => 'https://meet.google.com/abc-defg-hij',
            ])
            ->assertStatus(403);

        Notification::assertNothingSent();
    }

    public function test_admin_voit_et_telecharge_les_documents_du_profil(): void
    {
        Storage::fake('local');
        $this->actingAs($this->profile->user)->postJson('/api/aesh/documents', [
            'type' => 'cv',
            'file' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertStatus(201);
        $document = AeshDocument::firstOrFail();

        $this->actingAs($this->admin)
            ->getJson("/api/admin/aesh-profiles/{$this->profile->id}")
            ->assertOk()
            ->assertJsonPath('data.documents.0.type', 'cv')
            ->assertJsonPath('data.documents.0.original_name', 'cv.pdf');

        $this->actingAs($this->admin)
            ->get("/api/admin/aesh-documents/{$document->id}/download")
            ->assertOk()
            ->assertDownload('cv.pdf');
    }

    public function test_parent_ne_peut_pas_telecharger_un_document_aesh(): void
    {
        Storage::fake('local');
        $document = AeshDocument::create([
            'aesh_profile_id' => $this->profile->id,
            'type'            => 'cv',
            'original_name'   => 'cv.pdf',
            'path'            => 'aesh-documents/cv.pdf',
            'size'            => 10,
            'status'          => 'pending',
        ]);
        $parent = User::factory()->create(['role' => 'parent']);

        $this->getJson("/api/admin/aesh-documents/{$document->id}/download")
            ->assertStatus(401);
        $this->actingAs($parent)
            ->getJson("/api/admin/aesh-documents/{$document->id}/download")
            ->assertStatus(403);
    }
}

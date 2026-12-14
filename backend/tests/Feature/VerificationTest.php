<?php

namespace Tests\Feature;

use App\Models\UserNotification;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function submit(string $name = 'cert.pdf', int $kb = 100)
    {
        return $this->post('/api/verification', [
            'documents' => [[
                'document_type' => 'certificate',
                'file' => UploadedFile::fake()->create($name, $kb, 'application/pdf'),
            ]],
        ], ['Accept' => 'application/json']);
    }

    public function test_full_review_cycle_with_one_resubmission(): void
    {
        $admin = $this->makeUser('admin');
        $trainer = $this->makeTrainer(false);
        Sanctum::actingAs($trainer);

        // File rules: type and 10MB.
        $this->submit('cert.exe')->assertStatus(422);
        $this->submit('cert.pdf', 10241)->assertStatus(422);

        $first = $this->submit()->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.request_id');
        $this->assertSame('pending', $trainer->trainer->fresh()->certification_status);
        $this->assertTrue(UserNotification::where('user_id', $admin->id)->exists());

        // Cannot submit again while pending; cannot publish slots yet.
        $this->submit()->assertStatus(409);
        $this->postJson('/api/slots', [])->assertForbidden();

        // Document is private: other trainers cannot download it.
        $docId = VerificationRequest::find($first)->documents()->first()->document_id;
        Sanctum::actingAs($this->makeTrainer());
        $this->get("/api/verification-documents/{$docId}", ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->get("/api/verification-documents/{$docId}")->assertOk();
        $this->postJson("/api/admin/verifications/{$first}/reject", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/admin/verifications/{$first}/reject", ['reason' => 'Certificate is blurry'])->assertOk();
        $this->postJson("/api/admin/verifications/{$first}/approve")->assertStatus(409);

        Sanctum::actingAs($trainer);
        $this->getJson('/api/verification')->assertOk();
        $second = $this->submit()->assertCreated()->json('data.request_id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/verifications/{$second}/reject", ['reason' => 'Still not readable'])->assertOk();

        // Only one re-upload is allowed.
        Sanctum::actingAs($trainer);
        $this->submit()->assertStatus(409);
        $this->assertSame('rejected', $trainer->trainer->fresh()->certification_status);
    }

    public function test_approval_gives_verified_badge_and_listing(): void
    {
        $admin = $this->makeUser('admin');
        $trainer = $this->makeTrainer(false);

        $this->getJson('/api/trainers')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($trainer);
        $id = $this->submit('cert.png')->assertCreated()->json('data.request_id');

        Sanctum::actingAs($trainer);
        $this->getJson('/api/admin/verifications')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/verifications')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/admin/verifications/{$id}/approve")->assertOk();

        $this->assertSame('approved', $trainer->trainer->fresh()->certification_status);
        $this->getJson('/api/trainers')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.verified', true);
    }
}

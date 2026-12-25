<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /** A real 1x1 PNG, because fake()->image() needs the GD extension. The size in its header can be changed. */
    private function picture(int $side = 1): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent('me.png', substr_replace($png, pack('NN', $side, $side), 16, 8));
    }

    public function test_every_role_can_add_change_and_remove_a_photo(): void
    {
        foreach (['athlete', 'trainer', 'nutritionist', 'gym_owner', 'admin'] as $role) {
            $user = $this->makeUser($role);
            Sanctum::actingAs($user);
            $this->getJson('/api/me')->assertJsonPath('user.photo_url', null);

            $url = $this->postJson('/api/me/photo', ['image' => $this->picture()])->assertOk()->json('user.photo_url');
            $first = $user->fresh()->photo_path;
            $this->assertStringEndsWith($first, $url);
            Storage::disk('public')->assertExists($first);

            $this->postJson('/api/me/photo', ['image' => $this->picture()])->assertOk();
            Storage::disk('public')->assertMissing($first);
            $second = $user->fresh()->photo_path;

            $this->deleteJson('/api/me/photo')->assertOk()->assertJsonPath('user.photo_url', null);
            Storage::disk('public')->assertMissing($second);
            $this->deleteJson('/api/me/photo')->assertOk(); // nothing left to remove
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_only_small_pictures_are_accepted(): void
    {
        $this->postJson('/api/me/photo', ['image' => $this->picture()])->assertUnauthorized();

        Sanctum::actingAs($this->makeAthleteUser());
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        foreach ([
            UploadedFile::fake()->createWithContent('me.svg', $svg),
            UploadedFile::fake()->createWithContent('me.png', '<?php echo 1;'),
            $this->picture(5000),
            'text',
        ] as $bad) {
            $this->postJson('/api/me/photo', ['image' => $bad])->assertStatus(422);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_others_see_the_photo(): void
    {
        $trainer = $this->makeTrainer();
        Sanctum::actingAs($trainer);
        $url = $this->postJson('/api/me/photo', ['image' => $this->picture()])->json('user.photo_url');

        $this->getJson('/api/trainers')->assertJsonPath('data.0.photo_url', $url);
        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson("/api/messages/{$trainer->id}")->assertOk()->assertJsonPath('user.photo_url', $url);
    }

    public function test_photo_is_erased_with_the_account(): void
    {
        $user = $this->makeAthleteUser();
        Sanctum::actingAs($user);
        $this->postJson('/api/me/photo', ['image' => $this->picture()])->assertOk();
        $request = AccountDeletionRequest::create(['user_id' => $user->id, 'status' => 'pending', 'requested_at' => now()]);

        Sanctum::actingAs($this->makeUser('admin'));
        $this->postJson("/api/admin/deletion-requests/{$request->getKey()}", ['decision' => 'approve'])->assertOk();
        $this->assertNull($user->fresh()->photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}

<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_is_private_and_only_allowed_fields_can_be_changed(): void
    {
        $this->getJson('/api/v1/user/profile')->assertUnauthorized();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->withToken($user->createToken('test')->plainTextToken)
            ->patchJson('/api/v1/user/profile', [
                'id' => $other->id, 'role' => 'admin', 'email' => $other->email,
                'full_name' => 'Updated Name', 'phone' => '+962790000001', 'email_alerts' => false,
            ])->assertOk()->assertJsonPath('data.full_name', 'Updated Name')
            ->assertJsonPath('data.email', $user->email)->assertJsonPath('data.role', 'seeker')
            ->assertJsonPath('data.email_alerts', false)->assertJsonPath('data.unread_notifications', 0)
            ->assertJsonPath('data.unread_conversations', 0)->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.avatar_path');
        $this->assertSame('Updated Name', $user->refresh()->full_name);
        $this->assertSame($other->full_name, $other->fresh()->full_name);
        $this->assertSame(false, $user->notification_preferences['email']);
    }

    public function test_avatar_upload_is_private_and_replaces_the_previous_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => UserRole::OWNER]);
        $this->withToken($user->createToken('test')->plainTextToken);
        $this->postJson('/api/v1/user/profile/avatar', ['avatar' => UploadedFile::fake()->image('avatar.png')])
            ->assertOk()->assertJsonPath('data.has_avatar', true);
        $old = $user->refresh()->avatar_path;
        Storage::disk('local')->assertExists($old);
        $this->get('/api/v1/user/profile/avatar')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/api/v1/user/profile/avatar', ['avatar' => UploadedFile::fake()->image('replacement.jpg')])->assertOk();
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($user->refresh()->avatar_path);
        app('auth')->forgetGuards();
        $this->withToken(User::factory()->create()->createToken('other')->plainTextToken)
            ->get('/api/v1/user/profile/avatar')->assertNotFound();
    }

    public function test_avatar_can_be_deleted_only_by_its_owner(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $path = 'avatars/'.$user->id.'/photo.png';
        $user->update(['avatar_path' => $path]);
        Storage::disk('local')->put($path, 'photo');
        $this->deleteJson('/api/v1/user/profile/avatar')->assertUnauthorized();
        $this->withToken($other->createToken('test')->plainTextToken)
            ->deleteJson('/api/v1/user/profile/avatar', ['user_id' => $user->id])->assertOk();
        Storage::disk('local')->assertExists($path);
        app('auth')->forgetGuards();
        $this->withToken($user->createToken('test')->plainTextToken)
            ->deleteJson('/api/v1/user/profile/avatar')->assertOk()->assertJsonPath('data.has_avatar', false);
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($user->refresh()->avatar_path);
        $this->get('/api/v1/user/profile/avatar')->assertNotFound();
        $this->deleteJson('/api/v1/user/profile/avatar')->assertOk();
    }

    public function test_changing_password_checks_current_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Original-pass123')]);
        $this->withToken($user->createToken('test')->plainTextToken);
        $this->patchJson('/api/v1/user/profile/password', ['current_password' => 'wrong-password', 'password' => 'new-password12'])
            ->assertUnprocessable();
        $this->patchJson('/api/v1/user/profile/password', ['current_password' => 'Original-pass123', 'password' => 'new-password12'])
            ->assertOk();
        $this->assertTrue(Hash::check('new-password12', $user->refresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }
}

<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\ConversationUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_channel_requires_authentication(): void
    {
        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-inbox.1',
        ])->assertUnauthorized();
    }

    public function test_user_can_only_subscribe_to_their_own_inbox(): void
    {
        $this->configureReverb();
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-inbox.'.$user->id,
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-inbox.'.$other->id,
        ])->assertForbidden();
    }

    public function test_suspended_user_cannot_subscribe(): void
    {
        $this->configureReverb();
        $user = User::factory()->create(['status' => UserStatus::SUSPENDED]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-inbox.'.$user->id,
        ])->assertForbidden();
    }

    public function test_only_new_delivered_messages_broadcast_to_both_participants(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/v1/conversations', ['type' => 'support'])
            ->assertCreated()->json('data.id');

        Event::fake([ConversationUpdated::class]);
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::sequence()
                ->push(['done' => true, 'message' => ['content' => 'ALLOW']])
                ->pushStatus(503),
        ]);

        $url = '/api/v1/conversations/'.$id.'/messages';
        $payload = ['client_message_id' => (string) Str::uuid(), 'body' => 'Is it available?'];
        $messageId = $this->postJson($url, $payload)->assertCreated()->json('data.id');
        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, [
            'client_message_id' => (string) Str::uuid(), 'body' => '0791234567',
        ])->assertStatus(422);
        $this->postJson($url, [
            'client_message_id' => (string) Str::uuid(), 'body' => 'Any updates?',
        ])->assertStatus(503);

        Event::assertDispatchedTimes(ConversationUpdated::class, 1);
        Event::assertDispatched(ConversationUpdated::class, function (ConversationUpdated $event) use ($id, $user, $admin) {
            return $event->broadcastWith() === ['conversation_id' => $id]
                && array_map(fn ($channel) => $channel->name, $event->broadcastOn()) === [
                    'private-inbox.'.$user->id,
                    'private-inbox.'.$admin->id,
                ];
        });
        $this->assertDatabaseHas('messages', ['id' => $messageId, 'moderation_status' => 'allowed']);

        $this->putJson($url.'/'.$messageId.'/reaction', ['emoji' => '👍'])->assertOk();
        $this->deleteJson($url.'/'.$messageId.'/reaction')->assertOk();
        Event::assertDispatchedTimes(ConversationUpdated::class, 3);
    }

    private function configureReverb(): void
    {
        // Local signing only: these tests do not contact a WebSocket server.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        // The app initially boots with the null broadcaster during tests.
        require base_path('routes/channels.php');
    }
}

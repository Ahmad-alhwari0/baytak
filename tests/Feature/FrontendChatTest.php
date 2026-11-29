<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Events\ConversationUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FrontendChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_pages_and_entry_points_render(): void
    {
        $this->withoutVite();
        $this->get('/messages')->assertOk()
            ->assertSee('data-chat-panel')->assertSee('data-chat-form')
            ->assertSee('data-chat-support')->assertSee('data-chat-connection');
        $this->get('/messages/42')->assertOk()->assertSee('data-conversation="42"', false);
        $this->get('/properties/42')->assertOk()->assertSee('data-contact-owner');
        $this->get('/owner')->assertOk()->assertSee('/messages');
        $this->get('/admin')->assertOk()->assertSee('/messages');
        $this->get('/messages?lang=ar')->assertRedirect('/messages');
        $this->get('/messages')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_direct_conversation_access_is_limited_to_participants(): void
    {
        $this->getJson('/api/v1/conversations/1')->assertUnauthorized();
        Event::fake([ConversationUpdated::class]);
        $seeker = User::factory()->create();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $other = User::factory()->create();
        Sanctum::actingAs($seeker);
        $id = $this->postJson('/api/v1/conversations', ['type' => 'support'])->assertCreated()->json('data.id');
        $url = '/api/v1/conversations/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.participant_two.full_name', $admin->full_name)
            ->assertJsonMissingPath('data.conversation_key');
        Sanctum::actingAs($admin);
        $this->getJson($url)->assertOk();
        Sanctum::actingAs($other);
        $this->getJson($url)->assertNotFound();
    }
}

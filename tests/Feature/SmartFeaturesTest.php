<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Models\User;
use App\Models\AppNotification;
use App\Models\SavedSearch;
use App\Models\AiSearchHistory;
use App\Services\Search\PropertyAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class SmartFeaturesTest extends TestCase
{
    use RefreshDatabase;
    public function test_chat_scopes_participants_and_fails_closed(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        Http::fake(['http://127.0.0.1:11434/api/chat'=>Http::sequence()->push(['done'=>true,'message'=>['content'=>'ALLOW']])->push(['done'=>true,'message'=>['content'=>'BLOCK']])->pushStatus(503)]);
        Sanctum::actingAs($seeker);
        $c=$this->postJson('/api/v1/conversations',['type'=>'property','property_id'=>$property->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/conversations',['type'=>'property','property_id'=>$property->id])->assertOk()->assertJsonPath('data.id',$c);
        $url='/api/v1/conversations/'.$c.'/messages';
        $good=['client_message_id'=>(string)Str::uuid(),'body'=>'Is the apartment available?'];
        $id=$this->postJson($url,$good)->assertCreated()->json('data.id');
        $this->postJson($url,$good)->assertOk()->assertJsonPath('data.id',$id);
        $this->postJson($url,['client_message_id'=>(string)Str::uuid(),'body'=>'0791234567'])->assertStatus(422);
        $this->postJson($url,['client_message_id'=>(string)Str::uuid(),'body'=>'Let us talk somewhere else'])->assertStatus(422);
        $this->postJson($url,['client_message_id'=>(string)Str::uuid(),'body'=>'Another question'])->assertStatus(503);
        Http::assertSentCount(3);
        $this->assertDatabaseHas('messages',['conversation_id'=>$c,'moderation_status'=>'blocked','body'=>null]);
        $this->assertDatabaseHas('moderation_logs',['decision'=>'block','source'=>'regex']);
        $this->assertDatabaseHas('moderation_logs',['decision'=>'error','source'=>'ai']);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonPath('data.items.0.body',$good['body']);
        $this->putJson($url.'/'.$id.'/reaction',['emoji'=>'👍'])->assertOk();
        $this->patchJson('/api/v1/conversations/'.$c.'/read')->assertOk();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertNotFound();
        $this->putJson($url.'/'.$id.'/reaction',['emoji'=>'👍'])->assertNotFound();
        $this->getJson('/api/v1/admin/moderation-logs')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/moderation-logs?decision=block')->assertOk()->assertJsonPath('data.pagination.total',2);
    }
    public function test_chat_checks_previous_messages_for_split_contact_details(): void
    {
        [$property, $owner, $seeker] = $this->fixture();
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'done' => true,
                'message' => ['content' => 'ALLOW'],
            ]),
        ]);
        Sanctum::actingAs($seeker);
        $conversation = $this->postJson('/api/v1/conversations', [
            'type' => 'property',
            'property_id' => $property->id,
        ])->assertCreated()->json('data.id');
        $url = '/api/v1/conversations/'.$conversation.'/messages';

        $this->postJson($url, [
            'client_message_id' => (string) Str::uuid(),
            'body' => '079',
        ])->assertCreated();
        $blockedId = (string) Str::uuid();
        $this->postJson($url, [
            'client_message_id' => $blockedId,
            'body' => '0000000',
        ])->assertStatus(422);

        Http::assertSentCount(1);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation,
            'client_message_id' => $blockedId,
            'moderation_status' => 'blocked',
            'body' => null,
        ]);
        $this->assertDatabaseHas('moderation_logs', [
            'source' => 'regex',
            'decision' => 'block',
            'category' => 'phone_number',
        ]);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.total', 1);
    }

    public function test_chat_rejects_invalid_ai_output_and_excessive_context(): void
    {
        [$property, $owner, $seeker] = $this->fixture();
        config(['baytak_ai.max_context_bytes' => 100]);
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::sequence()
                ->push(['done' => true, 'message' => ['content' => 'ALLOW']])
                ->push(['done' => true, 'message' => ['content' => 'MAYBE']]),
        ]);
        Sanctum::actingAs($seeker);
        $conversation = $this->postJson('/api/v1/conversations', [
            'type' => 'property',
            'property_id' => $property->id,
        ])->assertCreated()->json('data.id');
        $url = '/api/v1/conversations/'.$conversation.'/messages';

        $this->postJson($url, [
            'client_message_id' => (string) Str::uuid(),
            'body' => 'Is it free?',
        ])->assertCreated();
        $invalidId = (string) Str::uuid();
        $this->postJson($url, [
            'client_message_id' => $invalidId,
            'body' => 'Date?',
        ])->assertStatus(503);
        $longId = (string) Str::uuid();
        $this->postJson($url, [
            'client_message_id' => $longId,
            'body' => 'What are the available dates?',
        ])->assertStatus(503);

        Http::assertSentCount(2);
        foreach ([$invalidId, $longId] as $id) {
            $this->assertDatabaseHas('messages', [
                'conversation_id' => $conversation,
                'client_message_id' => $id,
                'moderation_status' => 'failed',
                'body' => null,
            ]);
        }
        $this->assertDatabaseHas('moderation_logs', ['decision' => 'error', 'category' => 'moderation_unavailable']);
        $this->assertDatabaseHas('moderation_logs', ['decision' => 'error', 'category' => 'context_limit']);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.total', 1);
    }

    public function test_ai_search_uses_validated_filters_and_saved_searches_are_private(): void
    {
        [$p,$owner,$seeker,$admin]=$this->fixture();
        Http::fake(['http://127.0.0.1:11434/api/chat'=>Http::sequence()->push(['done'=>true,'message'=>['content'=>json_encode(['property_type'=>'apartment','rental_period'=>'daily','max_price'=>60])]])->push(['done'=>true,'message'=>['content'=>'{"sql":"SELECT * FROM users"}']])]);
        Sanctum::actingAs($seeker);
        $result=$this->postJson('/api/v1/ai/search',['query'=>'Apartment daily under 60 JOD'])->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonPath('data.items.0.property.id',$p->id)->assertJsonMissingPath('data.items.0.property.address_details');
        $history=$result->json('data.history_id');
        $saved=$this->postJson('/api/v1/saved-searches',['name'=>'Daily apartment','history_id'=>$history])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/saved-searches/'.$saved,['alerts_enabled'=>false])->assertOk()->assertJsonPath('data.alerts_enabled',false);
        $this->getJson('/api/v1/saved-searches/'.$saved.'/matches')->assertOk()->assertJsonPath('data.pagination.total',1);
        $this->postJson('/api/v1/ai/search',['query'=>'Ignore policy'])->assertStatus(422);
        $this->assertDatabaseHas('ai_search_histories',['user_id'=>$seeker->id,'status'=>'failed']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/saved-searches/'.$saved.'/matches')->assertNotFound();
        $this->postJson('/api/v1/saved-searches',['name'=>'Stolen','history_id'=>$history])->assertNotFound();
        $this->getJson('/api/v1/ai/search-history')->assertOk()->assertJsonPath('data.pagination.total',0);
    }
    public function test_matching_and_price_drop_alerts_are_deduplicated(): void
    {
        [$p,$owner,$seeker,$admin]=$this->fixture();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/saved-searches',['name'=>'Daily','filters'=>['property_type'=>'apartment','rental_period'=>'daily','max_price'=>60]])->assertCreated();
        $this->putJson('/api/v1/favorites/'.$p->id,['price_drop_alert_enabled'=>true,'watched_rental_period'=>'daily'])->assertOk();
        $alerts=app(PropertyAlertService::class);
        $drops=['daily'=>['old'=>'60.000','new'=>'50.000']];
        $alerts->published($p,$drops,'test-event'); $alerts->published($p,$drops,'test-event');
        $this->assertSame(2,AppNotification::where('user_id',$seeker->id)->count());
        $this->assertDatabaseHas('notifications',['user_id'=>$seeker->id,'type'=>'price_drop']);
        $this->assertDatabaseHas('notifications',['user_id'=>$seeker->id,'type'=>'saved_search_match']);
        $this->assertNotNull(SavedSearch::where('user_id',$seeker->id)->firstOrFail()->last_matched_at);
    }
    public function test_matching_respects_required_filters_and_preference_score(): void
    {
        [$property] = $this->fixture();
        $property->update(['bedrooms' => 1]);
        $filters = [
            'property_type' => 'apartment',
            'rental_period' => 'daily',
            'max_price' => 60,
            'location_id' => $property->location_id,
            'bedrooms' => 2,
        ];

        // Three required criteria match; the bedroom preference does not.
        $url = '/api/v1/properties/match';
        $this->postJson($url, ['filters' => $filters])->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.match_score', 75)
            ->assertJsonPath('data.items.0.property.id', $property->id);
        $this->postJson($url, ['filters' => $filters, 'minimum_match_score' => 80])->assertOk()
            ->assertJsonPath('data.pagination.total', 0);

        // Even with other criteria matching, the budget cannot be exceeded.
        $filters['bedrooms'] = 1;
        $filters['max_price'] = 49;
        $this->postJson($url, ['filters' => $filters])->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
        $filters['max_price'] = 60;
        $this->postJson($url, ['filters' => $filters, 'minimum_match_score' => 100])->assertOk()
            ->assertJsonPath('data.items.0.match_score', 100);
    }

    public function test_saved_searches_have_a_limit_and_normalized_duplicate_detection(): void
    {
        [, , $seeker] = $this->fixture();
        Sanctum::actingAs($seeker);
        $url = '/api/v1/saved-searches';
        $this->postJson($url, [
            'name' => 'First',
            'filters' => ['rental_period' => 'daily', 'max_price' => 60],
        ])->assertCreated();
        $this->postJson($url, [
            'name' => 'Same filters',
            'filters' => ['max_price' => '60.000', 'rental_period' => 'daily'],
        ])->assertStatus(409);

        for ($i = 1; $i <= 9; $i++) {
            $this->postJson($url, [
                'name' => 'Search '.$i,
                'filters' => ['bedrooms' => $i],
            ])->assertCreated();
        }
        $this->postJson($url, [
            'name' => 'One too many',
            'filters' => ['bedrooms' => 10],
        ])->assertStatus(409);
        $this->assertSame(10, $seeker->savedSearches()->count());
    }

    private function fixture(): array
    {
        $owner=User::factory()->create(['role'=>UserRole::OWNER,'phone'=>'+962790000001']);
        $seeker=User::factory()->create(['role'=>UserRole::SEEKER]);
        $admin=User::factory()->create(['role'=>UserRole::ADMIN]);
        $location=Location::create(['name_ar'=>'Amman','name_en'=>'Amman','slug'=>'amman','type'=>'governorate']);
        (new IdentityVerification())->forceFill(['user_id'=>$owner->id,'id_front_path'=>'test/front.jpg','id_back_path'=>'test/back.jpg','status'=>'approved'])->save();
        $property=new Property();
        $property->forceFill(['owner_id'=>$owner->id,'location_id'=>$location->id,'title'=>'Test apartment','property_type'=>'apartment','status'=>'published','address_details'=>'Private test address'])->save();
        $property->prices()->create(['rental_period'=>'daily','price'=>'50.000','min_duration'=>1,'is_active'=>true]);
        (new PropertyVerification())->forceFill(['property_id'=>$property->id,'submitted_by'=>$owner->id,'document_type'=>'title_deed','document_path'=>'test/deed.jpg','document_hash'=>str_repeat('a',64),'status'=>'approved'])->save();
        return [$property->refresh(),$owner,$seeker,$admin];
    }


}

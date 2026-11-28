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
    private function fixture(): array
    {
        $owner=User::factory()->create(['role'=>UserRole::OWNER,'phone'=>'+962790000001']);
        $seeker=User::factory()->create(['role'=>UserRole::SEEKER]);
        $admin=User::factory()->create(['role'=>UserRole::ADMIN]);
        $location=Location::create(['name_ar'=>'Amman','name_en'=>'Amman','slug'=>'amman','type'=>'governorate']);
        (new IdentityVerification())->forceFill(['user_id'=>$owner->id,'id_front_path'=>'test/front.jpg','id_back_path'=>'test/back.jpg','status'=>'approved'])->save();
        $property=new Property();
        $property->forceFill(['owner_id'=>$owner->id,'location_id'=>$location->id,'title'=>'Test apartment','property_type'=>'apartment','status'=>'published','max_guests'=>4,'address_details'=>'Private test address'])->save();
        $property->prices()->create(['rental_period'=>'daily','price'=>'50.000','min_duration'=>1,'is_active'=>true]);
        (new PropertyVerification())->forceFill(['property_id'=>$property->id,'submitted_by'=>$owner->id,'document_type'=>'title_deed','document_path'=>'test/deed.jpg','document_hash'=>str_repeat('a',64),'status'=>'approved'])->save();
        return [$property->refresh(),$owner,$seeker,$admin];
    }


}

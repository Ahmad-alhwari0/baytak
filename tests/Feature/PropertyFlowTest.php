<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\Amenity;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class PropertyFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_unused_rental_fields_are_removed_from_schema(): void
    {
        foreach (['house_rules', 'included_services', 'max_guests', 'arrival_instructions'] as $column) {
            $this->assertFalse(Schema::hasColumn('properties', $column));
        }
        $this->assertFalse(Schema::hasColumn('bookings', 'guests_count'));
    }

    public function test_verified_owner_submits_and_admin_publishes_property(): void
    {
        Storage::fake('local');
        $owner=User::factory()->create(['role'=>UserRole::OWNER,'phone'=>'+962790000001']);
        $admin=User::factory()->create(['role'=>UserRole::ADMIN]);
        $location=Location::create(['name_ar'=>'عمان','name_en'=>'Amman','slug'=>'amman','type'=>'governorate']);
        Sanctum::actingAs($owner);
        $identity=$this->post('/api/v1/owner/identity-verification',[
            'id_front'=>UploadedFile::fake()->image('front.jpg'), 'id_back'=>UploadedFile::fake()->image('back.jpg'),
        ],['Accept'=>'application/json'])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/admin/identity-verifications/'.$identity.'/documents/front')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/identity-verifications/'.$identity.'/review',[
            'decision'=>'approved','legal_full_name'=>'Test Owner','national_id'=>'1234567890',
        ])->assertOk();
        $record=IdentityVerification::findOrFail($identity);
        $this->assertNotSame('1234567890',$record->getRawOriginal('national_id_encrypted'));
        Sanctum::actingAs($owner);
        $property=$this->postJson('/api/v1/owner/properties',[
            'property_type'=>'apartment','furnishing_status'=>'furnished','title'=>'Test apartment','description'=>'Quiet apartment',
            'area'=>'120.00','location_id'=>$location->id,'latitude'=>31.95,'longitude'=>35.91,'address_details'=>'Private address',
            'status'=>'published','owner_id'=>$admin->id,
        ])->assertCreated()->assertJsonPath('data.status','draft')->assertJsonPath('data.owner_id',$owner->id)->json('data.id');
        $this->getJson('/api/v1/properties/'.$property)->assertNotFound();
        $this->putJson('/api/v1/owner/properties/'.$property.'/prices',['prices'=>[['rental_period'=>'daily','price'=>'50.000']]])->assertOk();
        for ($i=0;$i<3;$i++) $this->post('/api/v1/owner/properties/'.$property.'/images',['image'=>UploadedFile::fake()->image('photo'.$i.'.jpg',80,80)],['Accept'=>'application/json'])->assertCreated();
        $photo=Property::findOrFail($property)->images()->firstOrFail();
        $this->getJson('/api/v1/properties/'.$property.'/images/'.$photo->id)->assertNotFound();
        $this->post('/api/v1/owner/properties/'.$property.'/submit',[
            'document_type'=>'title_deed','document'=>UploadedFile::fake()->image('deed.jpg'),
        ],['Accept'=>'application/json'])->assertOk()->assertJsonPath('data.status','pending_review');
        $this->patchJson('/api/v1/owner/properties/'.$property,['title'=>'Changed'])->assertStatus(409);
        $this->getJson('/api/v1/properties/'.$property)->assertNotFound();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/properties/'.$property.'/review',['decision'=>'approved'])->assertOk()->assertJsonPath('data.status','published');
        $this->getJson('/api/v1/properties/'.$property)->assertOk()->assertJsonMissingPath('data.address_details')->assertJsonMissingPath('data.arrival_instructions')->assertJsonPath('data.latitude','31.9500000')->assertJsonPath('data.longitude','35.9100000')->assertJsonMissingPath('data.owner_id')->assertJsonMissingPath('data.house_rules')->assertJsonMissingPath('data.included_services')->assertJsonMissingPath('data.max_guests');
        $this->getJson('/api/v1/properties?latitude=31.95&longitude=35.91&radius_km=1')->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonPath('data.items.0.latitude','31.9500000');
        $this->getJson('/api/v1/properties?latitude=32.5&longitude=35.91&radius_km=1')->assertOk()->assertJsonPath('data.pagination.total',0);
        $this->getJson('/api/v1/properties?latitude=31.95')->assertUnprocessable()->assertJsonValidationErrors(['longitude','radius_km']);
        $this->postJson('/api/v1/properties/match',['filters'=>['latitude'=>31.95,'longitude'=>35.91,'radius_km'=>1]])->assertOk()->assertJsonPath('data.pagination.total',1);
        $this->postJson('/api/v1/properties/match',['filters'=>['latitude'=>32.5,'longitude'=>35.91,'radius_km'=>1]])->assertOk()->assertJsonPath('data.pagination.total',0);
        $this->getJson('/api/v1/properties?location_id='.$location->id.'&rental_period=daily&max_price=60')->assertOk()->assertJsonPath('data.pagination.total',1);
        $this->get('/api/v1/properties/'.$property.'/images/'.$photo->id)->assertOk();
        $this->postJson('/api/v1/admin/identity-verifications/'.$identity.'/revoke',['reason'=>'Test revocation'])->assertOk();
        $this->getJson('/api/v1/properties/'.$property)->assertNotFound();
    }
    public function test_owner_cannot_change_another_owners_property_and_seeker_cannot_create(): void
    {
        $owner=User::factory()->create(['role'=>UserRole::OWNER]);
        $other=User::factory()->create(['role'=>UserRole::OWNER]);
        Sanctum::actingAs($owner);
        $id=$this->postJson('/api/v1/owner/properties',['property_type'=>'farm'])->assertCreated()->json('data.id');
        Sanctum::actingAs($other);
        $this->patchJson('/api/v1/owner/properties/'.$id,['title'=>'Unauthorized'])->assertNotFound();
        $this->deleteJson('/api/v1/owner/properties/'.$id)->assertNotFound();
        Sanctum::actingAs(User::factory()->create(['role'=>UserRole::SEEKER]));
        $this->postJson('/api/v1/owner/properties',['property_type'=>'farm'])->assertForbidden();
    }

    public function test_published_property_requires_current_verifications_and_available_location(): void
    {
        $owner = User::factory()->create(['role' => UserRole::OWNER]);
        $governorate = Location::create([
            'name_ar' => 'Amman', 'name_en' => 'Amman', 'slug' => 'amman', 'type' => 'governorate',
        ]);
        $area = Location::create([
            'name_ar' => 'Test Area', 'name_en' => 'Test Area', 'slug' => 'test-area',
            'type' => 'area', 'parent_id' => $governorate->id,
        ]);
        $identity = new IdentityVerification();
        $identity->forceFill([
            'user_id' => $owner->id, 'status' => 'approved',
            'id_front_path' => 'test/front.jpg', 'id_back_path' => 'test/back.jpg',
        ])->save();
        $property = new Property();
        $property->forceFill([
            'owner_id' => $owner->id, 'location_id' => $area->id,
            'property_type' => 'apartment', 'status' => 'published',
        ])->save();
        $verification = new PropertyVerification();
        $verification->forceFill([
            'property_id' => $property->id, 'submitted_by' => $owner->id,
            'status' => 'approved', 'document_type' => 'title_deed',
            'document_path' => 'test/deed.jpg', 'document_hash' => str_repeat('a', 64),
        ])->save();

        $visible = fn () => Property::visible()->whereKey($property->id)->exists();
        $today = now('Asia/Amman')->toDateString();
        $yesterday = now('Asia/Amman')->subDay()->toDateString();
        $this->assertTrue($visible());

        $identity->document_expires_at = $yesterday;
        $identity->save();
        $this->assertFalse($visible());
        $identity->document_expires_at = $today;
        $identity->save();
        $this->assertTrue($visible());

        $verification->expires_at = $yesterday;
        $verification->save();
        $this->assertFalse($visible());
        $verification->expires_at = $today;
        $verification->save();
        $this->assertTrue($visible());

        $governorate->update(['is_active' => false]);
        $this->assertFalse($visible());
        $this->assertFalse(Location::available()->whereKey($area->id)->exists());
        $governorate->update(['is_active' => true]);
        $this->assertTrue($visible());

        $verification->status = 'revoked';
        $verification->save();
        $this->assertFalse($visible());
    }

    public function test_amenities_must_be_compatible_with_property_type(): void
    {
        $general = Amenity::create([
            'name_ar' => 'WiFi', 'name_en' => 'WiFi', 'slug' => 'wifi',
            'applicable_types' => null, 'is_active' => true,
        ]);
        $farmOnly = Amenity::create([
            'name_ar' => 'Pool', 'name_en' => 'Pool', 'slug' => 'pool',
            'applicable_types' => ['farm'], 'is_active' => true,
        ]);
        $inactive = Amenity::create([
            'name_ar' => 'Parking', 'name_en' => 'Parking', 'slug' => 'parking',
            'applicable_types' => null, 'is_active' => false,
        ]);
        $this->getJson('/api/v1/amenities?property_type=apartment')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $general->id);

        Sanctum::actingAs(User::factory()->create(['role' => UserRole::OWNER]));
        $this->postJson('/api/v1/owner/properties', [
            'property_type' => 'apartment', 'amenity_ids' => [$farmOnly->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('amenity_ids');
        $this->postJson('/api/v1/owner/properties', [
            'property_type' => 'apartment', 'amenity_ids' => [$inactive->id],
        ])->assertUnprocessable();
        $this->postJson('/api/v1/owner/properties', [
            'property_type' => 'farm', 'amenity_ids' => [$general->id, $farmOnly->id],
        ])->assertCreated()->assertJsonCount(2, 'data.amenities');
    }

}

<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Models\User;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\PropertyDailyView;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class CommunityFlowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00','UTC'));
        config(['booking.mock_payments'=>true]);
    }
    public function test_favorites_and_property_views_are_scoped(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        $url='/api/v1/properties/'.$property->id;
        $this->getJson($url)->assertOk(); $this->getJson($url)->assertOk();
        $this->assertDatabaseHas('property_daily_views',['property_id'=>$property->id,'views_count'=>2]);
        Sanctum::actingAs($seeker);
        $favorite='/api/v1/favorites/'.$property->id;
        for ($i=0;$i<2;$i++) $this->putJson($favorite,['price_drop_alert_enabled'=>true,'watched_rental_period'=>'daily'])->assertOk();
        $this->assertDatabaseCount('favorites',1);
        $this->getJson('/api/v1/favorites')->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonMissingPath('data.items.0.property.address_details');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/favorites')->assertOk()->assertJsonPath('data.pagination.total',0);
        $this->deleteJson($favorite)->assertOk(); $this->assertDatabaseCount('favorites',1);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/owner/dashboard')->assertOk()->assertJsonPath('data.analytics.detail_views',2)->assertJsonMissingPath('data.users');
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }
    public function test_completed_booking_review_moderation_and_rating(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        Sanctum::actingAs($seeker);
        $id=$this->postJson('/api/v1/bookings',['property_id'=>$property->id,'rental_period'=>'daily','duration'=>2,'start_date'=>'2026-12-01','guests_count'=>2])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/bookings/'.$id.'/review',['rating'=>5])->assertStatus(409);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$id.'/decision',['decision'=>'approved'])->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/pay',['payment_method'=>'card'])->assertOk();
        $this->travelTo(Booking::findOrFail($id)->check_out_at->addHour());
        $this->artisan('baytak:process-bookings')->assertSuccessful();
        $review=$this->postJson('/api/v1/bookings/'.$id.'/review',['rating'=>5,'comment'=>'Great stay'])->assertCreated()->assertJsonPath('data.status','pending')->json('data.id');
        $this->postJson('/api/v1/bookings/'.$id.'/review',['rating'=>5])->assertStatus(409);
        $this->getJson('/api/v1/properties/'.$property->id.'/reviews')->assertOk()->assertJsonPath('data.pagination.total',0);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/reviews/'.$review.'/moderate',['decision'=>'published'])->assertOk();
        $this->assertDatabaseHas('properties',['id'=>$property->id,'reviews_count'=>1,'average_rating'=>'5.00']);
        Sanctum::actingAs($owner);
        $this->putJson('/api/v1/owner/reviews/'.$review.'/reply',['reply'=>'Thank you'])->assertOk();
        $this->getJson('/api/v1/properties/'.$property->id.'/reviews')->assertOk()->assertJsonPath('data.items.0.owner_reply',null);
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/reviews/'.$review.'/moderate',['decision'=>'published','target'=>'reply'])->assertOk();
        $this->getJson('/api/v1/properties/'.$property->id.'/reviews')->assertOk()->assertJsonPath('data.items.0.owner_reply','Thank you')->assertJsonMissingPath('data.items.0.seeker_id');
        $this->postJson('/api/v1/admin/reviews/'.$review.'/moderate',['decision'=>'hidden'])->assertOk();
        $this->assertDatabaseHas('properties',['id'=>$property->id,'reviews_count'=>0,'average_rating'=>null]);
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.payments.charges','100.000');
    }
    public function test_admin_suspension_revokes_tokens_and_audits_without_leaking_secrets(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        $owner->createToken('test');
        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/users/'.$admin->id.'/status',['status'=>'suspended'])->assertForbidden();
        $this->patchJson('/api/v1/admin/users/'.$owner->id.'/status',['status'=>'suspended','password'=>'not-to-be-logged'])->assertOk()->assertJsonPath('data.status','suspended');
        $this->assertSame(0,$owner->tokens()->count());
        $this->getJson('/api/v1/properties/'.$property->id)->assertNotFound();
        $this->getJson('/api/v1/admin/audit-logs?action=user.status_changed')->assertOk()->assertJsonPath('data.items.0.new_values.status','suspended')->assertJsonMissingPath('data.items.0.new_values.password');
        $notice=AppNotification::where('user_id',$owner->id)->firstOrFail();
        Sanctum::actingAs($seeker);
        $this->patchJson('/api/v1/notifications/'.$notice->id.'/read')->assertNotFound();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/users/'.$owner->id.'/status',['status'=>'active'])->assertOk();
        Sanctum::actingAs($owner->refresh());
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unread_count',2);
        $this->patchJson('/api/v1/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unread_count',0);
    }
    public function test_favorite_alerts_require_active_period_and_visible_property(): void
    {
        [$property, $owner, $seeker] = $this->fixture();
        Sanctum::actingAs($seeker);
        $url = '/api/v1/favorites/'.$property->id;

        $this->putJson($url, ['price_drop_alert_enabled' => true])->assertStatus(422);
        $this->putJson($url, [
            'price_drop_alert_enabled' => true,
            'watched_rental_period' => 'weekly',
        ])->assertStatus(422);
        $this->assertDatabaseCount('favorites', 0);

        $this->putJson($url, [
            'price_drop_alert_enabled' => true,
            'watched_rental_period' => 'daily',
        ])->assertOk()->assertJsonPath('data.price_drop_alert_enabled', true);
        $this->putJson($url, [])->assertOk()
            ->assertJsonPath('data.watched_rental_period', 'daily')
            ->assertJsonPath('data.price_drop_alert_enabled', true);
        $this->assertDatabaseCount('favorites', 1);

        $property->forceFill(['status' => 'unpublished'])->save();
        $this->getJson('/api/v1/favorites')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->putJson($url, [])->assertNotFound();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_review_edit_rechecks_moderation_and_delete_does_not_allow_another_review(): void
    {
        [$property, $owner, $seeker, $admin] = $this->fixture();
        Sanctum::actingAs($seeker);
        $bookingId = $this->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'rental_period' => 'daily',
            'duration' => 2,
            'start_date' => '2026-12-01',
            'guests_count' => 2,
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$bookingId.'/decision', ['decision' => 'approved'])->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$bookingId.'/pay', ['payment_method' => 'card'])->assertOk();
        $this->travelTo(Booking::findOrFail($bookingId)->check_out_at->addHour());
        $this->artisan('baytak:process-bookings')->assertSuccessful();

        $createUrl = '/api/v1/bookings/'.$bookingId.'/review';
        $reviewId = $this->postJson($createUrl, ['rating' => 5])->assertCreated()->json('data.id');
        $reviewUrl = '/api/v1/reviews/'.$reviewId;
        $moderateUrl = '/api/v1/admin/reviews/'.$reviewId.'/moderate';
        Sanctum::actingAs($admin);
        $this->postJson($moderateUrl, ['decision' => 'published'])->assertOk();
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'reviews_count' => 1, 'average_rating' => '5.00']);

        Sanctum::actingAs(User::factory()->create(['role' => UserRole::SEEKER]));
        $this->patchJson($reviewUrl, ['rating' => 1])->assertNotFound();
        $this->deleteJson($reviewUrl)->assertNotFound();
        Sanctum::actingAs($seeker);
        $this->patchJson($reviewUrl, ['rating' => 3])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'reviews_count' => 0, 'average_rating' => null]);

        Sanctum::actingAs($admin);
        $this->postJson($moderateUrl, ['decision' => 'published'])->assertOk();
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'reviews_count' => 1, 'average_rating' => '3.00']);
        $this->travel(49)->hours();
        Sanctum::actingAs($seeker);
        $this->patchJson($reviewUrl, ['rating' => 4])->assertStatus(409);
        $this->deleteJson($reviewUrl)->assertOk();
        $this->assertSoftDeleted('reviews', ['id' => $reviewId]);
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'reviews_count' => 0, 'average_rating' => null]);
        $this->postJson($createUrl, ['rating' => 5])->assertStatus(409);
    }

    public function test_dashboard_scopes_owner_data_and_keeps_money_totals_separate(): void
    {
        [$property, $owner, $seeker, $admin] = $this->fixture();
        $otherOwner = User::factory()->create(['role' => UserRole::OWNER]);
        $otherProperty = new Property();
        $otherProperty->forceFill([
            'owner_id' => $otherOwner->id,
            'property_type' => 'apartment',
            'status' => 'draft',
        ])->save();

        foreach ([
            [$property->id, '2026-11-25', 9],
            [$property->id, '2026-11-26', 2],
            [$property->id, '2026-11-28', 3],
            [$otherProperty->id, '2026-11-28', 7],
        ] as [$propertyId, $date, $views]) {
            (new PropertyDailyView())->forceFill([
                'property_id' => $propertyId,
                'view_date' => $date,
                'views_count' => $views,
            ])->save();
        }

        Sanctum::actingAs($seeker);
        $bookingId = $this->postJson('/api/v1/bookings', [
            'property_id' => $property->id,
            'rental_period' => 'daily',
            'duration' => 2,
            'start_date' => '2026-12-01',
            'guests_count' => 2,
        ])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/owner/dashboard')->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$bookingId.'/decision', ['decision' => 'approved'])->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$bookingId.'/pay', ['payment_method' => 'card'])->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/owner/dashboard?days=3')->assertOk()
            ->assertJsonPath('data.properties.total', 1)
            ->assertJsonPath('data.properties.visible', 1)
            ->assertJsonPath('data.bookings.total', 1)
            ->assertJsonPath('data.bookings.by_status.confirmed', 1)
            ->assertJsonPath('data.payouts.pending', '95.000')
            ->assertJsonPath('data.analytics.detail_views', 5)
            ->assertJsonPath('data.analytics.daily_views', [
                ['date' => '2026-11-26', 'views' => 2],
                ['date' => '2026-11-27', 'views' => 0],
                ['date' => '2026-11-28', 'views' => 3],
            ])
            ->assertJsonPath('data.recent_bookings.0.id', $bookingId)
            ->assertJsonMissingPath('data.payments')
            ->assertJsonMissingPath('data.users');
        $this->getJson('/api/v1/admin/payments')->assertForbidden();

        Sanctum::actingAs($otherOwner);
        $this->getJson('/api/v1/owner/dashboard?days=3')->assertOk()
            ->assertJsonPath('data.properties.total', 1)
            ->assertJsonPath('data.properties.visible', 0)
            ->assertJsonPath('data.bookings.total', 0)
            ->assertJsonPath('data.payouts.pending', '0.000')
            ->assertJsonPath('data.analytics.detail_views', 7)
            ->assertJsonCount(0, 'data.recent_bookings');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/dashboard?days=3')->assertOk()
            ->assertJsonPath('data.properties.total', 2)
            ->assertJsonPath('data.users.by_role.owner', 2)
            ->assertJsonPath('data.analytics.detail_views', 12)
            ->assertJsonPath('data.payments.charges', '100.000')
            ->assertJsonPath('data.payments.refunds', '0.000')
            ->assertJsonPath('data.payments.booking_commission', '5.000')
            ->assertJsonPath('data.payments.platform_discounts', '0.000');
        $this->getJson('/api/v1/admin/payments?booking_id='.$bookingId.'&transaction_type=payment&status=succeeded')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonMissingPath('data.items.0.idempotency_key');
        $this->getJson('/api/v1/admin/dashboard?days=91')->assertUnprocessable();
    }

    public function test_catalog_deactivation_keeps_records_and_audits_only_successful_changes(): void
    {
        [$property, $owner, $seeker, $admin] = $this->fixture();
        $location = $property->location_id;
        $url = '/api/v1/admin/locations/'.$location;
        Sanctum::actingAs($owner);
        $this->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('locations', ['id' => $location, 'is_active' => true]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/locations')->assertOk();
        $this->deleteJson($url, ['password' => 'not-to-be-logged'])->assertOk();
        $this->assertDatabaseHas('locations', ['id' => $location, 'is_active' => false]);
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'location_id' => $location]);
        $this->getJson('/api/v1/locations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties/'.$property->id)->assertNotFound();
        $this->getJson('/api/v1/admin/audit-logs?action=AdminCatalogController.destroyLocation&auditable_id='.$location)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.user_id', $admin->id)
            ->assertJsonPath('data.items.0.new_values.http_status', 200)
            ->assertJsonMissingPath('data.items.0.new_values.password');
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

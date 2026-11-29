<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\DiscountRedemption;
use App\Models\IdentityVerification;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class BookingFlowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00','UTC'));
        config(['booking.mock_payments'=>true]);
    }
    public function test_approval_prevents_double_booking_and_mock_payment_is_idempotent(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        $other=User::factory()->create(['role'=>UserRole::SEEKER]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/discounts',[
            'name'=>'Owner coupon','scope'=>'property','property_id'=>$property->id,'code'=>'SAVE10',
            'discount_type'=>'percentage','value'=>'10.000','usage_limit'=>10,'per_user_limit'=>1,
            'starts_at'=>now()->subDay()->format('Y-m-d H:i:s'),'ends_at'=>now()->addWeek()->format('Y-m-d H:i:s'),
        ])->assertCreated();
        Sanctum::actingAs($seeker);
        $first=$this->postJson('/api/v1/bookings',$this->payload($property)+['coupon_code'=>'SAVE10','total_amount'=>'0.001'])
            ->assertCreated()->assertJsonPath('data.total_amount','90.000')->assertJsonPath('data.commission_amount','4.500')
            ->assertJsonPath('data.owner_amount','85.500')->assertJsonMissingPath('data.address_details')->assertJsonMissingPath('data.guests_count')->assertJsonMissingPath('data.house_rules')->json('data.id');
        Sanctum::actingAs($other);
        $second=$this->postJson('/api/v1/bookings',$this->payload($property))->assertCreated()->json('data.id');
        $this->getJson('/api/v1/bookings/'.$first)->assertNotFound();
        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/settings/booking',['commission_rate'=>'8.00'])->assertOk();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$first.'/decision',['decision'=>'approved'])->assertOk()->assertJsonPath('data.status','awaiting_payment');
        $this->postJson('/api/v1/owner/bookings/'.$second.'/decision',['decision'=>'approved'])->assertStatus(409);
        $this->postJson('/api/v1/owner/properties/'.$property->id.'/availability-blocks',['start_date'=>'2026-12-01','end_date'=>'2026-12-03','reason'=>'maintenance'])->assertStatus(409);
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/bookings/'.$first.'/pay',['payment_method'=>'card'])->assertNotFound();
        Sanctum::actingAs($seeker);
        for ($i=0;$i<2;$i++) $this->postJson('/api/v1/bookings/'.$first.'/pay',['payment_method'=>'card','amount'=>'0.001'])->assertOk()->assertJsonPath('data.status','confirmed')->assertJsonPath('data.address_details','Private test address')->assertJsonPath('data.commission_amount','4.500');
        $this->assertDatabaseCount('payments',1); $this->assertDatabaseCount('payouts',1);
        $this->assertDatabaseHas('discount_redemptions',['booking_id'=>$first,'status'=>'redeemed']);
        $this->assertDatabaseHas('payments',['booking_id'=>$first,'amount'=>'90.000','status'=>'succeeded']);
        $this->getJson('/api/v1/properties/'.$property->id.'/availability?start_date=2026-12-01&end_date=2026-12-03')->assertOk()->assertJsonPath('data.available',false);
        $this->getJson('/api/v1/properties/'.$property->id.'/availability?start_date=2026-12-03&end_date=2026-12-04')->assertOk()->assertJsonPath('data.available',true);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/properties/'.$property->id.'/unpublish')->assertOk();
        $this->patchJson('/api/v1/owner/properties/'.$property->id,['title'=>'Changed after booking'])->assertStatus(409);
    }
    public function test_expired_hold_is_released_and_scheduler_expires_pending_requests(): void
    {
        [$property,$owner,$seeker]=$this->fixture();
        $other=User::factory()->create(['role'=>UserRole::SEEKER]);
        Sanctum::actingAs($seeker);
        $id=$this->postJson('/api/v1/bookings',$this->payload($property))->assertCreated()->json('data.id');
        Sanctum::actingAs($other);
        $pending=$this->postJson('/api/v1/bookings',$this->payload($property))->assertCreated()->json('data.id');
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$id.'/decision',['decision'=>'approved'])->assertOk();
        $this->travel(31)->minutes();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/pay',['payment_method'=>'card'])->assertStatus(409);
        $this->assertDatabaseHas('bookings',['id'=>$id,'status'=>'expired']);
        $this->assertDatabaseCount('payments',0);
        $this->getJson('/api/v1/properties/'.$property->id.'/availability?start_date=2026-12-01&end_date=2026-12-03')->assertOk()->assertJsonPath('data.available',true);
        $this->travel(24)->hours();
        $this->artisan('baytak:process-bookings')->assertSuccessful();
        $this->assertDatabaseHas('bookings',['id'=>$pending,'status'=>'expired']);
    }
    public function test_admin_approved_cancellation_refunds_and_cancels_payout(): void
    {
        [$property,$owner,$seeker,$admin]=$this->fixture();
        $id=$this->confirmed($property,$owner,$seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/cancel',['reason'=>'Change of plans'])->assertOk()->assertJsonPath('data.cancellation_status','pending');
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/admin/bookings/'.$id.'/review-cancellation',['decision'=>'approved'])->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/bookings/'.$id.'/review-cancellation',['decision'=>'approved'])->assertOk()->assertJsonPath('data.status','cancelled')->assertJsonPath('data.refund_amount','100.000');
        $this->assertDatabaseHas('payments',['booking_id'=>$id,'transaction_type'=>'refund','amount'=>'100.000','status'=>'succeeded']);
        $this->assertDatabaseHas('payouts',['booking_id'=>$id,'status'=>'cancelled','net_amount'=>'0.000']);
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/pay',['payment_method'=>'card'])->assertStatus(409);
        $this->assertDatabaseCount('payments',2);
    }
    public function test_scheduler_advances_stays_and_pays_owner_once(): void
    {
        [$property,$owner,$seeker]=$this->fixture();
        $id=$this->confirmed($property,$owner,$seeker);
        $booking=Booking::findOrFail($id);
        $this->travelTo($booking->check_in_at->addHours(23));
        $this->artisan('baytak:process-bookings')->assertSuccessful();
        $this->assertDatabaseHas('bookings',['id'=>$id,'status'=>'in_progress']);
        $this->assertDatabaseHas('payouts',['booking_id'=>$id,'status'=>'pending']);
        $this->travelTo($booking->check_in_at->addHours(25));
        $this->artisan('baytak:process-bookings')->assertSuccessful();
        $this->assertDatabaseHas('payouts',['booking_id'=>$id,'status'=>'paid','net_amount'=>'95.000']);
        $reference=Payout::where('booking_id',$id)->firstOrFail()->provider_reference;
        $this->travelTo($booking->check_out_at->addHour());
        $this->artisan('baytak:process-bookings')->assertSuccessful();
        $this->assertDatabaseHas('bookings',['id'=>$id,'status'=>'completed']);
        $this->assertSame($reference,Payout::where('booking_id',$id)->firstOrFail()->provider_reference);
    }
    public function test_platform_coupon_does_not_reduce_owner_payout(): void
    {
        [$property, $owner, $seeker, $admin] = $this->fixture();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/discounts', [
            'name' => 'Platform coupon',
            'scope' => 'platform',
            'code' => 'PLATFORM10',
            'discount_type' => 'fixed',
            'value' => '10.000',
            'starts_at' => now()->subDay()->format('Y-m-d H:i:s'),
            'ends_at' => now()->addWeek()->format('Y-m-d H:i:s'),
        ])->assertCreated();

        Sanctum::actingAs($seeker);
        $id = $this->postJson('/api/v1/bookings', $this->payload($property) + ['coupon_code' => 'PLATFORM10'])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '100.000')
            ->assertJsonPath('data.owner_discount_amount', '0.000')
            ->assertJsonPath('data.platform_discount_amount', '10.000')
            ->assertJsonPath('data.total_amount', '90.000')
            ->assertJsonPath('data.commission_amount', '5.000')
            ->assertJsonPath('data.owner_amount', '95.000')
            ->json('data.id');

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$id.'/decision', ['decision' => 'approved'])->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/pay', ['payment_method' => 'card'])->assertOk();
        $this->assertDatabaseHas('payments', ['booking_id' => $id, 'amount' => '90.000']);
        $this->assertDatabaseHas('payouts', ['booking_id' => $id, 'gross_amount' => '100.000', 'net_amount' => '95.000']);
    }

    public function test_owner_block_prevents_overlapping_booking_until_removed(): void
    {
        [$property, $owner, $seeker] = $this->fixture();
        $url = '/api/v1/owner/properties/'.$property->id.'/availability-blocks';
        Sanctum::actingAs($owner);
        $block = $this->postJson($url, [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
            'reason' => 'maintenance',
        ])->assertCreated()->json('data.id');

        $this->postJson($url, [
            'start_date' => '2026-12-02',
            'end_date' => '2026-12-04',
            'reason' => 'maintenance',
        ])->assertStatus(409);

        Sanctum::actingAs($seeker);
        $availability = '/api/v1/properties/'.$property->id.'/availability';
        $this->getJson($availability.'?start_date=2026-12-01&end_date=2026-12-03')
            ->assertOk()->assertJsonPath('data.available', false);
        $this->getJson($availability.'?start_date=2026-12-03&end_date=2026-12-04')
            ->assertOk()->assertJsonPath('data.available', true);
        $this->postJson('/api/v1/bookings', $this->payload($property))->assertStatus(409);

        Sanctum::actingAs($owner);
        $this->deleteJson($url.'/'.$block)->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings', $this->payload($property))->assertCreated();
    }

    public function test_calendar_returns_only_unavailable_date_ranges(): void
    {
        [$property, $owner, $seeker] = $this->fixture();
        Sanctum::actingAs($seeker);
        $id = $this->postJson('/api/v1/bookings', $this->payload($property))->assertCreated()->json('data.id');
        $url = '/api/v1/properties/'.$property->id.'/calendar?start_date=2026-12-01&end_date=2026-12-10';
        $this->getJson($url)->assertOk()->assertJsonPath('data', []);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$id.'/decision', ['decision'=>'approved'])->assertOk();
        $this->postJson('/api/v1/owner/properties/'.$property->id.'/availability-blocks', [
            'start_date'=>'2026-12-05', 'end_date'=>'2026-12-07', 'reason'=>'maintenance',
        ])->assertCreated();
        $this->getJson($url)->assertOk()->assertJsonPath('data', [
            ['start_date'=>'2026-12-01', 'end_date'=>'2026-12-03'],
            ['start_date'=>'2026-12-05', 'end_date'=>'2026-12-07'],
        ]);
        $this->travel(31)->minutes();
        $this->getJson($url)->assertOk()->assertJsonPath('data', [
            ['start_date'=>'2026-12-05', 'end_date'=>'2026-12-07'],
        ]);
        $this->getJson('/api/v1/properties/'.$property->id.'/calendar?start_date=2026-12-10&end_date=2026-12-01')->assertUnprocessable();
    }

    private function confirmed(Property $property,User $owner,User $seeker): int
    {
        Sanctum::actingAs($seeker);
        $id=$this->postJson('/api/v1/bookings',$this->payload($property))->assertCreated()->json('data.id');
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/owner/bookings/'.$id.'/decision',['decision'=>'approved'])->assertOk();
        Sanctum::actingAs($seeker);
        $this->postJson('/api/v1/bookings/'.$id.'/pay',['payment_method'=>'card'])->assertOk();
        return $id;
    }
    private function payload(Property $property): array { return ['property_id'=>$property->id,'rental_period'=>'daily','duration'=>2,'start_date'=>'2026-12-01']; }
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

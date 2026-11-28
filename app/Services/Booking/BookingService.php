<?php
namespace App\Services\Booking;
use App\Enums\UserStatus;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Property;
use App\Models\User;
use App\Support\Money;
use App\Services\Activity\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class BookingService
{
    public function __construct(private readonly BookingSettings $settings,private readonly DiscountService $discounts) {}

    public function request(User $seeker,int $propertyId,array $data): Booking
    {
        return DB::transaction(function () use ($seeker,$propertyId,$data) {
            $property=Property::lockForUpdate()->findOrFail($propertyId);
            $account=User::lockForUpdate()->findOrFail($seeker->id);
            abort_unless($account->status===UserStatus::ACTIVE && $account->email_verified_at && $account->role->value==='seeker',403);
            $this->assertVisible($property);
            $price=$property->prices()->where('rental_period',$data['rental_period'])->where('is_active',true)->firstOrFail();
            $duration=(int)$data['duration'];
            if ($duration<$price->min_duration || ($price->max_duration!==null && $duration>$price->max_duration)) $this->invalid('duration','Duration is not allowed for this price.');
            if ($property->max_guests!==null && $data['guests_count']>$property->max_guests) $this->invalid('guests_count','Guest count exceeds property capacity.');
            $start=CarbonImmutable::createFromFormat('!Y-m-d',$data['start_date'],'Asia/Amman');
            $end=match($data['rental_period']) {
                'daily'=>$start->addDays($duration),'weekly'=>$start->addWeeks($duration),
                'monthly'=>$start->addMonthsNoOverflow($duration),'yearly'=>$start->addYearsNoOverflow($duration),
            };
            $checkIn=CarbonImmutable::parse($start->toDateString().' '.$property->check_in_time,'Asia/Amman')->utc();
            $checkOut=CarbonImmutable::parse($end->toDateString().' '.$property->check_out_time,'Asia/Amman')->utc();
            if ($checkIn->lte(now()) || $end->gt(CarbonImmutable::now('Asia/Amman')->startOfDay()->addYears(5)) || $checkOut->lte($checkIn)) $this->invalid('start_date','Booking must be in the future and end within five years.');
            abort_unless($property->check_out_time<=$property->check_in_time,409,'Property check-in/out times are incompatible.');
            $this->assertFree($property->id,$start->toDateString(),$end->toDateString());
            abort_if(Booking::where('seeker_id',$seeker->id)->where('property_id',$property->id)->where('status','pending')->where('expires_at','>',now())->where('start_date','<',$end->toDateString())->where('end_date','>',$start->toDateString())->exists(),409,'An overlapping request is already pending.');
            abort_if(Booking::where('seeker_id',$seeker->id)->where('status','pending')->where('expires_at','>',now())->count()>=10,409,'Too many pending requests.');
            $subtotal=Money::fils($price->price)*$duration;
            if ($subtotal>Money::MAX) $this->invalid('duration','Booking total exceeds the supported amount.');
            $settings=$this->settings->all();
            [$discount,$amount]=$this->discounts->choose($seeker,$property,$data['rental_period'],$subtotal,$data['coupon_code'] ?? null);
            $ownerDiscount=$discount?->funded_by==='owner'?$amount:0;
            $platformDiscount=$discount?->funded_by==='platform'?$amount:0;
            $gross=$subtotal-$ownerDiscount;
            $commission=Money::percent($gross,(string)$settings['commission_rate']);
            $booking=new Booking();
            $booking->forceFill([
                'booking_reference'=>'BK-'.Str::upper(Str::random(20)),
                'property_id'=>$property->id,'property_price_id'=>$price->id,'seeker_id'=>$seeker->id,'owner_id'=>$property->owner_id,
                'rental_period'=>$data['rental_period'],'duration'=>$duration,'start_date'=>$start->toDateString(),'end_date'=>$end->toDateString(),
                'check_in_at'=>$checkIn,'check_out_at'=>$checkOut,'guests_count'=>$data['guests_count'],'unit_price'=>$price->price,
                'subtotal'=>Money::jod($subtotal),'owner_discount_amount'=>Money::jod($ownerDiscount),'platform_discount_amount'=>Money::jod($platformDiscount),
                'total_amount'=>Money::jod($subtotal-$ownerDiscount-$platformDiscount),'commission_rate'=>$settings['commission_rate'],
                'commission_amount'=>Money::jod($commission),'owner_amount'=>Money::jod($gross-$commission),'status'=>'pending',
                'terms_snapshot'=>[
                    'property_title'=>$property->title,'house_rules'=>$property->house_rules,'address_details'=>$property->address_details,
                    'arrival_instructions'=>$property->arrival_instructions,'latitude'=>$property->latitude,'longitude'=>$property->longitude,
                    'payment_window_minutes'=>$settings['payment_window_minutes'],'payout_delay_hours'=>$settings['payout_delay_hours'],
                    'cancellation_policy'=>$settings['cancellation_policy'],'discount_id'=>$discount?->id,'coupon_code'=>$discount?->code,
                ],'seeker_notes'=>$data['seeker_notes'] ?? null,'expires_at'=>min(now()->addHours((int)$settings['owner_response_hours'])->toImmutable(),$checkIn),
            ])->save();
            if ($discount) $this->discounts->reserve($booking,$discount,$amount);
            app(NotificationService::class)->send($booking->owner_id,'booking_requested','New booking request','A seeker requested a booking.',['booking_id'=>$booking->id,'status'=>'pending'],'booking:'.$booking->id.':requested');
            return $booking->refresh();
        },3);
    }

    public function decide(User $owner,int $id,array $data): Booking
    {
        return $this->locked($id,'owner_id',$owner,function (Property $property,Booking $booking) use ($data) {
            if ($booking->status==='expired') return $booking;
            if ($booking->status!=='pending') {
                $alreadyDecided=($data['decision']==='rejected' && $booking->status==='rejected') || ($data['decision']==='approved' && in_array($booking->status,['awaiting_payment','confirmed','in_progress','completed'],true));
                abort_unless($alreadyDecided,409);
                if ($booking->status==='awaiting_payment' && $this->isExpired($booking)) return $this->terminate($booking,'expired');
                return $booking;
            }
            if ($this->isExpired($booking)) return $this->terminate($booking,'expired');
            if ($data['decision']==='rejected') {
                $booking->rejection_reason=$data['reason'] ?? null;
                return $this->terminate($booking,'rejected');
            }
            $account=User::whereKey($booking->seeker_id)->lockForUpdate()->first();
            if (!$account || $account->status!==UserStatus::ACTIVE || !$account->email_verified_at) {
                $booking->rejection_reason='Seeker account is unavailable.';
                return $this->terminate($booking,'rejected');
            }
            $this->assertVisible($property);
            $this->assertFree($property->id,$booking->start_date,$booking->end_date,$booking->id);
            $booking->forceFill(['status'=>'awaiting_payment','approved_at'=>now(),'expires_at'=>min(now()->addMinutes((int)$booking->terms_snapshot['payment_window_minutes'])->toImmutable(),$booking->check_in_at)])->save();
            return $booking->refresh();
        });
    }

    public function pay(User $seeker,int $id,string $method): Booking
    {
        $this->assertMock();
        return $this->locked($id,'seeker_id',$seeker,function (Property $property,Booking $booking) use ($seeker,$method) {
            if ($booking->status==='expired') return $booking;
            if ($booking->confirmed_at!==null && in_array($booking->status,['confirmed','in_progress','completed'],true)) return $booking;
            abort_unless($booking->status==='awaiting_payment',409);
            if ($this->isExpired($booking)) return $this->terminate($booking,'expired');
            $this->assertVisible($property);
            $this->assertFree($property->id,$booking->start_date,$booking->end_date,$booking->id);

            $account=User::whereKey($seeker->id)->lockForUpdate()->firstOrFail();
            abort_unless($account->status===UserStatus::ACTIVE && $account->email_verified_at && $account->role->value==='seeker',403);
            $payment=new Payment();
            $payment->forceFill(['booking_id'=>$booking->id,'user_id'=>$seeker->id,'payment_reference'=>'PAY-'.Str::upper(Str::random(20)),
                'transaction_type'=>'payment','payment_method'=>$method,'provider'=>'mock','provider_transaction_id'=>(string)Str::uuid(),
                'idempotency_key'=>'mock-charge:'.$booking->id,'amount'=>$booking->total_amount,'status'=>'succeeded','processed_at'=>now()])->save();
            $payout=new Payout();
            $payout->forceFill(['booking_id'=>$booking->id,'owner_id'=>$booking->owner_id,'payout_reference'=>'OUT-'.Str::upper(Str::random(20)),
                'gross_amount'=>Money::jod(Money::fils($booking->subtotal)-Money::fils($booking->owner_discount_amount)),
                'commission_amount'=>$booking->commission_amount,'net_amount'=>$booking->owner_amount,'status'=>'pending',
                'available_at'=>$booking->check_in_at->addHours((int)$booking->terms_snapshot['payout_delay_hours'])])->save();
            $this->discounts->mark($booking,'redeemed');
            $booking->forceFill(['status'=>'confirmed','confirmed_at'=>now(),'expires_at'=>null])->save();
            return $booking->refresh();
        });
    }

    public function cancel(User $actor,int $id,string $reason): Booking
    {
        $key=$actor->role->value==='owner'?'owner_id':'seeker_id';
        return $this->locked($id,$key,$actor,function (Property $property,Booking $booking) use ($actor,$reason) {
            if (in_array($booking->status,['cancelled','rejected','expired'],true)) return $booking;
            if (in_array($booking->status,['pending','awaiting_payment'],true)) {
                if ($this->isExpired($booking)) return $this->terminate($booking,'expired');
                $booking->forceFill(['cancellation_reason'=>$reason,'cancellation_requested_by'=>$actor->id,'cancellation_requested_at'=>now(),'cancellation_status'=>'approved','cancelled_at'=>now()]);
                return $this->terminate($booking,'cancelled');
            }
            abort_unless($booking->status==='confirmed' && $booking->check_in_at->gt(now()),409,'Paid cancellation requests must be made before check-in.');
            abort_unless($booking->terms_snapshot['cancellation_policy']==='admin_full_refund_before_check_in',409,'This booking does not allow paid cancellation.');
            if ($booking->cancellation_status==='pending') return $booking;
            $booking->forceFill(['cancellation_reason'=>$reason,'cancellation_requested_by'=>$actor->id,'cancellation_requested_at'=>now(),'cancellation_status'=>'pending','cancellation_reviewed_by'=>null,'cancellation_reviewed_at'=>null,'admin_notes'=>null])->save();
            return $booking->refresh();
        });
    }

    public function reviewCancellation(User $admin,int $id,array $data): Booking
    {
        return $this->locked($id,null,null,function (Property $property,Booking $booking) use ($admin,$data) {
            abort_unless($booking->cancellation_status==='pending' && in_array($booking->status,['confirmed','in_progress','completed'],true),409);
            if ($data['decision']==='approved') {
                $this->assertMock();
                $payout=$booking->payout()->lockForUpdate()->firstOrFail();
                abort_unless(in_array($payout->status,['pending','on_hold'],true),409);
                $charge=$booking->payments()->where('transaction_type','payment')->where('status','succeeded')->firstOrFail();
                (new Payment())->forceFill(['booking_id'=>$booking->id,'user_id'=>$booking->seeker_id,'parent_payment_id'=>$charge->id,
                    'payment_reference'=>'REF-'.Str::upper(Str::random(20)),'transaction_type'=>'refund','payment_method'=>$charge->payment_method,
                    'provider'=>'mock','provider_transaction_id'=>(string)Str::uuid(),'idempotency_key'=>'mock-refund:'.$booking->id,
                    'amount'=>$charge->amount,'status'=>'succeeded','processed_by'=>$admin->id,'processed_at'=>now()])->save();
                $payout->forceFill(['status'=>'cancelled','refund_amount'=>$payout->gross_amount,'net_amount'=>'0.000','processed_by'=>$admin->id,'processed_at'=>now()])->save();
                $booking->forceFill(['status'=>'cancelled','cancelled_at'=>now(),'refund_amount'=>$charge->amount]);
                $this->discounts->mark($booking,'released');
            }
            $booking->forceFill(['cancellation_status'=>$data['decision'],'cancellation_reviewed_by'=>$admin->id,'cancellation_reviewed_at'=>now(),'admin_notes'=>$data['admin_notes'] ?? null])->save();
            return $booking->refresh();
        });
    }

    public function advance(int $id): void
    {
        $this->locked($id,null,null,function (Property $property,Booking $booking) {
            if (in_array($booking->status,['pending','awaiting_payment'],true) && $this->isExpired($booking)) $this->terminate($booking,'expired');
            if (in_array($booking->status,['confirmed','in_progress'],true) && $booking->check_out_at->lte(now())) {
                $booking->forceFill(['status'=>'completed','completed_at'=>now()])->save();
            } elseif ($booking->status==='confirmed' && $booking->check_in_at->lte(now())) {
                $booking->forceFill(['status'=>'in_progress'])->save();
            }
            if (in_array($booking->status,['in_progress','completed'],true) && $booking->cancellation_status!=='pending' && $this->mockEnabled()) {
                $payout=$booking->payout()->lockForUpdate()->first();
                if ($payout && in_array($payout->status,['pending','on_hold'],true) && $payout->available_at->lte(now())) {
                    $owner=User::whereKey($booking->owner_id)->lockForUpdate()->first();
                    if (!$owner || $owner->status!==UserStatus::ACTIVE) {
                        if ($payout->status!=='on_hold') $payout->forceFill(['status'=>'on_hold','failure_reason'=>'Owner account is not active.'])->save();
                    } else {
                        $payout->forceFill(['status'=>'paid','provider_reference'=>(string)Str::uuid(),'processed_at'=>now(),'failure_reason'=>null])->save();
                    }
                }
            }
            return $booking;
        });
    }

    public function free(int $propertyId,string $start,string $end,?int $ignore=null): bool
    {
        $bookings=Booking::query()->blocking()->where('property_id',$propertyId)->where('start_date','<',$end)->where('end_date','>',$start);
        if ($ignore!==null) $bookings->where('id','<>',$ignore);
        return !$bookings->exists() && !AvailabilityBlock::where('property_id',$propertyId)->where('start_date','<',$end)->where('end_date','>',$start)->exists();
    }
    public function assertFree(int $propertyId,string $start,string $end,?int $ignore=null): void
    {
        $bookings=Booking::query()->blocking()->where('property_id',$propertyId)->where('start_date','<',$end)->where('end_date','>',$start);
        if ($ignore!==null) $bookings->where('id','<>',$ignore);
        abort_if($bookings->lockForUpdate()->first(['id']) || AvailabilityBlock::where('property_id',$propertyId)->where('start_date','<',$end)->where('end_date','>',$start)->lockForUpdate()->first(['id']),409,'Requested dates are unavailable.');
    }
    private function locked(int $id,?string $key,?User $actor,callable $callback): Booking
    {
        $query=Booking::query();
        if ($key!==null) $query->where($key,$actor->id);
        $propertyId=$query->findOrFail($id,['id','property_id'])->property_id;
        return DB::transaction(function () use ($propertyId,$id,$key,$actor,$callback) {
            $property=Property::withTrashed()->lockForUpdate()->findOrFail($propertyId);
            $query=Booking::query()->where('property_id',$propertyId);
            if ($key!==null) $query->where($key,$actor->id);
            $booking=$query->lockForUpdate()->findOrFail($id);
            $oldStatus=$booking->status;
            $oldCancellation=$booking->cancellation_status;
            $result=$callback($property,$booking);
            if ($result->status!==$oldStatus || $result->cancellation_status!==$oldCancellation) {
                foreach ([$result->seeker_id,$result->owner_id] as $recipient) {
                    app(NotificationService::class)->send($recipient,'booking_updated','Booking update','Your booking status is '.$result->status.'.',['booking_id'=>$result->id,'status'=>$result->status,'cancellation_status'=>$result->cancellation_status]);
                }
            }
            return $result;
        },3);
    }
    private function terminate(Booking $booking,string $status): Booking
    {
        $booking->forceFill(['status'=>$status,'expires_at'=>null])->save();
        $this->discounts->mark($booking,'released');
        return $booking->refresh();
    }
    private function isExpired(Booking $booking): bool { return $booking->expires_at===null || $booking->expires_at->lte(now()) || $booking->check_in_at->lte(now()); }
    private function assertVisible(Property $property): void { abort_unless(!$property->trashed() && Property::visible()->whereKey($property->id)->exists(),409,'Property is unavailable.'); }
    private function mockEnabled(): bool { return app()->environment(['local','testing']) && (bool)config('booking.mock_payments'); }
    private function assertMock(): void { abort_unless($this->mockEnabled(),403,'Mock payments are disabled.'); }
    private function invalid(string $field,string $message): never { throw ValidationException::withMessages([$field=>[$message]]); }
}

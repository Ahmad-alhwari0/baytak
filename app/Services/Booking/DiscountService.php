<?php
namespace App\Services\Booking;
use App\Models\Booking;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\Property;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class DiscountService
{
    // Called inside the booking transaction, after the property is locked.
    public function choose(User $seeker,Property $property,string $period,int $subtotal,?string $code): array
    {
        $query=Discount::query()->where('is_active',true)->where('starts_at','<=',now())->where('ends_at','>',now())
            ->where(fn ($q) => $q->whereNull('rental_period')->orWhere('rental_period',$period))
            ->where(fn ($q) => $q->where('scope','platform')->orWhere(fn ($q) => $q->where('scope','property')->where('property_id',$property->id))->orWhere(fn ($q) => $q->where('scope','owner_properties')->where('created_by',$property->owner_id)));
        if ($code!==null) $query->where('code',Str::upper(trim($code))); else $query->whereNull('code');
        $best=null; $amount=0;
        foreach ($query->orderBy('id')->lockForUpdate()->get() as $discount) {
            if ($discount->funded_by==='owner' && (int)$discount->created_by!==(int)$property->owner_id) continue;
            if ($discount->minimum_amount!==null && $subtotal<Money::fils($discount->minimum_amount)) continue;
            if ($discount->first_booking_only && (Booking::where('seeker_id',$seeker->id)->whereNotNull('confirmed_at')->lockForUpdate()->first(['id']) || DiscountRedemption::where('user_id',$seeker->id)->where('status','reserved')->whereIn('discount_id',Discount::where('first_booking_only',true)->select('id'))->lockForUpdate()->first(['id']))) continue;
            $used=DiscountRedemption::where('discount_id',$discount->id)->whereIn('status',['reserved','redeemed']);
            // Locking reads ensure a fresh view of redemption usage under MariaDB REPEATABLE READ.
            if ($discount->usage_limit!==null && (clone $used)->orderBy('id')->offset((int)$discount->usage_limit-1)->lockForUpdate()->first(['id'])) continue;
            $userLimit=$discount->first_booking_only ? 1 : $discount->per_user_limit;
            if ($userLimit!==null && (clone $used)->where('user_id',$seeker->id)->orderBy('id')->offset((int)$userLimit-1)->lockForUpdate()->first(['id'])) continue;
            $candidate=$discount->discount_type==='percentage'?Money::percent($subtotal,$discount->value):Money::fils($discount->value);
            if ($discount->maximum_discount!==null) $candidate=min($candidate,Money::fils($discount->maximum_discount));
            $candidate=min($candidate,max(0,$subtotal-1));
            if ($candidate>$amount) { $best=$discount; $amount=$candidate; }
        }
        if ($code!==null && !$best) throw ValidationException::withMessages(['coupon_code'=>['Coupon is not available for this booking.']]);
        return [$best,$amount];
    }
    public function reserve(Booking $booking,Discount $discount,int $amount): void
    {
        (new DiscountRedemption())->forceFill(['booking_id'=>$booking->id,'discount_id'=>$discount->id,'user_id'=>$booking->seeker_id,'amount'=>Money::jod($amount),'status'=>'reserved','reserved_at'=>now()])->save();
    }
    public function mark(Booking $booking,string $status): void
    {
        $redemption=$booking->redemption()->first();
        if (!$redemption) return;
        // Consistent order: property -> booking -> discount -> redemption.
        Discount::whereKey($redemption->discount_id)->lockForUpdate()->firstOrFail();
        $redemption=$booking->redemption()->lockForUpdate()->firstOrFail();
        if ($redemption->status==='reserved' || ($redemption->status==='redeemed' && $status==='released')) {
            $redemption->forceFill(['status'=>$status,$status==='redeemed'?'redeemed_at':'released_at'=>now()])->save();
        }
    }
}

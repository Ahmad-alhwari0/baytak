<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data=$this->resource->only(['id','booking_reference','property_id','property_price_id','owner_id','seeker_id','rental_period','duration','start_date','end_date','check_in_at','check_out_at','guests_count','unit_price','subtotal','owner_discount_amount','platform_discount_amount','total_amount','commission_rate','commission_amount','owner_amount','refund_amount','status','expires_at','approved_at','confirmed_at','completed_at','cancelled_at','seeker_notes','rejection_reason','cancellation_reason','cancellation_status','created_at']);
        $terms=$this->resource->terms_snapshot;
        $data['currency']='JOD';
        $data['property_title']=$terms['property_title'] ?? null;
        $data['house_rules']=$terms['house_rules'] ?? null;
        $data['cancellation_policy']=$terms['cancellation_policy'] ?? null;
        if ($request->user()->role->value!=='seeker' || in_array($this->resource->status,['confirmed','in_progress','completed'],true)) {
            foreach (['address_details','arrival_instructions','latitude','longitude'] as $field) $data[$field]=$terms[$field] ?? null;
        }
        if ($request->user()->role->value==='admin') $data['admin_notes']=$this->resource->admin_notes;
        return $data;
    }
}

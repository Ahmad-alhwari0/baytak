<?php
namespace App\Services\Activity;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
class DashboardService
{
    public function summary(?int $ownerId,int $days): array
    {
        $property=DB::table('properties')->whereNull('deleted_at');
        $booking=DB::table('bookings');
        $payout=DB::table('payouts')->where('currency','JOD');
        $views=DB::table('property_daily_views as v')->join('properties as p','p.id','=','v.property_id');
        $visible=Property::visible();
        if ($ownerId!==null) {
            $property->where('owner_id',$ownerId); $booking->where('owner_id',$ownerId); $payout->where('owner_id',$ownerId);
            $views->where('p.owner_id',$ownerId); $visible->where('owner_id',$ownerId);
        }
        $series=(clone $views)->whereBetween('view_date',[now('Asia/Amman')->subDays($days-1)->toDateString(),now('Asia/Amman')->toDateString()])->selectRaw('view_date, SUM(views_count) AS total')->groupBy('view_date')->orderBy('view_date')->pluck('total','view_date');
        $timeline=[];
        for ($i=$days-1;$i>=0;$i--) {
            $day=now('Asia/Amman')->subDays($i)->toDateString(); $timeline[]=['date'=>$day,'views'=>(int)($series[$day]??0)];
        }
        $result=[
            'currency'=>'JOD','mock_payments'=>true,
            'properties'=>['total'=>(clone $property)->count(),'visible'=>$visible->count(),'by_status'=>$this->counts($property,'status',Property::STATUSES)],
            'bookings'=>['total'=>(clone $booking)->count(),'by_status'=>$this->counts($booking,'status',Booking::STATUSES)],
            'payouts'=>['paid'=>$this->amount((clone $payout)->where('status','paid'),'net_amount'),'pending'=>$this->amount((clone $payout)->whereIn('status',['pending','available','processing','on_hold','failed']),'net_amount')],
            'analytics'=>['days'=>$days,'detail_views'=>array_sum(array_column($timeline,'views')),'daily_views'=>$timeline],
            'recent_bookings'=>(clone $booking)->latest('id')->limit(10)->get(['id','booking_reference','property_id','status','total_amount','start_date','end_date','created_at']),
        ];
        if ($ownerId===null) {
            $users=DB::table('users')->whereNull('deleted_at');
            $payments=DB::table('payments')->where('status','succeeded')->where('currency','JOD');
            $result['users']=['total'=>(clone $users)->count(),'verified'=>(clone $users)->whereNotNull('email_verified_at')->count(),'by_role'=>$this->counts($users,'role',['seeker','owner','admin']),'by_status'=>$this->counts($users,'status',['active','suspended','banned'])];
            $result['moderation']=['identity_pending'=>DB::table('identity_verifications')->whereIn('status',['pending','under_review'])->count(),'property_pending'=>(clone $property)->where('status','pending_review')->count(),'review_pending'=>Review::where('status','pending')->count(),'reply_pending'=>Review::where('owner_reply_status','pending')->count()];
            $result['payments']=['charges'=>$this->amount((clone $payments)->where('transaction_type','payment'),'amount'),'refunds'=>$this->amount((clone $payments)->where('transaction_type','refund'),'amount'),'booking_commission'=>$this->amount((clone $booking)->whereIn('status',['confirmed','in_progress','completed']),'commission_amount'),'platform_discounts'=>$this->amount((clone $booking)->whereIn('status',['confirmed','in_progress','completed']),'platform_discount_amount')];
            $result['recent_activity']=DB::table('audit_logs')->latest('id')->limit(15)->get(['id','user_id','action','auditable_type','auditable_id','created_at']);
        }
        return $result;
    }
    private function counts(Builder $query,string $field,array $values): array
    {
        $counts=(clone $query)->selectRaw($field.', COUNT(*) AS total')->groupBy($field)->pluck('total',$field);
        $result=[]; foreach ($values as $value) $result[$value]=(int)($counts[$value]??0); return $result;
    }
    private function amount(Builder $query,string $field): string
    {
        return (string)(clone $query)->selectRaw('CAST(COALESCE(SUM('.$field.'),0) AS DECIMAL(24,3)) AS total')->value('total');
    }
}

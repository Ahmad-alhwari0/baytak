<?php
namespace App\Services\Activity;
use Illuminate\Support\Facades\DB;
class PropertyViewService
{
    public function record(int $propertyId): void
    {
        DB::table('property_daily_views')->upsert([
            ['property_id'=>$propertyId,'view_date'=>now('Asia/Amman')->toDateString(),'views_count'=>1,'created_at'=>now(),'updated_at'=>now()],
        ],['property_id','view_date'],['views_count'=>DB::raw('views_count + 1'),'updated_at'=>now()]);
    }
}

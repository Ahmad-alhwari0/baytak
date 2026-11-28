<?php
namespace App\Services\Search;
use App\Models\Favorite;
use App\Models\Property;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\Activity\NotificationService;
class PropertyAlertService
{
    public function __construct(private SearchService $search,private NotificationService $notices) {}
    public function published(Property $property,array $drops,string $eventKey): void
    {
        $validDrops=[];
        foreach ($drops as $period=>$drop) {
            // Ignore delayed jobs if the new price is no longer current.
            if ($property->prices()->where('is_active',true)->where('rental_period',$period)->where('price',$drop['new'])->exists()) $validDrops[$period]=$drop;
        }
        SavedSearch::where('is_active',true)->where(fn ($q)=>$q->where('alerts_enabled',true)->orWhere('price_drop_alert_enabled',true))->chunkById(100,function ($searches) use ($property,$validDrops,$eventKey) {
            foreach ($searches as $s) {
                if (!$this->eligible($s->user_id)) continue;
                $match=$this->search->query($s->filters,$s->minimum_match_score)->whereKey($property->id)->first();
                if (!$match) continue;
                if ($s->alerts_enabled) $this->notices->send($s->user_id,'saved_search_match','New matching property','A property matches your saved search.',['property_id'=>$property->id,'saved_search_id'=>$s->id,'match_score'=>(int)$match->match_score],'match:'.$s->id.':'.$property->id,true);
                if ($s->price_drop_alert_enabled) foreach ($validDrops as $period=>$drop) {
                    if ($s->rental_period===null || $s->rental_period===$period) $this->priceNotice($s->user_id,$property->id,$period,$drop,$eventKey);
                }
                $s->last_matched_at=now(); $s->save();
            }
        });
        foreach ($validDrops as $period=>$drop) {
            Favorite::where('property_id',$property->id)->where('price_drop_alert_enabled',true)->where('watched_rental_period',$period)->chunkById(100,function ($favorites) use ($property,$period,$drop,$eventKey) {
                foreach ($favorites as $f) if ($this->eligible($f->user_id)) $this->priceNotice($f->user_id,$property->id,$period,$drop,$eventKey);
            });
        }
    }
    private function eligible(int $id): bool { return User::whereKey($id)->where('status','active')->whereNotNull('email_verified_at')->exists(); }
    private function priceNotice(int $user,int $property,string $period,array $drop,string $eventKey): void
    {
        $this->notices->send($user,'price_drop','Property price decreased','A property you follow has a lower rental price.',['property_id'=>$property,'rental_period'=>$period,'old_price'=>$drop['old'],'new_price'=>$drop['new']],'price:'.$property.':'.$period.':'.$eventKey,true);
    }
}

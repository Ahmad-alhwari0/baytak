<?php
namespace App\Services\Search;
use App\Models\Property;
use App\Models\Location;
use App\Models\Amenity;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class SearchService
{
    public function filters(array $input): array
    {
        $rules=[
            'location_id'=>['sometimes','integer',Rule::exists('locations','id')->where('is_active',true)],
            'property_type'=>['sometimes',Rule::in(Property::TYPES)],
            'furnishing_status'=>['sometimes',Rule::in(['furnished','unfurnished','semi_furnished'])],
            'rental_period'=>['required_with:min_price,max_price',Rule::in(Property::PERIODS)],
            'min_price'=>['sometimes','numeric','min:0','max:999999999','decimal:0,3'],
            'max_price'=>['sometimes','numeric','min:0','max:999999999','decimal:0,3',...(isset($input['min_price'])?['gte:min_price']:[])],
            'bedrooms'=>['sometimes','integer','between:0,100'],
            'max_guests'=>['sometimes','integer','between:1,1000'],
            'amenity_ids'=>['sometimes','array','max:20'],'amenity_ids.*'=>['integer','distinct',Rule::exists('amenities','id')->where('is_active',true)],
            'latitude'=>['required_with:longitude,radius_km','numeric','between:29,34'],
            'longitude'=>['required_with:latitude,radius_km','numeric','between:34,40'],
            'radius_km'=>['required_with:latitude,longitude','numeric','between:1,100'],
        ];
        $data=Validator::make($input,$rules)->validate();
        foreach (['location_id','bedrooms','max_guests'] as $key) if (isset($data[$key])) $data[$key]=(int)$data[$key];
        foreach (['min_price','max_price'] as $key) if (isset($data[$key])) $data[$key]=number_format((float)$data[$key],3,'.','');
        foreach (['latitude','longitude','radius_km'] as $key) if (isset($data[$key])) $data[$key]=number_format((float)$data[$key],$key==='radius_km'?2:7,'.','');
        if (isset($data['amenity_ids'])) {
            $data['amenity_ids']=array_map('intval',$data['amenity_ids']); sort($data['amenity_ids']);
            if (!$data['amenity_ids']) unset($data['amenity_ids']);
        }
        if (!$data) throw ValidationException::withMessages(['filters'=>['Provide at least one supported property search criterion.']]);
        ksort($data);
        return $data;
    }
    public function query(array $filters,int $threshold=75)
    {
        // Hard constraints: location, property category, rental period, budget, geography and occupancy.
        // Soft criteria: bedrooms, furnishing, amenities. Equal weights per criterion.
        $q=Property::visible()->select('properties.*');
        $hard=0; $soft=[]; $bindings=[];
        if (isset($filters['location_id'])) {
            $id=$filters['location_id']; $q->whereHas('location',fn ($l)=>$l->where(fn ($x)=>$x->where('id',$id)->orWhere('parent_id',$id))); $hard++;
        }
        if (isset($filters['property_type'])) { $q->where('properties.property_type',$filters['property_type']); $hard++; }
        if (isset($filters['max_guests'])) { $q->where('properties.max_guests','>=',$filters['max_guests']); $hard++; }
        if (isset($filters['rental_period'])) {
            $q->whereHas('prices',function ($p) use ($filters) {
                $p->where('is_active',true)->where('rental_period',$filters['rental_period']);
                if (isset($filters['min_price'])) $p->where('price','>=',$filters['min_price']);
                if (isset($filters['max_price'])) $p->where('price','<=',$filters['max_price']);
            }); $hard++;
        }
        if (isset($filters['latitude'],$filters['longitude'],$filters['radius_km'])) {
            // Use public area coordinates, never the private property's precise pin.
            $q->whereHas('location',fn ($l)=>$l->whereNotNull('latitude')->whereNotNull('longitude')->whereRaw('6371 * ACOS(LEAST(1,GREATEST(-1,COS(RADIANS(?))*COS(RADIANS(latitude))*COS(RADIANS(longitude)-RADIANS(?))+SIN(RADIANS(?))*SIN(RADIANS(latitude))))) <= ?',[$filters['latitude'],$filters['longitude'],$filters['latitude'],$filters['radius_km']]));
            $hard++;
        }
        if (isset($filters['bedrooms'])) { $soft[]='CASE WHEN properties.bedrooms >= ? THEN 1 ELSE 0 END'; $bindings[]=$filters['bedrooms']; }
        if (isset($filters['furnishing_status'])) { $soft[]='CASE WHEN properties.furnishing_status = ? THEN 1 ELSE 0 END'; $bindings[]=$filters['furnishing_status']; }
        foreach ($filters['amenity_ids']??[] as $id) {
            $soft[]='CASE WHEN EXISTS (SELECT 1 FROM property_amenities pa JOIN amenities a ON a.id=pa.amenity_id WHERE pa.property_id=properties.id AND pa.amenity_id=? AND a.is_active=1) THEN 1 ELSE 0 END'; $bindings[]=$id;
        }
        $count=max(1,$hard+count($soft));
        $expr=implode(' + ',[(string)$hard,...$soft]);
        // Bind every user/AI value. Only hard-coded SQL expressions are interpolated.
        return $q->selectRaw('ROUND(100.0 * ('.$expr.') / '.$count.') AS match_score',$bindings)
            ->whereRaw('(100.0 * ('.$expr.') / '.$count.') >= ?',array_merge($bindings,[$threshold]));
    }
    public function results(array $filters,int $threshold,int $perPage)
    {
        return $this->query($filters,$threshold)->with(['location','images','prices'=>fn ($p)=>$p->where('is_active',true),'amenities'=>fn ($a)=>$a->where('amenities.is_active',true)])->orderByDesc('match_score')->latest('published_at')->latest('id')->paginate($perPage);
    }
    public function save(User $user,array $data,?int $id=null): SavedSearch
    {
        return DB::transaction(function () use ($user,$data,$id) {
            User::lockForUpdate()->findOrFail($user->id);
            $search=$id===null?new SavedSearch():SavedSearch::where('user_id',$user->id)->findOrFail($id);
            $filters=$data['filters']??$search->filters;
            $hash=hash('sha256',json_encode($filters,JSON_THROW_ON_ERROR));
            $exists=SavedSearch::where('user_id',$user->id)->where('filters_hash',$hash);
            if ($id!==null) $exists->where('id','!=',$id);
            abort_if($exists->exists(),409,'This search already exists.');
            if ($id===null) abort_if(SavedSearch::where('user_id',$user->id)->count()>=config('baytak_ai.max_saved_searches'),409,'Saved search limit reached.');
            $search->forceFill(['user_id'=>$user->id,'name'=>$data['name']??$search->name,'search_type'=>$data['search_type']??$search->search_type??'manual','original_query'=>array_key_exists('original_query',$data)?$data['original_query']:$search->original_query,'filters'=>$filters,'filters_hash'=>$hash,'minimum_match_score'=>$data['minimum_match_score']??$search->minimum_match_score??config('baytak_ai.minimum_match_score'),'alerts_enabled'=>$data['alerts_enabled']??$search->alerts_enabled??true,'price_drop_alert_enabled'=>$data['price_drop_alert_enabled']??$search->price_drop_alert_enabled??true,'is_active'=>$data['is_active']??$search->is_active??true]);
            foreach (['location_id','property_type','rental_period','min_price','max_price','latitude','longitude','radius_km'] as $field) $search->{$field}=$filters[$field]??null;
            $search->save(); return $search->refresh();
        },3);
    }
}

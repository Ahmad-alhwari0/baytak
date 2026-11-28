<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\Favorite;
use App\Models\Property;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $page=Favorite::where('user_id',$request->user()->id)->whereHas('property',fn ($q)=>$q->visible())->with(['property.location','property.images','property.prices'=>fn ($q)=>$q->where('is_active',true),'property.amenities'=>fn ($q)=>$q->where('amenities.is_active',true)])->latest('id')->paginate($data['per_page']??15);
        return ApiResponse::success(PaginatedResponse::data($page,$page->getCollection()->map(fn ($f)=>['id'=>$f->id,'price_drop_alert_enabled'=>$f->price_drop_alert_enabled,'watched_rental_period'=>$f->watched_rental_period,'property'=>PropertyResource::make($f->property)->resolve($request)])->values()->all()));
    }
    public function store(Request $request,int $property)
    {
        $data=$request->validate(['price_drop_alert_enabled'=>['sometimes','boolean'],'watched_rental_period'=>['nullable',Rule::in(Property::PERIODS)]]);
        $record=DB::transaction(function () use ($request,$property,$data) {
            $p=Property::visible()->lockForUpdate()->findOrFail($property);
            $favorite=Favorite::where('user_id',$request->user()->id)->where('property_id',$property)->first() ?? new Favorite();
            $favorite->forceFill(['user_id'=>$request->user()->id,'property_id'=>$property]);
            if (array_key_exists('price_drop_alert_enabled',$data)) $favorite->price_drop_alert_enabled=(bool)$data['price_drop_alert_enabled'];
            if (array_key_exists('watched_rental_period',$data)) $favorite->watched_rental_period=$data['watched_rental_period'];
            if (!$favorite->exists && $favorite->price_drop_alert_enabled===null) $favorite->price_drop_alert_enabled=false;
            if ($favorite->price_drop_alert_enabled) abort_unless($favorite->watched_rental_period && $p->prices()->where('rental_period',$favorite->watched_rental_period)->where('is_active',true)->exists(),422,'Choose an active rental period for price alerts.');
            $favorite->save();
            return $favorite->refresh();
        },3);
        return ApiResponse::success($record->only(['id','property_id','price_drop_alert_enabled','watched_rental_period']));
    }
    public function destroy(Request $request,int $property)
    {
        Favorite::where('user_id',$request->user()->id)->where('property_id',$property)->delete();
        return ApiResponse::success(message:'Favorite removed.');
    }
}

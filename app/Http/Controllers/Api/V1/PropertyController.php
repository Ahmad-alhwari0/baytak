<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use App\Services\Activity\PropertyViewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
class PropertyController extends Controller
{
    public function locations()
    {
        return ApiResponse::success(Location::available()->orderBy('name_en')->get());
    }
    public function amenities(Request $request)
    {
        $data=$request->validate(['property_type'=>['sometimes',Rule::in(Property::TYPES)]]);
        $query=Amenity::where('is_active',true);
        if (isset($data['property_type'])) {
            $query->forPropertyType($data['property_type']);
        }
        return ApiResponse::success($query->orderBy('name_en')->get());
    }
    public function index(Request $request)
    {
        $data=$request->validate([
            'q'=>['sometimes','nullable','string','max:100'],
            'location_id'=>['sometimes','integer','exists:locations,id'],
            'property_type'=>['sometimes',Rule::in(Property::TYPES)],
            'furnishing_status'=>['sometimes',Rule::in(['furnished','unfurnished','semi_furnished'])],
            'rental_period'=>['required_with:min_price,max_price',Rule::in(Property::PERIODS)],
            'min_price'=>['sometimes','numeric','min:0'],
            'max_price'=>['sometimes','numeric','min:0',...($request->filled('min_price')?['gte:min_price']:[])],
            'bedrooms'=>['sometimes','integer','min:0','max:100'],
            'latitude'=>['required_with:longitude,radius_km','numeric','between:29,34'],
            'longitude'=>['required_with:latitude,radius_km','numeric','between:34,40'],
            'radius_km'=>['required_with:latitude,longitude','numeric','between:1,100'],
            'amenity_ids'=>['sometimes','array','max:20'],'amenity_ids.*'=>['integer','distinct','exists:amenities,id'],
            'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1'],
        ]);
        $query=$this->visible();
        if (!empty($data['q'])) {
            $term=addcslashes($data['q'],'%_\\');
            $query->where(fn ($q) => $q->where('title','like','%'.$term.'%')->orWhere('description','like','%'.$term.'%'));
        }
        if (isset($data['location_id'])) $query->whereHas('location',fn ($q) => $q->where(fn ($l) => $l->where('id',$data['location_id'])->orWhere('parent_id',$data['location_id'])));
        foreach (['property_type','furnishing_status'] as $field) if (isset($data[$field])) $query->where($field,$data[$field]);
        if (isset($data['bedrooms'])) $query->where('bedrooms','>=',$data['bedrooms']);
        if (isset($data['latitude'], $data['longitude'], $data['radius_km'])) {
            $query->nearCoordinates($data['latitude'], $data['longitude'], $data['radius_km']);
        }
        if (isset($data['rental_period'])) $query->whereHas('prices',function ($q) use ($data) {
            $q->where('is_active',true)->where('rental_period',$data['rental_period']);
            if (isset($data['min_price'])) $q->where('price','>=',$data['min_price']);
            if (isset($data['max_price'])) $q->where('price','<=',$data['max_price']);
        });
        foreach ($data['amenity_ids'] ?? [] as $id) $query->whereHas('amenities',fn ($q) => $q->where('amenities.id',$id)->where('amenities.is_active',true));
        $page=$query->latest('published_at')->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(PaginatedResponse::data(
            $page,
            PropertyResource::collection($page->getCollection())->resolve($request)
        ));
    }
    public function show(Request $request,int $property)
    {
        $model=$this->visible()->findOrFail($property);
        app(PropertyViewService::class)->record($model->id);
        return ApiResponse::success(PropertyResource::make($model)->resolve($request));
    }
    public function image(int $property,int $image)
    {
        $photo=Property::visible()->findOrFail($property)->images()->findOrFail($image);
        return $this->photoResponse($photo->image_path);
    }
    public function privateImage(Request $request,int $property,int $image)
    {
        $query=Property::query();
        if ($request->user()->role->value!=='admin') $query->where('owner_id',$request->user()->id);
        $photo=$query->findOrFail($property)->images()->findOrFail($image);
        return $this->photoResponse($photo->image_path);
    }
    private function photoResponse(string $path)
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'property-photo.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function visible()
    {
        return Property::visible()->withPublicDetails();
    }
}

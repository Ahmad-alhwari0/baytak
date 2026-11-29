<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Requests\PropertyRequest;
use App\Http\Resources\PrivatePropertyResource;
use App\Models\Property;
use App\Services\Property\PropertyService;
use App\Support\ApiResponse;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class OwnerPropertyController extends Controller
{
    public function __construct(private readonly PropertyService $service) {}
    public function phone(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/\A(?:\+962|0)7[0-9]{8}\z/'],
        ]);
        $user = $request->user();
        $user->phone = PhoneNumber::normalizeAndCheck($data['phone'], $user->id);
        PhoneNumber::save($user);
        return ApiResponse::success(['phone'=>$user->phone], 'Phone saved. Phone verification is not implemented yet.');
    }
    public function index(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes',Rule::in(Property::STATUSES)],'per_page'=>['sometimes','integer','between:1,50']]);
        $query=Property::where('owner_id',$request->user()->id)->with(PropertyService::RELATIONS);
        if (isset($data['status'])) $query->where('status',$data['status']);
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>PrivatePropertyResource::collection($page->getCollection())->resolve($request),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function show(Request $request,int $property)
    {
        $model=Property::where('owner_id',$request->user()->id)->with(PropertyService::RELATIONS)->findOrFail($property);
        return $this->result($request,$model);
    }
    public function store(PropertyRequest $request)
    {
        return $this->result($request,$this->service->create($request->user(),$request->validated()),201);
    }
    public function update(PropertyRequest $request,int $property)
    {
        return $this->result($request,$this->service->update($request->user(),$property,$request->validated()));
    }
    public function prices(Request $request,int $property)
    {
        $data=$request->validate([
            'prices'=>['required','array','min:1','max:4'],
            'prices.*'=>['required','array:rental_period,price,min_duration,max_duration'],
            'prices.*.rental_period'=>['required','distinct',Rule::in(Property::PERIODS)],
            'prices.*.price'=>['required','numeric','min:0.001','max:999999999.999','decimal:0,3'],
            'prices.*.min_duration'=>['sometimes','integer','between:1,3650'],
            'prices.*.max_duration'=>['nullable','integer','between:1,3650'],
        ]);
        return $this->result($request,$this->service->setPrices($request->user(),$property,$data['prices']));
    }
    public function addImage(Request $request,int $property)
    {
        $request->validate(['image'=>['required','image','mimes:jpg,jpeg,png','max:5120','dimensions:max_width=4000,max_height=4000'],'is_primary'=>['sometimes','boolean']]);
        return $this->result($request,$this->service->addImage($request->user(),$property,$request->file('image'),$request->boolean('is_primary')),201);
    }
    public function primaryImage(Request $request,int $property,int $image)
    {
        return $this->result($request,$this->service->primaryImage($request->user(),$property,$image));
    }
    public function deleteImage(Request $request,int $property,int $image)
    {
        return $this->result($request,$this->service->deleteImage($request->user(),$property,$image));
    }
    public function submit(Request $request,int $property)
    {
        $data=$request->validate(['document'=>['required','image','mimes:jpg,jpeg,png','max:5120'],'document_type'=>['required',Rule::in(['title_deed'])]]);
        return $this->result($request,$this->service->submit($request->user(),$property,$request->file('document'),$data['document_type']));
    }
    public function unpublish(Request $request,int $property)
    {
        return $this->result($request,$this->service->unpublish($request->user(),$property));
    }
    public function destroy(Request $request,int $property)
    {
        $this->service->archive($request->user(),$property);
        return ApiResponse::success(message:'Property archived.');
    }
    private function result(Request $request,Property $model,int $status=200)
    {
        return ApiResponse::success(PrivatePropertyResource::make($model)->resolve($request),status:$status);
    }
}

<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\PrivatePropertyResource;
use App\Models\Property;
use App\Services\Property\PropertyService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AdminPropertyController extends Controller
{
    public function __construct(private readonly PropertyService $service) {}
    public function index(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes',Rule::in(Property::STATUSES)],'owner_id'=>['sometimes','integer'],'per_page'=>['sometimes','integer','between:1,50'],'q'=>['sometimes','nullable','string','max:100']]);
        $query=Property::with(PropertyService::RELATIONS);
        foreach (['status','owner_id'] as $field) if (isset($data[$field])) $query->where($field,$data[$field]);
        if (!empty($data['q'])) $query->where('title','like','%'.addcslashes($data['q'],'%_\\').'%');
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>PrivatePropertyResource::collection($page->getCollection())->resolve($request),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function show(Request $request,int $property)
    {
        return $this->result($request,Property::with(PropertyService::RELATIONS)->findOrFail($property));
    }
    public function review(Request $request,int $property)
    {
        $data=$request->validate([
            'decision'=>['required','in:approved,rejected'],
            'rejection_reason'=>['required_if:decision,rejected','nullable','string','max:1000'],
            'admin_notes'=>['nullable','string','max:2000'],
            'document_number'=>['nullable','string','max:100'],
            'expires_at'=>['nullable','date_format:Y-m-d','after_or_equal:'.now('Asia/Amman')->toDateString()],
        ]);
        return $this->result($request,$this->service->review($request->user(),$property,$data));
    }
    public function suspend(Request $request,int $property)
    {
        $data=$request->validate(['reason'=>['required','string','max:1000']]);
        return $this->result($request,$this->service->suspend($request->user(),$property,$data['reason']));
    }
    public function restore(Request $request,int $property)
    {
        return $this->result($request,$this->service->restoreSuspended($request->user(),$property));
    }
    private function result(Request $request,Property $property)
    {
        return ApiResponse::success(PrivatePropertyResource::make($property)->resolve($request));
    }
}

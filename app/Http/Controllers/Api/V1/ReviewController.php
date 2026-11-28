<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Property;
use App\Models\Review;
use App\Services\Community\ReviewService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}
    public function index(Request $request,int $property)
    {
        Property::visible()->findOrFail($property);
        $data=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $page=Review::where('property_id',$property)->where('status','published')->latest('published_at')->latest('id')->paginate($data['per_page']??15);
        return ApiResponse::success(PaginatedResponse::data($page,ReviewResource::collection($page->getCollection())->resolve($request)));
    }
    public function mine(Request $request)
    {
        $data=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $q=Review::query();
        if ($request->user()->role->value==='owner') $q->whereHas('property',fn ($p)=>$p->where('owner_id',$request->user()->id))->where('status','published');
        else $q->where('seeker_id',$request->user()->id);
        $page=$q->latest('id')->paginate($data['per_page']??15);
        return ApiResponse::success(PaginatedResponse::data($page));
    }
    public function adminIndex(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes','in:pending,published,rejected,hidden'],'reply_status'=>['sometimes','in:pending,published,rejected,hidden'],'property_id'=>['sometimes','integer','min:1'],'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $q=Review::query();
        foreach (['status','property_id'] as $field) if (isset($data[$field])) $q->where($field,$data[$field]);
        if (isset($data['reply_status'])) $q->where('owner_reply_status',$data['reply_status']);
        return ApiResponse::success(PaginatedResponse::data($q->latest('id')->paginate($data['per_page']??15)));
    }
    public function store(Request $request,int $booking) { return ApiResponse::success($this->service->create($request,$booking,$this->validated($request)),status:201); }
    public function update(Request $request,int $review) { return ApiResponse::success($this->service->edit($request,$review,$this->validated($request))); }
    public function destroy(Request $request,int $review) { $this->service->delete($request,$review); return ApiResponse::success(message:'Review removed.'); }
    public function reply(Request $request,int $review)
    {
        $data=$request->validate(['reply'=>['required','string','max:2000']]);
        return ApiResponse::success($this->service->reply($request,$review,$data['reply']));
    }
    public function moderate(Request $request,int $review)
    {
        $data=$request->validate(['decision'=>['required',Rule::in(['published','rejected','hidden'])],'target'=>['sometimes','in:review,reply']]);
        return ApiResponse::success($this->service->moderate($request,$review,$data['decision'],$data['target']??'review'));
    }
    private function validated(Request $request): array
    {
        $rules=['rating'=>['required','integer','between:1,5'],'comment'=>['nullable','string','max:2000']];
        foreach (array_slice(Review::RATINGS,1) as $field) $rules[$field]=['nullable','integer','between:1,5'];
        return $request->validate($rules);
    }
}

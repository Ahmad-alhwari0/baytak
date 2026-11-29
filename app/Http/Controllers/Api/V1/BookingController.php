<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Payout;
use App\Services\Booking\BookingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class BookingController extends Controller
{
    public function __construct(private readonly BookingService $service) {}
    public function availability(Request $request,int $property)
    {
        $data=$request->validate($this->dates());
        Property::visible()->findOrFail($property);
        return ApiResponse::success(['available'=>$this->service->free($property,$data['start_date'],$data['end_date'])]);
    }
    public function calendar(Request $request, int $property)
    {
        $data = $request->validate($this->dates());
        Property::visible()->findOrFail($property);
        return ApiResponse::success($this->service->unavailableDates($property, $data['start_date'], $data['end_date']));
    }
    public function store(Request $request)
    {
        $data=$request->validate(['property_id'=>['required','integer','min:1'],'rental_period'=>['required',Rule::in(Property::PERIODS)],'duration'=>['required','integer','between:1,3650'],'start_date'=>['required','date_format:Y-m-d','after_or_equal:'.now('Asia/Amman')->toDateString(),'before_or_equal:'.now('Asia/Amman')->addYears(5)->toDateString()],'coupon_code'=>['nullable','string','max:40','regex:/^[A-Za-z0-9_-]+$/D'],'seeker_notes'=>['nullable','string','max:1000']]);
        return $this->result($request,$this->service->request($request->user(),$data['property_id'],$data),201);
    }
    public function index(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes',Rule::in(Booking::STATUSES)],'property_id'=>['sometimes','integer','min:1'],'per_page'=>['sometimes','integer','between:1,50']]);
        $query=$this->query($request);
        foreach (['status','property_id'] as $key) if (isset($data[$key])) $query->where($key,$data[$key]);
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>BookingResource::collection($page->getCollection())->resolve($request),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function show(Request $request,int $booking) { return $this->result($request,$this->query($request)->findOrFail($booking)); }
    public function decide(Request $request,int $booking)
    {
        $data=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'reason'=>['required_if:decision,rejected','nullable','string','max:1000']]);
        $model=$this->service->decide($request->user(),$booking,$data);
        if ($model->status==='expired') return ApiResponse::error('Booking request expired.',409);
        return $this->result($request,$model);
    }
    public function pay(Request $request,int $booking)
    {
        $data=$request->validate(['payment_method'=>['required',Rule::in(['card','wallet'])]]);
        $model=$this->service->pay($request->user(),$booking,$data['payment_method']);
        if ($model->status==='expired') return ApiResponse::error('Payment window expired.',409);
        return $this->result($request,$model);
    }
    public function cancel(Request $request,int $booking)
    {
        $data=$request->validate(['reason'=>['required','string','max:1000']]);
        return $this->result($request,$this->service->cancel($request->user(),$booking,$data['reason']));
    }
    public function reviewCancellation(Request $request,int $booking)
    {
        $data=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'admin_notes'=>['nullable','string','max:1000']]);
        return $this->result($request,$this->service->reviewCancellation($request->user(),$booking,$data));
    }
    public function payments(Request $request,int $booking)
    {
        $booking=$this->query($request)->findOrFail($booking);
        return ApiResponse::success($booking->payments()->latest('id')->get());
    }
    public function payouts(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes',Rule::in(['pending','available','processing','paid','failed','on_hold','cancelled'])],'per_page'=>['sometimes','integer','between:1,50']]);
        $query=Payout::query();
        if ($request->user()->role->value==='owner') $query->where('owner_id',$request->user()->id);
        if (isset($data['status'])) $query->where('status',$data['status']);
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>$page->items(),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function blocks(Request $request,int $property)
    {
        Property::where('owner_id',$request->user()->id)->findOrFail($property);
        $data=$request->validate(['per_page'=>['sometimes','integer','between:1,50']]);
        $page=AvailabilityBlock::where('property_id',$property)->orderBy('start_date')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>$page->items(),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function addBlock(Request $request,int $property)
    {
        $data=$request->validate($this->dates()+['reason'=>['required',Rule::in(['maintenance','personal_use','unavailable','other'])],'notes'=>['nullable','string','max:500']]);
        $block=DB::transaction(function () use ($request,$property,$data) {
            $model=Property::where('owner_id',$request->user()->id)->lockForUpdate()->findOrFail($property);
            abort_if(in_array($model->status,['archived','suspended'],true),409);
            $this->service->assertFree($property,$data['start_date'],$data['end_date']);
            $block=new AvailabilityBlock(); $block->forceFill($data+['property_id'=>$property,'created_by'=>$request->user()->id])->save();
            return $block->refresh();
        },3);
        return ApiResponse::success($block,status:201);
    }
    public function deleteBlock(Request $request,int $property,int $block)
    {
        DB::transaction(function () use ($request,$property,$block) {
            Property::where('owner_id',$request->user()->id)->lockForUpdate()->findOrFail($property);
            AvailabilityBlock::where('property_id',$property)->lockForUpdate()->findOrFail($block)->delete();
        },3);
        return ApiResponse::success(message:'Availability block removed.');
    }
    private function dates(): array { return ['start_date'=>['required','date_format:Y-m-d','after_or_equal:'.now('Asia/Amman')->toDateString()],'end_date'=>['required','date_format:Y-m-d','after:start_date','before_or_equal:'.now('Asia/Amman')->addYears(5)->toDateString()]]; }
    private function query(Request $request)
    {
        $user=$request->user(); $query=Booking::query();
        return match($user->role->value) {'seeker'=>$query->where('seeker_id',$user->id),'owner'=>$query->where('owner_id',$user->id),'admin'=>$query};
    }
    private function result(Request $request,Booking $booking,int $status=200)
    {
        return ApiResponse::success(BookingResource::make($booking)->resolve($request),status:$status);
    }
}

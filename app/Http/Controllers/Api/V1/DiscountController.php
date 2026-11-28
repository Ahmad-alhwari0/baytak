<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Property;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class DiscountController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'is_active'=>['sometimes','boolean']]);
        $query=$this->query($request);
        if (isset($data['is_active'])) $query->where('is_active',$data['is_active']);
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>$page->items(),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function show(Request $request,int $discount) { return ApiResponse::success($this->query($request)->findOrFail($discount)); }
    public function store(Request $request)
    {
        $owner=$request->user()->role->value==='owner';
        if (is_string($request->input('code'))) $request->merge(['code'=>Str::upper(trim($request->input('code')))]);
        $data=$request->validate([
            'name'=>['required','string','max:100'],'code'=>['nullable','string','max:40','regex:/^[A-Z0-9_-]+$/D','unique:discounts,code'],
            'scope'=>['required',Rule::in($owner?['property','owner_properties']:['property','platform'])],
            'property_id'=>['required_if:scope,property','prohibited_unless:scope,property','nullable','integer','min:1'],
            'discount_type'=>['required',Rule::in(['percentage','fixed'])],'value'=>['required','numeric','decimal:0,3','between:0.001,999999999.999'],
            'minimum_amount'=>['nullable','numeric','decimal:0,3','between:0.001,999999999.999'],
            'maximum_discount'=>['nullable','numeric','decimal:0,3','between:0.001,999999999.999'],
            'rental_period'=>['nullable',Rule::in(Property::PERIODS)],'first_booking_only'=>['sometimes','boolean'],
            'usage_limit'=>['nullable','integer','between:1,1000000'],'per_user_limit'=>['nullable','integer','between:1,1000000'],
            'starts_at'=>['required','date_format:Y-m-d H:i:s'],'ends_at'=>['required','date_format:Y-m-d H:i:s','after:starts_at'],
        ]);
        if ($data['discount_type']==='percentage' && $data['value']>100) throw ValidationException::withMessages(['value'=>['Percentage cannot exceed 100.']]);
        try {
            $discount=DB::transaction(function () use ($request,$owner,$data) {
                if ($data['scope']==='property') {
                    $query=Property::query();
                    if ($owner) $query->where('owner_id',$request->user()->id);
                    $query->lockForUpdate()->findOrFail($data['property_id']);
                }
                $discount=new Discount();
                $discount->forceFill($data+['created_by'=>$request->user()->id,'funded_by'=>$owner?'owner':'platform','is_active'=>true])->save();
                return $discount->refresh();
            },3);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['code'=>['Coupon code is already in use.']]);
        }
        return ApiResponse::success($discount,status:201);
    }
    public function update(Request $request,int $discount)
    {
        $data=$request->validate(['is_active'=>['required','boolean']]);
        $model=DB::transaction(function () use ($request,$discount,$data) {
            $model=$this->query($request)->lockForUpdate()->findOrFail($discount);
            $model->forceFill($data)->save(); return $model->refresh();
        },3);
        return ApiResponse::success($model);
    }
    public function destroy(Request $request,int $discount)
    {
        DB::transaction(function () use ($request,$discount) {
            $model=$this->query($request)->lockForUpdate()->findOrFail($discount);
            $model->forceFill(['is_active'=>false])->save();
        },3);
        return ApiResponse::success(message:'Discount deactivated. Existing bookings retain their terms.');
    }
    private function query(Request $request)
    {
        $query=Discount::query();
        if ($request->user()->role->value==='owner') $query->where('created_by',$request->user()->id)->where('funded_by','owner');
        return $query;
    }
}

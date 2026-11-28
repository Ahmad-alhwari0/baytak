<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\IdentityVerification;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Services\Property\IdentityService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
class VerificationController extends Controller
{
    public function __construct(private readonly IdentityService $service) {}
    public function ownerIdentity(Request $request)
    {
        $record=IdentityVerification::where('user_id',$request->user()->id)->latest('id')->first();
        return ApiResponse::success($record ? $this->identityData($record) : null);
    }
    public function submitIdentity(Request $request)
    {
        $rules=['required','image','mimes:jpg,jpeg,png','max:5120'];
        $request->validate(['id_front'=>$rules,'id_back'=>$rules]);
        $record=$this->service->submit($request->user(),$request->file('id_front'),$request->file('id_back'));
        return ApiResponse::success($this->identityData($record),status:201);
    }
    public function identityIndex(Request $request)
    {
        $data=$request->validate(['status'=>['sometimes','in:pending,under_review,approved,rejected,expired,revoked'],'per_page'=>['sometimes','integer','between:1,50']]);
        $query=IdentityVerification::query();
        if (isset($data['status'])) $query->where('status',$data['status']);
        $page=$query->latest('id')->paginate($data['per_page'] ?? 15);
        return ApiResponse::success(['items'=>$page->getCollection()->map(fn ($record) => $this->identityData($record))->all(),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]);
    }
    public function reviewIdentity(Request $request,int $verification)
    {
        $data=$request->validate([
            'decision'=>['required','in:approved,rejected'],
            'legal_full_name'=>['required_if:decision,approved','nullable','string','max:150'],
            'national_id'=>['required_if:decision,approved','nullable','string','regex:/^[0-9]{10}$/D'],
            'document_expires_at'=>['nullable','date_format:Y-m-d','after_or_equal:'.now('Asia/Amman')->toDateString()],
            'rejection_reason'=>['required_if:decision,rejected','nullable','string','max:1000'],
            'admin_notes'=>['nullable','string','max:2000'],
        ]);
        return ApiResponse::success($this->identityData($this->service->review($request->user(),$verification,$data)));
    }
    public function revokeIdentity(Request $request,int $verification)
    {
        $data=$request->validate(['reason'=>['required','string','max:1000']]);
        return ApiResponse::success($this->identityData($this->service->revoke($request->user(),$verification,$data['reason'])));
    }
    public function identityDocument(int $verification,string $side)
    {
        $record=IdentityVerification::findOrFail($verification);
        abort_unless(in_array($side,['front','back'],true),404);
        return $this->download($side==='front'?$record->id_front_path:$record->id_back_path);
    }
    public function ownerPropertyVerification(Request $request,int $property)
    {
        $record=Property::where('owner_id',$request->user()->id)->findOrFail($property)->verifications()->latest('id')->first();
        return ApiResponse::success($record ? $this->propertyData($record):null);
    }
    public function propertyVerification(int $property)
    {
        $records=Property::findOrFail($property)->verifications()->latest('id')->get();
        return ApiResponse::success($records->map(fn ($record) => $this->propertyData($record))->all());
    }
    public function propertyDocument(int $verification)
    {
        $record=PropertyVerification::findOrFail($verification);
        return $this->download($record->document_path);
    }
    private function download(string $path)
    {
        abort_unless(Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path,'verification-document.'.pathinfo($path,PATHINFO_EXTENSION),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    private function identityData(IdentityVerification $record): array
    {
        return $record->only(['id','user_id','status','ai_status','document_expires_at','rejection_reason','reviewed_at','created_at']);
    }
    private function propertyData(PropertyVerification $record): array
    {
        return $record->only(['id','property_id','submitted_by','document_type','status','ai_status','rejection_reason','reviewed_at','expires_at','created_at']);
    }
}

<?php
namespace App\Http\Controllers\Api\V1;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Admin\UserAdministrationService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AdminUserController extends Controller
{
    public function __construct(private readonly UserAdministrationService $service) {}
    public function index(Request $request)
    {
        $data=$request->validate(['q'=>['nullable','string','max:150'],'role'=>['sometimes',Rule::enum(UserRole::class)],'status'=>['sometimes',Rule::enum(UserStatus::class)],'verified'=>['sometimes','boolean'],'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $query=User::query();
        foreach (['role','status'] as $field) if (isset($data[$field])) $query->where($field,$data[$field]);
        if (array_key_exists('verified',$data)) (bool)$data['verified']?$query->whereNotNull('email_verified_at'):$query->whereNull('email_verified_at');
        if (!empty($data['q'])) { $term='%'.addcslashes($data['q'],'%_\\').'%'; $query->where(fn ($q)=>$q->where('full_name','like',$term)->orWhere('email','like',$term)); }
        $page=$query->latest('id')->paginate($data['per_page']??15);
        return ApiResponse::success(PaginatedResponse::data($page,UserResource::collection($page->getCollection())->resolve($request)));
    }
    public function show(Request $request,int $user)
    {
        return ApiResponse::success(UserResource::make(User::findOrFail($user))->resolve($request));
    }
    public function status(Request $request,int $user)
    {
        $data=$request->validate(['status'=>['required',Rule::enum(UserStatus::class)]]);
        return ApiResponse::success(UserResource::make($this->service->changeStatus($request,$user,UserStatus::from($data['status'])))->resolve($request));
    }
}

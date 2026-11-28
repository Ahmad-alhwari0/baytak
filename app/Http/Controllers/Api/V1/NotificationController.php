<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $data=$request->validate(['unread'=>['sometimes','boolean'],'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $query=AppNotification::where('user_id',$request->user()->id);
        $unread=(clone $query)->whereNull('read_at')->count();
        if ($data['unread']??false) $query->whereNull('read_at');
        return ApiResponse::success(PaginatedResponse::data($query->latest('created_at')->latest('id')->paginate($data['per_page']??15))+['unread_count'=>$unread]);
    }
    public function read(Request $request,string $notification)
    {
        $record=AppNotification::where('user_id',$request->user()->id)->findOrFail($notification);
        AppNotification::whereKey($record->id)->whereNull('read_at')->update(['read_at'=>now()]);
        return ApiResponse::success($record->refresh());
    }
    public function readAll(Request $request)
    {
        $count=AppNotification::where('user_id',$request->user()->id)->whereNull('read_at')->update(['read_at'=>now()]);
        return ApiResponse::success(['updated'=>$count]);
    }
    public function destroy(Request $request,string $notification)
    {
        AppNotification::where('user_id',$request->user()->id)->findOrFail($notification)->delete();
        return ApiResponse::success(message:'Notification removed.');
    }
}

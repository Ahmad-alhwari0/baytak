<?php
namespace App\Services\Chat;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ModerationLog;
use App\Models\Property;
use App\Models\User;
use App\Services\Activity\NotificationService;
use App\Services\Moderation\ChatModerationService;
use Illuminate\Support\Facades\DB;
class ChatService
{
    public function __construct(private ChatModerationService $moderation) {}
    public function open(User $user,array $data): Conversation
    {
        return DB::transaction(function () use ($user,$data) {
            $user=User::lockForUpdate()->findOrFail($user->id);
            abort_unless($user->status===UserStatus::ACTIVE && $user->email_verified_at,403);
            if ($data['type']==='property') {
                abort_unless($user->role===UserRole::SEEKER,403);
                $property=Property::visible()->findOrFail($data['property_id']);
                $key=hash('sha256','property:'.$property->id.':'.$user->id);
                $other=$property->owner_id;
            } else {
                abort_if($user->role===UserRole::ADMIN,403);
                $property=null;
                $key=hash('sha256','support:'.$user->id);
                $other=null;
            }
            $existing=Conversation::where('conversation_key',$key)->first();
            if ($existing) return $existing;
            if ($other===null) $other=User::where('role',UserRole::ADMIN->value)->where('status',UserStatus::ACTIVE->value)->whereNotNull('email_verified_at')->orderBy('id')->value('id');
            abort_unless($other,503,'Support is not available.');
            $conversation=new Conversation();
            $conversation->forceFill(['type'=>$data['type'],'property_id'=>$property?->id,'participant_one_id'=>$user->id,'participant_two_id'=>$other,'conversation_key'=>$key,'status'=>'open'])->save();
            return $conversation->refresh();
        },3);
    }
    public function send(User $user,int $id,array $data): array
    {
        // Serialize sends per conversation so the AI sees all previously delivered messages.
        // Bounded timeout and full-context size; fail closed instead of truncating history.
        return DB::transaction(function () use ($user,$id,$data) {
            $conversation=Conversation::forUser($user->id)->lockForUpdate()->findOrFail($id);
            abort_unless($conversation->status==='open',409);
            $other=$conversation->participant_one_id===$user->id?$conversation->participant_two_id:$conversation->participant_one_id;
            abort_unless(User::whereIn('id',[$user->id,$other])->where('status','active')->whereNotNull('email_verified_at')->count()===2,403);
            $existing=$conversation->messages()->where('sender_id',$user->id)->where('client_message_id',$data['client_message_id'])->first();
            if ($existing) {
                if ($existing->moderation_status==='allowed' && ($existing->body!==$data['body'] || $existing->reply_to_id!==($data['reply_to_id']??null))) abort(409);
                return [$existing,false];
            }
            if (isset($data['reply_to_id'])) $conversation->messages()->where('moderation_status','allowed')->findOrFail($data['reply_to_id']);
            $historyQuery=$conversation->messages()->where('moderation_status','allowed');
            $stats=(clone $historyQuery)->selectRaw('COUNT(*) AS n, COALESCE(SUM(LENGTH(body)),0) AS bytes')->first();
            $tooLong=(int)$stats->bytes+strlen($data['body'])+((int)$stats->n*80)>config('baytak_ai.max_context_bytes');
            if ($tooLong) {
                $result=['decision'=>'error','source'=>'ai','category'=>'context_limit'];
            } else {
                $history=$historyQuery->orderBy('id')->get(['sender_id','body'])->map(fn ($m)=>['sender'=>$m->sender_id===$user->id?'self':'other','body'=>$m->body])->all();
                $result=$this->moderation->classify($history,$data['body']);
            }
            $status=match ($result['decision']) {'allow'=>'allowed','block'=>'blocked',default=>'failed'};
            $message=new Message();
            $message->forceFill(['conversation_id'=>$id,'sender_id'=>$user->id,'client_message_id'=>$data['client_message_id'],'reply_to_id'=>$data['reply_to_id']??null,'body'=>$status==='allowed'?$data['body']:null,'moderation_status'=>$status,'sent_at'=>$status==='allowed'?now():null])->save();
            // Retain decision metadata, not the rejected contact details themselves.
            (new ModerationLog())->forceFill(['user_id'=>$user->id,'moderatable_type'=>'message','moderatable_id'=>$message->id,'source'=>$result['source'],'decision'=>$result['decision'],'category'=>$result['category'],'model_name'=>$result['source']==='ai'?config('baytak_ai.model'):null,'review_status'=>$status==='blocked'?'pending':'not_required'])->save();
            if ($status==='allowed') {
                $conversation->last_message_at=now();
                $conversation->save();
                app(NotificationService::class)->send($other,'chat_message','New message','You have a new Baytak message.',['conversation_id'=>$id],'message:'.$message->id);
            }
            return [$message->refresh(),true];
        },1);
    }
}

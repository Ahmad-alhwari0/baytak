<?php
namespace App\Services\Community;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use App\Models\User;
use App\Services\Activity\AuditService;
use App\Services\Activity\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ReviewService
{
    public function create(Request $request,int $bookingId,array $data): Review
    {
        $user=$request->user();
        $booking=Booking::where('seeker_id',$user->id)->findOrFail($bookingId);
        return DB::transaction(function () use ($request,$user,$booking,$data) {
            $property=Property::withTrashed()->lockForUpdate()->findOrFail($booking->property_id);
            $b=Booking::where('seeker_id',$user->id)->lockForUpdate()->findOrFail($booking->id);
            abort_unless($b->status==='completed' && $b->completed_at && $b->completed_at->gte(now()->subDays(30)) && $b->payments()->where('transaction_type','payment')->where('status','succeeded')->exists(),409,'Only completed paid stays within 30 days can be reviewed.');
            abort_if(Review::withTrashed()->where('booking_id',$b->id)->exists(),409,'This booking has already been reviewed.');
            $review=(new Review())->forceFill(['booking_id'=>$b->id,'property_id'=>$property->id,'seeker_id'=>$user->id,...$data,'status'=>'pending','moderation_status'=>'pending']);
            $review->save();
            app(AuditService::class)->record($request,'review.created','review',$review->id);
            return $review->refresh();
        },3);
    }
    public function edit(Request $request,int $id,array $data): Review
    {
        return $this->mutate($id,function (Review $review,Property $property) use ($request,$data) {
            abort_unless($review->seeker_id===$request->user()->id,404);
            abort_unless(in_array($review->status,['pending','published','rejected'],true) && $review->created_at->gte(now()->subHours(48)),409,'The review editing period has ended or the review is hidden.');
            $review->forceFill([...$data,'status'=>'pending','moderation_status'=>'pending','published_at'=>null,'owner_reply'=>null,'owner_reply_status'=>null,'owner_replied_at'=>null])->save();
            $this->aggregate($property);
            app(AuditService::class)->record($request,'review.edited','review',$review->id);
            return $review->refresh();
        });
    }
    public function delete(Request $request,int $id): void
    {
        $this->mutate($id,function (Review $review,Property $property) use ($request) {
            abort_unless($review->seeker_id===$request->user()->id,404);
            $review->delete();
            $this->aggregate($property);
            app(AuditService::class)->record($request,'review.deleted','review',$review->id);
        });
    }
    public function reply(Request $request,int $id,string $reply): Review
    {
        return $this->mutate($id,function (Review $review,Property $property) use ($request,$reply) {
            abort_unless($property->owner_id===$request->user()->id,404);
            abort_unless($review->status==='published',409,'Only published reviews can receive replies.');
            $review->forceFill(['owner_reply'=>$reply,'owner_reply_status'=>'pending','owner_replied_at'=>now()])->save();
            app(AuditService::class)->record($request,'review.reply_submitted','review',$review->id);
            return $review->refresh();
        });
    }
    public function moderate(Request $request,int $id,string $decision,string $target): Review
    {
        return $this->mutate($id,function (Review $review,Property $property) use ($request,$decision,$target) {
            $field=$target==='reply'?'owner_reply_status':'status';
            if ($target==='reply') abort_unless($review->owner_reply!==null && $review->status==='published',409,'No reply is available for moderation.');
            $old=$review->{$field};
            $review->{$field}=$decision;
            if ($target==='review') {
                $review->moderation_status=$decision==='published'?'allowed':'blocked';
                $review->published_at=$decision==='published'?($review->published_at??now()):null;
            }
            $review->save();
            $this->aggregate($property);
            app(AuditService::class)->record($request,'review.moderated','review',$review->id,[$field=>$old],[$field=>$decision]);
            $recipient=$target==='reply'?$property->owner_id:$review->seeker_id;
            if ($old!==$decision) app(NotificationService::class)->send($recipient,'review_moderated','Review moderation','Your '.$target.' is now '.$decision.'.',['review_id'=>$review->id,'status'=>$decision]);
            return $review->refresh();
        });
    }
    private function mutate(int $id,callable $action): mixed
    {
        $snapshot=Review::findOrFail($id);
        return DB::transaction(function () use ($snapshot,$action) {
            $property=Property::withTrashed()->lockForUpdate()->findOrFail($snapshot->property_id);
            $review=Review::lockForUpdate()->findOrFail($snapshot->id);
            return $action($review,$property);
        },3);
    }
    private function aggregate(Property $property): void
    {
        $aggregate=Review::where('property_id',$property->id)->where('status','published')->selectRaw('COUNT(*) AS total, AVG(rating) AS average')->first();
        $property->forceFill(['reviews_count'=>(int)$aggregate->total,'average_rating'=>$aggregate->average===null?null:round((float)$aggregate->average,2)])->save();
    }
}

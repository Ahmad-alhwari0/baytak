<?php

namespace App\Services\Community;

use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use App\Services\Activity\AuditService;
use App\Services\Activity\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function create(Request $request, int $bookingId, array $data): Review
    {
        $seekerId = $request->user()->id;
        $booking = Booking::where('seeker_id', $seekerId)->findOrFail($bookingId);

        return DB::transaction(function () use ($request, $seekerId, $booking, $data) {
            // Lock the property first, just like booking and review updates.
            $property = Property::withTrashed()->lockForUpdate()->findOrFail($booking->property_id);
            $booking = Booking::where('seeker_id', $seekerId)->lockForUpdate()->findOrFail($booking->id);

            abort_unless($booking->isReviewableStay(), 409, 'Only completed paid stays within 30 days can be reviewed.');
            abort_if(Review::withTrashed()->where('booking_id', $booking->id)->exists(), 409, 'This booking has already been reviewed.');

            $review = new Review();
            $review->forceFill([
                'booking_id' => $booking->id,
                'property_id' => $property->id,
                'seeker_id' => $seekerId,
                ...$data,
                'status' => 'pending',
                'moderation_status' => 'pending',
            ])->save();

            $this->audit->record($request, 'review.created', 'review', $review->id);

            return $review->refresh();
        }, 3);
    }

    public function edit(Request $request, int $id, array $data): Review
    {
        return $this->withLockedReview($id, function (Review $review, Property $property) use ($request, $data) {
            abort_unless($review->seeker_id === $request->user()->id, 404);
            abort_unless($review->canBeEdited(), 409, 'The review editing period has ended or the review is hidden.');

            // Edited content must pass moderation again; the old reply no longer applies.
            $review->forceFill([
                ...$data,
                'status' => 'pending',
                'moderation_status' => 'pending',
                'published_at' => null,
                'owner_reply' => null,
                'owner_reply_status' => null,
                'owner_replied_at' => null,
            ])->save();

            $this->updatePropertyRating($property);
            $this->audit->record($request, 'review.edited', 'review', $review->id);

            return $review->refresh();
        });
    }

    public function delete(Request $request, int $id): void
    {
        $this->withLockedReview($id, function (Review $review, Property $property) use ($request) {
            abort_unless($review->seeker_id === $request->user()->id, 404);

            $review->delete();
            $this->updatePropertyRating($property);
            $this->audit->record($request, 'review.deleted', 'review', $review->id);
        });
    }

    public function reply(Request $request, int $id, string $reply): Review
    {
        return $this->withLockedReview($id, function (Review $review, Property $property) use ($request, $reply) {
            abort_unless($property->owner_id === $request->user()->id, 404);
            abort_unless($review->status === 'published', 409, 'Only published reviews can receive replies.');

            $review->forceFill([
                'owner_reply' => $reply,
                'owner_reply_status' => 'pending',
                'owner_replied_at' => now(),
            ])->save();

            $this->audit->record($request, 'review.reply_submitted', 'review', $review->id);

            return $review->refresh();
        });
    }

    public function moderate(Request $request, int $id, string $decision, string $target): Review
    {
        return $this->withLockedReview($id, function (Review $review, Property $property) use ($request, $decision, $target) {
            if ($target === 'reply') {
                abort_unless($review->owner_reply !== null && $review->status === 'published', 409, 'No reply is available for moderation.');
                $field = 'owner_reply_status';
                $recipient = $property->owner_id;
            } else {
                $field = 'status';
                $recipient = $review->seeker_id;
                $review->moderation_status = $decision === 'published' ? 'allowed' : 'blocked';
                $review->published_at = $decision === 'published' ? ($review->published_at ?? now()) : null;
            }

            $previousStatus = $review->{$field};
            $review->{$field} = $decision;
            $review->save();

            $this->updatePropertyRating($property);
            $this->audit->record($request, 'review.moderated', 'review', $review->id, [$field => $previousStatus], [$field => $decision]);

            if ($previousStatus !== $decision) {
                $this->notifications->send(
                    $recipient,
                    'review_moderated',
                    'Review moderation',
                    'Your '.$target.' is now '.$decision.'.',
                    ['review_id' => $review->id, 'status' => $decision],
                );
            }

            return $review->refresh();
        });
    }

    private function withLockedReview(int $id, callable $action): mixed
    {
        $snapshot = Review::findOrFail($id);

        return DB::transaction(function () use ($snapshot, $action) {
            // Serialize review changes and rating updates for the same property.
            $property = Property::withTrashed()->lockForUpdate()->findOrFail($snapshot->property_id);
            $review = Review::lockForUpdate()->findOrFail($snapshot->id);

            return $action($review, $property);
        }, 3);
    }

    private function updatePropertyRating(Property $property): void
    {
        $ratings = Review::where('property_id', $property->id)
            ->published()
            ->selectRaw('COUNT(*) AS total, AVG(rating) AS average')
            ->first();

        $property->forceFill([
            'reviews_count' => (int) $ratings->total,
            'average_rating' => $ratings->average === null ? null : round((float) $ratings->average, 2),
        ])->save();
    }
}

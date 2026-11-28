<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use SoftDeletes;

    public const RATINGS = ['rating', 'cleanliness_rating', 'accuracy_rating', 'communication_rating', 'location_rating', 'value_rating'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'published_at' => 'datetime', 'owner_replied_at' => 'datetime'];
    }

    public function property()
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function seeker()
    {
        return $this->belongsTo(User::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, ['pending', 'published', 'rejected'], true)
            && $this->created_at->gte(now()->subHours(48));
    }
}

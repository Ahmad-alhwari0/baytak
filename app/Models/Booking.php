<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $guarded = ['*'];

    public const STATUSES = ['pending', 'awaiting_payment', 'confirmed', 'in_progress', 'completed', 'rejected', 'cancelled', 'expired'];

    protected $hidden = ['terms_snapshot', 'admin_notes'];

    protected function casts(): array
    {
        return [
            'terms_snapshot' => 'array',
            'unit_price' => 'decimal:3',
            'subtotal' => 'decimal:3',
            'owner_discount_amount' => 'decimal:3',
            'platform_discount_amount' => 'decimal:3',
            'total_amount' => 'decimal:3',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:3',
            'owner_amount' => 'decimal:3',
            'refund_amount' => 'decimal:3',
            'check_in_at' => 'immutable_datetime',
            'check_out_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'cancellation_requested_at' => 'immutable_datetime',
            'cancellation_reviewed_at' => 'immutable_datetime',
        ];
    }

    public function property()
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function payout()
    {
        return $this->hasOne(Payout::class);
    }

    public function redemption()
    {
        return $this->hasOne(DiscountRedemption::class);
    }

    public function isReviewableStay(): bool
    {
        return $this->status === 'completed'
            && $this->completed_at !== null
            && $this->completed_at->gte(now()->subDays(30))
            && $this->payments()->where('transaction_type', 'payment')
                ->where('status', 'succeeded')->exists();
    }

    public function scopePendingResponse(Builder $query): Builder
    {
        return $query->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function scopeOverlapping(Builder $query, string $start, string $end): Builder
    {
        // The check-out date is not occupied by this booking.
        return $query->where('start_date', '<', $end)->where('end_date', '>', $start);
    }

    public function scopeBlocking(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereIn('status', ['confirmed', 'in_progress'])
            ->orWhere(fn ($hold) => $hold->where('status', 'awaiting_payment')
                ->where('expires_at', '>', now())));
    }
}

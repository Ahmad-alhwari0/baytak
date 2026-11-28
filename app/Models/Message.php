<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function scopeDelivered(Builder $query): Builder
    {
        return $query->where('moderation_status', 'allowed');
    }

    public function isDelivered(): bool
    {
        return $this->moderation_status === 'allowed';
    }

    public function reactions()
    {
        return $this->hasMany(MessageReaction::class);
    }
}

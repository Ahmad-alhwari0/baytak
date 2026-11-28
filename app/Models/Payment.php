<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['metadata','idempotency_key','provider_transaction_id'];
    protected function casts(): array { return ['amount'=>'decimal:3','processed_at'=>'immutable_datetime','metadata'=>'array']; }
}

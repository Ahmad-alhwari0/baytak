<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DiscountRedemption extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array { return ['amount'=>'decimal:3','reserved_at'=>'immutable_datetime','redeemed_at'=>'immutable_datetime','released_at'=>'immutable_datetime']; }
}

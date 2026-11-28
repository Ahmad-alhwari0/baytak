<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payout extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['provider_reference'];
    protected function casts(): array { return ['gross_amount'=>'decimal:3','commission_amount'=>'decimal:3','refund_amount'=>'decimal:3','net_amount'=>'decimal:3','available_at'=>'immutable_datetime','processed_at'=>'immutable_datetime']; }
}

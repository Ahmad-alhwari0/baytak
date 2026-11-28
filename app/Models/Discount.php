<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Discount extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array { return ['value'=>'decimal:3','minimum_amount'=>'decimal:3','maximum_discount'=>'decimal:3','starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime','is_active'=>'boolean','first_booking_only'=>'boolean']; }
}

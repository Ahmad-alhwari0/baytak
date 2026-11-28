<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PropertyPrice extends Model
{
    protected $fillable = ['rental_period','price','min_duration','max_duration','is_active'];
    protected function casts(): array { return ['price'=>'decimal:3','is_active'=>'boolean','min_duration'=>'integer','max_duration'=>'integer']; }
}

<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Amenity extends Model
{
    protected $fillable = ['name_ar','name_en','slug','icon','applicable_types','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean','applicable_types'=>'array']; }
}

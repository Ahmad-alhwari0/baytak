<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PropertyImage extends Model
{
    protected $fillable = ['image_path','is_primary','sort_order'];
    protected $hidden = ['image_path'];
    protected function casts(): array { return ['is_primary'=>'boolean','sort_order'=>'integer']; }
}

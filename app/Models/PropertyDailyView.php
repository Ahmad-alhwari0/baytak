<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PropertyDailyView extends Model
{
    protected $guarded=['*'];
    protected function casts(): array { return ['view_date'=>'date:Y-m-d','views_count'=>'integer']; }
}

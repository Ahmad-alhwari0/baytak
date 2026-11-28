<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiSearchHistory extends Model
{
    public $timestamps=false;
    protected $guarded=['*'];
    protected function casts(): array { return ['original_query'=>'encrypted','parsed_filters'=>'array','created_at'=>'datetime']; }
}

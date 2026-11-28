<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SavedSearch extends Model
{
    protected $guarded=['*'];
    protected $hidden=['filters_hash'];
    protected function casts(): array { return ['filters'=>'array','original_query'=>'encrypted','alerts_enabled'=>'boolean','price_drop_alert_enabled'=>'boolean','is_active'=>'boolean','last_matched_at'=>'datetime','minimum_match_score'=>'integer']; }
}

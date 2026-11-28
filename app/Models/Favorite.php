<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Favorite extends Model
{
    protected $guarded = ['*'];
    protected function casts(): array { return ['price_drop_alert_enabled'=>'boolean']; }
    public function property() { return $this->belongsTo(Property::class); }
}

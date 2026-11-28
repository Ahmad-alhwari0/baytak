<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Location extends Model
{
    protected $fillable = ['parent_id','name_ar','name_en','slug','type','latitude','longitude','is_active'];
    protected function casts(): array { return ['is_active'=>'boolean','latitude'=>'decimal:7','longitude'=>'decimal:7']; }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id'); }
}

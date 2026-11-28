<?php
namespace App\Models;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
class Property extends Model
{
    use SoftDeletes;
    public const TYPES = ['apartment','farm','chalet','office','student_apartment'];
    public const PERIODS = ['daily','weekly','monthly','yearly'];
    public const STATUSES = ['draft','pending_review','published','rejected','unpublished','suspended','archived'];
    protected $fillable = ['location_id','title','description','property_type','furnishing_status','area','bedrooms','bathrooms','living_rooms','floor_number','max_guests','latitude','longitude','address_details','arrival_instructions','house_rules','included_services','check_in_time','check_out_time'];
    protected $hidden = ['latitude','longitude','address_details','arrival_instructions'];
    protected function casts(): array { return ['area'=>'decimal:2','latitude'=>'decimal:7','longitude'=>'decimal:7','average_rating'=>'decimal:2','published_at'=>'datetime','reviewed_at'=>'datetime']; }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
    public function images(): HasMany { return $this->hasMany(PropertyImage::class)->orderBy('sort_order')->orderBy('id'); }
    public function prices(): HasMany { return $this->hasMany(PropertyPrice::class); }
    public function amenities(): BelongsToMany { return $this->belongsToMany(Amenity::class, 'property_amenities'); }
    public function verifications(): HasMany { return $this->hasMany(PropertyVerification::class); }
    public function scopeVisible(Builder $query): Builder
    {
        $today = now('Asia/Amman')->toDateString();
        return $query->where('properties.status','published')
            ->whereHas('owner', fn ($q) => $q->where('status',UserStatus::ACTIVE->value)->whereNotNull('email_verified_at'))
            ->whereHas('location', fn ($q) => $q->where('is_active',true)->where(fn ($q) => $q->whereNull('parent_id')->orWhereHas('parent', fn ($p) => $p->where('is_active',true))))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('identity_verifications')->whereColumn('identity_verifications.user_id','properties.owner_id')->where('status','approved')->where(fn ($q) => $q->whereNull('document_expires_at')->orWhere('document_expires_at','>=',$today)))
            ->whereHas('verifications', fn ($q) => $q->where('status','approved')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at','>=',$today)));
    }
}

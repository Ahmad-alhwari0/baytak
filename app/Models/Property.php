<?php
namespace App\Models;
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
    public function scopeWithPublicDetails(Builder $query): Builder
    {
        return $query->with([
            'location',
            'images',
            'prices' => fn ($prices) => $prices->where('is_active', true),
            'amenities' => fn ($amenities) => $amenities->where('amenities.is_active', true),
        ]);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('properties.status', 'published')
            ->whereHas('owner', fn ($owner) => $owner->activeAndVerified()
                ->whereHas('identityVerifications', fn ($identity) => $identity->currentApproved()))
            ->whereHas('location', fn ($location) => $location->available())
            ->whereHas('verifications', fn ($verification) => $verification->currentApproved());
    }
}

<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class PropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'=>$this->id,'title'=>$this->title,'description'=>$this->description,
            'property_type'=>$this->property_type,'furnishing_status'=>$this->furnishing_status,
            'area'=>$this->area,'bedrooms'=>$this->bedrooms,'bathrooms'=>$this->bathrooms,
            'living_rooms'=>$this->living_rooms,'floor_number'=>$this->floor_number,'max_guests'=>$this->max_guests,
            'location'=>$this->location ? $this->location->only(['id','parent_id','name_ar','name_en','latitude','longitude']) : null,
            'house_rules'=>$this->house_rules,'included_services'=>$this->included_services,
            'check_in_time'=>$this->check_in_time,'check_out_time'=>$this->check_out_time,
            'average_rating'=>$this->average_rating,'reviews_count'=>$this->reviews_count,
            'prices'=>$this->prices->map(fn ($price) => $price->only(['id','rental_period','price','min_duration','max_duration','is_active']))->values()->all(),
            'images'=>$this->images->map(fn ($image) => ['id'=>$image->id,'is_primary'=>$image->is_primary,'sort_order'=>$image->sort_order,'url'=>$this->imageUrl($image->id)])->values()->all(),
            'amenities'=>$this->amenities->map(fn ($amenity) => $amenity->only(['id','name_ar','name_en','slug','icon']))->values()->all(),
            'published_at'=>$this->published_at?->toISOString(),
        ];
    }
    protected function imageUrl(int $imageId): string
    {
        return '/api/v1/properties/'.$this->id.'/images/'.$imageId;
    }
}

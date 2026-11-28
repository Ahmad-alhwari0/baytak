<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
class PrivatePropertyResource extends PropertyResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request)+[
            'owner_id'=>$this->owner_id,'location_id'=>$this->location_id,'status'=>$this->status,
            'latitude'=>$this->latitude,'longitude'=>$this->longitude,'address_details'=>$this->address_details,
            'arrival_instructions'=>$this->arrival_instructions,'rejection_reason'=>$this->rejection_reason,
            'reviewed_at'=>$this->reviewed_at?->toISOString(),'created_at'=>$this->created_at?->toISOString(),
        ];
    }
    protected function imageUrl(int $imageId): string
    {
        return '/api/v1/private/properties/'.$this->id.'/images/'.$imageId;
    }
}

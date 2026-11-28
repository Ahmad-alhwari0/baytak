<?php

namespace App\Http\Resources;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ratings = [];
        foreach (Review::RATINGS as $field) {
            $ratings[$field] = $this->{$field};
        }

        return [
            'id' => $this->id,
            'property_id' => $this->property_id,
            ...$ratings,
            'comment' => $this->comment,
            'owner_reply' => $this->owner_reply_status === 'published' ? $this->owner_reply : null,
            'published_at' => $this->published_at?->toISOString(),
        ];
    }
}

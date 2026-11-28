<?php
namespace App\Services\Property;
use App\Enums\UserRole;
use App\Jobs\NotifyPropertyPublished;
use App\Support\Money;
use App\Models\Amenity;
use App\Models\Booking;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
class PropertyService
{
    public const RELATIONS = ['location','prices','images','amenities'];

    public function create(User $owner, array $data): Property
    {
        return DB::transaction(function () use ($owner,$data) {
            $property = new Property(Arr::except($data,['amenity_ids']));
            $property->owner_id = $owner->id;
            $property->status = 'draft';
            $property->save();
            $this->syncAmenities($property,$data);
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function update(User $owner, int $id, array $data): Property
    {
        return DB::transaction(function () use ($owner,$id,$data) {
            $property = $this->editable($owner,$id);
            $property->fill(Arr::except($data,['amenity_ids']))->save();
            $this->syncAmenities($property,$data);
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    private function syncAmenities(Property $property, array $data): void
    {
        $ids = $data['amenity_ids'] ?? $property->amenities()->pluck('amenities.id')->all();
        $count = Amenity::whereIn('id', $ids)
            ->where('is_active', true)
            ->forPropertyType($property->property_type)
            ->count();
        if ($count !== count($ids)) {
            throw ValidationException::withMessages(['amenity_ids'=>['One or more amenities are inactive or unsuitable.']]);
        }
        if (array_key_exists('amenity_ids', $data)) {
            $property->amenities()->sync($ids);
        }
    }
    public function setPrices(User $owner, int $id, array $prices): Property
    {
        return DB::transaction(function () use ($owner,$id,$prices) {
            $property = $this->editable($owner,$id);
            $property->prices()->update(['is_active'=>false]);
            foreach ($prices as $price) {
                $min = $price['min_duration'] ?? 1;
                $max = $price['max_duration'] ?? null;
                if ($max !== null && $max < $min) {
                    throw ValidationException::withMessages(['prices'=>['Maximum duration must be at least the minimum duration.']]);
                }
                $property->prices()->updateOrCreate(['rental_period'=>$price['rental_period']], [
                    'price'=>$price['price'],'min_duration'=>$min,'max_duration'=>$max,'is_active'=>true,
                ]);
            }
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function addImage(User $owner, int $id, UploadedFile $image, bool $primary): Property
    {
        // Check authorization before expensive decoding; recheck under lock below.
        Property::where('owner_id',$owner->id)->findOrFail($id);
        $bytes = $this->jpeg($image);
        $path = 'property-images/'.Str::uuid().'.jpg';
        try {
            return DB::transaction(function () use ($owner,$id,$bytes,$path,$primary) {
                $property = $this->editable($owner,$id);
                $count = $property->images()->count();
                if ($count >= 15) throw ValidationException::withMessages(['image'=>['A property can have at most 15 photos.']]);
                if (!Storage::disk('local')->put($path,$bytes)) throw new RuntimeException('Unable to store property image.');
                $primary = $primary || $count === 0;
                if ($primary) $property->images()->update(['is_primary'=>false]);
                $property->images()->create(['image_path'=>$path,'is_primary'=>$primary,'sort_order'=>($property->images()->max('sort_order') ?? 0)+1]);
                return $property->refresh()->load(self::RELATIONS);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }
    public function primaryImage(User $owner,int $id,int $imageId): Property
    {
        return DB::transaction(function () use ($owner,$id,$imageId) {
            $property = $this->editable($owner,$id);
            $image = $property->images()->findOrFail($imageId);
            $property->images()->update(['is_primary'=>false]);
            $property->images()->whereKey($image->id)->update(['is_primary'=>true]);
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function deleteImage(User $owner,int $id,int $imageId): Property
    {
        return DB::transaction(function () use ($owner,$id,$imageId) {
            $property = $this->editable($owner,$id);
            $image = $property->images()->findOrFail($imageId);
            $path = $image->image_path;
            $primary = $image->is_primary;
            $image->delete();
            if ($primary) $property->images()->first()?->update(['is_primary'=>true]);
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function submit(User $owner,int $id,UploadedFile $document,string $type): Property
    {
        $path = null;
        try {
            return DB::transaction(function () use ($owner,$id,$document,$type,&$path) {
                $property = $this->editable($owner,$id);
                $this->assertReady($property);
                $path = $document->store('property-documents','local');
                if (!$path) throw new RuntimeException('Unable to store ownership document.');
                $verification = new PropertyVerification();
                $verification->property_id=$property->id;
                $verification->submitted_by=$owner->id;
                $verification->document_type=$type;
                $verification->document_path=$path;
                $verification->document_hash=hash_file('sha256',$document->getRealPath());
                $verification->status='pending';
                $verification->save();
                $property->status='pending_review';
                $property->rejection_reason=null;
                $property->reviewed_by=null;
                $property->reviewed_at=null;
                $property->published_at=null;
                $property->save();
                return $property->refresh()->load(self::RELATIONS);
            });
        } catch (Throwable $e) {
            if ($path) Storage::disk('local')->delete($path);
            throw $e;
        }
    }
    public function review(User $admin, int $id, array $data): Property
    {
        return DB::transaction(function () use ($admin, $id, $data) {
            $property = Property::lockForUpdate()->findOrFail($id);
            abort_unless($property->status === 'pending_review', 409);

            $verification = $property->verifications()
                ->whereIn('status', ['pending', 'under_review'])
                ->latest('id')->lockForUpdate()->firstOrFail();
            $approved = $data['decision'] === 'approved';

            if ($approved) {
                $this->assertReady($property);
                abort_unless(Storage::disk('local')->exists($verification->document_path), 409);
                $property->verifications()->where('status', 'approved')->update(['status' => 'revoked']);

                if (!empty($data['document_number'])) {
                    $verification->document_number_encrypted = $data['document_number'];
                    $verification->document_number_hash = hash_hmac('sha256', 'property-document:'.$data['document_number'], (string) config('app.key'));
                }
                $verification->expires_at = $data['expires_at'] ?? null;
            }

            // Store the admin's decision on the ownership verification.
            $verification->status = $data['decision'];
            $verification->reviewed_by = $admin->id;
            $verification->reviewed_at = now();
            $verification->rejection_reason = $data['rejection_reason'] ?? null;
            $verification->admin_notes = $data['admin_notes'] ?? null;
            $verification->save();

            // Publish the property only after approval.
            $property->status = $approved ? 'published' : 'rejected';
            $property->reviewed_by = $admin->id;
            $property->reviewed_at = now();
            $property->rejection_reason = $approved ? null : $verification->rejection_reason;
            $property->published_at = $approved ? now() : null;
            $property->save();

            if ($approved) {
                $this->notifyPublished($property);
            }

            return $property->refresh()->load(self::RELATIONS);
        });
    }

    // Compare with the last published price, not an intermediate draft price.
    private function notifyPublished(Property $property): void
    {
        $drops = [];
        foreach ($property->prices()->where('is_active', true)->get() as $price) {
            $old = $price->last_published_price;
            if ($old !== null && Money::fils($price->price) < Money::fils($old)) {
                $drops[$price->rental_period] = ['old' => (string) $old, 'new' => $price->price];
            }
            $price->last_published_price = $price->price;
            $price->save();
        }

        NotifyPropertyPublished::dispatch($property->id, $drops, (string) Str::uuid());
    }

    public function unpublish(User $owner,int $id): Property
    {
        return DB::transaction(function () use ($owner,$id) {
            $property=Property::where('owner_id',$owner->id)->lockForUpdate()->findOrFail($id);
            abort_unless($property->status==='published',409);
            $property->status='unpublished'; $property->save();
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function suspend(User $admin,int $id,string $reason): Property
    {
        return DB::transaction(function () use ($admin,$id,$reason) {
            $property=Property::lockForUpdate()->findOrFail($id);
            abort_unless($property->status==='published',409);
            $property->status='suspended'; $property->rejection_reason=$reason;
            $property->reviewed_by=$admin->id; $property->reviewed_at=now(); $property->save();
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function restoreSuspended(User $admin,int $id): Property
    {
        return DB::transaction(function () use ($admin,$id) {
            $property=Property::lockForUpdate()->findOrFail($id);
            abort_unless($property->status==='suspended',409);
            // Return to editable state; re-review required before republishing.
            $property->status='unpublished'; $property->reviewed_by=$admin->id; $property->reviewed_at=now(); $property->rejection_reason=null; $property->save();
            return $property->refresh()->load(self::RELATIONS);
        });
    }
    public function archive(User $owner,int $id): void
    {
        DB::transaction(function () use ($owner,$id) {
            $property=$this->editable($owner,$id);
            $property->status='archived'; $property->save(); $property->delete();
        });
    }
    private function editable(User $owner, int $id): Property
    {
        $property = Property::where('owner_id', $owner->id)->lockForUpdate()->findOrFail($id);
        abort_unless(in_array($property->status, ['draft', 'rejected', 'unpublished'], true), 409);

        // Do not edit the details of a property while a booking is still active.
        $activeBooking = Booking::where('property_id', $property->id)
            ->where(fn ($query) => $query->blocking()->orWhere(fn ($pending) => $pending->pendingResponse()))
            ->lockForUpdate()->first(['id']);

        abort_if($activeBooking, 409, 'Resolve active booking requests and stays before editing or archiving.');

        return $property;
    }

    private function assertReady(Property $property): void
    {
        $owner = User::lockForUpdate()->findOrFail($property->owner_id);
        $errors = [];

        if ($property->check_out_time > $property->check_in_time) {
            $errors['check_out_time'] = ['Check-out time must not be later than check-in time.'];
        }

        // Owner requirements.
        if (!$owner->isActiveAndVerified() || $owner->role !== UserRole::OWNER) {
            $errors['owner'] = ['Owner account is not eligible.'];
        }
        if (!$owner->phone) {
            $errors['phone'] = ['Owner must supply a phone number.'];
        }
        if (!$owner->identityVerifications()->currentApproved()->exists()) {
            $errors['identity'] = ['Approved identity verification is required.'];
        }

        // Property information and location.
        foreach (['title', 'description', 'location_id', 'area', 'latitude', 'longitude', 'address_details'] as $field) {
            if ($property->{$field} === null || $property->{$field} === '') {
                $errors[$field] = ['This field is required for submission.'];
            }
        }
        if (!Location::available()->whereKey($property->location_id)->exists()) {
            $errors['location_id'] = ['An active location is required.'];
        }
        if (in_array($property->property_type, ['apartment', 'student_apartment'], true) && !$property->furnishing_status) {
            $errors['furnishing_status'] = ['Furnishing status is required.'];
        }

        // A listing needs photos and a rental price before review.
        if ($property->images()->count() < 3 || !$property->images()->where('is_primary', true)->exists()) {
            $errors['images'] = ['At least three photos and one primary photo are required.'];
        }
        if (!$property->prices()->where('is_active', true)->exists()) {
            $errors['prices'] = ['At least one rental price is required.'];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function jpeg(UploadedFile $file): string
    {
        if (!function_exists('imagecreatefromstring')) throw new RuntimeException('PHP GD extension is required.');
        $source=imagecreatefromstring(file_get_contents($file->getRealPath()));
        if (!$source) throw ValidationException::withMessages(['image'=>['Invalid photo.']]);
        $width=imagesx($source); $height=imagesy($source);
        $scale=min(1,2000/max($width,$height));
        $w=max(1,(int) round($width*$scale)); $h=max(1,(int) round($height*$scale));
        $target=imagecreatetruecolor($w,$h);
        if (!$target) { imagedestroy($source); throw new RuntimeException('Unable to process photo.'); }
        imagefill($target,0,0,imagecolorallocate($target,255,255,255));
        imagecopyresampled($target,$source,0,0,0,0,$w,$h,$width,$height);
        ob_start();
        try {
            if (!imagejpeg($target,null,85)) throw new RuntimeException('Unable to encode photo.');
            $bytes=ob_get_contents();
            if (!is_string($bytes) || $bytes==='') throw new RuntimeException('Empty photo.');
            return $bytes;
        } finally { ob_end_clean(); imagedestroy($source); imagedestroy($target); }
    }
}

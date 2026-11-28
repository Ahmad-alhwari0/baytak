<?php
namespace App\Services\Booking;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
class BookingSettings
{
    public function all(): array
    {
        $defaults=config('booking.defaults');
        foreach (PlatformSetting::query()->whereIn('key',array_keys($defaults))->get() as $setting) $defaults[$setting->key]=$setting->value;
        return $defaults;
    }
    public function update(User $admin,array $data): array
    {
        DB::transaction(function () use ($admin,$data) {
            foreach ($data as $key=>$value) {
                PlatformSetting::query()->upsert([[
                    'key'=>$key,'value'=>json_encode($value,JSON_THROW_ON_ERROR),'updated_by'=>$admin->id,
                    'created_at'=>now(),'updated_at'=>now(),
                ]],['key'],['value','updated_by','updated_at']);
            }
        },3);
        return $this->all();
    }
}

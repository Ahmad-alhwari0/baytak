<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\Location;
use Illuminate\Database\Seeder;

class BaytakCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $governorates = [
            ['amman', 'عمان', 'Amman'],
            ['irbid', 'إربد', 'Irbid'],
            ['zarqa', 'الزرقاء', 'Zarqa'],
            ['balqa', 'البلقاء', 'Balqa'],
            ['madaba', 'مادبا', 'Madaba'],
            ['mafraq', 'المفرق', 'Mafraq'],
            ['jerash', 'جرش', 'Jerash'],
            ['ajloun', 'عجلون', 'Ajloun'],
            ['karak', 'الكرك', 'Karak'],
            ['tafilah', 'الطفيلة', 'Tafilah'],
            ['maan', 'معان', 'Maan'],
            ['aqaba', 'العقبة', 'Aqaba'],
        ];

        foreach ($governorates as [$slug, $ar, $en]) {
            Location::firstOrCreate(['slug' => $slug], [
                'name_ar' => $ar,
                'name_en' => $en,
                'type' => 'governorate',
                'is_active' => true,
            ]);
        }

        $amenities = [
            ['wifi', 'إنترنت', 'Wi-Fi'],
            ['parking', 'موقف سيارات', 'Parking'],
            ['air-conditioning', 'تكييف', 'Air conditioning'],
            ['kitchen', 'مطبخ', 'Kitchen'],
            ['pool', 'مسبح', 'Pool'],
            ['heating', 'تدفئة', 'Heating'],
            ['elevator', 'مصعد', 'Elevator'],
            ['garden', 'حديقة', 'Garden'],
            ['washing-machine', 'غسالة', 'Washing machine'],
            ['workspace', 'مساحة عمل', 'Workspace'],
        ];

        foreach ($amenities as [$slug, $ar, $en]) {
            Amenity::firstOrCreate(['slug' => $slug], [
                'name_ar' => $ar,
                'name_en' => $en,
                'is_active' => true,
            ]);
        }
    }
}

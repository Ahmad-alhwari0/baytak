<?php
namespace App\Http\Requests;
use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class PropertyRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'property_type'=>[$this->isMethod('post')?'required':'sometimes',Rule::in(Property::TYPES)],
            'location_id'=>['nullable','integer',Rule::exists('locations','id')->where('is_active',true)],
            'title'=>['nullable','string','max:150'],
            'description'=>['nullable','string','max:5000'],
            'furnishing_status'=>['nullable',Rule::in(['furnished','unfurnished','semi_furnished'])],
            'area'=>['nullable','numeric','min:0.01','max:99999999.99','decimal:0,2'],
            'bedrooms'=>['nullable','integer','between:0,100'],
            'bathrooms'=>['nullable','integer','between:0,100'],
            'living_rooms'=>['nullable','integer','between:0,100'],
            'floor_number'=>['nullable','integer','between:-10,200'],
            'max_guests'=>['nullable','integer','between:1,1000'],
            'latitude'=>['nullable','numeric','between:29,33.5'],
            'longitude'=>['nullable','numeric','between:34.5,39.5'],
            'address_details'=>['nullable','string','max:500'],
            'arrival_instructions'=>['nullable','string','max:2000'],
            'house_rules'=>['nullable','string','max:3000'],
            'included_services'=>['nullable','string','max:3000'],
            'check_in_time'=>['sometimes','required','date_format:H:i'],
            'check_out_time'=>['sometimes','required','date_format:H:i'],
            'amenity_ids'=>['sometimes','array','max:100'],
            'amenity_ids.*'=>['integer','distinct',Rule::exists('amenities','id')->where('is_active',true)],
        ];
    }
}

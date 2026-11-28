<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\Booking\BookingSettings;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class BookingSettingsController extends Controller
{
    public function __construct(private readonly BookingSettings $settings) {}
    public function show() { return ApiResponse::success($this->settings->all()); }
    public function update(Request $request)
    {
        $data=$request->validate([
            'commission_rate'=>['sometimes','required','numeric','decimal:0,2','between:0,100'],
            'owner_response_hours'=>['sometimes','required','integer','between:1,72'],
            'payment_window_minutes'=>['sometimes','required','integer','between:5,120'],
            'payout_delay_hours'=>['sometimes','required','integer','between:1,168'],
            'cancellation_policy'=>['sometimes','required',Rule::in(['admin_full_refund_before_check_in','admin_no_paid_cancellation'])],
        ]);
        if (isset($data['commission_rate'])) $data['commission_rate']=number_format((float)$data['commission_rate'],2,'.','');
        return ApiResponse::success($this->settings->update($request->user(),$data));
    }
}

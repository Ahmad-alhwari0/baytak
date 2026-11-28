<?php
namespace App\Console\Commands;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use Illuminate\Console\Command;
use Throwable;
class ProcessBookings extends Command
{
    protected $signature='baytak:process-bookings';
    protected $description='Expire unpaid bookings, advance stays and process due mock payouts';
    public function handle(BookingService $service): int
    {
        $processed=0; $errors=0;
        Booking::query()->where(function ($q) {
            $q->where(fn ($q) => $q->whereIn('status',['pending','awaiting_payment'])->where('expires_at','<=',now()))
                ->orWhere(fn ($q) => $q->where('status','confirmed')->where('check_in_at','<=',now()))
                ->orWhere(fn ($q) => $q->where('status','in_progress')->where('check_out_at','<=',now()))
                ->orWhere(fn ($q) => $q->whereIn('status',['in_progress','completed'])->where(fn ($q) => $q->whereNull('cancellation_status')->orWhere('cancellation_status','<>','pending'))->whereHas('payout',fn ($q) => $q->whereIn('status',['pending','on_hold'])->where('available_at','<=',now())));
        })->select('id')->chunkById(200,function ($bookings) use ($service,&$processed,&$errors) {
            foreach ($bookings as $booking) {
                try { $service->advance($booking->id); $processed++; }
                catch (Throwable $e) { report($e); $errors++; $this->error('Could not process booking '.$booking->id); }
            }
        });
        $this->info("Processed $processed booking(s); $errors error(s).");
        return $errors===0?self::SUCCESS:self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\AiSearchHistory;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DeliverSearchAlerts extends Command
{
    protected $signature = 'baytak:deliver-search-alerts';
    protected $description = 'Deliver pending property alerts to eligible users via the configured mailer';

    public function handle(): int
    {
        if (!config('baytak_ai.email_alerts')) {
            return self::SUCCESS;
        }
        $mailer = config('mail.default');
        $transport = config('mail.mailers.'.$mailer.'.transport');
        $smtp = $mailer === 'smtp' && $transport === 'smtp';
        $testMailer = $mailer === 'array' && $transport === 'array' && app()->environment(['local', 'testing']);
        if (!$smtp && !$testMailer) {
            $this->warn('Search alert mailer not configured safely. Pending alerts retained.');

            return self::FAILURE;
        }

        // A shared lock also protects against simultaneous manual invocations.
        $lock = Cache::lock('baytak:search-alert-mail', 300);
        if (!$lock->get()) {
            return self::SUCCESS;
        }
        try {
            $records = AppNotification::where('email_status', 'pending')
                ->whereIn('type', ['saved_search_match', 'price_drop'])
                ->oldest('created_at')->limit(50)->get();
            foreach ($records as $notification) {
                $this->deliver($notification);
            }
        } finally {
            $lock->release();
        }

        // Saved searches are retained; private AI history expires after 30 days.
        AiSearchHistory::where('created_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }

    private function deliver(AppNotification $notification): void
    {
        $user = User::whereKey($notification->user_id)->activeAndVerified()->first();
        if (!$user || (($user->notification_preferences['email'] ?? true) === false)) {
            $notification->email_status = 'not_required';
            $notification->save();

            return;
        }
        try {
            Mail::raw($notification->body.' Open Baytak to view the property.', fn ($mail) => $mail->to($user->email)->subject($notification->title));
            $notification->email_status = 'sent';
            $notification->email_sent_at = now();
        } catch (Throwable) {
            $notification->email_status = 'failed';
        }
        $notification->save();
    }
}

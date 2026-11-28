<?php
namespace App\Console\Commands;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;
class DeliverSearchAlerts extends Command
{
    protected $signature='baytak:deliver-search-alerts';
    protected $description='Deliver pending property alerts to eligible users via the configured mailer';
    public function handle(): int
    {
        if (!config('baytak_ai.email_alerts')) return self::SUCCESS;
        $mailer=config('mail.default');
        $transport=config('mail.mailers.'.$mailer.'.transport');
        if (!($mailer==='smtp' && $transport==='smtp') && !($mailer==='array' && $transport==='array' && app()->environment(['local','testing']))) {
            $this->warn('Search alert mailer not configured safely. Pending alerts retained.'); return self::FAILURE;
        }
        // Scheduler has withoutOverlapping; shared cache lock protects manual command invocations too.
        $lock=\Illuminate\Support\Facades\Cache::lock('baytak:search-alert-mail',300);
        if (!$lock->get()) return self::SUCCESS;
        try {
            $records=AppNotification::where('email_status','pending')->whereIn('type',['saved_search_match','price_drop'])->oldest('created_at')->limit(50)->get();
            foreach ($records as $n) {
                $user=User::whereKey($n->user_id)->where('status','active')->whereNotNull('email_verified_at')->first();
                if (!$user || (($user->notification_preferences['email']??true)===false)) { $n->email_status='not_required'; $n->save(); continue; }
                try {
                    Mail::raw($n->body.' Open Baytak to view the property.',fn ($m)=>$m->to($user->email)->subject($n->title));
                    $n->email_status='sent'; $n->email_sent_at=now();
                } catch (Throwable $e) { $n->email_status='failed'; }
                $n->save();
            }
        } finally { $lock->release(); }
        // Remove old private AI queries; saved searches are kept until deleted by their owner.
        \App\Models\AiSearchHistory::where('created_at','<',now()->subDays(30))->delete();
        return self::SUCCESS;
    }
}

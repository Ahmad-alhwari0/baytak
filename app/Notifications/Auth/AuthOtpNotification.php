<?php

namespace App\Notifications\Auth;

use App\Enums\AuthTokenPurpose;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuthToken;
use App\Models\User;
use DateTime;
use DateTimeImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use RuntimeException;
use SensitiveParameter;

class AuthOtpNotification extends Notification implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $maxExceptions = 3;

   public function __construct(
    #[SensitiveParameter] protected string $code,
    protected string $recipientEmail,
    protected string $tokenHash,
    protected DateTimeImmutable $expiresAt,
    protected AuthTokenPurpose $purpose
) {
    $this->afterCommit();
}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function backoff(): int
    {
        return 15;
    }

    public function retryUntil(): DateTime
    {
        return DateTime::createFromImmutable($this->expiresAt);
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $now = now();

        if ($channel !== 'mail' || !($notifiable instanceof User)
            || $notifiable->trashed() || $notifiable->status !== UserStatus::ACTIVE
            || $notifiable->email !== $this->recipientEmail || $now->gte($this->expiresAt)) {
            return false;
        }

        $eligible = match ($this->purpose) {
            AuthTokenPurpose::EMAIL_VERIFICATION => $notifiable->email_verified_at === null,
            AuthTokenPurpose::PASSWORD_RESET => $notifiable->email_verified_at !== null && $notifiable->password !== null,
            AuthTokenPurpose::ADMIN_LOGIN => $notifiable->email_verified_at !== null
                && $notifiable->password !== null && $notifiable->role === UserRole::ADMIN,
        };

        if (!$eligible) {
            return false;
        }

        return AuthToken::query()
            ->where('user_id', $notifiable->getKey())
            ->where('purpose', $this->purpose->value)
            ->where('token_hash', $this->tokenHash)
            ->where('expires_at', $this->expiresAt)
            ->where('expires_at', '>', $now)
            ->whereNull('consumed_at')
            ->where('attempts', '<', config('otp.max_attempts'))
            ->where(function ($query) use ($now) {
                $query->whereNull('locked_until')->orWhere('locked_until', '<=', $now);
            })->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mailer = config('mail.default');

        if (!in_array($mailer, ['array', 'smtp'], true)
            || config("mail.mailers.{$mailer}.transport") !== $mailer
            || ($mailer === 'array' && !app()->environment('local', 'testing'))) {
            throw new RuntimeException('OTP mailer is not configured safely.');
        }

        [$subject, $greeting, $intro] = match ($this->purpose) {
            AuthTokenPurpose::EMAIL_VERIFICATION => [
                'Verify your Baytak email address', 'Welcome to Baytak!', 'Your email verification code is:',
            ],
            AuthTokenPurpose::PASSWORD_RESET => [
                'Reset your Baytak password', 'Hello!', 'Your password reset code is:',
            ],
            AuthTokenPurpose::ADMIN_LOGIN => [
                'Baytak admin login verification', 'Hello!', 'Your admin login verification code is:',
            ],
        };

        return (new MailMessage)
            ->mailer($mailer)
            ->subject($subject)
            ->greeting($greeting)
            ->line($intro)
            ->line($this->code)
            ->line('This code expires '.config('otp.expires_in_minutes').' minutes after it was issued.')
            ->line('Never share this code with anyone.')
            ->line('If you did not request this code, you can ignore this email.')
            ->salutation('The Baytak Team');
    }
}

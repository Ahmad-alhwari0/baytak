<?php

namespace App\Notifications\Auth;

use App\Enums\AuthTokenPurpose;
use DateTimeImmutable;
use SensitiveParameter;

class EmailVerificationNotification extends AuthOtpNotification
{
    public function __construct(
        #[SensitiveParameter] string $code,
        string $recipientEmail,
        string $tokenHash,
        DateTimeImmutable $expiresAt
    ) {
        parent::__construct($code, $recipientEmail, $tokenHash, $expiresAt, AuthTokenPurpose::EMAIL_VERIFICATION);
    }
}

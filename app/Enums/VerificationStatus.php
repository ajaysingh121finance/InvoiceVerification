<?php

declare(strict_types=1);

namespace App\Enums;

enum VerificationStatus: string
{
    case RECEIVED = 'RECEIVED';
    case ACKNOWLEDGED = 'ACKNOWLEDGED';
    case QUEUED = 'QUEUED';
    case PROCESSING = 'PROCESSING';
    case OCR_PROCESSING = 'OCR_PROCESSING';
    case BRE_PROCESSING = 'BRE_PROCESSING';
    case STP_VERIFIED = 'STP_VERIFIED';
    case REJECTED = 'REJECTED';
    case PENDING_MANUAL_VERIFICATION = 'PENDING_MANUAL_VERIFICATION';
    case MANUAL_VERIFICATION_IN_PROGRESS = 'MANUAL_VERIFICATION_IN_PROGRESS';
    case PENDING_CHECKER_APPROVAL = 'PENDING_CHECKER_APPROVAL';
    case MANUAL_VERIFIED = 'MANUAL_VERIFIED';
    case MANUAL_REJECTED = 'MANUAL_REJECTED';
    case SYSTEM_FAILED = 'SYSTEM_FAILED';
    case WITHDRAWN = 'WITHDRAWN';

    public static function transitionAllowed(string $from, string $to): bool
    {
        $allowed = [
            self::RECEIVED->value => [self::ACKNOWLEDGED->value, self::WITHDRAWN->value],
            self::ACKNOWLEDGED->value => [self::QUEUED->value, self::WITHDRAWN->value],
            self::QUEUED->value => [self::PROCESSING->value, self::SYSTEM_FAILED->value, self::WITHDRAWN->value],
            self::PROCESSING->value => [self::OCR_PROCESSING->value, self::SYSTEM_FAILED->value, self::WITHDRAWN->value],
            self::OCR_PROCESSING->value => [self::BRE_PROCESSING->value, self::SYSTEM_FAILED->value, self::WITHDRAWN->value],
            self::BRE_PROCESSING->value => [self::STP_VERIFIED->value, self::REJECTED->value, self::PENDING_MANUAL_VERIFICATION->value, self::SYSTEM_FAILED->value],
            self::PENDING_MANUAL_VERIFICATION->value => [self::MANUAL_VERIFICATION_IN_PROGRESS->value, self::WITHDRAWN->value],
            self::MANUAL_VERIFICATION_IN_PROGRESS->value => [self::PENDING_CHECKER_APPROVAL->value, self::WITHDRAWN->value],
            self::PENDING_CHECKER_APPROVAL->value => [self::MANUAL_VERIFIED->value, self::MANUAL_REJECTED->value, self::MANUAL_VERIFICATION_IN_PROGRESS->value, self::WITHDRAWN->value],
            self::SYSTEM_FAILED->value => [self::QUEUED->value, self::WITHDRAWN->value],
        ];

        return in_array($to, $allowed[$from] ?? [], true);
    }
}

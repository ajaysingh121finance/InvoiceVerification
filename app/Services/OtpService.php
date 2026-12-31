<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserOtp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    public function issue(User $user, string $purpose = 'LOGIN', int $ttlMinutes = 10): string
    {
        $recent = UserOtp::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('sent_at', '>', now()->subMinute())
            ->exists();

        if ($recent) {
            throw new \RuntimeException('OTP resend cooldown is active.');
        }

        $code = (string) random_int(100000, 999999);

        UserOtp::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'purpose' => $purpose,
            'otp_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttlMinutes),
            'attempt_count' => 0,
            'max_attempt_count' => 5,
            'sent_at' => now(),
        ]);

        return $code;
    }

    public function verify(User $user, string $code, string $purpose = 'LOGIN'): bool
    {
        return DB::transaction(function () use ($user, $code, $purpose): bool {
            $otp = UserOtp::where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('sent_at')
                ->lockForUpdate()
                ->first();

            if (! $otp || $otp->attempt_count >= $otp->max_attempt_count) {
                return false;
            }

            if (! Hash::check($code, $otp->otp_hash)) {
                $otp->increment('attempt_count');

                return false;
            }

            $otp->update(['consumed_at' => now()]);

            return true;
        }, 3);
    }
}

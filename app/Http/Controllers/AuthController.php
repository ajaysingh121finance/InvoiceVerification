<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\LoginOtpNotification;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otpService) {}

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $emailHash = hash('sha256', mb_strtolower(trim($credentials['email'])));
        $user = User::where('email_hash', $emailHash)
            ->orWhere('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password) || $user->status !== 'ACTIVE') {
            if ($user) {
                $failedCount = $user->failed_login_count + 1;
                $updates = ['failed_login_count' => $failedCount];
                if ($failedCount >= 5) {
                    $updates['locked_until'] = now()->addMinutes(15);
                }
                $user->forceFill($updates)->save();
            }
            $this->recordAuthentication($user?->tenant_id, $emailHash, 'LOGIN_FAILED', false, 'INVALID_CREDENTIALS', $request);

            return back()->withErrors(['email' => 'The provided credentials are invalid.'])->withInput();
        }

        if ($user->locked_until && $user->locked_until->isFuture()) {
            $this->recordAuthentication($user->tenant_id, $emailHash, 'LOGIN_FAILED', false, 'ACCOUNT_LOCKED', $request);

            return back()->withErrors(['email' => 'This account is temporarily locked.']);
        }

        try {
            $code = $this->otpService->issue($user);
            $user->notify(new LoginOtpNotification($code));
            Log::channel('single')->info('OTP issued', ['user_id' => $user->id, 'tenant_id' => $user->tenant_id, 'purpose' => 'LOGIN']);
            $request->session()->put('otp_user_id', $user->id);
            $request->session()->put('otp_debug_code', app()->isLocal() ? $code : null);
            $this->recordAuthentication($user->tenant_id, $emailHash, 'OTP_ISSUED', true, null, $request);

            return redirect()->route('otp.form');
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['email' => $exception->getMessage()])->withInput();
        }
    }

    public function showOtp(Request $request)
    {
        abort_if(! $request->session()->has('otp_user_id'), 403);

        return view('auth.otp');
    }

    public function verifyOtp(Request $request)
    {
        $request->validate(['code' => ['required', 'digits:6']]);
        $userId = (int) $request->session()->get('otp_user_id');
        $user = User::findOrFail($userId);

        if (! $this->otpService->verify($user, $request->string('code')->toString())) {
            $this->recordAuthentication($user->tenant_id, hash('sha256', mb_strtolower($user->email)), 'OTP_FAILED', false, 'INVALID_OR_EXPIRED_OTP', $request);

            return back()->withErrors(['code' => 'The OTP is invalid, expired or attempt limits exceeded.']);
        }

        $request->session()->forget(['otp_user_id', 'otp_debug_code']);
        $request->session()->regenerate();
        Auth::login($user);
        $user->forceFill(['failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        $this->recordAuthentication($user->tenant_id, hash('sha256', mb_strtolower($user->email)), 'LOGIN_SUCCESS', true, null, $request);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $this->recordAuthentication($user->tenant_id, hash('sha256', mb_strtolower($user->email)), 'LOGOUT', true, null, $request);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function recordAuthentication(?int $tenantId, string $identityHash, string $event, bool $success, ?string $reason, Request $request): void
    {
        try {
            DB::table('authentication_logs')->insert([
                'tenant_id' => $tenantId,
                'actor_identity_hash' => $identityHash,
                'event_type' => $event,
                'success' => $success,
                'failure_reason' => $reason,
                'mfa_method' => 'EMAIL_OTP',
                'ip_hash' => hash('sha256', (string) $request->ip()),
                'user_agent_hash' => hash('sha256', (string) $request->userAgent()),
                'correlation_id' => Str::uuid()->toString(),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::error('Authentication log write failed', ['exception' => $exception::class]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function showForgot()
    {
        return view('auth.forgot');
    }

    public function sendReset(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $emailHash = hash('sha256', mb_strtolower(trim($data['email'])));
        $user = User::where('email', $data['email'])->orWhere('email_hash', $emailHash)->first();

        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['tenant_id' => $user->tenant_id, 'email' => $data['email']],
                ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30), 'consumed_at' => null, 'created_at' => now()],
            );
        }

        return back()->with('status', 'If the account exists, password reset instructions have been sent.');
    }

    public function showReset(Request $request)
    {
        return view('auth.reset', ['token' => $request->route('token'), 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'min:12'],
        ]);

        $row = DB::table('password_reset_tokens')
            ->where('email', $data['email'])
            ->where('token_hash', hash('sha256', $data['token']))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $row) {
            return back()->withErrors(['email' => 'Reset token is invalid or expired.']);
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        DB::table('password_reset_tokens')->where('email', $data['email'])->update(['consumed_at' => now()]);

        return redirect()->route('login')->with('status', 'Password reset successfully.');
    }
}

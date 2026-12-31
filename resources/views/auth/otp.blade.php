<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verify OTP</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="grid min-h-screen place-items-center bg-[#F8FAFC] p-6"><main class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
<h1 class="text-2xl font-semibold text-[#163A5F]">Enter verification code</h1>
<p class="mt-1 text-sm text-slate-500">A six-digit OTP was sent to your email.</p>
@if ($errors->any())<div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
@if (session('otp_debug_code'))<div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Development OTP: {{ session('otp_debug_code') }}</div>@endif
<form method="POST" action="{{ route('otp.verify') }}" class="mt-6">
@csrf
<label for="code" class="mb-1.5 block text-sm font-medium text-slate-700">Six-digit OTP</label>
<input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required class="w-full rounded-lg border border-slate-300 px-3 py-3 text-center text-xl tracking-[0.35em] outline-none focus:border-[#163A5F] focus:ring-2 focus:ring-[#163A5F]/10">
<button type="submit" class="mt-4 w-full rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Verify and continue</button>
</form></main></body></html>

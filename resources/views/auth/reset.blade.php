<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reset password</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="grid min-h-screen place-items-center bg-[#F8FAFC] p-6"><main class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h1 class="text-2xl font-semibold text-[#163A5F]">Reset password</h1>
@if ($errors->any())<div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">@csrf<input type="hidden" name="token" value="{{ $token }}">
<label class="block text-sm font-medium text-slate-700">Email<input name="email" type="email" value="{{ $email }}" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
<label class="block text-sm font-medium text-slate-700">New password<input name="password" type="password" minlength="12" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
<label class="block text-sm font-medium text-slate-700">Confirm password<input name="password_confirmation" type="password" minlength="12" required class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
<button type="submit" class="w-full rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Reset password</button></form></main></body></html>

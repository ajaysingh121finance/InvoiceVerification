<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Forgot password</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="grid min-h-screen place-items-center bg-[#F8FAFC] p-6"><main class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm"><h1 class="text-2xl font-semibold text-[#163A5F]">Forgot password</h1>
@if (session('status'))<div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif
<form method="POST" action="{{ route('password.email') }}" class="mt-6">@csrf
<label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label><input id="email" name="email" type="email" required class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm"><button type="submit" class="mt-4 w-full rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Send reset link</button></form></main></body></html>

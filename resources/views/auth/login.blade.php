<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — Invoice Verification Suite</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
</head>
<body class="min-h-screen bg-[#F8FAFC]">
    <main class="grid min-h-screen lg:grid-cols-2">
        <section class="hidden items-center justify-center bg-[#163A5F] p-12 text-white lg:flex">
            <div class="max-w-md">
                <img src="{{ asset('121finance-logo.svg') }}" alt="121finance" class="mb-8 h-auto w-84 max-w-full rounded-lg bg-white px-5 py-4 shadow-sm">
                <div class="text-3xl font-semibold">Invoice Verification Suite</div>
                <p class="mt-4 text-slate-200">Secure invoice verification for NBFCs and banks.</p>
            </div>
        </section>
        <section class="flex items-center justify-center p-6">
            <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <img src="{{ asset('121finance-logo.svg') }}" alt="121finance" class="mb-6 h-auto w-52 max-w-full lg:hidden">
                <h1 class="text-2xl font-semibold text-[#163A5F]">Sign in</h1>
                <p class="mt-1 text-sm text-slate-500">Enter your credentials to continue.</p>
                @if ($errors->any())
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $errors->first() }}
                    </div>
                @endif
                <form method="POST" action="{{ route('login.submit') }}" class="mt-6 space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-[#163A5F] focus:ring-2 focus:ring-[#163A5F]/10">
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                        <input id="password" name="password" type="password" required autocomplete="current-password" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-[#163A5F] focus:ring-2 focus:ring-[#163A5F]/10">
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#102E4A]">Continue</button>
                </form>
                <a href="{{ route('password.request') }}" class="mt-4 block text-center text-sm text-[#163A5F] hover:underline">Forgot password?</a>
            </div>
        </section>
    </main>
</body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
</head>
<body class="min-h-screen bg-[#F8FAFC] text-slate-800" x-data="{ sidebarOpen: false, profileOpen: false, notificationOpen: false }">
    <div class="flex min-h-screen">
        <aside class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full border-r border-slate-200 bg-[#163A5F] text-white transition-transform lg:static lg:translate-x-0" :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-16 items-center px-6 text-lg font-semibold">Invoice Verification</div>
            <nav class="space-y-1 px-3 py-4 text-sm">
                @can('view-dashboard')
                    <a href="{{ route('dashboard') }}" class="flex items-center rounded-lg px-3 py-2.5 {{ request()->routeIs('dashboard') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Dashboard</a>
                @endcan
                @can('view-invoices')
                    <a href="{{ route('invoices.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('invoices.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Invoices</a>
                    <a href="{{ route('customers.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('customers.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Customers</a>
                @endcan
                @can('view-manual-verification')
                    <a href="{{ route('manual-verification.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('manual-verification.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Manual Verification</a>
                @endcan
                @can('view-ledgers')
                    <a href="{{ route('ledgers.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('ledgers.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Ledgers</a>
                @endcan
                @can('manage-rules')
                    <a href="#" class="block rounded-lg px-3 py-2.5 text-slate-200 hover:bg-white/10">Business Rules</a>
                @endcan
                @can('manage-platform-settings')
                    <a href="{{ route('settings.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('settings.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Settings</a>
                @endcan
                @can('manage-users')
                    <a href="{{ route('users.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('users.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">Users &amp; Roles</a>
                @endcan
                @can('view-invoices')
                    <a href="{{ route('eway-bills.index') }}" class="block rounded-lg px-3 py-2.5 {{ request()->routeIs('eway-bills.*') ? 'bg-white/12 text-white' : 'text-slate-200 hover:bg-white/10' }}">E-way Bills</a>
                @endcan
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 lg:px-8">
                <button type="button" class="rounded-lg p-2 text-slate-600 lg:hidden" @click="sidebarOpen = !sidebarOpen" aria-label="Toggle navigation">
                    <span class="block h-0.5 w-5 bg-slate-700"></span>
                    <span class="mt-1 block h-0.5 w-5 bg-slate-700"></span>
                    <span class="mt-1 block h-0.5 w-5 bg-slate-700"></span>
                </button>
                <div class="hidden text-sm text-slate-500 lg:block">{{ $breadcrumbs ?? 'Dashboard' }}</div>
                <div class="flex items-center gap-3">
                    <button type="button" class="relative rounded-lg p-2 text-slate-500 hover:bg-slate-100" @click="notificationOpen = !notificationOpen" aria-label="Notifications">
                        <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-[#DC2626]"></span>
                        Notifications
                    </button>
                    <div class="relative">
                        <button type="button" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-100" @click="profileOpen = !profileOpen">
                            <span class="grid h-8 w-8 place-items-center rounded-full bg-[#163A5F] text-xs font-semibold text-white">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
                            <span class="hidden sm:block">{{ auth()->user()->name }}</span>
                        </button>
                        <div x-show="profileOpen" x-cloak @click.outside="profileOpen = false" class="absolute right-0 mt-2 w-48 rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                            <a href="#" class="block rounded px-3 py-2 text-sm hover:bg-slate-50">Profile</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="w-full rounded px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50">Logout</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 p-4 lg:p-8">
                @if (session('status'))
                    <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
                @endif
                {{ $slot }}
            </main>

            <footer class="border-t border-slate-200 px-4 py-4 text-center text-xs text-slate-500 lg:px-8">Invoice Verification Suite</footer>
        </div>
    </div>
</body>
</html>

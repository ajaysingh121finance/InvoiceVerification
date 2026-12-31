<x-layouts.app title="Users" breadcrumbs="Settings / Users">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-[#163A5F]">Users</h1>
            <p class="mt-1 text-sm text-slate-500">Manage tenant users and assigned roles.</p>
        </div><a href="{{ route('users.create') }}"
            class="rounded-lg bg-[#163A5F] px-4 py-2.5 text-sm font-semibold text-white">Add user</a>
    </div>
    <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Name</th>
                        <th class="px-5 py-3">Email</th>
                        <th class="px-5 py-3">Roles</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($users as $user)
                        <tr>
                            <td class="px-5 py-3 font-medium">{{ $user->name }}</td>
                            <td class="px-5 py-3">{{ $user->email }}</td>
                            <td class="px-5 py-3">{{ $user->roles->pluck('code')->implode(', ') ?: '—' }}</td>
                            <td class="px-5 py-3">{{ $user->status }}</td>
                    </tr>@empty<tr>
                            <td colspan="4" class="px-5 py-12 text-center text-slate-500">No users.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 p-4">{{ $users->links() }}</div>
    </section>
</x-layouts.app>

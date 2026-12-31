<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $users = User::where('tenant_id', $tenantId)->with('roles')->latest('created_at')->paginate(20);

        return view('settings.users.index', compact('users'));
    }

    public function create(Request $request): View
    {
        $tenantId = (int) $request->user()->tenant_id;
        $roles = Role::where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('settings.users.create', compact('roles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12'],
            'status' => ['required', 'in:ACTIVE,INACTIVE,LOCKED'],
            'role_id' => ['required', 'integer'],
        ]);

        $role = Role::where('tenant_id', $tenantId)->where('id', $data['role_id'])->firstOrFail();
        $emailHash = hash('sha256', mb_strtolower(trim($data['email'])));

        $user = User::create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'name' => $data['name'],
            'email' => mb_strtolower(trim($data['email'])),
            'email_hash' => $emailHash,
            'password' => Hash::make($data['password']),
            'status' => $data['status'],
            'email_verified_at' => now(),
        ]);
        $user->roles()->syncWithoutDetaching([$role->id => ['tenant_id' => $tenantId, 'assigned_at' => now()]]);

        return redirect()->route('users.index')->with('status', 'User created successfully.');
    }
}

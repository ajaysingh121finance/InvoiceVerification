<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $tenant = Tenant::where('code', 'DEMO-NBFC')->first();

        if (! $tenant) {
            $tenant = Tenant::create([
                'public_id' => (string) Str::uuid(),
                'code' => 'DEMO-NBFC',
                'name' => 'Demo NBFC',
                'status' => 'ACTIVE',
            ]);
        } else {
            $tenant->update(['name' => 'Demo NBFC', 'status' => 'ACTIVE']);
        }

        $permissions = [
            'dashboard.view',
            'invoice.view', 'invoice.submit', 'invoice.verify', 'invoice.approve',
            'verification.view', 'verification.verify', 'verification.approve',
            'ledger.view', 'ledger.manage',
            'rule.view', 'rule.manage',
            'settings.manage', 'user.manage', 'integration.manage', 'audit.view', 'platform.admin',
        ];

        foreach ($permissions as $code) {
            Permission::firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                ['name' => Str::headline($code), 'description' => null],
            );
        }

        $roleDefinitions = [
            'ADMIN' => $permissions,
            'SETUP_ADMIN' => ['settings.manage', 'rule.view', 'rule.manage', 'integration.manage', 'user.manage', 'audit.view'],
            'VIEWER' => ['dashboard.view', 'invoice.view', 'verification.view', 'ledger.view'],
            'VERIFIER' => ['dashboard.view', 'invoice.view', 'verification.view', 'verification.verify', 'invoice.verify', 'ledger.view'],
            'CHECKER' => ['dashboard.view', 'invoice.view', 'verification.view', 'verification.approve', 'invoice.approve', 'ledger.view', 'audit.view'],
        ];

        foreach ($roleDefinitions as $code => $rolePermissions) {
            $role = Role::firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                ['name' => Str::headline($code), 'is_system_role' => true],
            );

            $permissionIds = [];
            foreach ($rolePermissions as $permissionCode) {
                $permission = Permission::where('tenant_id', $tenant->id)->where('code', $permissionCode)->firstOrFail();
                $permissionIds[$permission->id] = ['tenant_id' => $tenant->id];
            }

            $role->permissions()->sync($permissionIds);
        }

        $user = User::where('email', 'admin@example.com')->first();

        if ($user) {
            $user->forceFill([
                'tenant_id' => $tenant->id,
                'name' => 'Foundation Admin',
                'email_hash' => hash('sha256', 'admin@example.com'),
                'password' => 'ChangeMe123!',
                'status' => 'ACTIVE',
                'failed_login_count' => 0,
                'locked_until' => null,
                'email_verified_at' => now(),
            ])->save();
        } else {
            $user = User::create([
                'tenant_id' => $tenant->id,
                'public_id' => (string) Str::uuid(),
                'name' => 'Foundation Admin',
                'email' => 'admin@example.com',
                'email_hash' => hash('sha256', 'admin@example.com'),
                'password' => 'ChangeMe123!',
                'status' => 'ACTIVE',
                'email_verified_at' => now(),
            ]);
        }
        $adminRole = Role::where('tenant_id', $tenant->id)->where('code', 'ADMIN')->firstOrFail();
        $user->roles()->syncWithoutDetaching([$adminRole->id => ['tenant_id' => $tenant->id, 'assigned_at' => now()]]);

        // $this->call([
        //     RoleSeeder::class,
        //     PermissionSeeder::class,
        //     TenantSeeder::class,
        // ]);
    }
}

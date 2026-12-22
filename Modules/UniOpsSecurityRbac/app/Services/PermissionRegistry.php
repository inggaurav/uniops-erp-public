<?php

namespace Modules\UniOpsSecurityRbac\Services;

use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\UniOpsSecurityRbac\Contracts\RegistersUniOpsPermissions;
use Modules\UniOpsSecurityRbac\Models\PermissionRegistration;
use RuntimeException;

class PermissionRegistry
{
    /**
     * In-memory cache of registered permissions.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $inMemoryRegistry = [];

    /**
     * Register a batch of permissions owned by a specific module.
     *
     * @param  array<int, array{name: string, display_name?: string, description?: string}>  $permissions
     */
    public function register(string $module, array $permissions): void
    {
        $module = strtolower(trim($module));

        $hasTables = Schema::hasTable('rbac_permission_registrations') && Schema::hasTable('permissions');

        if (! $hasTables) {
            foreach ($permissions as $item) {
                $permissionName = strtolower(trim($item['name']));
                $this->inMemoryRegistry[$permissionName] = [
                    'module' => $module,
                    'name' => $permissionName,
                    'display_name' => $item['display_name'] ?? $permissionName,
                    'description' => $item['description'] ?? null,
                ];
            }

            return;
        }

        DB::transaction(function () use ($module, $permissions) {
            foreach ($permissions as $item) {
                $permissionName = strtolower(trim($item['name']));
                $displayName = $item['display_name'] ?? $permissionName;
                $description = $item['description'] ?? null;

                // Check in-memory / database for collision by another module
                $existing = PermissionRegistration::where('permission_name', $permissionName)->first();

                if ($existing && strtolower($existing->module) !== $module) {
                    throw new RuntimeException(
                        "Permission collision: '{$permissionName}' is already registered by module '{$existing->module}'."
                    );
                }

                // Upsert registration tracking
                PermissionRegistration::updateOrCreate(
                    ['permission_name' => $permissionName],
                    [
                        'module' => $module,
                        'display_name' => $displayName,
                        'description' => $description,
                    ]
                );

                // Parse module.resource.action or resource.action for base permissions table
                $parts = explode('.', $permissionName);
                $action = array_pop($parts) ?: 'manage';
                $resource = array_pop($parts) ?: 'general';
                $permModule = ! empty($parts) ? implode('.', $parts) : $module;

                Permission::updateOrCreate(
                    ['name' => $permissionName],
                    [
                        'module' => $permModule,
                        'resource' => $resource,
                        'action' => $action,
                    ]
                );

                $this->inMemoryRegistry[$permissionName] = [
                    'module' => $module,
                    'name' => $permissionName,
                    'display_name' => $displayName,
                    'description' => $description,
                ];
            }
        });
    }

    /**
     * Register permissions from a provider implementing RegistersUniOpsPermissions.
     */
    public function registerFromProvider(string $module, RegistersUniOpsPermissions $provider): void
    {
        $this->register($module, $provider->permissions());
    }

    /**
     * Register default core system permissions.
     */
    public function registerDefaultPermissions(): void
    {
        $corePermissions = [
            // Institution & Governance
            ['name' => 'institution.view', 'display_name' => 'View Institution Structure'],
            ['name' => 'institution.manage', 'display_name' => 'Manage Institution Governance'],

            // Campus
            ['name' => 'campus.view', 'display_name' => 'View Campus Details'],
            ['name' => 'campus.manage', 'display_name' => 'Manage Campus Operations'],
            ['name' => 'campus.switch', 'display_name' => 'Switch Active Campus Context'],

            // Faculty
            ['name' => 'faculty.view', 'display_name' => 'View Faculty Details'],
            ['name' => 'faculty.manage', 'display_name' => 'Manage Faculty & Academic Programs'],

            // Department
            ['name' => 'department.view', 'display_name' => 'View Department Details'],
            ['name' => 'department.manage', 'display_name' => 'Manage Department & Course Offerings'],

            // Users & Security
            ['name' => 'users.view', 'display_name' => 'View Institutional Users'],
            ['name' => 'users.create', 'display_name' => 'Create New Users'],
            ['name' => 'users.update', 'display_name' => 'Update Existing Users'],
            ['name' => 'users.deactivate', 'display_name' => 'Deactivate Users'],

            // Roles & Permissions
            ['name' => 'roles.view', 'display_name' => 'View Roles'],
            ['name' => 'roles.create', 'display_name' => 'Create Custom Roles'],
            ['name' => 'roles.update', 'display_name' => 'Update Role Definitions'],
            ['name' => 'roles.delete', 'display_name' => 'Delete Roles'],
            ['name' => 'roles.assign', 'display_name' => 'Assign Scoped Roles'],
            ['name' => 'roles.revoke', 'display_name' => 'Revoke Scoped Roles'],

            ['name' => 'permissions.view', 'display_name' => 'View Permissions'],
            ['name' => 'permissions.assign', 'display_name' => 'Assign Permissions to Roles'],
            ['name' => 'permissions.revoke', 'display_name' => 'Revoke Permissions from Roles'],

            // Academic & Student Lifecycle
            ['name' => 'students.view', 'display_name' => 'View Students'],
            ['name' => 'students.create', 'display_name' => 'Admit / Create Students'],
            ['name' => 'students.update', 'display_name' => 'Update Student Dossiers'],

            ['name' => 'admissions.view', 'display_name' => 'View Admissions Pipeline'],
            ['name' => 'admissions.manage', 'display_name' => 'Manage Admissions & Leads'],

            ['name' => 'fees.view', 'display_name' => 'View Tuition & Fees'],
            ['name' => 'fees.manage', 'display_name' => 'Manage Fee Structures & Invoices'],

            ['name' => 'examinations.view', 'display_name' => 'View Examinations & Grades'],
            ['name' => 'examinations.manage', 'display_name' => 'Manage Exams & Grade Entry'],

            // Reporting & Audit
            ['name' => 'reports.view', 'display_name' => 'View Academic Reports'],
            ['name' => 'reports.export', 'display_name' => 'Export Institutional Reports'],
            ['name' => 'audit.view', 'display_name' => 'View Security Audit Logs'],
        ];

        $this->register('uniops-security-rbac-multicampus', $corePermissions);
    }

    /**
     * Get all registered permissions.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return PermissionRegistration::all()->keyBy('permission_name')->toArray();
    }
}

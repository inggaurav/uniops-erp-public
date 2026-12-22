<?php

namespace Modules\UniOpsSecurityRbac\Services;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsSecurityRbac\Contracts\ScopeResolverInterface;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Models\ScopedRoleAssignment;
use RuntimeException;

class InstitutionalAuthorizationService
{
    /**
     * In-memory request-level permission cache.
     *
     * @var array<string, bool>
     */
    protected array $requestDecisionCache = [];

    public function __construct(
        protected ScopeResolverInterface $scopeResolver,
        protected SecurityAuditService $auditService,
    ) {}

    /**
     * Check if user is an authoritative Super Admin.
     */
    public function isSuperAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        // Must derive strictly from trusted server-side user entity
        return $user->role === 'super_admin';
    }

    /**
     * Primary authorization check: evaluates permission + target resource scope.
     */
    public function can(?User $user, string $permission, mixed $resource = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $resolved = $this->scopeResolver->resolveResourceScope($resource);

        if ($resolved !== null) {
            [$scopeType, $scopeId] = $resolved;

            return $this->canAt($user, $permission, $scopeType, $scopeId);
        }

        return $this->canInActiveContext($user, $permission);
    }

    /**
     * Evaluates permission against a specific organizational scope.
     */
    public function canAt(
        User $user,
        string $permission,
        string|InstitutionalScopeType $scopeType,
        ?int $scopeId = null
    ): bool {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $type = $scopeType instanceof InstitutionalScopeType ? $scopeType : InstitutionalScopeType::from(strtoupper((string) $scopeType));
        $permission = strtolower(trim($permission));

        $cacheKey = "user_{$user->id}_{$permission}_{$type->value}_{$scopeId}";
        if (isset($this->requestDecisionCache[$cacheKey])) {
            return $this->requestDecisionCache[$cacheKey];
        }

        // Fetch all active, unexpired role assignments for user
        $assignments = ScopedRoleAssignment::query()
            ->forUser($user->id)
            ->active()
            ->with(['role.permissions'])
            ->get();

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role) {
                continue;
            }

            // Check if assignment's role grants the requested permission
            $hasPermission = $role->permissions->contains(function ($perm) use ($permission) {
                return strtolower($perm->name) === $permission;
            });

            if (! $hasPermission) {
                continue;
            }

            // Check if assignment's scope covers the target scope
            if ($this->scopeResolver->covers($assignment->scope_type, $assignment->scope_id, $type, $scopeId)) {
                $this->requestDecisionCache[$cacheKey] = true;

                return true;
            }
        }

        $this->requestDecisionCache[$cacheKey] = false;

        return false;
    }

    /**
     * Evaluates permission within the user's active session/context.
     */
    public function canInActiveContext(User $user, string $permission): bool
    {
        if ($this->isSuperAdmin($user)) {
            return true;
        }

        $permission = strtolower(trim($permission));
        $activeAssignmentId = session('active_role_assignment_id');

        if ($activeAssignmentId) {
            $assignment = ScopedRoleAssignment::query()
                ->where('id', $activeAssignmentId)
                ->where('user_id', $user->id)
                ->with(['role.permissions'])
                ->first();

            if ($assignment && $assignment->isCurrentlyValid()) {
                $hasPermission = $assignment->role?->permissions->contains(function ($perm) use ($permission) {
                    return strtolower($perm->name) === $permission;
                });

                if ($hasPermission) {
                    return true;
                }
            }
        }

        // Check if user has ANY active assignment with this permission across any valid scope
        $assignments = ScopedRoleAssignment::query()
            ->forUser($user->id)
            ->active()
            ->with(['role.permissions'])
            ->get();

        foreach ($assignments as $assignment) {
            $hasPermission = $assignment->role?->permissions->contains(function ($perm) use ($permission) {
                return strtolower($perm->name) === $permission;
            });

            if ($hasPermission) {
                return true;
            }
        }

        return false;
    }

    /**
     * Assign a scoped role to a user.
     *
     * @param  array<string, mixed>  $options
     */
    public function assignRole(
        User $user,
        Role|int|string $role,
        string|InstitutionalScopeType $scopeType,
        ?int $scopeId = null,
        array $options = []
    ): ScopedRoleAssignment {
        $roleModel = $this->resolveRole($role);
        $type = $scopeType instanceof InstitutionalScopeType ? $scopeType : InstitutionalScopeType::from(strtoupper((string) $scopeType));

        return DB::transaction(function () use ($user, $roleModel, $type, $scopeId, $options) {
            $organizationId = $options['organization_id'] ?? null;
            $workspaceId = $options['workspace_id'] ?? null;

            // If Campus scope, automatically resolve and attach Workspace & Organization
            if ($type === InstitutionalScopeType::CAMPUS && $scopeId && class_exists(Campus::class)) {
                $campus = Campus::find($scopeId);
                if ($campus) {
                    $organizationId = $organizationId ?? $campus->organization_id;
                    $workspaceId = $workspaceId ?? $campus->workspace_id;

                    // Automatically ensure WorkspaceMembership exists
                    if ($workspaceId) {
                        $user->workspaces()->syncWithoutDetaching([
                            $workspaceId => ['role_id' => $roleModel->id],
                        ]);
                    }
                }
            }

            $assignment = ScopedRoleAssignment::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'role_id' => $roleModel->id,
                    'scope_type' => $type->value,
                    'scope_id' => $scopeId,
                ],
                [
                    'organization_id' => $organizationId,
                    'workspace_id' => $workspaceId,
                    'assigned_by' => $options['assigned_by'] ?? auth()->id(),
                    'starts_at' => $options['starts_at'] ?? null,
                    'expires_at' => $options['expires_at'] ?? null,
                    'is_active' => $options['is_active'] ?? true,
                    'metadata' => $options['metadata'] ?? null,
                ]
            );

            $this->clearUserPermissionCache($user);

            $this->auditService->log(
                action: 'role.assigned',
                actor: auth()->user(),
                targetType: 'User',
                targetId: (string) $user->id,
                scopeType: $type->value,
                scopeId: $scopeId,
                organizationId: $organizationId,
                workspaceId: $workspaceId,
                after: [
                    'role' => $roleModel->name,
                    'scope_type' => $type->value,
                    'scope_id' => $scopeId,
                    'starts_at' => $options['starts_at'] ?? null,
                    'expires_at' => $options['expires_at'] ?? null,
                ]
            );

            return $assignment;
        });
    }

    /**
     * Revoke a scoped role assignment from a user.
     */
    public function revokeRole(
        User $user,
        Role|int|string $role,
        string|InstitutionalScopeType $scopeType,
        ?int $scopeId = null
    ): bool {
        $roleModel = $this->resolveRole($role);
        $type = $scopeType instanceof InstitutionalScopeType ? $scopeType : InstitutionalScopeType::from(strtoupper((string) $scopeType));

        return DB::transaction(function () use ($user, $roleModel, $type, $scopeId) {
            $assignment = ScopedRoleAssignment::query()
                ->where('user_id', $user->id)
                ->where('role_id', $roleModel->id)
                ->where('scope_type', $type->value)
                ->where('scope_id', $scopeId)
                ->first();

            if (! $assignment) {
                return false;
            }

            $beforeState = [
                'role' => $roleModel->name,
                'scope_type' => $type->value,
                'scope_id' => $scopeId,
            ];

            $assignment->delete();

            $this->clearUserPermissionCache($user);

            $this->auditService->log(
                action: 'role.revoked',
                actor: auth()->user(),
                targetType: 'User',
                targetId: (string) $user->id,
                scopeType: $type->value,
                scopeId: $scopeId,
                organizationId: $assignment->organization_id,
                workspaceId: $assignment->workspace_id,
                before: $beforeState
            );

            return true;
        });
    }

    /**
     * Switch active role context without re-authenticating.
     */
    public function switchRoleContext(User $user, int $assignmentId): ScopedRoleAssignment
    {
        $assignment = ScopedRoleAssignment::query()
            ->where('id', $assignmentId)
            ->where('user_id', $user->id)
            ->with(['role', 'organization', 'workspace'])
            ->first();

        if (! $assignment) {
            throw new AuthorizationException('The requested role assignment does not exist for this user.');
        }

        if (! $assignment->isCurrentlyValid()) {
            throw new AuthorizationException('The selected role assignment is expired or inactive.');
        }

        session([
            'active_role_assignment_id' => $assignment->id,
            'active_role_name' => $assignment->role?->name,
            'active_scope_type' => $assignment->scope_type->value,
            'active_scope_id' => $assignment->scope_id,
            'active_organization_id' => $assignment->organization_id,
            'active_workspace_id' => $assignment->workspace_id,
        ]);

        $this->auditService->log(
            action: 'context.role_switched',
            actor: $user,
            targetType: 'ScopedRoleAssignment',
            targetId: (string) $assignment->id,
            scopeType: $assignment->scope_type->value,
            scopeId: $assignment->scope_id,
            organizationId: $assignment->organization_id,
            workspaceId: $assignment->workspace_id
        );

        return $assignment;
    }

    /**
     * Switch active campus context and derive trusted workspace server-side.
     */
    public function switchCampusContext(User $user, int $campusId): Campus
    {
        if (! class_exists(Campus::class)) {
            throw new RuntimeException('Institutional Hierarchy module is not installed.');
        }

        $campus = Campus::find($campusId);
        if (! $campus || ! $campus->is_active) {
            $this->auditService->log(
                action: 'campus.switch_rejected',
                actor: $user,
                targetType: 'Campus',
                targetId: (string) $campusId,
                metadata: ['reason' => 'Campus not found or inactive']
            );
            throw new AuthorizationException('Campus not found or inactive.');
        }

        // Verify user has role authorization covering this campus
        $hasAccess = $this->canAt($user, 'campus.view', InstitutionalScopeType::CAMPUS, $campus->id)
            || $this->canAt($user, 'campus.switch', InstitutionalScopeType::CAMPUS, $campus->id);

        if (! $hasAccess) {
            $this->auditService->log(
                action: 'campus.switch_rejected',
                actor: $user,
                targetType: 'Campus',
                targetId: (string) $campus->id,
                scopeType: 'CAMPUS',
                scopeId: $campus->id,
                organizationId: $campus->organization_id,
                workspaceId: $campus->workspace_id,
                metadata: ['reason' => 'Unauthorized campus switch attempt']
            );
            throw new AuthorizationException("Unauthorized access: User cannot switch to Campus '{$campus->name}'.");
        }

        // Ensure user has valid WorkspaceMembership for campus workspace if configured
        if ($campus->workspace_id) {
            $user->workspaces()->syncWithoutDetaching([$campus->workspace_id]);
        }

        session([
            'active_campus_id' => $campus->id,
            'active_organization_id' => $campus->organization_id,
            'active_workspace_id' => $campus->workspace_id,
        ]);

        $this->auditService->log(
            action: 'campus.switched',
            actor: $user,
            targetType: 'Campus',
            targetId: (string) $campus->id,
            scopeType: 'CAMPUS',
            scopeId: $campus->id,
            organizationId: $campus->organization_id,
            workspaceId: $campus->workspace_id
        );

        return $campus;
    }

    /**
     * Clear all permission cache for a user.
     */
    public function clearUserPermissionCache(User|int $user): void
    {
        $userId = $user instanceof User ? $user->id : (int) $user;
        $this->requestDecisionCache = [];

        Cache::forget("user_effective_permissions_{$userId}");
    }

    /**
     * Resolve Role model from id, name, or instance.
     */
    protected function resolveRole(Role|int|string $role): Role
    {
        if ($role instanceof Role) {
            return $role;
        }

        if (is_numeric($role)) {
            $model = Role::find($role);
            if ($model) {
                return $model;
            }
        }

        $model = Role::where('name', (string) $role)->first();
        if ($model) {
            return $model;
        }

        // Create default system role if not found
        return Role::create([
            'name' => (string) $role,
            'display_name' => ucwords(str_replace(['-', '_'], ' ', (string) $role)),
            'is_system' => true,
        ]);
    }
}

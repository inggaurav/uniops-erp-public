<?php

namespace Modules\UniOpsSecurityRbac\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Models\ScopedRoleAssignment;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Symfony\Component\HttpFoundation\Response;

class RevalidateInstitutionalContext
{
    public function __construct(
        protected InstitutionalAuthorizationService $authService,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($this->authService->isSuperAdmin($user)) {
            return $next($request);
        }

        // 1. Revalidate active role assignment
        $activeAssignmentId = session('active_role_assignment_id');
        if ($activeAssignmentId) {
            $assignment = ScopedRoleAssignment::find($activeAssignmentId);

            if (! $assignment || (int) $assignment->user_id !== (int) $user->id || ! $assignment->isCurrentlyValid()) {
                // Invalidate stale session context
                session()->forget([
                    'active_role_assignment_id',
                    'active_role_name',
                    'active_scope_type',
                    'active_scope_id',
                ]);
            }
        }

        // 2. Revalidate active campus assignment
        $activeCampusId = session('active_campus_id');
        if ($activeCampusId && class_exists(Campus::class)) {
            $hasAccess = $this->authService->canAt($user, 'campus.view', InstitutionalScopeType::CAMPUS, (int) $activeCampusId)
                || $this->authService->canAt($user, 'campus.switch', InstitutionalScopeType::CAMPUS, (int) $activeCampusId);

            if (! $hasAccess) {
                session()->forget([
                    'active_campus_id',
                    'active_workspace_id',
                ]);
            }
        }

        return $next($request);
    }
}

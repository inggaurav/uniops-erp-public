<?php

namespace Modules\UniOpsSecurityRbac\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Modules\UniOpsSecurityRbac\Services\SecurityAuditService;
use Symfony\Component\HttpFoundation\Response;

class EnsureScopedPermission
{
    public function __construct(
        protected InstitutionalAuthorizationService $authService,
        protected SecurityAuditService $auditService,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $permission, ?string $scopeType = null, ?string $scopeParam = null): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(Response::HTTP_UNAUTHORIZED, 'Unauthenticated.');
        }

        if ($this->authService->isSuperAdmin($user)) {
            return $next($request);
        }

        $targetScopeType = null;
        $targetScopeId = null;

        if ($scopeType) {
            $targetScopeType = InstitutionalScopeType::from(strtoupper($scopeType));
            if ($scopeParam) {
                $targetScopeId = (int) ($request->route($scopeParam) ?? $request->input($scopeParam));
            }
        } else {
            // Auto-detect scope from route / query params
            if ($request->route('department') || $request->input('department_id')) {
                $targetScopeType = InstitutionalScopeType::DEPARTMENT;
                $targetScopeId = (int) ($request->route('department') ?? $request->input('department_id'));
            } elseif ($request->route('faculty') || $request->input('faculty_id')) {
                $targetScopeType = InstitutionalScopeType::FACULTY;
                $targetScopeId = (int) ($request->route('faculty') ?? $request->input('faculty_id'));
            } elseif ($request->route('campus') || $request->input('campus_id')) {
                $targetScopeType = InstitutionalScopeType::CAMPUS;
                $targetScopeId = (int) ($request->route('campus') ?? $request->input('campus_id'));
            } elseif ($request->route('university') || $request->input('university_id')) {
                $targetScopeType = InstitutionalScopeType::UNIVERSITY;
                $targetScopeId = (int) ($request->route('university') ?? $request->input('university_id'));
            }
        }

        $isAllowed = $targetScopeType !== null
            ? $this->authService->canAt($user, $permission, $targetScopeType, $targetScopeId)
            : $this->authService->canInActiveContext($user, $permission);

        if (! $isAllowed) {
            $this->auditService->log(
                action: 'access.rejected_cross_scope',
                actor: $user,
                targetType: $targetScopeType?->value ?? 'GLOBAL',
                targetId: (string) $targetScopeId,
                scopeType: $targetScopeType?->value,
                scopeId: $targetScopeId,
                metadata: [
                    'permission' => $permission,
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]
            );

            abort(Response::HTTP_FORBIDDEN, "Forbidden: Missing required permission '{$permission}' at the specified organizational scope.");
        }

        return $next($request);
    }
}

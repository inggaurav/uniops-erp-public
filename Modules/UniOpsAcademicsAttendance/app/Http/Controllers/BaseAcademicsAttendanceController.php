<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;

abstract class BaseAcademicsAttendanceController extends Controller
{
    protected function getTenantOrgId(?User $user): int
    {
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $orgId = 0;
        if (session()->has('active_organization_id')) {
            $orgId = (int) session('active_organization_id');
        } elseif (session()->has('current_organization_id')) {
            $orgId = (int) session('current_organization_id');
        } elseif (isset($user->current_organization_id) && $user->current_organization_id) {
            $orgId = (int) $user->current_organization_id;
        } elseif (isset($user->organization_id) && $user->organization_id) {
            $orgId = (int) $user->organization_id;
        }

        if ($orgId <= 0) {
            abort(403, 'Missing or invalid active tenant organization context.');
        }

        return $orgId;
    }

    protected function clampPerPage(Request $request, int $default = 25): int
    {
        $raw = $request->input('per_page', $default);
        if (! is_numeric($raw)) {
            return $default;
        }

        return min(max((int) $raw, 1), 100);
    }

    protected function assertTenantOwnership(object $entity, int $orgId): void
    {
        if (isset($entity->organization_id) && (int) $entity->organization_id !== $orgId) {
            abort(403, 'Cross-tenant access forbidden.');
        }
    }

    protected function checkPermission(Request $request, string $permission, ?int $campusId = null): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (app()->bound(InstitutionalAuthorizationService::class)) {
            $authService = app(InstitutionalAuthorizationService::class);
            if ($authService->isSuperAdmin($user)) {
                return;
            }

            $allowed = $campusId !== null
                ? $authService->canAt($user, $permission, InstitutionalScopeType::CAMPUS, $campusId)
                : $authService->canInActiveContext($user, $permission);

            if ($allowed) {
                return;
            }

            abort(403, "Forbidden: Missing required permission '{$permission}' at target institutional scope.");
        }

        if ($user->isSuperAdmin()) {
            return;
        }

        if ($user->can($permission)) {
            return;
        }

        abort(403, "Forbidden: Missing required permission '{$permission}'.");
    }

    protected function assertFacultyAssignment(Request $request, AcadAttendanceSession $session): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (app()->bound(InstitutionalAuthorizationService::class)) {
            $authService = app(InstitutionalAuthorizationService::class);
            if ($authService->isSuperAdmin($user)) {
                return;
            }
            if ($authService->canAt($user, 'attendance.session.manage', InstitutionalScopeType::CAMPUS, $session->campus_id)) {
                return;
            }
        } elseif ($user->isSuperAdmin()) {
            return;
        }

        $isAssigned = false;
        if ((int) $session->conducted_by_user_id === (int) $user->id) {
            $isAssigned = true;
        } elseif ($session->teachingResource && (int) $session->teachingResource->user_id === (int) $user->id) {
            $isAssigned = true;
        } elseif ($session->scheduledSession && $session->scheduledSession->teachingResource && (int) $session->scheduledSession->teachingResource->user_id === (int) $user->id) {
            $isAssigned = true;
        } elseif ($session->courseDelivery && $session->courseDelivery->teachingResource && (int) $session->courseDelivery->teachingResource->user_id === (int) $user->id) {
            $isAssigned = true;
        }

        if ($isAssigned) {
            return;
        }

        abort(403, 'User is not assigned as the faculty/instructor for this session.');
    }
}

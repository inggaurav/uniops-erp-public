<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\UniOpsExaminationAssessment\Exceptions\CrossTenantExamException;
use Modules\UniOpsExaminationAssessment\Exceptions\UnauthorizedExamAssignmentException;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

abstract class BaseExamController extends Controller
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
            throw new CrossTenantExamException("Access denied: Resource does not belong to active organization ({$orgId}).");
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

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return;
        }

        if ($user->can($permission)) {
            return;
        }

        abort(403, "Forbidden: Missing required permission '{$permission}'.");
    }

    protected function assertEvaluatorAssignment(Request $request, ExamCourseExam $courseExam): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        // Super admin bypass
        if (app()->bound(InstitutionalAuthorizationService::class)) {
            $authService = app(InstitutionalAuthorizationService::class);
            if ($authService->isSuperAdmin($user)) {
                return;
            }
            // If user has admin/finalize permissions at campus scope, allow
            if ($courseExam->campus_id && $authService->canAt($user, 'exam.marks.finalize', InstitutionalScopeType::CAMPUS, (int) $courseExam->campus_id)) {
                return;
            }
        } elseif (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return;
        }

        // Direct evaluator check
        $evaluatorIds = $courseExam->evaluator_ids ?? [];
        if (! in_array($user->id, $evaluatorIds, true)) {
            throw new UnauthorizedExamAssignmentException(
                "User #{$user->id} is not an authorized evaluator for Course Exam #{$courseExam->id}."
            );
        }
    }

    protected function assertStudentOwnership(Request $request, int $studentId): void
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
        }
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return;
        }

        $student = StudStudent::where('user_id', $user->id)->first();
        if ($student && (int) $student->id === $studentId) {
            return;
        }

        if ((int) $user->id === $studentId) {
            return;
        }

        abort(403, "Forbidden: Access to another student's examination records is strictly prohibited.");
    }
}

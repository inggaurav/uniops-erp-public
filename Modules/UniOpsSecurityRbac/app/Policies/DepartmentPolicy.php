<?php

namespace Modules\UniOpsSecurityRbac\Policies;

use App\Models\User;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;

class DepartmentPolicy
{
    public function __construct(protected InstitutionalAuthorizationService $auth) {}

    public function view(User $user, Department $department): bool
    {
        return $this->auth->canAt($user, 'department.view', InstitutionalScopeType::DEPARTMENT, $department->id);
    }

    public function update(User $user, Department $department): bool
    {
        return $this->auth->canAt($user, 'department.manage', InstitutionalScopeType::DEPARTMENT, $department->id);
    }
}

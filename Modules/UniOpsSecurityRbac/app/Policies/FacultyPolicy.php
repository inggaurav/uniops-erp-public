<?php

namespace Modules\UniOpsSecurityRbac\Policies;

use App\Models\User;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;

class FacultyPolicy
{
    public function __construct(protected InstitutionalAuthorizationService $auth) {}

    public function view(User $user, Faculty $faculty): bool
    {
        return $this->auth->canAt($user, 'faculty.view', InstitutionalScopeType::FACULTY, $faculty->id);
    }

    public function update(User $user, Faculty $faculty): bool
    {
        return $this->auth->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $faculty->id);
    }
}

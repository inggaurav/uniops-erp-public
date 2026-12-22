<?php

namespace Modules\UniOpsSecurityRbac\Policies;

use App\Models\User;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;

class UniversityPolicy
{
    public function __construct(protected InstitutionalAuthorizationService $auth) {}

    public function view(User $user, University $university): bool
    {
        return $this->auth->canAt($user, 'institution.view', InstitutionalScopeType::UNIVERSITY, $university->id);
    }

    public function update(User $user, University $university): bool
    {
        return $this->auth->canAt($user, 'institution.manage', InstitutionalScopeType::UNIVERSITY, $university->id);
    }
}

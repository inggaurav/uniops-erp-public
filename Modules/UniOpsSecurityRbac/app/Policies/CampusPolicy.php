<?php

namespace Modules\UniOpsSecurityRbac\Policies;

use App\Models\User;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;

class CampusPolicy
{
    public function __construct(protected InstitutionalAuthorizationService $auth) {}

    public function view(User $user, Campus $campus): bool
    {
        return $this->auth->canAt($user, 'campus.view', InstitutionalScopeType::CAMPUS, $campus->id);
    }

    public function update(User $user, Campus $campus): bool
    {
        return $this->auth->canAt($user, 'campus.manage', InstitutionalScopeType::CAMPUS, $campus->id);
    }
}

<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsFeeFinancialManagement\Exceptions\FeeSecurityException;

abstract class BaseFeeController extends Controller
{
    protected function getTenantOrgId($user): int
    {
        if (! $user) {
            return 0;
        }

        if (isset($user->current_organization_id) && $user->current_organization_id) {
            return (int) $user->current_organization_id;
        }

        return (int) ($user->organizations()->first()?->id ?? 0);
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
            throw new FeeSecurityException('Cross-tenant access forbidden.');
        }
    }
}

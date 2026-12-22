<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

abstract class BaseCrmAdmissionsController extends Controller
{
    /**
     * Resolve authenticated tenant context safely without trusting spoofed headers or defaulting to fallback IDs.
     *
     * @return array{0: int, 1: int}
     */
    protected function resolveTenant(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $orgId = (int) ($user->current_organization_id ?? session('current_organization_id', 0));
        $wsId = (int) ($user->current_workspace_id ?? session('current_workspace_id', 0));

        // If not set on active user session, resolve from authenticated memberships
        if ($orgId === 0) {
            $org = $user->organizations()->first();
            $orgId = $org ? (int) $org->id : 0;
        }

        if ($wsId === 0 && $orgId > 0) {
            $ws = $user->workspaces()->where('organization_id', $orgId)->first();
            $wsId = $ws ? (int) $ws->id : 0;
        }

        if ($orgId === 0 || $wsId === 0) {
            abort(403, 'Missing or invalid tenant context for authenticated user.');
        }

        // Validate user is actually a member of this organization and workspace
        if (! $user->organizations()->where('organizations.id', $orgId)->exists()) {
            abort(403, 'User does not belong to the resolved organization.');
        }

        if (! $user->workspaces()->where('workspaces.id', $wsId)->exists()) {
            abort(403, 'User does not belong to the resolved workspace.');
        }

        return [$orgId, $wsId];
    }
}

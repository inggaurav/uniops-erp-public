<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\Request;

abstract class BaseStudentLifecycleController extends Controller
{
    /**
     * Resolve tenant context for the authenticated staff user.
     *
     * @return array{0: int, 1: int, 2: Workspace}
     */
    protected function resolveTenant(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $orgId = (int) ($user->current_organization_id ?? session('current_organization_id', 0));
        $wsId = (int) ($user->current_workspace_id ?? session('current_workspace_id', 0));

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

        $workspace = Workspace::with('organization')->findOrFail($wsId);

        return [$orgId, $wsId, $workspace];
    }
}

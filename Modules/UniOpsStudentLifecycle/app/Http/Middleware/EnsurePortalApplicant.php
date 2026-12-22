<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalApplicant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('uniops.apply.login');
        }

        // Restrict applicant users strictly to /apply/*
        if (($user->type === 'applicant' || $user->role === 'applicant') && ! $request->is('apply*')) {
            return redirect()->route('uniops.apply.dashboard');
        }

        return $next($request);
    }
}

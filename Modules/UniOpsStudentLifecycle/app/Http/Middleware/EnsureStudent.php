<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->type !== 'student' && $user->role !== 'student') {
            abort(403, 'Student portal access is restricted to enrolled students.');
        }

        return $next($request);
    }
}

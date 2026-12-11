<?php

namespace App\Http\Middleware;

use App\Domain\Audit\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function __construct(private ActivityLogger $logger) {}

    /**
     * Explicit gate for platform administration.
     *
     * There is deliberately no Gate::before bypass: super admin access is only
     * granted through this platform route guard and every access is audited.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isSuperAdmin()) {
            abort(403);
        }

        $this->logger->log('platform.admin.access', $user, null, null, [
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        return $next($request);
    }
}

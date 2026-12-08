<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanAccessMonitoring
{
    /**
     * Restrict the request to school administrators and room PICs.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->canAccessMonitoring() !== true) {
            abort(403, 'Halaman ini hanya dapat diakses oleh admin sekolah atau PIC ruangan.');
        }

        return $next($request);
    }
}

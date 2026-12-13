<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SiteAccessGate
{
    /**
     * Keep visitor-facing pages private while preserving application, payment,
     * and tracking endpoints needed by the running service.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ((bool) $request->session()->get('site_access_granted') || $this->isExempt($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'This site is temporarily locked.'], 423);
        }

        return redirect()->route('site.access');
    }

    private function isExempt(Request $request): bool
    {
        return $request->is(
            'access',
            'admin',
            'admin/*',
            'api/*',
            'ipn/*',
            'f/*',
            's/*',
            'campaign-coverage/check',
            'cron',
            'clear',
            'up'
        );
    }
}

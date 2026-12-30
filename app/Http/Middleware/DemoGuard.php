<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * قيود النسخة التجريبية العامة. لا تفعل شيئاً عندما DEMO_MODE=false.
 */
class DemoGuard
{
    /** مسارات ترسل بريداً أو تغيّر حساب التجربة نفسه */
    private const BLOCKED = ['password.*', 'verification.*', 'profile.update', 'profile.destroy', 'backups.*', 'roles.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!config('demo.enabled')) {
            return $next($request);
        }

        if (!$request->isMethodSafe()) {
            // رفع الملفات مغلق: لا نستضيف ملفات زوار مجهولين
            if ($request->allFiles() || $request->routeIs(...self::BLOCKED)) {
                return $this->refuse($request, 'هذه الميزة موقوفة في النسخة التجريبية.', 403);
            }

            $key = 'demo-write:' . ($request->user()?->id ?? $request->ip());
            if (RateLimiter::tooManyAttempts($key, 60)) {
                return $this->refuse($request, 'عمليات كثيرة خلال دقيقة. انتظر قليلاً ثم أكمل.', 429);
            }
            RateLimiter::hit($key, 60);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function refuse(Request $request, string $message, int $status): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : back()->with('error', $message);
    }
}

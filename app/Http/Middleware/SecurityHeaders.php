<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Belum ada script-src: pengaturan bawaan Livewire memakai unsafe-eval, jadi perlu diuji tersendiri.
        $response->headers->set(
            'Content-Security-Policy',
            'frame-ancestors '.config('app.frame_ancestors')."; base-uri 'self'; object-src 'none'"
        );
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}

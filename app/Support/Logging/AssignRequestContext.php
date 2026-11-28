<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AssignRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::ulid();
        $startedAt = microtime(true);

        Context::add([
            'request_id' => $requestId,
            'http_method' => $request->method(),
            'http_path' => $request->path(),
        ]);

        $response = $next($request);

        $user = $request->hasSession() ? $request->user() : null;

        if ($user !== null) {
            Context::add('user_id', $user->getAuthIdentifier());
        }

        $response->headers->set('X-Request-Id', $requestId);

        if (! $this->shouldSkip($request)) {
            Log::info('http.request.completed', [
                'event' => 'http.request.completed',
                'http_method' => $request->method(),
                'http_route' => $request->route()?->getName(),
                'http_path' => $request->path(),
                'http_status' => $response->getStatusCode(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'user_id' => $user?->getAuthIdentifier(),
            ]);
        }

        return $response;
    }

    private function shouldSkip(Request $request): bool
    {
        return $request->is(
            'up',
            'favicon.ico',
            'build/*',
            'storage/*',
            '_ignition/*',
        );
    }
}

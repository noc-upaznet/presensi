<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('services.mcp.token', '');

        if ($expectedToken === '') {
            return response()->json([
                'message' => 'MCP_API_TOKEN belum dikonfigurasi di server.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $providedToken = (string) $request->bearerToken();

        if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'message' => 'Unauthorized MCP access.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}

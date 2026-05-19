<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiBitacoraMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Let the request proceed to the application
        $response = $next($request);

        // 2. Log API requests into the database-driven bitacora
        if ($request->is('api/*')) {
            try {
                // Get the authenticated user (Sanctum or standard session)
                $user = auth('sanctum')->user() ?? $request->user();

                // Sanitize request data to hide passwords
                $requestData = $request->all();
                if (isset($requestData['password'])) {
                    $requestData['password'] = '********';
                }

                // Get response content
                $responseContent = $response->getContent();
                
                // Limit response body size to avoid DB bloat on large payloads
                if (strlen($responseContent) > 65535) {
                    $responseContent = substr($responseContent, 0, 65000) . '... [CONTENIDO TRUNCADO POR TAMAÑO]';
                }

                \App\Models\Bitacora::create([
                    'user_id' => $user ? $user->idusuarios : null,
                    'ip_address' => $request->ip(),
                    'method' => $request->method(),
                    'url' => $request->getRequestUri(),
                    'request_body' => empty($requestData) ? null : json_encode($requestData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $responseContent,
                ]);
            } catch (\Exception $e) {
                // Log to laravel.log so that a logging failure never crashes the actual API response
                \Log::error('Error al guardar en bitacora: ' . $e->getMessage(), [
                    'exception' => $e
                ]);
            }
        }

        return $response;
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Activity\AuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditMutation
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Log successful changes, not reads or rejected requests.
        if (
            !in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || $response->getStatusCode() >= 300
            || !$request->user()
        ) {
            return $response;
        }

        $route = $request->route();
        if (!$route) {
            return $response;
        }

        $action = class_basename(str_replace('@', '\\', $route->getActionName()));
        $controller = class_basename(explode('@', $route->getActionName(), 2)[0]);
        $event = $controller.'.'.$action;

        $ids = [];
        foreach ($route->parameters() as $key => $value) {
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $ids[$key] = (int) $value;
            }
        }
        $type = array_key_first($ids);

        try {
            // Never copy the whole request body into the audit log.
            app(AuditService::class)->record(
                $request,
                $event,
                $type,
                $type === null ? null : $ids[$type],
                null,
                ['http_status' => $response->getStatusCode(), 'resource_ids' => $ids]
            );
        } catch (Throwable $e) {
            // A logging error must not report an already committed operation as failed.
            Log::warning('Baytak audit event could not be stored.', ['action' => $event]);
        }

        return $response;
    }
}

<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifica el negocio por el subdominio de la petición y apunta la conexión a su base de datos.
 *   panaderia.seguridad-laguna.com  -> base del negocio "panaderia"
 *   admin.seguridad-laguna.com      -> sistema central (sin negocio)
 */
class InitializeTenancy
{
    public function __construct(private TenantManager $tenants)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // El chequeo interno de Caddy llega con el host del contenedor, no con el de un negocio
        if ($request->is('internal/*')) {
            return $next($request);
        }

        // La API de la plataforma (/api/central/*) solo existe en el dominio central.
        // Se corta aquí, antes que cualquier otro middleware, para que en un negocio ni se note que existe.
        if ($request->is('api/central/*') && !CentralOnly::isCentral($request)) {
            return response()->json(['result' => false, 'msg' => 'No encontrado', 'data' => null], 404);
        }

        if (!config('tenancy.enabled')) {
            return $next($request);
        }

        $host = strtolower($request->getHost());

        if (in_array($host, config('tenancy.central_domains'), true)) {
            return $next($request);
        }

        $tenant = $this->tenants->resolveByHost($host);
        if (!$tenant) {
            return response()->json([
                'result' => false,
                'msg' => 'Negocio no encontrado',
                'error_code' => 1404,
                'data' => null,
            ], 404);
        }

        $this->tenants->initialize($tenant);

        return $next($request);
    }
}

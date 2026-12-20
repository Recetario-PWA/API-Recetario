<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las rutas /api/central/* solo existen en el dominio central (admin.<dominio>).
 * En el subdominio de un negocio responden 404, como si no existieran.
 */
class CentralOnly
{
    public static function isCentral(Request $request): bool
    {
        return config('tenancy.enabled')
            && in_array(strtolower($request->getHost()), config('tenancy.central_domains'), true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!self::isCentral($request)) {
            return response()->json(['result' => false, 'msg' => 'No encontrado', 'data' => null], 404);
        }

        return $next($request);
    }
}

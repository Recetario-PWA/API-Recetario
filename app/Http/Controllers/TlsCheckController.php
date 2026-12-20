<?php

namespace App\Http\Controllers;

use App\Tenancy\TenantManager;
use Illuminate\Http\Request;

/**
 * Lo consulta Caddy ("on_demand_tls ask") antes de pedir un certificado HTTPS para un dominio nuevo.
 * 200 = el dominio es de un negocio activo (o del panel central); 404 = no emitir certificado.
 * Sin esto, cualquiera podría gastar los certificados apuntando dominios inventados al servidor.
 *
 * Solo lo alcanza Caddy por la red interna: el proxy público solo reenvía /api, /sanctum y /storage.
 */
class TlsCheckController extends Controller
{
    public function __invoke(Request $request, TenantManager $tenants)
    {
        $domain = strtolower((string) $request->query('domain', ''));

        if ($domain === '') {
            return response('', 404);
        }

        if (in_array($domain, config('tenancy.central_domains'), true) || $tenants->resolveByHost($domain)) {
            return response('ok', 200);
        }

        return response('', 404);
    }
}

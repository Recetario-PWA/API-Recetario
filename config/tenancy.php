<?php

return [

    /*
    | Multi-tenant apagado por defecto: la API se comporta como una instalación de un solo negocio
    | (una base de datos, DB_DATABASE). Actívalo con TENANCY_ENABLED=true.
    */
    'enabled' => (bool) env('TENANCY_ENABLED', false),

    /*
    | Dominio base de los negocios: <slug>.<base_domain> (ej. panaderia.seguridad-laguna.com).
    */
    'base_domain' => env('TENANT_BASE_DOMAIN', 'localhost'),

    /*
    | Hosts del sistema central (panel de super admin). No pertenecen a ningún negocio.
    */
    'central_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', strtolower((string) env('CENTRAL_DOMAINS', 'admin.localhost')))
    ))),

    /*
    | Conexiones: 'central' es la base principal (tabla tenants); 'tenant' se apunta a la base del negocio.
    */
    'central_connection' => env('TENANCY_CENTRAL_CONNECTION', env('DB_CONNECTION', 'mysql')),
    'tenant_connection' => 'tenant',

    // Prefijo de la base de datos de cada negocio: tenant_<slug>
    'database_prefix' => env('TENANT_DB_PREFIX', 'tenant_'),

    // Solo con SQLite (pruebas): carpeta donde se crean los archivos de cada negocio
    'sqlite_path' => env('TENANT_SQLITE_PATH', database_path()),

    /*
    | Suscripción: un solo plan sin límites. Prueba gratis y después un pago anual.
    | - price: precio base por año (cada negocio puede tener uno propio).
    | - trial_months: meses de prueba al dar de alta un negocio.
    | - grace_days: días de gracia después de vencer.
    | - enforce: si es true, al pasar la gracia el negocio deja de abrir (como suspendido). Apagado por defecto:
    |   primero se revisa a mano en el panel quién está vencido.
    */
    'billing' => [
        'price' => (float) env('TENANCY_PRICE_YEAR', 350),
        'trial_months' => (int) env('TENANCY_TRIAL_MONTHS', 3),
        'grace_days' => (int) env('TENANCY_GRACE_DAYS', 15),
        'enforce' => (bool) env('TENANCY_ENFORCE_BILLING', false),
    ],

    // Solo desarrollo local: escribe en el log el código de acceso del super admin (por si el correo no está configurado)
    'log_central_codes' => (bool) env('TENANCY_LOG_CODES', false),

    // Subdominios que no se pueden asignar a un negocio
    'reserved' => ['www', 'admin', 'api', 'app', 'mail', 'smtp', 'ftp', 'ns1', 'ns2', 'static', 'cdn', 'panel', 'soporte', 'support', 'registro', 'signup', 'login', 'billing'],
];

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Multi-tenant con SQLite: una base central y un archivo por negocio (sin MySQL ni Docker).
 */
class TenancyTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tenancy_' . uniqid();
        mkdir($this->dir);

        config([
            'tenancy.enabled' => true,
            'tenancy.base_domain' => 'test.local',
            'tenancy.central_domains' => ['admin.test.local'],
            'tenancy.central_connection' => 'central',
            'tenancy.sqlite_path' => $this->dir,
            'database.connections.central' => [
                'driver' => 'sqlite',
                'database' => $this->dir . DIRECTORY_SEPARATOR . 'central.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.connections.tenant' => [
                'driver' => 'sqlite',
                'database' => null,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'central',
        ]);
        touch($this->dir . DIRECTORY_SEPARATOR . 'central.sqlite');

        Artisan::call('migrate', ['--database' => 'central', '--path' => 'database/migrations/central', '--force' => true]);
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->end();
        DB::purge('central');
        DB::purge('tenant');
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function createTenant(string $slug, string $ownerEmail): void
    {
        $this->artisan('tenants:create', [
            'slug' => $slug,
            'name' => ucfirst($slug),
            '--owner-email' => $ownerEmail,
            '--owner-password' => 'secreto-123',
        ])->assertSuccessful();
    }

    public function test_cada_negocio_ve_solo_sus_datos(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');
        $this->createTenant('taqueria', 'dueno@taqueria.test');

        $manager = app(TenantManager::class);
        $manager->run(Tenant::where('slug', 'panaderia')->first(), fn () => Category::create(['name' => 'Pan dulce']));
        $manager->run(Tenant::where('slug', 'taqueria')->first(), fn () => Category::create(['name' => 'Tacos']));

        $pan = $this->getJson('http://panaderia.test.local/api/categories')->assertOk();
        $this->assertSame(['Pan dulce'], collect($pan->json('data'))->pluck('name')->all());

        $taq = $this->getJson('http://taqueria.test.local/api/categories')->assertOk();
        $this->assertSame(['Tacos'], collect($taq->json('data'))->pluck('name')->all());
    }

    public function test_pedido_de_invitado_sin_whatsapp_con_codigo_de_seguimiento(): void
    {
        $this->createTenant('fonda', 'dueno@fonda.test');
        $manager = app(TenantManager::class);
        $tenant = Tenant::where('slug', 'fonda')->first();
        $dish = $manager->run($tenant, function () {
            $owner = User::where('email', 'dueno@fonda.test')->first();
            \App\Models\Setting::current()->update(['ordering_enabled' => true, 'pickup_enabled' => true, 'whatsapp_number' => null]);

            return \App\Models\Recipe::create([
                'title' => 'Sopa', 'ingredients' => 'x', 'instructions' => 'x', 'prep_time' => '10', 'user_id' => $owner->id, 'price' => 50, 'available' => true,
            ]);
        });
        $host = 'https://fonda.test.local/api';
        $payload = ['items' => [['recipe_id' => $dish->id, 'quantity' => 2]], 'type' => 'pickup'];

        // Invitado: el nombre es obligatorio, pero el WhatsApp del negocio ya no
        $this->postJson("$host/orders", $payload)->assertStatus(422);
        $created = $this->postJson("$host/orders", $payload + ['customer_name' => 'Ana'])->assertCreated();
        $token = $created->json('data.tracking_token');
        $this->assertSame(40, strlen($token));

        // El código de seguimiento no se filtra en el listado del negocio
        $owner = $manager->run($tenant, fn () => User::where('email', 'dueno@fonda.test')->first());
        $this->actingAs($owner, 'sanctum');
        $list = $this->getJson("$host/orders")->assertOk();
        $this->assertArrayNotHasKey('tracking_token', $list->json('data.0'));
        $this->patchJson("$host/orders/{$created->json('data.id')}/status", ['status' => 'confirmed'])->assertOk();

        // El invitado ve el nuevo estado con su código, y un código ajeno no devuelve nada
        $this->app['auth']->forgetGuards();
        $seen = $this->postJson("$host/orders/track", ['tokens' => [$token, str_repeat('a', 40)]])->assertOk();
        $this->assertCount(1, $seen->json('data'));
        $this->assertSame('confirmed', $seen->json('data.0.status'));

        // Con sesión, el pedido sale a nombre de la cuenta sin pedir nombre
        $this->actingAs($owner, 'sanctum');
        $mine = $this->postJson("$host/orders", $payload)->assertCreated();
        $this->assertStringStartsWith($owner->name, $mine->json('data.customer_name'));
    }

    public function test_subdominio_inexistente_o_inactivo_da_404(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');

        $this->getJson('http://nadie.test.local/api/categories')->assertNotFound();
        $this->getJson('http://otro.dominio.com/api/categories')->assertNotFound();

        Tenant::where('slug', 'panaderia')->update(['active' => false]);
        $this->getJson('http://panaderia.test.local/api/categories')->assertNotFound();
    }

    public function test_el_dominio_central_no_entra_a_ningun_negocio(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');

        $this->assertSame('central', DB::getDefaultConnection());
        // Las tablas de los negocios no existen en la base central
        $this->getJson('http://admin.test.local/api/categories')->assertStatus(500);
    }

    public function test_se_crean_roles_y_el_dueno_dentro_del_negocio(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');
        $this->createTenant('taqueria', 'dueno@taqueria.test');

        $manager = app(TenantManager::class);
        $pan = Tenant::where('slug', 'panaderia')->first();

        $manager->run($pan, function () {
            $this->assertSame(3, DB::table('rols')->count());
            $this->assertSame(['dueno@panaderia.test'], User::pluck('email')->all());
            $this->assertSame(1, (int) User::first()->rol_id);
        });

        // El dueño de la panadería no existe en la taquería
        $manager->run(Tenant::where('slug', 'taqueria')->first(), function () {
            $this->assertSame(['dueno@taqueria.test'], User::pluck('email')->all());
        });
    }

    public function test_no_se_permite_repetir_ni_usar_subdominios_reservados(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');

        $this->artisan('tenants:create', ['slug' => 'panaderia', 'name' => 'Otra'])->assertFailed();
        $this->artisan('tenants:create', ['slug' => 'admin', 'name' => 'Admin'])->assertFailed();
        $this->artisan('tenants:create', ['slug' => 'Mala_Idea', 'name' => 'X'])->assertFailed();
        $this->assertSame(1, Tenant::count());
    }

    public function test_caddy_solo_obtiene_certificado_para_dominios_validos(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');

        // Caddy llama con el host de su contenedor, no con el del negocio
        $check = fn (string $domain) => $this->get('http://saas-api/internal/tls-check?domain=' . $domain);

        $check('panaderia.test.local')->assertOk();
        $check('admin.test.local')->assertOk();
        $check('nadie.test.local')->assertNotFound();
        $check('evil.com')->assertNotFound();
        $this->get('http://saas-api/internal/tls-check')->assertNotFound();

        Tenant::where('slug', 'panaderia')->update(['active' => false]);
        $check('panaderia.test.local')->assertNotFound();
    }

    public function test_tenants_migrate_migra_todos(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');
        $this->createTenant('taqueria', 'dueno@taqueria.test');

        $this->artisan('tenants:migrate')->assertSuccessful();
    }

    // ---------------------------------------------------------------
    // Super admin (dominio central)
    // ---------------------------------------------------------------

    private const CENTRAL = 'https://admin.test.local';

    private function superAdmin(): SuperAdmin
    {
        return SuperAdmin::create(['name' => 'Yo', 'email' => 'yo@plataforma.test', 'password' => 'clave-muy-larga-1']);
    }

    private function seedCode(string $email, string $code): void
    {
        Cache::put('central_code:' . sha1($email), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(10));
    }

    public function test_las_rutas_centrales_solo_existen_en_el_dominio_central(): void
    {
        $this->createTenant('panaderia', 'dueno@panaderia.test');

        $this->getJson('https://panaderia.test.local/api/central/tenants')->assertNotFound();
        $this->postJson('https://panaderia.test.local/api/central/auth/login', [])->assertNotFound();

        $this->getJson(self::CENTRAL . '/api/app-mode')->assertOk()->assertJsonPath('data.mode', 'central');
        $this->getJson('https://panaderia.test.local/api/app-mode')->assertOk()->assertJsonPath('data.mode', 'tenant');
    }

    public function test_sin_sesion_de_super_admin_no_se_administra_nada(): void
    {
        $this->getJson(self::CENTRAL . '/api/central/tenants')->assertUnauthorized();
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'X'])->assertUnauthorized();
        $this->getJson(self::CENTRAL . '/api/central/admins')->assertUnauthorized();
    }

    public function test_acceso_del_super_admin_con_contrasena_y_codigo(): void
    {
        config(['mail.default' => 'array', 'sanctum.stateful' => ['admin.test.local']]);
        $this->superAdmin();
        $headers = ['Referer' => self::CENTRAL];

        $this->postJson(self::CENTRAL . '/api/central/auth/login', ['email' => 'yo@plataforma.test', 'password' => 'mala'])
            ->assertUnauthorized();

        $this->postJson(self::CENTRAL . '/api/central/auth/login', ['email' => 'yo@plataforma.test', 'password' => 'clave-muy-larga-1'])
            ->assertOk();
        $this->assertTrue(Cache::has('central_code:' . sha1('yo@plataforma.test')));

        // El código se pide después de la contraseña; uno incorrecto no abre sesión
        $this->seedCode('yo@plataforma.test', 'aB3dE');
        $this->withHeaders($headers)->postJson(self::CENTRAL . '/api/central/auth/code', ['email' => 'yo@plataforma.test', 'code' => 'ab3de'])
            ->assertStatus(422);
        $this->assertGuest('superadmin');

        $this->withHeaders($headers)->postJson(self::CENTRAL . '/api/central/auth/code', ['email' => 'yo@plataforma.test', 'code' => 'aB3dE'])
            ->assertOk()->assertJsonPath('data.email', 'yo@plataforma.test');
        $this->assertAuthenticated('superadmin');
        $this->assertFalse(Cache::has('central_code:' . sha1('yo@plataforma.test')));
    }

    public function test_el_codigo_se_bloquea_tras_cinco_intentos(): void
    {
        config(['sanctum.stateful' => ['admin.test.local']]);
        $this->superAdmin();
        $this->seedCode('yo@plataforma.test', 'aB3dE');

        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['Referer' => self::CENTRAL])->postJson(self::CENTRAL . '/api/central/auth/code', ['email' => 'yo@plataforma.test', 'code' => 'xxxxx']);
        }
        // Ya no sirve ni el código correcto
        $this->withHeaders(['Referer' => self::CENTRAL])->postJson(self::CENTRAL . '/api/central/auth/code', ['email' => 'yo@plataforma.test', 'code' => 'aB3dE'])
            ->assertStatus(422);
        $this->assertGuest('superadmin');
    }

    public function test_el_super_admin_da_de_alta_suspende_y_borra_negocios(): void
    {
        $this->actingAs($this->superAdmin(), 'superadmin');

        $created = $this->postJson(self::CENTRAL . '/api/central/tenants', [
            'name' => 'Pastelería Luna',
            'slug' => 'luna',
            'owner_email' => 'dueno@luna.test',
            'owner_password' => 'secreto-123',
        ])->assertCreated();
        $id = $created->json('data.tenant.id');
        $this->assertSame('secreto-123', $created->json('data.owner_password'));

        // El negocio ya responde y tiene su dueño
        $this->getJson('https://luna.test.local/api/categories')->assertOk();
        $list = $this->getJson(self::CENTRAL . '/api/central/tenants')->assertOk();
        $this->assertSame('dueno@luna.test', $list->json('data.0.owner_email'));

        // Subdominio repetido, reservado o inválido
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'X', 'slug' => 'luna', 'owner_email' => 'a@b.co'])->assertStatus(422);
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'X', 'slug' => 'admin', 'owner_email' => 'a@b.co'])->assertStatus(422);
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'X', 'slug' => 'Mala_Idea', 'owner_email' => 'a@b.co'])->assertStatus(422);

        // Nueva contraseña para el dueño
        $reset = $this->postJson(self::CENTRAL . "/api/central/tenants/$id/owner-password")->assertOk();
        $this->assertSame('dueno@luna.test', $reset->json('data.email'));
        $this->assertNotEmpty($reset->json('data.password'));

        // Suspender: el subdominio deja de responder; reactivar lo devuelve
        $this->putJson(self::CENTRAL . "/api/central/tenants/$id", ['active' => false])->assertOk();
        $this->getJson('https://luna.test.local/api/categories')->assertNotFound();
        $this->putJson(self::CENTRAL . "/api/central/tenants/$id", ['active' => true])->assertOk();
        $this->getJson('https://luna.test.local/api/categories')->assertOk();

        // Borrar pide escribir el subdominio
        $this->deleteJson(self::CENTRAL . "/api/central/tenants/$id")->assertStatus(422);
        $this->deleteJson(self::CENTRAL . "/api/central/tenants/$id", ['confirm' => 'luna'])->assertOk();
        $this->assertSame(0, Tenant::count());
        $this->assertFileDoesNotExist($this->dir . DIRECTORY_SEPARATOR . 'tenant_luna.sqlite');
    }

    public function test_suscripcion_prueba_pagos_y_resumen(): void
    {
        $this->actingAs($this->superAdmin(), 'superadmin');

        $created = $this->postJson(self::CENTRAL . '/api/central/tenants', [
            'name' => 'Cobros', 'slug' => 'cobros', 'owner_email' => 'd@cobros.test', 'trial_length' => 3,
        ])->assertCreated();
        $id = $created->json('data.tenant.id');

        // Nace en prueba, con el precio base
        $this->assertSame('trial', $created->json('data.tenant.status'));
        $this->assertEquals(350, $created->json('data.tenant.price'));
        $this->assertSame(today()->addMonths(3)->toDateString(), $created->json('data.tenant.trial_ends_at'));

        $summary = $this->getJson(self::CENTRAL . '/api/central/summary')->assertOk();
        $this->assertSame(1, $summary->json('data.trial'));

        // Un pago suma un año a partir del fin de la prueba
        $pay = $this->postJson(self::CENTRAL . "/api/central/tenants/$id/payments", ['amount' => 350, 'method' => 'transferencia'])->assertCreated();
        $this->assertSame('active', $pay->json('data.tenant.status'));
        $expected = today()->addMonths(3)->addDay()->addYear()->subDay()->toDateString();
        $this->assertSame($expected, $pay->json('data.tenant.paid_until'));

        $summary = $this->getJson(self::CENTRAL . '/api/central/summary');
        $this->assertSame(1, $summary->json('data.active'));
        $this->assertEquals(350, $summary->json('data.revenue_year'));
        $this->getJson(self::CENTRAL . "/api/central/tenants/$id/payments")->assertOk()->assertJsonCount(1, 'data');

        // Validación
        $this->postJson(self::CENTRAL . "/api/central/tenants/$id/payments", ['amount' => 'x', 'method' => 'bitcoin'])->assertStatus(422);

        // Borrar el pago devuelve el negocio a su estado de prueba
        $paymentId = $pay->json('data.payment.id');
        $this->deleteJson(self::CENTRAL . "/api/central/tenants/$id/payments/$paymentId")->assertOk();
        $this->assertSame('trial', Tenant::find($id)->subscriptionStatus());

        // Vencido: sin prueba ni pago
        $this->putJson(self::CENTRAL . "/api/central/tenants/$id", ['trial_ends_at' => today()->subDay()->toDateString()])->assertOk();
        $this->assertSame('expired', Tenant::find($id)->subscriptionStatus());
        // Con el cobro apagado, un negocio vencido sigue funcionando
        $this->getJson('https://cobros.test.local/api/categories')->assertOk();
        // Con el cobro encendido y fuera de gracia, deja de responder
        config(['tenancy.billing.enforce' => true, 'tenancy.billing.grace_days' => 0]);
        $this->getJson('https://cobros.test.local/api/categories')->assertNotFound();
    }

    public function test_el_super_admin_cambia_su_nombre_y_su_correo_con_verificacion(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['tenancy.log_central_codes' => false]);
        $admin = $this->superAdmin();
        SuperAdmin::create(['name' => 'Otro', 'email' => 'otro@plataforma.test', 'password' => 'clave-muy-larga-1']);
        $this->actingAs($admin, 'superadmin');
        $base = self::CENTRAL . '/api/central/account';

        $this->putJson("$base/profile", ['name' => 'Nuevo nombre'])->assertOk();
        $this->assertSame('Nuevo nombre', $admin->fresh()->name);
        $this->putJson("$base/profile", ['name' => ''])->assertStatus(422);

        // Sin contraseña correcta, o con un correo ajeno, no se manda nada
        $this->postJson("$base/email", ['email' => 'nuevo@plataforma.test', 'password' => 'mal'])->assertStatus(422);
        $this->postJson("$base/email", ['email' => 'otro@plataforma.test', 'password' => 'clave-muy-larga-1'])->assertStatus(422);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        // El correo no cambia hasta confirmar el código que llega al correo NUEVO
        $this->postJson("$base/email", ['email' => 'Nuevo@Plataforma.test', 'password' => 'clave-muy-larga-1'])->assertOk();
        $this->assertSame('yo@plataforma.test', $admin->fresh()->email);
        $code = null;
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\Branded::class, function ($mail) use (&$code) {
            $code = $mail->content()->with['code'];
            return $mail->hasTo('nuevo@plataforma.test');
        });

        $this->postJson("$base/email/confirm", ['code' => $code === '000000' ? '111111' : '000000'])->assertStatus(422);
        $this->assertSame('yo@plataforma.test', $admin->fresh()->email);
        $this->postJson("$base/email/confirm", ['code' => $code])->assertOk();
        $this->assertSame('nuevo@plataforma.test', $admin->fresh()->email);
    }

    public function test_ajustes_globales_de_cobro(): void
    {
        $this->actingAs($this->superAdmin(), 'superadmin');

        $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 100, 'period' => 'semana', 'trial_length' => 1, 'trial_unit' => 'month'])->assertStatus(422);
        $s = $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 100, 'period' => 'month', 'trial_length' => 1, 'trial_unit' => 'month'])->assertOk();
        $this->assertSame('month', $s->json('data.period'));
        $this->assertSame('month', $s->json('data.trial_unit'));
        $this->assertEquals(100, $s->json('data.base_price'));

        // Un negocio nuevo toma la prueba y el precio globales
        $t = $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'Mes', 'slug' => 'mes', 'owner_email' => 'd@mes.test'])->assertCreated();
        $this->assertSame(today()->addMonth()->toDateString(), $t->json('data.tenant.trial_ends_at'));
        $this->assertEquals(100, $t->json('data.tenant.price'));

        // Cambiar la prueba global actualiza a los negocios existentes que no han pagado
        $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 100, 'period' => 'month', 'trial_length' => 2, 'trial_unit' => 'month'])->assertOk();
        $this->assertSame(today()->addMonthsNoOverflow(2)->toDateString(), Tenant::where('slug', 'mes')->first()->trial_ends_at->toDateString());
        $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 100, 'period' => 'month', 'trial_length' => 2, 'trial_unit' => 'week'])->assertOk();
        $this->assertSame(today()->addWeeks(2)->toDateString(), Tenant::where('slug', 'mes')->first()->trial_ends_at->toDateString());
        $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 100, 'period' => 'month', 'trial_length' => 1, 'trial_unit' => 'month'])->assertOk();

        // Y cada pago cubre un mes
        $id = $t->json('data.tenant.id');
        $pay = $this->postJson(self::CENTRAL . "/api/central/tenants/$id/payments", ['amount' => 100, 'method' => 'efectivo'])->assertCreated();
        $this->assertSame(today()->addMonth()->addDay()->addMonthNoOverflow()->subDay()->toDateString(), $pay->json('data.tenant.paid_until'));
    }

    public function test_metricas_de_la_plataforma(): void
    {
        $this->actingAs($this->superAdmin(), 'superadmin');
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'Uno', 'slug' => 'uno', 'owner_email' => 'a@uno.test'])->assertCreated();
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'Dos', 'slug' => 'dos', 'owner_email' => 'a@dos.test'])->assertCreated();

        $m = $this->getJson(self::CENTRAL . '/api/central/metrics')->assertOk();
        $this->assertSame(2, $m->json('data.totals.tenants'));
        $this->assertSame(2, $m->json('data.totals.inactive'));
        $this->assertCount(12, $m->json('data.revenue_by_month'));
        $this->assertCount(30, $m->json('data.orders_by_day'));
        $this->assertSame(2, array_sum($m->json('data.signups_by_month')));
        $this->assertCount(2, $m->json('data.tenants'));
        $this->assertArrayNotHasKey('error', $m->json('data.tenants.0'));
    }

    public function test_dueno_equipo_cuenta_y_datos_del_negocio(): void
    {
        $this->actingAs($this->superAdmin(), 'superadmin');
        $this->postJson(self::CENTRAL . '/api/central/tenants', ['name' => 'Taller', 'slug' => 'taller', 'owner_email' => 'dueno@taller.test', 'owner_password' => 'Inicial-123'])->assertCreated();
        $manager = app(TenantManager::class);
        $tenant = Tenant::where('slug', 'taller')->first();
        $owner = $manager->run($tenant, fn () => User::where('email', 'dueno@taller.test')->first());
        $this->assertTrue($owner->is_owner);
        $this->assertTrue($owner->must_change_password);

        $host = 'https://taller.test.local/api';
        $this->actingAs($owner, 'sanctum');

        // Contraseña: la actual debe ser correcta, la nueva fuerte y distinta
        $this->putJson("$host/account/password", ['current_password' => 'mala', 'password' => 'Nueva-clave1', 'password_confirmation' => 'Nueva-clave1'])->assertStatus(422);
        $this->putJson("$host/account/password", ['current_password' => 'Inicial-123', 'password' => 'debil', 'password_confirmation' => 'debil'])->assertStatus(422);
        $ok = $this->putJson("$host/account/password", ['current_password' => 'Inicial-123', 'password' => 'Nueva-clave1', 'password_confirmation' => 'Nueva-clave1'])->assertOk();
        $this->assertFalse($ok->json('data.must_change_password'));
        $this->putJson("$host/account/profile", ['name' => 'Rosa', 'last_name' => 'Pérez'])->assertOk()->assertJsonPath('data.name', 'Rosa');

        // Datos del negocio; el nombre se refleja en la lista del super admin
        $this->putJson("$host/settings", ['business_name' => 'Taller Rosa', 'address' => 'Calle 1', 'phone' => '871 123 4567', 'instagram' => '@tallerrosa', 'schedule' => 'L-V 9 a 6'])->assertOk()
            ->assertJsonPath('data.address', 'Calle 1');
        $this->putJson("$host/settings", ['business_email' => 'no-es-correo'])->assertStatus(422);
        $this->assertSame('Taller Rosa', Tenant::where('slug', 'taller')->value('name'));

        // Equipo: el dueño agrega un ayudante con contraseña temporal
        $added = $this->postJson("$host/team", ['name' => 'Luis', 'email' => 'luis@taller.test'])->assertCreated();
        $tempPassword = $added->json('data.password');
        $this->assertNotEmpty($tempPassword);
        $this->postJson("$host/team", ['name' => 'Otro', 'email' => 'luis@taller.test'])->assertStatus(422);
        $this->getJson("$host/team")->assertOk()->assertJsonCount(2, 'data');

        // El ayudante administra el menú pero no el equipo, y debe cambiar su contraseña
        $helper = $manager->run($tenant, fn () => User::where('email', 'luis@taller.test')->first());
        $this->assertTrue($helper->must_change_password);
        $this->assertFalse($helper->is_owner);
        $this->actingAs($helper, 'sanctum');
        $this->getJson("$host/team")->assertForbidden();
        $this->postJson("$host/team", ['name' => 'X', 'email' => 'x@taller.test'])->assertForbidden();
        $this->putJson("$host/account/password", ['current_password' => $tempPassword, 'password' => 'Mi-clave-nueva1', 'password_confirmation' => 'Mi-clave-nueva1'])->assertOk();

        // El dueño puede reiniciar y quitar al ayudante, pero no quitarse a sí mismo
        $this->actingAs($owner->fresh(), 'sanctum');
        $this->postJson("$host/team/{$helper->id}/reset-password")->assertOk();
        $this->deleteJson("$host/team/{$owner->id}")->assertNotFound();
        $this->deleteJson("$host/team/{$helper->id}")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_registro_publico_de_negocios(): void
    {
        $api = self::CENTRAL . '/api/central/signup';

        // Solo existe en el dominio central
        $this->getJson('https://luna.test.local/api/central/signup/status')->assertNotFound();
        $this->getJson("$api/status")->assertOk()->assertJsonPath('data.enabled', true);

        // Disponibilidad del subdominio
        $this->getJson("$api/check?slug=admin")->assertOk()->assertJsonPath('data.available', false);
        $this->getJson("$api/check?slug=nuevo-negocio")->assertOk()->assertJsonPath('data.available', true);

        // Paso 1: datos del negocio -> código por correo
        $this->postJson("$api/start", ['business_name' => 'Dulces Ana', 'slug' => 'dulces-ana', 'owner_name' => 'Ana', 'email' => 'ana@dulces.test'])->assertOk();
        $this->assertTrue(Cache::has('signup:' . sha1('ana@dulces.test')));
        // El subdominio queda apartado para otra persona
        $this->postJson("$api/start", ['business_name' => 'Otra', 'slug' => 'dulces-ana', 'owner_name' => 'Beto', 'email' => 'beto@x.test'])->assertStatus(422);
        $this->getJson("$api/check?slug=dulces-ana")->assertJsonPath('data.available', false);

        // Paso 2: código equivocado, contraseña débil y luego todo bien
        $pass = ['password' => 'Clave-segura1', 'password_confirmation' => 'Clave-segura1'];
        $this->postJson("$api/confirm", ['email' => 'ana@dulces.test', 'code' => '000000'] + $pass)->assertStatus(422);
        Cache::put('signup:' . sha1('ana@dulces.test'), [
            'hash' => Hash::make('123456'), 'tries' => 0, 'business_name' => 'Dulces Ana', 'slug' => 'dulces-ana', 'owner_name' => 'Ana',
        ], now()->addMinutes(5));
        $this->postJson("$api/confirm", ['email' => 'ana@dulces.test', 'code' => '123456', 'password' => 'debil', 'password_confirmation' => 'debil'])->assertStatus(422);
        $done = $this->postJson("$api/confirm", ['email' => 'ana@dulces.test', 'code' => '123456'] + $pass)->assertCreated();
        $this->assertSame('https://dulces-ana.test.local', $done->json('data.url'));

        // El negocio existe, en prueba, y la dueña no tiene que cambiar la contraseña que eligió
        $tenant = Tenant::where('slug', 'dulces-ana')->first();
        $this->assertSame('trial', $tenant->subscriptionStatus());
        $owner = app(TenantManager::class)->run($tenant, fn () => User::where('email', 'ana@dulces.test')->first());
        $this->assertTrue($owner->is_owner);
        $this->assertFalse($owner->must_change_password);
        $this->assertTrue(Hash::check('Clave-segura1', $owner->password));
        $this->postJson("$api/confirm", ['email' => 'ana@dulces.test', 'code' => '123456'] + $pass)->assertStatus(422);

        // El super admin puede cerrar el registro
        $this->actingAs($this->superAdmin(), 'superadmin');
        $this->putJson(self::CENTRAL . '/api/central/billing-settings', ['price' => 350, 'period' => 'year', 'trial_length' => 3, 'trial_unit' => 'month', 'signup_enabled' => false])->assertOk();
        $this->postJson("$api/start", ['business_name' => 'X', 'slug' => 'cerrado', 'owner_name' => 'Y', 'email' => 'y@x.test'])->assertForbidden();
    }

    public function test_administracion_de_super_admins(): void
    {
        $me = $this->superAdmin();
        $this->actingAs($me, 'superadmin');

        $other = $this->postJson(self::CENTRAL . '/api/central/admins', ['name' => 'Otro', 'email' => 'otro@plataforma.test', 'password' => 'clave-muy-larga-2'])
            ->assertCreated();
        $this->postJson(self::CENTRAL . '/api/central/admins', ['name' => 'Otro', 'email' => 'otro@plataforma.test', 'password' => 'clave-muy-larga-2'])->assertStatus(422);
        $this->postJson(self::CENTRAL . '/api/central/admins', ['name' => 'Corto', 'email' => 'c@plataforma.test', 'password' => 'corta'])->assertStatus(422);

        // No se puede borrar la propia cuenta, pero sí la de otro
        $this->deleteJson(self::CENTRAL . '/api/central/admins/' . $me->id)->assertStatus(422);
        $this->deleteJson(self::CENTRAL . '/api/central/admins/' . $other->json('data.id'))->assertOk();
        $this->assertSame(1, SuperAdmin::count());
    }

    public function test_comando_superadmin_create(): void
    {
        $this->artisan('superadmin:create', ['email' => 'Yo@Plataforma.test', '--password' => 'clave-muy-larga-1'])->assertSuccessful();
        $this->assertTrue(Hash::check('clave-muy-larga-1', SuperAdmin::first()->password));
        $this->assertSame('yo@plataforma.test', SuperAdmin::first()->email);

        $this->artisan('superadmin:create', ['email' => 'yo@plataforma.test', '--password' => 'otra-clave-larga-2'])->assertSuccessful();
        $this->assertSame(1, SuperAdmin::count());

        $this->artisan('superadmin:create', ['email' => 'x@y.test', '--password' => 'corta'])->assertFailed();
    }
}

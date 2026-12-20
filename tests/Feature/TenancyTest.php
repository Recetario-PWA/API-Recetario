<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
}

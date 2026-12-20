<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

/** Alta, suspensión y baja de negocios (solo super admin, solo dominio central). */
class CentralTenantController extends Controller
{
    public function __construct(private TenantManager $tenants)
    {
    }

    public function index(): JsonResponse
    {
        $list = Tenant::orderBy('name')->get()->map(fn (Tenant $t) => self::present($t, $this->tenants->ownerEmail($t)));

        return $this->ok('Negocios.', $list);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:80',
            'slug' => 'required|string|max:42',
            'owner_email' => 'required|email|max:255',
            'owner_name' => 'sometimes|nullable|string|max:80',
            'owner_password' => 'sometimes|nullable|string|min:8|max:100',
            'trial_length' => 'sometimes|nullable|integer|min:0|max:520',
            'price' => 'sometimes|nullable|numeric|min:0|max:99999',
            'notes' => 'sometimes|nullable|string|max:1000',
        ], [
            'name.required' => 'Escribe el nombre del negocio.',
            'slug.required' => 'Escribe el subdominio.',
            'owner_email.required' => 'Escribe el correo del dueño.',
            'owner_email.email' => 'El correo del dueño no es válido.',
            'owner_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'trial_length.integer' => 'La duración de la prueba debe ser un número entero.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        try {
            $result = $this->tenants->provision(
                $request->slug,
                $request->name,
                $request->owner_email,
                $request->owner_name ?: 'Administrador',
                $request->owner_password ?: null,
                $request->filled('trial_length') ? (int) $request->trial_length : null,
                $request->filled('price') ? (float) $request->price : null,
                $request->notes ?: null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422, ['slug' => [$e->getMessage()]]);
        } catch (Throwable $e) {
            report($e);
            return $this->fail('No se pudo crear el negocio. Revisa el log del API.', 500);
        }

        return $this->ok('Negocio creado.', [
            'tenant' => self::present($result['tenant']),
            // Única vez que se muestra la contraseña del dueño
            'owner_email' => $result['owner_email'],
            'owner_password' => $result['owner_password'],
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::find($id);
        if (!$tenant) {
            return $this->fail('Negocio no encontrado.', 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:80',
            'active' => 'sometimes|boolean',
            'price' => 'sometimes|nullable|numeric|min:0|max:99999',
            'notes' => 'sometimes|nullable|string|max:1000',
            'trial_ends_at' => 'sometimes|nullable|date_format:Y-m-d',
            'paid_until' => 'sometimes|nullable|date_format:Y-m-d',
        ], [
            'trial_ends_at.date_format' => 'La fecha de fin de prueba no es válida.',
            'paid_until.date_format' => 'La fecha de "pagado hasta" no es válida.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $tenant->update($validator->validated());

        return $this->ok('Negocio actualizado.', self::present($tenant->fresh()));
    }

    public function resetOwnerPassword(int $id): JsonResponse
    {
        $tenant = Tenant::find($id);
        if (!$tenant) {
            return $this->fail('Negocio no encontrado.', 404);
        }

        try {
            $result = $this->tenants->resetOwnerPassword($tenant);
        } catch (Throwable $e) {
            report($e);
            return $this->fail('No se pudo leer la base del negocio.', 500);
        }
        if (!$result) {
            return $this->fail('Este negocio no tiene un dueño (administrador).', 422);
        }

        return $this->ok('Contraseña nueva generada.', $result);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::find($id);
        if (!$tenant) {
            return $this->fail('Negocio no encontrado.', 404);
        }
        // Confirmación explícita: hay que escribir el subdominio exacto
        if ($request->input('confirm') !== $tenant->slug) {
            return $this->fail('Escribe el subdominio del negocio para confirmar el borrado.', 422);
        }

        try {
            $this->tenants->destroy($tenant);
        } catch (Throwable $e) {
            report($e);
            return $this->fail('No se pudo borrar el negocio.', 500);
        }

        return $this->ok('Negocio eliminado.');
    }

    public static function present(Tenant $tenant, ?string $ownerEmail = null): array
    {
        return [
            'id' => $tenant->id,
            'slug' => $tenant->slug,
            'name' => $tenant->name,
            'active' => $tenant->active,
            'url' => 'https://' . $tenant->slug . '.' . config('tenancy.base_domain'),
            'owner_email' => $ownerEmail,
            'created_at' => $tenant->created_at,
            // Suscripción
            'status' => $tenant->subscriptionStatus(),
            'trial_ends_at' => $tenant->trial_ends_at?->toDateString(),
            'paid_until' => $tenant->paid_until?->toDateString(),
            'days_left' => $tenant->daysLeft(),
            'price' => $tenant->effectivePrice(),
            'custom_price' => $tenant->price !== null,
            'notes' => $tenant->notes,
        ];
    }

    private function ok(string $msg, $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['result' => true, 'msg' => $msg, 'data' => $data], $status);
    }

    private function fail(string $msg, int $status, $data = null): JsonResponse
    {
        return response()->json(['result' => false, 'msg' => $msg, 'data' => $data], $status);
    }
}

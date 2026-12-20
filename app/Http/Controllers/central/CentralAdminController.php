<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Otros super admins (cuentas con acceso a todos los negocios). */
class CentralAdminController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->ok('Super admins.', SuperAdmin::orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:255|unique:' . (new SuperAdmin())->getConnectionName() . '.super_admins,email',
            'password' => 'required|string|min:10|max:100',
        ], [
            'name.required' => 'Escribe el nombre.',
            'email.required' => 'Escribe el correo.',
            'email.email' => 'El correo no es válido.',
            'email.unique' => 'Ya existe un super admin con ese correo.',
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $admin = SuperAdmin::create([
            'name' => $request->name,
            'email' => strtolower($request->email),
            'password' => $request->password,
        ]);

        return $this->ok('Super admin creado.', $admin, 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $admin = SuperAdmin::find($id);
        if (!$admin) {
            return $this->fail('Super admin no encontrado.', 404);
        }
        if ($admin->id === $request->user('superadmin')->id) {
            return $this->fail('No puedes eliminar tu propia cuenta.', 422);
        }
        if (SuperAdmin::count() <= 1) {
            return $this->fail('Debe quedar al menos un super admin.', 422);
        }

        $admin->delete();

        return $this->ok('Super admin eliminado.');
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

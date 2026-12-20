<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Mail\Branded;
use App\Models\SuperAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Cuenta del super admin: cambiar su nombre y su correo.
 * El correo nuevo solo se guarda cuando el super admin escribe el código que le llegó a ESE correo
 * (y antes confirma su contraseña), para no quedarse sin acceso por un error de dedo ni dejar entrar a nadie más.
 */
class CentralAccountController extends Controller
{
    private const CODE_MINUTES = 15;
    private const MAX_TRIES = 5;

    public function profile(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:60',
        ], ['name.required' => 'Escribe tu nombre.', 'name.max' => 'El nombre es muy largo.']);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $admin = $request->user('superadmin');
        $admin->update(['name' => trim($request->name)]);

        return $this->ok('Datos actualizados.', $admin->fresh());
    }

    /** Paso 1: confirma la contraseña y manda un código al correo NUEVO. */
    public function requestEmail(Request $request): JsonResponse
    {
        $admin = $request->user('superadmin');

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:120', Rule::unique($admin->getConnectionName() . '.' . $admin->getTable(), 'email')->ignore($admin->id)],
            'password' => 'required|string',
        ], [
            'email.required' => 'Escribe el correo nuevo.',
            'email.email' => 'El correo no es válido.',
            'email.unique' => 'Ese correo ya está en uso.',
            'password.required' => 'Escribe tu contraseña para confirmar.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }
        if (!Hash::check($request->password, $admin->password)) {
            return $this->fail('La contraseña no es correcta.', 422, ['password' => ['La contraseña no es correcta.']]);
        }

        $email = strtolower(trim($request->email));
        if ($email === strtolower($admin->email)) {
            return $this->fail('Ese ya es tu correo.', 422, ['email' => ['Ese ya es tu correo.']]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($admin->id), ['email' => $email, 'hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::CODE_MINUTES));

        if (config('tenancy.log_central_codes')) {
            Log::warning("Código para cambiar el correo del super admin {$admin->id} a $email: $code");
        }
        try {
            Mail::to($email)->send(new Branded(
                'Confirma tu nuevo correo',
                'Hola, ' . $admin->name,
                ['Pediste usar este correo para entrar al panel de administración. Escribe este código para confirmarlo:'],
                ['code' => $code, 'expires' => self::CODE_MINUTES, 'note' => 'Si no fuiste tú, ignora este correo: no se cambiará nada.'],
            ));
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el código de cambio de correo: ' . $e->getMessage());
            return $this->fail('No se pudo enviar el correo. Revisa la configuración de correo e intenta de nuevo.', 502);
        }

        return $this->ok('Te enviamos un código al correo nuevo.');
    }

    /** Paso 2: con el código correcto, el correo cambia. */
    public function confirmEmail(Request $request): JsonResponse
    {
        $admin = $request->user('superadmin');

        $validator = Validator::make($request->all(), ['code' => 'required|string|size:6'], [
            'code.required' => 'Escribe el código.',
            'code.size' => 'El código tiene 6 dígitos.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $key = $this->key($admin->id);
        $pending = Cache::get($key);
        if (!$pending) {
            return $this->fail('El código venció. Pide uno nuevo.', 422);
        }

        if (!Hash::check($request->code, $pending['hash'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::MAX_TRIES) {
                Cache::forget($key);
                return $this->fail('Demasiados intentos. Pide un código nuevo.', 422);
            }
            Cache::put($key, $pending, now()->addMinutes(self::CODE_MINUTES));
            return $this->fail('El código no es correcto.', 422);
        }

        // Pudo ocuparse mientras tanto
        if (SuperAdmin::where('email', $pending['email'])->where('id', '!=', $admin->id)->exists()) {
            Cache::forget($key);
            return $this->fail('Ese correo ya está en uso.', 422);
        }

        Cache::forget($key);
        $admin->update(['email' => $pending['email']]);

        return $this->ok('Correo actualizado.', $admin->fresh());
    }

    private function key(int $id): string
    {
        return 'central_email_change:' . $id;
    }

    private function ok(string $msg, $data = null): JsonResponse
    {
        return response()->json(['result' => true, 'msg' => $msg, 'data' => $data], 200);
    }

    private function fail(string $msg, int $status, $data = null): JsonResponse
    {
        return response()->json(['result' => false, 'msg' => $msg, 'data' => $data], $status);
    }
}

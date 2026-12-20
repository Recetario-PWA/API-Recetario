<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Mail\Branded;
use App\Models\SuperAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Acceso del super admin: correo + contraseña y, después, un código de 5 caracteres por correo.
 * La sesión es por cookie (guard "superadmin"); el panel vive en el mismo dominio que el API.
 */
class CentralAuthController extends Controller
{
    private const CODE_MINUTES = 10;
    private const MAX_TRIES = 5;

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'El correo no es válido.',
            'password.required' => 'Escribe tu contraseña.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $admin = SuperAdmin::where('email', strtolower($request->email))->first();
        // Misma respuesta si no existe o la contraseña es incorrecta
        if (!$admin || !Hash::check($request->password, $admin->password)) {
            return $this->fail('Correo o contraseña incorrectos.', 401);
        }

        $code = Str::random(5);
        Cache::put($this->key($admin->email), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::CODE_MINUTES));

        $this->sendCode($admin, $code);

        return $this->ok('Te enviamos un código por correo.');
    }

    public function resend(Request $request): JsonResponse
    {
        $admin = SuperAdmin::where('email', strtolower((string) $request->email))->first();
        // Solo reenvía si hay un acceso en curso; no revela si el correo existe
        if ($admin && Cache::has($this->key($admin->email))) {
            $code = Str::random(5);
            Cache::put($this->key($admin->email), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(self::CODE_MINUTES));
            $this->sendCode($admin, $code);
        }

        return $this->ok('Si el acceso sigue en curso, te enviamos un código nuevo.');
    }

    public function code(Request $request): JsonResponse
    {
        if (!$request->hasSession()) {
            return $this->fail('Abre el panel desde su dirección (sin sesión no se puede iniciar).', 400);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|string|size:5',
        ], [
            'code.required' => 'Escribe el código.',
            'code.size' => 'El código tiene 5 caracteres.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $admin = SuperAdmin::where('email', strtolower($request->email))->first();
        $key = $admin ? $this->key($admin->email) : null;
        $pending = $key ? Cache::get($key) : null;

        if (!$admin || !$pending) {
            return $this->fail('El código venció. Inicia sesión de nuevo.', 422);
        }

        if (!Hash::check($request->code, $pending['hash'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::MAX_TRIES) {
                Cache::forget($key);
                return $this->fail('Demasiados intentos. Inicia sesión de nuevo.', 422);
            }
            Cache::put($key, $pending, now()->addMinutes(self::CODE_MINUTES));
            return $this->fail('El código no es correcto.', 422);
        }

        Cache::forget($key);
        Auth::guard('superadmin')->login($admin);
        $request->session()->regenerate();

        return $this->ok('Sesión iniciada.', $admin);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->ok('Super admin.', $request->user('superadmin'));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('superadmin')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->ok('Sesión cerrada.');
    }

    private function key(string $email): string
    {
        return 'central_code:' . sha1(strtolower($email));
    }

    private function sendCode(SuperAdmin $admin, string $code): void
    {
        // Solo desarrollo local: deja el código en el log por si el correo aún no está configurado
        if (config('tenancy.log_central_codes')) {
            Log::warning("Código de acceso del super admin {$admin->email}: $code");
        }

        try {
            Mail::to($admin->email)->send(new Branded(
                'Código de acceso',
                'Hola, ' . $admin->name,
                ['Usa este código para entrar al panel de administración:'],
                ['code' => $code, 'expires' => self::CODE_MINUTES, 'note' => 'Si no fuiste tú, cambia tu contraseña.'],
            ));
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el código del super admin: ' . $e->getMessage());
        }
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

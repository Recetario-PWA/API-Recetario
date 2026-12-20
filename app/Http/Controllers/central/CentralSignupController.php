<?php

namespace App\Http\Controllers\central;

use App\Http\Controllers\Controller;
use App\Mail\Branded;
use App\Models\PlatformSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

/**
 * Registro público de negocios (autoservicio):
 *   1) datos del negocio y correo del dueño  -> se envía un código al correo
 *   2) código + contraseña elegida            -> se crea el negocio con su prueba gratis
 * El código comprueba que el correo es real antes de crear una base de datos, y así se frena el abuso.
 * La contraseña no se guarda en ningún momento hasta el paso 2.
 */
class CentralSignupController extends Controller
{
    private const CODE_MINUTES = 15;
    private const MAX_TRIES = 5;

    public function status(): JsonResponse
    {
        $b = PlatformSetting::billing();

        return $this->ok('Registro.', [
            'enabled' => $b['signup_enabled'],
            'price' => $b['price'],
            'period' => $b['period'],
            'trial_length' => $b['trial_length'],
            'trial_unit' => $b['trial_unit'],
            'base_domain' => config('tenancy.base_domain'),
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $slug = strtolower((string) $request->query('slug'));
        try {
            TenantManager::validateSlug($slug);
        } catch (InvalidArgumentException $e) {
            return $this->ok($e->getMessage(), ['available' => false]);
        }
        $taken = Tenant::where('slug', $slug)->exists() || Cache::has($this->slugKey($slug));

        return $this->ok($taken ? 'Ese nombre ya está en uso.' : 'Disponible.', ['available' => !$taken]);
    }

    public function start(Request $request): JsonResponse
    {
        if (!PlatformSetting::billing()['signup_enabled']) {
            return $this->fail('El registro de negocios está cerrado por ahora.', 403);
        }

        $validator = Validator::make($request->all(), [
            'business_name' => 'required|string|max:80',
            'slug' => 'required|string|max:42',
            'owner_name' => 'required|string|max:60',
            'email' => 'required|email|max:255',
            'captcha' => 'sometimes|nullable|string',
        ], [
            'business_name.required' => 'Escribe el nombre de tu negocio.',
            'slug.required' => 'Elige la dirección de tu menú.',
            'owner_name.required' => 'Escribe tu nombre.',
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'El correo no es válido.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        if ($rejected = $this->rejectIfBadCaptcha($request)) {
            return $rejected;
        }

        $slug = strtolower($request->slug);
        $email = strtolower(trim($request->email));
        try {
            TenantManager::validateSlug($slug);
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422, ['slug' => [$e->getMessage()]]);
        }
        $reservedBy = Cache::get($this->slugKey($slug));
        if (Tenant::where('slug', $slug)->exists() || ($reservedBy && $reservedBy !== $email)) {
            return $this->fail('Esa dirección ya está en uso. Prueba con otra.', 422, ['slug' => ['Esa dirección ya está en uso. Prueba con otra.']]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($email), [
            'hash' => Hash::make($code),
            'tries' => 0,
            'business_name' => trim($request->business_name),
            'slug' => $slug,
            'owner_name' => trim($request->owner_name),
        ], now()->addMinutes(self::CODE_MINUTES));
        // El subdominio queda apartado mientras se confirma el correo
        Cache::put($this->slugKey($slug), $email, now()->addMinutes(self::CODE_MINUTES));

        $this->sendCode($email, $code);

        return $this->ok('Te enviamos un código a tu correo.');
    }

    public function resend(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->email));
        $pending = Cache::get($this->key($email));
        // No revela si hay un registro en curso
        if ($pending) {
            $code = (string) random_int(100000, 999999);
            $pending['hash'] = Hash::make($code);
            $pending['tries'] = 0;
            Cache::put($this->key($email), $pending, now()->addMinutes(self::CODE_MINUTES));
            $this->sendCode($email, $code);
        }

        return $this->ok('Si el registro sigue en curso, te enviamos un código nuevo.');
    }

    public function confirm(Request $request, TenantManager $manager): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|string|size:6',
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/'],
        ], [
            'code.required' => 'Escribe el código.',
            'code.size' => 'El código tiene 6 dígitos.',
            'password.required' => 'Elige una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.regex' => 'La contraseña debe tener una mayúscula, una minúscula y un número.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $email = strtolower(trim($request->email));
        $key = $this->key($email);
        $pending = Cache::get($key);
        if (!$pending) {
            return $this->fail('El código venció. Empieza el registro de nuevo.', 422);
        }

        if (!Hash::check($request->code, $pending['hash'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::MAX_TRIES) {
                Cache::forget($key);
                Cache::forget($this->slugKey($pending['slug']));
                return $this->fail('Demasiados intentos. Empieza el registro de nuevo.', 422);
            }
            Cache::put($key, $pending, now()->addMinutes(self::CODE_MINUTES));
            return $this->fail('El código no es correcto.', 422);
        }

        try {
            $result = $manager->provision(
                $pending['slug'],
                $pending['business_name'],
                $email,
                $pending['owner_name'],
                $request->password,
                null,
                null,
                'Alta por registro público',
            );
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422);
        } catch (Throwable $e) {
            report($e);
            return $this->fail('No pudimos crear tu negocio. Intenta de nuevo en unos minutos.', 500);
        }

        // Eligió su propia contraseña: no hace falta pedirle que la cambie
        $manager->run($result['tenant'], fn () => User::where('is_owner', true)->update(['must_change_password' => false]));

        Cache::forget($key);
        Cache::forget($this->slugKey($pending['slug']));

        return $this->ok('Negocio creado.', [
            'url' => 'https://' . $result['tenant']->slug . '.' . config('tenancy.base_domain'),
            'email' => $email,
        ], 201);
    }

    private function key(string $email): string
    {
        return 'signup:' . sha1($email);
    }

    private function slugKey(string $slug): string
    {
        return 'signup_slug:' . $slug;
    }

    private function sendCode(string $email, string $code): void
    {
        if (config('tenancy.log_central_codes')) {
            Log::warning("Código de registro para $email: $code");
        }

        try {
            Mail::to($email)->send(new Branded(
                'Tu código de registro',
                'Crea tu negocio',
                ['Escribe este código para terminar de crear tu menú:'],
                ['code' => $code, 'expires' => self::CODE_MINUTES, 'note' => 'Si no fuiste tú, ignora este correo.'],
            ));
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el código de registro: ' . $e->getMessage());
        }
    }

    /** reCAPTCHA v3, como en el login. En local y pruebas, sin clave, se omite. */
    private function rejectIfBadCaptcha(Request $request): ?JsonResponse
    {
        $secret = config('services.recaptcha.secret');
        if (empty($secret)) {
            return app()->environment('local', 'testing') ? null : $this->fail('El registro no está disponible: falta configurar reCAPTCHA.', 503);
        }
        if (!$request->filled('captcha')) {
            return $this->fail('Captcha inválido, intenta de nuevo.', 422);
        }

        try {
            $data = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $secret,
                'response' => $request->captcha,
                'remoteip' => $request->ip(),
            ])->json();
        } catch (Throwable $e) {
            Log::error('Error verificando reCAPTCHA del registro: ' . $e->getMessage());
            return $this->fail('No pudimos verificar el captcha. Intenta de nuevo.', 503);
        }

        $ok = ($data['success'] ?? false)
            && ($data['action'] ?? null) === 'signup'
            && ($data['score'] ?? 0) >= config('services.recaptcha.min_score');

        return $ok ? null : $this->fail('Captcha inválido, intenta de nuevo.', 422);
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

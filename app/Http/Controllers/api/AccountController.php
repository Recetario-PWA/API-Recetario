<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/** Datos y contraseña de quien está dentro del panel (dueño o ayudante). */
class AccountController extends Controller
{
    public const PASSWORD_RULE = 'min:8|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).+$/';

    public function updateProfile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:60',
            'last_name' => 'sometimes|nullable|string|max:60',
        ], [
            'name.required' => 'Escribe tu nombre.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $user = User::find($request->user()->id);
        $user->update([
            'name' => trim($request->name),
            'last_name' => trim((string) $request->input('last_name')) ?: '-',
        ]);

        return $this->ok('Datos actualizados.', User::with('rol')->find($user->id));
    }

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|confirmed|' . self::PASSWORD_RULE,
        ], [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'password.required' => 'Escribe la contraseña nueva.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas nuevas no coinciden.',
            'password.regex' => 'La contraseña debe tener una mayúscula, una minúscula y un número.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $user = User::find($request->user()->id);
        if (!Hash::check($request->current_password, $user->password)) {
            return $this->fail('Tu contraseña actual no es correcta.', 422, ['current_password' => ['Tu contraseña actual no es correcta.']]);
        }
        if (Hash::check($request->password, $user->password)) {
            return $this->fail('La contraseña nueva debe ser distinta a la actual.', 422, ['password' => ['La contraseña nueva debe ser distinta a la actual.']]);
        }

        $user->forceFill(['password' => Hash::make($request->password), 'must_change_password' => false])->save();

        return $this->ok('Contraseña actualizada.', User::with('rol')->find($user->id));
    }

    private function ok(string $msg, $data = null)
    {
        return response()->json(['result' => true, 'msg' => $msg, 'data' => $data], 200);
    }

    private function fail(string $msg, int $status, $data = null)
    {
        return response()->json(['result' => false, 'msg' => $msg, 'data' => $data], $status);
    }
}

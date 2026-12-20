<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Equipo del negocio: ayudantes que administran el menú y los pedidos.
 * Solo lo maneja el dueño; los ayudantes pueden todo lo demás pero no agregar ni quitar gente.
 */
class TeamController extends Controller
{
    private function guardOwner(Request $request)
    {
        if (!$request->user()->is_owner) {
            return $this->fail('Solo el dueño del negocio puede administrar al equipo.', 403);
        }
        return null;
    }

    private function members()
    {
        return User::where('rol_id', 1)->orderByDesc('is_owner')->orderBy('id')
            ->get(['id', 'name', 'last_name', 'email', 'is_owner', 'must_change_password', 'created_at']);
    }

    public function index(Request $request)
    {
        return $this->guardOwner($request) ?? $this->ok('Equipo.', $this->members());
    }

    public function store(Request $request)
    {
        if ($denied = $this->guardOwner($request)) {
            return $denied;
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:60',
            'last_name' => 'sometimes|nullable|string|max:60',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'sometimes|nullable|string|' . AccountController::PASSWORD_RULE,
        ], [
            'name.required' => 'Escribe el nombre.',
            'email.required' => 'Escribe el correo.',
            'email.email' => 'El correo no es válido.',
            'email.unique' => 'Ya hay una cuenta con ese correo.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe tener una mayúscula, una minúscula y un número.',
        ]);
        if ($validator->fails()) {
            return $this->fail('Errores de validación.', 422, $validator->errors());
        }

        $password = $request->password ?: $this->generatePassword();
        $member = new User([
            'user_name' => Str::before($request->email, '@'),
            'name' => trim($request->name),
            'last_name' => trim((string) $request->input('last_name')) ?: '-',
            'gender' => null,
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make($password),
        ]);
        $member->forceFill(['rol_id' => 1, 'email_verified_at' => now(), 'is_owner' => false, 'must_change_password' => true])->save();

        // La contraseña solo se muestra esta vez
        return $this->ok('Ayudante agregado.', ['member' => $member->only(['id', 'name', 'last_name', 'email']), 'password' => $password], 201);
    }

    public function resetPassword(Request $request, int $id)
    {
        if ($denied = $this->guardOwner($request)) {
            return $denied;
        }
        $member = User::where('rol_id', 1)->where('is_owner', false)->find($id);
        if (!$member) {
            return $this->fail('Ayudante no encontrado.', 404);
        }

        $password = $this->generatePassword();
        $member->forceFill(['password' => Hash::make($password), 'must_change_password' => true])->save();
        $member->tokens()->delete();

        return $this->ok('Contraseña nueva generada.', ['email' => $member->email, 'password' => $password]);
    }

    public function destroy(Request $request, int $id)
    {
        if ($denied = $this->guardOwner($request)) {
            return $denied;
        }
        $member = User::where('rol_id', 1)->where('is_owner', false)->find($id);
        if (!$member) {
            return $this->fail('Ayudante no encontrado o es el dueño (no se puede quitar).', 404);
        }

        $member->tokens()->delete();
        $member->delete();

        return $this->ok('Ayudante eliminado.', $this->members());
    }

    private function generatePassword(): string
    {
        // Con mayúscula, minúscula y número para cumplir la regla de contraseñas
        return Str::password(12, symbols: false) . 'a1A';
    }

    private function ok(string $msg, $data = null, int $status = 200)
    {
        return response()->json(['result' => true, 'msg' => $msg, 'data' => $data], $status);
    }

    private function fail(string $msg, int $status, $data = null)
    {
        return response()->json(['result' => false, 'msg' => $msg, 'data' => $data], $status);
    }
}

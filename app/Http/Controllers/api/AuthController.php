<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{

   public function register(Request $request)
   {
      $validator = Validator::make($request->all(), [
        'user_name'   => 'required|string|max:50|unique:users,user_name',
        'name'        => 'required|string|max:100',
        'last_name'   => 'required|string|max:100',
        'gender'      => 'required|in:male,female,other',
        'email'       => 'required|email|unique:users,email',
        'password'    => 'required|string|min:8|confirmed',
    ],
   [
            // 🔔 Mensajes personalizados
            'user_name.required' => 'El nombre de usuario es obligatorio.',
            'user_name.unique'   => 'Este nombre de usuario ya está registrado.',
            'user_name.max'      => 'El nombre de usuario no puede exceder los 50 caracteres.',

            'name.required'      => 'El nombre es obligatorio.',
            'name.max'           => 'El nombre no puede exceder los 100 caracteres.',

            'last_name.required' => 'El apellido es obligatorio.',
            'last_name.max'      => 'El apellido no puede exceder los 100 caracteres.',

            'gender.required'    => 'El género es obligatorio.',
            'gender.in'          => 'El género debe ser masculino, femenino u otro.',

            'email.required'     => 'El correo electrónico es obligatorio.',
            'email.email'        => 'El correo electrónico no tiene un formato válido.',
            'email.unique'       => 'Este correo electrónico ya está registrado.',

            'password.required'  => 'La contraseña es obligatoria.',
            'password.min'       => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

      if ($validator->fails()) {
        return response()->json([
         'result' => false,
         'msg' => "Errores de validación.",
         'data' => $validator->errors()
        ], 422);
      }

      $user = User::create([
        'user_name' => $request->user_name,
        'name'      => $request->name,
        'last_name' => $request->last_name,
        'gender'    => $request->gender,
        'email'     => $request->email,
        'password'  => Hash::make($request->password),
      ]);

      return response()->json([
         'result' => true,
         'msg' => "Registro exitoso, activa tu cuenta " . $user->name . ".",
         'data' => $user
      ]);


   }
   public function code(Request $request)
   {
      $user = User::where('email', $request->email)->first();
      if($user == null || $user->code    )
      {
         return response()->json([
             'result' => false,
             'msg' => "Credenciales incorrectas.",
             'data' => null
         ]);
      }
      $token = $request->user()->createToken($request->email);
      return response()->json([
         'result' => true,
         'msg' => "Sesión iniciada.",
         'data' => $token
      ]);
   }
   public function login(Request $request)
   {
     $user = User::where('email', $request->email)->first();
     if($user == null || $user->code    )
     {
        return response()->json([
            'result' => false,
            'msg' => "Credenciales incorrectas.",
            'data' => null
        ]);
     }
     $token = $request->user()->createToken($request->email);
     return response()->json([
        'result' => true,
        'msg' => "Sesión iniciada.",
        'data' => $token
     ]);
   }
   
   public function logout(Request $request)
   {
     $user = User::find($request->user()->id);
     if($user == null)
     {
        return response()->json([
            'result' => false,
            'msg' => "Sesión no existente.",
            'data' => null
        ]);
     }
     $user->tokens()->delete();
     return response()->json([
        'result' => true,
        'msg' => "Sesión cerrada.",
        'data' => null
     ]);
   }
}

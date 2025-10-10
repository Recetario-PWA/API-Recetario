<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\RequestUpdateRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
  public function index() 
  {
    $users = User::all();
    if(count($users) <= 0){
      return response()->json([
        'result' => false,
        'msg' => "No hay usuarios registrados",
        'data' => null
      ], 404);
    }
   
      return response()->json([
        'result' => false,
        'msg' => "No hay usuarios registrados",
        'data' => $users
      ]);
    
  }
   public function update(Request $request)
   {

        $user = User::find($request->user()->id);
        if($user == null){
            return response()->json([
                'result' => false,
                'msg' => "Usuario no existente",
                'data' => null
            ], 404);
        }
        $validator = Validator::make($request->all(), [
            'user_name'   => 'sometimes|string|max:50|unique:users,user_name',
            'name'        => 'sometimes|string|max:100',
            'last_name'   => 'sometimes|string|max:100',
            'gender'      => 'sometimes|in:masculino,femenino,39 tipos de gays',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
            'password'    => 'sometimes|string|min:8|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'
    ],
   [
            'user_name.unique'   => 'Este nombre de usuario ya está registrado.',
            'user_name.max'      => 'El nombre de usuario no puede exceder los 50 caracteres.',

            'name.max'           => 'El nombre no puede exceder los 100 caracteres.',

            'last_name.max'      => 'El apellido no puede exceder los 100 caracteres.',

            'gender.in'          => 'El género debe ser masculino, femenino u otro.',

            'email.email'        => 'El correo electrónico no tiene un formato válido.',
            'email.unique'       => 'Este correo electrónico ya está registrado.',

            'password.min'       => 'La contraseña debe tener al menos 8 caracteres.',
            'password.regex' => 'La contraseña debe contener al menos una letra mayúscula, una minúscula, un número y un carácter especial.',

        ]);

      if ($validator->fails()) {
        return response()->json([
         'result' => false,
         'msg' => "Errores de validación.",
         'data' => $validator->errors()
        ], 422);
      }

      $user->update([
            'user_name' => $request->user_name ?? $user->user_name,
            'name'      => $request->name ?? $user->name,
            'last_name' => $request->last_name ?? $user->last_name,
            'gender'    => $request->gender ?? $user->gender,
            'email'     => $request->email ?? $user->email,
            'password'  => $request->filled('password') 
                     ? Hash::make($request->password) 
                     : $user->password,
        ]);
              

      return response()->json([
         'result' => true,
         'msg' => "Datos actualizados de forma exitosa.",
         'data' => $user
      ], 200);


   }

   public function roleUpdateRequest(Request $request)
   {
      $validator = Validator::make($request->all(), [
        'status' => "required|bool"
      ],
    [
      'status.required' => "El estatus es obligatorio",
      'status.bool' => "El estatus debe ser verdadero o falso"

    ]);
    if($validator->fails()){
      return response()->json([
          'result' => false,
          'msg' => "Errores de validación.",
          'data' => $validator->errors()
        ], 404);
    }
      $role = RequestUpdateRole::find($request->id);
      if($role == null){
        return response()->json([
          'result' => false,
          'msg' => "Solicitud no existente."
        ], 404);
      }
      
      $user = User::find($role->user_id);
      if($request->status == true){
        $role->status = "aprovado";
        $role->save();

        $user->rol_id = 3;
        $user->save();

        return response()->json([
          'result' => true,
          'msg' => "Se ha cambiado el rol a " . $user->user_name . " a chef.",
          'data' => null
        ], 200);
      }
      
      $role->status = "denegado";
      $role->save();
      return response()->json([
          'result' => false,
          'msg' => "Se ha denegado la solicitud a " . $user->user_name . " para ser chef.",
          'data' => null
        ], 201);
      
   }

   public function roleRequest(Request $request)
   {
      $user = User::find($request->user()->id);
      if($user == null){
        return response()->json([
          'result' => false,
          'msg' => "Usuario no existente."
        ], 404);
      }

      $solicitud = new RequestUpdateRole();
      $solicitud->comment = $request->comment;
      $solicitud->user_id = $user->id;
      $solicitud->save();
     
      return response()->json([
          'result' => false,
          'msg' => "Se ha enviado la solicitud para ser chef.",
          'data' => null
        ], 201);
      
   }
}

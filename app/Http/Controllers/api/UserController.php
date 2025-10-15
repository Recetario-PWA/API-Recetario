<?php

namespace App\Http\Controllers\api;

use App\Events\approvalRequestRol;
use App\Events\newRequestRol;
use App\Http\Controllers\Controller;
use App\Models\RequestUpdateRole;
use App\Models\Rol;
use App\Models\User;
use App\Notifications\approvalRequestRolNotification;
use App\Notifications\newRequestRolNotification;
use App\Services\BeamsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
  public function index() 
  {
    $users = User::with('rol')->latest()->get();
    if(count($users) <= 0){
      return response()->json([
        'result' => false,
        'msg' => "No hay usuarios registrados",
        'data' => null
      ], 404);
    }
   
      return response()->json([
        'result' => true,
        'msg' => "Usuarios registrados",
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

   public function roleUpdateRequest(Request $request, BeamsService $beams)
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
        $role->status = "aprobado";
        $role->save();

        $user->rol_id = 3;
        $user->save();

        if ($request->user()->id !== $role->user_id) {
            $user->notify(new approvalRequestRolNotification($role));
        }

        if ($request->user()->id !== $role->user_id) {
          broadcast(new approvalRequestRol($role));
        }

        //PUSH NOTIFICATION
        if ($request->user()->id !== $role->user_id) {
          $deepLink = "https://iceli.site/tabs/notifications";

          try {
            $response = $beams->sendToUser(
                (string) $role->user_id,
                "🎉 Solicitud aprobada",
                "¡Tu solicitud de cambio de rol ha sido aprobada por el administrador!",
                $deepLink
            );
                  
          /*  Log::info('Beams notification sent successfully', [
                'to_user_id' => $recipeOwner->id,
                'beams_response' => $response
            ]); */

          } catch (\Exception $e) {
            Log::error('Error enviando notificación Beams', [
                'to_user_id' => $role->id,
                'error' => $e->getMessage()
            ]);
          }
        } 

        return response()->json([
          'result' => true,
          'msg' => "Se ha cambiado el rol a " . $user->user_name . " a chef.",
          'data' => null
        ], 200);
      }
      
      $role->status = "denegado";
      $role->save();


      if ($request->user()->id !== $role->user_id) {
        $user->notify(new approvalRequestRolNotification($role));
      }

      if ($request->user()->id !== $role->user_id) {
        broadcast(new approvalRequestRol($role));
      }

      //PUSH NOTIFICATION
      if ($request->user()->id !== $role->user_id) {
        $deepLink = "https://iceli.site/tabs/notifications";

        try {
          $response = $beams->sendToUser(
              (string) $role->user_id,
              "🚫 Solicitud rechazada",
              "El administrador rechazó tu solicitud de cambio de rol",
              $deepLink
          );
                
          /*  Log::info('Beams notification sent successfully', [
                'to_user_id' => $recipeOwner->id,
                'beams_response' => $response
            ]); */
        } catch (\Exception $e) {
          Log::error('Error enviando notificación Beams', [
              'to_user_id' => $role->user_id,
              'error' => $e->getMessage()
          ]);
        }
      } 

      return response()->json([
          'result' => false,
          'msg' => "Se ha denegado la solicitud a " . $user->user_name . " para ser chef.",
          'data' => null
        ], 201);
   }

   public function roleRequest(Request $request, BeamsService $beams)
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

      event(new newRequestRol($solicitud));

      $admins = User::where('rol_id', '1')->get();
      Notification::send($admins, new newRequestRolNotification($solicitud));

      //PUSH NOTIFICATIONS
       try {
          foreach ($admins as $admin) {
              $deepLink = "https://iceli.site/role-requests";

             /* Log::info('Enviando notificación Beams a admin', [
                  'from_user_id' => $user->id,
                  'to_user_id' => $admin->id,
                  'deep_link' => $deepLink,
              ]); */

              $response = $beams->sendToAdmin(
                (string) $admin->id,
                "🔔 Nueva solicitud de cambio de rol",
                "{$user->user_name} ha solicitado ser chef",
                $deepLink,
              );

             /* Log::info('Beams notification enviada exitosamente', [
                  'to_user_id' => $admin->id,
                  'response' => $response,
              ]); */
          }
      } catch (\Exception $e) {
          Log::error('Error enviando notificación Beams a admin', [
              'error' => $e->getMessage(),
          ]);
      }
     
      return response()->json([
          'result' => true,
          'msg' => "Se ha enviado la solicitud para ser chef.",
          'data' => $solicitud
      ], 201);
   }

  public function allRequest() {
    $requests = RequestUpdateRole::with('user')->latest()->get();

    if(count($requests) <= 0){
      return response()->json([
        'result' => false,
        'msg' => "No hay solicitudes",
        'data' => null
      ], 404);
    }
   
    return response()->json([
      'result' => true,
      'msg' => "Solicitudes encontradas",
      'data' => $requests
    ]);
  }

  public function destroy(int $id) 
    {
      $user = User::find($id);

      if (!$user) {
          return response()->json([
              'result' => false,
              'msg' => "No se encontró el usuario especificado.",
              'error_code' => 1201,
              'data' => null
          ], 404);
      }

      $user->delete();

      return response()->json([
          'result' => true,
          'msg' => "Se ha eliminado a " . $user->name . " correctamente.",
          'error_code' => null,
          'data' => null,
      ], 200);
    }
}

<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Mail\Activation;
use App\Mail\Code;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;


class AuthController extends Controller
{

   public function register(Request $request)
   {
      $validator = Validator::make($request->all(), [
        'user_name'   => 'required|string|max:50|unique:users,user_name',
        'name'        => 'required|string|max:100',
        'last_name'   => 'required|string|max:100',
        'rol_id'      => 'sometimes|exists:rols,id|nullable',
        'gender'      => 'required|in:masculino,femenino,39 tipos de gays',
        'email'       => 'required|email|unique:users,email',
        'password'    => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'
    ],
   [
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
            'password.regex' => 'La contraseña debe contener al menos una letra mayúscula, una minúscula, un número y un carácter especial.',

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
              
      $url = URL::temporarySignedRoute(
         'activate.account',
         now()->addMinutes(30),
         ['email' => $user->email]
        );

      Mail::to($user->email)->send(new Activation($url, $user->name));

      return response()->json([
         'result' => true,
         'msg' => "Registro exitoso, activa tu cuenta " . $user->name . ".",
         'data' => $user
      ], 201);


   }
   public function code(Request $request)
   {
     
      $user = User::where('email', $request->email)->first();
      if($user == null || !Hash::check($request->code, $user->code))
      {
         return response()->json([
             'result' => false,
             'msg' => "Código incorrecto.",
             'data' => null
         ], 404);
      }
        
      $token = $user->createToken('token_default')->plainTextToken;

      $user->code = null;
      $user->save();
      return response()->json([
         'result' => true,
         'msg' => "Sesión iniciada.",
         'data' => ["token" => $token]
      ], 200);
   }

   public function reSendCode(Request $request)
   {
      $user = User::where('email', $request->email)->first();
      if($user == null)
      {
         return response()->json([
             'result' => false,
             'msg' => "Usuario no existente.",
             'data' => null
         ], 404);
      }

      $twoFactorCode = Str::random(5);
      $user->code = Hash::make($twoFactorCode);
      $user->save();

      Mail::to($user->email)->send(new Code($user->name, $twoFactorCode));
      
      return response()->json([
         'result' => true,
         'msg' => "Código enviado.",
      ], 200);
   }

   public function login(Request $request)
   {
      
      $validator = Validator::make($request->all(), [
        'captcha' => 'required|string'
      ],[
            'captcha.required' => 'El captcha es obligatorio.',
            'captcha.string'   => 'El captcha debe ser una cadena de texto.',
      ]);

      if ($validator->fails()) {
        return response()->json([
         'result' => false,
         'msg' => "Errores de validación.",
         'data' => $validator->errors()
        ], 422);
      }  

      

      if (!$this->captchaValidation($request->captcha)) {
            return response()->json([
             'result' => false,
             'msg' => 'Captcha inválido, intenta de nuevo.',
             'data' => null
            ], 422);
      }


     $user = User::where('email', $request->email)->whereNotNull('email_verified_at')->first();
     if($user == null || !Hash::check($request->password, $user->password))
     {
        return response()->json([
            'result' => false,
            'msg' => "Credenciales incorrectas.",
            'data' => null
        ], 404);
     }

      $twoFactorCode = Str::random(5);
      $user->code = Hash::make($twoFactorCode);
      $user->save();

      Mail::to($user->email)->send(new Code($user->name, $twoFactorCode));


     return response()->json([
        'result' => true,
        'msg' => "Se te envió un código de verificación a tu correo.",
        'data' => null
     ], 200);
   }

   private function captchaValidation(string $captcha)
   {
      $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
        'secret' => env('RECAPTCHA_SECRET'),
        'response' => $captcha,
      ]);

      $data = $response->json();
      
      if (!($data['success'] ?? false)) {
            return false;
      }
      return true;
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
        ], 404);
     }
     $user->tokens()->delete();
     return response()->json([
        'result' => true,
        'msg' => "Sesión cerrada.",
        'data' => null
     ], 200);
   }
   public function aboutMe(Request $request)
   {
      $userId = $request->user()->id;

      $user = User::with('rol')->find($userId);
      if($user == null)
      {
         return response()->json([
            'result' => false,
            'msg' => "No cuentas con una sesión activa.",
            'data' => null
         ], 404); 
      }
      return response()->json([
         'result' => true,
         'msg' => "Datos encontrados.",
         'data' => $user
      ], 200); 
   }

   public function loginPrueba(Request $request)
   {
      $user = User::where('email', $request->email)->first();
      $token = $user->createToken('token_default')->plainTextToken;

      return response()->json([
         'result' => true,
         'msg' => "Sesión iniciada.",
         'data' => ["token" => $token]
      ], 200);
   }

   public function changePassword(Request $request)
   {
      $validator = Validator::make($request->all(), [
        'email'       => 'required|email',
        'password'    => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'
    ],
      [
            'email.required'     => 'El correo electrónico es obligatorio.',
            'email.email'        => 'El correo electrónico no tiene un formato válido.',

            'password.required'  => 'La contraseña es obligatoria.',
            'password.min'       => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.regex' => 'La contraseña debe contener al menos una letra mayúscula, una minúscula, un número y un carácter especial.',
      ]);

      if ($validator->fails()) {
        return response()->json([
         'result' => false,
         'msg' => "Errores de validación.",
         'data' => $validator->errors()
        ], 422);
      }   
   
      $user = User::where('email', $request->email)->first();
      if(!$user)
      {
        return response()->json([
         'result' => false,
         'msg' => "Cuenta inexistente.",
         'data' => null
        ], 404);
      }

      $user->password = Hash::make($request->password);
      $user->save();

      return response()->json([
       'result' => true,
       'msg' => "Contraseña cambiada de forma exitosa.",
       'data' => null
      ], 200);   
   }

   public function verifyCode(Request $request)
   {
      $validator = Validator::make($request->all(), [
        'code'   => 'required|string|max:5',
    ],
   [
            'code.required' => 'El código es obligatorio.',
            'code.string'   => 'El código debe ser una cadena de texto.',
            'code.max'      => 'El código no puede exceder los 5 caracteres.',


        ]);

      if ($validator->fails()) {
        return response()->json([
         'result' => false,
         'msg' => "Errores de validación.",
         'data' => $validator->errors()
        ], 422);
      }

      $user = User::where('email', $request->email)->first();
      if($user == null || !Hash::check($request->code, $user->code))
      {
         return response()->json([
             'result' => false,
             'msg' => "Código incorrecto.",
             'data' => null
         ], 404);
      }
        
      $user->code = null;
      $user->save();
      return response()->json([
         'result' => true,
         'msg' => "Código correcto.",
         'data' => null
      ], 200);
   }
}

<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SettingController extends Controller
{
    /**
     * Configuración pública del negocio: la PWA la usa para saber qué tipos de pedido ofrecer.
     */
    public function show()
    {
        return response()->json([
            'result' => true,
            'msg' => "Configuración del negocio.",
            'data' => Setting::current()
        ], 200);
    }

    /**
     * Actualiza la configuración (solo admin; lo usará el panel de control).
     */
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_name' => 'sometimes|string|max:80',
            // Solo dígitos con lada de país (ej. 5215512345678); se aceptan espacios, + y guiones al escribirlo
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s\-]{10,20}$/'],
            'ordering_enabled' => 'sometimes|boolean',
            'pickup_enabled' => 'sometimes|boolean',
            'delivery_enabled' => 'sometimes|boolean',
            'delivery_fee' => 'sometimes|numeric|min:0|max:9999',
            'dine_in_enabled' => 'sometimes|boolean',
            'tables_count' => 'sometimes|integer|min:0|max:500',
        ], [
            'whatsapp_number.regex' => 'El número de WhatsApp no es válido. Incluye la lada del país, por ejemplo 5215512345678.',
            'delivery_fee.numeric' => 'El costo de envío debe ser un número.',
            'tables_count.integer' => 'El número de mesas debe ser un entero.',
        ]);

        if($validator->fails())
        {
            return response()->json([
                'result' => false,
                'msg' => "Errores de validación.",
                'data' => $validator->errors()
            ], 422);
        }

        $setting = Setting::current();
        $data = $validator->validated();

        // Se guarda solo con dígitos (formato que pide wa.me)
        if(array_key_exists('whatsapp_number', $data) && $data['whatsapp_number'] !== null)
        {
            $data['whatsapp_number'] = preg_replace('/\D/', '', $data['whatsapp_number']);
        }

        $setting->update($data);

        return response()->json([
            'result' => true,
            'msg' => "Configuración actualizada.",
            'data' => $setting->fresh()
        ], 200);
    }
}

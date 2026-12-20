<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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
            // Imagen de marca: color #RRGGBB, logo y favicon (archivos) o su eliminación
            'primary_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => 'sometimes|image|mimes:jpeg,png,jpg,webp|max:2048',
            'favicon' => 'sometimes|file|mimes:png,ico,webp,svg|max:512',
            'remove_logo' => 'sometimes|boolean',
            'remove_favicon' => 'sometimes|boolean',
            // Solo dígitos con lada de país (ej. 5215512345678); se aceptan espacios, + y guiones al escribirlo
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s\-]{10,20}$/'],
            // Datos del negocio (se muestran a los clientes)
            'description' => 'sometimes|nullable|string|max:300',
            'address' => 'sometimes|nullable|string|max:200',
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s\-()]{7,20}$/'],
            'business_email' => 'sometimes|nullable|email|max:120',
            'schedule' => 'sometimes|nullable|string|max:300',
            'instagram' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^@?[A-Za-z0-9._]+$/'],
            'facebook' => 'sometimes|nullable|string|max:120',
            'ordering_enabled' => 'sometimes|boolean',
            'pickup_enabled' => 'sometimes|boolean',
            'delivery_enabled' => 'sometimes|boolean',
            'delivery_fee' => 'sometimes|numeric|min:0|max:9999',
            'dine_in_enabled' => 'sometimes|boolean',
            'tables_count' => 'sometimes|integer|min:0|max:500',
        ], [
            'primary_color.regex' => 'El color debe tener el formato #RRGGBB.',
            'logo.image' => 'El logo debe ser una imagen (jpg, png o webp).',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'favicon.mimes' => 'El favicon debe ser png, ico, webp o svg.',
            'favicon.max' => 'El favicon no puede pesar más de 512 KB.',
            'whatsapp_number.regex' => 'El número de WhatsApp no es válido. Incluye la lada del país, por ejemplo 5215512345678.',
            'phone.regex' => 'El teléfono no es válido.',
            'business_email.email' => 'El correo del negocio no es válido.',
            'instagram.regex' => 'El usuario de Instagram solo puede tener letras, números, puntos y guiones bajos.',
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

        // Archivos de marca: se guardan con nombre aleatorio y se borra el anterior
        $disk = Storage::disk(config('filesystems.recipes_disk'));
        foreach(['logo' => 'logo_path', 'favicon' => 'favicon_path'] as $field => $column)
        {
            $remove = $request->boolean('remove_' . $field);
            if($request->hasFile($field))
            {
                $file = $request->file($field);
                $new = $file->storeAs('branding', $field . '_' . Str::random(16) . '.' . $file->getClientOriginalExtension(), config('filesystems.recipes_disk'));
            }
            elseif($remove)
            {
                $new = null;
            }
            else
            {
                continue;
            }

            if($setting->{$column})
            {
                $disk->delete($setting->{$column});
            }
            $data[$column] = $new;
        }
        unset($data['logo'], $data['favicon'], $data['remove_logo'], $data['remove_favicon']);

        $setting->update($data);

        // El nombre del negocio también se ve en la lista del super admin: se mantiene igual en la base central
        if(!empty($data['business_name']) && config('tenancy.enabled'))
        {
            app(\App\Tenancy\TenantManager::class)->current()?->update(['name' => $data['business_name']]);
        }

        return response()->json([
            'result' => true,
            'msg' => "Configuración actualizada.",
            'data' => $setting->fresh()
        ], 200);
    }
}

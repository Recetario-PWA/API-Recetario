<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CouponController extends Controller
{
    /**
     * Revisa un código y calcula cuánto descuenta (vista previa del carrito).
     * Es pública: si hay sesión se toma en cuenta (cupones solo para cuentas y límite por cliente).
     */
    public function validateCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:30',
            'subtotal' => 'required|numeric|min:0|max:99999',
        ], [
            'code.required' => 'Escribe el código del cupón.',
            'subtotal.required' => 'Falta el subtotal del pedido.',
        ]);

        if($validator->fails())
        {
            return $this->validationError($validator);
        }

        $coupon = Coupon::where('code', strtoupper(trim($request->code)))->first();
        if($coupon == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Ese cupón no existe.",
                'data' => null
            ], 404);
        }

        $subtotal = (float) $request->subtotal;
        $problem = $coupon->problemFor($subtotal, $request->user('sanctum'));
        if($problem !== null)
        {
            return response()->json([
                'result' => false,
                'msg' => $problem,
                'data' => null
            ], 422);
        }

        return response()->json([
            'result' => true,
            'msg' => "Cupón aplicado.",
            'data' => [
                'coupon' => $coupon,
                'discount' => $coupon->discountFor($subtotal),
            ]
        ], 200);
    }

    /**
     * "Mis cupones": los cupones para cuentas que el cliente todavía puede usar.
     */
    public function mine(Request $request)
    {
        $user = $request->user();

        $coupons = Coupon::where('requires_account', true)
            ->orderBy('ends_at')
            ->get()
            // Se ignora la compra mínima: se muestra y se valida al armar el pedido
            ->filter(fn (Coupon $c) => $c->problemFor(PHP_FLOAT_MAX, $user) === null)
            ->values();

        return response()->json([
            'result' => true,
            'msg' => $coupons->count() > 0 ? "Tus cupones." : "No tienes cupones disponibles por ahora.",
            'data' => $coupons
        ], 200);
    }

    // ---------------------------------------------------------------
    // Administración (panel de la empresa)
    // ---------------------------------------------------------------

    public function index()
    {
        $coupons = Coupon::withCount(['orders as uses_count' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'result' => true,
            'msg' => "Cupones.",
            'data' => $coupons
        ], 200);
    }

    public function store(Request $request)
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);

        $validator = Validator::make($request->all(), $this->rules(), $this->messages());
        if($validator->fails())
        {
            return $this->validationError($validator);
        }

        $data = $validator->validated();
        if($data['type'] === 'percent' && $data['value'] > 100)
        {
            return $this->percentError();
        }

        $coupon = Coupon::create($data);

        return response()->json([
            'result' => true,
            'msg' => "Se creó el cupón " . $coupon->code . ".",
            'data' => $coupon
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $coupon = Coupon::find($id);
        if($coupon == null)
        {
            return $this->notFound();
        }

        if($request->has('code'))
        {
            $request->merge(['code' => strtoupper(trim((string) $request->code))]);
        }

        $validator = Validator::make($request->all(), $this->rules($id, true), $this->messages());
        if($validator->fails())
        {
            return $this->validationError($validator);
        }

        $data = $validator->validated();
        $finalType = $data['type'] ?? $coupon->type;
        $finalValue = $data['value'] ?? $coupon->value;
        if($finalType === 'percent' && $finalValue > 100)
        {
            return $this->percentError();
        }

        $coupon->update($data);

        return response()->json([
            'result' => true,
            'msg' => "Se actualizó el cupón " . $coupon->code . ".",
            'data' => $coupon->fresh()
        ], 200);
    }

    public function destroy(int $id)
    {
        $coupon = Coupon::find($id);
        if($coupon == null)
        {
            return $this->notFound();
        }

        // Los pedidos ya hechos conservan el código del cupón que usaron
        $coupon->delete();

        return response()->json([
            'result' => true,
            'msg' => "Se eliminó el cupón " . $coupon->code . ".",
            'data' => null
        ], 200);
    }

    private function rules(?int $ignoreId = null, bool $partial = false): array
    {
        $presence = $partial ? 'sometimes' : 'required';

        return [
            'code' => [$presence, 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/', 'unique:coupons,code' . ($ignoreId ? ",{$ignoreId}" : '')],
            'description' => [$presence, 'string', 'max:150'],
            'type' => [$presence, 'in:percent,fixed'],
            'value' => [$presence, 'numeric', 'gt:0', 'max:99999'],
            'min_order' => 'sometimes|numeric|min:0|max:99999',
            'starts_at' => 'sometimes|nullable|date',
            'ends_at' => 'sometimes|nullable|date|after:starts_at',
            'max_uses' => 'sometimes|nullable|integer|min:1',
            'max_uses_per_user' => 'sometimes|nullable|integer|min:1',
            'requires_account' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
        ];
    }

    private function messages(): array
    {
        return [
            'code.required' => 'El código es obligatorio.',
            'code.regex' => 'El código solo puede tener letras, números, guiones y guion bajo.',
            'code.unique' => 'Ya existe un cupón con ese código.',
            'description.required' => 'La descripción es obligatoria.',
            'type.in' => 'El tipo debe ser percent (porcentaje) o fixed (monto fijo).',
            'value.gt' => 'El valor del descuento debe ser mayor a 0.',
            'ends_at.after' => 'La fecha de fin debe ser posterior a la de inicio.',
        ];
    }

    private function percentError()
    {
        return response()->json([
            'result' => false,
            'msg' => "Errores de validación.",
            'data' => ['value' => ['Un descuento en porcentaje no puede ser mayor a 100.']]
        ], 422);
    }

    private function validationError($validator)
    {
        return response()->json([
            'result' => false,
            'msg' => "Errores de validación.",
            'data' => $validator->errors()
        ], 422);
    }

    private function notFound()
    {
        return response()->json([
            'result' => false,
            'msg' => "Cupón no encontrado.",
            'data' => null
        ], 404);
    }
}

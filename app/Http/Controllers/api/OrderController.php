<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Recipe;
use App\Models\Setting;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    private const MAX_QUANTITY = 20;

    // Cambios de estado permitidos. Completado y cancelado son finales.
    private const TRANSITIONS = [
        Order::PENDING => [Order::CONFIRMED, Order::COMPLETED, Order::CANCELLED],
        Order::CONFIRMED => [Order::COMPLETED, Order::CANCELLED],
        Order::COMPLETED => [],
        Order::CANCELLED => [],
    ];

    /**
     * Registra un pedido que le aparece al negocio en su panel. No requiere cuenta: sin sesión se pide el nombre;
     * con sesión se usa el de la cuenta.
     * Los precios SIEMPRE se calculan aquí con los datos del menú: nunca se confía en los del cliente.
     */
    public function store(Request $request)
    {
        $user = $request->user('sanctum');

        $validator = Validator::make($request->all(), [
            'items' => 'required|array|min:1|max:30',
            'items.*.recipe_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:' . self::MAX_QUANTITY,
            'items.*.note' => 'nullable|string|max:120',
            'type' => 'required|in:pickup,delivery,dine_in',
            'customer_name' => [$user ? 'nullable' : 'required', 'string', 'min:2', 'max:60'],
            'address' => 'required_if:type,delivery|nullable|string|min:5|max:200',
            'table' => 'required_if:type,dine_in|nullable|integer|min:1|max:500',
            'notes' => 'nullable|string|max:200',
            'coupon_code' => 'nullable|string|max:30',
        ], [
            'items.required' => 'Tu pedido está vacío.',
            'items.min' => 'Tu pedido está vacío.',
            'type.in' => 'El tipo de pedido no es válido.',
            'customer_name.required' => 'Escribe tu nombre.',
            'customer_name.min' => 'Escribe tu nombre.',
            'address.required_if' => 'La dirección de entrega es obligatoria.',
            'table.required_if' => 'El número de mesa es obligatorio.',
        ]);

        if($validator->fails())
        {
            return $this->fail("Errores de validación.", 422, $validator->errors());
        }

        // El negocio decide si recibe pedidos y de qué tipo
        $settings = Setting::current();
        if(!$settings->ordering_enabled)
        {
            return $this->fail("Por ahora no estamos recibiendo pedidos.", 403);
        }

        $type = $request->type;
        $typeEnabled = match ($type) {
            'pickup' => $settings->pickup_enabled,
            'delivery' => $settings->delivery_enabled,
            'dine_in' => $settings->dine_in_enabled,
        };
        if(!$typeEnabled)
        {
            return $this->fail("Este tipo de pedido no está disponible.", 422);
        }

        if($type === 'dine_in' && $settings->tables_count > 0 && (int) $request->table > $settings->tables_count)
        {
            return $this->fail("Esa mesa no existe.", 422);
        }

        // Si repiten un platillo, se suman las cantidades
        $wanted = [];
        foreach($request->items as $item)
        {
            $id = (int) $item['recipe_id'];
            $wanted[$id] = [
                'quantity' => min(($wanted[$id]['quantity'] ?? 0) + (int) $item['quantity'], self::MAX_QUANTITY),
                'note' => $wanted[$id]['note'] ?? trim((string) ($item['note'] ?? '')),
            ];
        }

        $recipes = Recipe::whereIn('id', array_keys($wanted))->get()->keyBy('id');

        foreach(array_keys($wanted) as $id)
        {
            $recipe = $recipes->get($id);
            if($recipe === null || !$recipe->available)
            {
                $name = $recipe?->title ?? 'Un platillo';
                return $this->fail("«{$name}» ya no está disponible. Quítalo de tu pedido para continuar.", 422);
            }
        }

        $customerName = $user ? trim($user->name . ' ' . ($user->last_name && $user->last_name !== '-' ? $user->last_name : '')) : trim($request->customer_name);

        try {
            $order = DB::transaction(function () use ($request, $settings, $type, $wanted, $recipes, $user, $customerName) {
                $subtotal = 0.0;
                foreach($wanted as $id => $line)
                {
                    $subtotal += $recipes[$id]->price * $line['quantity'];
                }
                $subtotal = round($subtotal, 2);

                // Cupón: se bloquea la fila para que dos pedidos a la vez no rebasen el límite de usos
                $coupon = null;
                $discount = 0.0;
                $code = strtoupper(trim((string) $request->coupon_code));
                if($code !== '')
                {
                    $coupon = Coupon::where('code', $code)->lockForUpdate()->first();
                    if($coupon === null)
                    {
                        throw new DomainException('Ese cupón no existe.');
                    }
                    $problem = $coupon->problemFor($subtotal, $user);
                    if($problem !== null)
                    {
                        throw new DomainException($problem);
                    }
                    $discount = $coupon->discountFor($subtotal);
                }

                $fee = $type === 'delivery' ? (float) $settings->delivery_fee : 0.0;

                $order = Order::create([
                    'user_id' => $user?->id,
                    'customer_name' => $customerName,
                    'type' => $type,
                    'address' => $type === 'delivery' ? trim($request->address) : null,
                    'table_number' => $type === 'dine_in' ? (int) $request->table : null,
                    'notes' => $request->filled('notes') ? trim($request->notes) : null,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'delivery_fee' => $fee,
                    'total' => round($subtotal - $discount + $fee, 2),
                    'coupon_id' => $coupon?->id,
                    'coupon_code' => $coupon?->code,
                    'status' => Order::PENDING,
                    'tracking_token' => Str::random(40),
                ]);

                $order->update(['number' => 'P' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);

                foreach($wanted as $id => $line)
                {
                    $order->items()->create([
                        'recipe_id' => $id,
                        'title' => $recipes[$id]->title,
                        'price' => $recipes[$id]->price,
                        'quantity' => $line['quantity'],
                        'note' => $line['note'] !== '' ? $line['note'] : null,
                    ]);
                }

                return $order;
            });
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(), 422);
        }

        return response()->json([
            'result' => true,
            'msg' => "Pedido " . $order->number . " registrado.",
            'data' => $order->load('items')->makeVisible('tracking_token')
        ], 201);
    }

    /**
     * Estado de los pedidos de este dispositivo, con los códigos de seguimiento que recibió al pedir.
     * Sin cuenta: el código secreto es la única llave, y solo devuelve lo que el cliente ya conoce.
     */
    public function track(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tokens' => 'required|array|min:1|max:10',
            'tokens.*' => 'required|string|size:40',
        ]);
        if($validator->fails())
        {
            return $this->fail("Códigos no válidos.", 422);
        }

        $orders = Order::with('items')
            ->whereIn('tracking_token', $request->tokens)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $o) => [
                'token' => $o->tracking_token,
                'number' => $o->number,
                'status' => $o->status,
                'type' => $o->type,
                'table_number' => $o->table_number,
                'total' => $o->total,
                'created_at' => $o->created_at,
                'updated_at' => $o->updated_at,
                'items' => $o->items->map(fn ($i) => ['title' => $i->title, 'quantity' => $i->quantity, 'note' => $i->note])->values(),
            ]);

        return response()->json(['result' => true, 'msg' => "Tus pedidos.", 'data' => $orders], 200);
    }

    /**
     * Historial de pedidos del cliente con sesión (sirve para "pedir de nuevo").
     */
    public function mine(Request $request)
    {
        $orders = Order::with('items')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return response()->json([
            'result' => true,
            'msg' => $orders->count() > 0 ? "Tus pedidos." : "Aún no tienes pedidos.",
            'data' => $orders
        ], 200);
    }

    // ---------------------------------------------------------------
    // Administración (panel de la empresa)
    // ---------------------------------------------------------------

    public function index(Request $request)
    {
        $status = $request->query('status');
        if($status !== null && !in_array($status, Order::STATUSES, true))
        {
            return $this->fail("Estado no válido.", 422);
        }

        $orders = Order::with('items')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'result' => true,
            'msg' => "Pedidos.",
            'data' => $orders
        ], 200);
    }

    /**
     * El negocio marca el pedido: pendiente -> confirmado -> completado, o cancelado.
     * Un pedido cancelado libera el uso del cupón.
     */
    public function updateStatus(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:' . implode(',', Order::STATUSES),
        ], [
            'status.required' => 'Indica el nuevo estado.',
            'status.in' => 'El estado no es válido.',
        ]);

        if($validator->fails())
        {
            return $this->fail("Errores de validación.", 422, $validator->errors());
        }

        $order = Order::with('items')->find($id);
        if($order === null)
        {
            return $this->fail("Pedido no encontrado.", 404);
        }

        $new = $request->status;
        if(!in_array($new, self::TRANSITIONS[$order->status], true))
        {
            return $this->fail("No se puede pasar un pedido de «{$order->status}» a «{$new}».", 422);
        }

        $order->update(['status' => $new]);

        return response()->json([
            'result' => true,
            'msg' => "Pedido " . $order->number . " actualizado.",
            'data' => $order
        ], 200);
    }

    private function fail(string $msg, int $status, $data = null)
    {
        return response()->json([
            'result' => false,
            'msg' => $msg,
            'data' => $data
        ], $status);
    }
}

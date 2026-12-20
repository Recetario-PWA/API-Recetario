<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Recipe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /**
     * Lista pública de categorías (secciones del menú), en el orden configurado.
     */
    public function index()
    {
        // `cover`: foto de un platillo de la categoría, para mostrarla en la tarjeta de la sección
        $categories = Category::withCount('recipes')
            ->addSelect(['cover' => Recipe::select('image_path')
                ->whereColumn('category_id', 'categories.id')
                ->where('available', true)
                ->orderBy('id')
                ->limit(1)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->each(fn ($category) => $category->cover = Recipe::relativeStorageUrl($category->cover));

        return response()->json([
            'result' => true,
            'msg' => $categories->count() > 0 ? "Categorías encontradas." : "Aún no hay categorías.",
            'data' => $categories
        ], 200);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:50|unique:categories,name',
            'sort_order' => 'sometimes|integer|min:0|max:65535',
        ], [
            'name.required' => 'El nombre de la categoría es obligatorio.',
            'name.max' => 'El nombre no puede tener más de 50 caracteres.',
            'name.unique' => 'Ya existe una categoría con ese nombre.',
            'sort_order.integer' => 'El orden debe ser un número entero.',
        ]);

        if($validator->fails())
        {
            return $this->validationError($validator);
        }

        // Sin orden explícito, la nueva categoría va al final
        $category = Category::create([
            'name' => trim($request->name),
            'sort_order' => $request->sort_order ?? ((Category::max('sort_order') ?? -1) + 1),
        ]);

        return response()->json([
            'result' => true,
            'msg' => "Se creó la categoría " . $category->name . ".",
            'data' => $category
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $category = Category::find($id);
        if($category == null)
        {
            return $this->notFound();
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:50', Rule::unique('categories', 'name')->ignore($id)],
            'sort_order' => 'sometimes|integer|min:0|max:65535',
        ], [
            'name.max' => 'El nombre no puede tener más de 50 caracteres.',
            'name.unique' => 'Ya existe una categoría con ese nombre.',
            'sort_order.integer' => 'El orden debe ser un número entero.',
        ]);

        if($validator->fails())
        {
            return $this->validationError($validator);
        }

        $category->update([
            'name' => $request->has('name') ? trim($request->name) : $category->name,
            'sort_order' => $request->sort_order ?? $category->sort_order,
        ]);

        return response()->json([
            'result' => true,
            'msg' => "Se actualizó la categoría " . $category->name . ".",
            'data' => $category
        ], 200);
    }

    public function destroy(int $id)
    {
        $category = Category::withCount('recipes')->find($id);
        if($category == null)
        {
            return $this->notFound();
        }

        // No se borra una categoría con platillos: primero hay que moverlos o eliminarlos
        if($category->recipes_count > 0)
        {
            return response()->json([
                'result' => false,
                'msg' => "No se puede eliminar: la categoría tiene " . $category->recipes_count . " platillo(s).",
                'data' => null
            ], 409);
        }

        $category->delete();

        return response()->json([
            'result' => true,
            'msg' => "Se eliminó la categoría " . $category->name . ".",
            'data' => null
        ], 200);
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
            'msg' => "Categoría no encontrada.",
            'data' => null
        ], 404);
    }
}

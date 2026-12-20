<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Recipe;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class RecipeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'search' => 'sometimes|nullable|string|max:100',
            'category' => 'sometimes|nullable|string|max:50',
            'category_id' => 'sometimes|nullable|integer',
        ]);

        if($validator->fails())
        {
            return response()->json([
                'result' => false,
                'msg' => "Parámetros de búsqueda no válidos.",
                'data' => $validator->errors()
            ], 422);
        }

        $query = Recipe::query();

        // Búsqueda por nombre, categoría o ingredientes (la collation de MySQL ignora mayúsculas y acentos)
        $search = trim((string) $request->query('search', ''));
        if($search !== '')
        {
            // Se escapan los comodines de LIKE para que "%" o "_" se busquen literalmente
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('recipes.title', 'like', $like)
                  ->orWhere('recipes.ingredients', 'like', $like)
                  ->orWhereHas('categoryModel', fn ($c) => $c->where('name', 'like', $like));
            });
        }

        // Filtro por categoría: por nombre (?category=Postres) o por id (?category_id=3)
        $category = trim((string) $request->query('category', ''));
        if($category !== '')
        {
            $query->whereHas('categoryModel', fn ($c) => $c->where('name', $category));
        }
        if($request->filled('category_id'))
        {
            $query->where('recipes.category_id', (int) $request->query('category_id'));
        }

        // Cuántos clientes lo tienen en favoritos (también fija el select a recipes.*)
        $query->withCount('favoritedBy as favorites_count');

        // Orden del menú: por el orden de la categoría y luego por nombre
        $recipes = $query
            ->leftJoin('categories', 'categories.id', '=', 'recipes.category_id')
            ->orderBy('categories.sort_order')
            ->orderBy('recipes.title')
            ->get();
        if($recipes->count() <= 0)
        {
            // Sin resultados no es un error: lista vacía
            return response()->json([
                'result' => true,
                'msg' => $search !== '' ? "Sin resultados." : "Aún no hay recetas registradas.",
                'data' => []
            ], 200);
        }
        return response()->json([
            'result' => true,
            'msg' => "Recetas encontradas.",
            'data' => $recipes
        ], 200);
    }

    /**
     * Platillos más populares: los que más clientes tienen en favoritos.
     * Solo entran los que tienen al menos un favorito y que están disponibles.
     */
    public function popular()
    {
        $recipes = Recipe::withCount('favoritedBy as favorites_count')
            ->whereHas('favoritedBy')
            ->where('available', true)
            ->orderByDesc('favorites_count')
            ->orderBy('title')
            ->limit(8)
            ->get();

        return response()->json([
            'result' => true,
            'msg' => $recipes->count() > 0 ? "Platillos populares." : "Aún no hay platillos populares.",
            'data' => $recipes
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => "required|string|max:50|unique:recipes,title",
            'ingredients' => "required|string|max:1000",
            'instructions' => "sometimes|nullable|string|max:1000",
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp,svg|max:22048',
            'prep_time' => "required|string|max:15",
            'servings' => "sometimes|nullable|integer|max:15",
            'price' => "required|numeric|min:0|max:99999",
            'category_id' => "required|integer|exists:categories,id",
            'available' => "sometimes|boolean",
            'description' => "sometimes|nullable|string|max:600",
            'calories' => "sometimes|nullable|integer|min:0|max:5000",
            'tags' => "sometimes|nullable|array|max:8",
            'tags.*' => "string|max:30",
            'allergens' => "sometimes|nullable|array|max:10",
            'allergens.*' => "string|max:30",
        ], [
            'price.required' => 'El precio es obligatorio.',
            'price.numeric' => 'El precio debe ser un número.',
            'category_id.required' => 'La categoría es obligatoria.',
            'category_id.exists' => 'La categoría seleccionada no existe.',

            'title.required' => 'El título de la receta es obligatorio.',
            'title.string' => 'El título debe ser texto válido.',
            'title.max' => 'El título no puede tener más de 50 caracteres.',
            'title.unique' => 'Ya existe una receta con este título.',

            'ingredients.required' => 'Debes ingresar los ingredientes.',
            'ingredients.string' => 'Los ingredientes deben ser texto válido.',
            'ingredients.max' => 'Los ingredientes no pueden superar los 1000 caracteres.',

            'instructions.required' => 'Debes ingresar las instrucciones de la receta.',
            'instructions.string' => 'Las instrucciones deben ser texto válido.',
            'instructions.max' => 'Las instrucciones no pueden superar los 1000 caracteres.',

            'photo.required' => 'La imagen de la receta es obligatoria.',
            'photo.image' => 'Necesita ser una imagen.',
            'photo.mimes' => 'La imagen debe ser: jpeg,png,jpg,webp o svg.',
            'photo.max' => 'La imagen debe pesar igual o menos que 2048.',

            'prep_time.required' => 'El tiempo de preparación es obligatorio.',
            'prep_time.string' => 'El tiempo de preparación debe ser texto válido.',
            'prep_time.max' => 'El tiempo de preparación no puede superar los 15 caracteres.',

            'servings.required' => 'El número de porciones es obligatorio.',
            'servings.integer' => 'Las porciones deben ser texto válido.',
            'servings.size' => 'El número de porciones no puede superar los 15 caracteres.',

            'user_id.required' => 'El usuario es obligatorio.',
            'user_id.string' => 'El identificador de usuario debe ser texto válido.',
            'user_id.max' => 'El identificador de usuario no puede superar los 50 caracteres.',
            'user_id.exists' => 'El usuario seleccionado no existe en la base de datos.'
        ]);

        if($validator->fails())
        {
            return response()->json([
                'result' => false,
                'msg' => "Errores de validación.",
                'data' => $validator->errors()
            ], 422);
        }
        
        $footName = preg_replace('/\s+/', '_', strtolower($request->title));

        $file = $request->file('photo');
        $extension = $file->getClientOriginalExtension();
        $filename = $footName . '_' . uniqid() . '.' . $extension;

        $path = $file->storeAs('food', $filename, config('filesystems.recipes_disk'));
        $url = Storage::disk(config('filesystems.recipes_disk'))->url($path);

        $recipe = Recipe::create([
        'title' => $request->title,
        'ingredients' => $request->ingredients,
        'image_path' => $url,
        'prep_time' => $request->prep_time . ' min',
        'servings' => $request->servings ?? 1,
        'instructions' => $request->instructions ?? '-',
        'price' => $request->price,
        'category_id' => $request->category_id,
        'description' => $request->description,
        'calories' => $request->calories,
        'tags' => $request->tags ?? [],
        'allergens' => $request->allergens ?? [],
        'available' => $request->boolean('available', true),
        'user_id'     => $request->user()->id,
      ]);

      return response()->json([
           'result' => true,
           'msg' => "Se registro " . $recipe->title ." de manera correcta.",
           'data' => $recipe
       ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id)
    {
        $recipe = Recipe::withCount('favoritedBy as favorites_count')->find($id);
        if($recipe == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Receta no existente.",
                'data' => null
            ], 422);
        }

        // "También te puede gustar": otros platillos disponibles de la misma categoría
        $related = Recipe::where('category_id', $recipe->category_id)
            ->where('id', '!=', $recipe->id)
            ->where('available', true)
            ->inRandomOrder()
            ->limit(6)
            ->get();

        return response()->json([
            'result' => true,
            'msg' => "Receta encontrada.",
            'data' => array_merge($recipe->toArray(), ['related' => $related->toArray()])
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, int $id)
    {

        $validator = Validator::make($request->all(), [
            'title' => "sometimes|string|max:50|unique:recipes,title,{$id},id",
            'ingredients' => "sometimes|string|max:1000",
            'instructions' => "sometimes|nullable|string|max:1000",
            'photo' => 'sometimes|image|mimes:jpeg,png,jpg,webp,svg|max:22048',
            'prep_time' => "sometimes|string|max:15",
            'servings' => "sometimes|nullable|integer|max:15",
            'price' => "sometimes|numeric|min:0|max:99999",
            'category_id' => "sometimes|integer|exists:categories,id",
            'available' => "sometimes|boolean",
            'description' => "sometimes|nullable|string|max:600",
            'calories' => "sometimes|nullable|integer|min:0|max:5000",
            'tags' => "sometimes|nullable|array|max:8",
            'tags.*' => "string|max:30",
            'allergens' => "sometimes|nullable|array|max:10",
            'allergens.*' => "string|max:30",
        ], [
            'title.required' => 'El título de la receta es obligatorio.',
            'title.string' => 'El título debe ser texto válido.',
            'title.max' => 'El título no puede tener más de 50 caracteres.',
            'title.unique' => 'Ya existe una receta con este título.',

            'ingredients.required' => 'Debes ingresar los ingredientes.',
            'ingredients.string' => 'Los ingredientes deben ser texto válido.',
            'ingredients.max' => 'Los ingredientes no pueden superar los 1000 caracteres.',

            'instructions.required' => 'Debes ingresar las instrucciones de la receta.',
            'instructions.string' => 'Las instrucciones deben ser texto válido.',
            'instructions.max' => 'Las instrucciones no pueden superar los 1000 caracteres.',

            'image_path.required' => 'La imagen de la receta es obligatoria.',
            'image_path.string' => 'La ruta de la imagen debe ser texto válido.',
            'image_path.max' => 'La ruta de la imagen no puede superar los 1000 caracteres.',

            'prep_time.required' => 'El tiempo de preparación es obligatorio.',
            'prep_time.string' => 'El tiempo de preparación debe ser texto válido.',
            'prep_time.max' => 'El tiempo de preparación no puede superar los 15 caracteres.',

            'servings.required' => 'El número de porciones es obligatorio.',
            'servings.string' => 'Las porciones deben ser texto válido.',
            'servings.max' => 'El número de porciones no puede superar los 15 caracteres.',

            'user_id.required' => 'El usuario es obligatorio.',
            'user_id.string' => 'El identificador de usuario debe ser texto válido.',
            'user_id.max' => 'El identificador de usuario no puede superar los 50 caracteres.',
            'user_id.exists' => 'El usuario seleccionado no existe en la base de datos.'
        ]);
        if($validator->fails())
        {
            return response()->json([
                'result' => false,
                'msg' => "Errores de validación.",
                'data' => $validator->errors()
            ], 422);
        }

        $receta = Recipe::find($id);
        if($receta == null){
            return response()->json([
                'result' => false,
                'msg' => "Receta no encontrada.",
                'data' => null
            ], 404);
        }
        if($request->photo){
            $footName = preg_replace('/\s+/', '_', strtolower($request->title ?? $receta->title));

            $file = $request->file('photo');
            $extension = $file->getClientOriginalExtension();
            $filename = $footName . '_' . uniqid() . '.' . $extension;

            $path = $file->storeAs('food', $filename, config('filesystems.recipes_disk'));
            $url = Storage::disk(config('filesystems.recipes_disk'))->url($path);

        }

        $receta->update([
            'title'        => $request->title        ?? $receta->title,
            'ingredients'  => $request->ingredients  ?? $receta->ingredients,
            'instructions' => $request->has('instructions') ? (trim((string) $request->instructions) ?: '-') : $receta->instructions,
            'image_path'   => $url   ?? $receta->image_path,
            'prep_time' => $request->prep_time ? $request->prep_time . ' min' : $receta->prep_time,
            'servings'     => $request->servings     ?? $receta->servings,
            'price'        => $request->price        ?? $receta->price,
            'category_id'  => $request->category_id  ?? $receta->category_id,
            'description'  => $request->has('description') ? $request->description : $receta->description,
            'calories'     => $request->has('calories')     ? $request->calories     : $receta->calories,
            'tags'         => $request->has('tags')         ? ($request->tags ?? [])      : $receta->tags,
            'allergens'    => $request->has('allergens')    ? ($request->allergens ?? []) : $receta->allergens,
            'available'    => $request->has('available') ? $request->boolean('available') : $receta->available,
        ]);
      return response()->json([
           'result' => true,
           'msg' => "Se actualizo " . $receta->title ." de manera correcta.",
           'data' => $receta
       ], 200);
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        
        $recipe = Recipe::find($id);
        if($recipe == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Receta no encontrada.",
                'data' => null
            ], 404);
        }
        $recipe->delete();
        return response()->json([
            'result' => true,
            'msg' => "Se elimino la receta " . $recipe->title . ".",
            'data' => null
        ], 200);
    }

    /**
     * Recetas favoritas del usuario autenticado (completas).
     */
    public function favorites(Request $request)
    {
        $favorites = $request->user()
            ->favoriteRecipes()
            ->get();

        return response()->json([
            'result' => true,
            'msg' => $favorites->count() > 0 ? "Tus favoritos" : "No cuentas con favoritos",
            'data' => $favorites
        ], 200);
    }

    /**
     * Solo los ids de las recetas favoritas (para pintar el corazón en las tarjetas).
     */
    public function favoriteIds(Request $request)
    {
        $ids = $request->user()
            ->favoriteRecipes()
            ->pluck('recipes.id')
            ->values();

        return response()->json([
            'result' => true,
            'msg' => "Ids de favoritos",
            'data' => $ids
        ], 200);
    }

    /**
     * Agrega varios favoritos de golpe sin quitar los existentes
     * (se usa para migrar los favoritos que estaban en el localStorage).
     */
    public function syncFavorites(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'favorites' => "required|array",
            'favorites.*' => "integer"
        ]);

        if($validator->fails()){
            return response()->json([
                'result' => false,
                'msg' => "Datos no validos",
                'data' => $validator->errors()
            ], 422);
        }

        // Solo ids de recetas que existen
        $validIds = Recipe::whereIn('id', $request->favorites)->pluck('id');
        $request->user()->favoriteRecipes()->syncWithoutDetaching($validIds);

        return response()->json([
            'result' => true,
            'msg' => "Favoritos sincronizados.",
            'data' => $request->user()->favoriteRecipes()->pluck('recipes.id')->values()
        ], 200);
    }

    public function addFavorite(Request $request, int $id)
    {
        if(!Recipe::where('id', $id)->exists()){
            return response()->json([
                'result' => false,
                'msg' => "Receta no encontrada.",
                'data' => null
            ], 404);
        }

        $request->user()->favoriteRecipes()->syncWithoutDetaching([$id]);

        return response()->json([
            'result' => true,
            'msg' => "Receta agregada a favoritos.",
            'data' => null
        ], 200);
    }

    public function removeFavorite(Request $request, int $id)
    {
        $request->user()->favoriteRecipes()->detach($id);

        return response()->json([
            'result' => true,
            'msg' => "Receta quitada de favoritos.",
            'data' => null
        ], 200);
    }
}

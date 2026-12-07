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
    public function index()
    {
        $recipes = Recipe::with(['user', 'comments.user'])->get();
        if($recipes->count() <= 0)
        {
            // Sin recetas no es un error: lista vacía (el front muestra "la cocina está vacía")
            return response()->json([
                'result' => true,
                'msg' => "Aún no hay recetas registradas.",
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
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => "required|string|max:50|unique:recipes,title",
            'ingredients' => "required|string|max:1000",
            'instructions' => "required|string|max:1000",
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp,svg|max:22048',
            'prep_time' => "required|string|max:15",
            'servings' => "required|integer|max:15",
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
        'instructions' => $request->instructions,
        'image_path' => $url,
        'prep_time' => $request->prep_time . ' min',
        'servings' => $request->servings,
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
        $recipe = Recipe::with(['user', 'comments.user'])->find($id);
        if($recipe == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Receta no existente.",
                'data' => null
            ], 422);
        }
        return response()->json([
            'result' => true,
            'msg' => "Receta encontrada.",
            'data' => $recipe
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
            'instructions' => "sometimes|string|max:1000",
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp,svg|max:22048',
            'prep_time' => "sometimes|string|max:15",
            'servings' => "sometimes|string|max:15",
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
            $footName = preg_replace('/\s+/', '_', strtolower($request->title));

            $file = $request->file('photo');
            $extension = $file->getClientOriginalExtension();
            $filename = $footName . '_' . uniqid() . '.' . $extension;

            $path = $file->storeAs('food', $filename, config('filesystems.recipes_disk'));
            $url = Storage::disk(config('filesystems.recipes_disk'))->url($path);

        }

        $receta->update([
            'title'        => $request->title        ?? $receta->title,
            'ingredients'  => $request->ingredients  ?? $receta->ingredients,
            'instructions' => $request->instructions ?? $receta->instructions,
            'image_path'   => $url   ?? $receta->image_path,
            'prep_time' => $request->prep_time ? $request->prep_time . ' min' : $receta->prep_time,
            'servings'     => $request->servings     ?? $receta->servings,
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

    public function favorites(Request $request)
    {
        Log::info($request->all());
        $validator = Validator::make($request->all(), [
            'favorites' => "sometimes|array",
            'favorites.*' => "sometimes|integer"
        ]);

        if($validator->fails()){
            return response()->json([
                'result' => false,
                'msg' => "Datos no validos",
                'data' => $validator->errors()
            ], 404); 
        }

        $favorites = Recipe::with(['user', 'comments.user'])->whereIn('id', $request->favorites)->get();
        
        if(count($favorites) <= 0){
            return response()->json([
                'result' => false,
                'msg' => "No cuentas con favoritos",
                'data' => null
            ], 404);
        }
        return response()->json([
            'result' => true,
            'msg' => "Tus favoritos",
            'data' => $favorites
        ], 200);
    }

    public function userRecipes (Request $request) {
        $recipes = Recipe::with(['user', 'comments.user'])->where('user_id', $request->user()->id)->get();
        
        if ($recipes->count() <= 0) {
            return response()->json([
                'result' => false,
                'msg' => "Aún no hay recetas registradas.",
                'data' => null
            ], 404);
        }

        return response()->json([
            'result' => true,
            'msg' => "Recetas encontradas.",
            'data' => $recipes
        ], 200);
    }
}

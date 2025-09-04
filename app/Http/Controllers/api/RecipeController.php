<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Recipe;
use Illuminate\Http\Request;

class RecipeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $recipes = Recipe::with(['user', 'comments'])->get();
        if($recipes->count() <= 0)
        {
            return response()->json([
                'result' => false,
                'msg' => "Aún no hay recetas registradas.",
                'data' => null
            ]);
        }
        return response()->json([
            'result' => true,
            'msg' => "Recetas encontradas.",
            'data' => $recipes
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id)
    {
        $recipe = Recipe::with(['user', 'comments'])->find($id);
        if($recipe == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Receta no existente.",
                'data' => null
            ]);
        }
        return response()->json([
            'result' => true,
            'msg' => "Receta encontrada.",
            'data' => $recipe
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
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
            ]);
        }
        $recipe->delete();
        return response()->json([
            'result' => true,
            'msg' => "Se elimino la receta " . $recipe->title . ".",
            'data' => null
        ]);
    }
}

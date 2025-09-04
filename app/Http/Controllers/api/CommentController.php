<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CommentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $comments = Comment::with(['recipe', 'user'])->get();
        if($comments->count() <= 0)
        {
            return response()->json([
                'result' => false,
                'msg' => "No hay comentarios registrados",
                'data' => null
            ]);
        }
        return response()->json([
            'result' => true,
            'msg' => "Comentarios encontrados",
            'data' => $comments
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id)
    {
        Log::info($id);
        $comment = Comment::with('user')->find($id);
        if($comment == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Comentario no encontrado.",
                'data' => null
            ]);
        }
        return response()->json([
            'result' => true,
            'msg' => "Comentario encontrado.",
            'data' => $comment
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
        $comment = Comment::with('user')->find($id);
        if($comment == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Comentario no encontrado.",
                'data' => null
            ]);
        }
        $comment->delete();
        return response()->json([
            'result' => true,
            'msg' => "Comentario eliminado.",
            'data' => null
        ]);
    }
}

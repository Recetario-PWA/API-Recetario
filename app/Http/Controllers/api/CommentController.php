<?php

namespace App\Http\Controllers\api;

use App\Events\newComment;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Notifications\CommentNotification;
use App\Services\BeamsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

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
            ], 404);
        }
        return response()->json([
            'result' => true,
            'msg' => "Comentarios encontrados",
            'data' => $comments
        ], 200);
    }

    public function historyComments(Request $request)
    {
        $comments = Comment::with(['recipe', 'user'])->where('user_id', $request->user()->id)->get();
        if($comments->count() <= 0)
        {
            return response()->json([
                'result' => false,
                'msg' => "No tienes comentarios registrados",
                'data' => null
            ], 404);
        }
        return response()->json([
            'result' => true,
            'msg' => "Comentarios encontrados",
            'data' => $comments
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request,  BeamsService $beams)
    {
        $validator = Validator::make($request->all(), [
            'info' => "required|string|max:1000",
            'score' => 'required|integer|min:1|max:5',
            'recipe_id' => "required|integer|exists:recipes,id",
        ], [
            'info.required' => 'El contenido del comentario es obligatorio.',
            'info.string'   => 'El contenido debe ser texto válido.',
            'info.max'      => 'El contenido no puede superar los 1000 caracteres.',

            'score.required' => 'La calificación es obligatoria.',
            'score.integer'  => 'La calificación debe ser un número entero.',
            'score.between'  => 'La calificación debe estar entre 1 y 5.',

            'recipe_id.required' => 'Es obligatorio asociar el comentario a una receta.',
            'recipe_id.integer'  => 'El ID de la receta debe ser un número entero.',
            'recipe_id.exists'   => 'La receta seleccionada no existe en la base de datos.'

        ]);

        if ($validator->fails()) 
        {
            return response()->json([
                'result' => false,
                'msg' => "Errores de validación.",
                'data' => $validator->errors()
            ], 422);
        }
        $comment = Comment::create([
            'content' => $request->info,
            'score' => $request->score,
            'recipe_id' => $request->recipe_id,
            'user_id'     => $request->user()->id,
        ]);

        $recipeOwner = $comment->recipe->user;

        //ENVIAR NOTIFICACION A LA BD
        if ($request->user()->id !== $recipeOwner->id) {
            $recipeOwner->notify(new CommentNotification($comment));
        }

        //ENVIAR POR WEBSOCKET
        if ($request->user()->id !== $recipeOwner->id) {
            broadcast(new newComment($comment))->toOthers();
        }

        //PUSH NOTIFICATIONS
        if ($request->user()->id !== $recipeOwner->id) {
            $deepLink = rtrim(config('app.url'), '/') . "/recipe-detail/{$comment->recipe->id}?commentId={$comment->id}";
            
           /* Log::info('Enviando notificación Beams', [
                'from_user_id' => $request->user()->id,
                'to_user_id' => $recipeOwner->id,
                'recipe_id' => $comment->recipe->id,
                'comment_id' => $comment->id,
                'deep_link' => $deepLink
            ]); */
            
            try {
                $response = $beams->sendToUser(
                    (string) $recipeOwner->id,
                    "🍽️ Nuevo comentario en tu receta {$comment->recipe->title}",
                    "{$request->user()->user_name} comentó: {$comment->content}",
                    $deepLink
                );
                
              /*  Log::info('Beams notification sent successfully', [
                    'to_user_id' => $recipeOwner->id,
                    'beams_response' => $response
                ]); */
                
            } catch (\Exception $e) {
                Log::error('Error enviando notificación Beams', [
                    'to_user_id' => $recipeOwner->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        return response()->json([
            'result' => true,
            'msg' => "Se registro " . $comment->title ." de manera correcta.",
            'data' => $comment
        ], 200);
    }   

    /**
     * Display the specified resource.
     */
    public function show(int $id)
    {
        $comment = Comment::with('user')->find($id);
        if($comment == null)
        {
            return response()->json([
                'result' => false,
                'msg' => "Comentario no encontrado.",
                'data' => null
            ], 404);
        }
        return response()->json([
            'result' => true,
            'msg' => "Comentario encontrado.",
            'data' => $comment
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $comment = Comment::find($id);
        if($comment == null) {
            return response()->json([
                'result' => false,
                'msg' => "Comentario no existente.",
                'data' => null
            ], 404);
        }
        $validator = Validator::make($request->all(), [
            'info' => "sometimes|string|max:1000",
            'score' => 'required|integer|min:1|max:5',
            'recipe_id' => "sometimes|integer|exist:recipes,id",
        ], [
            'info.string'   => 'El contenido debe ser texto válido.',
            'info.max'      => 'El contenido no puede superar los 1000 caracteres.',

            'score.integer'  => 'La calificación debe ser un número entero.',
            'score.between'  => 'La calificación debe estar entre 1 y 5.',

            'recipe_id.integer'  => 'El ID de la receta debe ser un número entero.',
            'recipe_id.exists'   => 'La receta seleccionada no existe en la base de datos.'

        ]);
        if($validator->fails())
        {
            return response()->json([
                'result' => false,
                'msg' => "Errores de validación.",
                'data' => $validator->errors()
            ], 422);
        }
      $comment->update([
        'content'       => $request->info       ?? $comment->content,
        'score'      => $request->score      ?? $comment->score,
        'recipe_id'  => $request->recipe_id  ?? $comment->recipe_id,
        'user_id'    => $request->user()->id ?? $comment->user_id,
      ]);
      return response()->json([
           'result' => true,
           'msg' => "Se actualizo " . $comment->title ." de manera correcta.",
           'data' => $comment
       ], 200);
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
            ], 404);
        }
        $comment->delete();
        return response()->json([
            'result' => true,
            'msg' => "Comentario eliminado.",
            'data' => null
        ], 200);
    }
}

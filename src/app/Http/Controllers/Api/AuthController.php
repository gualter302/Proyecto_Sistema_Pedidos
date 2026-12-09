<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Autenticación de la API con tokens de Laravel Sanctum (Fase 7, RF-40).
 *
 * ¿Por qué tokens y no la sesión? Una app móvil o un sistema externo no maneja cookies
 * ni CSRF: inicia sesión UNA vez, recibe un token y lo manda en cada request con el
 * encabezado "Authorization: Bearer <token>". Sanctum guarda en la tabla
 * personal_access_tokens solo el HASH del token (si roban la base, no sirven).
 */
class AuthController extends Controller
{
    /** POST /api/login — devuelve el token. Solo usuarios de ESTE restaurante. */
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:100'],
        ]);

        // El global scope de User filtra por el restaurante del subdominio: un usuario
        // de la cevichería no puede pedir token en pizzeria.localhost.
        $user = User::where('email', $datos['email'])->first();

        if (! $user || ! Hash::check($datos['password'], $user->password) || ! $user->activo) {
            // Mismo mensaje para todo: no revelamos si el correo existe.
            throw ValidationException::withMessages(['email' => 'Las credenciales no son correctas.']);
        }

        $token = $user->createToken($datos['dispositivo'] ?? 'api');

        return response()->json([
            'token' => $token->plainTextToken,   // se muestra UNA sola vez
            'tipo' => 'Bearer',
            'usuario' => new UsuarioResource($user),
        ], 201);
    }

    /** GET /api/yo — quién es el dueño del token. */
    public function yo(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user());
    }

    /** POST /api/logout — revoca SOLO el token con el que se hizo este request. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }
}

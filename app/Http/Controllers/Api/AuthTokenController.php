<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        if (! Auth::guard('web')->validate([
            'email' => $validated['email'],
            'password' => $validated['password'],
        ])) {
            return response()->json([
                'message' => 'The provided credentials are invalid.',
                'errors' => ['email' => ['The provided credentials are invalid.']],
            ], JsonResponse::HTTP_UNAUTHORIZED);
        }

        $user = User::query()->where('email', $validated['email'])->firstOrFail();
        $token = $user->createToken($validated['name'] ?? 'VODA API')->plainTextToken;

        return response()->json([
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $token,
            ],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        abort_unless(
            $token instanceof PersonalAccessToken,
            JsonResponse::HTTP_UNPROCESSABLE_ENTITY,
            'Only bearer tokens can be revoked through this endpoint.',
        );

        $token->delete();

        return response()->json(['data' => ['message' => 'Token revoked.']]);
    }
}

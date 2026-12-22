<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\CurrentRestaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $login = trim($data['email']);
        $user = User::query()->where('email', $login)->orWhere('mobile', $login)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email or password is wrong.']);
        }
        if (! $user->canUseRestaurant()) {
            return response()->json(['message' => 'This login is not linked to an active restaurant.', 'code' => 'ACCOUNT_INACTIVE'], 403);
        }
        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken($data['device_name'] ?? 'app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => ApiPresenter::user($user),
            'restaurant' => ApiPresenter::restaurant($user->restaurant()->firstOrFail()),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['user' => ApiPresenter::user($user), 'restaurant' => ApiPresenter::restaurant(app(CurrentRestaurant::class)->get() ?? $user->restaurant()->firstOrFail())]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out.']);
    }
}

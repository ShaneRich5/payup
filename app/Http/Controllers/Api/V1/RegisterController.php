<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Features;

class RegisterController extends Controller
{
    /**
     * Create an account through the same action as the web sign-up, then
     * return a token so the app is signed in straight away.
     */
    public function store(Request $request, CreateNewUser $createNewUser): JsonResponse
    {
        abort_unless(Features::enabled(Features::registration()), 404);

        $request->validate([
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = $createNewUser->create($request->only(['name', 'email', 'password', 'password_confirmation', 'invite_code']));

        event(new Registered($user));

        return response()->json([
            'token' => $user->createToken($request->string('device_name')->toString())->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MeController extends Controller
{
    /**
     * The account the bearer token belongs to.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Delete the account after confirming the current password, as the web's
     * Settings › Delete account does. Bills, people, payment methods, requests
     * and preview links cascade with the user row, and its receipt photos go
     * with it (User::booted). Every device's token is revoked first, since
     * Sanctum's tokens are polymorphic and do not cascade.
     */
    public function destroy(ProfileDeleteRequest $request): Response
    {
        $user = $request->user();

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}

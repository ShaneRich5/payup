<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IssueApiToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthTokenController extends Controller
{
    /**
     * Exchange credentials (and a two-factor code, when the account has one)
     * for a bearer token.
     */
    public function store(IssueTokenRequest $request, IssueApiToken $issueApiToken): JsonResponse
    {
        $token = $issueApiToken->handle(
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            deviceName: $request->string('device_name')->toString(),
            code: $request->validated('code'),
            recoveryCode: $request->validated('recovery_code'),
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => new UserResource($token->accessToken->tokenable),
        ], 201);
    }

    /**
     * Revoke the token this request was made with. Other devices stay signed in.
     */
    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}

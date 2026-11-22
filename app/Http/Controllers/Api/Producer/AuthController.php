<?php

namespace App\Http\Controllers\Api\Producer;

use App\Http\Controllers\Controller;
use App\Models\Producer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Exchange producer credentials for a scoped Sanctum token.
     *
     * Every authentication failure deliberately returns the same response so
     * the endpoint cannot be used to enumerate producer accounts. The web
     * producer login is untouched and still ignores the status column.
     */
    public function login(Request $request)
    {
        $email = $request->input('email');
        $password = $request->input('password');

        $producer = is_string($email)
            ? Producer::where('email', $email)->first()
            : null;

        if (! $producer
            || ! is_string($password)
            || empty($producer->password)
            || ! Hash::check($password, $producer->password)
            || (int) $producer->status !== 1) {
            return $this->invalidCredentials();
        }

        $token = $producer->createToken('studio', ['producer:upload']);
        $expiryMinutes = (int) config('producer_api.token_expiry_minutes', 720);
        $token->accessToken->forceFill([
            'expires_at' => now()->addMinutes($expiryMinutes),
        ])->save();

        return response()->json([
            'status' => 200,
            'message' => __('api_msg.login_successfully'),
            'token_type' => 'Bearer',
            'token' => $token->plainTextToken,
            'expires_in' => $expiryMinutes,
            'producer' => [
                'id' => $producer->id,
                'name' => $producer->full_name ?: $producer->user_name,
                'email' => $producer->email,
            ],
        ]);
    }

    /**
     * Revoke the token used for this request.
     */
    public function logout(Request $request)
    {
        $accessToken = $request->user() ? $request->user()->currentAccessToken() : null;

        if ($accessToken) {
            $accessToken->delete();
        }

        return response()->json([
            'status' => 200,
            'message' => __('api_msg.logout_successfully'),
        ]);
    }

    private function invalidCredentials()
    {
        return response()->json([
            'status' => 401,
            'message' => __('label.error_login'),
        ], 401);
    }
}

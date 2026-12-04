<?php

namespace App\Http\Controllers\Api\Producer;

use App\Http\Controllers\Controller;
use App\Models\Producer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** Fixed bcrypt hash of "password"; used only to equalise failure timing. */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    /**
     * Exchange producer credentials for a scoped Sanctum token.
     *
     * Every authentication failure deliberately returns the same response and
     * performs the same single bcrypt verification (real or fixed dummy hash),
     * so the endpoint cannot be used to enumerate producer accounts by body
     * or by timing. The web producer login is untouched and still ignores the
     * status column.
     */
    public function login(Request $request)
    {
        $email = $request->input('email');
        $password = $request->input('password');

        $producer = is_string($email)
            ? Producer::where('email', $email)->first()
            : null;

        $hasRealHash = $producer !== null
            && is_string($producer->password)
            && $producer->password !== '';
        $hash = $hasRealHash ? $producer->password : self::DUMMY_HASH;
        $candidate = is_string($password) ? $password : '';

        // Exactly one bcrypt verification runs on every path: a known account
        // uses its stored hash, every failure class without one uses the fixed
        // dummy. This removes the timing oracle while bodies stay identical.
        $passwordMatches = Hash::check($candidate, $hash);

        if (
            ! $producer
            || ! is_string($password)
            || ! $hasRealHash
            || ! $passwordMatches
            || (int) $producer->status !== 1
        ) {
            return $this->invalidCredentials();
        }

        if ($request->has('from')) {
            $from = $request->input('from');
            if ($from === 'studio') {
                if (!in_array($producer->type, ['Producer', 'Director'], true)) {
                    return response()->json([
                        'status' => 403,
                        'message' => __('api_msg.not_cast_member'),
                    ], 403);
                }
            }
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
                // Producers are cast members; expose their cast type to clients.
                'type' => $producer->type,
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

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Common;
use App\Models\Device_Sync;
use App\Models\User;
use App\Models\UserOtp;
use App\Services\OtpGatewayService;
use App\Services\OtpService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/** Email/phone + password login with Telegram/WhatsApp OTP verification. */
final class MessagingAuthController extends Controller
{
    private Common $common;
    private OtpService $otp;
    private OtpGatewayService $gateway;

    public function __construct()
    {
        $this->common = new Common();
        $this->otp = new OtpService();
        $this->gateway = new OtpGatewayService();
    }

    /** Channels and default for the Flutter login screen. */
    public function config()
    {
        return response()->json([
            'status' => 200,
            'telegram_enabled' => in_array('telegram', $this->gateway->enabledChannels(), true),
            'whatsapp_enabled' => in_array('whatsapp', $this->gateway->enabledChannels(), true),
            'default_otp_channel' => $this->gateway->defaultChannel(),
        ]);
    }

    /** Verify email-or-phone + password, then dispatch an OTP. */
    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'login' => 'required|string',
                'password' => 'required|string|min:4',
                'otp_channel' => 'nullable|string|in:telegram,whatsapp',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $identifier = trim($request['login']);
            $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
            $query = User::query();
            if ($isEmail) {
                $query->where('email', $identifier);
            } else {
                $query->where('mobile_number', $identifier);
            }
            $user = $query->first();

            if (! $user || ! Hash::check($request['password'], (string) $user->password)) {
                return response()->json(['status' => 400, 'message' => __('api_msg.email_pass_worng')]);
            }
            if ((int) $user->status !== 1) {
                return response()->json(['status' => 400, 'message' => __('label.inactive')]);
            }

            if ($this->otp->tooManyAttempts($identifier)) {
                return response()->json(['status' => 429, 'message' => 'too_many_otp_attempts']);
            }

            $channel = $this->gateway->resolveChannel($request['otp_channel'] ?? null);
            $otp = $this->otp->begin($user, $identifier, $channel);

            // The code itself is never returned to the client.
            $result = $this->gateway->send($channel, $identifier, $this->plainCode($otp));
            if (! $result['ok']) {
                return response()->json(['status' => 400, 'message' => $result['error'] ?? 'otp_delivery_failed']);
            }
            $this->otp->hit($identifier);

            return response()->json([
                'status' => 200,
                'message' => 'otp_sent',
                'result' => [
                    'session' => $otp->session,
                    'channel' => $channel,
                    'masked_destination' => $this->mask($identifier),
                    'expires_in' => (int) config('otp.ttl_seconds', 300),
                ],
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    /** Resend a fresh code for an existing session. */
    public function resend(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'session' => 'required|string',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $otp = UserOtp::where('session', $request['session'])->first();
            if (! $otp) {
                return response()->json(['status' => 400, 'message' => 'invalid_session']);
            }
            if (! $this->otp->canResend($otp->session)) {
                return response()->json(['status' => 429, 'message' => 'otp_resend_cooldown']);
            }
            if ($this->otp->tooManyAttempts($otp->identifier)) {
                return response()->json(['status' => 429, 'message' => 'too_many_otp_attempts']);
            }

            $new = $this->otp->begin($otp->user, $otp->identifier, $otp->channel);
            $result = $this->gateway->send($new->channel, $new->identifier, $this->plainCode($new));
            if (! $result['ok']) {
                return response()->json(['status' => 400, 'message' => $result['error'] ?? 'otp_delivery_failed']);
            }
            $this->otp->hit($otp->identifier);

            return response()->json([
                'status' => 200,
                'message' => 'otp_sent',
                'result' => [
                    'session' => $new->session,
                    'channel' => $new->channel,
                    'masked_destination' => $this->mask($new->identifier),
                    'expires_in' => (int) config('otp.ttl_seconds', 300),
                ],
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    /** Verify the OTP and complete login with the app's device-sync behaviour. */
    public function verify(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'session' => 'required|string',
                'otp' => 'required|string',
                'device_name' => 'nullable|string',
                'device_type' => 'nullable|numeric',
                'device_token' => 'nullable|string',
                'device_id' => 'nullable|string',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $result = $this->otp->verify($request['session'], $request['otp']);
            if (! $result['ok']) {
                return response()->json(['status' => 400, 'message' => $result['reason']]);
            }

            /** @var UserOtp $otp */
            $otp = $result['otp'];
            $user = $otp->user;

            $deviceId = (string) ($request['device_id'] ?? '');
            if ($deviceId !== '') {
                Device_Sync::firstOrCreate([
                    'user_id' => $user->id,
                    'device_id' => $deviceId,
                ], [
                    'device_name' => $request['device_name'] ?? 'Unknown device',
                    'device_type' => (int) ($request['device_type'] ?? 0),
                    'device_token' => $request['device_token'] ?? '',
                    'kids_mode' => 0,
                    'status' => 1,
                ]);
            }

            $userArray = $user->toArray();
            $userArray['image'] = $user->image_type == 2
                ? $this->common->getAvatarImage($user->image, 'avatar')
                : $this->common->getImage('user', $user->image, 'profile', $user->storage_type);
            $userArray['is_buy'] = $this->common->is_any_package_buy($user->id);
            $userArray['device_id'] = $deviceId;
            $userArray['device_type'] = (int) ($request['device_type'] ?? 0);
            $userArray['device_token'] = $request['device_token'] ?? '';
            $userArray['access_token'] = $user->createToken('mobile-app')->plainTextToken;

            return response()->json([
                'status' => 200,
                'message' => __('api_msg.login_successfully'),
                'result' => [$userArray],
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    /** Used only to deliver the code; never exposed to clients. */
    private function plainCode(UserOtp $otp): string
    {
        // Re-derive is impossible from a hash, so the code is generated in
        // begin() and stored transiently in the model attribute below.
        return (string) $otp->getAttribute('plain_code');
    }

    private function mask(string $identifier): string
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false) {
            [$user, $domain] = explode('@', $identifier, 2);
            return substr($user, 0, 1).'***@'.$domain;
        }
        return substr($identifier, 0, 2).'****'.substr($identifier, -3);
    }
}

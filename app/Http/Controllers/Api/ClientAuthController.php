<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Common;
use App\Models\Device_Sync;
use App\Models\User;
use App\Models\UserOtp;
use App\Services\OtpGatewayService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** Client sign-up, password login and new-account OTP verification. */
final class ClientAuthController extends Controller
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

    /** Channels the Flutter login/signup screens should offer. */
    public function config()
    {
        return response()->json([
            'status' => 200,
            'telegram_enabled' => in_array('telegram', $this->gateway->enabledChannels(), true),
            'whatsapp_enabled' => in_array('whatsapp', $this->gateway->enabledChannels(), true),
            'email_enabled' => $this->gateway->emailEnabled(),
            'default_otp_channel' => $this->gateway->defaultChannel(),
        ]);
    }

    /** Create a client account and immediately dispatch a verification OTP. */
    public function signup(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'full_name' => 'required|string|min:2|max:100',
                'identifier' => 'required|string|max:191',
                'password' => 'required|string|min:4|confirmed',
                'otp_channel' => 'nullable|string|in:email,telegram,whatsapp',
                'device_name' => 'nullable|string|max:100',
                'device_type' => 'nullable|numeric',
                'device_token' => 'nullable|string|max:500',
                'device_id' => 'nullable|string|max:100',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'message' => $validator->errors()->first()]);
            }

            $identifier = trim($request['identifier']);
            $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
            if (! $isEmail && ! preg_match('/^\+?[0-9][0-9\s\-()]{6,}$/', $identifier)) {
                return response()->json(['status' => 400, 'message' => 'invalid_identifier']);
            }
            if ($isEmail) {
                $identifier = strtolower($identifier);
            } else {
                $identifier = preg_replace('/[\s\-()]/', '', $identifier);
            }

            if (! $isEmail && ($request['otp_channel'] ?? null) === 'email') {
                return response()->json(['status' => 400, 'message' => 'invalid_otp_channel']);
            }

            $column = $isEmail ? 'email' : 'mobile_number';
            if (User::where($column, $identifier)->exists()) {
                return response()->json(['status' => 400, 'message' => 'identifier_already_exists']);
            }

            $user = User::create([
                'user_name' => 'u'.bin2hex(random_bytes(6)),
                'full_name' => $request['full_name'],
                'email' => $isEmail ? $identifier : '',
                'mobile_number' => $isEmail ? '' : $identifier,
                'password' => Hash::make($request['password']),
                'storage_type' => Storage_Type(),
                'image_type' => 1,
                'image' => '',
                'type' => 4,
                'parent_control_status' => 0,
                'parent_control_password' => '',
                'reference_code' => '',
                'wallet_amount' => 0,
                'status' => 1,
                'verification_required' => 1,
            ]);
            $user->update(['reference_code' => $this->common->generateReferenceCode((int) $user->id)]);
            $this->syncDevice($user, $request);

            $channel = $isEmail ? 'email' : $this->gateway->resolveChannel($request['otp_channel'] ?? null);
            $dispatched = $this->dispatchOtp($user, $identifier, $channel);
            if (isset($dispatched['error'])) {
                UserOtp::where('user_id', $user->id)->delete();
                Device_Sync::where('user_id', $user->id)->where('device_id', (string) ($request['device_id'] ?? ''))->delete();
                $user->delete();
                return response()->json([
                    'status' => 400,
                    'message' => $dispatched['error'],
                ]);
            }

            return response()->json([
                'status' => 200,
                'flow' => 'otp',
                'message' => 'account_created',
                'result' => $dispatched,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Client auth error', ['message' => $e->getMessage()]);
            return response()->json(['status' => 400, 'message' => 'internal_error']);
        }
    }

    /** Existing verified accounts sign in directly; new accounts get an OTP. */
    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'login' => 'required|string|max:191',
                'password' => 'required|string|min:4',
                'otp_channel' => 'nullable|string|in:email,telegram,whatsapp',
                'device_name' => 'nullable|string|max:100',
                'device_type' => 'nullable|numeric',
                'device_token' => 'nullable|string|max:500',
                'device_id' => 'nullable|string|max:100',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'message' => $validator->errors()->first()]);
            }

            $identifier = trim($request['login']);
            $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
            if ($isEmail) {
                $identifier = strtolower($identifier);
            } elseif (($request['otp_channel'] ?? null) === 'email') {
                return response()->json(['status' => 400, 'message' => 'invalid_otp_channel']);
            }
            $user = User::where($isEmail ? 'email' : 'mobile_number', $identifier)->first();
            if (! $user || ! Hash::check($request['password'], (string) $user->password)) {
                return response()->json(['status' => 400, 'message' => 'invalid_credentials']);
            }
            if ((int) $user->status !== 1) {
                return response()->json(['status' => 400, 'message' => 'account_inactive']);
            }

            if ((int) $user->verification_required === 0) {
                $this->syncDevice($user, $request);
                return response()->json([
                    'status' => 200,
                    'flow' => 'direct',
                    'message' => __('api_msg.login_successfully'),
                    'result' => [$this->userArray($user, $request)],
                ]);
            }

            if ($this->otp->tooManyAttempts($identifier)) {
                return response()->json(['status' => 429, 'message' => 'too_many_otp_attempts']);
            }

            $channel = $isEmail
                ? 'email'
                : $this->gateway->resolveChannel($request['otp_channel'] ?? null);
            $dispatched = $this->dispatchOtp($user, $identifier, $channel);
            if (! isset($dispatched['session'])) {
                return response()->json(['status' => 400, 'message' => $dispatched['error'] ?? 'otp_delivery_failed']);
            }

            return response()->json([
                'status' => 200,
                'flow' => 'otp',
                'message' => 'otp_sent',
                'result' => $dispatched,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Client auth error', ['message' => $e->getMessage()]);
            return response()->json(['status' => 400, 'message' => 'internal_error']);
        }
    }

    /** Resend after the cooldown; rotates the session. */
    public function resend(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), ['session' => 'required|string']);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'message' => $validator->errors()->first()]);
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

            $dispatched = $this->dispatchOtp($otp->user, $otp->identifier, $otp->channel);
            if (! isset($dispatched['session'])) {
                return response()->json(['status' => 400, 'message' => $dispatched['error'] ?? 'otp_delivery_failed']);
            }

            return response()->json(['status' => 200, 'message' => 'otp_sent', 'result' => $dispatched]);
        } catch (\Throwable $e) {
            Log::warning('Client auth error', ['message' => $e->getMessage()]);
            return response()->json(['status' => 400, 'message' => 'internal_error']);
        }
    }

    /** Verify the code, activate the account and return the user + token. */
    public function verify(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'session' => 'required|string',
                'otp' => 'required|string',
                'device_name' => 'nullable|string|max:100',
                'device_type' => 'nullable|numeric',
                'device_token' => 'nullable|string|max:500',
                'device_id' => 'nullable|string|max:100',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'message' => $validator->errors()->first()]);
            }

            $result = $this->otp->verify($request['session'], $request['otp']);
            if (! $result['ok']) {
                return response()->json(['status' => 400, 'message' => $result['reason']]);
            }

            /** @var UserOtp $otp */
            $otp = $result['otp'];
            $user = $otp->user;
            $user->forceFill(['verification_required' => 0])->save();
            $this->syncDevice($user, $request);

            return response()->json([
                'status' => 200,
                'message' => __('api_msg.login_successfully'),
                'result' => [$this->userArray($user, $request)],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Client auth error', ['message' => $e->getMessage()]);
            return response()->json(['status' => 400, 'message' => 'internal_error']);
        }
    }

    /** @return array<string,mixed> */
    private function dispatchOtp(User $user, string $identifier, string $channel): array
    {
        $otp = $this->otp->begin($user, $identifier, $channel);
        $sent = $this->gateway->send($channel, $identifier, (string) $otp->getAttribute('plain_code'));
        if (! $sent['ok']) {
            return ['error' => $sent['error'] ?? 'otp_delivery_failed'];
        }
        $this->otp->hit($identifier);

        return [
            'flow' => 'otp',
            'session' => $otp->session,
            'channel' => $channel,
            'masked_destination' => $this->mask($identifier),
            'expires_in' => (int) config('otp.ttl_seconds', 300),
        ];
    }

    private function syncDevice(User $user, Request $request): void
    {
        $deviceId = (string) ($request['device_id'] ?? '');
        if ($deviceId === '') {
            return;
        }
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

    /** @return array<string,mixed> */
    private function userArray(User $user, Request $request): array
    {
        $data = $user->toArray();
        $data['image'] = (int) $user->image_type === 2
            ? $this->common->getAvatarImage($user->image, 'avatar')
            : $this->common->getImage('user', $user->image, 'profile', $user->storage_type);
        $data['is_buy'] = $this->common->is_any_package_buy((int) $user->id);
        $data['device_id'] = (string) ($request['device_id'] ?? '');
        $data['device_type'] = (int) ($request['device_type'] ?? 0);
        $data['device_token'] = (string) ($request['device_token'] ?? '');
        $data['access_token'] = $user->createToken('mobile-app')->plainTextToken;

        return $data;
    }

    private function mask(string $identifier): string
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false) {
            [$name, $domain] = explode('@', $identifier, 2);
            return substr($name, 0, 1).'***@'.$domain;
        }

        return substr($identifier, 0, 2).'****'.substr($identifier, -3);
    }
}

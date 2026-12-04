<?php

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

use App\Http\Controllers\Api\DeviceSecurityController;
use App\Http\Controllers\Api\ClientAuthController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\MessagingAuthController;
use App\Http\Controllers\Api\Producer\AuthController;
use App\Http\Controllers\Api\Producer\LookupController;
use App\Http\Controllers\Api\Producer\VideoController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::group(['middleware' => ['api.baseurl', 'apipurchasecode']], function () {
    Route::group(['middleware' => 'apiauthtoken'], function () {

        // ---------------- UsersController ----------------
        Route::post('register', [UserController::class, 'register']);
        Route::post('login', [UserController::class, 'login']);
        Route::post('get_profile', [UserController::class, 'get_profile']);
        Route::post('update_profile', [UserController::class, 'update_profile']);
        Route::post('get_tv_login_code', [UserController::class, 'get_tv_login_code']);
        Route::post('tv_login', [UserController::class, 'tv_login']);
        Route::post('check_tv_login', [UserController::class, 'check_tv_login']);
        Route::post('parent_control_check_password', [UserController::class, 'parent_control_check_password']);
        Route::post('get_device_sync_list', [UserController::class, 'get_device_sync_list']);
        Route::post('logout_device_sync', [UserController::class, 'logout_device_sync']);
        Route::post('add_remove_device_watching', [UserController::class, 'add_remove_device_watching']);

        // ---------------- HomeController ----------------
        Route::post('general_setting', [HomeController::class, 'general_setting']);
        Route::post('get_payment_option', [HomeController::class, 'get_payment_option']);
        Route::post('get_social_link', [HomeController::class, 'get_social_link']);
        Route::post('get_onboarding_screen', [HomeController::class, 'get_onboarding_screen']);
        Route::post('get_package', [HomeController::class, 'get_package']);
        Route::post('get_avatar', [HomeController::class, 'get_avatar']);
        Route::post('get_category', [HomeController::class, 'get_category']);
        Route::post('get_language', [HomeController::class, 'get_language']);
        Route::post('get_channel', [HomeController::class, 'get_channel']);
        Route::post('get_type', [HomeController::class, 'get_type']);
        Route::post('get_pages', [HomeController::class, 'get_pages']);
        Route::post('add_transaction', [HomeController::class, 'add_transaction']);
        Route::post('update_transaction_status', [HomeController::class, 'update_transaction_status']);
        Route::post('get_transaction_list', [HomeController::class, 'get_transaction_list']);
        Route::post('add_rent_transaction', [HomeController::class, 'add_rent_transaction']);
        Route::post('get_coupon_list', [HomeController::class, 'get_coupon_list']);
        Route::post('apply_coupon', [HomeController::class, 'apply_coupon']);
        Route::post('user_rent_content_list', [HomeController::class, 'user_rent_content_list']);
        Route::post('rent_content_list', [HomeController::class, 'rent_content_list']);
        Route::post('get_banner', [HomeController::class, 'get_banner']);
        Route::post('section_list', [HomeController::class, 'section_list']);
        Route::post('section_detail', [HomeController::class, 'section_detail']);
        Route::post('content_detail', [HomeController::class, 'content_detail']);
        Route::post('get_releted_content', [HomeController::class, 'get_releted_content']);
        Route::post('cast_detail', [HomeController::class, 'cast_detail']);
        Route::post('content_by_category', [HomeController::class, 'content_by_category']);
        Route::post('content_by_language', [HomeController::class, 'content_by_language']);
        Route::post('content_by_cast', [HomeController::class, 'content_by_cast']);
        Route::post('content_by_channel', [HomeController::class, 'content_by_channel']);
        Route::post('add_continue_watching', [HomeController::class, 'add_continue_watching']);
        Route::post('remove_continue_watching', [HomeController::class, 'remove_continue_watching']);
        Route::post('add_remove_like', [HomeController::class, 'add_remove_like']);
        Route::post('add_remove_bookmark', [HomeController::class, 'add_remove_bookmark']);
        Route::post('add_video_view', [HomeController::class, 'add_video_view']);
        Route::post('get_bookmark_video', [HomeController::class, 'get_bookmark_video']);
        Route::post('add_comment', [HomeController::class, 'add_comment']);
        Route::post('edit_comment', [HomeController::class, 'edit_comment']);
        Route::post('delete_comment', [HomeController::class, 'delete_comment']);
        Route::post('get_comment', [HomeController::class, 'get_comment']);
        Route::post('get_replay_comment', [HomeController::class, 'get_replay_comment']);
        Route::post('get_video_by_season_id', [HomeController::class, 'get_video_by_season_id']);
        Route::post('search_content', [HomeController::class, 'search_content']);
        Route::post('get_continue_watching', [HomeController::class, 'get_continue_watching']);
        Route::post('add_remove_kids_mode', [HomeController::class, 'add_remove_kids_mode']);
        Route::post('create_razorpay_order', [HomeController::class, 'create_razorpay_order']);
        Route::post('get_shorts_list', [HomeController::class, 'get_shorts_list']);
        Route::post('get_shorts_episode', [HomeController::class, 'get_shorts_episode']);
        Route::post('get_notification', [HomeController::class, 'get_notification']);
        Route::post('read_notification', [HomeController::class, 'read_notification']);
        Route::post('get_refer_earn_history', [HomeController::class, 'getReferEarnHistory']);
        Route::post('add_wallet_amount', [HomeController::class, 'add_wallet_amount']);
        Route::post('get_wallet_transaction', [HomeController::class, 'get_wallet_transaction']);
        Route::post('get_vdocipher_otp', [HomeController::class, 'get_vdocipher_otp']);
        Route::post('add_review',  [HomeController::class, 'add_review']);
        Route::post('get_reviews', [HomeController::class, 'get_reviews']);

        // Coupon System — v2.1
        Route::post('validate_coupon', [HomeController::class, 'validate_coupon']);
    });

    // Public type sections for platform home grid (no auth required)
    Route::post('type/sections', [HomeController::class, 'typeSections']);
    // Admin-configured home sections for the branded Mobile & TV screens
    Route::post('home/sections', [HomeController::class, 'homeSections']);
});

// ---------------- Client sign-up / new-account verification ----------------
Route::middleware(['api.baseurl', 'apipurchasecode', 'apiauthtoken'])->group(function () {
    // IPFS configuration for Mobile / Studio discovery.
    Route::get('ipfs/config', [HomeController::class, 'ipfsConfig'])->name('api.ipfs.config');
    Route::get('client/config', [ClientAuthController::class, 'config'])->name('api.client.config');
    Route::post('client/signup', [ClientAuthController::class, 'signup'])
        ->name('api.client.signup');
    Route::post('client/login', [ClientAuthController::class, 'login'])
        ->name('api.client.login');
    Route::post('client/resend', [ClientAuthController::class, 'resend'])
        ->name('api.client.resend');
    Route::post('client/verify', [ClientAuthController::class, 'verify'])
        ->middleware('throttle:'.((int) config('otp.max_attempts', 5) * 3))
        ->name('api.client.verify');
});

// ---------------- Messaging OTP authentication ----------------
Route::middleware(['api.baseurl', 'apipurchasecode', 'apiauthtoken'])->group(function () {
    Route::get('messaging/config', [MessagingAuthController::class, 'config'])->name('api.messaging.config');
    Route::post('messaging/login', [MessagingAuthController::class, 'login'])
        ->middleware('throttle:'.(int) config('otp.rate_limit', 5))
        ->name('api.messaging.login');
    Route::post('messaging/resend', [MessagingAuthController::class, 'resend'])
        ->middleware('throttle:'.(int) config('otp.rate_limit', 5))
        ->name('api.messaging.resend');
    Route::post('messaging/verify', [MessagingAuthController::class, 'verify'])->name('api.messaging.verify');
});

// ---------------- Device identity & pairing (v2) ----------------
// TV bootstrap/polling: public but rate-limited; proof of possession is the
// random challenge, never the short code alone.
Route::post('v2/pairing/challenge', [DeviceSecurityController::class, 'createPairingChallenge'])
    ->middleware(['api.baseurl', 'apipurchasecode', 'apiauthtoken', 'throttle:pairing'])
    ->name('api.v2.pairing.challenge');
Route::post('v2/pairing/status', [DeviceSecurityController::class, 'pairingStatus'])
    ->middleware(['api.baseurl', 'apipurchasecode', 'apiauthtoken', 'throttle:pairing'])
    ->name('api.v2.pairing.status');

// Authenticated mobile approval and device management.
Route::middleware(['api.baseurl', 'apipurchasecode', 'apiauthtoken', 'auth:sanctum'])->group(function () {
    Route::get('v2/pairing/describe', [DeviceSecurityController::class, 'pairingDescribe'])->name('api.v2.pairing.describe');
    Route::post('v2/pairing/lookup', [DeviceSecurityController::class, 'pairingLookup'])->name('api.v2.pairing.lookup');
    Route::post('v2/pairing/approve-code', [DeviceSecurityController::class, 'approveByCode'])->name('api.v2.pairing.approve-code');
    Route::post('v2/pairing/approve', [DeviceSecurityController::class, 'approvePairing'])->name('api.v2.pairing.approve');
    Route::post('v2/pairing/reject', [DeviceSecurityController::class, 'rejectPairing'])->name('api.v2.pairing.reject');
    Route::post('v2/device/register', [DeviceSecurityController::class, 'register'])->name('api.v2.device.register');
    Route::get('v2/device/list', [DeviceSecurityController::class, 'list'])->name('api.v2.device.list');
    Route::post('v2/device/revoke', [DeviceSecurityController::class, 'revoke'])->name('api.v2.device.revoke');
    Route::post('v2/device/logout-all', [DeviceSecurityController::class, 'logoutAll'])->name('api.v2.device.logout-all');

    Route::middleware('device.token')->group(function () {
        Route::post('v2/device/rotate-key', [DeviceSecurityController::class, 'rotateKey'])->name('api.v2.device.rotate-key');
    });
});

// ---------------- Producer upload API ----------------
// Deliberately outside the legacy api.baseurl / apipurchasecode / apiauthtoken
// group above: these routes authenticate with a scoped Sanctum token.
Route::post('producer/login', [AuthController::class, 'login'])
    ->middleware('throttle:producer-login')
    ->name('producer.api.login');

Route::middleware(['auth:sanctum', 'producer.active', 'ability:producer:upload'])->group(function () {
    Route::post('producer/logout', [AuthController::class, 'logout'])->name('producer.api.logout');

    Route::get('producer/types', [LookupController::class, 'types'])->name('producer.api.types');
    Route::get('producer/channels', [LookupController::class, 'channels'])->name('producer.api.channels');
    Route::get('producer/categories', [LookupController::class, 'categories'])->name('producer.api.categories');
    Route::get('producer/languages', [LookupController::class, 'languages'])->name('producer.api.languages');
    Route::get('producer/casts', [LookupController::class, 'casts'])->name('producer.api.casts');
});

// Create is throttled separately (20/hour per producer id) so the read-only
// lookups above are not rate limited by studio form refreshes.
Route::middleware([
    'auth:sanctum',
    'ability:producer:upload',
    'producer.active',
    'throttle:producer-video-create',
])->group(function () {
    Route::post('producer/videos', [VideoController::class, 'store'])->name('producer.api.videos.store');
});

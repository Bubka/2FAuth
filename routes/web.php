<?php

use App\Http\Controllers\Auth\EmailChangeController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PersonalAccessTokenController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\Auth\SsoConversionController;
use App\Http\Controllers\Auth\UserController;
use App\Http\Controllers\Auth\WebAuthnDeviceLostController;
use App\Http\Controllers\Auth\WebAuthnLoginController;
use App\Http\Controllers\Auth\WebAuthnManageController;
use App\Http\Controllers\Auth\WebAuthnRecoveryCancelController;
use App\Http\Controllers\Auth\WebAuthnRecoveryCodeController;
use App\Http\Controllers\Auth\WebAuthnRecoveryCodeLoginController;
use App\Http\Controllers\Auth\WebAuthnRecoveryController;
use App\Http\Controllers\Auth\WebAuthnRecoveryRequestController;
use App\Http\Controllers\Auth\WebAuthnRegisterController;
use App\Http\Controllers\SinglePageController;
use App\Http\Controllers\SystemController;
use App\Http\Middleware\AddContentSecurityPolicyHeaders;
use App\Http\Middleware\CustomCreateFreshApiToken;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\SetLanguage;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

/**
 * Routes that only work for unauthenticated user (otherwise, the user is logged out)
 */
Route::group(['middleware' => ['rejectIfDemoMode', 'rejectIfSsoOnly', 'forceLogout']], function () {
    Route::post('user', [RegisterController::class, 'register'])->name('user.register');
});

Route::middleware(['rejectIfDemoMode', 'rejectIfSsoOnlyAndNotForAdmin', 'forceLogout'])->group(function () {
    Route::post('user/password/reset', [ResetPasswordController::class, 'reset'])->name('password.reset')->middleware('throttle:10,1');
    Route::post('webauthn/login/options', [WebAuthnLoginController::class, 'options'])->name('webauthn.login.options');

    Route::middleware(['throttle:10,1'])->group(function () {
        Route::post('user/password/lost', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('user.password.lost');
        Route::post('webauthn/lost', [WebAuthnDeviceLostController::class, 'sendRecoveryEmail'])->name('webauthn.lost');
        Route::post('webauthn/recover', [WebAuthnRecoveryController::class, 'recover'])->name('webauthn.recover');
    });
});

/**
 * Route letting the owner of an account cancel a recovery requested by email, from the link received in the mailbox.
 * It doesn't log the user out: the owner may well be signed in.
 */
Route::middleware(['rejectIfDemoMode', 'throttle:10,1'])->group(function () {
    Route::post('webauthn/recover/cancel', [WebAuthnRecoveryCancelController::class, 'cancel'])->name('webauthn.recover.cancel');
});

/**
 * Route turning an SSO account into a local one using a link issued by an administrator.
 * It must stay available whether SSO is enabled, restricted to SSO only or disabled.
 */
Route::group(['middleware' => ['rejectIfDemoMode', 'throttle:10,1', 'forceLogout', 'setLanguage']], function () {
    Route::post('user/sso/convert', [SsoConversionController::class, 'convert'])->name('user.sso.convert');
});

/**
 * Routes used by the email verification process
 */
Route::get('user/verify', [SinglePageController::class, 'index'])->middleware('auth')->name('verification.notice');
Route::post('user/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed:relative', 'throttle:6,1'])->name('verification.verify');
Route::post('user/email/verify/{id}/{hash}/resend', [EmailVerificationController::class, 'resend'])->middleware(['rejectIfDemoMode', 'throttle:6,1'])->whereNumber('id')->name('verification.resend');
Route::post('user/email/verification-notification', [EmailVerificationController::class, 'send'])->middleware(['behind-auth', 'rejectIfDemoMode', 'throttle:6,1'])->name('verification.send');

/**
 * Routes that only work for unauthenticated user (otherwise, the user is logged out)
 * that can be requested max 10 times per minute by the same IP
 */
Route::middleware(['forceLogout', 'throttle:10,1'])->group(function () {
    Route::post('user/login', [LoginController::class, 'login'])->name('user.login')->middleware('rejectIfSsoOnlyAndNotForAdmin');
    Route::post('webauthn/login', [WebAuthnLoginController::class, 'login'])->name('webauthn.login')->middleware('rejectIfSsoOnlyAndNotForAdmin');
    Route::post('webauthn/login/recovery-code', [WebAuthnRecoveryCodeLoginController::class, 'login'])->name('webauthn.login.recoveryCode')->middleware('rejectIfSsoOnlyAndNotForAdmin');

    Route::get('/socialite/redirect/{driver}', [SocialiteController::class, 'redirect'])->name('socialite.redirect')->middleware('rejectIfSsoDisabled');
    Route::get('/socialite/callback/{driver}', [SocialiteController::class, 'callback'])->name('socialite.callback')->middleware('rejectIfSsoDisabled');
});

/**
 * Routes protected by an authentication guard but rejected when the reverse-proxy
 * guard is enabled
 */
Route::middleware(['behind-auth', 'rejectIfReverseProxy'])->group(function () {
    Route::put('user', [UserController::class, 'update'])->middleware('throttle:10,1')->name('user.update');
    Route::get('user/logout', [LoginController::class, 'logout'])->name('user.logout');
    
    Route::middleware(['rejectIfDemoMode'])->group(function () {
        Route::post('user/email-change/confirm', [EmailChangeController::class, 'confirm'])->middleware('throttle:6,1')->name('user.email.confirm');
        Route::post('user/email-change/resend', [EmailChangeController::class, 'resend'])->middleware('throttle:6,1')->name('user.email.resend');
        Route::delete('user/email-change', [EmailChangeController::class, 'destroy'])->name('user.email.cancel');
        Route::patch('user/password', [PasswordController::class, 'update'])->name('user.password.update');
        Route::delete('user', [UserController::class, 'delete'])->name('user.delete');
    });

    Route::middleware(['verified'])->group(function () {
        // Following routes are also forbidden to regular users when "SSO only" is enabled, but using Authorization gates
        Route::get('oauth/personal-access-tokens', [PersonalAccessTokenController::class, 'forUser'])->name('passport.personal.tokens.index');

        Route::middleware(['password.confirm', 'throttle:25,1'])->group(function () {
            Route::post('oauth/personal-access-tokens', [PersonalAccessTokenController::class, 'store'])->name('passport.personal.tokens.store');
            Route::delete('oauth/personal-access-tokens/{token_id}', [PersonalAccessTokenController::class, 'destroy'])->name('passport.personal.tokens.destroy');
            Route::post('webauthn/register/options', [WebAuthnRegisterController::class, 'options'])->name('webauthn.register.options');
            Route::post('webauthn/register', [WebAuthnRegisterController::class, 'register'])->name('webauthn.register');
            Route::delete('webauthn/credentials/{credential}', [WebAuthnManageController::class, 'delete'])->name('webauthn.credentials.delete');
            Route::post('webauthn/recovery-codes', [WebAuthnRecoveryCodeController::class, 'store'])->name('webauthn.recoveryCodes.store');
            Route::delete('webauthn/recovery-codes', [WebAuthnRecoveryCodeController::class, 'destroy'])->name('webauthn.recoveryCodes.destroy');
        });
        Route::delete('webauthn/recovery-request', [WebAuthnRecoveryRequestController::class, 'destroy'])->name('webauthn.recoveryRequest.destroy');
        Route::get('webauthn', [WebAuthnManageController::class, 'status'])->name('webauthn.status');
        Route::get('webauthn/credentials', [WebAuthnManageController::class, 'index'])->name('webauthn.credentials.index');
        Route::patch('webauthn/credentials/{credential}/name', [WebAuthnManageController::class, 'rename'])->name('webauthn.credentials.rename');
    });
});

Route::get('/confirm-password', [PasswordController::class, 'confirmationStatus'])->middleware(['auth', 'throttle:60,1']);
Route::post('/confirm-password', [PasswordController::class, 'confirm'])->middleware(['auth', 'throttle:15,1']);

/**
 * Routes protected by an authentication guard and restricted to administrators
 */
Route::group(['middleware' => ['behind-auth', 'admin']], function () {
    Route::get('system/infos', [SystemController::class, 'infos'])->name('system.infos');
    Route::post('system/test-email', [SystemController::class, 'testEmail'])->name('system.testEmail');
    Route::get('system/latestRelease', [SystemController::class, 'latestRelease'])->name('system.latestRelease');
    Route::get('system/optimize', [SystemController::class, 'optimize'])->name('system.optimize');
    Route::get('system/clear-cache', [SystemController::class, 'clear'])->name('system.clear');
});

Route::get('refresh-csrf', function () {
    return csrf_token();
});

Route::get('/manifest.json', function () {
    $base = request()->getBaseUrl();

    return response()->json([
        'short_name'  => config('app.name'),
        'name'        => config('app.name'),
        'start_url'   => url('/'),
        'scope'       => '/',
        'display'     => 'standalone',
        'theme_color' => '#242424',
        'icons'       => [[
            'src'   => 'favicon_lg.png',
            'type'  => 'image/png',
            'sizes' => '180x180',
        ]],
        'shortcuts' => [
            [
                'name'        => 'New 2FA',
                'url'         => '/start',
                'description' => 'Add a new 2FA account by flashing a QR code or filling out a form',
            ],
            [
                'name'        => 'Import 2FAs',
                'url'         => '/account/import',
                'description' => 'Import 2FA accounts previously exported from another 2FA app',
            ],
            [
                'name'        => 'Settings',
                'url'         => '/settings/options',
                'description' => 'Manage your 2FAuth user settings',
            ],
        ],
    ]);
});

Route::withoutMiddleware([
    StartSession::class,
    PreventRequestForgery::class,
    SubstituteBindings::class,
    SetLanguage::class,
    CustomCreateFreshApiToken::class,
])->get('/up', function (Request $request) {
    // Event::dispatch(new DiagnosingHealth);
    return view('health', [
        'isSecure' => $request->isSecure(),
    ]);
});

// Route::get('/notification', function () {
//     $user = User::find(1);
//     return (new SignedInWithNewDeviceNotification(AuthLog::find(9)))
//         ->toMail($user);
// });

/**
 * Route for the main landing view
 */
Route::get('/{any}', [SinglePageController::class, 'index'])->where('any', '.*')->name('landing')->middleware(AddContentSecurityPolicyHeaders::class);

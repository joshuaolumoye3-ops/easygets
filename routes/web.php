<?php

use App\Http\Controllers\AirtimeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BettingController;
use App\Http\Controllers\CableController;
use App\Http\Controllers\JambPinController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\ElectricityController;
use App\Http\Controllers\GiftcardController;
use App\Http\Controllers\GiftcardWebhookController;
use App\Http\Controllers\MonnifyWebhookController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminEsimController;
use App\Http\Controllers\AdminGiftcardController;
use App\Http\Controllers\AdminServiceController;
use App\Http\Controllers\EsimController;
use App\Http\Controllers\FlutterwaveWebhookController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\SocialBoostController;
use App\Http\Controllers\VirtualAccountController;
use App\Http\Controllers\AdminDashboard;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\Payments\KorapayCheckoutController;
use App\Http\Controllers\Payments\KorapayWebhookController;
use App\Http\Controllers\Payments\DedicatedAccountController;
use App\Http\Controllers\Payments\FlutterwaveEventController;

use App\Http\Controllers\MarketingController;
use App\Http\Controllers\SmsBusRentController;
use App\Http\Controllers\AdminSmsBusRentController;
use App\Http\Controllers\GramlsocialLogController;
use App\Http\Controllers\AdminGramlsocialController;

Route::get('/', [MarketingController::class, 'home'])->name('marketing.home');
Route::get('/services', [MarketingController::class, 'services'])->name('marketing.services');
Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
Route::post('/contact', [MarketingController::class, 'submitContact'])->middleware('throttle:5,10')->name('marketing.contact.submit');
Route::get('/terms', [MarketingController::class, 'terms'])->name('marketing.terms');
Route::get('/privacy', [MarketingController::class, 'privacy'])->name('marketing.privacy');
Route::get('/refund', [MarketingController::class, 'refund'])->name('marketing.refund');

Route::prefix('app')->group(function () {

// OTP (5sim) endpoints for web (monolith)
    Route::prefix('otp')->group(function () {
            Route::get('/check/{order_id}', [OtpController::class, 'check'])
                ->name('otp.check')
                ->withoutMiddleware([
                    \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
                    \Illuminate\Auth\Middleware\Authenticate::class,
                    \Illuminate\Session\Middleware\AuthenticateSession::class
                ]);
            Route::post('/cancel/{order_id}', [OtpController::class, 'cancel'])
                ->name('otp.cancel')
                ->withoutMiddleware([
                    \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
                    \Illuminate\Auth\Middleware\Authenticate::class,
                    \Illuminate\Session\Middleware\AuthenticateSession::class
                ]);
            Route::post('/rebuy/{product}/{number}', [OtpController::class, 'rebuy'])->name('otp.rebuy');
                });
Route::middleware('guest')->group(function () {

    Route::get('/', function () {
        return view('auth.login');
    });

    Route::get('/check-referral', [\App\Http\Controllers\Auth\RegisterController::class, 'checkReferralCode'])
    ->name('referral.check');
 
    // Optional: pre-fill referral code from URL ?ref=username
    Route::get('/signup', [\App\Http\Controllers\Auth\RegisterController::class, 'showRegisterForm'])
        ->name('signup.form')
        ->middleware('guest');

    Route::post('/register', [RegisterController::class, 'register'])->name('register.submit');

    Route::post('/verify-otp', [RegisterController::class, 'verifyOtp'])->name('otp.verify');

    // Forgot Password Flow
    Route::get('/forgot-password', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendOtp'])->name('password.email');
    Route::get('/forgot-password/verify', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'showOtpForm'])->name('password.otp');
    Route::post('/forgot-password/verify', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'verifyOtp'])->name('password.otp.verify');
    Route::get('/forgot-password/reset', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/forgot-password/reset', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'resetPassword'])->name('password.update');

    Route::get('/onboarding/email-otp/{user}', [RegisterController::class, 'showOtpForm'])
        ->name('onboarding.emailOtp');

    // Email verification routes (for login flow)
    Route::get('/verify-email/{user}', [LoginController::class, 'showVerifyEmailForm'])->name('verify.email.form');
    Route::post('/verify-email-submit', [LoginController::class, 'verifyEmailFromLogin'])->name('verify.email.submit');
    Route::post('/verify-email-resend', [LoginController::class, 'resendVerificationOtp'])->name('verify.email.resend');

    Route::get('/emailverification', function () {
        return view('onboarding.emailOtp');
    });


    Route::get('/signin', [LoginController::class, 'showLoginForm'])->name('login');

    Route::post('/login', [LoginController::class, 'login'])->name('login.submit');

});
// end of auth routes#



// Route::post('/webhook/monnify', [MonnifyWebhookController::class, 'handle'])
//     ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

// Route::post('/flutterwave/webhook', [FlutterwaveWebhookController::class, 'handle'])
//     ->name('flutterwave.webhook');

Route::post('/webhook/korapay', [KorapayWebhookController::class, 'handle'])
    ->name('korapay.webhook')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

Route::post('/webhook/flutterwave', [FlutterwaveEventController::class, 'handle'])
    ->middleware('throttle:240,1')
    ->name('flutterwave.webhook')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

Route::post('/webhook/prestmit', [GiftcardWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('prestmit.webhook')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);


Route::middleware('auth')->group(function () {
//     Route::post('/virtual-account/create', [VirtualAccountController::class, 'createAccount'])
//         ->name('virtual-account.create');

    // Route::get('/flutterwave/callback', [VirtualAccountController::class, 'handleCallback'])
    //     ->name('flutterwave.callback');

    // Route::post('/clear-virtual-account-session', [VirtualAccountController::class, 'clearSession'])
        // ->name('virtual-account.clear-session');

    Route::post('/partner/withdraw', [\App\Http\Controllers\PartnerWithdrawalController::class, 'request'])
    ->middleware('auth', 'check.user.not.blocked')
    ->name('partner.withdraw');

    // One-time checkout
    Route::post('/korapay/checkout', [KorapayCheckoutController::class, 'initiate'])
        ->middleware('check.user.not.blocked')
        ->name('korapay.checkout.initiate');

    Route::get('/korapay/callback', [KorapayCheckoutController::class, 'callback'])
        ->name('korapay.callback');

    // Dedicated (permanent) account — throttled: max 5 attempts/day per user,
    // since this endpoint accepts BVN/NIN and should not be hammerable.
    Route::post('/dedicated-account', [DedicatedAccountController::class, 'store'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1440'])
        ->name('flutterwave.dedicated-account.store');

    Route::get('/dashboard', [Controller::class, 'dashboard'])->middleware('check.user.not.blocked')->name('dashboard');
    Route::get('/transactions', [Controller::class, 'transaction'])->middleware('check.user.not.blocked')->name('transaction');
    Route::post('/data/purchase', [DataController::class, 'purchase'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1'])->name('data.purchase');
    Route::get('/data/purchases/{reference}/status', [DataController::class, 'purchaseStatus'])
        ->middleware(['check.user.not.blocked', 'throttle:20,1'])->name('data.purchase.status');
    Route::post('/airtime/recharge', [AirtimeController::class, 'recharge'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1'])->name('airtime.recharge');
    Route::get('/airtime/purchases/{reference}/status', [AirtimeController::class, 'purchaseStatus'])
        ->middleware(['check.user.not.blocked', 'throttle:20,1'])->name('airtime.purchase.status');
    Route::patch('/update-profile', [RegisterController::class, 'updateProfile'])->middleware('check.user.not.blocked')->name('updateProfile.submit');

    Route::get('/history', [HistoryController::class, 'index'])->middleware('check.user.not.blocked')->name('history');
    Route::post('/history/get-sms', [HistoryController::class, 'getSmsCode'])->middleware('check.user.not.blocked')->name('history.get-sms');
    Route::post('/history/cancel-activation', [HistoryController::class, 'cancelActivation'])->middleware('check.user.not.blocked')->name('history.cancel-activation');
    Route::post('/history/get-social-status', [HistoryController::class, 'getSocialStatus'])->middleware('check.user.not.blocked')->name('history.get-social-status');

    Route::get('/rent-number', [SmsBusRentController::class, 'index'])
        ->middleware('check.user.not.blocked')->name('smsbus-rent.index');
    Route::post('/rent-number', [SmsBusRentController::class, 'store'])
        ->middleware(['check.user.not.blocked', 'throttle:10,1'])->name('smsbus-rent.store');
    Route::get('/rent-number/{rental}/messages', [SmsBusRentController::class, 'messages'])
        ->middleware(['check.user.not.blocked', 'throttle:30,1'])->name('smsbus-rent.messages');
    Route::post('/rent-number/{rental}/renew', [SmsBusRentController::class, 'renew'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1'])->name('smsbus-rent.renew');
    Route::post('/rent-number/{rental}/cancel', [SmsBusRentController::class, 'cancel'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1'])->name('smsbus-rent.cancel');
    Route::put('/rent-number/{rental}/remark', [SmsBusRentController::class, 'remark'])
        ->middleware(['check.user.not.blocked', 'throttle:10,1'])->name('smsbus-rent.remark');

        // Expire activation if countdown hits zero and SMS not delivered
        Route::post('/history/expire-activation', [HistoryController::class, 'expireActivation'])->middleware('check.user.not.blocked')->name('history.expire-activation');

    Route::post('/purchase/prepare', [CountryController::class, 'preparePurchase'])->middleware('check.user.not.blocked')->name('prepare.purchase');
    Route::get('/purchase/confirm', [CountryController::class, 'showConfirm'])->middleware('check.user.not.blocked')->name('confirm.payment');
    Route::post('/payments/process', [CountryController::class, 'process'])->middleware('check.user.not.blocked')->name('payments.process');
    Route::get('/esim', [EsimController::class, 'index'])->middleware('check.user.not.blocked', 'check.service.active:esim')->name('esim');
    Route::get('/countries/{code}/plan', [EsimController::class, 'plan'])->middleware('check.user.not.blocked')->name('countries.plan');
    Route::get('/checkout/{code}/{packageId}', [EsimController::class, 'checkout'])->middleware('check.user.not.blocked')->name('checkout');
    Route::post('/checkout/{country}/{package}', [EsimController::class, 'store'])->middleware('check.user.not.blocked')->name('checkout.process');
    Route::get('/data', [DataController::class, 'showData'])->middleware('check.user.not.blocked', 'check.service.active:data')->name('data');
    Route::get('/cabletv', [CableController::class, 'showCableTV'])->middleware('check.user.not.blocked', 'check.service.active:cabletv')->name('cabletv');
    Route::post('/verify-smartcard', [CableController::class, 'verifySmartcard'])
        ->middleware(['check.user.not.blocked', 'throttle:20,1'])->name('verify.smartcard');
    Route::post('/cabletv/purchase', [CableController::class, 'purchase'])
        ->middleware(['check.user.not.blocked', 'throttle:5,1'])->name('cabletv.purchase');
    Route::get('/cabletv/purchases/{reference}/status', [CableController::class, 'purchaseStatus'])
        ->middleware(['check.user.not.blocked', 'throttle:20,1'])->name('cabletv.purchase.status');
    Route::post('/wallet/create-account', [WalletController::class, 'createAccount'])->middleware('check.user.not.blocked')->name('wallets.createAccount');
    Route::get('/profile', [Controller::class, 'profile'])->middleware('check.user.not.blocked')->name('profile');

    // Update or create transaction PIN
    Route::post('/profile/pin', [Controller::class, 'updatePin'])->middleware('check.user.not.blocked')->name('updateProfile.pin');
    Route::get('/electricity', [ElectricityController::class, 'showElectricityPlans'])->middleware('check.user.not.blocked', 'check.service.active:electricity')->name('electricity');
    Route::post('/electricity/render-success', [ElectricityController::class, 'renderSuccessPartial'])->middleware('check.user.not.blocked')->name('electricity.render-success');
    Route::post('/verify-electricity-meter', [ElectricityController::class, 'verifyElectricityMeter'])->middleware('check.user.not.blocked', 'throttle:20,1')->name('verify.meter');
    Route::post('/electricity/packages', [ElectricityController::class, 'getPackages'])->middleware('check.user.not.blocked')->name('electricity.packages');
    Route::post('/electricity/purchase', [ElectricityController::class, 'purchase'])->middleware('check.user.not.blocked', 'throttle:5,1')->name('electricity.purchase');
    Route::get('/electricity/purchases/{reference}/status', [ElectricityController::class, 'purchaseStatus'])
        ->middleware('check.user.not.blocked', 'throttle:20,1')->name('electricity.status');

    // Temporary — remove after debugging
    // Route::get('/debug-discos', function () {
    //     $raw = \App\Helpers\ClubKonnectHelper::getElectricityDiscos();
    //     return response()->json($raw);
    // })->middleware('auth');

    Route::get('/social-boost', [SocialBoostController::class, 'index'])->middleware('check.user.not.blocked', 'check.service.active:social-boost')->name('social-boost.index');

    // Process purchase
    Route::post('/social-boost/purchase', [SocialBoostController::class, 'purchase'])->middleware('check.user.not.blocked')->name('social-boost.purchase');

    // View user's orders
    Route::get('/social-boost/orders', [SocialBoostController::class, 'orders'])->middleware('check.user.not.blocked')->name('social-boost.orders');

    // Check order status
    Route::get('/social-boost/status/{orderId}', [SocialBoostController::class, 'checkStatus'])->middleware('check.user.not.blocked')->name('social-boost.status');

    // Services list
    Route::get('/services', [CountryController::class, 'showServices'])->middleware('check.user.not.blocked')->name('services.list');

    // Provider status probe (AJAX) — returns JSON about config & connectivity
    Route::get('/provider-status', [Controller::class, 'providerStatus'])->middleware('check.user.not.blocked')->name('provider.status');

    // ==================== PROVIDER1 (5sim) PROVIDER ROUTES ====================
    // Step 1: Show countries for a service
    Route::get('/services/{serviceCode}/provider1/countries', [CountryController::class, 'showCountries5sim'])
        ->middleware('check.user.not.blocked')->name('services.provider1.countries');

    Route::get('/services/{serviceCode}/countries-provider1', [CountryController::class, 'showCountries5sim'])->middleware('check.user.not.blocked')->name('countries.provider1');
    Route::get('/services/{serviceCode}/countries-provider1/{country}/operators', [CountryController::class, 'showOperators5sim'])->middleware('check.user.not.blocked')->name('operators.provider1');
    Route::post('/prepare-purchase-provider1', [CountryController::class, 'preparePurchase5sim'])->middleware('check.user.not.blocked')->name('prepare.purchase.provider1');

    // Step 2: Show operators for a country
    Route::get('/services/{serviceCode}/provider1/{country}/operators', [CountryController::class, 'showOperators5sim'])
        ->middleware('check.user.not.blocked')->name('services.provider1.operators');

    // Step 3: Prepare purchase (creates session)
    Route::post('/prepare-purchase/provider1', [CountryController::class, 'preparePurchase5sim'])
        ->middleware('auth', 'check.user.not.blocked')->name('prepare.purchase.provider1');

    // ==================== PROVIDER2 (SMSBower) ROUTES ====================
    Route::get('/services/{serviceCode}/provider2/rank', [CountryController::class, 'showRankSmsBower'])
        ->middleware('check.user.not.blocked')->name('services.provider2.rank');

    Route::get('/services/{serviceCode}/countries-provider2', [CountryController::class, 'showCountriesSmsBower'])
        ->middleware('check.user.not.blocked')->name('services.provider2.countries');

    Route::post('/prepare-purchase-provider2', [CountryController::class, 'preparePurchaseSmsBower'])
        ->middleware('auth', 'check.user.not.blocked')->name('prepare.purchase.smsbower');

    Route::get('/services/{serviceCode}/countries-provider2/{countryId}/offers', [CountryController::class, 'showOffersSmsBower'])
        ->middleware('check.user.not.blocked')->name('services.provider2.offers');

    // ==================== PROVIDER3 (SMS-Bus) ROUTES ====================
    Route::get('/services/{serviceId}/countries-provider3', [CountryController::class, 'showCountries'])
        ->middleware('check.user.not.blocked')->name('services.provider3.countries');

    Route::get('/services/{serviceId}/countries-provider3/load', [CountryController::class, 'showCountries']);

    Route::get('/services/{serviceId}/countries-provider3/{countryId}/prices', [CountryController::class, 'getPrices'])
        ->middleware('check.user.not.blocked')->name('countries.provider3.prices');

    Route::post('/prepare-purchase-provider3', [CountryController::class, 'preparePurchase'])
        ->middleware('auth', 'check.user.not.blocked')->name('prepare.purchase.provider3');

    // ==================== COMMON ROUTES (BOTH PROVIDERS) ====================
    // Payment confirmation page
    Route::get('/confirm-payment', [CountryController::class, 'showConfirm'])
        ->middleware('auth', 'check.user.not.blocked')->name('confirm.payment');

    // Process payment (actual purchase)
    Route::post('/process-payment', [CountryController::class, 'process'])
        ->middleware('auth', 'check.user.not.blocked')->name('process.payment');
    // When user clicks on a product, show country selection for that product
    Route::get('/products/{id}/countries', [CountryController::class, 'showCountries'])->middleware('check.user.not.blocked')->name('products.countries');
    Route::post('/jamb', [CableController::class, 'jamb'])->middleware('check.user.not.blocked')->name('jamb');



    Route::get('/social/services', [SocialController::class, 'services'])->middleware('check.user.not.blocked')->name('social.services');
    Route::post('/social/order', [SocialController::class, 'order'])->middleware('check.user.not.blocked')->name('social.order');

    Route::get('/more-services', function () {
        return view('users.moreService');
    })->middleware('check.user.not.blocked');
    Route::get('/personal-information', function () {
        return view('users.personal_info');
    })->middleware('check.user.not.blocked');
    Route::get('/pin', function () {
        return view('users.pin');
    })->middleware('check.user.not.blocked');
    Route::post('/update-pin', [Controller::class, 'updatePin'])->middleware('check.user.not.blocked')->name('updateProfile.pin');
    Route::get('/airtime', [AirtimeController::class, 'show'])->middleware('check.user.not.blocked', 'check.service.active:airtime')->name('airtime.show');
    // Add this to your routes/web.php file
    Route::post('/render-success-partial', [AirtimeController::class, 'renderSuccessPartial'])
        ->middleware('auth', 'check.user.not.blocked')->name('render.success.partial');


    // USER LOGS PAGE (outside admin group)
    Route::middleware(['auth', 'check.user.not.blocked'])->group(function () {
        Route::get('/logs', [GramlsocialLogController::class, 'index'])
            ->middleware('check.service.active:logs')->name('logs');
        Route::get('/logs/{id}/purchase', [GramlsocialLogController::class, 'checkout'])
            ->middleware('check.service.active:logs')->name('logs.checkout');
        Route::post('/logs/{id}/purchase', [GramlsocialLogController::class, 'purchase'])
            ->middleware('check.service.active:logs', 'throttle:5,1')->name('logs.process');
        Route::post('/logs/{id}/check-status', [GramlsocialLogController::class, 'checkStatus'])
            ->middleware('throttle:10,1')->name('logs.check-status');
    });

    Route::get('/jambepin', [JambPinController::class, 'show'])->middleware('check.user.not.blocked')->name('jamb.show');

    Route::post('/jamb/verify-profile', [JambPinController::class, 'verifyProfileId'])->middleware('check.user.not.blocked')->name('jamb.verify-profile');

    Route::post('/jamb/purchase', [JambPinController::class, 'purchase'])->middleware('check.user.not.blocked')->name('jamb.purchase');

    // Route::get('/betting', [BettingController::class, 'show'])->middleware('check.user.not.blocked')->name('bettinng.show');

    // Route::post('/fund-bet', [BettingController::class, 'fund_account'])->middleware('check.user.not.blocked')->name('fund_bet');

    // Route::post('/betting/verify-customer', [BettingController::class, 'verifyCustomer'])->middleware('check.user.not.blocked')->name('betting.verify-customer');

    // Route::post('/clubkonnect/callback', [BettingController::class, 'handleCallback'])->middleware('check.user.not.blocked')->name('clubkonnect.callback');

    Route::prefix('giftcards')->middleware('check.user.not.blocked')->name('giftcards.')->group(function () {
        Route::get('/', [GiftcardController::class, 'index'])->name('index');

        Route::get('/banks', [GiftcardController::class, 'banks'])->middleware('throttle:30,1')->name('banks');
        Route::post('/resolve-account', [GiftcardController::class, 'resolveAccount'])->middleware('throttle:10,1')->name('resolve');

        Route::get('/buy', [GiftcardController::class, 'buyPage'])->middleware('check.service.active:giftcard-buy')->name('buy');
        Route::get('/buy/catalog', [GiftcardController::class, 'buyCatalog'])->middleware('throttle:60,1')->name('buy.catalog');
        Route::post('/buy/quote', [GiftcardController::class, 'buyQuote'])->middleware('throttle:30,1')->name('buy.quote');
        Route::post('/buy/purchase', [GiftcardController::class, 'buyPurchase'])->middleware('throttle:6,1')->name('buy.purchase');

        Route::get('/sell', [GiftcardController::class, 'sellPage'])->middleware('check.service.active:giftcard-sell')->name('sell');
        Route::get('/sell/catalog', [GiftcardController::class, 'sellCatalog'])->middleware('throttle:60,1')->name('sell.catalog');
        Route::post('/sell/submit', [GiftcardController::class, 'sellSubmit'])->middleware('throttle:6,1')->name('sell.submit');

        Route::get('/orders/{reference}', [GiftcardController::class, 'orderDetail'])->middleware('throttle:60,1')->name('order');
        Route::post('/orders/{reference}/refresh', [GiftcardController::class, 'orderRefresh'])->middleware('throttle:20,1')->name('order.refresh');
        Route::post('/withdraw', [GiftcardController::class, 'withdraw'])->middleware('throttle:5,1')->name('withdraw');
        Route::get('/withdrawals/{id}/status', [GiftcardController::class, 'withdrawalStatus'])
            ->whereNumber('id')->name('withdrawals.status');
    });

    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});


// Route::get('/admin', function () {
//     return view('admin.home');
// });
Route::get('/admin/airtime', function () {
    return view('admin.airtime');
});
Route::get('/admin/jamb', function () {
    return view('admin.jamb');
});
Route::get('/admin/cabletv', function () {
    return view('admin.cabletv');
});
Route::get('/admin/social', function () {
    return view('admin.social');
});
Route::get('/admin/settings', function () {
    return view('admin.settings');
});

Route::get('/admin/login', [AdminAuthController::class, 'showLogin'])->name('admin.login.form');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->name('admin.login');
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('admin.logout');

Route::middleware(['admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminDashboard::class, 'index'])->name('admin.dashboard');
    Route::get('/users/{id}', [AdminController::class, 'getUserDetails']);
    Route::post('/users/{id}/update-password', [AdminController::class, 'updateUserPassword'])->name('admin.users.updatePassword');
    Route::post('/users/{id}/update-pin', [AdminController::class, 'updateUserPin'])->name('admin.users.updatePin');
    Route::post('/users/{user}/add-funds', [AdminController::class, 'addFunds'])->name('admin.users.add-funds');
    Route::post('/users/{user}/deduct-funds', [AdminController::class, 'deductFunds'])->name('admin.users.deduct-funds');
    Route::post('/users/{user}/giftcard-balance', [AdminController::class, 'adjustGiftcardBalance'])->name('admin.users.giftcard-balance');
    
    // User blocking routes
    Route::post('/users/{id}/block', [AdminController::class, 'blockUser'])->name('admin.users.block');
    Route::post('/users/{id}/unblock', [AdminController::class, 'unblockUser'])->name('admin.users.unblock');
    Route::get('/users/{id}/block-status', [AdminController::class, 'getUserBlockStatus'])->name('admin.users.block-status');
    
    // Services Management
    Route::get('/electricity', [\App\Http\Controllers\AdminElectricityController::class, 'index'])->name('admin.electricity');
    Route::post('/electricity/pricing', [\App\Http\Controllers\AdminElectricityController::class, 'save'])->name('admin.electricity.save');
    Route::get('/manage-services', [AdminController::class, 'manageServices'])->name('admin.manage-services');
    Route::post('/services/{serviceId}/toggle', [AdminController::class, 'toggleService'])->name('admin.services.toggle');
    
    Route::get('/services', [AdminServiceController::class, 'index'])->name('admin.services');
    Route::get('/services/{service}/providers', [AdminServiceController::class, 'providers'])->name('admin.providers');
    Route::post('/providers/{provider}/toggle', [AdminServiceController::class, 'toggleProvider'])->name('admin.providers.toggle');
    Route::get('/providers/{provider}/products', [AdminServiceController::class, 'products'])->name('admin.products');
    Route::post('/products/{id}/update', [AdminServiceController::class, 'updateProduct'])->name('admin.products.update');
    Route::post('/providers/{provider}/products/save', [AdminServiceController::class, 'saveProducts'])->name('admin.products.save');
    Route::post('/providers/{provider}/products/create', [AdminServiceController::class, 'createProduct'])->name('admin.products.create');
    Route::post('/providers/{provider}/markup', [AdminServiceController::class, 'applyMarkup'])->name('admin.providers.markup');
    Route::match(['post', 'delete'], '/products/{id}', [AdminServiceController::class, 'destroy'])->name('admin.products.delete');
    Route::post('/products/{id}/toggle', [AdminServiceController::class, 'toggleActive'])->name('admin.products.toggle');
    Route::get('/esim-transaction', [AdminServiceController::class, 'esimindex'])->name('admin.esim.transaction');
    Route::get('/esim/{id}', [AdminServiceController::class, 'show'])->name('admin.esim.show');
    Route::post('/esim/upload', [AdminServiceController::class, 'upload'])->name('admin.esim.upload');

    Route::get('/logs', [AdminServiceController::class, 'logsIndex'])->name('admin.logs');
    Route::get('/logs/orders', [AdminServiceController::class, 'logsOrders'])->name('admin.logs.orders');
    Route::post('/logs/create', [AdminServiceController::class, 'createLogProduct'])->name('admin.logs.create');
    Route::post('/logs/{id}/details', [AdminServiceController::class, 'updateLogDetails'])->name('admin.logs.updateDetails');
    Route::post('/logs/{id}/fulfill', [AdminServiceController::class, 'fulfillLogOrder'])->name('admin.logs.fulfill');
    Route::post('/logs/gramlsocial/sync', [AdminGramlsocialController::class, 'sync'])
        ->middleware('throttle:2,1')->name('admin.logs.gramlsocial.sync');
    Route::post('/logs/gramlsocial/markup', [AdminGramlsocialController::class, 'updateGlobalMarkup'])->name('admin.logs.gramlsocial.markup');
    Route::post('/logs/{id}/gramlsocial-markup', [AdminGramlsocialController::class, 'updateProductMarkup'])->name('admin.logs.gramlsocial.product-markup');

    Route::get('/smsbus-rentals', [AdminSmsBusRentController::class, 'index'])->name('admin.smsbus-rentals.index');
    Route::get('/smsbus-rentals/transactions/{transaction}', [AdminSmsBusRentController::class, 'showTransaction'])->name('admin.smsbus-rentals.transactions.show');
    Route::get('/smsbus-rentals/{rental}', [AdminSmsBusRentController::class, 'show'])->name('admin.smsbus-rentals.show');

    Route::post('/announcements', [AdminController::class, 'saveAnnouncement'])->name('admin.announcements.save');
    Route::post('/announcements/{announcement}/toggle', [AdminController::class, 'toggleAnnouncement'])->name('admin.announcements.toggle');
    Route::delete('/announcements/{announcement}', [AdminController::class, 'destroyAnnouncement'])->name('admin.announcements.delete');

    Route::get('/referral/users/{userId}',
    [\App\Http\Controllers\AdminReferralController::class, 'getUserReferralInfo'])
    ->name('admin.referral.user-info');
    
    // Promote / demote
    Route::post('/referral/users/{userId}/promote',
        [\App\Http\Controllers\AdminReferralController::class, 'promoteToPartner'])
        ->name('admin.referral.promote');
    
    Route::post('/referral/users/{userId}/demote',
        [\App\Http\Controllers\AdminReferralController::class, 'demoteFromPartner'])
        ->name('admin.referral.demote');
    
    // Global percentage setting
    Route::post('/referral/settings/percentage',
        [\App\Http\Controllers\AdminReferralController::class, 'updateGlobalPercentage'])
        ->name('admin.referral.settings.percentage');
    
    // Withdrawal list + actions
    Route::get('/referral/withdrawals',
        [\App\Http\Controllers\AdminReferralController::class, 'withdrawals'])
        ->name('admin.referral.withdrawals');
    
    Route::post('/referral/withdrawals/{id}/approve',
        [\App\Http\Controllers\AdminReferralController::class, 'approveWithdrawal'])
        ->name('admin.referral.withdrawals.approve');
    
    Route::post('/referral/withdrawals/{id}/decline',
        [\App\Http\Controllers\AdminReferralController::class, 'declineWithdrawal'])
        ->name('admin.referral.withdrawals.decline');

    Route::prefix('esim')->group(function () {
        Route::get('/', [AdminEsimController::class, 'index'])->name('admin.esim.index');
        Route::post('/refresh-countries', [AdminEsimController::class, 'refreshCountries'])->name('admin.esim.refresh');
        Route::post('/seed-countries', [AdminEsimController::class, 'seedSampleCountries'])->name('admin.esim.seed');
        Route::post('/{id}/description', [AdminEsimController::class, 'updateDescription'])->name('admin.esim.updateDescription');
        Route::post('/{id}/update-price', [AdminEsimController::class, 'updatePrice'])->name('admin.esim.updatePrice');
        Route::post('/{countryId}/packages/save', [AdminEsimController::class, 'savePackage'])->name('admin.esim.savePackage');
        Route::delete('/packages/{id}', [AdminEsimController::class, 'deletePackage'])->name('admin.esim.deletePackage');
        Route::post('/{id}/toggle-status', [AdminEsimController::class, 'toggleCountryStatus'])->name('admin.esim.toggleStatus');
        Route::post('/{id}/toggle-local-number', [AdminEsimController::class, 'toggleLocalNumber'])->name('admin.esim.toggleLocalNumber');
        Route::get('/transaction/{id}', [AdminEsimController::class, 'showTransaction'])->name('admin.esim.transaction.show');
        
        // AJAX Routes for eSIM management
        Route::patch('/{id}', [AdminEsimController::class, 'updatePrice'])->name('admin.esim.update');
        Route::get('/{id}/packages', [AdminEsimController::class, 'getPackages'])->name('admin.esim.getPackages');
        Route::post('/{id}/packages', [AdminEsimController::class, 'storePackage'])->name('admin.esim.storePackage');
        Route::patch('/package/{id}', [AdminEsimController::class, 'updatePackage'])->name('admin.esim.updatePackage');
        Route::delete('/package/{id}', [AdminEsimController::class, 'deletePackage'])->name('admin.esim.destroyPackage');
    });

    Route::prefix('social')->group(function () {
        Route::get('/services', [SocialBoostController::class, 'adminListServices'])->name('admin.social.services');
        Route::post('/bulk-percentage', [SocialBoostController::class, 'adminBulkUpdatePercentage'])
    ->name('admin.social.bulkPercentage');
        Route::post('/replace-names', [SocialBoostController::class, 'adminBulkReplaceNames'])->name('admin.social.replaceNames');
        Route::post('/replace-names/start', [SocialBoostController::class, 'adminBulkReplaceStart'])->name('admin.social.replaceNames.start');
        Route::post('/replace-names/process', [SocialBoostController::class, 'adminBulkReplaceProcess'])->name('admin.social.replaceNames.process');
        Route::get('/refresh', [SocialBoostController::class, 'adminRefreshServices'])->name('admin.social.refresh');
        Route::post('/update-description', [SocialBoostController::class, 'adminUpdateDescription'])->name('admin.social.updateDescription');
    });

    Route::post('/transactions/{transaction}/social/fulfill', [AdminDashboard::class, 'fulfillSocialTransaction'])
        ->name('admin.transactions.social.fulfill');
    Route::post('/transactions/{transaction}/social/cancel', [AdminDashboard::class, 'cancelSocialTransaction'])
        ->name('admin.transactions.social.cancel');

    Route::prefix('giftcards')->name('admin.giftcards.')->group(function () {
        Route::get('/', [AdminGiftcardController::class, 'index'])->name('index');
        Route::post('/settings', [AdminGiftcardController::class, 'saveSettings'])->name('settings');
        Route::post('/withdrawal-fee', [AdminGiftcardController::class, 'saveWithdrawalFee'])->name('withdrawal-fee');
        Route::get('/orders/{id}', [AdminGiftcardController::class, 'orderDetail'])->name('order');
        Route::post('/orders/{id}/sync', [AdminGiftcardController::class, 'syncOrder'])->name('sync');
        Route::get('/orders/{id}/attachment/{n}', [AdminGiftcardController::class, 'attachment'])->name('attachment');
        Route::post('/withdrawals/{id}/approve', [AdminGiftcardController::class, 'approveWithdrawal'])->name('withdrawals.approve');
        Route::post('/withdrawals/{id}/decline', [AdminGiftcardController::class, 'declineWithdrawal'])->name('withdrawals.decline');
        Route::post('/withdrawals/{id}/sync', [AdminGiftcardController::class, 'syncWithdrawal'])->name('withdrawals.sync');
        Route::get('/payout-balance', [AdminGiftcardController::class, 'payoutBalance'])->name('payout-balance');
    });

    Route::get('/list', [AdminAuthController::class, 'index'])->name('admin.list');
    Route::get('/{admin}', [AdminAuthController::class, 'showadmin'])->name('admins.show');
    Route::post('/{admin}/update', [AdminAuthController::class, 'updateadmin'])->name('admins.update');

});
Route::middleware(['admin:super_admin'])->prefix('admin')->group(function () {
    Route::post('/create', [AdminController::class, 'createAdmin'])->name('admin.create');
    Route::post('/smsbus-rentals/pricing', [AdminSmsBusRentController::class, 'updatePricing'])->name('admin.smsbus-rentals.pricing');
});

});

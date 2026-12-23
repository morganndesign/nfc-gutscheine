<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Partner\PartnerApiController;
use App\Http\Controllers\Api\V1\Admin\ApiTokenController as AdminApiTokenController;
use App\Http\Controllers\Api\V1\Admin\CardBatchController as AdminCardBatchController;
use App\Http\Controllers\Api\V1\Admin\CardOrderController as AdminCardOrderController;
use App\Http\Controllers\Api\V1\Admin\CardStationController;
use App\Http\Controllers\Api\V1\Admin\PartnerController as AdminPartnerController;
use App\Http\Controllers\Api\V1\Admin\PlatformController;
use App\Http\Controllers\Api\V1\Admin\RestaurantController;
use App\Http\Controllers\Api\V1\Admin\SecurityAlertController;
use App\Http\Controllers\Api\V1\ApiTokenController;
use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CardController;
use App\Http\Controllers\Api\V1\CardOrderController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\InsightsController;
use App\Http\Controllers\Api\V1\LogoController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyCardController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyJoinController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyMessageController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyProgramController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyProgramImageController;
use App\Http\Controllers\Api\V1\Loyalty\LoyaltyScanController;
use App\Http\Controllers\Api\V1\Loyalty\OneCardController;
use App\Http\Controllers\Api\V1\NotificationTemplateController;
use App\Http\Controllers\Api\V1\OnlineShopController;
use App\Http\Controllers\Api\V1\PartnerConnectionController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PresentmentController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\StripeWebhookController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VoucherActionController;
use App\Http\Controllers\Api\V1\VoucherController;
use App\Http\Controllers\Api\V1\Wallet\AppleWalletController;
use App\Http\Controllers\Api\V1\Wallet\GoogleWalletController;
use App\Http\Controllers\OperationsHealthController;
use App\Models\LoyaltyProgramImage;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| GiftCard Pro REST API — v1
|--------------------------------------------------------------------------
| Authentication: Sanctum SPA cookies (dashboard / web waiter mode, CSRF protected),
| device-bound Bearer tokens (native waiter app, POST auth/token) or Bearer API tokens
| (POS integrations). Tokens are restricted by their abilities.
| Authorization: permission gates ("can:<permission>") + automatic tenant scoping.
*/

Route::prefix('v1')->group(function (): void {
    // ---------------------------------------------------------------- public
    Route::get('app/config', AppConfigController::class)->middleware('throttle:app-config');
    // For the external uptime monitor: database, scheduler and queue worker alive (200 ok / 503 degraded).
    Route::get('health/operations', OperationsHealthController::class)->middleware('throttle:app-config');

    // Online sales, public (decision 2026-10-06): a restaurant's shop, the buyer's order and its status, and the
    // payment provider's signed events. No sign-in.
    Route::prefix('shop')->controller(ShopController::class)->middleware('module:vouchers')->group(function (): void {
        Route::get('orders/{order}', 'status')->middleware('throttle:shop');
        Route::get('{slug}', 'show')->where('slug', '[a-z0-9-]{1,80}')->middleware('throttle:shop');
        Route::get('{slug}/logo', 'logo')->where('slug', '[a-z0-9-]{1,80}')->middleware('throttle:shop');
        Route::post('{slug}/orders', 'order')->where('slug', '[a-z0-9-]{1,80}')->middleware('throttle:online-order');
    });
    Route::post('webhooks/stripe', StripeWebhookController::class)->middleware('throttle:webhook');

    // Apple Wallet's PassKit web service (Apple's paths under webServiceURL); Wallet authenticates per pass.
    Route::prefix('wallet/v1')->controller(AppleWalletController::class)->middleware('throttle:wallet')->group(function (): void {
        Route::post('devices/{deviceLibraryId}/registrations/{passType}/{serial}', 'register');
        Route::delete('devices/{deviceLibraryId}/registrations/{passType}/{serial}', 'unregister');
        Route::get('devices/{deviceLibraryId}/registrations/{passType}', 'updated');
        Route::get('passes/{passType}/{serial}', 'latest');
        Route::post('log', 'log');
    });
    // Google Wallet fetches the program logo and the stamp row from us; signed URLs from the card it was given.
    Route::prefix('wallet/google')->controller(GoogleWalletController::class)->middleware(['signed', 'throttle:wallet'])->group(function (): void {
        Route::get('programs/{program}/logo.png', 'logo')->whereUuid('program')->name('wallet.google.logo');
        Route::get('cards/{card}/hero.png', 'hero')->whereUuid('card')->name('wallet.google.hero');
    });

    // Loyalty, public (decision 2026-12-16): a program's join page, joining, and the guest's card page (the card
    // link's token travels in the body). The restaurant's own module switch is checked per program.
    Route::middleware('module:loyalty')->group(function (): void {
        Route::prefix('loyalty-join')->controller(LoyaltyJoinController::class)->group(function (): void {
            Route::get('{code}', 'show')->where('code', '[a-z0-9]{6,16}')->middleware('throttle:loyalty-public');
            Route::get('{code}/logo', 'logo')->where('code', '[a-z0-9]{6,16}')->middleware('throttle:loyalty-public');
            Route::post('{code}', 'join')->where('code', '[a-z0-9]{6,16}')->middleware('throttle:loyalty-join');
        });
        Route::post('loyalty-card', [LoyaltyJoinController::class, 'card'])->middleware('throttle:loyalty-public');
        Route::post('loyalty-card/apple-wallet', [AppleWalletController::class, 'link'])->middleware('throttle:loyalty-public');
        Route::post('loyalty-card/google-wallet', [GoogleWalletController::class, 'link'])->middleware('throttle:loyalty-public');
        Route::get('loyalty-card/{card}/apple-wallet', [AppleWalletController::class, 'download'])
            ->whereUuid('card')->middleware(['signed:relative', 'throttle:loyalty-public'])->name('wallet.apple.download');
    });

    // Gift links (decision 2026-12-20): the gift's page and adding it to Wallet. The modules are checked per voucher.
    Route::post('gift', [LoyaltyJoinController::class, 'gift'])->middleware('throttle:loyalty-public');
    Route::post('gift/claim', [LoyaltyJoinController::class, 'claimGift'])->middleware('throttle:loyalty-join');

    Route::prefix('auth')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('login/code', [AuthController::class, 'confirmCode'])->middleware('throttle:login-code');
        Route::post('login/code/resend', [AuthController::class, 'resendCode'])->middleware('throttle:login-code');
        Route::post('token', [AuthController::class, 'token'])->middleware('throttle:login');
        Route::post('token/code', [AuthController::class, 'confirmTokenCode'])->middleware('throttle:login-code');
        Route::post('token/code/resend', [AuthController::class, 'resendTokenCode'])->middleware('throttle:login-code');
        Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
        Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');
    });

    // ---------------------------------------------------------- authenticated
    Route::middleware(['auth:sanctum', 'remembered', 'device.token', 'tenant', 'throttle:api'])->group(function (): void {
        Route::prefix('auth')->group(function (): void {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
            // Every other sign-in of this person ends: browsers, app phones and tokens (audit S6).
            Route::post('logout-everywhere', [AuthController::class, 'logoutEverywhere'])->middleware('throttle:5,1,logout-everywhere');
            Route::put('profile', [PasswordController::class, 'updateProfile']);
            Route::put('language', [AuthController::class, 'language']);
            // The current-password check must not become a guessing oracle for a stolen session (prefix: own bucket).
            Route::put('password', [PasswordController::class, 'change'])->middleware('throttle:5,1,password-change');
        });

        // --------------------------------------------- restaurant-scoped API
        Route::middleware(['tenant.required', 'device'])->group(function (): void {
            Route::middleware('can:dashboard.view')->prefix('dashboard')->group(function (): void {
                Route::get('stats', [DashboardController::class, 'stats']);
                Route::get('charts', [DashboardController::class, 'charts']);
                Route::get('activity', [DashboardController::class, 'activity']);
                Route::get('loyalty', [DashboardController::class, 'loyalty'])->middleware(['module:loyalty', 'can:loyalty.view']);
            });

            // Charts at the top of the dashboard's pages (redesign 2026-12-22), each with its page's permission.
            Route::prefix('insights')->controller(InsightsController::class)->group(function (): void {
                Route::get('overview', 'overview')->middleware(['module:vouchers', 'can:dashboard.view']);
                Route::get('vouchers', 'vouchers')->middleware(['module:vouchers', 'can:vouchers.view']);
                Route::get('customers', 'customers')->middleware(['module:loyalty', 'can:customers.view']);
                Route::get('loyalty', 'loyalty')->middleware(['module:loyalty', 'can:loyalty.view']);
                Route::get('team', 'team')->middleware('can:users.view');
                Route::get('devices', 'devices')->middleware('can:devices.view');
                Route::get('audit', 'audit')->middleware('can:audit.view');
            });

            // Proof that a voucher's medium is here, now: single use, 60 seconds (architecture §10.1).
            Route::post('presentments', [PresentmentController::class, 'store'])
                ->middleware(['module:vouchers', 'can:vouchers.redeem', 'throttle:presentment']);
            // A physical card: live authentication relayed by the phone, two steps (architecture §10.2).
            Route::post('presentments/cards', [PresentmentController::class, 'beginCard'])->middleware(['module:cards', 'throttle:presentment']);
            Route::post('presentments/cards/{authentication}', [PresentmentController::class, 'completeCard'])
                ->where('authentication', '[0-9A-HJKMNP-TV-Z]{26}')
                ->middleware(['module:cards', 'throttle:presentment']);

            // Vouchers module (decision 2026-12-16): sale, redemption, history, online shop, POS partners.
            Route::middleware('module:vouchers')->group(function (): void {

                // Full CSV exports are the most expensive reads: 10 a minute per person, all exports together.
                Route::get('vouchers/export', [VoucherController::class, 'export'])->middleware(['can:vouchers.export', 'throttle:10,1,exports']);
                Route::get('vouchers', [VoucherController::class, 'index'])->middleware('can:vouchers.view');
                Route::post('vouchers', [VoucherController::class, 'store'])->middleware(['can:vouchers.sell', 'idempotent', 'throttle:voucher-operation']);
                Route::get('vouchers/{voucher}', [VoucherController::class, 'show'])->middleware('can:vouchers.view');
                Route::patch('vouchers/{voucher}', [VoucherController::class, 'update'])->middleware('can:vouchers.update');

                Route::prefix('vouchers/{voucher}')->controller(VoucherActionController::class)->group(function (): void {
                    Route::middleware(['idempotent', 'throttle:voucher-operation'])->group(function (): void {
                        Route::post('redemptions', 'redeem')->middleware('can:vouchers.redeem');
                        Route::post('reloads', 'reload')->middleware('can:vouchers.reload');
                        Route::post('refund', 'refund')->middleware('can:vouchers.refund');
                        Route::post('cancellation', 'cancelSale')->middleware('can:vouchers.cancel_sale');
                    });
                    // Same alphabet as the Idempotency-Key header (RequireIdempotencyKey).
                    Route::get('redemptions/{idempotencyKey}', 'redemptionOutcome')
                        ->where('idempotencyKey', '[A-Za-z0-9\-_.]{8,96}')
                        ->middleware(['can:vouchers.redeem', 'throttle:redemption-outcome']);
                    Route::post('printable', 'reissue')->middleware(['can:vouchers.reissue', 'throttle:voucher-operation']);
                    Route::post('card-pickup', 'pickUpCard')->middleware(['module:cards', 'can:cards.bind', 'throttle:voucher-operation']);
                    Route::post('block', 'block')->middleware('can:vouchers.block');
                    Route::post('unblock', 'unblock')->middleware('can:vouchers.unblock');
                    Route::post('expire', 'expire')->middleware('can:vouchers.expire');
                    Route::post('reinstate', 'reinstate')->middleware('can:vouchers.reinstate');
                    Route::get('history', 'history')->middleware('can:vouchers.view');
                });

            });

            // Physical cards (architecture §11), addressed by inventory number. Cards module.
            Route::middleware('module:cards')->group(function (): void {
                Route::get('cards', [CardController::class, 'index'])->middleware('can:cards.view');
                Route::get('cards/{card}', [CardController::class, 'show'])->where('card', 'B-[0-9]{4}-[0-9]{4}-[0-9]{4,}')->middleware('can:cards.view');
                Route::prefix('cards/{card}')->where(['card' => 'B-[0-9]{4}-[0-9]{4}-[0-9]{4,}'])->middleware(['can:cards.manage', 'throttle:voucher-operation'])->group(function (): void {
                    Route::post('suspend', [CardController::class, 'suspend']);
                    Route::post('resume', [CardController::class, 'resume']);
                    Route::post('revoke', [CardController::class, 'revoke']);
                    // The platform's test restaurant only; refused for every other restaurant.
                    Route::post('test-reset', [CardController::class, 'resetTest']);
                    Route::post('replacement', [CardController::class, 'replace'])->middleware('can:cards.bind');
                });
                Route::get('card-batches', [CardController::class, 'batches'])->middleware('can:cards.view');
                Route::post('card-batches/{batch}/receipt', [CardController::class, 'receive'])->whereUuid('batch')->middleware(['can:cards.receive', 'throttle:voucher-operation']);
                // Ordering cards from the platform: whoever confirms deliveries (managers, owners).
                Route::get('card-orders', [CardOrderController::class, 'index'])->middleware('can:cards.view');
                Route::post('card-orders', [CardOrderController::class, 'store'])->middleware(['can:cards.receive', 'throttle:voucher-operation', 'idempotent:optional']);
            });

            Route::middleware('module:vouchers')->group(function (): void {
                // Ordering cards from the platform: whoever confirms deliveries (managers, owners).
                // Online shop (owners) and its orders.
                Route::prefix('online-shop')->controller(OnlineShopController::class)->middleware('can:settings.manage')->group(function (): void {
                    Route::get('/', 'show');
                    Route::put('/', 'update');
                    Route::post('connect', 'connect')->middleware('throttle:10,1,online-connect');
                    Route::post('refresh', 'refresh')->middleware('throttle:20,1,online-refresh');
                    Route::delete('connection', 'disconnect');
                });
                Route::get('online-orders', [OnlineShopController::class, 'orders'])->middleware('can:vouchers.view');
                // POS systems that redeem in their own till app (owners, decision 2026-10-07).
                Route::prefix('partner-connections')->controller(PartnerConnectionController::class)->middleware('can:settings.manage')->group(function (): void {
                    Route::get('/', 'index');
                    Route::post('code', 'code')->middleware('throttle:10,1,partner-code');
                    Route::delete('codes/{code}', 'revokeCode')->whereUuid('code');
                    Route::delete('{connection}', 'destroy')->whereUuid('connection');
                });

                Route::get('transactions/export', [TransactionController::class, 'export'])->middleware(['can:transactions.export', 'throttle:10,1,exports']);
                Route::get('reports/cash-up', [ReportController::class, 'cashUp'])->middleware('can:transactions.view');
                Route::get('reports/payments/export', [ReportController::class, 'paymentsExport'])->middleware(['can:transactions.export', 'throttle:10,1,exports']);
                Route::get('transactions/summary', [TransactionController::class, 'summary'])->middleware('can:transactions.view');
                Route::get('transactions', [TransactionController::class, 'index'])->middleware('can:transactions.view');
                Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->middleware('can:transactions.view');
                Route::post('transactions/{transaction}/reverse', [TransactionController::class, 'reverse'])->middleware('can:transactions.reverse');
            });

            // Loyalty (decision 2026-12-16): programs, member cards and the till (scan, stamps or points, rewards).
            Route::prefix('loyalty')->middleware('module:loyalty')->group(function (): void {
                Route::get('programs', [LoyaltyProgramController::class, 'index'])->middleware('can:loyalty.view');
                Route::post('programs', [LoyaltyProgramController::class, 'store'])->middleware('can:loyalty.manage');
                Route::get('programs/{program}', [LoyaltyProgramController::class, 'show'])->whereUuid('program')->middleware('can:loyalty.view');
                Route::patch('programs/{program}', [LoyaltyProgramController::class, 'update'])->whereUuid('program')->middleware('can:loyalty.manage');
                Route::post('programs/{program}/archive', [LoyaltyProgramController::class, 'archive'])->whereUuid('program')->middleware('can:loyalty.manage');
                Route::get('programs/{program}/images/{kind}', [LoyaltyProgramImageController::class, 'show'])->whereUuid('program')->whereIn('kind', LoyaltyProgramImage::KINDS)->middleware('can:loyalty.view');
                // Decoding and re-encoding an image is expensive.
                Route::post('programs/{program}/images/{kind}', [LoyaltyProgramImageController::class, 'store'])->whereUuid('program')->whereIn('kind', LoyaltyProgramImage::KINDS)->middleware(['can:loyalty.manage', 'throttle:10,1,loyalty-image']);
                Route::delete('programs/{program}/images/{kind}', [LoyaltyProgramImageController::class, 'destroy'])->whereUuid('program')->whereIn('kind', LoyaltyProgramImage::KINDS)->middleware('can:loyalty.manage');
                Route::post('programs/{program}/rewards', [LoyaltyProgramController::class, 'storeReward'])->whereUuid('program')->middleware('can:loyalty.manage');
                Route::post('resolve-location', [LoyaltyMessageController::class, 'resolveLocation'])->middleware(['can:loyalty.manage', 'throttle:voucher-operation']);
                Route::get('programs/{program}/messages', [LoyaltyMessageController::class, 'index'])->whereUuid('program')->middleware('can:loyalty.manage');
                Route::post('programs/{program}/messages', [LoyaltyMessageController::class, 'store'])->whereUuid('program')->middleware(['can:loyalty.manage', 'throttle:voucher-operation']);
                Route::patch('rewards/{reward}', [LoyaltyProgramController::class, 'updateReward'])->whereUuid('reward')->middleware('can:loyalty.manage');
                Route::delete('rewards/{reward}', [LoyaltyProgramController::class, 'destroyReward'])->whereUuid('reward')->middleware('can:loyalty.manage');

                Route::get('cards', [LoyaltyCardController::class, 'index'])->middleware('can:loyalty.view');
                Route::post('cards', [LoyaltyCardController::class, 'store'])->middleware(['can:loyalty.manage', 'throttle:voucher-operation']);
                Route::get('cards/{loyaltyCard}', [LoyaltyCardController::class, 'show'])->whereUuid('loyaltyCard')->middleware('can:loyalty.view');
                Route::post('cards/{loyaltyCard}/adjust', [LoyaltyCardController::class, 'adjust'])->whereUuid('loyaltyCard')->middleware(['can:loyalty.manage', 'idempotent']);
                Route::post('cards/{loyaltyCard}/block', [LoyaltyCardController::class, 'block'])->whereUuid('loyaltyCard')->middleware('can:loyalty.manage');
                Route::post('cards/{loyaltyCard}/unblock', [LoyaltyCardController::class, 'unblock'])->whereUuid('loyaltyCard')->middleware('can:loyalty.manage');
                Route::post('cards/{loyaltyCard}/link', [LoyaltyCardController::class, 'sendLink'])->whereUuid('loyaltyCard')->middleware(['can:loyalty.manage', 'throttle:voucher-operation']);

                Route::post('scan', [LoyaltyScanController::class, 'scan'])->middleware(['can:loyalty.stamp', 'throttle:presentment']);
                Route::post('earn', [LoyaltyScanController::class, 'earn'])->middleware(['can:loyalty.stamp', 'throttle:presentment', 'idempotent']);
                Route::post('redeem', [LoyaltyScanController::class, 'redeem'])->middleware(['can:loyalty.stamp', 'throttle:presentment', 'idempotent']);

                // One card for everything (decision 2026-12-18, a trial): the owner's switch, and money on the guest's card.
                Route::put('one-card', [OneCardController::class, 'setting'])->middleware('can:settings.manage');
                Route::prefix('one-card')->middleware('module:vouchers')->group(function (): void {
                    Route::post('top-up', [OneCardController::class, 'topUp'])->middleware(['can:vouchers.reload', 'throttle:presentment', 'idempotent']);
                    Route::post('pay', [OneCardController::class, 'pay'])->middleware(['can:vouchers.redeem', 'throttle:presentment', 'idempotent']);
                    Route::post('add-voucher', [OneCardController::class, 'addVoucher'])->middleware(['can:vouchers.redeem', 'throttle:presentment']);
                });
            });

            Route::get('customers', [CustomerController::class, 'index'])->middleware('can:customers.view');
            Route::post('customers', [CustomerController::class, 'store'])->middleware('can:customers.manage');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view');
            Route::patch('customers/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.manage');
            Route::post('customers/{customer}/anonymize', [CustomerController::class, 'anonymize'])->middleware('can:customers.manage');

            Route::get('roles', [RoleController::class, 'index'])->middleware('can:users.view');
            Route::get('users', [UserController::class, 'index'])->middleware('can:users.view');
            Route::post('users', [UserController::class, 'store'])->middleware('can:users.manage');
            Route::get('users/{user}', [UserController::class, 'show'])->middleware('can:users.view');
            Route::patch('users/{user}', [UserController::class, 'update'])->middleware('can:users.manage');
            Route::put('users/{user}/loyalty', [UserController::class, 'loyalty'])->middleware(['module:vouchers', 'can:users.manage']);
            Route::put('users/{user}/selling', [UserController::class, 'selling'])->middleware(['module:vouchers', 'can:users.manage']);
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->middleware('can:users.manage');
            Route::post('users/{user}/activate', [UserController::class, 'activate'])->middleware('can:users.manage');
            Route::post('users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->middleware('can:users.manage');

            Route::get('restaurant/logo', [LogoController::class, 'show']);
            Route::get('devices/current', [DeviceController::class, 'current']);
            Route::get('devices', [DeviceController::class, 'index'])->middleware('can:devices.view');
            Route::patch('devices/{device}', [DeviceController::class, 'update'])->middleware('can:devices.manage');
            Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke'])->middleware('can:devices.manage');
            Route::post('devices/{device}/restore', [DeviceController::class, 'restore'])->middleware('can:devices.manage');

            Route::middleware('can:settings.manage')->prefix('settings')->group(function (): void {
                Route::get('/', [SettingsController::class, 'show']);
                Route::put('restaurant', [SettingsController::class, 'updateRestaurant']);
                Route::put('vouchers', [SettingsController::class, 'updateVoucherSettings'])->middleware('module:vouchers');
                // Decoding and re-encoding an image is expensive.
                Route::post('logo', [LogoController::class, 'store'])->middleware('throttle:10,1,logo');
                Route::delete('logo', [LogoController::class, 'destroy']);
                Route::get('notification-templates', [NotificationTemplateController::class, 'index']);
                Route::put('notification-templates/{key}', [NotificationTemplateController::class, 'update'])->where('key', '[a-z_]+');
            });

            Route::middleware('can:api_tokens.manage')->group(function (): void {
                Route::get('api-tokens', [ApiTokenController::class, 'index']);
                Route::post('api-tokens', [ApiTokenController::class, 'store']);
                Route::post('api-tokens/{token}/revoke', [ApiTokenController::class, 'revoke'])->whereUuid('token');
            });

            Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit.view');
        });

        // ------------------------------------------------------ platform admin
        Route::prefix('admin')->middleware('can:platform.restaurants.manage')->group(function (): void {
            Route::get('stats', [PlatformController::class, 'stats']);
            Route::get('restaurants', [RestaurantController::class, 'index']);
            Route::post('restaurants', [RestaurantController::class, 'store']);
            // Archived (soft-deleted) restaurants can only be viewed, restored or deleted.
            Route::get('restaurants/{restaurant}', [RestaurantController::class, 'show'])->withTrashed();
            Route::patch('restaurants/{restaurant}', [RestaurantController::class, 'update']);
            Route::put('restaurants/{restaurant}/modules', [RestaurantController::class, 'modules']);
            Route::post('restaurants/{restaurant}/suspend', [RestaurantController::class, 'suspend']);
            Route::post('restaurants/{restaurant}/reactivate', [RestaurantController::class, 'reactivate']);
            Route::post('restaurants/{restaurant}/archive', [RestaurantController::class, 'archive']);
            Route::post('restaurants/{restaurant}/restore', [RestaurantController::class, 'restore'])->withTrashed();
            Route::delete('restaurants/{restaurant}', [RestaurantController::class, 'destroy'])->withTrashed();
            Route::post('restaurants/{restaurant}/invitation', [RestaurantController::class, 'resendOwnerInvitation']);
            Route::post('restaurants/{restaurant}/owners', [RestaurantController::class, 'inviteOwner']);
            Route::post('restaurants/{restaurant}/users/{user}/invitation', [RestaurantController::class, 'resendUserInvitation']);
            Route::get('audit-logs', [PlatformController::class, 'auditLogs'])->middleware('can:platform.audit.view');
            Route::get('security-alerts', [SecurityAlertController::class, 'index'])->middleware('can:platform.audit.view');
            Route::post('security-alerts/{alert}/acknowledge', [SecurityAlertController::class, 'acknowledge'])
                ->where('alert', '[0-9a-hjkmnp-tv-zA-HJKMNP-TV-Z]{26}')->middleware('can:platform.audit.view');
            // Incident response: list and revoke any restaurant's access tokens (audit S2).
            Route::get('api-tokens', [AdminApiTokenController::class, 'index']);
            Route::post('api-tokens/{token}/revoke', [AdminApiTokenController::class, 'revoke'])->whereUuid('token');
            Route::get('system-settings', [PlatformController::class, 'settings'])->middleware('can:platform.settings.manage');
            Route::get('modules', [PlatformController::class, 'modules'])->middleware('can:platform.settings.manage');
            Route::put('system-settings', [PlatformController::class, 'updateSettings'])->middleware('can:platform.settings.manage');
            Route::get('mail', [PlatformController::class, 'mailStatus'])->middleware('can:platform.settings.manage');
            // POS partners (audit L4): the same as `php artisan partner:manage`.
            Route::prefix('partners')->controller(AdminPartnerController::class)->middleware('can:platform.settings.manage')->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store')->middleware('throttle:10,1,admin-partner');
                Route::post('{partner}/key', 'rotate')->whereUuid('partner')->middleware('throttle:10,1,admin-partner');
                Route::post('{partner}/suspend', 'suspend')->whereUuid('partner');
                Route::post('{partner}/activate', 'activate')->whereUuid('partner');
            });
            Route::post('mail/test', [PlatformController::class, 'sendTestMail'])->middleware('can:platform.settings.manage');
        });

        // ------------------------------------------------------ card batches (platform)
        Route::prefix('admin/card-batches')->middleware(['module:cards', 'can:platform.cards.manage'])->controller(AdminCardBatchController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{batch}', 'show')->whereUuid('batch');
            Route::post('{batch}/status', 'status')->whereUuid('batch');
            Route::post('{batch}/release', 'release')->whereUuid('batch');
            Route::post('{batch}/shipment', 'ship')->whereUuid('batch');
            Route::post('{batch}/hold-resolution', 'resolveHold')->whereUuid('batch');
        });

        // ------------------------------------------------------ card orders of the restaurants (platform)
        Route::prefix('admin/card-orders')->middleware(['module:cards', 'can:platform.cards.manage'])->controller(AdminCardOrderController::class)->group(function (): void {
            Route::get('/', 'index');
            Route::post('{order}/accept', 'accept')->whereUuid('order');
            Route::post('{order}/decline', 'decline')->whereUuid('order');
        });

        // ------------------------------------------------------ personalisation station (internal)
        Route::prefix('admin')->middleware(['module:cards', 'can:platform.cards.personalize', 'throttle:presentment'])->group(function (): void {
            Route::get('station/batches', [CardStationController::class, 'batches']);
            Route::post('card-batches/{batch}/personalizations', [CardStationController::class, 'begin'])->whereUuid('batch');
            Route::post('personalizations/{personalization}', [CardStationController::class, 'continue'])
                ->where('personalization', '[0-9A-HJKMNP-TV-Z]{26}');
        });
    });
});

/*
|--------------------------------------------------------------------------
| POS partner API — /api/partner/v1 (decision 2026-10-07)
|--------------------------------------------------------------------------
| A till system redeems vouchers and gift cards of the restaurants that connected it, inside its own app.
| Authorization: Bearer gcpp_… (the partner key: connect restaurants) or Bearer gcpc_… (one restaurant's
| connection token, held by its tills); X-Terminal-Id (the till).
| Documentation for POS companies: docs/partner/.
*/
Route::prefix('partner/v1')->controller(PartnerApiController::class)->group(function (): void {
    Route::middleware(['partner.auth', 'throttle:partner'])->group(function (): void {
        Route::get('me', 'me');
        Route::get('connections', 'connections');
        Route::post('connections', 'connect')->middleware('throttle:partner-connect');
        Route::post('connections/{connection}/token', 'rotateToken')->whereUuid('connection')->middleware('throttle:partner-connect');
    });
    Route::middleware(['partner.auth:connection', 'throttle:partner'])->group(function (): void {
        Route::get('connection', 'connection');
    });
    Route::middleware(['partner.auth:terminal', 'throttle:partner', 'throttle:partner-till', 'module:vouchers'])->group(function (): void {
        Route::post('cards/authentications', 'beginCard')->middleware('module:cards');
        Route::post('cards/authentications/{authentication}', 'completeCard')->where('authentication', '[A-Za-z0-9]{10,64}')->middleware('module:cards');
        Route::post('vouchers/scan', 'scan');
        Route::post('redemptions', 'redeem')->middleware('idempotent');
        Route::get('redemptions/{idempotencyKey}', 'outcome')->where('idempotencyKey', '[A-Za-z0-9._-]{8,96}');
        Route::post('redemptions/{redemption}/cancellation', 'cancel')->whereUuid('redemption');
    });
});

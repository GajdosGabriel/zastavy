<?php

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\CustomerCheckController;
use App\Http\Controllers\Api\PublicDeliveryAddressController;
use App\Http\Controllers\Api\PublicImageController;
use App\Http\Controllers\Api\PublicOrderController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\Dashboard\DashboardController;
use App\Http\Controllers\Api\Dashboard\StaffAlertController;
use App\Http\Controllers\Api\Dashboard\OrderAttachmentController;
use App\Http\Controllers\Api\Dashboard\OrderController;
use App\Http\Controllers\Api\Dashboard\OrderMarkController;
use App\Http\Controllers\Api\Dashboard\OrderProductController;
use App\Http\Controllers\Api\Dashboard\OrderShippingController;
use App\Http\Controllers\Api\Dashboard\OrderReturnController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AttributeFacetController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\SanctumController;
use App\Http\Controllers\Api\ShippingMethodController;
use App\Http\Controllers\Api\SuperAdmin\AnnouncementController as SuperAdminAnnouncementController;
use App\Http\Controllers\Api\SuperAdmin\AttributeController;
use App\Http\Controllers\Api\SuperAdmin\AttributeValueController;
use App\Http\Controllers\Api\SuperAdmin\CategoryController;
use App\Http\Controllers\Api\SuperAdmin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\SuperAdmin\CustomerAddressController;
use App\Http\Controllers\Api\SuperAdmin\CustomerController;
use App\Http\Controllers\Api\SuperAdmin\CustomerExportController;
use App\Http\Controllers\Api\SuperAdmin\CustomerMarkController;
use App\Http\Controllers\Api\SuperAdmin\CustomerOrderController;
use App\Http\Controllers\Api\SuperAdmin\CustomerDuplicateController;
use App\Http\Controllers\Api\SuperAdmin\CustomerReviewController;
use App\Http\Controllers\Api\SuperAdmin\PaymentMethodController as AdminPaymentMethodController;
use App\Http\Controllers\Api\SuperAdmin\ProductController;
use App\Http\Controllers\Api\SuperAdmin\ProductImageController;
use App\Http\Controllers\Api\SuperAdmin\ProductVariantController;
use App\Http\Controllers\Api\SuperAdmin\ShippingMethodController as AdminShippingMethodController;
use App\Http\Controllers\Api\SuperAdmin\ShippingNoticeController;
use App\Http\Controllers\Api\SuperAdmin\CouponSettingsController;
use App\Http\Controllers\Api\SuperAdmin\StockController;
use App\Http\Controllers\Api\SuperAdmin\SystemLogController;
use App\Http\Controllers\Api\SuperAdmin\UserController;
use App\Http\Controllers\Api\SuperAdmin\UserExportController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\DashboardMiddleware;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/verify-email/{uuid}', [UserController::class, 'verifyEmail'])->name('users.verifyEmail');

// Account: odpovede zákazníkov na e-maily k objednávkam (podpísané HMAC).
Route::post('/webhooks/account', \App\Http\Controllers\Api\AccountWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.account');

// Autentifikačné endpointy — throttle proti brute-force útokom.
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/login', [SanctumController::class, 'login'])->name('sanctum.login');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('auth.register');
    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword'])->name('password.forgot');
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])->name('password.reset');
});

Route::get('/user', function (Request $request) {
    return new UserResource($request->user('sanctum'));
});

Route::apiResource('homes', HomeController::class)->only(['index', 'show'])->parameters(['homes' => 'product']);

// Verejný checkout a IČO lookup — throttle proti spamu objednávok a scrapingu kontaktov.
Route::apiResource('checkouts', CheckoutController::class)->only(['show', 'store'])->middleware('throttle:30,1');
Route::get('company-search', [CheckoutController::class, 'search'])->middleware('throttle:30,1')->name('company-search');

// Kontrola vyplnených údajov ešte pred odoslaním formulára. Tie isté pravidlá,
// aké po uložení použije post-kontrola — len tu stihnú chybu zastaviť.
// Nič nezapisuje a nič nečíta z databázy, iba posudzuje poslané hodnoty.
Route::post('customer-check', CustomerCheckController::class)
    ->middleware('throttle:60,1')
    ->name('customer-check');

Route::get('/public-orders/{uuid}', [PublicOrderController::class, 'show'])
    ->middleware('throttle:60,1')
    ->whereUuid('uuid')
    ->name('public-orders.show');

// Zmena adresy doručenia z odkazu v potvrdzovacom e-maile. Prístup stráži
// `delivery_token`, nie uuid — viď PublicDeliveryAddressController.
// Throttle proti hádaniu tokenu.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/public-orders/{uuid}/delivery-address', [PublicDeliveryAddressController::class, 'show'])
        ->whereUuid('uuid')
        ->name('public-orders.delivery-address.show');
    Route::put('/public-orders/{uuid}/delivery-address', [PublicDeliveryAddressController::class, 'update'])
        ->whereUuid('uuid')
        ->name('public-orders.delivery-address.update');
});
// Prílohy verejného detailu — prístup chráni len ťažko uhádnuteľné uuid objednávky,
// rovnako ako samotný detail. Throttle proti hádaniu uuid.
Route::get('/public-orders/{uuid}/attachments/{attachment}', [PublicOrderController::class, 'downloadAttachment'])
    ->middleware('throttle:60,1')
    ->whereUuid('uuid')
    ->whereNumber('attachment')
    ->name('public-orders.attachments.show');

Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
// Stabilná adresa obrázka produktu pre e-maily — viď PublicImageController.
Route::get('/images/{image}', [PublicImageController::class, 'show'])
    ->whereNumber('image')
    ->name('images.show');
Route::get('/attribute-facets', [AttributeFacetController::class, 'index'])->name('attribute-facets.index');
Route::get('/announcements/active', [AnnouncementController::class, 'active'])->name('announcements.active');
Route::get('/shipping-methods', [ShippingMethodController::class, 'index'])->name('shipping-methods.index');
Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
Route::post('/coupons/validate', [CouponController::class, 'validate'])
    ->middleware('throttle:20,1')
    ->name('coupons.validate');

Route::middleware(['auth:sanctum', DashboardMiddleware::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('/catalog-variants', function (Request $request) {
        abort_unless($request->user()?->isStaff(), 403);

        $products = \App\Models\Product::query()
            ->with(['variants' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'vat', 'unit_value', 'published', 'made_to_order']);

        return response()->json([
            'data' => $products->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'vat' => $product->vat,
                'unit_value' => $product->unit_value,
                'published' => (bool) $product->published,
                'made_to_order' => (bool) $product->made_to_order,
                'variants' => $product->variants->map(fn ($variant) => [
                    'id' => $variant->id,
                    'product_id' => $variant->product_id,
                    'code' => $variant->code,
                    'name' => $variant->name,
                    'price' => $variant->price,
                    'sale_price' => $variant->sale_price,
                    'active_price' => $variant->active_price,
                    'min_order' => $variant->min_order,
                    'is_default' => (bool) $variant->is_default,
                    'published' => (bool) $variant->published,
                    'quantity' => $variant->quantity,
                ])->values(),
            ])->values(),
        ]);
    })->name('catalog-variants.index');
    Route::get('/dashboard/notifications', [DashboardController::class, 'notifications'])->name('dashboard.notifications');
    Route::get('/dashboard/alerts', [StaffAlertController::class, 'index'])->name('dashboard.alerts.index');
    Route::post('/dashboard/alerts/read-all', [StaffAlertController::class, 'readAll'])->name('dashboard.alerts.read-all');
    Route::post('/dashboard/alerts/{id}/read', [StaffAlertController::class, 'read'])->whereUuid('id')->name('dashboard.alerts.read');
    Route::get('/orders/statistics', [OrderController::class, 'statistics'])->name('orders.statistics');

    Route::post('orders/{order}/shippings/preview', [OrderShippingController::class, 'preview']);
    Route::get('orders/{order}/emails', [\App\Http\Controllers\Api\Dashboard\OrderEmailController::class, 'index'])->name('orders.emails.index');
    Route::post('orders/{order}/emails/preview', [\App\Http\Controllers\Api\Dashboard\OrderEmailController::class, 'preview'])->name('orders.emails.preview');
    Route::post('orders/{order}/emails', [\App\Http\Controllers\Api\Dashboard\OrderEmailController::class, 'store'])
        ->middleware('throttle:10,1')->name('orders.emails.store');
    Route::get('orders/{order}/emails/{email}', [\App\Http\Controllers\Api\Dashboard\OrderEmailController::class, 'show'])
        ->whereNumber('email')->name('orders.emails.show');
    Route::post('orders/{order}/customer-tax-ids', \App\Http\Controllers\Api\Dashboard\OrderCustomerTaxIdController::class)
        ->middleware('throttle:30,1')
        ->name('orders.customer-tax-ids');
    Route::apiResources([
        'orders' => OrderController::class,
        'orders.shippings' => OrderShippingController::class,
        'orders.marks' => OrderMarkController::class,
        'orders.orderProducts' => OrderProductController::class,
    ]);

    Route::apiResource('orders.attachments', OrderAttachmentController::class)
        ->only(['index', 'store', 'show', 'destroy']);

    Route::apiResource('orders.returns', OrderReturnController::class)
        ->parameters(['returns' => 'orderReturn']);
    Route::post('orders/{order}/returns/{orderReturn}/process', [OrderReturnController::class, 'process'])->name('orders.returns.process');
    Route::post('orders/{order}/returns/{orderReturn}/cancel', [OrderReturnController::class, 'cancel'])->name('orders.returns.cancel');

    Route::post('/logout', [SanctumController::class, 'logout'])->name('sanctum.logout');
});

Route::middleware(['auth:sanctum', AdminMiddleware::class])->group(function () {
    Route::post('email-order-preview', \App\Http\Controllers\Api\SuperAdmin\EmailOrderController::class)->middleware('throttle:5,1');
    Route::get('email-order-drafts', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'index'])->name('email-order-drafts.index');
    Route::get('email-order-drafts/{draft}', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'show'])->name('email-order-drafts.show');
    Route::patch('email-order-drafts/{draft}', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'update'])->name('email-order-drafts.update');
    Route::get('email-order-drafts/{draft}/targets', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'targets'])->name('email-order-drafts.targets');
    Route::post('email-order-drafts/{draft}/link', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'link'])->name('email-order-drafts.link');
    Route::post('email-order-drafts/{draft}/quote', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'quote'])->name('email-order-drafts.quote');
    Route::post('email-order-drafts/{draft}/retry', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'retry'])
        ->middleware('throttle:5,1')->name('email-order-drafts.retry');
    Route::get('email-order-drafts/{draft}/attachments/{attachment}', [\App\Http\Controllers\Api\SuperAdmin\EmailOrderDraftController::class, 'attachment'])
        ->whereNumber('attachment')->name('email-order-drafts.attachments.show');
    Route::post('/product/{product}/image/reorder', [ProductImageController::class, 'reorder'])->name('product.image.reorder');

    // Musí byť pred apiResource('stocks'), inak by "summary" pohltilo {stock}.
    Route::get('stocks/receipts', [\App\Http\Controllers\Api\SuperAdmin\StockReceiptController::class, 'index'])->name('stocks.receipts.index');
    Route::post('stocks/receipts', [\App\Http\Controllers\Api\SuperAdmin\StockReceiptController::class, 'store'])->name('stocks.receipts.store');
    Route::get('stocks/receipts/{receipt}', [\App\Http\Controllers\Api\SuperAdmin\StockReceiptController::class, 'show'])->name('stocks.receipts.show');
    Route::post('stocks/receipts/{receipt}/cancel', [\App\Http\Controllers\Api\SuperAdmin\StockReceiptController::class, 'cancel'])->name('stocks.receipts.cancel');
    Route::get('stocks/summary', [StockController::class, 'summary'])->name('stocks.summary');
    Route::get('stocks/variants', [StockController::class, 'variants'])->name('stocks.variants');
    Route::get('stocks/summary/{variantId}', [StockController::class, 'variantSummary'])
        ->whereNumber('variantId')
        ->name('stocks.summary.variant');

    // Musí byť pred apiResource('customers'), inak by "export" pohltilo {customer}.
    Route::get('customers/export/attributes', [CustomerExportController::class, 'attributes'])->name('customers.export.attributes');
    Route::get('customers/export', [CustomerExportController::class, 'export'])->name('customers.export');

    // Duplicity — musí byť pred apiResource('customers'), inak by "duplicates"
    // pohltilo {customer}.
    Route::get('customers/duplicates', [CustomerDuplicateController::class, 'index'])->name('customers.duplicates.index');
    Route::post('customers/{customer}/merge', [CustomerDuplicateController::class, 'store'])->name('customers.duplicates.store');

    // Post-kontrola údajov zákazníka (viď App\Services\Customers\CustomerReviewService).
    Route::get('customers/{customer}/review', [CustomerReviewController::class, 'show'])->name('customers.review.show');
    Route::post('customers/{customer}/review', [CustomerReviewController::class, 'store'])->name('customers.review.store');
    Route::post('customers/{customer}/review/revert', [CustomerReviewController::class, 'revert'])->name('customers.review.revert');
    Route::delete('customers/{customer}/review', [CustomerReviewController::class, 'destroy'])->name('customers.review.destroy');

    // Adresár doručovacích adries zákazníka. Verejný košík ho nečíta — cudzie
    // adresy sa podľa IČO vydávať nesmú (GDPR), rovnako ako kontaktné údaje.
    Route::apiResource('customers.addresses', CustomerAddressController::class)
        ->parameters(['addresses' => 'address'])
        ->only(['index', 'store', 'update', 'destroy']);

    Route::apiResources([
        'categories' => CategoryController::class,
        'customers' => CustomerController::class,
        'customers.marks' => CustomerMarkController::class,
        'customers.order' => CustomerOrderController::class,
        'stocks' => StockController::class,
        'announcements' => SuperAdminAnnouncementController::class,
        'product.image' => ProductImageController::class,
        'shippings.notices' => ShippingNoticeController::class,
    ]);

    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::get('users/export/attributes', [UserExportController::class, 'attributes'])->name('users.export.attributes');
    Route::get('users/export', [UserExportController::class, 'export'])->name('users.export');
    Route::apiResource('users', UserController::class)->only(['index', 'show', 'update', 'store']);
    Route::post('products/{id}/restore', [ProductController::class, 'restore'])
        ->whereNumber('id')
        ->name('products.restore');
    Route::apiResource('products', ProductController::class)->except(['show']);

    // Taxonómia vlastností a varianty produktu.
    Route::apiResource('attributes', AttributeController::class);
    Route::apiResource('attributes.values', AttributeValueController::class)
        ->parameters(['values' => 'value'])
        ->except(['show']);
    Route::apiResource('products.variants', ProductVariantController::class)
        ->parameters(['variants' => 'variant']);

    Route::prefix('admin')->group(function () {
        Route::get('system-logs', [SystemLogController::class, 'index'])->name('admin.system-logs.index');
        Route::get('system-logs/{systemLog}', [SystemLogController::class, 'show'])->whereNumber('systemLog')->name('admin.system-logs.show');
        Route::apiResource('shipping-methods', AdminShippingMethodController::class)->except(['show', 'create', 'edit'])->names('admin.shipping-methods');
        Route::post('shipping-methods/{id}/restore', [AdminShippingMethodController::class, 'restore'])->name('admin.shipping-methods.restore');
        Route::apiResource('payment-methods', AdminPaymentMethodController::class)->except(['show', 'create', 'edit'])->names('admin.payment-methods');
        Route::post('payment-methods/{id}/restore', [AdminPaymentMethodController::class, 'restore'])->name('admin.payment-methods.restore');
        Route::apiResource('coupons', AdminCouponController::class)->except(['show', 'create', 'edit'])->names('admin.coupons');
        Route::post('coupons/{id}/restore', [AdminCouponController::class, 'restore'])->name('admin.coupons.restore');
        Route::get('coupon-settings', [CouponSettingsController::class, 'show'])->name('admin.coupon-settings.show');
        Route::put('coupon-settings', [CouponSettingsController::class, 'update'])->name('admin.coupon-settings.update');
    });
});


// Rozvoj predaja: verejné odkazy vyžadujú samostatný token v hlavičke.
Route::get('catalog-categories', function () {
 return \App\Models\Category::whereHas('products', fn($q)=>$q->where('published',true))->orderBy('name')->get(['id','name','slug']);
});
Route::middleware('throttle:30,1,sales-public:')->group(function(){
 Route::get('public-orders/{uuid}/reorder',[\App\Http\Controllers\Api\ReorderController::class,'publicShow']);
 Route::post('quote-requests',[\App\Http\Controllers\Api\SalesQuoteController::class,'store'])->middleware('throttle:5,1,quote-requests:');
 Route::get('public-quotes/{uuid}',[\App\Http\Controllers\Api\SalesQuoteController::class,'publicShow']);
 Route::post('public-quotes/{uuid}/accept',[\App\Http\Controllers\Api\SalesQuoteController::class,'accept']);
 Route::get('public-quotes/{uuid}/files/{attachment}',[\App\Http\Controllers\Api\SalesQuoteController::class,'file']);
 Route::get('public-quotes/{uuid}/pdf',[\App\Http\Controllers\Api\SalesQuoteController::class,'publicPdf']);
 Route::post('public-quotes/{uuid}/messages',[\App\Http\Controllers\Api\SalesQuoteController::class,'publicMessage'])->middleware('throttle:5,1,quote-messages:');
 Route::post('public-quotes/{uuid}/reject',[\App\Http\Controllers\Api\SalesQuoteController::class,'reject']);
 Route::get('public-artworks/{uuid}',[\App\Http\Controllers\Api\ProductionController::class,'publicShow']);
 Route::post('public-artworks/{uuid}/decision',[\App\Http\Controllers\Api\ProductionController::class,'decision']);
 Route::get('public-artworks/{uuid}/files/{version}',[\App\Http\Controllers\Api\ProductionController::class,'file']);
 Route::post('public-artworks/{uuid}/messages',[\App\Http\Controllers\Api\ProductionController::class,'publicMessage'])->middleware('throttle:5,1,order-messages:');
 Route::get('public-artworks/{uuid}/messages/{message}/files/{attachment}',[\App\Http\Controllers\Api\ProductionController::class,'messageFile'])->whereNumber(['message','attachment']);
});
Route::middleware(['auth:sanctum',DashboardMiddleware::class])->group(function(){
 Route::get('orders/{order}/reorder',[\App\Http\Controllers\Api\ReorderController::class,'show']);
 Route::get('sales-quotes',[\App\Http\Controllers\Api\SalesQuoteController::class,'index']);
 Route::get('sales-quotes/{quote}',[\App\Http\Controllers\Api\SalesQuoteController::class,'show']);
 Route::post('sales-quotes',[\App\Http\Controllers\Api\SalesQuoteController::class,'create']);
 Route::put('sales-quotes/{quote}',[\App\Http\Controllers\Api\SalesQuoteController::class,'update']);
 Route::delete('sales-quotes/{quote}/draft',[\App\Http\Controllers\Api\SalesQuoteController::class,'discardDraft']);
 Route::get('sales-quotes/{quote}/pdf',[\App\Http\Controllers\Api\SalesQuoteController::class,'pdf']);
 Route::post('sales-quotes/{quote}/messages',[\App\Http\Controllers\Api\SalesQuoteController::class,'message']);
 Route::post('sales-quotes/{quote}/offer',[\App\Http\Controllers\Api\SalesQuoteController::class,'offer']);
 Route::post('sales-quotes/{quote}/share',[\App\Http\Controllers\Api\SalesQuoteController::class,'share']);
 Route::post('sales-quotes/{quote}/withdraw',[\App\Http\Controllers\Api\SalesQuoteController::class,'withdraw']);
 Route::get('production',[\App\Http\Controllers\Api\ProductionController::class,'index']);
 Route::get('orders/{order}/production',[\App\Http\Controllers\Api\ProductionController::class,'show']);
 Route::put('orders/{order}/production',[\App\Http\Controllers\Api\ProductionController::class,'update']);
 Route::post('orders/{order}/artworks',[\App\Http\Controllers\Api\ProductionController::class,'upload']);
 Route::post('orders/{order}/artworks/share',[\App\Http\Controllers\Api\ProductionController::class,'share']);
 Route::post('orders/{order}/messages',[\App\Http\Controllers\Api\ProductionController::class,'message']);
 Route::get('order-messages/unread',[\App\Http\Controllers\Api\ProductionController::class,'unread']);
 Route::apiResource('message-templates',\App\Http\Controllers\Api\MessageTemplateController::class)->except(['show']);
});

// Odkazy z kampaní odoslaných ešte zo zastáv – emailing beží v Accounte.
Route::match(['get', 'post'], 'emailing/unsubscribe/{token}', [\App\Http\Controllers\Api\EmailingRedirectController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->withoutMiddleware([\App\Http\Middleware\EnsureAccountIsActive::class])->name('emailing.unsubscribe');
Route::get('emailing/link/{token}', [\App\Http\Controllers\Api\EmailingRedirectController::class, 'click'])->where('token', '[A-Za-z0-9]{64}')->withoutMiddleware([\App\Http\Middleware\EnsureAccountIsActive::class, \App\Http\Middleware\AuthTokenFromCookie::class])->name('emailing.click');
Route::get('emailing/image/{token}.gif', [\App\Http\Controllers\Api\EmailingRedirectController::class, 'open'])->where('token', '[A-Za-z0-9]{64}')->withoutMiddleware([\App\Http\Middleware\EnsureAccountIsActive::class, \App\Http\Middleware\AuthTokenFromCookie::class])->name('emailing.open');

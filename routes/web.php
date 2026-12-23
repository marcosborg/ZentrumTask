<?php

use App\Http\Controllers\AppAuthController;
use App\Http\Controllers\AppCandidateApplicationController;
use App\Http\Controllers\AppContactController;
use App\Http\Controllers\AppDeviceTokenController;
use App\Http\Controllers\AppFrontpageDataController;
use App\Http\Controllers\AppKanbanController;
use App\Http\Controllers\AppOpsController;
use App\Http\Controllers\AppVehicleHandoverProcedureController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CandidateApplicationController;
use App\Http\Controllers\DriverMessageWhatsAppController;
use App\Http\Controllers\MediaProxyController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TeslaController;
use App\Http\Controllers\WebsiteChatController;
use App\Http\Controllers\WebsiteController;
use App\Models\DriverSettlement;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', [WebsiteController::class, 'index']);
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::redirect('/login', '/admin/login')->name('login');
Route::middleware('auth')->get('/admin/driver-messages/{delivery}/whatsapp', DriverMessageWhatsAppController::class)
    ->name('driver-messages.whatsapp');
Route::options('/app/auth/login', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Requested-With, Accept',
]));
Route::post('/app/auth/login', [AppAuthController::class, 'login'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:20,1')
    ->name('app.auth.login');
Route::options('/app/auth/logout', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Requested-With, Accept',
]));
Route::post('/app/auth/logout', [AppAuthController::class, 'logout'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:20,1')
    ->name('app.auth.logout');
Route::options('/app/kanban/{path?}', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
    'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Requested-With, Accept',
]))->where('path', '.*');
Route::options('/app/ops/{path?}', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'GET, POST, PATCH, DELETE, OPTIONS',
    'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Requested-With, Accept',
]))->where('path', '.*');
Route::options('/app/devices/{path?}', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Requested-With, Accept',
]))->where('path', '.*');
Route::get('/app/kanban', [AppKanbanController::class, 'index'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.index');
Route::get('/app/kanban/search', [AppKanbanController::class, 'search'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.search');
Route::get('/app/ops/overview', [AppOpsController::class, 'overview'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.ops.overview');
Route::get('/app/ops/vehicle-handovers', [AppVehicleHandoverProcedureController::class, 'index'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.ops.vehicle-handovers.index');
Route::post('/app/ops/vehicle-handovers', [AppVehicleHandoverProcedureController::class, 'store'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('app.ops.vehicle-handovers.store');
Route::post('/app/ops/vehicle-handovers/draft', [AppVehicleHandoverProcedureController::class, 'storeDraft'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:30,1')->name('app.ops.vehicle-handovers.draft.store');
Route::patch('/app/ops/vehicle-handovers/{vehicleHandoverProcedure}/draft', [AppVehicleHandoverProcedureController::class, 'updateDraft'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1')->name('app.ops.vehicle-handovers.draft.update');
Route::post('/app/ops/vehicle-handovers/{vehicleHandoverProcedure}/media', [AppVehicleHandoverProcedureController::class, 'storeDraftMedia'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1')->name('app.ops.vehicle-handovers.draft.media');
Route::post('/app/ops/vehicle-handovers/{vehicleHandoverProcedure}/complete', [AppVehicleHandoverProcedureController::class, 'complete'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:30,1')->name('app.ops.vehicle-handovers.complete');
Route::delete('/app/ops/vehicle-handovers/{vehicleHandoverProcedure}/draft', [AppVehicleHandoverProcedureController::class, 'destroyDraft'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:30,1')->name('app.ops.vehicle-handovers.draft.destroy');
Route::post('/app/ops/vehicle-handovers/media', [AppVehicleHandoverProcedureController::class, 'storeMedia'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.ops.vehicle-handovers.media.store');
Route::get('/app/ops/vehicle-handovers/{vehicleHandoverProcedure}', [AppVehicleHandoverProcedureController::class, 'show'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.ops.vehicle-handovers.show');
Route::post('/app/devices/register', [AppDeviceTokenController::class, 'store'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('app.devices.register');
Route::post('/app/devices/unregister', [AppDeviceTokenController::class, 'destroy'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('app.devices.unregister');
Route::get('/app/kanban/tasks/{task}', [AppKanbanController::class, 'show'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.tasks.show');
Route::post('/app/kanban/tasks/{task}/comments', [AppKanbanController::class, 'addComment'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.tasks.comments');
Route::post('/app/kanban/tasks/{task}/move', [AppKanbanController::class, 'move'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.tasks.move');
Route::delete('/app/kanban/tasks/{task}', [AppKanbanController::class, 'destroy'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.tasks.destroy');
Route::post('/app/kanban/tasks/{task}/restore', [AppKanbanController::class, 'restore'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.tasks.restore');
Route::post('/app/kanban/contacts', [AppKanbanController::class, 'storeContact'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('app.kanban.contacts.store');
Route::options('/app/frontpage', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'GET, OPTIONS',
    'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With',
]));
Route::get('/app/frontpage', AppFrontpageDataController::class)->name('app.frontpage');
Route::options('/app/contact', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, Accept',
]));
Route::post('/app/contact', AppContactController::class)
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('app.contact.submit');
Route::get('/frota', [WebsiteController::class, 'listVehicles'])->name('vehicle.index');
Route::view('/slot', 'website.slot')->name('slot.show');
Route::get('/frota/{vehicle}/{slug?}', [WebsiteController::class, 'showVehicle'])->name('vehicle.show');
Route::options('/app/candidatura', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, Accept',
]));
Route::options('/app/candidatura/{path}', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, Accept',
]))->where('path', '.*');
Route::get('/app/candidatura', [AppCandidateApplicationController::class, 'show'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('app.candidatura.show');
Route::post('/app/candidatura/save', [AppCandidateApplicationController::class, 'save'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('app.candidatura.save');
Route::post('/app/candidatura/submit', [AppCandidateApplicationController::class, 'submit'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('app.candidatura.submit');
Route::post('/app/candidatura/upload', [AppCandidateApplicationController::class, 'upload'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('app.candidatura.upload');
Route::options('/app/chat/{path}', fn () => response('', 204, [
    'Access-Control-Allow-Origin' => '*',
    'Access-Control-Allow-Methods' => 'POST, OPTIONS',
    'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, Accept',
]))->where('path', '.*');
Route::post('/app/chat/session', [WebsiteChatController::class, 'start'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('app.chat.session');
Route::post('/app/chat/message', [WebsiteChatController::class, 'message'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('app.chat.message');
Route::get('/publicidade', [\App\Http\Controllers\AdvertisingController::class, 'index'])->name('ads.index');
Route::get('/publicidade/media-kit', [\App\Http\Controllers\AdvertisingController::class, 'index'])->name('ads.kit');
Route::post('/publicidade/proposta', [\App\Http\Controllers\AdvertisingController::class, 'store'])->middleware('throttle:5,1')->name('ads.store');
Route::get('/admin/publicidade/anexos/{attachment}', function (\App\Models\TaskAttachment $attachment) {
    abort_unless(auth()->user()->canAccessPanel(filament()->getPanel('admin')) && in_array($attachment->disk, ['local', config('filesystems.advertising_disk')], true) && str_starts_with($attachment->path, 'advertising/') && $attachment->task?->board?->slug === 'zentrum-ads', 403);

    return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
})->middleware('auth')->name('ads.attachment');
Route::view('/publicidade/privacidade', 'website.advertising-privacy')->name('ads.privacy');
Route::view('/publicidade/obrigado', 'website.advertising-thanks')->name('ads.thanks');

Route::post('/contact', [WebsiteController::class, 'storeContact'])->name('contact.submit');
Route::get('/cms/{page}/{slug?}', [WebsiteController::class, 'showCms'])->name('cms.show');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{blogPost}/{slug?}', [BlogController::class, 'show'])->name('blog.show');

Route::get('/reserva', [CandidateApplicationController::class, 'show'])->name('reserva.show');
Route::post('/reserva/save', [CandidateApplicationController::class, 'save'])->name('reserva.save');
Route::post('/reserva/submit', [CandidateApplicationController::class, 'submit'])->name('reserva.submit');
Route::post('/reserva/upload', [CandidateApplicationController::class, 'upload'])->name('reserva.upload');
Route::get('/payments/ifthenpay/reserva/callback', [CandidateApplicationController::class, 'paymentCallback'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('payments.ifthenpay.reserva.callback');

Route::get('/candidatura', function () {
    $query = request()->query();

    return redirect()->route('reserva.show', $query);
})->name('candidatura.show');
Route::post('/candidatura/save', [CandidateApplicationController::class, 'save'])->name('candidatura.save');
Route::post('/candidatura/submit', [CandidateApplicationController::class, 'submit'])->name('candidatura.submit');
Route::post('/candidatura/upload', [CandidateApplicationController::class, 'upload'])->name('candidatura.upload');
Route::post('/chat/session', [WebsiteChatController::class, 'start'])
    ->middleware('throttle:30,1')
    ->name('website.chat.session');
Route::post('/chat/message', [WebsiteChatController::class, 'message'])
    ->middleware('throttle:30,1')
    ->name('website.chat.message');

Route::get('/media-proxy/{uuid}/{conversion?}', [MediaProxyController::class, 'show'])
    ->whereUuid('uuid')
    ->where('conversion', '[A-Za-z0-9_-]+')
    ->name('media.proxy');

Route::middleware(['auth'])->get('/admin/driver-settlements/{driverSettlement}/recibo-verde', function (DriverSettlement $driverSettlement) {
    abort_unless($driverSettlement->operation === 'rental' || config('slots.enabled'), 403);
    $path = $driverSettlement->green_receipt_path;
    $disk = Storage::disk(config('filesystems.settlement_receipts_disk', 'local'));

    abort_if(! $path || ! $disk->exists($path), 404);

    if (request()->boolean('preview')) {
        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    return $disk->download($path, basename($path));
})->name('driver-settlements.green-receipt.download');

Route::middleware(['auth'])->get('/admin/ajustes/exemplo.csv', function () {
    $content = implode("\n", [
        'motorista,data,valor,descricao,categoria,semanas',
        '"driver@example.com",2026-02-03,"50,00","Caucao semana 1",caucao,4',
        '"CODIGO123",2026-02-03,"15,00","Acerto lavagem",acerto,',
    ]);

    return response()->streamDownload(function () use ($content): void {
        echo $content;
    }, 'exemplo-ajustes.csv', [
        'Content-Type' => 'text/csv; charset=UTF-8',
    ]);
})->name('driver-adjustments.sample');

Route::middleware(['auth'])->get('/admin/km-semanais/exemplo.csv', function () {
    $content = implode("\n", [
        'matricula,km_total',
        '"11-AA-22",152340',
        '"33-BB-44",98320',
    ]);

    return response()->streamDownload(function () use ($content): void {
        echo $content;
    }, 'exemplo-km-semanais.csv', [
        'Content-Type' => 'text/csv; charset=UTF-8',
    ]);
})->name('weekly-km.sample');

Route::middleware(['auth'])->prefix('admin/tesla')->name('admin.tesla.')->group(function (): void {
    Route::get('/callback', [TeslaController::class, 'callback'])->name('callback');
    Route::post('/sync-vehicles', [TeslaController::class, 'syncVehicles'])->name('syncVehicles');
});

Route::get('/api/tesla/connect', [TeslaController::class, 'redirectToTesla'])
    ->middleware('auth')
    ->name('tesla.connect');
Route::get('/api/tesla/callback', [TeslaController::class, 'callback'])->name('tesla.callback');

Route::prefix('aluguer-carrinhas')->name('van-rentals.')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\VanRentalController::class, 'index'])->name('index');
    Route::get('/{van}/disponibilidade', [\App\Http\Controllers\VanRentalController::class, 'availability'])->middleware('throttle:120,1')->name('availability');
    Route::get('/{van}/estimativa', [\App\Http\Controllers\VanRentalController::class, 'quote'])->middleware('throttle:60,1')->name('quote');
    Route::post('/{van}/pedidos', [\App\Http\Controllers\VanRentalController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::get('/{van}/{slug?}', [\App\Http\Controllers\VanRentalController::class, 'show'])->name('show');
});

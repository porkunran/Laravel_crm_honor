<?php

use App\Integrations\Http\EnquiryFormController;
use App\Integrations\Http\MetaWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Calls from Meta. No session or CSRF: the signature shows who is calling. The limit is far
| above normal traffic, because a refused call is a lead that arrives late.
*/

Route::middleware('throttle:webhooks')->prefix('webhooks')->name('webhooks.')->group(function () {
    Route::get('/{source}', [MetaWebhookController::class, 'verify'])->whereIn('source', ['meta', 'whatsapp'])->name('verify');
    Route::post('/{source}', [MetaWebhookController::class, 'receive'])->whereIn('source', ['meta', 'whatsapp'])->name('receive');
});

/*
| The ready-made enquiry form, shown inside other websites. Browsers block our cookies there, so it
| has no session: a signed token in the page takes the place of the CSRF check.
*/
Route::middleware('throttle:public-api')->group(function () {
    Route::get('/enquiry-form', [EnquiryFormController::class, 'show'])->name('enquiry-form');
    Route::post('/enquiry-form', [EnquiryFormController::class, 'send']);
});

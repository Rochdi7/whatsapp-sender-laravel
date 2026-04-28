<?php

use App\Http\Controllers\WhatsAppController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WhatsAppController::class, 'page'])->name('wa.page');

// Endpoints used by the Blade UI. CSRF would block JSON POSTs from the page,
// and these endpoints have no cross-origin or external exposure — they run
// only on localhost and drive the local WhatsApp Desktop. Explicitly
// excluded from CSRF in bootstrap/app.php.
Route::post('/start',            [WhatsAppController::class, 'start']);
Route::get ('/status',           [WhatsAppController::class, 'status']);
Route::post('/pause',            [WhatsAppController::class, 'pause']);
Route::post('/resume',           [WhatsAppController::class, 'resume']);
Route::post('/stop',             [WhatsAppController::class, 'stop']);
Route::get ('/campaigns',        [WhatsAppController::class, 'campaigns']);
Route::post('/resume-campaign',  [WhatsAppController::class, 'resumeCampaign']);
Route::get ('/contacted-phones', [WhatsAppController::class, 'contactedPhones']);
Route::delete('/delete-campaign',[WhatsAppController::class, 'deleteCampaign']);
Route::post('/delete-campaign',  [WhatsAppController::class, 'deleteCampaign']);

// Debug: single-shot test-send for diagnostics.
Route::post('/debug/test-send',  [WhatsAppController::class, 'debugTestSend']);

<?php

use App\Integrations\Http\WebsiteLeadController;
use Illuminate\Support\Facades\Route;

Route::post('/leads', WebsiteLeadController::class)->middleware('throttle:public-api')->name('api.leads');

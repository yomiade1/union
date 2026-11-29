<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Core\Actions\RecordCspReport;

Route::get('/', function () {
    return view('welcome');
});

// Browsers send CSP violation reports here without a CSRF token.
Route::post('/csp-report', function (Request $request, RecordCspReport $record) {
    if ((int) $request->header('Content-Length') > 10 * 1024 || strlen($request->getContent()) > 10 * 1024) {
        abort(413);
    }

    $payload = json_decode($request->getContent(), true);
    if (is_array($payload)) {
        $record->handle($payload);
    }

    return response()->noContent();
})->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:csp-report')->name('csp-report');

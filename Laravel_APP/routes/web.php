<?php

use App\Http\Controllers\SecurityEventLabController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::get('security-event-lab', [SecurityEventLabController::class, 'index'])->name('security-event-lab.index');
Route::post('security-event-lab/trigger/{eventType}', [SecurityEventLabController::class, 'trigger'])->name('security-event-lab.trigger');
Route::post('security-event-lab/custom-trigger', [SecurityEventLabController::class, 'customTrigger'])->name('security-event-lab.custom-trigger');
Route::post('security-event-lab/scenario/{scenario}', [SecurityEventLabController::class, 'scenario'])->name('security-event-lab.scenario');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

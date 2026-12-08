<?php

use App\Http\Controllers\Settings\AgentKeyTestController;
use App\Http\Controllers\Settings\AgentSettingController;
use App\Http\Controllers\Settings\AutomaticFollowUpController;
use App\Http\Controllers\Settings\CadenceController;
use App\Http\Controllers\Settings\CompanyKnowledgeController;
use App\Http\Controllers\Settings\CompanyKnowledgeDocumentController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/agent', [AgentSettingController::class, 'edit'])->name('agent.edit');
    Route::put('settings/agent', [AgentSettingController::class, 'update'])->name('agent.update');
    Route::post('settings/agent/test', [AgentKeyTestController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('agent.test');
    Route::put('settings/agent/knowledge', [CompanyKnowledgeController::class, 'update'])->name('agent.knowledge.update');
    Route::post('settings/agent/knowledge/documents', [CompanyKnowledgeDocumentController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('agent.knowledge.documents.store');
    Route::delete('settings/agent/knowledge/documents/{company_knowledge}', [CompanyKnowledgeDocumentController::class, 'destroy'])
        ->name('agent.knowledge.documents.destroy');

    Route::get('settings/cadence', [CadenceController::class, 'edit'])->name('cadence.edit');
    Route::put('settings/cadence', [CadenceController::class, 'update'])->name('cadence.update');
    Route::put('settings/cadence/automation', [AutomaticFollowUpController::class, 'update'])->name('cadence.automation.update');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

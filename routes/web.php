<?php

use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ConversationAttentionController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\ConversationLeadController;
use App\Http\Controllers\ConversationMessageController;
use App\Http\Controllers\ConversationResponseModeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FollowUpBatchController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\LeadAutomaticFollowUpController;
use App\Http\Controllers\LeadCadenceController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PulseWppWebhookController;
use App\Http\Controllers\WhatsAppConnectionController;
use App\Http\Middleware\VerifyPulseWppSignature;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// Called by pulse-wpp, which has no session or CSRF token: the signature is the authentication.
Route::post('webhooks/pulse-wpp', PulseWppWebhookController::class)
    ->withoutMiddleware('web')
    ->middleware(VerifyPulseWppSignature::class)
    ->name('webhooks.pulse-wpp');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('pipeline', [PipelineController::class, 'index'])->name('pipeline.index');

    // Registered before the leads resource so /leads/import isn't captured by leads/{lead}.
    Route::get('leads/import', [LeadImportController::class, 'create'])->name('leads.import.create');
    Route::post('leads/import/preview', [LeadImportController::class, 'preview'])->name('leads.import.preview');
    Route::post('leads/import', [LeadImportController::class, 'store'])->name('leads.import.store');

    Route::delete('leads/bulk-destroy', [LeadController::class, 'bulkDestroy'])->name('leads.bulk-destroy');

    Route::resource('leads', LeadController::class);
    Route::patch('leads/{lead}/notes', [LeadController::class, 'updateNotes'])->name('leads.notes.update');
    Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status.update');
    Route::post('leads/{lead}/cadence', [LeadCadenceController::class, 'store'])->name('leads.cadence.store');
    Route::delete('leads/{lead}/cadence', [LeadCadenceController::class, 'destroy'])->name('leads.cadence.destroy');
    Route::put('leads/{lead}/cadence/automatic', [LeadAutomaticFollowUpController::class, 'update'])->name('leads.cadence.automatic.update');

    Route::resource('message-templates', MessageTemplateController::class)->except('show');

    Route::resource('campaigns', CampaignController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::get('campaigns/{campaign}/progress', [CampaignController::class, 'progress'])->name('campaigns.progress');
    Route::post('campaigns/{campaign}/start', [CampaignController::class, 'start'])->name('campaigns.start');

    Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
    Route::post('follow-ups/batches', [FollowUpBatchController::class, 'store'])->name('follow-ups.batches.store');

    Route::resource('conversations', ConversationController::class)->only(['index', 'show']);
    Route::post('conversations/{conversation}/messages', [ConversationMessageController::class, 'store'])->name('conversations.messages.store');
    Route::put('conversations/{conversation}/response-mode', [ConversationResponseModeController::class, 'update'])->name('conversations.response-mode.update');
    Route::delete('conversations/{conversation}/attention', [ConversationAttentionController::class, 'destroy'])->name('conversations.attention.destroy');
    Route::get('conversations/{conversation}/lead/create', [ConversationLeadController::class, 'create'])->name('conversations.lead.create');
    Route::post('conversations/{conversation}/lead', [ConversationLeadController::class, 'store'])->name('conversations.lead.store');

    Route::get('whatsapp', [WhatsAppConnectionController::class, 'show'])->name('whatsapp.show');
    Route::post('whatsapp/connect', [WhatsAppConnectionController::class, 'connect'])->name('whatsapp.connect');
    Route::post('whatsapp/disconnect', [WhatsAppConnectionController::class, 'disconnect'])->name('whatsapp.disconnect');
});

require __DIR__.'/settings.php';

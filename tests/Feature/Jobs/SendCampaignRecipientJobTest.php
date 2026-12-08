<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\LeadStatus;
use App\Enums\PulseWppErrorCode;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PDOException;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    $this->channel = Mockery::spy();
    Log::shouldReceive('channel')->with('campaigns')->andReturn($this->channel);
});

test('it claims a pending recipient, sends to it, and dispatches the next one with a delay in range', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING, 'delay_min_seconds' => 10, 'delay_max_seconds' => 20]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id, 'content' => 'Olá {nome}!']);
    $lead = Lead::factory()->create(['company_name' => 'Empresa Um']);
    $recipientOne = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id, 'company_name' => 'Empresa Um', 'phone' => '5581999999999']);
    $recipientTwo = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipientOne))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Http::assertSentCount(1);
    expect($recipientOne->fresh()->status)->toBe(CampaignRecipientStatus::SENT);
    expect($recipientOne->fresh()->rendered_content)->toBe('Olá Empresa Um!');
    expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);

    Queue::assertPushed(SendCampaignRecipientJob::class, function ($job) use ($recipientTwo) {
        return $job->recipient->is($recipientTwo)
            && $job->delay >= 10 && $job->delay <= 20;
    });
});

test('it falls back to the recipient snapshot when the Lead has been deleted', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id, 'content' => 'Olá {nome}!']);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => null, 'company_name' => 'Empresa Snapshot', 'phone' => '5581999999999']);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    expect($recipient->fresh()->rendered_content)->toBe('Olá Empresa Snapshot!');
    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::SENT);
});

test('when no pending recipients remain, the campaign finalizes to completed with completed_at set', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    $fresh = $campaign->fresh();
    expect($fresh->status)->toBe(CampaignStatus::COMPLETED);
    expect($fresh->completed_at)->not->toBeNull();
});

test('a claim on a recipient that is no longer pending sends nothing and dispatches nothing', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PROCESSING);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
});

test('a concurrent claim on the same recipient loses the race and sends nothing', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    CampaignRecipient::query()->whereKey($recipient->id)->update(['status' => CampaignRecipientStatus::PROCESSING]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PROCESSING);
});

test('a non-auth error marks the recipient failed with the stable error code and dispatches the next recipient', function (string $code, int $status) {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => $code, 'message' => "error: {$code}"],
    ], $status)]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipientOne = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    $recipientTwo = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipientOne))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    expect($recipientOne->fresh()->status)->toBe(CampaignRecipientStatus::FAILED);
    expect($recipientOne->fresh()->error_code)->toBe(PulseWppErrorCode::from($code));
    expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($recipientTwo));
})->with([
    ['UNAUTHORIZED', 401],
    ['INVALID_REQUEST', 400],
    ['WHATSAPP_NOT_CONNECTED', 409],
    ['MESSAGE_SEND_FAILED', 502],
    ['PROVIDER_UNAVAILABLE', 503],
    ['INTERNAL_ERROR', 500],
]);

test('a WHATSAPP_AUTH_REQUIRED error aborts the run, marking the claimed and still-pending recipients failed', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => 'WHATSAPP_AUTH_REQUIRED', 'message' => 'error: WHATSAPP_AUTH_REQUIRED'],
    ], 401)]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipientOne = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    $recipientTwo = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipientOne))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Http::assertSentCount(1);
    expect($recipientOne->fresh()->status)->toBe(CampaignRecipientStatus::FAILED);
    expect($recipientOne->fresh()->error_code)->toBe(PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED);
    expect($recipientTwo->fresh()->status)->toBe(CampaignRecipientStatus::FAILED);
    expect($recipientTwo->fresh()->error_code)->toBe(PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::FAILED);
    expect($campaign->fresh()->completed_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('it retries a transient SQLite lock error when recording the outcome, then succeeds', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    $attempts = 0;
    CampaignRecipient::updating(function () use (&$attempts) {
        $attempts++;

        if ($attempts === 1) {
            throw new QueryException('sqlite', 'update "campaign_recipients" ...', [], new PDOException('database is locked'));
        }
    });

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    CampaignRecipient::flushEventListeners();

    expect($attempts)->toBe(2);
    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::SENT);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::COMPLETED);
});

test('it logs campaign.recipient.outcome_write_failed when the database stays locked while recording the outcome', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    CampaignRecipient::updating(function (CampaignRecipient $model) {
        throw new QueryException('sqlite', 'update "campaign_recipients" ...', [], new PDOException('database is locked'));
    });

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    CampaignRecipient::flushEventListeners();

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PROCESSING);
    $this->channel->shouldHaveReceived('error')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.outcome_write_failed'
            && $context['campaign_id'] === $campaign->id
            && $context['user_id'] === $campaign->user_id
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['exception'] instanceof QueryException
    );
});

test('a claim that affects zero rows logs campaign.recipient.claim_missed and sends nothing', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Http::assertNothingSent();
    $this->channel->shouldHaveReceived('info')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.claim_missed'
            && $context['campaign_id'] === $campaign->id
            && $context['user_id'] === $campaign->user_id
            && $context['campaign_recipient_id'] === $recipient->id
    );
});

test('a job that fails outright marks its own recipient failed, logs the exception, and finalizes the campaign when nothing else is pending', function () {
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);
    $exception = new RuntimeException('boom');

    (new SendCampaignRecipientJob($recipient))->failed($exception);

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::FAILED);
    expect($recipient->fresh()->error_code)->toBe(PulseWppErrorCode::INTERNAL_ERROR);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::FAILED);
    expect($campaign->fresh()->completed_at)->not->toBeNull();
    $this->channel->shouldHaveReceived('error')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.job_failed'
            && $context['campaign_id'] === $campaign->id
            && $context['user_id'] === $campaign->user_id
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['exception'] === $exception
    );
});

test('a job that fails outright continues the chain when another recipient is still pending', function () {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipientOne = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);
    $recipientTwo = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipientOne))->failed(new RuntimeException('boom'));

    expect($recipientOne->fresh()->status)->toBe(CampaignRecipientStatus::FAILED);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($recipientTwo));
});

test('a job that fails outright on an already-resolved recipient updates nothing and does not finalize the campaign again', function (CampaignRecipientStatus $status) {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => $status]);

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    expect($recipient->fresh()->status)->toBe($status);
    expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
    Queue::assertNothingPushed();
})->with([CampaignRecipientStatus::SENT, CampaignRecipientStatus::FAILED]);

test('a job that fails before claiming its recipient re-dispatches that same recipient with a delay in range', function () {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING, 'delay_min_seconds' => 10, 'delay_max_seconds' => 20]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('database is locked'));

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PENDING);
    Queue::assertCount(1);
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($recipient)
        && $job->delay >= 10 && $job->delay <= 20);
    $this->channel->shouldHaveReceived('warning')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.requeued'
            && $context['campaign_id'] === $campaign->id
            && $context['user_id'] === $campaign->user_id
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['requeue_count'] === 1
    );
});

test('a job that fails before claiming its recipient does not re-dispatch once the campaign stopped running', function () {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::FAILED]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PENDING);
    Queue::assertNothingPushed();
});

test('a job stops re-dispatching its unclaimed recipient after three attempts', function () {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipient, 3))->failed(new RuntimeException('boom'));

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::PENDING);
    Queue::assertNothingPushed();
    $this->channel->shouldHaveReceived('error')->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.requeue_exhausted'
            && $context['campaign_id'] === $campaign->id
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['requeue_count'] === 3
    );
});

test('it retries the re-dispatch when the queue database is locked', function () {
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    $attempts = 0;
    Bus::shouldReceive('dispatch')->twice()->andReturnUsing(function () use (&$attempts) {
        if (++$attempts === 1) {
            throw new QueryException('sqlite', 'insert into "jobs" ...', [], new PDOException('database is locked'));
        }
    });

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    $this->channel->shouldHaveReceived('warning')->once()->withArgs(
        fn (string $event) => $event === 'campaign.recipient.requeued'
    );
});

test('it logs campaign.recipient.requeue_failed when the re-dispatch cannot be written', function () {
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    Bus::shouldReceive('dispatch')->times(3)->andThrow(
        new QueryException('sqlite', 'insert into "jobs" ...', [], new PDOException('database is locked'))
    );

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    $this->channel->shouldHaveReceived('error')->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.requeue_failed'
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['exception'] instanceof QueryException
    );
    $this->channel->shouldNotHaveReceived('warning');
});

test('when some recipients failed and at least one sent, the campaign finalizes to partial', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);
    $lastRecipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($lastRecipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    $fresh = $campaign->fresh();
    expect($fresh->status)->toBe(CampaignStatus::PARTIAL);
    expect($fresh->completed_at)->not->toBeNull();
});

test('when every recipient ends up failed, the campaign finalizes to failed with completed_at set', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => 'INTERNAL_ERROR', 'message' => 'error: INTERNAL_ERROR'],
    ], 500)]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    $fresh = $campaign->fresh();
    expect($fresh->status)->toBe(CampaignStatus::FAILED);
    expect($fresh->completed_at)->not->toBeNull();
});

function sendToLeadWithStatus(LeadStatus $status): Lead
{
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $lead = Lead::factory()->create(['status' => $status]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id]);

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    return $lead->fresh();
}

test('a successful send marks a new lead as contacted', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    expect(sendToLeadWithStatus(LeadStatus::NEW)->status)->toBe(LeadStatus::CONTACTED);
});

test('a successful send does not move back a lead already further in the pipeline', function (LeadStatus $status) {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    expect(sendToLeadWithStatus($status)->status)->toBe($status);
})->with([
    LeadStatus::CONTACTED,
    LeadStatus::CONVERSATION,
    LeadStatus::MEETING,
    LeadStatus::PROPOSAL,
    LeadStatus::WON,
    LeadStatus::LOST,
]);

test('a failed send leaves a new lead untouched', function (string $code, int $status) {
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => $code, 'message' => "error: {$code}"],
    ], $status)]);

    expect(sendToLeadWithStatus(LeadStatus::NEW)->status)->toBe(LeadStatus::NEW);
})->with([
    ['MESSAGE_SEND_FAILED', 502],
    ['WHATSAPP_AUTH_REQUIRED', 401],
]);

test('a lead status write that fails does not stop the campaign chain', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id]);
    $next = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

    Lead::updating(function () {
        throw new QueryException('sqlite', 'update "leads" ...', [], new PDOException('database is locked'));
    });

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    Lead::flushEventListeners();

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::SENT);
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($next));
    $this->channel->shouldHaveReceived('error')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.lead_status_write_failed'
            && $context['campaign_recipient_id'] === $recipient->id
            && $context['exception'] instanceof QueryException
    );
});

test('the job runs as the campaign owner and leaves no user authenticated afterwards', function () {
    $owner = User::factory()->create();
    $authenticatedDuringSend = null;
    Http::fake(['pulse-wpp.test/messages' => function () use (&$authenticatedDuringSend) {
        $authenticatedDuringSend = Auth::id();

        return Http::response(['success' => true, 'messageId' => 'abc']);
    }]);

    $campaign = Campaign::factory()->create(['user_id' => $owner->id, 'status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    Auth::forgetUser();

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    expect($authenticatedDuringSend)->toBe($owner->id)
        ->and(Auth::id())->toBeNull();
});

test('the job restores the previously authenticated user', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['user_id' => User::factory()->create()->id, 'status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    $previousUserId = Auth::id();

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    expect(CampaignRecipient::withoutGlobalScopes()->find($recipient->id)->status)->toBe(CampaignRecipientStatus::SENT)
        ->and(Auth::id())->toBe($previousUserId);
});

test('a recipient pointing at another user\'s lead is sent from the snapshot and leaves that lead untouched', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => 'abc'])]);

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id, 'content' => 'Olá {nome}!']);
    $foreignLead = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'company_name' => 'Alheia', 'status' => LeadStatus::NEW]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $foreignLead->id, 'company_name' => 'Empresa Snapshot']);
    Auth::forgetUser();

    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));

    expect($recipient->fresh()->rendered_content)->toBe('Olá Empresa Snapshot!')
        ->and(Lead::withoutGlobalScopes()->find($foreignLead->id)->status)->toBe(LeadStatus::NEW);
});

test('the failed callback also runs as the campaign owner and restores the previous state', function () {
    $owner = User::factory()->create();
    $campaign = Campaign::factory()->create(['user_id' => $owner->id, 'status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);
    Auth::forgetUser();

    $authenticatedDuringFailure = null;
    Campaign::updating(function () use (&$authenticatedDuringFailure) {
        $authenticatedDuringFailure = Auth::id();
    });

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    Campaign::flushEventListeners();

    expect($authenticatedDuringFailure)->toBe($owner->id)
        ->and(Auth::id())->toBeNull();
});

test('the failed callback still requeues when the database is briefly locked while looking up the owner', function (string $lockedQuery) {
    Queue::fake();

    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);
    Auth::forgetUser();

    $locked = false;
    DB::connection()->beforeExecuting(function (string $query) use (&$locked, $lockedQuery) {
        if (! $locked && str_starts_with($query, $lockedQuery)) {
            $locked = true;

            throw new QueryException('sqlite', $query, [], new PDOException('database is locked'));
        }
    });

    (new SendCampaignRecipientJob($recipient))->failed(new RuntimeException('boom'));

    expect($locked)->toBeTrue();
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($recipient));
})->with([
    'campaign owner lookup' => 'select "user_id" from "campaigns"',
    'user lookup' => 'select * from "users"',
]);

<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner);

    $this->channel = Mockery::spy();
    Log::shouldReceive('channel')->with('campaigns')->andReturn($this->channel);
});

function campaignRecipientFor(?Lead $lead, string $phone = '5582999998888'): CampaignRecipient
{
    $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
    CampaignMessage::factory()->create(['campaign_id' => $campaign->id, 'content' => 'Olá {nome}!']);

    return CampaignRecipient::factory()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => $lead?->id,
        'company_name' => $lead->company_name ?? 'Sem Lead',
        'phone' => $phone,
    ]);
}

function runCampaignJob(CampaignRecipient $recipient): void
{
    (new SendCampaignRecipientJob($recipient))->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));
}

test('a Campaign send is recorded in the Conversation with Campaign as author', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0CAMPAIGN'])]);
    $lead = Lead::factory()->create(['company_name' => 'Padaria Central']);

    runCampaignJob(campaignRecipientFor($lead));

    $conversation = Conversation::sole();
    $message = $conversation->messages()->sole();

    expect($conversation->user_id)->toBe($this->owner->id)
        ->and($conversation->phone)->toBe('5582999998888')
        ->and($conversation->lead_id)->toBe($lead->id)
        ->and($message->content)->toBe('Olá Padaria Central!')
        ->and($message->direction)->toBe(MessageDirection::OUTBOUND)
        ->and($message->author)->toBe(MessageAuthor::CAMPAIGN)
        ->and($message->status)->toBe(MessageStatus::SENT)
        ->and($message->whatsapp_message_id)->toBe('3EB0CAMPAIGN');
});

test('a Campaign send joins the existing Conversation with the number', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0CAMPAIGN'])]);
    $conversation = Conversation::factory()->create(['phone' => '558299998888']);

    runCampaignJob(campaignRecipientFor(null));

    expect(Conversation::count())->toBe(1)
        ->and($conversation->messages()->sole()->author)->toBe(MessageAuthor::CAMPAIGN);
});

test('a rejected Campaign send adds nothing to the history', function () {
    Http::fake(['pulse-wpp.test/messages' => Http::response([
        'success' => false,
        'error' => ['code' => 'MESSAGE_SEND_FAILED', 'message' => 'no'],
    ], 502)]);

    runCampaignJob(campaignRecipientFor(Lead::factory()->create()));

    expect(Conversation::count())->toBe(0)
        ->and(Message::count())->toBe(0);
});

test('a rejected Campaign send shows as failed in an existing Conversation', function (string $code) {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => false, 'error' => ['code' => $code, 'message' => 'no']], 502)]);
    $conversation = Conversation::factory()->create(['phone' => '558299998888']);
    $lead = Lead::factory()->create(['company_name' => 'Padaria Central']);

    runCampaignJob(campaignRecipientFor($lead));

    $message = $conversation->messages()->sole();

    expect($message->status)->toBe(MessageStatus::FAILED)
        ->and($message->error_code->value)->toBe($code)
        ->and($message->author)->toBe(MessageAuthor::CAMPAIGN)
        ->and($message->content)->toBe('Olá Padaria Central!')
        ->and($lead->fresh()->status)->toBe($lead->status);
})->with(['MESSAGE_SEND_FAILED', 'WHATSAPP_AUTH_REQUIRED']);

test('a Campaign job that dies mid-send shows as failed in an existing Conversation', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => fn () => throw new RuntimeException('timeout')]);
    $conversation = Conversation::factory()->create(['phone' => '5582999998888']);
    $recipient = campaignRecipientFor(Lead::factory()->create(['company_name' => 'Padaria Central']));

    rescue(fn () => runCampaignJob($recipient), report: false);
    (new SendCampaignRecipientJob($recipient->fresh()))->failed(new RuntimeException('timeout'));

    $message = $conversation->messages()->sole();

    expect($message->status)->toBe(MessageStatus::FAILED)
        ->and($message->error_code)->toBe(PulseWppErrorCode::INTERNAL_ERROR)
        ->and($message->content)->toBe('Olá Padaria Central!');
});

test('a history write that fails does not stop the campaign chain nor log the message', function () {
    Queue::fake();
    Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0CAMPAIGN'])]);
    $recipient = campaignRecipientFor(Lead::factory()->create(['company_name' => 'Segredo']));
    $next = CampaignRecipient::factory()->create(['campaign_id' => $recipient->campaign_id]);

    Message::creating(function (): void {
        throw new QueryException('sqlite', 'insert into "messages" ...', ['Olá Segredo!'], new PDOException('database is locked'));
    });

    runCampaignJob($recipient);

    Message::flushEventListeners();

    expect($recipient->fresh()->status)->toBe(CampaignRecipientStatus::SENT);
    Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($next));
    $this->channel->shouldHaveReceived('error')->once()->withArgs(
        fn (string $event, array $context) => $event === 'campaign.recipient.conversation_write_failed'
            && $context['campaign_recipient_id'] === $recipient->id
            && ! isset($context['exception'])
            && ! str_contains((string) json_encode($context), 'Segredo')
    );
});

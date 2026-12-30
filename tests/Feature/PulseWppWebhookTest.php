<?php

use App\Enums\CampaignRecipientStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Monolog\Handler\NullHandler;

/**
 * A message event as pulse-wpp reports it (see its docs/pulse-integration.md).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function gatewayEvent(array $overrides = []): array
{
    return [
        'eventId' => (string) Str::uuid(),
        'messageId' => '3EB0'.Str::upper(Str::random(16)),
        'phone' => '5582999998888',
        'direction' => 'inbound',
        'origin' => 'phone',
        'type' => 'text',
        'text' => 'Olá, tudo bem?',
        'timestamp' => '2026-09-21T14:13:20.000Z',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function deliverToWebhook(array $payload, ?string $signature = null): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature ??= 'sha256='.hash_hmac('sha256', $body, 'testing-webhook-secret');

    return test()->call('POST', '/webhooks/pulse-wpp', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PULSE_SIGNATURE' => $signature,
    ], content: $body);
}

beforeEach(function () {
    $this->owner = User::factory()->create();

    config()->set('services.pulse_wpp.webhook_secret', 'testing-webhook-secret');
    config()->set('services.pulse_wpp.owner_id', $this->owner->id);
});

describe('signature', function () {
    test('a signed message is accepted and opens a Conversation for the configured user', function () {
        User::factory()->create();

        deliverToWebhook(gatewayEvent())->assertSuccessful();

        $conversation = Conversation::sole();

        expect($conversation->user_id)->toBe($this->owner->id)
            ->and($conversation->phone)->toBe('5582999998888')
            ->and($conversation->channel)->toBe('whatsapp')
            ->and($conversation->lead_id)->toBeNull()
            ->and($conversation->messages()->sole()->content)->toBe('Olá, tudo bem?');

        $this->assertGuest();
    });

    test('a wrong or missing signature is rejected and nothing is stored', function (string $signature) {
        deliverToWebhook(gatewayEvent(), $signature)->assertUnauthorized();

        expect(Conversation::count())->toBe(0);
    })->with([
        'missing' => '',
        'wrong' => 'sha256='.str_repeat('0', 64),
    ]);

    test('everything is rejected while Pulse has no secret configured', function () {
        config()->set('services.pulse_wpp.webhook_secret', null);
        $payload = gatewayEvent();
        $signedWithEmptyKey = 'sha256='.hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), '');

        deliverToWebhook($payload, $signedWithEmptyKey)->assertUnauthorized();

        expect(Conversation::count())->toBe(0);
    });

    test('the gateway is asked to retry while no owner is configured', function (?int $ownerId) {
        config()->set('services.pulse_wpp.owner_id', $ownerId);

        deliverToWebhook(gatewayEvent())->assertServiceUnavailable();

        expect(Conversation::count())->toBe(0);
    })->with(['unset' => null, 'unknown user' => 999999]);
});

describe('idempotency', function () {
    test('a retried event is stored once', function () {
        $event = gatewayEvent();

        deliverToWebhook($event)->assertSuccessful();
        deliverToWebhook($event)->assertSuccessful();

        expect(Message::count())->toBe(1);
    });

    test('a message presented again under a new event id is stored once', function () {
        $event = gatewayEvent();

        deliverToWebhook($event)->assertSuccessful();
        deliverToWebhook([...$event, 'eventId' => (string) Str::uuid()])->assertSuccessful();

        expect(Message::count())->toBe(1);
    });

    test('a repeated event id is ignored even under another message id', function () {
        $event = gatewayEvent();

        deliverToWebhook($event)->assertSuccessful();
        deliverToWebhook([...$event, 'messageId' => 'another-id'])->assertSuccessful();

        expect(Message::count())->toBe(1);
    });
});

describe('what is ignored', function () {
    test('group, status and broadcast events are acknowledged and dropped', function (string $phone) {
        deliverToWebhook(gatewayEvent(['phone' => $phone]))->assertSuccessful();

        expect(Conversation::count())->toBe(0);
    })->with([
        'group' => '120363025246125486@g.us',
        'legacy group' => '5582999998888-1600000000',
        'status' => 'status@broadcast',
        'channel' => '120363025246125486',
    ]);

    test('an event Pulse cannot read is acknowledged so the gateway stops retrying', function (array $overrides) {
        deliverToWebhook(gatewayEvent($overrides))->assertSuccessful();

        expect(Message::count())->toBe(0);
    })->with([
        'no message id' => [['messageId' => null]],
        'unknown direction' => [['direction' => 'sideways']],
        'bad timestamp' => [['timestamp' => 'yesterday-ish']],
    ]);
});

describe('messages', function () {
    test('a message typed on the phone is the user\'s own', function () {
        deliverToWebhook(gatewayEvent(['direction' => 'outbound', 'origin' => 'phone']))->assertSuccessful();

        expect(Message::sole()->direction)->toBe(MessageDirection::OUTBOUND)
            ->and(Message::sole()->author)->toBe(MessageAuthor::USER);
    });

    test('an inbound message and a gateway API echo are not attributed to the user', function (string $direction, string $origin) {
        deliverToWebhook(gatewayEvent(['direction' => $direction, 'origin' => $origin]))->assertSuccessful();

        expect(Message::sole()->author)->toBeNull();
    })->with([
        'inbound' => ['inbound', 'phone'],
        'echo' => ['outbound', 'gatewayApi'],
    ]);

    test('audio, image and other messages are labelled by type and direction', function (string $type, string $direction, string $label) {
        deliverToWebhook(gatewayEvent(['type' => $type, 'direction' => $direction, 'text' => null]))->assertSuccessful();

        expect(Message::sole()->media_label)->toBe($label);
    })->with([
        ['audio', 'inbound', 'Áudio recebido'],
        ['image', 'inbound', 'Imagem recebida'],
        ['other', 'inbound', 'Anexo recebido'],
        ['sticker-from-the-future', 'inbound', 'Anexo recebido'],
        ['audio', 'outbound', 'Áudio enviado'],
        ['image', 'outbound', 'Imagem enviada'],
    ]);

    test('the original send time is kept and a late older message does not move the Conversation back', function () {
        deliverToWebhook(gatewayEvent(['timestamp' => '2026-09-21T14:00:00.000Z']));
        deliverToWebhook(gatewayEvent(['timestamp' => '2026-09-21T09:00:00.000Z']));

        $conversation = Conversation::sole();

        expect($conversation->messages()->count())->toBe(2)
            ->and($conversation->last_message_at->toIso8601String())->toBe('2026-09-21T14:00:00+00:00');
    });

    test('the same number with and without the ninth digit is one Conversation', function () {
        deliverToWebhook(gatewayEvent(['phone' => '5582999998888']));
        deliverToWebhook(gatewayEvent(['phone' => '558299998888']));

        expect(Conversation::sole()->messages()->count())->toBe(2);
    });
});

describe('matching Leads', function () {
    test('a Lead is found by its free-text phone, with or without the ninth digit', function (string $stored, string $reported) {
        $lead = Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => $stored]);

        deliverToWebhook(gatewayEvent(['phone' => $reported]))->assertSuccessful();

        expect(Conversation::sole()->lead_id)->toBe($lead->id);
    })->with([
        'masked' => ['(82) 99999-8888', '5582999998888'],
        'reported without the ninth digit' => ['(82) 99999-8888', '558299998888'],
        'stored without the ninth digit' => ['82 9999-8888', '5582999998888'],
        'with country code' => ['+55 (82) 99999-8888', '5582999998888'],
        'foreign' => ['+1 415 555 1234', '14155551234'],
    ]);

    test('a foreign number does not match a Brazilian Lead with the same digits', function () {
        Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => '(14) 15555-1234']);

        deliverToWebhook(gatewayEvent(['phone' => '14155551234']))->assertSuccessful();

        expect(Conversation::sole()->lead_id)->toBeNull();
    });

    test('another user\'s Lead is never matched', function () {
        Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '5582999998888']);

        deliverToWebhook(gatewayEvent())->assertSuccessful();

        expect(Conversation::sole()->lead_id)->toBeNull();
    });

    test('among Leads sharing a number, the most recently messaged one gets the Conversation', function () {
        [$messagedLongAgo, $messagedLast] = Lead::factory()->count(3)->create([
            'user_id' => $this->owner->id,
            'phone' => '(82) 99999-8888',
        ]);
        $campaign = Campaign::factory()->create(['user_id' => $this->owner->id]);

        foreach ([[$messagedLongAgo, now()->subDays(5)], [$messagedLast, now()->subDay()]] as [$lead, $sentAt]) {
            CampaignRecipient::factory()->create([
                'campaign_id' => $campaign->id,
                'lead_id' => $lead->id,
                'status' => CampaignRecipientStatus::SENT,
                'updated_at' => $sentAt,
            ]);
        }

        deliverToWebhook(gatewayEvent())->assertSuccessful();

        expect(Conversation::sole()->lead_id)->toBe($messagedLast->id);
    });

    test('a number that becomes a Lead is linked on its next message', function () {
        deliverToWebhook(gatewayEvent());
        $lead = Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => '5582999998888']);

        deliverToWebhook(gatewayEvent());

        expect(Conversation::sole()->lead_id)->toBe($lead->id);
    });

    test('a Lead messaged from the chat keeps the Conversation over one campaigned earlier', function () {
        [$replied, $campaigned] = Lead::factory()->count(2)->create(['user_id' => $this->owner->id, 'phone' => '5582999998888']);
        CampaignRecipient::factory()->create([
            'campaign_id' => Campaign::factory()->create(['user_id' => $this->owner->id])->id,
            'lead_id' => $campaigned->id,
            'status' => CampaignRecipientStatus::SENT,
            'updated_at' => now()->subDays(5),
        ]);
        $conversation = Conversation::factory()->create(['user_id' => $this->owner->id, 'phone' => '5582999998888', 'lead_id' => $replied->id]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'direction' => MessageDirection::OUTBOUND, 'lead_id' => $replied->id]);

        deliverToWebhook(gatewayEvent())->assertSuccessful();

        expect($conversation->fresh()->lead_id)->toBe($replied->id);
    });
});

describe('echo of a message Pulse sent', function () {
    beforeEach(function () {
        // The gateway reports the message under the id Pulse gave it.
        $this->echoOf = fn (string $messageId, string $origin = 'gatewayApi') => gatewayEvent(['messageId' => $messageId, 'direction' => 'outbound', 'origin' => $origin, 'text' => 'Bom dia!']);
        $this->conversation = Conversation::factory()->create(['user_id' => $this->owner->id, 'phone' => '5582999998888']);
        $this->reply = fn () => $this->actingAs($this->owner)
            ->post(route('conversations.messages.store', $this->conversation), ['content' => 'Bom dia!'])
            ->assertRedirect();
    });

    test('arriving after the send response is not duplicated', function () {
        Http::fake(['pulse-wpp.test/messages' => Http::response(['success' => true, 'messageId' => '3EB0SENT'])]);
        ($this->reply)();

        deliverToWebhook(($this->echoOf)(Message::sole()->whatsapp_message_id))->assertSuccessful();

        expect(Message::sole()->author)->toBe(MessageAuthor::USER);
    });

    test('arriving before the send response does not add a second message', function (string $origin) {
        Http::fake(['pulse-wpp.test/messages' => function (Request $request) use ($origin) {
            deliverToWebhook(($this->echoOf)($request['messageId'], $origin))->assertSuccessful();

            return Http::response(['success' => true, 'messageId' => $request['messageId']]);
        }]);

        ($this->reply)();

        expect(Message::sole()->author)->toBe(MessageAuthor::USER)
            ->and(Message::sole()->status)->toBe(MessageStatus::SENT)
            ->and(Conversation::count())->toBe(1);
    })->with(['gatewayApi', 'phone']);
});

describe('logging', function () {
    test('message content never reaches the logs', function (bool $databaseFails, int $status) {
        config()->set('logging.channels.events', ['driver' => 'monolog', 'handler' => NullHandler::class]);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged): void {
            $logged[] = $log->message.json_encode($log->context);
        });

        if ($databaseFails) {
            Schema::drop('messages');
            Schema::create('messages', function (Blueprint $table): void {
                $table->id();
                $table->string('whatsapp_message_id')->nullable();
                $table->string('webhook_event_id')->nullable();
            });
        }

        $event = gatewayEvent(['text' => 'segredo-do-cliente']);

        deliverToWebhook($event)->assertStatus($status);
        deliverToWebhook($event)->assertStatus($status);

        expect($logged)->not->toBeEmpty()
            ->and(implode("\n", $logged))->not->toContain('segredo-do-cliente');
    })->with([
        'stored and duplicated' => [false, 204],
        'database failure' => [true, 503],
    ]);

    test('a database that stays locked inside a transaction answers 503 as any write failure', function () {
        // Laravel rethrows a lock in a nested transaction as a DeadlockException.
        Message::creating(fn () => throw new QueryException('sqlite', 'insert into ...', ['segredo'], new PDOException('database is locked')));

        deliverToWebhook(gatewayEvent())->assertStatus(503);
    });
});

describe('Unread Conversations', function () {
    /** @return list<bool> Whether each Conversation of the list is unread. */
    function listedAsUnread(): array
    {
        $page = test()->actingAs(test()->owner)->get(route('conversations.index'))->viewData('page');

        return array_column($page['props']['conversations']['data'], 'is_unread');
    }

    function openConversation(): void
    {
        test()->actingAs(test()->owner)->get(route('conversations.show', Conversation::sole()))->assertSuccessful();
    }

    /** The webhook comes from the gateway, which has no session. */
    function deliverAsGateway(array $overrides = []): void
    {
        auth()->logout();

        deliverToWebhook(gatewayEvent($overrides))->assertSuccessful();
    }

    test('an inbound message in a manual Conversation shows as unread until opened', function () {
        Conversation::factory()->create([
            'user_id' => $this->owner->id,
            'phone' => '5582999998888',
            'response_mode' => ResponseMode::MANUAL,
        ]);

        deliverAsGateway();

        expect(listedAsUnread())->toBe([true]);

        openConversation();

        expect(listedAsUnread())->toBe([false]);
    });

    test('a Conversation open on screen stays read while it polls', function () {
        deliverAsGateway();
        openConversation();

        deliverAsGateway(['text' => 'Ainda aí?']);
        openConversation();

        expect(listedAsUnread())->toBe([false]);
    });

    test('a reply typed on the phone marks it read', function () {
        deliverAsGateway(['timestamp' => '2026-09-21T14:00:00.000Z']);

        deliverAsGateway(['direction' => 'outbound', 'timestamp' => '2026-09-21T14:05:00.000Z']);

        expect(listedAsUnread())->toBe([false]);
    });

    test('a message written after the phone reply stays unread when the gateway reports it first', function () {
        deliverAsGateway(['timestamp' => '2026-09-21T14:00:00.000Z']);
        deliverAsGateway(['timestamp' => '2026-09-21T14:10:00.000Z']);

        deliverAsGateway(['direction' => 'outbound', 'timestamp' => '2026-09-21T14:05:00.000Z']);

        expect(listedAsUnread())->toBe([true]);
    });

    test('an automated greeting does not mark it unread', function () {
        Lead::factory()->create(['user_id' => $this->owner->id, 'phone' => '5582999998888']);
        deliverAsGateway();

        $this->actingAs($this->owner)->put(route('conversations.messages.automated-greeting.update', [
            Conversation::sole(), Message::sole(),
        ]))->assertRedirect();

        expect(listedAsUnread())->toBe([false]);
    });

    test('the filter lists only unread Conversations, and their count is on the page', function () {
        deliverAsGateway();
        openConversation();
        deliverAsGateway(['phone' => '5582988887777']);
        Conversation::factory()->create(['user_id' => $this->owner->id]);
        Message::factory()->create(['conversation_id' => Conversation::factory()->create()->id]);
        $unread = Conversation::query()->where('phone', '5582988887777')->sole();

        $this->actingAs($this->owner);

        $this->get(route('conversations.index'))->assertInertia(fn (Assert $page) => $page
            ->has('conversations.data', 3)
            ->where('unreadCount', 1)
            ->where('filters.unread', false));

        $this->get(route('conversations.index', ['unread' => 1]))->assertInertia(fn (Assert $page) => $page
            ->has('conversations.data', 1)
            ->where('conversations.data.0.id', $unread->id)
            ->where('unreadCount', 1)
            ->where('filters.unread', true));
    });

    test('no Conversation that existed before the change shows as unread', function () {
        $migration = require glob(database_path('migrations/*_add_read_message_id_to_conversations_table.php'))[0];
        $migration->down();
        deliverAsGateway();
        deliverAsGateway(['phone' => '5582988887777']);

        $migration->up();

        expect(listedAsUnread())->toBe([false, false]);
    });
});

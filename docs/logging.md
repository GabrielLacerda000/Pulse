# Structured event logging

Living catalog of structured log events (campaigns, cadence, agent, opt-out,
webhook and WhatsApp integration flows). Extend the table below when a new event is added — no ADR
update needed for catalog changes (see ADR 0005).

## Mechanism

- `App\Concerns\LogsStructuredEvents` trait exposes `logEvent(string $event, array $context = [], string $level = 'info'): void`.
- Consuming classes (`StartCampaignAction`, `SendCampaignRecipientJob`, `PulseWppClient`, `AgentProvider`, `OpsHealth`) `use` the trait and may override `logChannel()`; all current consumers use the default `events` channel.
- The only ambient context is the correlation id `request_id` (ADR 0009): `AssignRequestId` (web middleware) generates it, never reading it from the client, and Laravel's `Context` puts it in `extra.request_id` of every log record and carries it into the jobs the request dispatched. It also returns as the `X-Request-Id` response header and shows on the 500 error page. Console commands and scheduled jobs have none.
- No user data (e.g. `Auth::id()`) is injected by the trait — every call site passes its own relevant fields explicitly. This matters because `SendCampaignRecipientJob` runs in a queue worker with no session; it authenticates the campaign owner only for the duration of the job (`RunsAsOwner`).

## Naming convention

Event names are dot-separated, stable strings following `domain.subject.outcome`:

- `campaign.started`, `campaign.completed` — campaign-level lifecycle.
- `campaign.recipient.sent`, `campaign.recipient.failed` — per-recipient outcomes.
- `whatsapp.api.request_failed` — a different domain (`whatsapp`), not `campaign`, since it's shared by non-campaign callers (`WhatsAppConnectionController`).

Treat event names as an append-only, stable API: once shipped, don't rename or repurpose one — add a new event instead.

## Event catalog

| Event | Level | Emitted from | Minimum context |
|---|---|---|---|
| `campaign.started` | info | `StartCampaignAction::execute()`, after marking `RUNNING` | `campaign_id`, `user_id` |
| `campaign.start_blocked` | notice | `StartCampaignAction::execute()`, both `CampaignStartBlockedException` branches | `campaign_id`, `user_id`, `reason` (`concurrent_run` \| `follow_up_batch_running` \| `whatsapp_disconnected` \| `not_gateway_owner`) |
| `campaign.recipient.claim_missed` | info | `SendCampaignRecipientJob::send()`, when the conditional `pending -> processing` claim affects 0 rows | `campaign_id`, `user_id`, `campaign_recipient_id` |
| `campaign.recipient.sent` | info | `SendCampaignRecipientJob::send()`, success path | `campaign_id`, `user_id`, `campaign_recipient_id`, `campaign_message_id` |
| `campaign.recipient.unconfirmed` | info | `SendCampaignRecipientJob::send()`, the send may or may not have gone out (ADR 0011) | `campaign_id`, `user_id`, `campaign_recipient_id`, `campaign_message_id` |
| `campaign.recipient.record_failed` | error | `SendCampaignRecipientJob::send()`, the message could not be recorded, so nothing was sent. The exception itself is not logged: it carries message content | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception_class` |
| `campaign.recipient.failed` | warning | `SendCampaignRecipientJob::send()`, non-auth failure path | `campaign_id`, `user_id`, `campaign_recipient_id`, `error_code` |
| `campaign.recipient.skipped` | info | `StartCampaignAction` or `SendCampaignRecipientJob::send()`; `reason` is `opt_out`, `phone_changed` (the Lead no longer has the number) or `repeated_number` (another recipient of the Campaign has the number; only `StartCampaignAction`) | `campaign_id`, `user_id`, `campaign_recipient_id`, `reason` |
| `campaign.recipient.outcome_write_failed` | error | `SendCampaignRecipientJob::recordOutcome()` or `applyEarlyReport()`, after the SQLite-lock retry (ADR 0004) is exhausted | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception` |
| `campaign.recipient.lead_status_write_failed` | error | `SendCampaignRecipientJob::applySentMessage()`, when an interrupted send cannot be applied to its Lead after the SQLite-lock retry; the run continues | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception` |
| `campaign.recipient.conversation_write_failed` | error | `SendCampaignRecipientJob::removeConversationOpenedForIt()`, when the Conversation opened for a failed send cannot be removed after the SQLite-lock retry; the run continues. The exception itself is not logged: it carries message content | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception_class` |
| `campaign.recipient.content_write_failed` | error | `SendCampaignRecipientJob::snapshotContent()`, the text about to be sent could not be kept; the send goes on | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception_class` |
| `campaign.aborted_auth_required` | warning | `SendCampaignRecipientJob::abortForAuthRequired()` | `campaign_id`, `user_id` |
| `campaign.interrupted_unconfirmed` | warning | `SendCampaignRecipientJob::interrupt()`, 3 unconfirmed sends in a row; the rest is marked failed for retry | `campaign_id`, `user_id` |
| `campaign.completed` | info | `SendCampaignRecipientJob::dispatchNextOrFinalize()`, no pending recipients left and not all failed | `campaign_id`, `user_id`, `final_status` |
| `campaign.failed` | info | `SendCampaignRecipientJob::dispatchNextOrFinalize()`, no pending recipients left and all attempted ones failed | `campaign_id`, `user_id`, `final_status` |
| `campaign.job_failed` | error | `SendCampaignRecipientJob::failed()` | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception` |
| `campaign.recipient.requeued` | warning | `SendCampaignRecipientJob::failed()`, when the job failed before claiming its recipient | `campaign_id`, `user_id`, `campaign_recipient_id`, `requeue_count` |
| `campaign.recipient.requeue_exhausted` | error | `SendCampaignRecipientJob::failed()`, when the requeue limit is reached; the run is stalled | `campaign_id`, `user_id`, `campaign_recipient_id`, `requeue_count` |
| `campaign.recipient.requeue_failed` | error | `SendCampaignRecipientJob::failed()`, when the requeue cannot be written after the lock retry; the run is stalled | `campaign_id`, `user_id`, `campaign_recipient_id`, `exception` |
| `whatsapp.api.request_failed` | warning | `PulseWppClient::authenticated()`, whenever a `PulseWppException` is caught around an HTTP call (`sendMessage`, `status`, `qr`, `connect`, `disconnect`) | `endpoint`, `error_code`, `error.message` |
| `whatsapp.api.request_completed` | info | `PulseWppClient::authenticated()`, a successful HTTP call (`sendMessage`, `status`, `qr`, `connect`, `disconnect`). Neither the recipient nor the message body is logged | `endpoint`, `status`, `duration_ms` |
| `whatsapp.webhook.signature_rejected` | warning | `VerifyPulseWppSignature` | `secret_configured` |
| `whatsapp.webhook.ignored` | notice | `PulseWppWebhookRequest`, an unusable event (group, status, malformed) is acknowledged and dropped | `invalid_fields` |
| `whatsapp.webhook.owner_missing` | error | `PulseWppWebhookController`, no existing User configured; answers 503 so the gateway retries | `user_id` |
| `whatsapp.webhook.write_failed` | error | `PulseWppWebhookController`, database error; answers 503. The exception itself is not logged: it carries message content | `user_id`, `event_id`, `sql_state` |
| `whatsapp.webhook.duplicate` | info | `ReceivePulseWppMessageAction`, event id or WhatsApp message id already stored | `event_id` |
| `whatsapp.webhook.send_confirmed` | info | `ReceivePulseWppMessageAction`, a report turned an unconfirmed message into a sent one | `conversation_id`, `message_id` |
| `whatsapp.webhook.message_recorded` | info | `ReceivePulseWppMessageAction` | `user_id`, `conversation_id`, `message_id`, `direction`, `type` |
| `cadence.lead.entered` | info | `EnterCadenceAction`, a Lead's first message from Pulse (`status` is `replied` when it had already written) | `user_id`, `lead_id`, `status` |
| `cadence.lead.added` | info | `AddLeadToCadenceAction`, added by hand | `user_id`, `lead_id` |
| `cadence.lead.ended` | info | `EndCadenceAction`; `status` is `replied`, `removed` or `closed` | `user_id`, `lead_id`, `status` |
| `cadence.lead.resumed` | info | `MarkAsAutomatedGreetingAction`, what had ended the Cadence was only an automated greeting | `user_id`, `lead_id` |
| `cadence.lead.lost` | info | `CloseUnansweredLeadsAction`, no reply 3 days after the last step | `user_id`, `lead_id`, `reason` (`no_reply`) |
| `opt_out.recorded` | info | `RecordOptOutAction`, a number opted out; `source` is `agent` or `user`. The number is not logged | `user_id`, `opt_out_id`, `source` |
| `opt_out.undone` | info | `UndoOptOutAction`, undone by hand | `user_id`, `opt_out_id` |
| `follow_up.batch.automatic_stopped` | info | `SendFollowUpJob`, an automatic batch reached the end of its window or its daily limit; the rest stays due | `follow_up_batch_id`, `user_id`, `reason` (`window_closed` \| `daily_limit`) |
| `follow_up.batch.started` | info | `StartFollowUpBatchAction` | `follow_up_batch_id`, `user_id`, `total` |
| `follow_up.batch.start_blocked` | notice | `StartFollowUpBatchAction` | `user_id`, `reason` (`concurrent_run` \| `whatsapp_disconnected` \| `nothing_due` \| `not_gateway_owner`) |
| `follow_up.sent` | info | `SendFollowUpJob` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id` |
| `follow_up.unconfirmed` | info | `SendFollowUpJob`, the send may or may not have gone out (ADR 0011) | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id` |
| `follow_up.record_failed` | error | `SendFollowUpJob`, the message could not be recorded, so nothing was sent. The exception itself is not logged: it carries message content | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception_class` |
| `follow_up.failed` | warning | `SendFollowUpJob` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `error_code` |
| `follow_up.skipped` | info | `SendFollowUpJob`, the Lead is no longer due by its turn, or its number opted out | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id` |
| `follow_up.claim_missed` | info | `SendFollowUpJob` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id` |
| `follow_up.outcome_write_failed` | error | `SendFollowUpJob` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception_class` |
| `follow_up.cadence_write_failed` | error | `SendFollowUpJob`; the Lead may stay due for a step already sent | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception_class` |
| `follow_up.conversation_write_failed` | error | `SendFollowUpJob`, the Conversation opened for a failed send could not be removed | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception_class` |
| `follow_up.lead_status_write_failed` | error | `SendFollowUpJob::failed()`, an interrupted send could not be applied to its Lead | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception_class` |
| `follow_up.batch.interrupted_unconfirmed` | warning | `SendFollowUpJob::interrupt()`, 3 unconfirmed sends in a row; the rest stays due and automatic sending waits for the next day | `follow_up_batch_id`, `user_id` |
| `lead.phone.corrected` | info | `UpdateLeadAction`, a Phone correction. The number is not logged | `user_id`, `lead_id` |
| `lead.phone.changed` | info | `UpdateLeadAction`, a number change. The number is not logged | `user_id`, `lead_id` |
| `follow_up.batch.completed` | info | `SendFollowUpJob` | `follow_up_batch_id`, `user_id` |
| `follow_up.batch.aborted_auth_required` | warning | `SendFollowUpJob` | `follow_up_batch_id`, `user_id` |
| `follow_up.job_failed` | error | `SendFollowUpJob::failed()` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception` |
| `follow_up.requeued` | warning | `SendFollowUpJob::failed()` | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `requeue_count` |
| `follow_up.requeue_exhausted` | error | `SendFollowUpJob::failed()`; the run is stalled | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `requeue_count` |
| `follow_up.requeue_failed` | error | `SendFollowUpJob::failed()`; the run is stalled | `follow_up_batch_id`, `user_id`, `follow_up_id`, `lead_id`, `exception` |
| `agent.provider.request_completed` | info | `AgentProvider::run()`, a call to the AI provider returned. Neither the prompt, the response nor the key is logged | `user_id`, `provider`, `duration_ms`; `prompt_tokens`, `completion_tokens` when the SDK exposes usage |
| `agent.provider.request_failed` | warning | `AgentProvider::run()`, the AI provider could not be used. Neither the exception nor its message is logged: provider errors may quote the API key | `user_id`, `provider`, `status`, `exception_class` |
| `agent.reply.decided` | info | `ReplyAsAgentJob`, the Agent's outcome is about to be acted on | `user_id`, `conversation_id`, `outcome` |
| `agent.reply.failed` | warning | `ReplyAsAgentJob`, no usable answer: no provider configured, the request failed or the output was off-format. `error` is Pulse's own text, never the provider's | `user_id`, `conversation_id`, `error` |
| `agent.attention.requested` | info | `RequestAttentionAction`; `trigger` is `agent`, `audio`, `image`, `unreadable`, `ai_failure`, `not_configured`, `loop_limit`, `late_delivery`, `stale_message`, `interrupted`, `unrecorded_reply`, `send_failed`, `unconfirmed_reply` or `opted_out`. The reason is not logged: the Agent's may quote the Lead | `user_id`, `conversation_id`, `trigger` |
| `agent.reply.retry_scheduled` | info | `ReplyAsAgentJob`, a temporary provider failure, so a new attempt was queued | `user_id`, `conversation_id`, `attempt`, `delay_seconds` |
| `agent.reply.write_failed` | error | `ReplyAsAgentJob::handle()`, a database error after the SQLite-lock retry; an Attention request is raised if the Lead was left unanswered. The exception itself is not logged: it carries message content | `conversation_id`, `sql_state` |
| `agent.reply.job_failed` | error | `ReplyAsAgentJob::failed()` | `conversation_id`, `exception_class` |
| `agent.reply.attention_write_failed` | error | `ReplyAsAgentJob`, the Attention request of a failed job could not be raised | `conversation_id`, `exception_class` |
| `conversation.message.record_failed` | error | `SendConversationMessageAction`, the message could not be recorded after the SQLite-lock retry, so nothing was sent. The exception itself is not logged: it carries message content | `user_id`, `conversation_id`, `sql_state` |
| `conversation.message.outcome_write_failed` | error | `DeliverSendAttemptAction`, the gateway's answer could not be written after the SQLite-lock retry; the message stays unconfirmed | `user_id`, `conversation_id`, `sql_state` |
| `conversation.lead_status_write_failed` | error | `DeliverSendAttemptAction`, a send that counts as sent cannot be applied to its Lead after the SQLite-lock retry | `user_id`, `conversation_id`, `sql_state` |
| `agent.knowledge.pdf_unreadable` | warning | `CompanyKnowledgeDocumentController::store()`, an uploaded PDF could not be parsed. Neither the file name nor the exception message is logged | `user_id`, `exception_class` |
| `ops.health.degraded` | error | `ops:health`, only on the healthy -> degraded change (not on every run) | `failing` (check names: `scheduler`, `queue`, `failed_jobs`, `database`, `gateway`) |
| `ops.health.recovered` | info | `ops:health`, only on the degraded -> healthy change | none |

`health()` and `probeConnected()` (used by the gateway health check) on `PulseWppClient` intentionally bypass logging, so monitoring stays out of the WhatsApp call log.

## Health checks

`php artisan ops:health` (scheduled every five minutes) and `GET /health` run the same checks. A check that cannot run (database or cache down) counts as degraded.

| Check | Degraded when | Threshold variable (default) |
|---|---|---|
| `scheduler` | no heartbeat, or one older than the limit | `HEALTH_SCHEDULER_MAX_AGE_MINUTES` (3) |
| `queue` | the oldest available job has waited longer than the limit | `HEALTH_QUEUE_MAX_WAIT_MINUTES` (5) |
| `failed_jobs` | any job failed within the window | `HEALTH_FAILED_JOBS_WINDOW_MINUTES` (60) |
| `database` | `select 1` fails | none |
| `gateway` | WhatsApp is disconnected while a campaign or follow-up batch is running, the Agent is answering in automatic mode or an Agent send failed within the window; or WhatsApp is connected and rejected the Agent in more than one Conversation within the window, with no send going through since | `HEALTH_AGENT_SEND_WINDOW_MINUTES` (60) |

- `ops:health` exits non-zero when degraded and logs only changes of state (`ops.health.degraded`, `ops.health.recovered`). If the cache is down it cannot remember the state, so each run logs `ops.health.degraded` again.
- `GET /health` requires `Authorization: Bearer <PULSE_HEALTH_TOKEN>` and answers 200 when healthy, 503 when degraded, 401 on a wrong token, and 404 when `PULSE_HEALTH_TOKEN` is empty.

## Channel and retention

- Channel: `events`, configured in `config/logging.php`.
- Driver: `daily` (Monolog), path `storage/logs/events.log`.
- Level: `env('LOG_EVENTS_LEVEL', 'debug')`.
- Retention: `env('LOG_EVENTS_DAYS', 30)` days (`max_files`). Old `campaigns-*.log` files are kept as history.
- `LOG_CAMPAIGNS_LEVEL` and `LOG_CAMPAIGNS_DAYS` were renamed to `LOG_EVENTS_LEVEL` and `LOG_EVENTS_DAYS`; update any existing `.env`.
- Tail with `php artisan pail --filter=...`, or read the daily file directly — it's kept separate from `laravel.log` so it isn't lost in general framework/HTTP noise.

## Log format and exception log

- `LOG_FORMAT` (`json` or `line`) picks the formatter of the `single`, `daily` and `events` channels. Unset, it is `json` when `APP_ENV=production` and `line` (the readable Monolog default) elsewhere.
- `json` writes one JSON object per line (Monolog `JsonFormatter`): `message` (the event name), `level_name`, `datetime`, `channel` and `context`; exceptions include their stack trace. Query with `jq`.
- `LOG_STACK` defaults to `daily` in production (`single` elsewhere), so unhandled exceptions go to `storage/logs/laravel-YYYY-MM-DD.log`, rotated daily. `LOG_DAILY_DAYS` (default 14) sets the retention.

## PII policy

- Phone numbers, when logged, must be masked (e.g. `+55***1234`). The current catalog above logs no phone number in any event's context — none of the existing call sites pass one.
- The WhatsApp message body / rendered content is never logged, in any event.
- The `PulseWppException` message (`error.message` from the provider's error response) is logged as-is. It's `pulse-wpp`'s own error description, not the outbound message payload, so it's exempt from the "no message content" rule.

## Adding a new event

1. Pick a name following the `domain.subject.outcome` convention.
2. Add a row to the catalog table above with its level, emission point, and minimum context fields.
3. Call `$this->logEvent(...)` from the emitting class. If the class doesn't already `use LogsStructuredEvents`, add it (and override `logChannel()` only if the event doesn't belong on `events`).
4. Add a test asserting the log call (event name, level, key context fields) via `Log::spy()` + `Log::shouldHaveReceived(...)`, matching the pattern already used in `tests/Feature/Jobs/SendCampaignRecipientJobTest.php`, `tests/Feature/Actions/StartCampaignActionTest.php`, and `tests/Feature/Services/PulseWppClientTest.php`.

No ADR update is required for catalog growth — see ADR 0005's expansion roadmap.

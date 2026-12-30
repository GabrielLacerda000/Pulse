# Pulse

A CRM for tracking prospects and moving them through a sales pipeline, with WhatsApp as the primary outreach channel.

## Language

**Lead**:
A prospect tracked by the CRM — a company or contact with a status in the sales pipeline (`new`, `contacted`, `conversation`, `meeting`, `proposal`, `won`, `lost`). Belongs to exactly one User (`user_id`), same ownership model as MessageTemplate and Campaign.
_Avoid_: Contact, prospect, deal

**Lead import**:
Bringing Leads in from a spreadsheet exported by the external capture system, in two steps: a preview that classifies each row as new, duplicate (of a Lead already stored, or of an earlier row of the same spreadsheet, matched by phone) or invalid, and a confirmation that applies it. A duplicate updates the Lead's source data and never its status or notes. A spreadsheet with more rows than the row limit is rejected whole, never imported in part.
_Avoid_: Upload, load

**MessageTemplate**:
A reusable, user-authored piece of outreach text containing variables, used to prefill a message before sending it through a channel (currently only WhatsApp). Belongs to exactly one User; not shared between users.
_Avoid_: WhatsAppTemplate, message, script

**Channel**:
The medium a MessageTemplate is meant for (e.g. `whatsapp`). Stored per template even though only one channel exists today, so the concept doesn't need to be retrofitted later.

**Variable**:
A `{name}`-style placeholder inside a MessageTemplate's text that gets substituted with a value from a specific Lead's fields (e.g. `{nome}` → `company_name`, `{cidade}` → `city`) when the template is used against that lead. A Variable with no corresponding value on the Lead resolves to an empty string, never a literal placeholder.
_Avoid_: placeholder (fine informally, but code/glossary should say Variable), token, merge field

**Campaign**:
A bulk WhatsApp outreach run: a named, user-owned set of Leads (fixed at creation time — see "Lead snapshot") paired with a pool of candidate messages, sent out one at a time in the background with a randomized delay between sends. Lifecycle: `draft` (being configured, nothing sent yet) → `running` (a queued Job is working through the snapshot) → `completed` (every lead in the snapshot has been attempted) or `failed` (aborted mid-run, e.g. WhatsApp session logged out). Belongs to exactly one User.
_Avoid_: blast, broadcast, batch

**Lead snapshot**:
The fixed list of Leads a Campaign will message, captured at the moment the Campaign is created (not a live filter re-evaluated at send time). A Lead's status changing after the Campaign is created does not add or remove it from the snapshot. Only Leads with a phone number [[NormalizePhoneAction]] can validate are selectable.

**CampaignMessage**:
One candidate message text in a Campaign's message pool, containing Variables the same way a MessageTemplate does. Authored either by typing directly into the campaign, or by copying a MessageTemplate's text in as a starting point — once copied, it is a plain, independent text with no ongoing link back to the MessageTemplate it came from (editing one does not affect the other).
_Avoid_: template (a CampaignMessage is not a MessageTemplate and isn't reusable outside the campaign), variant

**CampaignRecipient**:
The record of one Lead's outcome within a Campaign: which CampaignMessage was drawn for them (with Variables already substituted, i.e. the exact text that was — or would be — sent), and a status: `pending` (not yet attempted), `sent`, `unconfirmed` (an Unconfirmed send: counted as sent and never offered for retry), `skipped` (never attempted, because of an Opt-out or because another recipient of the Campaign has the same number), or `failed` (with the pulse-wpp error code, if the send was attempted and rejected). `processing` is an internal, non-user-facing state a recipient briefly holds while a send-job dispatch has claimed it — it exists only to make that claim atomic and prevent double-sends, and is folded into "pending" everywhere user-facing (progress count, summary, UI). One CampaignRecipient per Lead in the Lead snapshot. Drives both the live progress count and the final success/failure summary.
_Avoid_: CampaignLead (drop the underlying Lead concept once it's in the campaign — call it a Recipient), send, delivery

**Cadence**:
A User's follow-up schedule: an ordered set of Cadence steps counted from the first message sent to a Lead (day 1). Each User has exactly one. A Lead enters it when it receives its first message through Pulse and leaves it for good when it replies; an automated greeting from the Lead's business does not count as a reply. Winning or losing a Lead takes it out of the Cadence, and moving it back does not resume it.
_Avoid_: sequence, funnel, drip

**Cadence step**:
One position in the Cadence: the day it falls on and the fixed text, with Variables, to be sent. Defaults are days 3, 5, 9 and 14.

**Follow-up**:
A Cadence step due for one specific Lead on a specific date. By default the User starts the sending; automatic daily sending can be turned on for all Leads or for individual ones. A Lead never has two Follow-ups pending: when one is sent late, the next keeps its interval from the actual send date.
_Avoid_: reminder, task

**Follow-up batch**:
One run of Follow-up sends the User starts: the chosen due Follow-ups, sent one at a time with a randomized delay, with the text fixed when it starts. It never runs at the same time as a Campaign.

**Automatic sending**:
Follow-ups sent without the User, on weekdays, within a window of Brasília time (default 09:00 to 18:00) and up to a daily limit (default 30) that also counts what the User sent that day. It covers all Leads or only the chosen ones. What does not fit stays overdue.

**Lost reason**:
Why a Lead is `lost`, other than the User dragging it there: "sem resposta", when 3 days pass after the last Cadence step without a reply, or an Opt-out.

**Opt-out**:
A Lead's request to stop being messaged, detected by the Agent or marked by the User. It belongs to the phone number: the Lead moves to `lost`, and Follow-ups and Campaigns skip the number until the User undoes it.
_Avoid_: unsubscribe, block

**Conversation**:
The exchange of messages with one phone number. It belongs to the Lead with that number, from the moment both exist; one that belongs to none is never answered by the Agent.
_Avoid_: chat (fine as the name of the page), thread, ticket

**Unread Conversation**:
A Conversation that received a message the User has not seen, in any Response mode. Opening it or answering from the phone reads it; an automated greeting does not make it unread.
_Avoid_: pending, new

**Unconfirmed send**:
A message handed to WhatsApp without Pulse learning whether it went out. Everything automatic counts it as sent; only the User may send it again. It becomes sent if WhatsApp later reports it.
_Avoid_: failed, pending

**Phone correction**:
Changing a Lead's phone because the old number was never theirs: what was exchanged with that number stops counting for the Lead, including a reply. The opposite is a number change, where the Lead moved to a new number and keeps the history.

**Agent**:
The AI that replies to a Lead inside a Conversation, using the Company knowledge. It replies and asks for the User's attention; it does not move Leads through the pipeline.
_Avoid_: bot, assistant, SDR

**Response mode**:
Who answers a Conversation: `automatic` (the Agent sends), `suggestion` (the Agent drafts and the User approves) or `manual` (the User writes). A User-wide default applies unless the Conversation overrides it. A reply written by the User puts the Conversation in `manual` until handed back.

**Attention request**:
The Agent's signal that a Conversation needs the User, with the reason. Shown to the User as "precisa de você". While it is open the Agent does not answer; a reply by the User, marking it resolved or changing the Response mode closes it.
_Avoid_: handoff, escalation, ticket

**Company knowledge**:
The User-provided text and documents about the business that the Agent answers from.
_Avoid_: knowledge base, training data

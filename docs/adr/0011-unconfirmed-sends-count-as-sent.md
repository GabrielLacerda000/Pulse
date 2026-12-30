# 0011. An unconfirmed send counts as sent

## Status

Accepted

## Context

A send can end without Pulse learning whether the message went out: the gateway
takes longer than the request timeout, the connection drops, or WhatsApp fails
after the message was handed to it. Treated as a failure, the message is sent
again, by the User or by the automation, and the Lead receives it twice. That
cannot be undone and raises the risk of the number being blocked.

## Decision

Such a message is unconfirmed, neither sent nor failed. Everything automatic
counts it as sent: an approved draft does not come back, the Cadence advances
and a Campaign does not offer it for retry. Only the User may send it again. It
becomes sent if the gateway later reports it.

This covers an isolated doubtful send, not a gateway that stopped confirming.
After 3 unconfirmed sends in a row a Campaign or a Follow-up batch stops: the
Campaign marks the rest as failed, so it can be retried, the batch leaves the
rest due, and automatic sending waits for the next day. The Attention request
for an unconfirmed Agent reply is raised only if the message is still
unconfirmed a couple of minutes later.

To tell which message the report is about, Pulse chooses the WhatsApp message id
and passes it to the gateway with the send.

## Consequences

- A message that never went out may stay unconfirmed, and its Cadence step is
  not repeated. A missed Follow-up is preferred to a duplicated one.
- The gateway must accept the id and say when it does not know the outcome.
- Only a send that certainly did not happen is a failure.

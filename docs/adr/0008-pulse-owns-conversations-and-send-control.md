# 0008. Pulse owns conversations and send control; pulse-wpp only transports

## Status

Accepted

## Context

An earlier requirements draft in pulse-wpp planned for an external agent
(OpenBot) talking to the gateway directly, which would have put message history,
send queue, limits and opt-out inside the gateway. Pulse now gets its own chat,
Cadence and Agent, and may later send through Meta's Cloud API as well.

## Decision

Pulse stores Conversations and messages and decides what is sent and when
(queue, intervals, daily limit, Opt-out, Agent). pulse-wpp sends one message
when asked and reports every message it sees to Pulse through a signed webhook
with retries.

## Consequences

- A second channel (Meta) reuses all the rules, since none of them live in the
  gateway.
- The gateway still needs a small persistent outbox so events survive Pulse
  being offline.
- Anything that talks to pulse-wpp directly bypasses limits and Opt-out.

# 0010. Retrieve Company knowledge by similarity (RAG)

## Status

Proposed. Not implemented: [0007](0007-company-knowledge-goes-whole-into-the-agent-prompt.md)
stays in force until this is accepted.

## Context

Today the whole Company knowledge (the User's text plus every PDF) goes into the
Agent's instructions on every reply. A 20-page PDF is sent in full to answer
"how much is a skin cleansing?", and sent again to answer a plain "thank you".

## Decision

When this is taken up, Pulse searches the knowledge **before every reply** and
sends the Agent only the passages related to the question. The Agent does not
decide when to search (the alternative, a search tool the Agent calls, was
considered less predictable).

| | Today (0007) | With retrieval |
| --- | --- | --- |
| What the model receives | the whole knowledge | only the passages related to the question |
| Cost per reply | high, grows with the PDFs | low, barely grows |
| Maximum size | 50,000 characters in total | can be much larger |
| Risk of missing information | none, the model sees everything | exists, if the search returns the wrong passage |
| On upload | extract the text and store it | extract, split into passages and generate embeddings |

Nothing changes on screen: the User uploads PDFs the same way.

## When to do it

Not until the knowledge no longer fits the size ceiling, or the cost per reply
starts to hurt. For short price lists and FAQs the current approach is enough and
more reliable.

## Open points

- **Embeddings provider.** An embedding turns a text into numbers that represent
  its meaning, so passages can be found without sharing words with the question.
  Not every provider offers it (Anthropic, Groq and DeepSeek do not). Suggested:
  Pulse pays for embeddings with its own key, so the User configures nothing.
- **Database.** Laravel's vector search needs PostgreSQL with `pgvector`, or
  MariaDB 11.7+; it does not work on SQLite. Suggested: move to PostgreSQL first,
  in a change of its own.

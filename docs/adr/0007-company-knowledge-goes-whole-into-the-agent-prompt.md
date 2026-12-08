# 0007. Company knowledge goes whole into the Agent's prompt

## Status

Accepted

## Context

The Agent answers Leads from Company knowledge: text written by the User plus
PDF documents. The User brings their own API key and may pick any text provider
the Laravel AI SDK supports. Provider-side file search and vector stores are
only available on some of those providers.

## Decision

Text is extracted from PDFs by Pulse at upload time, and all Company knowledge
is sent as plain text in the Agent's instructions, under a size ceiling. No
embeddings, vector store or provider-side file search.

## Consequences

- Every supported provider behaves the same; switching provider needs no
  re-indexing.
- PDFs without a text layer (scans) are rejected.
- Each reply pays for the whole knowledge in tokens, and large catalogues do not
  fit. If that becomes a problem, retrieval has to be added and this decision
  revisited.

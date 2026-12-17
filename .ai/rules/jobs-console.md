---
paths:
  - 'app/{Jobs,Console}/**'
---

# Jobs Console

## Run Jobs and Commands as the record's owner
The owner global scopes only filter when a user is authenticated, so queue and console queries are unscoped. Every Job and Command either uses `App\Concerns\RunsAsOwner` or is listed, with its reason, in `$exceptions` in `tests/Feature/RunsAsOwnerArchTest.php`, which fails otherwise. With the concern, `handle()`, `__invoke()` and `failed()` do their work inside `runAsOwner($userId, ...)`; outside it the test only allows the unscoped lookup of the owner id, holding it in a variable and logging.

## Cross-owner maintenance Commands use the query builder
A Command that must reach every User's records (e.g. `leads:renormalize-phones`) is the exception to RunsAsOwner: running as one owner would skip the others. Use `DB::table()`, never the model, so no owner scope applies whether or not a user is authenticated, and say so in the docblock. Anything that works on one owner's records still wraps `handle()` in `runAsOwner()`.

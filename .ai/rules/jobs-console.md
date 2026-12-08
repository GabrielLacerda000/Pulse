---
paths:
  - 'app/{Jobs,Console}/**'
---

# Jobs Console

## Run Jobs and Commands as the record's owner
The owner global scopes only filter when a user is authenticated, so queue and console queries are unscoped. Any Job or Command touching Leads, Campaigns or MessageTemplates uses `App\Concerns\RunsAsOwner` and wraps `handle()` (and `failed()`) in `runAsOwner($userId, ...)`.

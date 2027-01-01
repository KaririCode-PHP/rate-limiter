# ADR-011: A quota that the load reduced refuses a cost, it does not fail

| Field | Value |
|---|---|
| Status | Accepted |
| Date | 2027-01-01 |
| Component | `kariricode/rate-limiter` 4.4.0 |
| Related | SPEC-001 §6, §8 · ADR-003 (fail closed) · ADR-009 (codes) |

## Context

`attempt()` throws RL-8301 for a cost above the capacity, because such a request
can never pass: the code that sets the cost is wrong. `AdaptiveQuota` scales the
quota down under load, and the capacity with it. A request of cost 3 against a
burst of 8 passed on a quiet day and threw at full load with the default floor,
so the middleware answered with an error of the server instead of 429, at the
moment the limiter is there for.

## Decision

- `Quota::scaled()` keeps the quota it started from in `$nominal`.
- RL-8301 is for a cost above the capacity of both. A cost that only the whole
  quota admits is a denial: it consumes nothing, and the store is asked for what
  remains, so the headers tell the truth.
- `retryAfter` is the period, a minute at most. Nobody knows when the load falls;
  a day would be wrong for a quota per day, and a second would add to the load.
- A store that is down answers through `FailureMode`, as for any other request.

## Alternatives considered

- **Never scale below the cost of the request.** `QuotaPolicy` does not know the
  cost, and large requests are the ones to hold back under load.
- **Keep the exception and document it.** The caller cannot avoid it: the load
  can rise between `capacityFor()` and `attempt()`.
- **Clamp the cost to the reduced capacity.** The request would consume less than
  it uses.

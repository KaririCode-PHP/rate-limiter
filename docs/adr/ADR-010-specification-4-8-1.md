# ADR-010: Specification 4.8.1 — typed failure data, the family of a lookup, instruction lanes

| Field | Value |
|---|---|
| Status | Accepted; amends ADR-007 and ADR-009 for the family of RL-8320 |
| Date | 2026-12-17 |
| Authors | Walmir Silva <growthcodeoficial@gmail.com> |
| Component | `kariricode/rate-limiter` 4.1.0 |
| Related | ADR-007 (families and messages) · ADR-009 (codes) · SPEC-001 §8 |

## Context

KaririCode Specification 4.8.1 asks of each component:

- **§8.4 (E-073, E-074).** One final class per failure, built only by its
  named constructors; each states one rule in a fixed text and takes no part
  of it from its caller; what a handler needs is typed data.
- **§8.4 (E-075, E-076).** The family follows who can fix the failure:
  misuse, an argument the calling code got wrong or an operation the
  component's own state forbids, is `Configuration`; a dependency's refusal
  of the component's own credentials is `Configuration` too.
- **§13.4 (E-078).** A component on the request path declares instruction
  lanes and keeps a baseline that `composer perf-cachegrind` checks.
- **§19.8 (E-091).** Tests carry `#[Test]` and no `test` prefix.

4.0.1 already had private constructors and fixed texts, with three gaps:

- `StoreUnavailableException::commandRejected()` wrote the error class of
  the Redis reply into its message: a part of the text came from its
  caller, and no handler could read the class except by parsing the message.
- The setting of a `ConfigurationException`, the cost and the capacity of
  RL-8301 and the name of an unknown limiter were text or nothing, not data.
- `UnknownLimiterException` (RL-8320) was `NotFound`, which an edge answers
  with 404 and the message. Its own documentation calls it a boot
  configuration error: the calling code asked for a limiter its setup never
  registered, and `has()` lets it check first.
- `ValidationException` mixes a domain guard and misuse: RL-8301 (a cost
  above the capacity) has the companion query `capacityFor()` (§8.5) and is
  a breach the request's caller can correct, while RL-8300 (a cost below 1)
  and RL-8302 (a decision outside its invariants, built by an algorithm or
  a store) are defects of the calling code.
- The one inline `@var` of `src/` (`KeySecret::digest()`) gave a reason but
  not the tool limitation it works around (E-077).
- The request path had no instruction lane, and 137 tests had the `test`
  prefix.

## Decision

1. **Typed data.** `ConfigurationException` carries `$setting` (the quota
   field, the name, `secret`, `floor`, `window`, `cost`…) and `$minimum`
   where its rule is a whole-number floor. `StoreUnavailableException`
   carries `$errorClass` (`WRONGTYPE`, `OOM`… or `unknown error`) and its
   message is the fixed text "Rate-limit store rejected the command."
   `ValidationException::costAboveCapacity()` takes and carries `$cost` and
   `$capacity`; `UnknownLimiterException::notRegistered()` takes and
   carries `$name`. The new parameters are optional, so a 4.0 call stays
   valid, and no message repeats a value (E-047).
2. **RL-8320 is `Configuration`.** `UnknownLimiterException` implements
   `Configuration` beside `NotFound`. kariricode/exception's `Category::of()`
   reads `Configuration` first, so an edge answers it as a fault of the
   server; `catch (NotFound)` keeps working until 5.0.0 drops `NotFound`.
3. **What waits for 5.0.0.** A class for each failure:
   `ConfigurationException` carries eight codes, `StoreUnavailableException`
   and `ValidationException` three each (`ExceptionShapeTest` lists them
   exactly). RL-8300 and RL-8302 move to `Configuration` with their own
   classes; RL-8301 stays `Validation`. A rejected command whose class is
   `NOAUTH`, `WRONGPASS` or `NOPERM` refuses the limiter's own credentials
   and moves to `Configuration`. A minor release cannot do it: the thrown
   class would change under a `catch` written for 4.x, and `RateLimiter`
   turns only a `StoreUnavailableException` into a decision of its
   `FailureMode`.
4. **Inline override.** The `@var string` of `KeySecret::digest()` stays and
   names its limitation: `SensitiveParameterValue::getValue()` returns
   `mixed`, and neither PHPStan nor Psalm can carry the type it wraps. A
   runtime check would test a state the constructor already rules out, on
   every call of `attempt()`.
5. **Instruction lanes.** `rate-limiter-attempt` spends one token of each
   of 1,000 keys of a token bucket in an `InMemoryStore` per pass;
   `rate-limiter-middleware` sends 1,000 PSR-7 requests from 1,000 client
   addresses through `RateLimitMiddleware` with a sliding window. Both use
   a clock that does not move, read every result (E-094) and fail when a
   total differs from the expected one. `tools/quality/devkit-instructions.json`
   holds the baseline, instructions per steady pass on PHP 8.4.28:

   | Lane / mode | 4.1.0 (baseline) | 4.0.1, same lanes |
   |---|---|---|
   | rate-limiter-attempt / opcache | 37,147,516 | 37,147,516 |
   | rate-limiter-attempt / jit | 31,690,860 | 31,690,860 |
   | rate-limiter-middleware / opcache | 54,580,256 | 54,572,256 |
   | rate-limiter-middleware / jit | 44,754,650 | 44,754,650 |

   Three runs of 4.1.0 gave the same counts. The runs set
   `opcache.file_update_protection=0` through `PHP_INI_SCAN_DIR`: with its
   default of 2 seconds, Devkit 1.9.0 can count about 240,000 more
   instructions in the first lane of a run, as the decision record of
   kariricode/authenticator 6.1.0 on Specification 4.8.1 measured.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Move RL-8300 and RL-8302 to `ConfigurationException` now | the class thrown would change under a `catch (ValidationException)` of 4.x |
| Add `Configuration` to `ValidationException` | RL-8301 is a domain guard the request's caller can correct; it would become a fault of the server |
| Keep the error class in the message of RL-8311 | the message would keep a part written by its caller, and a handler would parse it |

## Consequences

- An unknown limiter is a fault of the server at an edge (500 rather than
  404).
- A log that wrote the message of RL-8311 no longer shows the Redis error
  class: read `$errorClass`. Messages are not part of the compatibility
  promise (Specification 4.8.1 §32.3).
- `composer perf-cachegrind` gates the speed of `attempt()` and of the
  middleware.

## ARFA 1.3

| Principle | Effect of this decision |
|---|---|
| P4 Protocol Agnosticism | unchanged: exceptions carry codes, families and typed data, never HTTP data |
| P5 Continuous Observability | the data a handler or a log needs is typed instead of written into a message |

## References

- KaririCode Specification 4.8.1 §8.4, §8.5, §13.4, §19.8, §32.3; errata
  E-047, E-073 … E-078, E-091, E-093, E-094.
- ADR-002, ADR-007, ADR-009; the decision record of kariricode/authenticator
  6.1.0 on Specification 4.8.1.

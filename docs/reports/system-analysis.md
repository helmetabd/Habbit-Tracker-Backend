# System analysis: Habit Tracker backend and frontend

Status: consolidated, with fixes applied in later commits.

- **Fixed:** V1 (array email, `c98e897`), V2 and T1 (admin self-delete and admin-access tests, `c98e897`), R2 and R3 (one stacking check, and the stack clears on owner change, `c98e897`), login limits and token expiry (`104740f`).
- **Still open, low:** R8 (tokens not revoked on password change), R9 (register reveals existing emails), R10 (no maximum password length), R11 (`is_admin` sent to the client), R1 (admin self-demotion guard is client-side only, not runtime-verified).
- **Frontend keyboard pass (new):** the habit form does not trap focus (Tab leaves to the page behind it), Escape doesn't close it, it has no dialog role, and focus isn't returned to the button that opened it. Reported only, not fixed.

Scope: backend `C:\www\Habit-Tracker-Backend` at commit `104740f`. Frontend `C:\www\Habit-Tracker-Frontend` at `b0eaf9b`. Analysis was read-only except for the fixes listed under "Already fixed".

## How to read this

- **Verified:** I reproduced it or read the exact code path myself.
- **Reviewer-reported:** a reviewer agent found it by reading code. Not yet reproduced.
- Severity is my judgment: High (auth or data exposure), Medium (plausible bug or real gap), Low (hygiene or rare).

## Already fixed (this round)

- Login was limited per IP only. Now also limited per email (`AppServiceProvider.php`, `routes/api.php`). Red-team verified.
- Tokens never expired. Now expire after 30 days (`config/sanctum.php`). Red-team verified, including tokens issued before the change.
- Login throttling, ownership, and token expiry now have regression tests (`SecurityRegressionTest.php`, `AuthThrottleTest.php`).

## Findings

### Verified

**V1. Login with an array email returns 500** (Medium)
- `app/Providers/AppServiceProvider.php:27` casts the email to a string before validation runs. An array email triggers PHP's "Array to string conversion" and the request fails with 500.
- Reproduced: `POST /api/login` with `{"email":["a@b.c"],"password":"x"}` returns HTTP 500.
- Fix: check that the input is a string before using it, and return a 422 or a generic key otherwise.

**V2. An admin can delete their own account, and with it their admin access** (Medium)
- `app/Filament/Resources/UserResource.php` offers `DeleteAction` on every row, with no check for the logged-in admin. The comment above the admin switch says admins can't remove their own access, so this contradicts it.
- Fix: hide or block the delete action for the current user, and refuse to delete the last admin.

### Reviewer-reported

**R1. The admin self-demotion guard is UI-only** (Low)
- `UserResource.php:31–33` uses `disabled()`. The security and architecture reviewers both cite Filament's vendor code (`HasState.php:449–456`) as saying disabled fields are still saved, so a crafted request could remove an admin's own access. Only the admin's own record is affected.
- Not yet reproduced. Fix: enforce the rule on the server (`mutateFormDataBeforeSave`) and keep the last admin.

**R2. A habit's stacked name can leak to a new owner** (Low)
- An admin can change a habit's `user_id` in `HabitResource.php:22–34` without clearing `stack_after_habit_id`. The new owner then sees the old habit's name through `stackAfter:id,name` (`HabitController.php:18–22`).
- Fix: reset `stack_after_habit_id` when the owner changes, or check it against the record's owner.

**R3. Stacking rules are enforced only in the API, not in the Filament admin** (Medium)
- The API checks self-reference, same-owner, and loops (`HabitController.php:70–80`). `HabitResource.php:31–34` has no such checks and saves straight through Eloquent.
- Fix: move the loop and owner checks into a `Habit` model method, and enforce them on save, so both paths use one check.

**R4. Concurrent edits can create a stacking loop** (Low)
- The loop check (`HabitController.php:76–82`) reads, then writes, with no lock. Two simultaneous edits can each pass and create A↔B.
- The walk stops on cycles, so this corrupts data but doesn't hang.
- Fix: run the check and the update in a transaction, after locking the user's habit rows.

**R5. Retried toggles undo the first request** (Medium, if the client retries)
- `toggleDate` flips state (`Habit.php:48–65`). If the response is lost and the client retries, the day is reversed.
- The frontend's retry behaviour is not checked here.
- Fix: accept an optional desired state (`completed` / `paid`) and set it directly. Keep the flip when the field is absent.

**R6. `toggleDate` takes a relation and a column name** (Low)
- `Habit.php:48` locks `$this` but writes to whichever relation the caller passes, so a caller could lock one habit and write to another. Today both callers are correct.
- Fix: take the relation name as a string and call it on `$this`. Make the method protected.

**R7. The ownership check is copied three times** (Low)
- `HabitController.php:110–113` (`authorizeOwner`), `HabitCompletionController.php:14`, `HabitPenaltyController.php:14`. The architecture reviewer suggests `Habit::isOwnedBy()`. CLAUDE.md says ownership is hand-checked by design, so keep that and just share the check.

**R8. Token revocation on password change** (Low)
- Changing a password in Filament does not revoke existing tokens. A stolen token stays valid for up to 30 days. Logout revokes only the current token (`AuthController.php:56`).
- Fix: delete the user's tokens when the password changes, and offer "revoke all".

**R9. Registration reveals whether an email exists** (Low)
- `AuthController.php:17` returns "email has already been taken". Login doesn't, and login skips `Hash::check` for unknown emails (`AuthController.php:40–42`), so timing can also reveal accounts.
- Fix: return the same response for both cases and run a dummy hash on the miss path.

**R10. No maximum password length** (Low)
- `AuthController.php:18` has no max. Bcrypt uses only the first 72 bytes.
- Fix: add `max:72`.

**R11. `is_admin` is sent to the client** (Low, info)
- `User.php:16` makes `is_admin` fillable, and the user JSON in `register`, `login`, and `me` includes it.
- Fix: hide `is_admin` in `$hidden` unless the frontend needs it.

**R12. Debug mode and verbose logging in the example config** (Low, info)
- `.env.example:4` (`APP_DEBUG=true`) and `:21` (`LOG_LEVEL=debug`). Only matters if the example is copied to production.

**R13. The Filament admin form has no max length** (Low)
- `HabitResource.php:26–43` accepts longer text than the API allows (255 and 7 characters).

**R14. Wrong-password responses are 422, not 401** (info)
- `AuthController.php:43–45`. The frontend shows the message correctly, so this only matters for other clients.

**R15. Stacked-habit errors are silently reverted in the UI** (Low, frontend)
- `useHabits.ts` (`updateHabit`) reverts the optimistic change and only logs the error. The user never sees why the stacking change was refused.
- Fix: show the error message.

**R16. Future-dated toggles are reverted silently** (Low, frontend)
- Same pattern in `useHabits.ts:203` and `:228`.

**R17. Old history is cut off without a marker** (Low, behaviour)
- `HabitController.php:15–20` returns only the last 400 days. The frontend doesn't need more today, but a future change could silently break streaks.
- Fix: document the window, or add a `history_from` field.

**R18. Response shapes differ between endpoints** (Low, latent)
- `store` and `update` don't load `completions` or `penalties`, but `index` does. A client that replaces its state from a PATCH response would lose them.

**R19. The login limit can lock out a user** (design trade-off)
- Five bad attempts a minute on someone's email blocks their login for a minute, from any IP. The author may have meant this. Mentioned here so it's a conscious choice.

**R20. Duplicated validation and enum lists** (Low)
- The date rule appears in two controllers, the `kind` list in three places, and the store and update rules repeat about twelve rules each. Consider a `Habit::KINDS` constant and a shared rules helper.

**R21. Unused imports** (Low)
- `DB` in `HabitCompletionController.php:8` and `HabitPenaltyController.php:8`. `Filament\Actions` in `CreateHabit.php:6`.

**R22. The 400-day window is a magic number** (Low)
- `HabitController.php:16` hardcodes `subDays(400)`. The frontend's 365-day and 14-day needs are only in a comment. Fix: a named constant.

**R23. Two throttling styles in one file** (Low)
- Register uses an inline `throttle:10,1`, login uses the named `login` limiter. Make both named.

**R24. A date below the habit's creation date is accepted** (Low)
- Nothing rejects a completion for a day before the habit existed. The 400-day window hides it, so no wrong output was found.

**R25. A date far in the past is accepted** (Low)
- The toggles accept any date from `0001-01-01`.

### Test gaps

These are places where a bug would pass the current tests. Each has a one-test fix.

- **T1 (High):** the admin-access lock (`canAccessPanel`, self-demotion, self-delete) has no test. A mutant returning `true` would pass the whole suite.
- **T2 (Medium):** the foreign-stack check on update is untested. Only the create case is tested (`OwnershipAndAuthTest.php:27–36`).
- **T3 (Medium):** the stacking loop is only tested for two habits, not three. A check that only looks at the direct parent would pass.
- **T4 (Medium):** nothing checks that tomorrow is accepted. A mutant `before_or_equal:today` passes all tests.
- **T5 (Medium):** the penalty endpoint has no future-date test.
- **T6 (Medium):** the penalty history filter (`HabitController.php:20`) is untested.
- **T7 (Low):** the 400-day boundary is untested. The current test only checks 10 days and 500 days.
- **T8 (Low):** `AuthThrottleTest` asserts the config value, not behaviour.
- **T9 (Low):** no test for a correct password while the email is locked out.

### Documentation

- **D1 (Medium, rebuild):** `SETUP.md` step 4 (`SETUP.md:48–62`) is missing six files the code needs: `HabitPenaltyController.php`, `HabitPenalty.php`, `AppServiceProvider.php`, `config/sanctum.php`, and the two newest migrations. A rebuild from the list will lack the penalties endpoint, the login limits, and the `kind` columns.
- **D2 (Medium):** `SETUP.md`'s API table doesn't mention the 429 responses or the 30-day token expiry.
- **D3 (Low):** `SETUP.md` sets only `FRONTEND_URLS`, so a rebuild defaults to SQLite (`config/database.php:20`). CLAUDE.md says MySQL.
- **D4 (Medium):** `CLAUDE.md` says break habits always run every day. No backend code enforces it (`HabitController.php`, `Habit.php:15–17`).
- **D5 (Low):** `CLAUDE.md` doesn't mention the token lifetime or the login limits.
- **D6 (Medium):** `docs/plans/system-analysis-plan.md` says login throttling is "none set up yet". It is set up.
- **D7 (Low):** `docs/plans/atomic-habits-improvements.md` says `phpunit.xml` uses in-memory SQLite. It uses MySQL. The plan's status line is also out of date.

## Checked and clean

- Ownership on update, delete, toggle, penalty toggle, and the habit list (`HabitController`, `HabitCompletionController`, `HabitPenaltyController`).
- Stacking targets are limited to the same user's habits on create and update.
- No mass assignment through habit fields (`user_id` is not fillable on `Habit`).
- Token expiry applies to older tokens too (Sanctum checks `created_at`, `Guard.php:128`).
- The toggle row lock prevents duplicate rows under concurrent taps.
- Admin access requires `is_admin` (`User.php:32–35`).
- No raw SQL, shell calls, or outbound requests in `app/`.
- No secrets found in tracked files. `.env` is gitignored.
- Dependency versions in `composer.lock`: laravel 12.73.0, sanctum 4.5.0, filament 3.3.57, livewire 3.8.11. The install-time advisory check reported no known issues. Not run again.

## Not checked

- `composer audit`, the running test suite, a mutation run.
- Production configuration: `.env`, HTTPS, trusted proxies, CORS in production.
- The frontend's retry behaviour, and `src/lib/debt.ts`.
- Migrations beyond the two newest (unique indexes were confirmed by a reviewer).
- Filament's internals (whether disabled fields are saved) and Filament's own login throttle.
- The vendor throttle and error-handling code.

## Do this first

1. **V1** (array-email 500): a one-line fix, verified.
2. **V2 and T1** (admin deleting self, and the admin-access tests): verified code path, and the highest-impact gap.
3. **R3 and R2** (one stacking check for every path, and clearing stacks on owner change): removes a cross-tenant name leak and the Filament bypass.
4. **R8 and R1** (token revocation on password change, server-side admin guard).
5. **D1 and D4** (fix the rebuild list and the break-habit claim): the docs otherwise lead a rebuild astray.

→ Next: tell me which findings to fix. I'd start with items 1–3.

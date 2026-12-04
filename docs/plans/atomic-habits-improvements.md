# Plan: Atomic Habits improvements (bad habits, habit debt, habit contract)

Status: **implemented in both repos, with follow-ups**. The remaining items are listed in `docs/reports/system-analysis.md`. Covers both repos:
`C:\www\Habit-Tracker-Backend` (Laravel 12 API + Filament 3) and `C:\www\Habit-Tracker-Frontend` (React PWA).

## 1. What the app already takes from the book

| Book idea (James Clear, *Atomic Habits*) | Where it lives today |
|---|---|
| Identity-based habits ("I am a reader", ch. 2) | `habits.identity`, shown on Today as "for the reader you're becoming" |
| Habit stacking ("After I X, I will Y", ch. 5) | `habits.stack_after_habit_id`, shown as "after X" |
| Habit tracker / don't break the chain (ch. 16) | Ledger grid (28 days), streaks in `src/lib/streaks.ts` |
| "Never miss twice" (ch. 16) | `missedYesterday()` puts a rose border and the label "don't miss twice" on Today |
| Make it obvious: time cue | `reminder_time` with browser notifications |

So the app covers the **Make it obvious** law and part of **Make it satisfying**. It has nothing for **breaking** habits (the inversion of the four laws), no **consequence** for skipping, and the "never miss twice" rule is only a label.

## 2. Book concepts behind your three ideas

1. **Bad habits → the inversion of the Four Laws** (ch. 6 to 18). To break a habit you make it *invisible, unattractive, difficult, unsatisfying*. The book also says you rarely delete a bad habit: you **replace** it with a better response to the same cue/craving. Tracking for a bad habit means "days clean", where a logged day is a **slip**.
2. **Punishment → the Habit Contract and accountability partner** (ch. 17, "Make it unsatisfying"). You write down the habit and a concrete, immediate **consequence** if you break it, ideally with someone who sees it.
3. **Habits as debt → "Never miss twice"** (ch. 16). Missing once is an accident; missing twice starts a new (bad) habit. The book also warns about the all-or-nothing spiral, so debt that keeps piling up would demotivate.

### My recommendation: one combined, capped mechanism

Unlimited debt contradicts the book. I suggest the three ideas become one flow:

```
scheduled day missed ──► DEBT (repay by tomorrow: log the missed day as a make-up)
        │ repaid ─────────► streak survives (marked "repaid")
        │ not repaid ─────► DEFAULT = you missed twice ──► PENALTY owed (the habit's contract consequence)
                                                              └─ "I paid it" ─► cleared
bad habit (break) slip logged ───────────────────────────────► PENALTY owed (same contract)
```

- Debt never grows past **one day per missed session**. That is exactly "never miss twice".
- The punishment is something **you** wrote in advance (the contract), not something the app invents. Examples: "pay 20k to my sister", "no phone tonight", "50 push-ups".
- An optional **witness** name on the contract (the accountability partner). No email or notification in this version.

## 3. Scope

### Phase 0: groundwork (backend)
- Make backend tests runnable. Done: `phpunit.xml` uses the MySQL database `habit_tracker_test`, because Laragon's PHP has `pdo_sqlite` disabled. See open question Q4.
- Fix `CLAUDE.md`: the app is **Laravel 12.73**, not 11.

### Phase 1: bad habits ("break" habits)
**Backend**
- Migration on `habits`: `kind` string, default `'build'` (`build` | `break`), plus nullable `cue` string(255) and nullable `replacement` string(255).
  - `cue` is the trigger. `replacement` is "what I do instead" (book: replace, don't delete).
- `Habit::$fillable` gets the new fields. `HabitController` store/update validation: `kind` is `in:build,break`; `cue` and `replacement` are nullable strings, max 255.
- Reuse `habit_completions` and `/toggle` unchanged: for a `break` habit, a row means **slipped that day**. No new table.
- Filament `HabitResource`: a `kind` select, `cue` and `replacement` inputs, and a `kind` column.

**Frontend**
- `types.ts`: add `kind`, `cue`, `replacement`. Map them in `useHabits` `fromApi`/`toApi`.
- `HabitForm`: a Build/Break toggle. For Break, show cue and replacement and hide stacking.
- `TodayList`: a break habit shows as "clean today" by default. Tapping logs a **slip**, with a confirm step so a mis-tap isn't recorded. Show the replacement line, e.g. "instead: go for a walk".
- `lib/streaks.ts`: for `break` habits, invert `done`, so streak = consecutive clean days. The same applies to `completionRate` (clean-day rate). `LedgerGrid` and `StatsPanel` show slips in rose instead of the habit colour.

### Phase 2: habit debt ("never miss twice", enforced)
**Frontend only.** It is derived from data that already exists, consistent with how streaks are computed today.
- New `lib/debt.ts`, which works over `build` habits:
  - `missedDays(habit, log, today)`: scheduled days after `createdAt` and before today, with no completion. Look back at most 14 days (Q2).
  - Debt is due today when **yesterday** was missed. Repaying it means logging yesterday's date. This already works through `toggleCompletion(habitId, yesterdayKey)`.
  - A miss older than yesterday with no completion is **defaulted** and feeds Phase 3.
- `TodayList`: replace the passive "don't miss twice" label with a **Debt** row: "Pay back yesterday's *Read 20 min*" and a button that logs yesterday.
- `LedgerGrid`: cells older than yesterday become read-only (Q1), so debt can't be dodged by back-filling last week.
- Streak counts a repaid day as done (no change needed: it *is* a completion). Optionally mark it visually as "repaid".

### Phase 3: habit contract (punishment)
**Backend**
- Migration on `habits`: nullable `consequence` string(255) and nullable `witness` string(255).
- New table `habit_penalties`: `id`, `habit_id` (FK, cascade on delete), `missed_on` date, timestamps, and `unique(habit_id, missed_on)`.
  - **A row means the penalty for that day was paid.** Penalties *owed* are derived, not stored, so there is no cron and no server-timezone problem.
- `Habit::penalties()` hasMany. `HabitController::index` also eager-loads `penalties:id,habit_id,missed_on`.
- `POST /api/habits/{habit}/penalties/toggle {date}`: same shape and ownership check as `HabitCompletionController::toggle`. Toggling allows undoing a mis-tap.
- Filament: `consequence` and `witness` inputs.

**Frontend**
- `HabitForm`: a "Habit contract" section with **consequence** ("If I miss twice / slip, I will…") and **witness** (optional).
- `lib/debt.ts` → `owedPenalties(habit, log, paid, today)`: defaulted misses (build habits) plus slips (break habits), within the lookback window, minus paid rows. Habits without a `consequence` owe nothing.
- `TodayList`: a "You owe" section at the top: "*No phone tonight* — for missing *Read 20 min* twice (Tue)", with an **I paid it** button that toggles the penalty.
- Copy must be factual, not shaming. The book's point is to make the bad outcome *unsatisfying*, not to make the user quit the app.

### Phase 4: optional book extras (not planned unless you pick them)
Each is about one nullable column plus one form field and one display line:
- **Two-minute rule** (ch. 13, Make it easy): `two_minute_version`, shown when a habit is at risk.
- **Implementation intention** (ch. 5): `location`, so a habit reads "I will *read* at *21:00* in *bed*".
- **Temptation bundling** (ch. 8): `bundle` ("only watch Netflix while on the treadmill").
- **Habit Scorecard** (ch. 4): rate your current behaviours as `+`, `=`, or `-`. A natural way to discover the bad habits to break. This one is a new page.
- **Weekly review** (ch. 20): a summary of streaks, debt repaid, penalties paid, and slips.

### Docs (every phase)
- Update the `SETUP.md` API table and the `CLAUDE.md` architecture bullets (new fields, penalties endpoint, debt rules).

## 4. Open questions (need your answer before Phase 2/3)

- **Q1 Back-filling:** the README promises "tap any past cell to backfill a day you forgot". Debt only means something if old misses can't be silently back-filled. *Recommendation:* only today and yesterday are editable. This is enforced in the UI only, since it's your own data and server enforcement would need the user's timezone.
- **Q2 Lookback:** how far back do unpaid penalties count? *Recommendation:* 14 days. Older ones expire, to avoid the all-or-nothing spiral.
- **Q3 Break habits and schedule:** should a break habit always be every day? *Recommendation:* yes. Hide the weekday picker for break habits.
- **Q4 Test database:** either enable `extension=pdo_sqlite` in Laragon's `php.ini` (one line, a machine config change), or point `phpunit.xml` at a MySQL `habit_tracker_test` database. *Recommendation:* MySQL test database, with no machine change.

## 5. Tests (lazy but present)
- **Backend feature tests** (`tests/Feature`):
  - `kind` validation.
  - The penalty toggle: creates, removes, returns 403 for another user's habit, and the unique constraint holds.
  - `index` includes `penalties`.
- **Frontend:** `lib/debt.ts` is non-trivial date logic, so add **vitest** as the one new dev dependency (Vite-native, zero config). Write tests for missed / repaid / defaulted / created-after and for break-habit slips. `node --test` can't be used because the source imports have no file extensions.
- **Manual check:** run both apps, create a build habit and a break habit, simulate a miss by back-dating `created_at` in tinker, and walk debt → default → penalty → paid.

## 6. Skills and tools to use during execution

| Step | Skill / tool | Why |
|---|---|---|
| Whole run | `ponytail:ponytail` (already active) | Smallest complete diff. Derive instead of store, and reuse `toggle`/`habit_completions`. |
| Tracking | **Beads** (`bd`) | One epic "Atomic Habits improvements", one issue per phase, and `bd dep add` so Phase 3 depends on Phase 2. Close each issue on finish. |
| Backend code | **Serena** MCP | Find and edit `HabitController`, `Habit`, and `HabitResource` symbols, and check references before changing validation. |
| Library APIs | **Context7** MCP | Laravel 12 migrations, validation `Rule`, unique indexes; Filament 3 `Select`/`TextInput`/`Toggle` and table columns; Recharts colours; vitest setup. |
| Form changes | `vectorlab-ux-skills:forms`, `vectorlab-ux-skills:labels` | Build/Break toggle and contract fields in `HabitForm`: visible labels, blur validation. |
| States and flow | `design-skills:interaction-design` | The miss → debt → repaid/defaulted → penalty → paid state machine, and the slip confirm step. |
| Copy | `design-skills:ux-writing`, `vectorlab-ux-skills:verbs` | Debt, slip, and penalty wording that is honest but not shaming. Verb-first buttons ("Pay back", "Log slip", "I paid it"). |
| Empty states | `vectorlab-ux-skills:empty-states` | "No debt", "Nothing owed", "Clean streak" states. |
| Stats | `dataviz` | Slips vs completions in `StatsPanel` (one system, works in dark theme). |
| Verify UI | `run`, then `vectorlab-ux-skills:ux-audit` | Launch the backend and frontend (5174) and walk the flows, then audit the changed screens. |
| Review | `code-review` (medium), then `ponytail:ponytail-review` | Correctness (dates and timezones, ownership checks), then trim anything not needed. |

## 7. Suggested order and size
1. Phase 0 (small) → 2. Phase 1 bad habits (medium) → 3. Phase 2 debt (small, frontend only) → 4. Phase 3 contract (medium) → 5. Docs + review.
Phase 4 items only if you pick them.

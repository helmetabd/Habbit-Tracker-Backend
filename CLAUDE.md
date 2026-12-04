# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repo is

A Laravel 12 backend for a habit tracker (the "Habit Tracker API") that serves a PWA frontend via a Sanctum token API, plus a Filament 3 admin panel. This repo is the full runnable Laravel app (the base skeleton plus the app-specific code). Its Laravel install lives in this folder, with MySQL via Laragon.

`SETUP.md` documents how the app was assembled from a base `laravel/laravel` project. Use it only to rebuild from scratch.

## Commands

```bash
composer install
php artisan migrate
php artisan serve                                         # API at :8000/api, admin at /admin
php artisan tinker                                        # create an admin user (is_admin = true)
```

Tests: `php artisan test` (single test: `php artisan test --filter=PenaltyTest`). They run against the MySQL database `habit_tracker_test` (see `phpunit.xml`), because Laragon's PHP has no `pdo_sqlite`. No linter is configured.

## Architecture (big picture)

- **Auth:** `AuthController` issues Sanctum personal access tokens (`createToken('habit-tracker-pwa')`) on register and login. Clients send `Authorization: Bearer {token}`. Protected routes sit in one `auth:sanctum` group in `routes/api.php`. Tokens expire after 30 days (`config/sanctum.php`), and changing a password deletes that user's tokens (`User::booted`). Login is limited to 5 attempts per minute per email and per IP (`AppServiceProvider`, `throttle:login`). Register is limited to 10 per minute per IP.
- **Ownership is enforced by hand.** There are no Laravel policies. Each controller method checks `$habit->user_id === $request->user()->id` (via `authorizeOwner` in `HabitController`, and inline in `HabitCompletionController::toggle`). Any new habit-scoped endpoint must do the same check.
- **Habits and completions:** `habits` belongs to `users`. `habit_completions` belongs to `habits` and stores one row per completed `date` (`Y-m-d`). `POST /habits/{habit}/toggle` creates or deletes that row and returns the new `completed` state. `HabitController::index` eager-loads `completions` and `stackAfter:id,name`, so the frontend gets everything in one request.
- **Habit fields beyond the basics:**
  - `identity`: free text for the "I am a ___" identity idea.
  - `stack_after_habit_id`: a self-referencing FK, `nullOnDelete`. The validator restricts it to the same user's habits and rejects self-reference on update.
  - `active_days`: JSON array of integers 0–6, cast to an array on the model.
  - `archived`: soft-hide flag. Habits are hard-deleted on `DELETE`.
- **Build vs break:** `habits.kind` is `build` (default) or `break`. For a break habit a completion row means a slip that day, and the streak counts clean days. Break habits are stored with empty `active_days`, which means every day. The API does not enforce this, and the frontend always sends `[]`. `cue` and `replacement` are free text.
- **Habit contract and penalties:** `habits.consequence` and `habits.witness` are optional text. `habit_penalties` holds one row per **paid** penalty `(habit_id, missed_on)`, toggled via `POST /habits/{habit}/penalties/toggle`. Owed penalties are derived in the frontend (`src/lib/debt.ts`), so there is no scheduler. Paid dates come back on `GET /habits` as `penalties`.
- **Admin panel:** Filament panel at `/admin`. `User::canAccessPanel()` returns `is_admin`, so only admin users can log in. `HabitResource` and `UserResource` are Filament resources, not API code.
- **CORS:** `config/cors.php` reads the comma-separated `FRONTEND_URLS` env var (default `http://localhost:5173`). `supports_credentials` is false because auth is bearer-token only.

## Tooling

- **Serena** (`.mcp.json`, project `habit-tracker-backend`, config in `.serena/`): symbol-level code navigation and edits. Prefer it over grep for finding PHP classes and methods.
- **Context7** (`.mcp.json`): fetch current docs for Laravel, Sanctum, and Filament before writing code against them. Don't rely on memory for their APIs.
- **Beads (`bd`)**: task tracking. Local-only (stealth mode, so `.beads/` is git-excluded). See the Beads block below.
- **rtk** and **ponytail** are global tools, configured in `~/.claude`, not in this repo.

## Gotchas

- Files here overwrite the base app's scaffolding. Do not treat this repo as runnable on its own.
- The target DB is MySQL (Laragon). Do not add `->default()` to JSON columns: MySQL rejects it. Set JSON defaults on the model's `$attributes` instead, as `Habit` does.
- Filament must stay on v3 (`^3.3.57`). The Filament 3 resource code will not run on v5, and a bare `composer require filament/filament` installs v5.
- `SETUP.md`'s copy list (step 4) omits `database/migrations/*_add_identity_and_stacking_to_habits_table.php`. Include it, or the `identity` and `stack_after_habit_id` columns will be missing.
- `SETUP.md`'s API table is out of date. It does not list `identity`, `stack_after_habit_id`, or `archived`, and it documents `PATCH` for `/habits/{id}` without the new fields.


<!-- BEGIN BEADS INTEGRATION v:1 profile:minimal hash:1105d646 -->
## Beads Issue Tracker

This project uses **bd (beads)** for issue tracking. Run `bd prime` to see full workflow context and commands.

### Quick Reference

```bash
bd ready              # Find available work
bd show <id>          # View issue details
bd update <id> --claim  # Claim work
bd close <id>         # Complete work
```

### Rules

- Use `bd` for ALL task tracking — do NOT use TodoWrite, TaskCreate, or markdown TODO lists
- Run `bd prime` for detailed command reference and session close protocol
- Use `bd remember` for persistent knowledge — do NOT use MEMORY.md files

**Architecture in one line:** issues live in a local Dolt DB; sync uses `refs/dolt/data` on your git remote; `.beads/issues.jsonl` is a passive export. See https://github.com/gastownhall/beads/blob/main/docs/core-concepts/sync-concepts.md for details and anti-patterns.

## Agent Context Profiles

The managed Beads block is task-tracking guidance, not permission to override repository, user, or orchestrator instructions.

- **Conservative (default)**: Use `bd` for task tracking. Do not run git commits, git pushes, or Dolt remote sync unless explicitly asked. At handoff, report changed files, validation, and suggested next commands.
- **Minimal**: Keep tool instruction files as pointers to `bd prime`; use the same conservative git policy unless active instructions say otherwise.
- **Team-maintainer**: Only when the repository explicitly opts in, agents may close beads, run quality gates, commit, and push as part of session close. A current "do not commit" or "do not push" instruction still wins.

## Session Completion

This protocol applies when ending a Beads implementation workflow. It is subordinate to explicit user, repository, and orchestrator instructions.

1. **File issues for remaining work** - Create beads for anything that needs follow-up
2. **Run quality gates** (if code changed) - Tests, linters, builds
3. **Update issue status** - Close finished work, update in-progress items
4. **Handle git/sync by active profile**:
   ```bash
   # Conservative/minimal/default: report status and proposed commands; wait for approval.
   git status

   # Team-maintainer opt-in only, unless current instructions forbid it:
   git pull --rebase
   git push
   git status
   ```
5. **Hand off** - Summarize changes, validation, issue status, and any blocked sync/commit/push step

**Critical rules:**
- Explicit user or orchestrator instructions override this Beads block.
- Do not commit or push without clear authority from the active profile or the current user request.
- If a required sync or push is blocked, stop and report the exact command and error.
<!-- END BEADS INTEGRATION -->

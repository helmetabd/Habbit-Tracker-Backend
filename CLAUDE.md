# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repo is

A Laravel 11 backend for a habit tracker (the "Ledger API") that serves a PWA frontend via a Sanctum token API, plus a Filament 3 admin panel. This repo is the full runnable Laravel app (the base skeleton plus the app-specific code). Its Laravel install lives in this folder, with MySQL via Laragon.

`SETUP.md` documents how the app was assembled from a base `laravel/laravel` project. Use it only to rebuild from scratch.

## Commands

```bash
composer install
php artisan migrate
php artisan serve                                         # API at :8000/api, admin at /admin
php artisan tinker                                        # create an admin user (is_admin = true)
```

Tests and linting are not configured yet. Laravel's default `php artisan test` applies, but there are no project tests.

## Architecture (big picture)

- **Auth:** `AuthController` issues Sanctum personal access tokens (`createToken('ledger-pwa')`) on register and login. Clients send `Authorization: Bearer {token}`. Protected routes sit in one `auth:sanctum` group in `routes/api.php`.
- **Ownership is enforced by hand.** There are no Laravel policies. Each controller method checks `$habit->user_id === $request->user()->id` (via `authorizeOwner` in `HabitController`, and inline in `HabitCompletionController::toggle`). Any new habit-scoped endpoint must do the same check.
- **Habits and completions:** `habits` belongs to `users`. `habit_completions` belongs to `habits` and stores one row per completed `date` (`Y-m-d`). `POST /habits/{habit}/toggle` creates or deletes that row and returns the new `completed` state. `HabitController::index` eager-loads `completions` and `stackAfter:id,name`, so the frontend gets everything in one request.
- **Habit fields beyond the basics:**
  - `identity`: free text for the "I am a ___" identity idea.
  - `stack_after_habit_id`: a self-referencing FK, `nullOnDelete`. The validator restricts it to the same user's habits and rejects self-reference on update.
  - `active_days`: JSON array of integers 0–6, cast to an array on the model.
  - `archived`: soft-hide flag. Habits are hard-deleted on `DELETE`.
- **Admin panel:** Filament panel at `/admin`. `User::canAccessPanel()` returns `is_admin`, so only admin users can log in. `HabitResource` and `UserResource` are Filament resources, not API code.
- **CORS:** `config/cors.php` reads the comma-separated `FRONTEND_URLS` env var (default `http://localhost:5173`). `supports_credentials` is false because auth is bearer-token only.

## Gotchas

- Files here overwrite the base app's scaffolding. Do not treat this repo as runnable on its own.
- The target DB is MySQL (Laragon). Do not add `->default()` to JSON columns: MySQL rejects it. Set JSON defaults on the model's `$attributes` instead, as `Habit` does.
- Filament must stay on v3 (`^3.3.57`). The Filament 3 resource code will not run on v5, and a bare `composer require filament/filament` installs v5.
- `SETUP.md`'s copy list (step 4) omits `database/migrations/*_add_identity_and_stacking_to_habits_table.php`. Include it, or the `identity` and `stack_after_habit_id` columns will be missing.
- `SETUP.md`'s API table is out of date. It does not list `identity`, `stack_after_habit_id`, or `archived`, and it documents `PATCH` for `/habits/{id}` without the new fields.

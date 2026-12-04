# Habit Tracker API

A Laravel 12 backend for the Habit Tracker. It serves a Sanctum token API to the
React PWA frontend, and a Filament 3 admin panel for admins.

Habits can be **build** habits (do it) or **break** habits (avoid it). Each habit
can have an identity, a stack (run after another habit), and an optional
contract: a consequence and a witness for any day you miss. Missed days that are
not yet paid show up as owed on the frontend.

## Requirements

- PHP 8.2+ with Composer
- MySQL (the project is set up for Laragon on Windows)
- Node.js, only for the frontend

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Set the database and frontend origin in `.env`:

```
DB_CONNECTION=mysql
DB_DATABASE=habit_tracker
FRONTEND_URLS=http://localhost:5173
```

`FRONTEND_URLS` is a comma-separated list of origins allowed by CORS. Add your
deployed frontend URL there too.

Then migrate and start the server:

```bash
php artisan migrate
php artisan serve          # API at http://127.0.0.1:8000/api
```

The admin panel is at `http://127.0.0.1:8000/admin`.

## Create an admin user

```bash
php artisan tinker
>>> \App\Models\User::create(['name' => 'Admin', 'email' => 'you@example.com', 'password' => bcrypt('a-real-password'), 'is_admin' => true]);
```

Only users with `is_admin = true` can sign in to the admin panel.

## Tests

```bash
php artisan test
php artisan test --filter=PenaltyTest    # one test class
```

The tests run against the MySQL database `habit_tracker_test` (see
`phpunit.xml`), because Laragon's PHP has no `pdo_sqlite`.

## API

All routes are under `/api`. Protected routes need `Authorization: Bearer {token}`.

| Method | Path | Auth | Body |
|--------|------|------|------|
| POST | `/register` | no | `name`, `email`, `password` (8–72 characters) |
| POST | `/login` | no | `email`, `password` |
| POST | `/logout` | yes | none |
| GET | `/me` | yes | none |
| GET | `/habits` | yes | none. Returns habits with the last 400 days of completions and paid penalties |
| POST | `/habits` | yes | `name`, `color`, `active_days[]`, `reminder_time`, `identity`, `stack_after_habit_id`, `kind`, `cue`, `replacement`, `consequence`, `witness` |
| PATCH | `/habits/{id}` | yes | any of the fields above, plus `archived` |
| DELETE | `/habits/{id}` | yes | none |
| POST | `/habits/{id}/toggle` | yes | `date` (`YYYY-MM-DD`). Creates or deletes that day's completion |
| POST | `/habits/{id}/penalties/toggle` | yes | `date` (`YYYY-MM-DD`). Marks a missed day's penalty paid or unpaid |

Dates may be up to tomorrow, so a client whose clock is ahead of the server can
still log its own day.

### Auth rules

- Tokens expire 30 days after they are issued (`config/sanctum.php`).
- Changing a password signs out every token for that user.
- Login is limited to 5 attempts per minute per email and per IP, so a correct
  password is also refused while that email is locked. Register is limited to 10
  per minute per IP.
- A wrong password returns `422` with the message on the `email` field.

### Status codes

- `401`: no token, or the token has expired.
- `403`: the habit belongs to another user.
- `422`: validation failed. This includes dates later than tomorrow, stack loops,
  and stacking on another user's habit.
- `429`: rate limited.

Ownership is checked in each controller, not with Laravel policies. Any new
habit-scoped endpoint must check `$habit->user_id === $request->user()->id`.

## Project layout

```
app/Http/Controllers/Api/   AuthController, HabitController, HabitCompletionController, HabitPenaltyController
app/Models/                 User, Habit, HabitCompletion, HabitPenalty
app/Filament/Resources/     admin panel for users and habits
app/Providers/              AppServiceProvider (login rate limits)
routes/api.php              all API routes
tests/Feature/              API, auth, admin and stacking tests
docs/                       plans, and the system analysis report
```

`SETUP.md` explains how to rebuild the app from a fresh Laravel install.
`CLAUDE.md` has more detail on the architecture for contributors.

## Versions

Filament must stay on v3 (`^3.3.57`). Filament 5 is not compatible with this
code.

# Setting up the Habit Tracker API (Laravel)

This repo is now the full, runnable app. The steps below only matter if you
rebuild it from scratch: they start from a base Laravel project and copy the
app-specific files in.

## 1. Create the base app

```bash
composer create-project laravel/laravel habit-tracker-backend
cd habit-tracker-backend
```

## 2. Install Sanctum (token auth) and Filament (admin panel)

```bash
php artisan install:api          # installs Sanctum, creates routes/api.php,
                                  # registers it in bootstrap/app.php, and adds
                                  # the HasApiTokens trait to app/Models/User.php

composer require filament/filament:"^3.3.57" -W
php artisan filament:install --panels
```

Pin Filament 3 explicitly. A bare `filament/filament` pulls Filament 5, and
`3.2.x` / `3.3.0` are blocked by a security advisory.

## 3. Generate the Filament resource scaffolding

Copy the models and migrations from step 4 first, so `Habit` exists, then run:

```bash
php artisan make:filament-resource User --generate
php artisan make:filament-resource Habit --generate
```

This creates `app/Filament/Resources/{User,Habit}Resource.php` plus their
`Pages/` subfolders. Do this **before** copying the two Resource files in
step 4: the bundled `HabitResource.php` references `Pages\ListHabits` etc., which
don't exist until the generator creates them, so artisan crashes if the bundled
file is already in place. Then copy the bundled Resource files over the generated ones.

## 4. Copy in the files from this bundle

Copy each file to the same path in your new `habit-tracker-backend/` project,
overwriting where one already exists:

```
app/Models/User.php
app/Models/Habit.php
app/Models/HabitCompletion.php
app/Http/Controllers/Api/AuthController.php
app/Http/Controllers/Api/HabitController.php
app/Http/Controllers/Api/HabitCompletionController.php
app/Filament/Resources/UserResource.php
app/Filament/Resources/HabitResource.php
routes/api.php
config/cors.php
database/migrations/*_create_habits_table.php
database/migrations/*_create_habit_completions_table.php
database/migrations/*_add_is_admin_to_users_table.php
database/migrations/*_add_identity_and_stacking_to_habits_table.php
```

## 5. Environment

In `.env`, set:

```
FRONTEND_URLS=http://localhost:5173
```

(add your deployed PWA's URL too, comma-separated, once you deploy it)

## 6. Migrate and create an admin

```bash
php artisan migrate
php artisan tinker
>>> \App\Models\User::create(['name' => 'Admin', 'email' => 'you@example.com', 'password' => bcrypt('a-real-password'), 'is_admin' => true]);
>>> exit
```

## 7. Run it

```bash
php artisan serve
```

- API: `http://localhost:8000/api/...`
- Admin panel: `http://localhost:8000/admin` — log in with the admin user above

## API reference

| Method | Path                    | Auth | Body                                                    |
|--------|--------------------------|------|----------------------------------------------------------|
| POST   | /api/register            | no   | `name, email, password`                                  |
| POST   | /api/login                | no   | `email, password`                                         |
| POST   | /api/logout                | yes  | —                                                          |
| GET    | /api/me                     | yes  | —                                                          |
| GET    | /api/habits                  | yes  | —                                                          |
| POST   | /api/habits                   | yes  | `name, color, active_days[], reminder_time, identity, stack_after_habit_id, kind, cue, replacement, consequence, witness` |
| PATCH  | /api/habits/{id}                | yes  | any of the above, plus `archived` (bool)                     |
| DELETE | /api/habits/{id}                 | yes  | —                                                              |
| POST   | /api/habits/{id}/toggle            | yes  | `date` (YYYY-MM-DD)                                            |
| POST   | /api/habits/{id}/penalties/toggle | yes  | `date` (YYYY-MM-DD), marks a contract penalty paid or unpaid |

Auth requests after login/register: header `Authorization: Bearer {token}`.

## Verified setup

Tested on Windows with Laragon (PHP 8.2, MySQL 8.0):

- Migrations run cleanly on MySQL. The habits migration has no DB default on the
  JSON `active_days` column, because MySQL rejects defaults on JSON columns. The
  `Habit` model sets `'[]'` instead.
- Register, login, create/toggle/patch/list habits, and the 401 on unauthenticated
  requests all behave as the API table describes.
- `/admin/login` returns 200 for an `is_admin` user.

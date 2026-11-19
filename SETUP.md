# Setting up the Ledger API (Laravel)

These files are the app-specific additions (models, controllers, routes,
Filament resources) — not a full Laravel skeleton. I couldn't run PHP/Composer
in the sandbox that built this (Composer's registry, packagist.org, isn't
reachable from there), so build the base app for real on your machine, then
drop these files in.

## 1. Create the base app

```bash
composer create-project laravel/laravel ledger-backend
cd ledger-backend
```

## 2. Install Sanctum (token auth) and Filament (admin panel)

```bash
php artisan install:api          # installs Sanctum, creates routes/api.php,
                                  # registers it in bootstrap/app.php, and adds
                                  # the HasApiTokens trait to app/Models/User.php

composer require filament/filament -W
php artisan filament:install --panels
```

## 3. Generate the Filament resource scaffolding

```bash
php artisan make:filament-resource User --generate
php artisan make:filament-resource Habit --generate
```

This creates `app/Filament/Resources/{User,Habit}Resource.php` plus their
`Pages/` subfolders. You'll overwrite the two Resource files with the ones
in this bundle in step 4 (the generated `Pages/` files are fine as-is).

## 4. Copy in the files from this bundle

Copy each file to the same path in your new `ledger-backend/` project,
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
| POST   | /api/habits                   | yes  | `name, color, active_days[], reminder_time`                |
| PATCH  | /api/habits/{id}                | yes  | any of the above                                             |
| DELETE | /api/habits/{id}                 | yes  | —                                                              |
| POST   | /api/habits/{id}/toggle            | yes  | `date` (YYYY-MM-DD)                                            |

Auth requests after login/register: header `Authorization: Bearer {token}`.

## Why I couldn't verify this myself

The sandbox I build files in only has network access to a small allowlist
(npm, pypi, github, a few others) — packagist.org isn't on it, and PHP itself
isn't installed. So this is written carefully to Laravel 11 + Sanctum +
Filament 3 conventions, but hasn't been executed. If something doesn't boot,
paste me the error and I'll fix it.

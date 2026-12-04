<?php

namespace App\Models;

use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'is_admin'];

    // is_admin stays off the API payload; the admin panel still reads it from the model.
    protected $hidden = ['password', 'remember_token', 'is_admin'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_admin' => 'boolean',
    ];

    protected static function booted(): void
    {
        // A new password signs out every existing token.
        static::updated(function (User $user) {
            if ($user->wasChanged('password')) {
                $user->tokens()->delete();
            }
        });
    }

    public function habits(): HasMany
    {
        return $this->hasMany(Habit::class);
    }

    /** Gate for the Filament admin panel — only admins get in. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin;
    }
}

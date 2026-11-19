<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Habit extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'color', 'active_days', 'reminder_time', 'archived',
        'identity', 'stack_after_habit_id', 'kind', 'cue', 'replacement', 'consequence', 'witness',
    ];

    protected $attributes = [
        'active_days' => '[]',
    ];

    protected $casts = [
        'active_days' => 'array',
        'archived' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function completions(): HasMany
    {
        return $this->hasMany(HabitCompletion::class);
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(HabitPenalty::class);
    }

    /** The habit this one is stacked after, e.g. "After I pour coffee, I will meditate." */
    public function stackAfter(): BelongsTo
    {
        return $this->belongsTo(Habit::class, 'stack_after_habit_id');
    }
}

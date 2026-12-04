<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    /**
     * Create or delete one dated row (completion or penalty) in one locked step, so two
     * quick taps on the same day run one after the other. Returns the new state.
     */
    public function toggleDate(HasMany $relation, string $column, string $date): bool
    {
        return DB::transaction(function () use ($relation, $column, $date) {
            static::whereKey($this->id)->lockForUpdate()->first();

            $existing = $relation->where($column, $date)->first();

            if ($existing) {
                $existing->delete();

                return false;
            }

            $relation->create([$column => $date]);

            return true;
        });
    }

    /** The habit this one is stacked after, e.g. "After I pour coffee, I will meditate." */
    public function stackAfter(): BelongsTo
    {
        return $this->belongsTo(Habit::class, 'stack_after_habit_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HabitPenalty extends Model
{
    protected $fillable = ['missed_on'];

    protected $casts = [
        'missed_on' => 'date:Y-m-d',
    ];

    public function habit(): BelongsTo
    {
        return $this->belongsTo(Habit::class);
    }
}

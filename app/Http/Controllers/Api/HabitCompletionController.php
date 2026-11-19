<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;

class HabitCompletionController extends Controller
{
    /** Toggle completion for a habit on a given date; returns the new state. */
    public function toggle(Request $request, Habit $habit)
    {
        abort_unless($habit->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $existing = $habit->completions()->where('date', $data['date'])->first();

        if ($existing) {
            $existing->delete();

            return response()->json(['date' => $data['date'], 'completed' => false]);
        }

        $habit->completions()->create(['date' => $data['date']]);

        return response()->json(['date' => $data['date'], 'completed' => true]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;

class HabitPenaltyController extends Controller
{
    /** Mark the penalty for a missed/slipped day as paid, or undo it; returns the new state. */
    public function toggle(Request $request, Habit $habit)
    {
        abort_unless($habit->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $existing = $habit->penalties()->where('missed_on', $data['date'])->first();

        if ($existing) {
            $existing->delete();

            return response()->json(['date' => $data['date'], 'paid' => false]);
        }

        $habit->penalties()->create(['missed_on' => $data['date']]);

        return response()->json(['date' => $data['date'], 'paid' => true]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HabitPenaltyController extends Controller
{
    public function toggle(Request $request, Habit $habit)
    {
        abort_unless($habit->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        // Lock the habit row so two quick taps on the same day run one after the other.
        return DB::transaction(function () use ($habit, $data) {
            Habit::whereKey($habit->id)->lockForUpdate()->first();

            $existing = $habit->penalties()->where('missed_on', $data['date'])->first();

            if ($existing) {
                $existing->delete();

                return response()->json(['date' => $data['date'], 'paid' => false]);
            }

            $habit->penalties()->create(['missed_on' => $data['date']]);

            return response()->json(['date' => $data['date'], 'paid' => true]);
        });
    }
}

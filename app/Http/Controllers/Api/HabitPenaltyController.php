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
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
        ]);

        $paid = $habit->toggleDate($habit->penalties(), 'missed_on', $data['date']);

        return response()->json(['date' => $data['date'], 'paid' => $paid]);
    }
}

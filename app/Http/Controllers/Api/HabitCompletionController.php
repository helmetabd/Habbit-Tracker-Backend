<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HabitCompletionController extends Controller
{
    public function toggle(Request $request, Habit $habit)
    {
        abort_unless($habit->user_id === $request->user()->id, 403);

        // Tomorrow is allowed: the client sends its local date, which can be ahead of server UTC.
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
        ]);

        $completed = $habit->toggleDate($habit->completions(), 'date', $data['date']);

        return response()->json(['date' => $data['date'], 'completed' => $completed]);
    }
}

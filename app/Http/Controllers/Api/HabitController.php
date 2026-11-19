<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HabitController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->habits()->with(['completions', 'penalties:id,habit_id,missed_on', 'stackAfter:id,name'])->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'max:7'],
            'active_days' => ['array'],
            'active_days.*' => ['integer', 'between:0,6'],
            'reminder_time' => ['nullable', 'date_format:H:i'],
            'identity' => ['nullable', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::in(['build', 'break'])],
            'cue' => ['nullable', 'string', 'max:255'],
            'replacement' => ['nullable', 'string', 'max:255'],
            'consequence' => ['nullable', 'string', 'max:255'],
            'witness' => ['nullable', 'string', 'max:255'],
            'stack_after_habit_id' => [
                'nullable',
                Rule::exists('habits', 'id')->where('user_id', $request->user()->id),
            ],
        ]);

        $habit = $request->user()->habits()->create($data);

        return response()->json($habit->load('stackAfter:id,name'), 201);
    }

    public function update(Request $request, Habit $habit)
    {
        $this->authorizeOwner($request, $habit);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'color' => ['sometimes', 'string', 'max:7'],
            'active_days' => ['sometimes', 'array'],
            'active_days.*' => ['integer', 'between:0,6'],
            'reminder_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'archived' => ['sometimes', 'boolean'],
            'identity' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::in(['build', 'break'])],
            'cue' => ['sometimes', 'nullable', 'string', 'max:255'],
            'replacement' => ['sometimes', 'nullable', 'string', 'max:255'],
            'consequence' => ['sometimes', 'nullable', 'string', 'max:255'],
            'witness' => ['sometimes', 'nullable', 'string', 'max:255'],
            'stack_after_habit_id' => [
                'sometimes',
                'nullable',
                Rule::exists('habits', 'id')->where('user_id', $request->user()->id),
                // a habit can't stack after itself
                Rule::notIn([$habit->id]),
            ],
        ]);

        $habit->update($data);

        return response()->json($habit->load('stackAfter:id,name'));
    }

    public function destroy(Request $request, Habit $habit)
    {
        $this->authorizeOwner($request, $habit);
        $habit->delete();

        return response()->json(null, 204);
    }

    private function authorizeOwner(Request $request, Habit $habit): void
    {
        abort_unless($habit->user_id === $request->user()->id, 403);
    }
}

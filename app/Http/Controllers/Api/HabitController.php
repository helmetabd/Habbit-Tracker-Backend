<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Habit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HabitController extends Controller
{
    public function index(Request $request)
    {
        // Only the last 400 days: the frontend looks back at most 365 (streaks) and 14 (penalties).
        $since = now()->subDays(400)->toDateString();

        return $request->user()->habits()->with([
            'completions' => fn ($q) => $q->where('date', '>=', $since),
            'penalties' => fn ($q) => $q->select('id', 'habit_id', 'missed_on')->where('missed_on', '>=', $since),
            'stackAfter:id,name',
        ])->get();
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

        if (! empty($data['stack_after_habit_id']) && $this->stacksBackOnto($habit, (int) $data['stack_after_habit_id'])) {
            throw ValidationException::withMessages([
                'stack_after_habit_id' => ['That would make habits stacked in a loop.'],
            ]);
        }

        $habit->update($data);

        return response()->json($habit->load('stackAfter:id,name'));
    }

    /** True when following the stack chain from $id leads back to $habit. */
    private function stacksBackOnto(Habit $habit, int $id): bool
    {
        $seen = [];

        for ($cursor = $id; $cursor && ! isset($seen[$cursor]); $cursor = (int) Habit::whereKey($cursor)->value('stack_after_habit_id')) {
            if ($cursor === $habit->id) {
                return true;
            }
            $seen[$cursor] = true;
        }

        return false;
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

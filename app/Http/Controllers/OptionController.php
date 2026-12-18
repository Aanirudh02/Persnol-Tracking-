<?php

namespace App\Http\Controllers;

use App\Models\LookupOption;
use App\Services\OptionsService;
use Illuminate\Http\Request;

class OptionController extends Controller
{
    public function store(Request $request, OptionsService $options)
    {
        $validated = $request->validate([
            'type' => 'required|string|max:50',
            'name' => 'required|string|max:100',
        ]);

        // The same name again is the one that is already there
        $name = trim($validated['name']);
        $saved = $options->for($validated['type'], $request->user()->id)->first(fn (array $option): bool => mb_strtolower(trim($option['name'])) === mb_strtolower($name));
        if ($saved !== null) {
            return $request->wantsJson() ? response()->json($saved) : back()->with('success', $saved['name'].' is already in the list.');
        }

        $option = $options->create($validated['type'], $name, $request->user()->id);

        if ($request->wantsJson()) {
            return response()->json($option);
        }

        return back()->with('success', 'Option added.');
    }

    public function update(Request $request, LookupOption $option)
    {
        if ($option->is_system || ($option->user_id && $option->user_id !== $request->user()->id)) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
        ]);

        $option->update(['name' => $validated['name']]);
        LookupOption::clearCache($option->user_id, $option->type);

        return back()->with('success', 'Option renamed.');
    }

    public function destroy(Request $request, LookupOption $option)
    {
        if ($option->is_system || ($option->user_id && $option->user_id !== $request->user()->id)) {
            abort(403);
        }

        $type = $option->type;
        $userId = $option->user_id;
        $option->delete();
        LookupOption::clearCache($userId, $type);

        return back()->with('success', 'Option removed.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Services\FamilyMemberNameService;
use App\Services\FamilyMoneyService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FamilyMemberController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = FamilyMember::where('user_id', $user->id);

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('relationship', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $members = $query->orderBy('name')->paginate(20)->withQueryString();

        return view('family_members.index', compact('members'));
    }

    public function store(Request $request, FamilyMemberNameService $names): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', $this->notTaken($request, $names)],
            'relationship' => 'nullable|string|max:100',
            'details' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:30',
        ]);

        FamilyMember::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'relationship' => $validated['relationship'] ?? null,
            'details' => $validated['details'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ]);

        return redirect()->route('family-members.index')->with('success', 'Family member added successfully!');
    }

    public function update(Request $request, FamilyMember $familyMember, FamilyMemberNameService $names): RedirectResponse
    {
        abort_if($familyMember->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', $this->notTaken($request, $names, $familyMember)],
            'relationship' => 'nullable|string|max:100',
            'details' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:30',
        ]);

        $oldName = $familyMember->name;
        $familyMember->update($validated);
        // Personal expenses keep the name, so they follow a new one
        $count = $oldName === $familyMember->name ? 0 : $names->rename($familyMember->user_id, $oldName, $familyMember->name);

        return redirect()->route('family-members.index')->with('success', 'Family member updated.'.($count > 0 ? ' '.$count.' personal '.($count === 1 ? 'expense has' : 'expenses have').' the new name too.' : ''));
    }

    public function destroy(Request $request, FamilyMember $familyMember): RedirectResponse
    {
        abort_if($familyMember->user_id !== $request->user()->id, 403);

        $familyMember->delete();

        return redirect()->route('family-members.index')->with('success', 'Family member removed.');
    }

    private function notTaken(Request $request, FamilyMemberNameService $names, ?FamilyMember $member = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request, $names, $member): void {
            $isSame = $member !== null && FamilyMoneyService::key($member->name) === FamilyMoneyService::key((string) $value);
            if (! $isSame && $names->isTaken($request->user()->id, (string) $value, $member?->id)) {
                $fail('You already have a family member with this name.');
            }
        };
    }
}

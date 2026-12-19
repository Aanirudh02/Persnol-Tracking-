<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Expense;
use App\Models\FoodEntry;
use App\Models\FriendTransaction;
use App\Models\FuelEntry;
use App\Models\Income;
use App\Models\Mistake;
use App\Models\Note;
use App\Models\ScooterTrip;
use App\Services\AccessService;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /** Each kind of result shows only with the View tick of its page */
    private const PAGE_OF = ['friend_transactions' => 'friends'];

    public function search(Request $request, AccessService $access)
    {
        $user = $request->user();
        $q = trim($request->get('q', ''));

        if (empty($q)) {
            return view('search.index', ['query' => '', 'results' => []]);
        }

        $results = [
            'expenses' => Expense::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('description', "%{$q}%")->orWhereLike('notes', "%{$q}%")->orWhereLike('friend_person', "%{$q}%"))
                ->take(10)->get(),

            'income' => Income::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('source', "%{$q}%")->orWhereLike('description', "%{$q}%")->orWhereLike('notes', "%{$q}%"))
                ->take(10)->get(),

            'friend_transactions' => FriendTransaction::where('user_id', $user->id)
                ->where(fn ($query) => $query
                    ->whereHas('friend', fn ($friendQuery) => $friendQuery->whereLike('name', "%{$q}%"))
                    ->orWhereLike('description', "%{$q}%"))
                ->with('friend')
                ->take(10)->get(),

            'activities' => Activity::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('title', "%{$q}%")->orWhereLike('description', "%{$q}%")->orWhereLike('location', "%{$q}%"))
                ->take(10)->get(),

            'food' => FoodEntry::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('item_name', "%{$q}%")->orWhereLike('location', "%{$q}%")->orWhereLike('notes', "%{$q}%"))
                ->take(10)->get(),

            'scooter' => ScooterTrip::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('title', "%{$q}%")->orWhereLike('start_address', "%{$q}%")->orWhereLike('end_address', "%{$q}%")->orWhereLike('notes', "%{$q}%"))
                ->take(10)->get(),

            'petrol' => FuelEntry::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('petrol_station', "%{$q}%")->orWhereLike('notes', "%{$q}%"))
                ->take(10)->get(),

            'mistakes' => Mistake::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('title', "%{$q}%")->orWhereLike('what_happened', "%{$q}%")->orWhereLike('lesson_learned', "%{$q}%")->orWhereLike('tags', "%{$q}%"))
                ->take(10)->get(),

            'notes' => Note::where('user_id', $user->id)
                ->where(fn ($query) => $query->whereLike('title', "%{$q}%")->orWhereLike('content', "%{$q}%")->orWhereLike('tags', "%{$q}%"))
                ->take(10)->get(),
        ];

        foreach ($results as $kind => $found) {
            if (! $access->allows($user, (self::PAGE_OF[$kind] ?? $kind).'.view')) {
                $results[$kind] = collect();
            }
        }

        $totalMatches = array_sum(array_map(fn ($arr) => count($arr), $results));

        return view('search.index', compact('q', 'results', 'totalMatches'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\DailyRecord;
use App\Models\Setting;
use App\Services\AccessService;
use App\Services\CalendarService;
use App\Services\DailyPromptService;
use App\Services\DayTimelineService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DailyRecordController extends Controller
{
    public function recordWakeup(Request $request)
    {
        $request->validate([
            'date' => 'nullable|date',
            'wake_up_time' => 'required|date_format:H:i,H:i:s',
        ]);

        $date = $request->date ?? Carbon::today()->toDateString();
        $record = DailyRecord::firstOrCreate(
            ['user_id' => $request->user()->id, 'record_date' => $date]
        );

        $record->update([
            'wake_up_time' => $request->wake_up_time,
            'wake_up_prompt_dismissed' => true,
        ]);

        $record->calculateSleepDuration();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'record' => $record]);
        }

        return back()->with('success', 'Wake-up time recorded successfully!');
    }

    public function recordSleep(Request $request)
    {
        $request->validate([
            'date' => 'nullable|date',
            'sleep_time' => 'required|date_format:H:i,H:i:s',
            'sleep_quality' => 'nullable|integer|min:1|max:5',
            'day_rating' => 'nullable|integer|min:1|max:5',
            'sleep_notes' => 'nullable|string',
            'day_summary' => 'nullable|string',
        ]);

        $date = $request->date ?? Carbon::today()->toDateString();
        $record = DailyRecord::firstOrCreate(
            ['user_id' => $request->user()->id, 'record_date' => $date]
        );

        $record->update([
            'sleep_time' => $request->sleep_time,
            'sleep_quality' => $request->sleep_quality,
            'day_rating' => $request->day_rating,
            'sleep_notes' => $request->sleep_notes,
            'day_summary' => $request->day_summary,
            'sleep_prompt_dismissed' => true,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'record' => $record]);
        }

        return back()->with('success', 'Sleep and day rating saved successfully!');
    }

    public function dismissPrompt(Request $request, string $type)
    {
        if ($type === 'petrol') {
            // Hidden until the week ends; it can come back next week if no petrol is recorded
            $now = Carbon::now(Setting::getVal('app_timezone', 'Asia/Kolkata'));
            Cache::put(DailyPromptService::petrolDismissKey($request->user()->id, $now->copy()->startOfWeek()), true, $now->copy()->endOfWeek());

            return back()->with('info', 'Petrol reminder hidden for this week.');
        }

        $date = $request->validate(['date' => 'nullable|date'])['date'] ?? Carbon::today()->toDateString();
        $record = DailyRecord::forUserOnDate($request->user()->id, $date);

        if ($type === 'wakeup') {
            $record->update(['wake_up_prompt_dismissed' => true]);
        } elseif ($type === 'sleep') {
            $record->update(['sleep_prompt_dismissed' => true]);
        }

        return back()->with('info', 'Prompt dismissed.');
    }

    /**
     * ?date= opens the month of that day, ?month=2026-12 a month. Older links had the year and the month apart.
     */
    public function calendar(Request $request, CalendarService $calendar): View
    {
        $day = $this->dayOf($request->input('date'));
        $asked = is_numeric($request->input('year')) && is_numeric($request->input('month')) ? sprintf('%04d-%02d', $request->input('year'), $request->input('month')) : $request->input('month');
        $month = ($day ?? $this->dayOf(is_string($asked) ? $asked.'-01' : null) ?? today())->copy()->startOfMonth();
        $day ??= $month->isSameMonth(today()) ? today() : $month->copy();

        return view('calendar.index', [
            'month' => $month,
            'day' => $day,
            'kinds' => $calendar->kinds(),
            'days' => $calendar->days($request->user()->id, $month, $month->copy()->endOfMonth()),
        ]);
    }

    public function timeline(Request $request, DayTimelineService $timelineService, AccessService $access, ?string $date = null): View
    {
        $date = ($this->dayOf($date ?? $request->input('date')) ?? today())->toDateString();
        // Only what this person may see on the pages themselves
        $pages = ['expense' => 'expenses', 'food' => 'food', 'scooter' => 'scooter', 'fuel' => 'petrol', 'mistake' => 'mistakes', 'activity' => 'activities', 'wakeup' => 'sleep', 'sleep' => 'sleep', 'income' => 'income'];
        $timeline = array_values(array_filter(
            $timelineService->forDate($request->user()->id, $date),
            fn (array $item): bool => $access->allowsHere(($pages[$item['type']] ?? $item['type']).'.view'),
        ));

        return view('calendar.timeline', compact('date', 'timeline'));
    }

    private function dayOf(mixed $date): ?Carbon
    {
        return is_string($date) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D', $date, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? Carbon::parse($date) : null;
    }
}

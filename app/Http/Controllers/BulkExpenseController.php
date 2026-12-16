<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\BulkExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Bulk actions of the Expenses and Personal expenses lists; the route sets the type.
 */
class BulkExpenseController extends Controller
{
    public function __construct(private BulkExpenseService $bulk) {}

    public function preview(Request $request, string $type): JsonResponse
    {
        $action = $this->action($request, $type);
        $records = $this->bulk->selection($type, $request->user()->id, $request);

        return response()->json($this->bulk->preview($type, $request->user()->id, $action, $records));
    }

    public function apply(Request $request, string $type): JsonResponse
    {
        $action = $this->action($request, $type);
        $records = $this->bulk->selection($type, $request->user()->id, $request);
        $result = $this->bulk->apply($type, $request->user()->id, $action, $records, $request);

        // Shown by the list (or the new statement) on the next page load
        $request->session()->flash('bulk_result', [
            'type' => $type,
            'message' => $result['message'],
            'skipped' => $result['skipped'],
            'undo' => $result['undo'],
        ]);
        if ($result['redirect']) {
            $request->session()->flash('success', $result['message']);
        }

        return response()->json(['redirect' => $result['redirect']]);
    }

    public function undo(Request $request, AuditLog $log, string $type): RedirectResponse
    {
        ['restored' => $restored, 'kept' => $kept] = $this->bulk->undo($type, $request->user()->id, $log);

        $message = 'Undone: '.$restored.' '.($restored === 1 ? 'expense is' : 'expenses are').' back as before'
            .($kept > 0 ? ' ('.$kept.' changed since, left as '.($kept === 1 ? 'it is' : 'they are').')' : '').'.';

        return back()->with('success', $message);
    }

    private function action(Request $request, string $type): string
    {
        $allowed = $request->input('status') === 'archived'
            ? BulkExpenseService::ARCHIVED_ACTIONS
            : [...BulkExpenseService::ACTIVE_ACTIONS, ...($type === 'personal' ? BulkExpenseService::PERSONAL_ACTIONS : [])];

        return $request->validate(['action' => ['required', Rule::in($allowed)]])['action'];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ChangeHistoryController extends Controller
{
    /**
     * Changes of master data and stock. Read-only: there is no route that changes the history.
     */
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'record_type' => ['nullable', Rule::in(array_keys(AuditLog::OPERATIONAL_TYPES))],
        ]);

        return view('change-history.index', [
            'logs' => AuditLog::with('user')
                ->whereIn('record_type', isset($filters['record_type']) ? [$filters['record_type']] : array_keys(AuditLog::OPERATIONAL_TYPES))
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->whereLike('record_label', "%{$term}%"))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'types' => AuditLog::OPERATIONAL_TYPES,
        ]);
    }
}

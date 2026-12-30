<?php

namespace App\Services;

use App\Http\Requests\Quality\RejectionReportRequest;
use App\Models\Inspection;
use App\Models\InspectionDefect;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rejections of completed final inspections.
 *
 * Period, product, order and lot choose the inspections. Defect, process and machine also narrow
 * the rejected pieces, while the inspected quantity keeps every piece that went through that process or
 * machine. The percentage is therefore always a share of all pieces that could have had the defect.
 *
 * @phpstan-import-type ReportFilters from RejectionReportRequest
 */
class RejectionReportService
{
    /**
     * @param  ReportFilters  $filters
     * @return array{inspected: string, accepted: string, rework: string, rejected: string, percent: ?string}
     */
    public function totals(array $filters): array
    {
        $totals = $this->inspections($filters)->toBase()
            ->selectRaw('coalesce(sum(inspected_quantity), 0) as inspected, coalesce(sum(accepted_quantity), 0) as accepted, coalesce(sum(rework_quantity), 0) as rework')
            ->first();
        $rejected = $this->rejections($filters)->sum('inspection_defects.quantity');
        [$inspected, $accepted, $rework, $rejected] = array_map(
            fn (mixed $sum): string => Decimal::trim(bcadd((string) $sum, '0', 6)),
            [$totals->inspected, $totals->accepted, $totals->rework, $rejected],
        );

        return ['inspected' => $inspected, 'accepted' => $accepted, 'rework' => $rework, 'rejected' => $rejected, 'percent' => self::percent($rejected, $inspected)];
    }

    /**
     * Rejected ÷ inspected × 100, with one decimal.
     */
    public static function percent(string $rejected, string $inspected): ?string
    {
        return bccomp($inspected, '0', 6) === 0 ? null : number_format((float) $rejected / (float) $inspected * 100, 1);
    }

    /**
     * Rejected pieces of each defect, most frequent first.
     *
     * @param  ReportFilters  $filters
     * @return Collection<int, InspectionDefect>
     */
    public function byDefect(array $filters): Collection
    {
        return $this->rejections($filters)
            ->select('inspection_defects.defect_id')
            ->selectRaw('sum(inspection_defects.quantity) as rejected')
            ->groupBy('inspection_defects.defect_id')
            ->orderByDesc('rejected')
            ->with('defect.process')
            ->get();
    }

    /**
     * Inspections with their matching rejections, newest first. When a defect, process or machine is
     * chosen, only inspections that have such a rejection are listed.
     *
     * @param  ReportFilters  $filters
     */
    public function details(array $filters): LengthAwarePaginator
    {
        $page = $this->inspections($filters)
            ->when($this->narrowsRejections($filters), fn (Builder $query) => $query->whereIn('inspections.id', $this->rejections($filters)->select('inspection_defects.inspection_id')))
            ->with(['workOrder.product', 'lot', 'defects' => fn ($query) => $this->narrow($query->with('defect.process'), $filters)])
            ->latest('inspected_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();
        $this->addMachines($page->getCollection());

        return $page;
    }

    /**
     * @param  ReportFilters  $filters
     * @return Builder<Inspection>
     */
    private function inspections(array $filters): Builder
    {
        return Inspection::completed()
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->where('inspected_at', '>=', $date.' 00:00:00'))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->where('inspected_at', '<=', $date.' 23:59:59'))
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->whereHas('workOrder', fn ($query) => $query->search($term)))
            ->when($filters['product_id'] ?? null, fn (Builder $query, $id) => $query->whereHas('workOrder', fn ($query) => $query->where('product_id', $id)))
            ->when($filters['work_order_id'] ?? null, fn (Builder $query, $id) => $query->where('work_order_id', $id))
            ->when($filters['lot'] ?? null, fn (Builder $query, string $lot) => $query->whereHas('lot', fn ($query) => $query->whereLike('lot_number', "%{$lot}%")))
            ->when(ctype_digit((string) ($filters['process'] ?? '')), fn (Builder $query) => $query->whereHas('workOrder.steps', fn ($query) => $query->where('process_id', $filters['process'])))
            ->when($filters['machine_id'] ?? null, fn (Builder $query, $id) => $query->whereExists($this->machineEntries()
                ->whereColumn('production_entries.work_order_id', 'inspections.work_order_id')
                ->where('production_entries.machine_id', $id)
                ->where(fn (QueryBuilder $query) => $query->whereNull('production_entries.finished_lot_id')->orWhereColumn('production_entries.finished_lot_id', 'inspections.finished_lot_id'))));
    }

    /**
     * @param  ReportFilters  $filters
     * @return Builder<InspectionDefect>
     */
    private function rejections(array $filters): Builder
    {
        return $this->narrow(InspectionDefect::query()->whereIn('inspection_defects.inspection_id', $this->inspections($filters)->select('inspections.id')), $filters);
    }

    /**
     * @template TQuery
     *
     * @param  TQuery  $query  Of inspection defects.
     * @param  ReportFilters  $filters
     * @return TQuery
     */
    private function narrow(mixed $query, array $filters): mixed
    {
        $process = $filters['process'] ?? null;

        return $query
            ->when($filters['defect_id'] ?? null, fn ($query, $id) => $query->where('inspection_defects.defect_id', $id))
            ->when($process, fn ($query) => $query->whereHas('defect', fn ($query) => $query->where('process_id', $process === 'general' ? null : $process)))
            ->when($filters['machine_id'] ?? null, fn ($query, $id) => $query->whereExists($this->machineEntries()
                ->join('inspections as source', 'source.work_order_id', '=', 'production_entries.work_order_id')
                ->join('defects as cause', 'cause.id', '=', 'inspection_defects.defect_id')
                ->whereColumn('source.id', 'inspection_defects.inspection_id')
                ->where('production_entries.machine_id', $id)
                ->where(fn (QueryBuilder $query) => $query
                    ->where(fn (QueryBuilder $query) => $query
                        ->whereColumn('work_order_steps.process_id', 'cause.process_id')
                        ->where(fn (QueryBuilder $query) => $query->whereNull('production_entries.finished_lot_id')->orWhereColumn('production_entries.finished_lot_id', 'source.finished_lot_id')))
                    ->orWhere(fn (QueryBuilder $query) => $query
                        ->whereNull('cause.process_id')
                        ->whereColumn('production_entries.finished_lot_id', 'source.finished_lot_id')))));
    }

    /**
     * @param  ReportFilters  $filters
     */
    private function narrowsRejections(array $filters): bool
    {
        return filled($filters['defect_id'] ?? null) || filled($filters['process'] ?? null) || filled($filters['machine_id'] ?? null);
    }

    /**
     * Production entries on a machine that were not reversed, with their step.
     */
    private function machineEntries(): QueryBuilder
    {
        return DB::table('production_entries')
            ->join('work_order_steps', 'work_order_steps.id', '=', 'production_entries.work_order_step_id')
            ->whereNotNull('production_entries.machine_id')
            ->whereNull('production_entries.reverses_entry_id')
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('production_entries as reversal')->whereColumn('reversal.reverses_entry_id', 'production_entries.id'));
    }

    /**
     * Name the machines behind each rejection: those that ran the process of the defect for this
     * order, or the last step of the lot for a general defect.
     *
     * @param  Collection<int, Inspection>  $inspections
     */
    private function addMachines(Collection $inspections): void
    {
        $entries = $this->machineEntries()
            ->join('machines', 'machines.id', '=', 'production_entries.machine_id')
            ->whereIn('production_entries.work_order_id', $inspections->pluck('work_order_id')->unique())
            ->distinct()
            ->orderBy('machines.code')
            ->get(['production_entries.work_order_id', 'production_entries.finished_lot_id', 'work_order_steps.process_id', 'machines.code', 'machines.name'])
            ->groupBy('work_order_id');

        foreach ($inspections as $inspection) {
            foreach ($inspection->defects as $row) {
                $processId = $row->defect->process_id;
                $row->setAttribute('machines', $entries->get($inspection->work_order_id, collect())
                    ->filter(fn (object $entry): bool => $processId === null
                        ? $entry->finished_lot_id == $inspection->finished_lot_id
                        : $entry->process_id == $processId && in_array($entry->finished_lot_id, [null, $inspection->finished_lot_id]))
                    ->map(fn (object $entry): string => "{$entry->code} – {$entry->name}")->unique()->values()->all());
            }
        }
    }
}

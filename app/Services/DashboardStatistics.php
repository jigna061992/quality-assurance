<?php

namespace App\Services;

use App\Enums\BomStatus;
use App\Enums\ItemType;
use App\Enums\LoadStatus;
use App\Enums\MachineAvailability;
use App\Enums\WorkOrderStatus;
use App\Models\Bom;
use App\Models\BomChangeLog;
use App\Models\FinishedLot;
use App\Models\Inspection;
use App\Models\Item;
use App\Models\Machine;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Planning\MachineLoadService;
use App\Support\Decimal;
use App\Support\WorkingCalendar;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Figures for the manufacturing overview.
 */
class DashboardStatistics
{
    private const RECENT_ACTIVITIES = 8;

    private const PRODUCTS_PER_PAGE = 5;

    private const ACTIVE_ORDERS = 10;

    public function __construct(private MachineLoadService $machineLoad) {}

    /**
     * @return array<string, int> BOMs per status.
     */
    public function bomCounts(): array
    {
        return $this->countBy(Bom::query(), 'status', array_column(BomStatus::cases(), 'value'));
    }

    /**
     * @return array<string, int> Items per type.
     */
    public function itemCounts(): array
    {
        return $this->countBy(Item::query(), 'type', array_column(ItemType::cases(), 'value'));
    }

    /**
     * @return array<string, int> Active machines per availability.
     */
    public function machineCounts(): array
    {
        return $this->countBy(Machine::active(), 'availability', array_column(MachineAvailability::cases(), 'value'));
    }

    /**
     * Today's load of the active machines. Load is null without a working day or machine.
     *
     * @return array{in_use: int, load: ?string, overloaded: int}
     */
    public function planningToday(): array
    {
        $machines = Machine::active()->get();
        $today = today()->toImmutable();
        $loads = collect($this->machineLoad->forDays(WorkingCalendar::current(), $machines, [$today]))->map(fn (array $days): array => $days[$today->toDateString()]);
        $available = $loads->sum('available');

        return [
            'in_use' => $loads->filter(fn (array $load): bool => $load['jobs'] !== [])->count(),
            'load' => $available === 0 ? null : number_format($loads->sum(fn (array $load): float => (float) $load['required']) / $available * 100, 1).'%',
            'overloaded' => $loads->where('status', LoadStatus::Over)->count(),
        ];
    }

    /**
     * Products with their current BOM in the "currentBom" relation: the active one, or else the newest version.
     *
     * @return LengthAwarePaginator<int, Item>
     */
    public function productsWithCurrentBom(): LengthAwarePaginator
    {
        $products = Item::products()->orderBy('code')->paginate(self::PRODUCTS_PER_PAGE, pageName: 'products');
        $versions = Bom::whereIn('product_id', $products->pluck('id'))->orderByDesc('version')->get()->groupBy('product_id');

        $currentBoms = new Collection;

        foreach ($products as $product) {
            $boms = $versions->get($product->id);
            $bom = $boms?->firstWhere('status', BomStatus::Active) ?? $boms?->first();
            $product->setRelation('currentBom', $bom);

            if ($bom !== null) {
                $currentBoms->push($bom->setRelation('product', $product));
            }
        }

        $currentBoms->load(['items.item' => fn ($query) => $query->withStockLevels()]);

        return $products;
    }

    /**
     * @return array<string, int> Work orders per status, and the late ones.
     */
    public function workOrderCounts(): array
    {
        return [
            ...$this->countBy(WorkOrder::query(), 'status', array_column(WorkOrderStatus::cases(), 'value')),
            'late' => WorkOrder::late()->count(),
        ];
    }

    /**
     * Orders in production, most urgent first. Operators only get the ones assigned to them.
     *
     * @return Collection<int, WorkOrder>
     */
    public function activeOrders(User $user): Collection
    {
        return WorkOrder::with(['product', 'steps.machine', 'productionEntries', 'lots.productionEntries', 'lots.inspections'])
            ->whereIn('status', WorkOrderStatus::OPEN_FOR_PRODUCTION)
            ->when($user->cannot('work_orders.view'), fn ($query) => $query->whereHas('steps', fn ($query) => $query->where('operator_id', $user->id)))
            ->orderBy('due_date')
            ->limit(self::ACTIVE_ORDERS)
            ->get();
    }

    /**
     * @return array{count: int, pending: int, inspected: string, accepted: string, rework: string, rejected: string, rejection_percent: ?string}
     */
    public function inspectionTotals(): array
    {
        $totals = Inspection::completed()->toBase()
            ->selectRaw('count(*) as inspections, coalesce(sum(inspected_quantity), 0) as inspected, coalesce(sum(accepted_quantity), 0) as accepted, coalesce(sum(rework_quantity), 0) as rework, coalesce(sum(rejected_quantity), 0) as rejected')
            ->first();
        [$inspected, $accepted, $rework, $rejected] = array_map(fn (string $key): string => Decimal::trim(bcadd((string) $totals->{$key}, '0', 6)), ['inspected', 'accepted', 'rework', 'rejected']);

        return [
            'count' => (int) $totals->inspections,
            'pending' => FinishedLot::awaitingInspection()->count(),
            'inspected' => $inspected,
            'accepted' => $accepted,
            'rework' => $rework,
            'rejected' => $rejected,
            'rejection_percent' => $inspected === '0' ? null : number_format((float) $rejected / (float) $inspected * 100, 1),
        ];
    }

    /**
     * @return Collection<int, BomChangeLog>
     */
    public function recentActivities(): Collection
    {
        return BomChangeLog::with(['bom.product', 'user'])
            ->latest('id')
            ->limit(self::RECENT_ACTIVITIES)
            ->get();
    }

    /**
     * @param  list<string>  $values  Values to include even when no record has them.
     * @return array<string, int>
     */
    private function countBy(Builder $query, string $column, array $values): array
    {
        $counts = $query->toBase()
            ->select($column)
            ->selectRaw('count(*) as total')
            ->groupBy($column)
            ->pluck('total', $column);

        return collect($values)->mapWithKeys(fn (string $value): array => [$value => (int) $counts->get($value, 0)])->all();
    }
}

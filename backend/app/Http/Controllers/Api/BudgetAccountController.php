<?php

namespace App\Http\Controllers\Api;

use App\Exports\BudgetAccountsExport;
use App\Http\Controllers\Controller;
use App\Models\BudgetAccount;
use App\Models\RkaItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BudgetAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $query = $this->filteredQuery($request, $fyId);

        $summaryRow = (clone $query)->selectRaw(
            'COUNT(*) as total_rows, COALESCE(SUM(pagu_amount), 0) as total_pagu, COALESCE(SUM(allocated_amount), 0) as total_allocated, COALESCE(SUM(remaining_amount), 0) as total_remaining'
        )->first();

        $allowedSorts = [
            'id', 'program_code', 'activity_code', 'kro_code', 'ro_code',
            'component_code', 'account_code', 'description', 'pagu_amount',
            'allocated_amount', 'remaining_amount',
        ];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true) ? $request->query('sort_by') : 'id';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'desc' ? 'desc' : 'asc';

        $items = $query->orderBy($sortBy, $sortDir)
            ->paginate((int) $request->query('per_page', 20));

        $baseFy = BudgetAccount::query()->where('fiscal_year_id', $fyId);
        $filters = [
            'programs' => (clone $baseFy)->distinct()->orderBy('program_code')->pluck('program_code'),
            'activities' => (clone $baseFy)->distinct()->orderBy('activity_code')->pluck('activity_code'),
            'accounts' => (clone $baseFy)->distinct()->orderBy('account_code')->pluck('account_code'),
            'components' => (clone $baseFy)->distinct()->orderBy('component_code')->pluck('component_code'),
            'sources' => (clone $baseFy)->whereNotNull('source_of_fund_code')->distinct()->orderBy('source_of_fund_code')->pluck('source_of_fund_code'),
        ];

        return response()->json([
            'data' => $items->items(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
            'summary' => [
                'total_rows' => (int) ($summaryRow->total_rows ?? 0),
                'total_pagu' => (float) ($summaryRow->total_pagu ?? 0),
                'total_allocated' => (float) ($summaryRow->total_allocated ?? 0),
                'total_remaining' => (float) ($summaryRow->total_remaining ?? 0),
            ],
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, BudgetAccount $budgetAccount): JsonResponse
    {
        if ($budgetAccount->fiscal_year_id !== $request->attributes->get('fiscal_year_id')) {
            return response()->json(['message' => 'Data anggaran tidak termasuk dalam tahun anggaran aktif.'], 403);
        }

        $budgetAccount->load([
            'rkaItem',
            'packageBudgets.rupPackage' => fn ($q) => $q->select('id', 'package_code', 'name', 'status', 'total_pagu', 'procurement_way'),
        ]);

        return response()->json(['data' => $budgetAccount]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $fiscalYear = $request->attributes->get('fiscal_year');
        $rows = $this->filteredQuery($request, $fyId)->orderBy('id')->get();

        return Excel::download(
            new BudgetAccountsExport($rows),
            "data-anggaran-rka-{$fiscalYear->year}.xlsx"
        );
    }

    public function hierarchy(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $headerTitles = RkaItem::query()
            ->where('fiscal_year_id', $fyId)
            ->where('is_header', true)
            ->orderBy('row_number')
            ->get([
                'kdprog', 'kdkeg', 'kdkro', 'kdro', 'kdkomponen',
                'kdsubkomponen', 'kdakun', 'kdsd', 'header5', 'kditem', 'rincian',
            ])
            ->mapWithKeys(function ($h) {
                $key = implode('|', [
                    trim((string) $h->kdprog),
                    trim((string) $h->kdkeg),
                    trim((string) $h->kdkro),
                    trim((string) $h->kdro),
                    trim((string) $h->kdkomponen),
                    trim((string) ($h->kdsubkomponen ?? '')),
                    trim((string) $h->kdakun),
                    trim((string) ($h->kdsd ?? '')),
                    trim((string) ($h->header5 ?? '')),
                ]);

                return [$key => ['code' => trim((string) ($h->header5 ?? $h->kditem ?? '')), 'title' => $h->rincian]];
            })
            ->all();

        $accounts = $this->filteredQuery($request, $fyId)
            ->with('rkaItem:id,row_number,header5,header6')
            ->orderBy('id')
            ->get();

        $summary = [
            'total_rows' => $accounts->count(),
            'total_pagu' => (float) $accounts->sum('pagu_amount'),
            'total_allocated' => (float) $accounts->sum('allocated_amount'),
            'total_remaining' => (float) $accounts->sum('remaining_amount'),
        ];

        $tree = [];

        foreach ($accounts as $acc) {
            $prog = trim((string) $acc->program_code);
            $keg = trim((string) $acc->activity_code);
            $kro = trim((string) $acc->kro_code);
            $ro = trim((string) $acc->ro_code);
            $komp = trim((string) $acc->component_code);
            $subk = trim((string) ($acc->subcomponent_code ?? '')) ?: '-';
            $akun = trim((string) $acc->account_code);
            $sd = trim((string) ($acc->source_of_fund_code ?? ''));
            $h5 = trim((string) ($acc->rkaItem?->header5 ?? ''));

            $pagu = (float) $acc->pagu_amount;
            $alloc = (float) $acc->allocated_amount;
            $rem = (float) $acc->remaining_amount;

            $this->ensureNode($tree, "prog:{$prog}", 'program', $prog, "Program {$prog}", $pagu, $alloc, $rem);
            $this->ensureNode($tree["prog:{$prog}"]['children'], "keg:{$prog}.{$keg}", 'kegiatan', $keg, "Kegiatan {$keg}", $pagu, $alloc, $rem);
            $this->ensureNode($tree["prog:{$prog}"]['children']["keg:{$prog}.{$keg}"]['children'], "kro:{$prog}.{$keg}.{$kro}", 'kro', $kro, "KRO {$kro}", $pagu, $alloc, $rem);
            $this->ensureNode($tree["prog:{$prog}"]['children']["keg:{$prog}.{$keg}"]['children']["kro:{$prog}.{$keg}.{$kro}"]['children'], "ro:{$prog}.{$keg}.{$kro}.{$ro}", 'ro', $ro, "RO {$ro}", $pagu, $alloc, $rem);
            $this->ensureNode($tree["prog:{$prog}"]['children']["keg:{$prog}.{$keg}"]['children']["kro:{$prog}.{$keg}.{$kro}"]['children']["ro:{$prog}.{$keg}.{$kro}.{$ro}"]['children'], "komp:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}", 'komponen', $komp, "Komponen {$komp}", $pagu, $alloc, $rem);
            $this->ensureNode($tree["prog:{$prog}"]['children']["keg:{$prog}.{$keg}"]['children']["kro:{$prog}.{$keg}.{$kro}"]['children']["ro:{$prog}.{$keg}.{$kro}.{$ro}"]['children']["komp:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}"]['children'], "subk:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}.{$subk}", 'subkomponen', $subk, "Subkomponen {$subk}", $pagu, $alloc, $rem);

            $akunKey = "akun:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}.{$subk}.{$akun}.{$sd}";
            $akunLabel = $sd !== '' ? "Akun {$akun} (SD: {$sd})" : "Akun {$akun}";
            $subkChildren = &$tree["prog:{$prog}"]['children']["keg:{$prog}.{$keg}"]['children']["kro:{$prog}.{$keg}.{$kro}"]['children']["ro:{$prog}.{$keg}.{$kro}.{$ro}"]['children']["komp:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}"]['children']["subk:{$prog}.{$keg}.{$kro}.{$ro}.{$komp}.{$subk}"]['children'];
            $this->ensureNode($subkChildren, $akunKey, 'akun', $akun, $akunLabel, $pagu, $alloc, $rem);

            $itemPayload = [
                'key' => "item:{$acc->id}",
                'level' => 'item',
                'id' => $acc->id,
                'code' => $acc->item_code ?: '-',
                'title' => $acc->description,
                'program_code' => $acc->program_code,
                'activity_code' => $acc->activity_code,
                'kro_code' => $acc->kro_code,
                'ro_code' => $acc->ro_code,
                'component_code' => $acc->component_code,
                'subcomponent_code' => $acc->subcomponent_code,
                'account_code' => $acc->account_code,
                'source_of_fund_code' => $acc->source_of_fund_code,
                'volume' => (float) $acc->volume,
                'unit' => $acc->unit,
                'unit_price' => (float) $acc->unit_price,
                'pagu_amount' => $pagu,
                'allocated_amount' => $alloc,
                'remaining_amount' => $rem,
                'packaging_mode' => $acc->packaging_mode ?: 'per_item',
                'item_count' => 1,
                'children' => [],
            ];

            $lookupKey = implode('|', [
                $prog, $keg, $kro, $ro, $komp,
                trim((string) ($acc->subcomponent_code ?? '')),
                $akun, $sd, $h5,
            ]);

            if ($h5 !== '' && isset($headerTitles[$lookupKey])) {
                $grpKey = "grup:{$lookupKey}";
                $this->ensureNode(
                    $subkChildren[$akunKey]['children'],
                    $grpKey,
                    'kelompok',
                    $headerTitles[$lookupKey]['code'] ?: $h5,
                    $headerTitles[$lookupKey]['title'],
                    $pagu,
                    $alloc,
                    $rem
                );
                $subkChildren[$akunKey]['children'][$grpKey]['children'][] = $itemPayload;
            } else {
                $subkChildren[$akunKey]['children'][] = $itemPayload;
            }
        }

        $baseFy = BudgetAccount::query()->where('fiscal_year_id', $fyId);
        $filters = [
            'programs' => (clone $baseFy)->distinct()->orderBy('program_code')->pluck('program_code'),
            'activities' => (clone $baseFy)->distinct()->orderBy('activity_code')->pluck('activity_code'),
            'accounts' => (clone $baseFy)->distinct()->orderBy('account_code')->pluck('account_code'),
            'components' => (clone $baseFy)->distinct()->orderBy('component_code')->pluck('component_code'),
            'sources' => (clone $baseFy)->whereNotNull('source_of_fund_code')->distinct()->orderBy('source_of_fund_code')->pluck('source_of_fund_code'),
        ];

        return response()->json([
            'tree' => $this->flattenChildren($tree),
            'summary' => $summary,
            'filters' => $filters,
        ]);
    }

    private function ensureNode(array &$container, string $key, string $level, string $code, string $title, float $pagu, float $alloc, float $rem): void
    {
        if (! isset($container[$key])) {
            $container[$key] = [
                'key' => $key,
                'level' => $level,
                'code' => $code,
                'title' => $title,
                'pagu_amount' => 0.0,
                'allocated_amount' => 0.0,
                'remaining_amount' => 0.0,
                'item_count' => 0,
                'children' => [],
            ];
        }

        $container[$key]['pagu_amount'] = round($container[$key]['pagu_amount'] + $pagu, 2);
        $container[$key]['allocated_amount'] = round($container[$key]['allocated_amount'] + $alloc, 2);
        $container[$key]['remaining_amount'] = round($container[$key]['remaining_amount'] + $rem, 2);
        $container[$key]['item_count']++;
    }

    public function updatePackagingMode(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');

        $validated = $request->validate([
            'budget_account_ids' => ['required', 'array', 'min:1'],
            'budget_account_ids.*' => ['integer', 'exists:budget_accounts,id'],
            'packaging_mode' => ['required', 'in:per_item,merge_header,merge_subcomponent'],
        ]);

        BudgetAccount::query()
            ->where('fiscal_year_id', $fyId)
            ->whereIn('id', $validated['budget_account_ids'])
            ->update(['packaging_mode' => $validated['packaging_mode']]);

        $message = match ($validated['packaging_mode']) {
            'merge_subcomponent' => 'Opsi pemaketan diatur menjadi Gabung 1 Paket per Subkomponen.',
            'merge_header' => 'Opsi pemaketan diatur menjadi Gabung 1 Paket per Header.',
            default => 'Opsi pemaketan diatur menjadi Paket Per Item.',
        };

        return response()->json([
            'message' => $message,
            'packaging_mode' => $validated['packaging_mode'],
        ]);
    }

    private function flattenChildren(array $nodes): array
    {
        $result = [];
        foreach ($nodes as $node) {
            if (! empty($node['children']) && is_array($node['children'])) {
                $firstKey = array_key_first($node['children']);
                if (is_string($firstKey)) {
                    $node['children'] = $this->flattenChildren($node['children']);
                }
            }

            if ($node['level'] === 'subkomponen') {
                $descItems = $this->collectDescendantItems($node);
                $node['can_merge'] = count($descItems) > 0;
                $node['merge_target_mode'] = 'merge_subcomponent';
                $node['locked_by_subcomponent'] = false;
                if ($node['can_merge']) {
                    $allSubMerged = collect($descItems)->every(fn ($c) => ($c['packaging_mode'] ?? 'per_item') === 'merge_subcomponent');
                    $node['packaging_mode'] = $allSubMerged ? 'merge_subcomponent' : 'per_item';
                    $node['direct_item_ids'] = array_values(array_map(fn ($c) => $c['id'], $descItems));
                    $node['available_item_ids'] = array_values(array_map(
                        fn ($c) => $c['id'],
                        array_filter($descItems, fn ($c) => ($c['remaining_amount'] ?? 0) > 0)
                    ));
                    $node['merge_title'] = $this->buildSubcomponentMergeTitle($node, $descItems);
                } else {
                    $node['packaging_mode'] = null;
                    $node['direct_item_ids'] = [];
                    $node['available_item_ids'] = [];
                }
            } elseif ($node['level'] !== 'item') {
                $directItems = array_values(array_filter($node['children'] ?? [], fn ($c) => ($c['level'] ?? '') === 'item'));
                $node['can_merge'] = count($directItems) > 0;
                $node['merge_target_mode'] = 'merge_header';
                if ($node['can_merge']) {
                    $allSubMerged = collect($directItems)->every(fn ($c) => ($c['packaging_mode'] ?? 'per_item') === 'merge_subcomponent');
                    $allHeaderMerged = collect($directItems)->every(fn ($c) => ($c['packaging_mode'] ?? 'per_item') === 'merge_header');
                    $node['locked_by_subcomponent'] = $allSubMerged;
                    $node['packaging_mode'] = $allSubMerged ? 'merge_subcomponent' : ($allHeaderMerged ? 'merge_header' : 'per_item');
                    $node['direct_item_ids'] = array_values(array_map(fn ($c) => $c['id'], $directItems));
                    $node['available_item_ids'] = array_values(array_map(
                        fn ($c) => $c['id'],
                        array_filter($directItems, fn ($c) => ($c['remaining_amount'] ?? 0) > 0)
                    ));
                    $node['merge_title'] = $node['title'];
                } else {
                    $node['locked_by_subcomponent'] = false;
                    $node['packaging_mode'] = null;
                    $node['direct_item_ids'] = [];
                    $node['available_item_ids'] = [];
                }
            }

            $result[] = $node;
        }

        return $result;
    }

    private function collectDescendantItems(array $node): array
    {
        $items = [];
        foreach ($node['children'] ?? [] as $child) {
            if (($child['level'] ?? '') === 'item') {
                $items[] = $child;
            } else {
                array_push($items, ...$this->collectDescendantItems($child));
            }
        }

        return $items;
    }

    private function buildSubcomponentMergeTitle(array $subkNode, array $descItems): string
    {
        $first = $descItems[0] ?? [];
        $codePath = implode('.', array_filter([
            $first['program_code'] ?? '',
            $first['activity_code'] ?? '',
            $first['kro_code'] ?? '',
            $first['ro_code'] ?? '',
            $first['component_code'] ?? '',
            $subkNode['code'] ?? '',
        ]));

        foreach ($subkNode['children'] ?? [] as $akunNode) {
            foreach ($akunNode['children'] ?? [] as $child) {
                if (($child['level'] ?? '') === 'kelompok' && ! empty($child['title'])) {
                    return "Subkomponen {$subkNode['code']} ({$codePath}) — {$child['title']}";
                }
            }
        }

        return "Paket Subkomponen {$subkNode['code']} ({$codePath})";
    }

    public function rawRkaItems(Request $request): JsonResponse
    {
        $fyId = $request->attributes->get('fiscal_year_id');
        $query = RkaItem::query()->where('fiscal_year_id', $fyId);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('rincian', 'like', "%{$search}%")
                    ->orWhere('kdakun', 'like', "%{$search}%");
            });
        }

        return response()->json($query->orderBy('row_number')->paginate((int) $request->query('per_page', 50)));
    }

    private function filteredQuery(Request $request, int $fyId): Builder
    {
        $query = BudgetAccount::query()->where('fiscal_year_id', $fyId);

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('account_code', 'like', "%{$search}%")
                    ->orWhere('program_code', 'like', "%{$search}%")
                    ->orWhere('activity_code', 'like', "%{$search}%")
                    ->orWhere('kro_code', 'like', "%{$search}%")
                    ->orWhere('ro_code', 'like', "%{$search}%")
                    ->orWhere('component_code', 'like', "%{$search}%");
            });
        }

        if ($prog = $request->query('program_code')) {
            $query->where('program_code', $prog);
        }
        if ($act = $request->query('activity_code')) {
            $query->where('activity_code', $act);
        }
        if ($acc = $request->query('account_code')) {
            $query->where('account_code', $acc);
        }
        if ($comp = $request->query('component_code')) {
            $query->where('component_code', $comp);
        }
        if ($src = $request->query('source_of_fund_code')) {
            $query->where('source_of_fund_code', $src);
        }

        $availability = $request->query('availability');
        if ($availability === 'available') {
            $query->where('remaining_amount', '>', 0);
        } elseif ($availability === 'allocated') {
            $query->where('allocated_amount', '>', 0);
        } elseif ($availability === 'exhausted') {
            $query->where('remaining_amount', '<=', 0);
        }

        return $query;
    }
}

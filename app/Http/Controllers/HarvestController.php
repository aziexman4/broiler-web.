<?php

namespace App\Http\Controllers;

use App\Models\CashFlow;
use App\Models\Flock;
use App\Models\Harvest;
use App\Models\Payroll;
use App\Models\SystemSetting;
use App\Services\FlockMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class HarvestController extends Controller
{
    /**
     * Ensure only enterprise owners can run harvests on active flocks.
     */
    private function authorizeActiveHarvest(Flock $flock): void
    {
        Gate::authorize('manage-enterprise');
        abort_if(
            $flock->status === 'closed',
            403,
            'Siklus kandang ini sudah ditutup (Closed) dan tidak dapat dipanen ulang.'
        );
    }

    /**
     * Generate a sequential harvest receipt number for the given date.
     */
    private function generateReceiptNumber(string $harvestDate): string
    {
        $datePrefix = \Carbon\Carbon::parse($harvestDate)->format('Ymd');
        $prefix = "NP-{$datePrefix}-";
        $existingCount = Harvest::where('receipt_number', 'like', "{$prefix}%")->count();

        return $prefix . str_pad((string) ($existingCount + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Record harvest financials, per-sack weighings, optionally close flock (final harvest vs thinning), and post cash-in transaction atomically.
     */
    private function recordHarvestAndCloseFlock(Flock $flock, array $params, bool $closeFlock = true): Harvest
    {
        return DB::transaction(function () use ($flock, $params, $closeFlock) {
            $totalFeedConsumed = (float) $flock->dailyRecords()
                ->sum(DB::raw('feed_pre_starter_kg + feed_starter_kg + feed_finisher_kg'));
            $cumulativeFeedCost = $totalFeedConsumed * $params['feed_price_per_kg'];
            $priorFeedCost = (float) $flock->harvests()->sum('total_feed_cost');
            $priorChickensSold = (int) $flock->harvests()->sum('total_chickens_sold');

            $docPrice = (float) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);
            $fullDocCost = $flock->initial_population * $docPrice;
            $priorDocAllocated = $flock->initial_population > 0
                ? round($fullDocCost * min(1, $priorChickensSold / $flock->initial_population), 2)
                : 0.0;

            if ($closeFlock) {
                $totalFeedCost = max(0.0, $cumulativeFeedCost - $priorFeedCost);
                $allocatedDocCost = max(0.0, $fullDocCost - $priorDocAllocated);
            } else {
                $shareRatio = $flock->initial_population > 0
                    ? min(1.0, $params['total_chickens_sold'] / $flock->initial_population)
                    : 1.0;
                $totalFeedCost = round(max(0.0, $cumulativeFeedCost - $priorFeedCost) * $shareRatio, 2);
                $allocatedDocCost = round($fullDocCost * $shareRatio, 2);
            }

            $grossRevenue = $params['total_weight_kg'] * $params['chicken_price_per_kg'];
            $netProfit = $grossRevenue - $totalFeedCost - $allocatedDocCost;
            $receiptNumber = !empty($params['receipt_number'])
                ? $params['receipt_number']
                : $this->generateReceiptNumber($params['harvest_date']);

            $paymentStatus = $params['payment_status'] ?? 'paid';
            $paidAmount = match ($paymentStatus) {
                'unpaid' => 0.0,
                'partial' => round(min($grossRevenue, max(0.0, (float) ($params['paid_amount'] ?? 0))), 2),
                default => round($grossRevenue, 2),
            };
            if ($paidAmount <= 0 && $grossRevenue > 0) {
                $paymentStatus = 'unpaid';
            } elseif ($grossRevenue > 0 && $paidAmount >= $grossRevenue) {
                $paymentStatus = 'paid';
                $paidAmount = round($grossRevenue, 2);
            } elseif ($paidAmount > 0 && $paidAmount < $grossRevenue) {
                $paymentStatus = 'partial';
            }
            $paidAt = $paidAmount > 0 ? $params['harvest_date'] : null;

            $harvest = $flock->harvests()->create([
                'receipt_number' => $receiptNumber,
                'harvest_date' => $params['harvest_date'],
                'total_chickens_sold' => $params['total_chickens_sold'],
                'total_weight_kg' => $params['total_weight_kg'],
                'gross_weight_kg' => $params['gross_weight_kg'] ?? $params['total_weight_kg'],
                'tare_weight_kg' => $params['tare_weight_kg'] ?? 0,
                'buyer_name' => $params['buyer_name'],
                'vehicle_number' => $params['vehicle_number'] ?? null,
                'notes' => $params['notes'] ?? null,
                'chicken_price_per_kg' => $params['chicken_price_per_kg'],
                'feed_price_per_kg' => $params['feed_price_per_kg'],
                'total_feed_cost' => $totalFeedCost,
                'gross_revenue' => $grossRevenue,
                'net_profit' => $netProfit,
                'revenue' => $grossRevenue,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'paid_at' => $paidAt,
            ]);

            if (!empty($params['weighings'])) {
                $sackNumber = 1;
                foreach ($params['weighings'] as $row) {
                    $harvest->weighings()->create([
                        'sack_number' => $sackNumber++,
                        'chicken_count' => (int) $row['chicken_count'],
                        'weight_kg' => round((float) $row['weight_kg'], 2),
                    ]);
                }
            }

            if ($closeFlock) {
                $flock->update([
                    'status' => 'closed',
                    'closed_at' => $params['harvest_date'],
                ]);
            }

            if ($paidAmount > 0) {
                $labelPrefix = match ($paymentStatus) {
                    'partial' => 'DP Panen Penjarangan',
                    default => $closeFlock ? 'Pendapatan Panen' : 'Pendapatan Panen Penjarangan',
                };
                CashFlow::create([
                    'transaction_date' => $params['harvest_date'],
                    'description' => "{$labelPrefix} {$flock->name} ({$params['buyer_name']}) - {$receiptNumber}",
                    'type' => 'in',
                    'amount' => (int) round($paidAmount),
                ]);
            }

            return $harvest;
        });
    }

    /**
     * Display global financial and harvest history dashboard.
     */
    public function index()
    {
        $harvests = Harvest::with('flock')
            ->orderBy('harvest_date', 'asc')
            ->get();

        $payrollsByFlock = Payroll::selectRaw('flock_id, SUM(total_paid) as total_labor')
            ->groupBy('flock_id')
            ->pluck('total_labor', 'flock_id');

        $harvestsByFlock = $harvests->groupBy('flock_id');
        foreach ($harvestsByFlock as $flockId => $flockHarvests) {
            $flockLaborCost = (float) ($payrollsByFlock[$flockId] ?? 0);
            $flockTotalBirds = (int) $flockHarvests->sum('total_chickens_sold');
            $remainingLabor = $flockLaborCost;
            $lastIndex = $flockHarvests->count() - 1;

            foreach ($flockHarvests->values() as $idx => $harvest) {
                if ($idx === $lastIndex) {
                    $allocatedLabor = round(max(0.0, $remainingLabor), 2);
                } elseif ($flockTotalBirds > 0) {
                    $allocatedLabor = round($flockLaborCost * ($harvest->total_chickens_sold / $flockTotalBirds), 2);
                    $remainingLabor -= $allocatedLabor;
                } else {
                    $allocatedLabor = round($flockLaborCost / max(1, $flockHarvests->count()), 2);
                    $remainingLabor -= $allocatedLabor;
                }

                $harvest->labor_cost = $allocatedLabor;
                $harvest->true_net_profit = (float) $harvest->net_profit - $allocatedLabor;
            }
        }

        $total_net_profit = $harvests->sum('true_net_profit');
        $total_operating_profit = $harvests->sum('net_profit');
        $total_labor_cost = $harvests->sum('labor_cost');
        $total_revenue = $harvests->sum('gross_revenue');
        $total_weight = $harvests->sum('total_weight_kg');

        $chartLabels = $harvests->map(function ($harvest) {
            $flockName = $harvest->flock ? $harvest->flock->name : 'Kandang';
            $date = \Carbon\Carbon::parse($harvest->harvest_date)->format('d M Y');
            return "{$flockName} ({$date})";
        });

        $chartData = $harvests->pluck('true_net_profit');

        return view('harvests.history', compact(
            'harvests',
            'total_net_profit',
            'total_operating_profit',
            'total_labor_cost',
            'total_revenue',
            'total_weight',
            'chartLabels',
            'chartData'
        ));
    }

    /**
     * Show the form for creating a new harvest record (nota panen & timbang per karung) for a flock.
     */
    public function create(Flock $flock)
    {
        $this->authorizeActiveHarvest($flock);

        $totalMortality = $flock->dailyRecords()->sum('mortality');
        $totalCulling = $flock->dailyRecords()->sum('culling');
        $alreadyHarvested = (int) $flock->harvests()->sum('total_chickens_sold');
        $livePopulation = max(0, $flock->initial_population - $totalMortality - $totalCulling - $alreadyHarvested);

        $defaultMarketPrice = (int) (SystemSetting::where('key', 'global_market_price')->value('value') ?? 23000);
        $autoFeedPrice = FlockMetricsService::getWeightedAverageFeedPrice(now()->format('Y-m-d'));
        $nextReceiptNumber = $this->generateReceiptNumber(now()->format('Y-m-d'));
        $recentBuyers = Harvest::query()
            ->whereNotNull('buyer_name')
            ->where('buyer_name', '!=', 'Auto-Harvest (Proyeksi Otomatis)')
            ->orderByDesc('harvest_date')
            ->distinct()
            ->limit(15)
            ->pluck('buyer_name');

        return view('harvests.create', compact(
            'flock',
            'livePopulation',
            'alreadyHarvested',
            'defaultMarketPrice',
            'autoFeedPrice',
            'nextReceiptNumber',
            'recentBuyers'
        ));
    }

    /**
     * Store a newly created harvest record (supports per-sack weighings, partial thinning, or final close).
     */
    public function store(Request $request, Flock $flock)
    {
        $this->authorizeActiveHarvest($flock);

        $totalMortality = $flock->dailyRecords()->sum('mortality');
        $totalCulling = $flock->dailyRecords()->sum('culling');
        $alreadyHarvested = (int) $flock->harvests()->sum('total_chickens_sold');
        $availableChickens = max(0, $flock->initial_population - $totalMortality - $totalCulling - $alreadyHarvested);

        $weighingsInput = collect($request->input('weighings', []))
            ->filter(fn ($row) => is_array($row) && ($row['weight_kg'] ?? '') !== '' && $row['weight_kg'] !== null)
            ->values()
            ->all();

        $request->merge(['weighings' => $weighingsInput]);

        $validated = $request->validate([
            'receipt_number' => 'nullable|string|max:100',
            'harvest_date' => 'required|date',
            'chickens_sold' => ['nullable', 'integer', 'min:1', 'max:' . max(1, $availableChickens)],
            'total_weight_kg' => [empty($weighingsInput) ? 'required' : 'nullable', 'numeric', 'min:0.01'],
            'chicken_price_per_kg' => 'required|numeric|min:0',
            'feed_price_per_kg' => 'nullable|numeric|min:0',
            'buyer_name' => 'required|string|max:255',
            'vehicle_number' => 'nullable|string|max:50',
            'tare_weight_kg' => 'nullable|numeric|min:0|max:5000',
            'notes' => 'nullable|string|max:1000',
            'payment_status' => 'nullable|in:paid,partial,unpaid',
            'paid_amount' => 'nullable|numeric|min:0',
            'close_flock' => 'nullable|boolean',
            'weighings' => 'nullable|array',
            'weighings.*.chicken_count' => 'required_with:weighings|integer|min:1|max:500',
            'weighings.*.weight_kg' => 'required_with:weighings|numeric|min:0.01|max:5000',
        ]);

        if (!empty($weighingsInput)) {
            $totalChickensSold = (int) collect($validated['weighings'])->sum('chicken_count');
            $grossWeightKg = round((float) collect($validated['weighings'])->sum('weight_kg'), 2);
            $tareWeightKg = isset($validated['tare_weight_kg']) && $validated['tare_weight_kg'] !== null
                ? round((float) $validated['tare_weight_kg'], 2)
                : round(count($validated['weighings']) * 0.2, 2);
            $totalWeightKg = round(max(0.01, $grossWeightKg - $tareWeightKg), 2);

            if ($availableChickens > 0 && $totalChickensSold > $availableChickens) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'weighings' => "Total ayam dari rincian karung ({$totalChickensSold} ekor) melebihi sisa ayam tersedia di kandang ({$availableChickens} ekor).",
                    ]);
            }
        } else {
            $totalChickensSold = isset($validated['chickens_sold']) && $validated['chickens_sold'] !== null
                ? (int) $validated['chickens_sold']
                : $availableChickens;
            $tareWeightKg = round((float) ($validated['tare_weight_kg'] ?? 0), 2);
            $totalWeightKg = round((float) $validated['total_weight_kg'], 2);
            $grossWeightKg = round($totalWeightKg + $tareWeightKg, 2);
        }

        $shouldCloseFlock = !$request->has('close_flock') || $request->boolean('close_flock');
        $resolvedFeedPrice = isset($validated['feed_price_per_kg']) && $validated['feed_price_per_kg'] !== null
            ? (float) $validated['feed_price_per_kg']
            : FlockMetricsService::getWeightedAverageFeedPrice($validated['harvest_date']);

        $harvest = $this->recordHarvestAndCloseFlock($flock, [
            'receipt_number' => $validated['receipt_number'] ?? null,
            'harvest_date' => $validated['harvest_date'],
            'total_chickens_sold' => $totalChickensSold,
            'total_weight_kg' => $totalWeightKg,
            'gross_weight_kg' => $grossWeightKg,
            'tare_weight_kg' => $tareWeightKg,
            'buyer_name' => $validated['buyer_name'],
            'vehicle_number' => $validated['vehicle_number'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'chicken_price_per_kg' => (float) $validated['chicken_price_per_kg'],
            'feed_price_per_kg' => $resolvedFeedPrice,
            'payment_status' => $validated['payment_status'] ?? 'paid',
            'paid_amount' => $validated['paid_amount'] ?? null,
            'weighings' => $validated['weighings'] ?? [],
        ], $shouldCloseFlock);

        $msg = $shouldCloseFlock
            ? "Nota panen akhir ({$harvest->receipt_number}) berhasil disimpan & tercatat di Arus Kas. Kandang ini sekarang ditutup."
            : "Nota panen penjarangan ({$harvest->receipt_number}) berhasil disimpan & tercatat di Arus Kas. Siklus kandang tetap aktif.";

        return redirect()->route('harvests.receipt', [$flock, $harvest])->with('success', $msg);
    }

    /**
     * Find the CashFlow record linked to a harvest receipt.
     */
    private function findLinkedCashFlow(Flock $flock, Harvest $harvest): ?CashFlow
    {
        if (!empty($harvest->receipt_number)) {
            $byReceipt = CashFlow::where('type', 'in')
                ->where('description', 'like', "% - {$harvest->receipt_number}")
                ->latest('id')
                ->first();
            if ($byReceipt) {
                return $byReceipt;
            }
        }

        return CashFlow::where('type', 'in')
            ->whereDate('transaction_date', $harvest->harvest_date)
            ->where('description', 'like', "%{$flock->name} ({$harvest->buyer_name})%")
            ->latest('id')
            ->first();
    }

    /**
     * Display printable harvest receipt (Nota Panen) with per-sack weighing breakdown.
     */
    public function receipt(Flock $flock, Harvest $harvest)
    {
        Gate::authorize('manage-enterprise');
        abort_if($harvest->flock_id !== $flock->id, 404);

        $flock->load('coop');
        $harvest->load('weighings');

        return view('harvests.receipt', compact('flock', 'harvest'));
    }

    /**
     * Show the form for editing an existing harvest receipt (only while flock is active).
     */
    public function edit(Flock $flock, Harvest $harvest)
    {
        $this->authorizeActiveHarvest($flock);
        abort_if($harvest->flock_id !== $flock->id, 404);

        $harvest->load('weighings');

        $totalMortality = $flock->dailyRecords()->sum('mortality');
        $totalCulling = $flock->dailyRecords()->sum('culling');
        $otherHarvested = (int) $flock->harvests()->where('id', '!=', $harvest->id)->sum('total_chickens_sold');
        $maxAvailable = max(0, $flock->initial_population - $totalMortality - $totalCulling - $otherHarvested);

        $recentBuyers = Harvest::query()
            ->whereNotNull('buyer_name')
            ->where('buyer_name', '!=', 'Auto-Harvest (Proyeksi Otomatis)')
            ->orderByDesc('harvest_date')
            ->distinct()
            ->limit(15)
            ->pluck('buyer_name');

        $autoFeedPrice = FlockMetricsService::getWeightedAverageFeedPrice(
            optional($harvest->harvest_date)->format('Y-m-d')
        );

        return view('harvests.edit', compact('flock', 'harvest', 'maxAvailable', 'otherHarvested', 'recentBuyers', 'autoFeedPrice'));
    }

    /**
     * Update an existing harvest receipt, sync per-sack weighings, and update CashFlow atomically.
     */
    public function update(Request $request, Flock $flock, Harvest $harvest)
    {
        $this->authorizeActiveHarvest($flock);
        abort_if($harvest->flock_id !== $flock->id, 404);

        $totalMortality = $flock->dailyRecords()->sum('mortality');
        $totalCulling = $flock->dailyRecords()->sum('culling');
        $otherHarvested = (int) $flock->harvests()->where('id', '!=', $harvest->id)->sum('total_chickens_sold');
        $availableChickens = max(0, $flock->initial_population - $totalMortality - $totalCulling - $otherHarvested);

        $weighingsInput = collect($request->input('weighings', []))
            ->filter(fn ($row) => is_array($row) && ($row['weight_kg'] ?? '') !== '' && $row['weight_kg'] !== null)
            ->values()
            ->all();

        $request->merge(['weighings' => $weighingsInput]);

        $validated = $request->validate([
            'receipt_number' => 'nullable|string|max:100',
            'harvest_date' => 'required|date',
            'chickens_sold' => ['nullable', 'integer', 'min:1', 'max:' . max(1, $availableChickens)],
            'total_weight_kg' => [empty($weighingsInput) ? 'required' : 'nullable', 'numeric', 'min:0.01'],
            'chicken_price_per_kg' => 'required|numeric|min:0',
            'feed_price_per_kg' => 'nullable|numeric|min:0',
            'buyer_name' => 'required|string|max:255',
            'vehicle_number' => 'nullable|string|max:50',
            'tare_weight_kg' => 'nullable|numeric|min:0|max:5000',
            'notes' => 'nullable|string|max:1000',
            'payment_status' => 'nullable|in:paid,partial,unpaid',
            'paid_amount' => 'nullable|numeric|min:0',
            'close_flock' => 'nullable|boolean',
            'weighings' => 'nullable|array',
            'weighings.*.chicken_count' => 'required_with:weighings|integer|min:1|max:500',
            'weighings.*.weight_kg' => 'required_with:weighings|numeric|min:0.01|max:5000',
        ]);

        if (!empty($weighingsInput)) {
            $totalChickensSold = (int) collect($validated['weighings'])->sum('chicken_count');
            $grossWeightKg = round((float) collect($validated['weighings'])->sum('weight_kg'), 2);
            $tareWeightKg = isset($validated['tare_weight_kg']) && $validated['tare_weight_kg'] !== null
                ? round((float) $validated['tare_weight_kg'], 2)
                : round(count($validated['weighings']) * 0.2, 2);
            $totalWeightKg = round(max(0.01, $grossWeightKg - $tareWeightKg), 2);

            if ($availableChickens > 0 && $totalChickensSold > $availableChickens) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'weighings' => "Total ayam dari rincian karung ({$totalChickensSold} ekor) melebihi sisa ayam tersedia di kandang ({$availableChickens} ekor).",
                    ]);
            }
        } else {
            $totalChickensSold = isset($validated['chickens_sold']) && $validated['chickens_sold'] !== null
                ? (int) $validated['chickens_sold']
                : (int) $harvest->total_chickens_sold;
            $tareWeightKg = round((float) ($validated['tare_weight_kg'] ?? $harvest->tare_weight_kg ?? 0), 2);
            $totalWeightKg = round((float) $validated['total_weight_kg'], 2);
            $grossWeightKg = round($totalWeightKg + $tareWeightKg, 2);
        }

        $shouldCloseFlock = $request->boolean('close_flock');
        $resolvedFeedPrice = isset($validated['feed_price_per_kg']) && $validated['feed_price_per_kg'] !== null
            ? (float) $validated['feed_price_per_kg']
            : FlockMetricsService::getWeightedAverageFeedPrice($validated['harvest_date']);

        DB::transaction(function () use ($flock, $harvest, $validated, $totalChickensSold, $totalWeightKg, $grossWeightKg, $tareWeightKg, $shouldCloseFlock, $resolvedFeedPrice) {
            $linkedCashFlow = $this->findLinkedCashFlow($flock, $harvest);

            $totalFeedConsumed = (float) $flock->dailyRecords()
                ->sum(DB::raw('feed_pre_starter_kg + feed_starter_kg + feed_finisher_kg'));
            $cumulativeFeedCost = $totalFeedConsumed * $resolvedFeedPrice;
            $priorFeedCost = (float) $flock->harvests()->where('id', '!=', $harvest->id)->sum('total_feed_cost');
            $priorChickensSold = (int) $flock->harvests()->where('id', '!=', $harvest->id)->sum('total_chickens_sold');

            $docPrice = (float) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);
            $fullDocCost = $flock->initial_population * $docPrice;
            $priorDocAllocated = $flock->initial_population > 0
                ? round($fullDocCost * min(1, $priorChickensSold / $flock->initial_population), 2)
                : 0.0;

            if ($shouldCloseFlock) {
                $totalFeedCost = max(0.0, $cumulativeFeedCost - $priorFeedCost);
                $allocatedDocCost = max(0.0, $fullDocCost - $priorDocAllocated);
            } else {
                $shareRatio = $flock->initial_population > 0
                    ? min(1.0, $totalChickensSold / $flock->initial_population)
                    : 1.0;
                $totalFeedCost = round(max(0.0, $cumulativeFeedCost - $priorFeedCost) * $shareRatio, 2);
                $allocatedDocCost = round($fullDocCost * $shareRatio, 2);
            }

            $grossRevenue = $totalWeightKg * (float) $validated['chicken_price_per_kg'];
            $netProfit = $grossRevenue - $totalFeedCost - $allocatedDocCost;
            $receiptNumber = !empty($validated['receipt_number'])
                ? $validated['receipt_number']
                : ($harvest->receipt_number ?: $this->generateReceiptNumber($validated['harvest_date']));

            $harvest->update([
                'receipt_number' => $receiptNumber,
                'harvest_date' => $validated['harvest_date'],
                'total_chickens_sold' => $totalChickensSold,
                'total_weight_kg' => $totalWeightKg,
                'gross_weight_kg' => $grossWeightKg,
                'tare_weight_kg' => $tareWeightKg,
                'buyer_name' => $validated['buyer_name'],
                'vehicle_number' => $validated['vehicle_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'chicken_price_per_kg' => (float) $validated['chicken_price_per_kg'],
                'feed_price_per_kg' => $resolvedFeedPrice,
                'total_feed_cost' => $totalFeedCost,
                'gross_revenue' => $grossRevenue,
                'net_profit' => $netProfit,
                'revenue' => $grossRevenue,
            ]);

            $harvest->weighings()->delete();
            if (!empty($validated['weighings'])) {
                $sackNumber = 1;
                foreach ($validated['weighings'] as $row) {
                    $harvest->weighings()->create([
                        'sack_number' => $sackNumber++,
                        'chicken_count' => (int) $row['chicken_count'],
                        'weight_kg' => round((float) $row['weight_kg'], 2),
                    ]);
                }
            }

            $labelPrefix = $shouldCloseFlock ? 'Pendapatan Panen' : 'Pendapatan Panen Penjarangan';
            $cashFlowData = [
                'transaction_date' => $validated['harvest_date'],
                'description' => "{$labelPrefix} {$flock->name} ({$validated['buyer_name']}) - {$receiptNumber}",
                'type' => 'in',
                'amount' => (int) round($grossRevenue),
            ];

            if ($grossRevenue > 0) {
                if ($linkedCashFlow) {
                    $linkedCashFlow->update($cashFlowData);
                } else {
                    CashFlow::create($cashFlowData);
                }
            } elseif ($linkedCashFlow) {
                $linkedCashFlow->delete();
            }

            if ($shouldCloseFlock) {
                $flock->update([
                    'status' => 'closed',
                    'closed_at' => $validated['harvest_date'],
                ]);
            }
        });

        $msg = $shouldCloseFlock
            ? "Nota panen ({$harvest->receipt_number}) diperbarui & siklus kandang ditutup."
            : "Nota panen ({$harvest->receipt_number}) berhasil diperbarui & disinkronkan ke Arus Kas.";

        return redirect()->route('harvests.receipt', [$flock, $harvest])->with('success', $msg);
    }

    /**
     * Delete a harvest receipt and its linked CashFlow entry (only while flock is active).
     */
    public function destroy(Flock $flock, Harvest $harvest)
    {
        $this->authorizeActiveHarvest($flock);
        abort_if($harvest->flock_id !== $flock->id, 404);

        $receiptLabel = $harvest->receipt_number ?? ('#' . $harvest->id);

        DB::transaction(function () use ($flock, $harvest) {
            $linkedCashFlow = $this->findLinkedCashFlow($flock, $harvest);
            if ($linkedCashFlow) {
                $linkedCashFlow->delete();
            }

            $harvest->delete();
        });

        return redirect()->route('flocks.show', $flock)
            ->with('success', "Nota panen ({$receiptLabel}) berhasil dihapus dan Arus Kas telah disesuaikan.");
    }

    /**
     * Record a DP or full settlement payment on an unpaid/partial harvest receipt and post to CashFlow.
     */
    public function settle(Request $request, Flock $flock, Harvest $harvest)
    {
        Gate::authorize('manage-enterprise');
        abort_if($harvest->flock_id !== $flock->id, 404);

        $remaining = $harvest->remaining_amount;
        if ($remaining <= 0) {
            return back()->with('success', 'Nota ini sudah berstatus Lunas.');
        }

        $validated = $request->validate([
            'payment_amount' => ['required', 'numeric', 'min:1', 'max:' . $remaining],
            'payment_date' => 'required|date',
        ]);

        $amount = round((float) $validated['payment_amount'], 2);

        DB::transaction(function () use ($flock, $harvest, $amount, $validated) {
            $total = (float) ($harvest->gross_revenue > 0 ? $harvest->gross_revenue : $harvest->revenue);
            $newPaid = round(min($total, (float) $harvest->paid_amount + $amount), 2);
            $newStatus = $newPaid >= $total ? 'paid' : 'partial';

            $harvest->update([
                'paid_amount' => $newPaid,
                'payment_status' => $newStatus,
                'paid_at' => $validated['payment_date'],
            ]);

            $label = $newStatus === 'paid' ? 'Pelunasan Panen' : 'Cicilan/DP Panen';
            CashFlow::create([
                'transaction_date' => $validated['payment_date'],
                'description' => "{$label} {$flock->name} ({$harvest->buyer_name}) - {$harvest->receipt_number}",
                'type' => 'in',
                'amount' => (int) round($amount),
            ]);
        });

        return back()->with('success', 'Pembayaran sebesar Rp ' . number_format($amount, 0, ',', '.') . ' berhasil dicatat ke Arus Kas.');
    }

    /**
     * Close an active flock cycle manually after partial broker harvests are complete,
     * reconciling any remaining unallocated feed/DOC costs and recording chicken discrepancy/DOA notes.
     */
    public function closeFlock(Request $request, Flock $flock)
    {
        $this->authorizeActiveHarvest($flock);

        if (!$flock->harvests()->exists()) {
            return redirect()->route('flocks.show', $flock)
                ->with('error', 'Siklus belum dapat ditutup karena belum ada nota panen.');
        }

        $validated = $request->validate([
            'closing_notes' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($flock, $validated) {
            $harvests = $flock->harvests()->orderBy('harvest_date')->orderBy('id')->get();
            $latestHarvest = $harvests->last();
            $otherHarvests = $harvests->slice(0, -1);

            $totalMortality = (int) $flock->dailyRecords()->sum('mortality');
            $totalCulling = (int) $flock->dailyRecords()->sum('culling');
            $totalHarvestSold = (int) $harvests->sum('total_chickens_sold');
            $discrepancy = max(0, (int) $flock->initial_population - $totalMortality - $totalCulling - $totalHarvestSold);

            $totalFeedConsumed = (float) $flock->dailyRecords()
                ->sum(DB::raw('feed_pre_starter_kg + feed_starter_kg + feed_finisher_kg'));
            $feedPrice = FlockMetricsService::getWeightedAverageFeedPrice(
                optional($latestHarvest->harvest_date)->format('Y-m-d')
            );
            $cumulativeFeedCost = $totalFeedConsumed * $feedPrice;
            $priorFeedCost = (float) $otherHarvests->sum('total_feed_cost');
            $finalFeedCost = max(0.0, $cumulativeFeedCost - $priorFeedCost);

            $docPrice = (float) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);
            $fullDocCost = $flock->initial_population * $docPrice;
            $priorChickensSold = (int) $otherHarvests->sum('total_chickens_sold');
            $priorDocAllocated = $flock->initial_population > 0
                ? round($fullDocCost * min(1, $priorChickensSold / $flock->initial_population), 2)
                : 0.0;
            $finalDocCost = max(0.0, $fullDocCost - $priorDocAllocated);

            $latestGrossRevenue = (float) $latestHarvest->gross_revenue;
            $latestHarvest->update([
                'total_feed_cost' => round($finalFeedCost, 2),
                'net_profit' => round($latestGrossRevenue - $finalFeedCost - $finalDocCost, 2),
            ]);

            $flock->update([
                'status' => 'closed',
                'closed_at' => $latestHarvest->harvest_date ?? now()->format('Y-m-d'),
                'closing_discrepancy' => $discrepancy,
                'closing_notes' => $validated['closing_notes'] ?? null,
            ]);
        });

        return redirect()->route('flocks.show', $flock)
            ->with('success', "Siklus {$flock->name} berhasil ditutup buku & sisa biaya pakan/DOC telah direkonsiliasi.");
    }

    /**
     * Auto-harvest using existing projected data (1-Click Harvest)
     */
    public function autoStore(Flock $flock)
    {
        $this->authorizeActiveHarvest($flock);

        $totalMortality = $flock->dailyRecords()->sum('mortality');
        $totalCulling = $flock->dailyRecords()->sum('culling');
        $alreadyHarvested = (int) $flock->harvests()->sum('total_chickens_sold');
        $livePopulation = max(0, $flock->initial_population - $totalMortality - $totalCulling - $alreadyHarvested);

        $latestRecord = $flock->dailyRecords()->orderBy('record_date', 'desc')->first();
        $avgWeightGram = $latestRecord->average_weight_gram ?? 1600;
        $totalWeightKg = ($livePopulation * $avgWeightGram) / 1000;

        $marketPrice = (float) (SystemSetting::where('key', 'global_market_price')->value('value') ?? 23000);
        $feedPrice = FlockMetricsService::getWeightedAverageFeedPrice(now()->format('Y-m-d'));

        $this->recordHarvestAndCloseFlock($flock, [
            'harvest_date' => now()->format('Y-m-d'),
            'total_chickens_sold' => $livePopulation,
            'total_weight_kg' => round($totalWeightKg, 2),
            'buyer_name' => 'Auto-Harvest (Proyeksi Otomatis)',
            'chicken_price_per_kg' => $marketPrice,
            'feed_price_per_kg' => $feedPrice,
        ]);

        return redirect()->route('flocks.show', $flock)
            ->with('success', 'Panen berhasil diselesaikan secara otomatis & tercatat di Arus Kas!');
    }

    /**
     * Export Flock harvest report to printable HTML or downloadable PDF via DomPDF.
     */
    public function exportPdf(Request $request, Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        Gate::authorize('view', $flock);

        $flock->load(['coop', 'worker', 'dailyRecords', 'harvests']);
        $coop = $flock->coop;
        $harvest = $flock->harvests->sortByDesc('harvest_date')->first();

        $metrics = FlockMetricsService::calculateForFlock($flock, $flock->dailyRecords, $flock->harvests);
        $totalMortality = $metrics['total_mortality'];
        $totalCulling = $metrics['total_culling'];
        $totalFeed = $metrics['total_feed_kg'];
        $livePopulation = $metrics['live_population'];
        $totalHarvestSold = $metrics['total_harvest_sold'];
        $totalHarvestWeight = $metrics['total_harvest_weight_kg'];
        $fcr = $metrics['fcr'];
        $avgWeight = $metrics['avg_weight_kg'];
        $livability = $metrics['livability'];
        $harvestAge = $metrics['harvest_age'];
        $ip = $metrics['ip'];

        // Financials
        $docPrice = (float) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);
        $totalDocCost = $flock->initial_population * $docPrice;

        $totalFeedCost = (float) $flock->harvests->sum('total_feed_cost');
        $grossRevenue = (float) $flock->harvests->sum('gross_revenue');

        // OPEX (Labor)
        $laborCost = (float) Payroll::where('flock_id', $flock->id)->sum('total_paid');

        $cogs = $totalDocCost + $totalFeedCost;
        $totalExpenses = $cogs + $laborCost;
        $trueNetProfit = $grossRevenue - $totalExpenses;

        $profitMargin = $grossRevenue > 0 ? round(($trueNetProfit / $grossRevenue) * 100, 2) : 0;
        $bepPricePerKg = $totalHarvestWeight > 0 ? round($totalExpenses / $totalHarvestWeight, 2) : 0;

        $viewData = compact(
            'flock',
            'coop',
            'harvest',
            'livePopulation',
            'totalHarvestSold',
            'totalHarvestWeight',
            'totalMortality',
            'totalCulling',
            'totalFeed',
            'fcr',
            'avgWeight',
            'livability',
            'harvestAge',
            'ip',
            'docPrice',
            'totalDocCost',
            'totalFeedCost',
            'grossRevenue',
            'laborCost',
            'cogs',
            'totalExpenses',
            'trueNetProfit',
            'profitMargin',
            'bepPricePerKg'
        );

        if ($request->boolean('download')) {
            $filename = 'laporan_panen_' . Str::slug($flock->name) . '_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.harvest-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.harvest-preview', $viewData);
    }

    /**
     * Print or download PDF Report Nota Panen (individual receipt, per-broker combined, or all-brokers combined).
     */
    public function receiptReport(Request $request, Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        Gate::authorize('view', $flock);

        $flock->load(['coop', 'worker']);

        $query = $flock->harvests()
            ->with('weighings')
            ->orderBy('harvest_date')
            ->orderBy('id');

        $selectedBuyer = $request->query('buyer');
        $selectedHarvestId = $request->query('harvest_id');
        $mode = 'combined_all';

        if (!empty($selectedHarvestId)) {
            $query->where('id', (int) $selectedHarvestId);
            $mode = 'single';
        } elseif (!empty($selectedBuyer)) {
            $query->where('buyer_name', $selectedBuyer);
            $mode = 'combined_broker';
        }

        $harvests = $query->get();
        abort_if($harvests->isEmpty() && $mode === 'single', 404);

        $totalSacks = (int) $harvests->sum(fn ($h) => $h->weighings->count());
        $totalChickens = (int) $harvests->sum('total_chickens_sold');
        $totalWeightKg = round((float) $harvests->sum('total_weight_kg'), 2);
        $totalGross = round((float) $harvests->sum(fn ($h) => $h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue), 2);
        $totalPaid = round((float) $harvests->sum('paid_amount'), 2);
        $totalUnpaid = round(max(0.0, $totalGross - $totalPaid), 2);

        $firstHarvest = $harvests->first();
        $reportTitle = match ($mode) {
            'single' => 'NOTA TIMBANGAN PANEN — ' . ($firstHarvest->receipt_number ?? ('#' . $firstHarvest->id)),
            'combined_broker' => 'REKAP GABUNGAN NOTA PANEN — ' . $selectedBuyer,
            default => 'REKAP GABUNGAN NOTA PANEN — ' . $flock->name,
        };

        $downloadParams = array_filter([
            'flock' => $flock,
            'buyer' => $selectedBuyer,
            'harvest_id' => $selectedHarvestId,
            'download' => 1,
        ], fn ($v) => $v !== null && $v !== '');

        $pdfDownloadUrl = route('reports.harvest-receipts', $downloadParams);

        $viewData = compact(
            'flock',
            'harvests',
            'mode',
            'selectedBuyer',
            'selectedHarvestId',
            'reportTitle',
            'pdfDownloadUrl',
            'totalSacks',
            'totalChickens',
            'totalWeightKg',
            'totalGross',
            'totalPaid',
            'totalUnpaid'
        );

        if ($request->boolean('download')) {
            $slug = match ($mode) {
                'single' => Str::slug($firstHarvest->receipt_number ?? ('nota-' . $firstHarvest->id)),
                'combined_broker' => 'broker-' . Str::slug($selectedBuyer),
                default => 'semua-broker-' . Str::slug($flock->name),
            };
            $filename = "nota_panen_{$slug}_" . date('Y-m-d') . '.pdf';

            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.harvest-receipts-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.harvest-receipts-preview', $viewData);
    }
}

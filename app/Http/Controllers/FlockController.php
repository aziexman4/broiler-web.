<?php

namespace App\Http\Controllers;

use App\Models\CashFlow;
use App\Models\Coop;
use App\Models\Flock;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\FlockMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FlockController extends Controller
{
    /**
     * Display a listing of the flocks filtered by user role.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $baseQuery = Flock::with(['worker', 'coop', 'dailyRecords'])
            ->when(!$user->isOwner(), fn ($query) => $query->where('worker_id', $user->id))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')
            ->orderByDesc('id');

        $flocks = $baseQuery->get()->each(function (Flock $flock) {
            $flock->feed_runway = FlockMetricsService::calculateFeedRunway($flock, $flock->dailyRecords);
        });

        $workers = User::where('role', 'worker')->get();
        $coops = $user->isOwner()
            ? Coop::orderByDesc('is_headquarters')->orderBy('name', 'asc')->get()
            : $flocks->pluck('coop')->filter()->unique('id')->sortBy('name')->values();
        $globalMarketPrice = $user->isOwner()
            ? (\App\Models\SystemSetting::where('key', 'global_market_price')->first()->value ?? 23000)
            : null;
        $docPrice = $user->isOwner()
            ? (\App\Models\SystemSetting::where('key', 'doc_price')->first()->value ?? 8000)
            : null;
        $feedPrice = $user->isOwner()
            ? (\App\Models\SystemSetting::where('key', 'feed_price')->first()->value ?? 9000)
            : null;

        return view('flocks.index', compact('flocks', 'workers', 'coops', 'globalMarketPrice', 'docPrice', 'feedPrice'));
    }

    /**
     * Show the form for creating a new flock.
     */
    public function create()
    {
        Gate::authorize('create', Flock::class);

        $workers = User::where('role', 'worker')->get();
        $coops = Coop::all();
        $docPrice = (int) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);

        return view('flocks.create', compact('workers', 'coops', 'docPrice'));
    }

    /**
     * Store a newly created flock in storage.
     */
    public function store(Request $request)
    {
        Gate::authorize('create', Flock::class);

        $validated = $request->validate([
            'coop_id' => 'nullable|exists:coops,id',
            'name' => 'required|string|max:255',
            'breed' => 'required|string|max:255',
            'start_date' => 'required|date',
            'initial_population' => 'required|integer|min:1',
            'worker_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'worker')],
            'sync_doc_cash_flow' => 'nullable|boolean',
        ]);

        $syncDocCashFlow = $request->boolean('sync_doc_cash_flow');
        $docPrice = (int) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);

        $flock = DB::transaction(function () use ($validated, $syncDocCashFlow, $docPrice) {
            $payload = collect($validated)->except('sync_doc_cash_flow')->all();
            $payload['status'] = 'active';
            $createdFlock = Flock::create($payload);

            if ($syncDocCashFlow) {
                $docTotal = (int) round($createdFlock->initial_population * $docPrice);
                if ($docTotal > 0) {
                    CashFlow::create([
                        'transaction_date' => $createdFlock->start_date,
                        'description' => "Pengadaan DOC ({$createdFlock->breed}, " . number_format($createdFlock->initial_population, 0, ',', '.') . " ekor) — {$createdFlock->name}",
                        'type' => 'out',
                        'amount' => $docTotal,
                    ]);
                }
            }

            return $createdFlock;
        });

        $msg = $syncDocCashFlow
            ? 'Kandang berhasil ditambahkan & biaya modal DOC telah dicatat ke Arus Kas!'
            : 'Kandang berhasil ditambahkan!';

        return redirect()->route('flocks.show', $flock)->with('success', $msg);
    }

    /**
     * Display the specified flock with metrics, charts JSON, and harvest records.
     */
    public function show(Flock $flock)
    {
        Gate::authorize('view', $flock);

        $dailyRecords = $flock->dailyRecords()->orderBy('record_date', 'asc')->get();
        $harvests = $flock->harvests()->with('weighings')->orderBy('harvest_date', 'desc')->orderByDesc('id')->get();

        $metrics = FlockMetricsService::calculateForFlock($flock, $dailyRecords, $harvests);
        $feedRunway = FlockMetricsService::calculateFeedRunway($flock, $dailyRecords);
        $canManageEnterprise = Gate::allows('manage-enterprise');

        $totalMortality = $metrics['total_mortality'];
        $totalCulling = $metrics['total_culling'];
        $livePopulation = $metrics['live_population'];
        $totalFeedConsumed = $metrics['total_feed_kg'];
        $totalHarvestSold = $metrics['total_harvest_sold'];
        $totalHarvestWeight = $metrics['total_harvest_weight_kg'];
        $totalRevenue = $canManageEnterprise ? $metrics['total_revenue'] : 0;

        $fcr = $metrics['fcr'];
        $livability = $metrics['livability'];
        $avgWeightKg = $metrics['avg_weight_kg'];
        $harvestAge = $metrics['harvest_age'];
        $ip = $metrics['ip'];

        $chartDates = $dailyRecords->pluck('record_date')->map(fn($date) => \Carbon\Carbon::parse($date)->format('d M'))->toArray();
        $chartMortality = $dailyRecords->pluck('mortality')->toArray();
        $chartFeed = $dailyRecords->pluck('feed_consumed_kg')->toArray();

        // Feature: BEP Growth Chart & Individual P&L
        $marketPrice = \App\Models\SystemSetting::where('key', 'global_market_price')->first()->value ?? 23000;
        $docPrice = \App\Models\SystemSetting::where('key', 'doc_price')->first()->value ?? 8000;
        $feedPrice = \App\Models\SystemSetting::where('key', 'feed_price')->first()->value ?? 9000;

        $bepLabels = [];
        $actualWeights = [];
        $bepTargets = [];
        $cumulativeFeed = 0;
        $dayCounter = 1;
        $currentPopulation = $flock->initial_population;

        foreach ($dailyRecords as $record) {
            $bepLabels[] = "Hari " . $dayCounter;
            $actualWeights[] = $record->average_weight_gram ?? (40 + ($dayCounter * 45)); 
            
            $cumulativeFeed += $record->feed_consumed_kg;
            $currentPopulation -= ($record->mortality + $record->culling);
            if ($currentPopulation <= 0) $currentPopulation = 1;
            
            $bepTotalCost = ($flock->initial_population * $docPrice) + ($cumulativeFeed * $feedPrice);
            $bepTargetKg = $bepTotalCost / $marketPrice;
            $bepTargetGramPerBird = ($bepTargetKg / $currentPopulation) * 1000;
            
            $bepTargets[] = round($bepTargetGramPerBird, 2);
            $dayCounter++;
        }

        $bepChartData = json_encode([
            'labels' => $bepLabels,
            'actualWeights' => $actualWeights,
            'bepTargets' => $bepTargets
        ]);

        // Individual P&L Calculation (Forecasting: realized partial harvests + remaining alive birds — Owner / manage-enterprise only)
        $remainingPopulation = max(0, $livePopulation - $totalHarvestSold);
        $totalHarvestGrossRevenue = $canManageEnterprise ? (float) $harvests->sum('gross_revenue') : 0.0;
        $totalHarvestFeedCost = $canManageEnterprise ? (float) $harvests->sum('total_feed_cost') : 0.0;
        $totalHarvestNetProfit = $canManageEnterprise ? (float) $harvests->sum('net_profit') : 0.0;
        $totalHarvestPaidAmount = $canManageEnterprise ? (float) $harvests->sum('paid_amount') : 0.0;
        $totalUnpaidAmount = $canManageEnterprise ? max(0.0, $totalHarvestGrossRevenue - $totalHarvestPaidAmount) : 0.0;
        $harvestBuyerCount = $harvests->pluck('buyer_name')->filter()->unique()->count();
        $brokerSummary = $canManageEnterprise
            ? $harvests->groupBy('buyer_name')->map(function ($rows, $buyerName) {
                $gross = (float) $rows->sum('gross_revenue');
                $paid = (float) $rows->sum('paid_amount');

                return [
                    'buyer_name' => $buyerName,
                    'receipts_count' => $rows->count(),
                    'total_chickens' => (int) $rows->sum('total_chickens_sold'),
                    'total_weight_kg' => round((float) $rows->sum('total_weight_kg'), 2),
                    'gross_revenue' => $gross,
                    'paid_amount' => $paid,
                    'unpaid_amount' => round(max(0.0, $gross - $paid), 2),
                ];
            })->sortByDesc('gross_revenue')->values()
            : collect();

        if ($canManageEnterprise) {
            $totalCost = ($flock->initial_population * $docPrice) + ($totalFeedConsumed * $feedPrice);

            $latestRecordObj = $flock->dailyRecords()->orderBy('record_date', 'desc')->first();
            $latestAvgWeightGram = $latestRecordObj->average_weight_gram ?? (40 + ($harvestAge * 45));
            $latestAvgWeightKg = $latestAvgWeightGram / 1000;

            $remainingEstimatedRevenue = $remainingPopulation * $latestAvgWeightKg * $marketPrice;
            $estimatedRevenue = $totalHarvestGrossRevenue + $remainingEstimatedRevenue;
            $netProfit = $estimatedRevenue - $totalCost;
        } else {
            $totalCost = 0;
            $estimatedRevenue = 0;
            $netProfit = 0;
        }

        $latestHarvest = $harvests->first();
        $dailyRecords = $dailyRecords->reverse();
        
        $feedRequests = $flock->feedRequests()->latest()->get();

        return view('flocks.show', compact(
            'flock', 'dailyRecords', 'harvests', 'totalMortality', 'totalCulling', 
            'livePopulation', 'remainingPopulation', 'totalFeedConsumed', 'totalHarvestSold', 'totalHarvestWeight', 
            'totalRevenue', 'totalHarvestGrossRevenue', 'totalHarvestFeedCost', 'totalHarvestNetProfit',
            'totalHarvestPaidAmount', 'totalUnpaidAmount', 'harvestBuyerCount', 'brokerSummary',
            'fcr', 'ip', 'livability', 'avgWeightKg', 'harvestAge',
            'chartDates', 'chartMortality', 'chartFeed', 'latestHarvest', 'bepChartData',
            'totalCost', 'estimatedRevenue', 'netProfit', 'feedRequests', 'feedRunway'
        ));
    }

    /**
     * Show the form for editing the specified flock.
     */
    public function edit(Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        abort_if($flock->status === 'closed', 403, 'Siklus kandang sudah ditutup (Closed). Data siklus tidak dapat diubah.');

        $workers = User::where('role', 'worker')->get();
        $coops = Coop::all();

        return view('flocks.edit', compact('flock', 'workers', 'coops'));
    }

    /**
     * Update the specified flock in storage.
     */
    public function update(Request $request, Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        abort_if($flock->status === 'closed', 403, 'Siklus kandang sudah ditutup (Closed). Data siklus tidak dapat diubah.');

        $validated = $request->validate([
            'coop_id' => 'nullable|exists:coops,id',
            'name' => 'required|string|max:255',
            'breed' => 'required|string|max:255',
            'start_date' => 'required|date',
            'initial_population' => 'required|integer|min:1',
            'worker_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'worker')],
        ]);

        $flock->update($validated);

        return redirect()->route('flocks.show', $flock)->with('success', 'Data kandang berhasil diperbarui!');
    }

    /**
     * Remove the specified flock from storage.
     */
    public function destroy(Flock $flock)
    {
        Gate::authorize('delete', $flock);

        if ($flock->status === 'closed') {
            return redirect()->route('flocks.index')
                ->with('error', "Siklus {$flock->name} sudah berstatus Tutup Buku (Closed) dan tidak dapat dihapus.");
        }

        if ($flock->harvests()->exists() || $flock->payrolls()->exists()) {
            return redirect()->route('flocks.index')
                ->with('error', "Siklus {$flock->name} tidak dapat dihapus karena sudah memiliki data panen atau penggajian.");
        }

        $name = $flock->name;
        $flock->delete();

        return redirect()->route('flocks.index')->with('success', "Kandang {$name} berhasil dihapus!");
    }
}

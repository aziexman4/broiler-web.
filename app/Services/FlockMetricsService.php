<?php

namespace App\Services;

use App\Models\Coop;
use App\Models\FeedInventory;
use App\Models\Flock;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FlockMetricsService
{
    /**
     * Calculate standardized productivity metrics (FCR, Livability, Avg Weight, Harvest Age, IP) for a flock.
     */
    public static function calculateForFlock(
        Flock $flock,
        ?Collection $dailyRecords = null,
        ?Collection $harvests = null
    ): array {
        if ($dailyRecords === null) {
            $flock->loadMissing('dailyRecords');
            $dailyRecords = $flock->dailyRecords;
        }

        if ($harvests === null) {
            $flock->loadMissing('harvests');
            $harvests = $flock->harvests;
        }

        $totalMortality = (int) $dailyRecords->sum('mortality');
        $totalCulling = (int) $dailyRecords->sum('culling');
        $livePopulation = max(0, (int) $flock->initial_population - $totalMortality - $totalCulling);

        $totalFeed = (float) $dailyRecords->sum(
            fn ($record) => (float) $record->feed_pre_starter_kg
                + (float) $record->feed_starter_kg
                + (float) $record->feed_finisher_kg
        );

        $totalHarvestSold = (int) $harvests->sum('total_chickens_sold');
        $totalHarvestWeight = (float) $harvests->sum('total_weight_kg');
        $totalRevenue = (float) $harvests->sum(
            fn ($harvest) => (float) ($harvest->gross_revenue > 0 ? $harvest->gross_revenue : $harvest->revenue)
        );
        $totalNetProfit = round((float) $harvests->sum('net_profit'), 2);

        $fcr = $totalHarvestWeight > 0 ? round($totalFeed / $totalHarvestWeight, 3) : 0.0;
        $livability = $flock->initial_population > 0
            ? round(($livePopulation / $flock->initial_population) * 100, 2)
            : 0.0;
        $avgWeightKg = $totalHarvestSold > 0 ? round($totalHarvestWeight / $totalHarvestSold, 2) : 0.0;

        $startDate = Carbon::parse($flock->start_date);
        $endDate = $harvests->isNotEmpty()
            ? Carbon::parse($harvests->max('harvest_date'))
            : ($flock->closed_at ? Carbon::parse($flock->closed_at) : Carbon::now());

        $harvestAge = max(1, intval($startDate->diffInDays($endDate)));
        $ip = ($fcr > 0 && $harvestAge > 0)
            ? round(($livability * $avgWeightKg) / ($fcr * $harvestAge) * 100, 2)
            : 0.0;

        return [
            'total_mortality' => $totalMortality,
            'total_culling' => $totalCulling,
            'live_population' => $livePopulation,
            'total_feed_kg' => round($totalFeed, 2),
            'total_harvest_sold' => $totalHarvestSold,
            'total_harvest_weight_kg' => round($totalHarvestWeight, 2),
            'total_revenue' => $totalRevenue,
            'net_profit' => $totalNetProfit,
            'fcr' => $fcr,
            'livability' => $livability,
            'avg_weight_kg' => $avgWeightKg,
            'harvest_age' => $harvestAge,
            'ip' => $ip,
        ];
    }

    /**
     * Estimate how many days the remaining coop feed stock will last based on recent daily intake.
     */
    public static function calculateFeedRunway(Flock $flock, ?Collection $dailyRecords = null): array
    {
        $totalStockKg = round(
            (float) ($flock->stock_pre_starter_kg ?? 0)
            + (float) ($flock->stock_starter_kg ?? 0)
            + (float) ($flock->stock_finisher_kg ?? 0),
            2
        );
        $totalStockSak = round($totalStockKg / 50, 1);

        if ($flock->status !== 'active') {
            return [
                'status' => 'closed',
                'total_stock_kg' => $totalStockKg,
                'total_stock_sak' => $totalStockSak,
                'avg_daily_feed_kg' => 0.0,
                'days_remaining' => null,
                'label' => 'Siklus Ditutup',
            ];
        }

        if ($dailyRecords === null) {
            $flock->loadMissing('dailyRecords');
            $dailyRecords = $flock->dailyRecords;
        }

        $recent = $dailyRecords
            ->sortByDesc('record_date')
            ->take(3)
            ->map(fn ($r) => (float) $r->feed_pre_starter_kg + (float) $r->feed_starter_kg + (float) $r->feed_finisher_kg)
            ->filter(fn ($v) => $v > 0);

        $avgDailyFeedKg = $recent->isNotEmpty() ? round($recent->avg(), 2) : 0.0;

        if ($totalStockKg <= 0) {
            return [
                'status' => 'empty',
                'total_stock_kg' => 0.0,
                'total_stock_sak' => 0.0,
                'avg_daily_feed_kg' => $avgDailyFeedKg,
                'days_remaining' => 0.0,
                'label' => 'Stok Habis (0 hari)',
            ];
        }

        if ($avgDailyFeedKg <= 0) {
            return [
                'status' => 'no_data',
                'total_stock_kg' => $totalStockKg,
                'total_stock_sak' => $totalStockSak,
                'avg_daily_feed_kg' => 0.0,
                'days_remaining' => null,
                'label' => 'Belum Ada Konsumsi',
            ];
        }

        $daysRemaining = round($totalStockKg / $avgDailyFeedKg, 1);
        $formattedDays = number_format($daysRemaining, 1, ',', '.');

        if ($daysRemaining < 3.0) {
            $status = 'critical';
            $label = "Menipis! Habis ±{$formattedDays} hari";
        } elseif ($daysRemaining < 7.0) {
            $status = 'warning';
            $label = "Perlu Pesan ±{$formattedDays} hari";
        } else {
            $status = 'safe';
            $label = "Aman ±{$formattedDays} hari";
        }

        return [
            'status' => $status,
            'total_stock_kg' => $totalStockKg,
            'total_stock_sak' => $totalStockSak,
            'avg_daily_feed_kg' => $avgDailyFeedKg,
            'days_remaining' => $daysRemaining,
            'label' => $label,
        ];
    }

    /**
     * Calculate weighted average feed purchase price (Rp/kg) from priced stock-in transactions
     * up to an optional cutoff date, falling back to SystemSetting feed_price.
     */
    public static function getWeightedAverageFeedPrice(?string $asOfDate = null): float
    {
        $query = FeedInventory::where('transaction_type', 'in')
            ->where('quantity_kg', '>', 0)
            ->whereNotNull('price_per_kg')
            ->where('price_per_kg', '>', 0);

        if (!empty($asOfDate)) {
            $query->whereDate('transaction_date', '<=', $asOfDate);
        }

        $row = $query->selectRaw('SUM(quantity_kg * price_per_kg) as total_cost, SUM(quantity_kg) as total_qty')->first();
        $totalQty = (float) ($row->total_qty ?? 0);

        if ($totalQty > 0) {
            return round((float) $row->total_cost / $totalQty, 2);
        }

        // If no purchases exist before cutoff date, fall back to all priced purchases before SystemSetting.
        if (!empty($asOfDate)) {
            $fallbackRow = FeedInventory::where('transaction_type', 'in')
                ->where('quantity_kg', '>', 0)
                ->whereNotNull('price_per_kg')
                ->where('price_per_kg', '>', 0)
                ->selectRaw('SUM(quantity_kg * price_per_kg) as total_cost, SUM(quantity_kg) as total_qty')
                ->first();
            $fallbackQty = (float) ($fallbackRow->total_qty ?? 0);
            if ($fallbackQty > 0) {
                return round((float) $fallbackRow->total_cost / $fallbackQty, 2);
            }
        }

        return (float) (SystemSetting::where('key', 'feed_price')->value('value') ?? 9000);
    }

    /**
     * Determine the tiered IP bonus percentage, tonnage rate, label, and recommended bonus amounts.
     */
    public static function evaluateIpBonus(float $ip, int $baseSalary, float $totalWeightKg = 0.0): array
    {
        if ($ip >= 400) {
            $bonusPercentage = 20;
            $tonnageRatePerKg = 200;
            $bonusTierLabel = 'Sangat Baik';
        } elseif ($ip >= 350) {
            $bonusPercentage = 15;
            $tonnageRatePerKg = 150;
            $bonusTierLabel = 'Baik';
        } elseif ($ip >= 300) {
            $bonusPercentage = 10;
            $tonnageRatePerKg = 100;
            $bonusTierLabel = 'Cukup / Standar';
        } else {
            $bonusPercentage = 0;
            $tonnageRatePerKg = 0;
            $bonusTierLabel = 'Kurang';
        }

        return [
            'bonus_percentage' => $bonusPercentage,
            'bonus_tier_label' => $bonusTierLabel,
            'recommended_bonus' => (int) round($baseSalary * ($bonusPercentage / 100)),
            'tonnage_rate_per_kg' => $tonnageRatePerKg,
            'recommended_tonnage_bonus' => (int) round($totalWeightKg * $tonnageRatePerKg),
        ];
    }

    /**
     * Compute weighted-average OVK cost allocated to a specific flock from linked 'out' records.
     */
    public static function calculateOvkCostForFlock(Flock $flock): array
    {
        $purchasePrices = \App\Models\OvkInventory::selectRaw("
                LOWER(TRIM(item_name)) as item_key,
                LOWER(TRIM(unit)) as unit_key,
                SUM(CASE WHEN total_price IS NOT NULL THEN total_price ELSE 0 END) as sum_price,
                SUM(CASE WHEN total_price IS NOT NULL THEN quantity ELSE 0 END) as sum_qty
            ")
            ->where('transaction_type', 'in')
            ->groupByRaw('LOWER(TRIM(item_name)), LOWER(TRIM(unit))')
            ->get()
            ->mapWithKeys(function ($row) {
                $avg = (float) $row->sum_qty > 0 ? ((float) $row->sum_price / (float) $row->sum_qty) : 0.0;
                return ["{$row->item_key}|{$row->unit_key}" => $avg];
            });

        $usages = \App\Models\OvkInventory::where('flock_id', $flock->id)
            ->where('transaction_type', 'out')
            ->orderBy('record_date', 'asc')
            ->get();

        $items = [];
        $totalOvkCost = 0.0;

        foreach ($usages as $usage) {
            $key = strtolower(trim($usage->item_name)) . '|' . strtolower(trim($usage->unit));
            $unitPrice = (float) ($purchasePrices[$key] ?? 0.0);
            $qty = (float) $usage->quantity;
            $lineTotal = round($qty * $unitPrice, 2);
            $totalOvkCost += $lineTotal;

            $items[] = [
                'record_date' => $usage->record_date,
                'item_name' => $usage->item_name,
                'category' => $usage->category,
                'quantity' => $qty,
                'unit' => $usage->unit,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        return [
            'items' => $items,
            'total_ovk_cost' => round($totalOvkCost, 2),
        ];
    }

    /**
     * Build a complete Farmer Profit & Loss (RHPP) settlement summary for a flock cycle.
     */
    public static function calculateRhppSummary(Flock $flock, array $adjustments = []): array
    {
        $flock->loadMissing(['coop', 'worker', 'dailyRecords', 'harvests']);
        $metrics = self::calculateForFlock($flock, $flock->dailyRecords, $flock->harvests);
        $ovkData = self::calculateOvkCostForFlock($flock);

        $docPrice = (float) (SystemSetting::where('key', 'doc_price')->value('value') ?? 8000);
        $feedPrice = (float) (SystemSetting::where('key', 'feed_price')->value('value') ?? 9000);

        $grossRevenue = (float) $metrics['total_revenue'];
        $harvestFeedCost = (float) $flock->harvests->sum('total_feed_cost');
        $defaultFeedCost = $harvestFeedCost > 0
            ? round($harvestFeedCost, 2)
            : round((float) $metrics['total_feed_kg'] * $feedPrice, 2);
        $defaultDocCost = round((int) $flock->initial_population * $docPrice, 2);

        $bonusMarket = round((float) ($adjustments['bonus_market'] ?? 0), 2);
        $bonusFcr = round((float) ($adjustments['bonus_fcr'] ?? 0), 2);
        $bonusDepletion = round((float) ($adjustments['bonus_depletion'] ?? 0), 2);

        $docCost = array_key_exists('doc_cost', $adjustments) && $adjustments['doc_cost'] !== null && $adjustments['doc_cost'] !== ''
            ? round((float) $adjustments['doc_cost'], 2)
            : $defaultDocCost;
        $feedCost = array_key_exists('feed_cost', $adjustments) && $adjustments['feed_cost'] !== null && $adjustments['feed_cost'] !== ''
            ? round((float) $adjustments['feed_cost'], 2)
            : $defaultFeedCost;
        $ovkCost = array_key_exists('ovk_cost', $adjustments) && $adjustments['ovk_cost'] !== null && $adjustments['ovk_cost'] !== ''
            ? round((float) $adjustments['ovk_cost'], 2)
            : $ovkData['total_ovk_cost'];
        $stampDuty = round((float) ($adjustments['stamp_duty'] ?? 10000), 2);
        $feedUploadFee = round((float) ($adjustments['feed_upload_fee'] ?? 0), 2);
        $penalty = round((float) ($adjustments['penalty'] ?? 0), 2);

        $totalSalesAndBonus = round($grossRevenue + $bonusMarket + $bonusFcr + $bonusDepletion, 2);
        $totalPurchases = round($docCost + $feedCost + $ovkCost + $stampDuty + $feedUploadFee + $penalty, 2);
        $profitBeforeGuarantee = round($totalSalesAndBonus - $totalPurchases, 2);

        $guaranteePercent = round((float) ($adjustments['guarantee_percent'] ?? 10.0), 2);
        $guaranteeAmount = $profitBeforeGuarantee > 0
            ? round($profitBeforeGuarantee * ($guaranteePercent / 100), 2)
            : 0.0;
        $netRhppReceived = round($profitBeforeGuarantee - $guaranteeAmount, 2);

        $depletionTotal = $metrics['total_mortality'] + $metrics['total_culling'];
        $depletionPct = $flock->initial_population > 0
            ? round(($depletionTotal / $flock->initial_population) * 100, 2)
            : 0.0;
        $totalFeedSak = round($metrics['total_feed_kg'] / 50, 2);
        $adgGram = $metrics['harvest_age'] > 0
            ? round((($metrics['avg_weight_kg'] * 1000) - 45) / $metrics['harvest_age'], 2)
            : 0.0;

        return [
            'metrics' => $metrics,
            'ovk_items' => $ovkData['items'],
            'gross_revenue' => $grossRevenue,
            'bonus_market' => $bonusMarket,
            'bonus_fcr' => $bonusFcr,
            'bonus_depletion' => $bonusDepletion,
            'total_sales_and_bonus' => $totalSalesAndBonus,
            'doc_cost' => $docCost,
            'feed_cost' => $feedCost,
            'ovk_cost' => $ovkCost,
            'stamp_duty' => $stampDuty,
            'feed_upload_fee' => $feedUploadFee,
            'penalty' => $penalty,
            'total_purchases' => $totalPurchases,
            'profit_before_guarantee' => $profitBeforeGuarantee,
            'guarantee_percent' => $guaranteePercent,
            'guarantee_amount' => $guaranteeAmount,
            'net_rhpp_received' => $netRhppReceived,
            'depletion_total' => $depletionTotal,
            'depletion_pct' => $depletionPct,
            'total_feed_sak' => $totalFeedSak,
            'adg_gram' => $adgGram,
        ];
    }

    /**
     * Build shared closed-flock benchmarking data, farm averages, and per-coop leaderboard.
     */
    public static function buildBenchmarkReport(?int $coopId = null): array
    {
        $coops = Coop::orderByDesc('is_headquarters')
            ->orderBy('name')
            ->get(['id', 'name', 'manager_name', 'is_headquarters']);

        $flocks = Flock::with(['coop', 'worker', 'harvests', 'dailyRecords'])
            ->where('status', 'closed')
            ->when($coopId !== null, fn ($query) => $query->where('coop_id', $coopId))
            ->orderBy('closed_at', 'asc')
            ->get();

        $analyticsData = [];
        $totalIP = 0.0;
        $totalFCR = 0.0;
        $totalLivability = 0.0;
        $totalAvgWeight = 0.0;
        $totalNetProfit = 0.0;
        $validFlockCount = 0;

        foreach ($flocks as $flock) {
            $harvests = $flock->harvests;
            if ($harvests->isEmpty()) {
                continue;
            }

            $metrics = self::calculateForFlock($flock, $flock->dailyRecords, $harvests);
            $bonusTier = self::evaluateIpBonus($metrics['ip'], 0);
            $closedCarbon = $flock->closed_at ? Carbon::parse($flock->closed_at) : Carbon::parse($harvests->max('harvest_date'));

            $row = [
                'flock_id' => $flock->id,
                'coop_id' => $flock->coop_id,
                'coop_name' => $flock->coop->name ?? 'Tanpa Unit',
                'flock_name' => $flock->name,
                'breed' => $flock->breed,
                'worker_name' => $flock->worker->name ?? 'N/A',
                'start_date' => Carbon::parse($flock->start_date)->format('d M Y'),
                'closed_at' => $closedCarbon->format('d M Y'),
                'closed_timestamp' => $closedCarbon->timestamp,
                'harvest_age' => $metrics['harvest_age'],
                'livability' => $metrics['livability'],
                'avg_weight_kg' => $metrics['avg_weight_kg'],
                'fcr' => $metrics['fcr'],
                'ip' => $metrics['ip'],
                'bonus_tier_label' => $bonusTier['bonus_tier_label'],
                'bonus_percentage' => $bonusTier['bonus_percentage'],
                'gross_revenue' => $metrics['total_revenue'],
                'net_profit' => $metrics['net_profit'],
            ];

            $analyticsData[] = $row;
            $totalNetProfit += $metrics['net_profit'];

            if ($metrics['ip'] > 0) {
                $totalIP += $metrics['ip'];
                $totalFCR += $metrics['fcr'];
                $totalLivability += $metrics['livability'];
                $totalAvgWeight += $metrics['avg_weight_kg'];
                $validFlockCount++;
            }
        }

        $farmAverages = [
            'ip' => $validFlockCount > 0 ? round($totalIP / $validFlockCount, 2) : 0.0,
            'fcr' => $validFlockCount > 0 ? round($totalFCR / $validFlockCount, 3) : 0.0,
            'livability' => $validFlockCount > 0 ? round($totalLivability / $validFlockCount, 2) : 0.0,
            'avg_weight_kg' => $validFlockCount > 0 ? round($totalAvgWeight / $validFlockCount, 2) : 0.0,
            'total_net_profit' => round($totalNetProfit, 2),
            'cycles_count' => count($analyticsData),
        ];

        $recordsByCoop = collect($analyticsData)->groupBy('coop_id');
        $coopBenchmarks = $coops
            ->filter(fn ($coop) => $coopId === null || (int) $coop->id === $coopId)
            ->map(function ($coop) use ($recordsByCoop) {
                $unitRows = $recordsByCoop->get($coop->id, collect());
                $validRows = $unitRows->filter(fn ($item) => $item['ip'] > 0);
                $validCount = $validRows->count();

                return [
                    'coop_id' => $coop->id,
                    'coop_name' => $coop->name,
                    'manager_name' => $coop->manager_name ?? '-',
                    'is_headquarters' => (bool) $coop->is_headquarters,
                    'cycles_count' => $unitRows->count(),
                    'avg_ip' => $validCount > 0 ? round($validRows->avg('ip'), 2) : 0.0,
                    'avg_fcr' => $validCount > 0 ? round($validRows->avg('fcr'), 3) : 0.0,
                    'avg_livability' => $validCount > 0 ? round($validRows->avg('livability'), 2) : 0.0,
                    'avg_weight_kg' => $validCount > 0 ? round($validRows->avg('avg_weight_kg'), 2) : 0.0,
                    'total_net_profit' => round((float) $unitRows->sum('net_profit'), 2),
                ];
            })
            ->sortByDesc('avg_ip')
            ->values()
            ->all();

        $unitHistIpMap = collect($coopBenchmarks)->pluck('avg_ip', 'coop_id');

        $settings = SystemSetting::whereIn('key', ['global_market_price', 'doc_price', 'feed_price'])
            ->pluck('value', 'key');
        $marketPrice = (int) ($settings['global_market_price'] ?? 23000);
        $docPrice = (int) ($settings['doc_price'] ?? 8000);
        $feedPrice = (int) ($settings['feed_price'] ?? 9000);

        $activeFlocks = Flock::with(['coop', 'worker', 'dailyRecords', 'harvests'])
            ->where('status', 'active')
            ->when($coopId !== null, fn ($query) => $query->where('coop_id', $coopId))
            ->orderBy('start_date', 'asc')
            ->get();

        $activeFlockBenchmarks = [];
        foreach ($activeFlocks as $activeFlock) {
            $base = self::calculateForFlock($activeFlock, $activeFlock->dailyRecords, $activeFlock->harvests);
            $sortedDaily = $activeFlock->dailyRecords->sortBy('record_date')->values();
            $latestDaily = $sortedDaily->last();
            $ageDays = $base['harvest_age'];

            $avgWeightGram = ($latestDaily && (int) $latestDaily->average_weight_gram > 0)
                ? (int) $latestDaily->average_weight_gram
                : (40 + ($ageDays * 45));
            $avgWeightKg = round($avgWeightGram / 1000, 3);
            $estimatedBiomassKg = round($base['live_population'] * ($avgWeightGram / 1000), 2);

            $estFcr = $estimatedBiomassKg > 0
                ? round($base['total_feed_kg'] / $estimatedBiomassKg, 3)
                : 0.0;
            $estIp = ($estFcr > 0 && $ageDays > 0)
                ? round(($base['livability'] * ($avgWeightGram / 1000)) / ($estFcr * $ageDays) * 100, 2)
                : 0.0;
            $estBonusTier = self::evaluateIpBonus($estIp, 0);

            $estimatedCost = round(($activeFlock->initial_population * $docPrice) + ($base['total_feed_kg'] * $feedPrice), 2);
            $estimatedRevenue = round($estimatedBiomassKg * $marketPrice, 2);
            $estimatedProfit = round($estimatedRevenue - $estimatedCost, 2);

            $latestDailyMortalityPct = ($latestDaily && $activeFlock->initial_population > 0)
                ? round(((int) $latestDaily->mortality / $activeFlock->initial_population) * 100, 2)
                : 0.0;

            $historicalCoopIp = (float) ($unitHistIpMap[$activeFlock->coop_id] ?? 0.0);
            $ipDelta = $historicalCoopIp > 0 ? round($estIp - $historicalCoopIp, 2) : null;

            $growthPoints = $sortedDaily->map(fn ($rec, $idx) => [
                'day' => $idx + 1,
                'date' => Carbon::parse($rec->record_date)->format('d M'),
                'weight_gram' => (int) ($rec->average_weight_gram ?? 0),
            ])->all();

            $activeFlockBenchmarks[] = [
                'flock_id' => $activeFlock->id,
                'coop_id' => $activeFlock->coop_id,
                'coop_name' => $activeFlock->coop->name ?? 'Tanpa Unit',
                'flock_name' => $activeFlock->name,
                'breed' => $activeFlock->breed,
                'worker_name' => $activeFlock->worker->name ?? 'N/A',
                'start_date' => Carbon::parse($activeFlock->start_date)->format('d M Y'),
                'age_days' => $ageDays,
                'progress_percent' => min(100, (int) round(($ageDays / 35) * 100)),
                'initial_population' => (int) $activeFlock->initial_population,
                'live_population' => $base['live_population'],
                'livability' => $base['livability'],
                'total_feed_kg' => $base['total_feed_kg'],
                'avg_weight_gram' => $avgWeightGram,
                'avg_weight_kg' => $avgWeightKg,
                'estimated_biomass_kg' => $estimatedBiomassKg,
                'est_fcr' => $estFcr,
                'est_ip' => $estIp,
                'est_bonus_tier_label' => $estBonusTier['bonus_tier_label'],
                'historical_coop_ip' => $historicalCoopIp,
                'ip_delta_vs_coop' => $ipDelta,
                'estimated_cost' => $estimatedCost,
                'estimated_revenue' => $estimatedRevenue,
                'estimated_profit' => $estimatedProfit,
                'is_bep_reached' => $estimatedProfit >= 0,
                'has_mortality_warning' => $latestDailyMortalityPct > 0.5,
                'latest_mortality_pct' => $latestDailyMortalityPct,
                'growth_points' => $growthPoints,
            ];
        }

        $activeCol = collect($activeFlockBenchmarks);
        $validActive = $activeCol->filter(fn ($item) => $item['est_ip'] > 0);
        $activeSummary = [
            'count' => $activeCol->count(),
            'total_live_population' => (int) $activeCol->sum('live_population'),
            'avg_est_ip' => $validActive->isNotEmpty() ? round($validActive->avg('est_ip'), 2) : 0.0,
            'avg_est_fcr' => $validActive->isNotEmpty() ? round($validActive->avg('est_fcr'), 3) : 0.0,
            'total_estimated_profit' => round((float) $activeCol->sum('estimated_profit'), 2),
        ];

        return compact(
            'analyticsData',
            'farmAverages',
            'coopBenchmarks',
            'activeFlockBenchmarks',
            'activeSummary',
            'coops'
        );
    }
}

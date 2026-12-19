<?php

namespace App\Http\Controllers;

use App\Models\CashFlow;
use App\Models\Coop;
use App\Models\FeedInventory;
use App\Models\Flock;
use App\Services\FlockMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    /**
     * Export Flock summary and records to CSV (Streamed).
     */
    public function exportCsv(Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        Gate::authorize('view', $flock);

        $filename = "laporan_kandang_" . Str::slug($flock->name) . "_" . date('Y-m-d') . ".csv";

        $headers = [
            "Content-Type" => "text/csv",
            "Content-Disposition" => "attachment; filename=\"$filename\"",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $dailyRecords = $flock->dailyRecords()->orderBy('record_date', 'asc')->get();
        $harvests = $flock->harvests()->orderBy('harvest_date', 'asc')->get();

        $metrics = FlockMetricsService::calculateForFlock($flock, $dailyRecords, $harvests);
        $totalMortality = $metrics['total_mortality'];
        $totalCulling = $metrics['total_culling'];
        $totalFeed = $metrics['total_feed_kg'];
        $livePopulation = $metrics['live_population'];
        $totalHarvestSold = $metrics['total_harvest_sold'];
        $totalHarvestWeight = $metrics['total_harvest_weight_kg'];
        $totalRevenue = $metrics['total_revenue'];
        $fcr = $metrics['fcr'];
        $avgWeightKg = $metrics['avg_weight_kg'];

        $callback = function () use ($flock, $dailyRecords, $harvests, $totalMortality, $totalCulling, $totalFeed, $livePopulation, $totalHarvestSold, $totalHarvestWeight, $totalRevenue, $fcr, $avgWeightKg) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM for Microsoft Excel compatibility
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Summary Header
            fputcsv($file, ['RINGKASAN KINERJA KANDANG BROILER']);
            fputcsv($file, ['Nama Kandang', $flock->name]);
            fputcsv($file, ['Ras / Breed', $flock->breed]);
            fputcsv($file, ['Tanggal Chick In', \Carbon\Carbon::parse($flock->start_date)->format('Y-m-d')]);
            fputcsv($file, ['Populasi Awal (Ekor)', $flock->initial_population]);
            fputcsv($file, ['Populasi Hidup Saat Ini (Ekor)', $livePopulation]);
            fputcsv($file, ['Total Kematian (Ekor)', $totalMortality]);
            fputcsv($file, ['Total Afkir (Ekor)', $totalCulling]);
            fputcsv($file, ['Total Konsumsi Pakan (Kg)', $totalFeed]);
            fputcsv($file, ['Total Ayam Dipanen (Ekor)', $totalHarvestSold]);
            fputcsv($file, ['Total Berat Panen (Kg)', $totalHarvestWeight]);
            fputcsv($file, ['FCR (Feed Conversion Ratio)', $fcr]);
            fputcsv($file, ['Rata-rata Bobot Panen (Kg/Ekor)', $avgWeightKg]);
            fputcsv($file, ['Total Pendapatan (Rp)', $totalRevenue]);
            fputcsv($file, []);

            // Daily Records Section
            fputcsv($file, ['CATATAN HARIAN']);
            fputcsv($file, ['Tanggal', 'Kematian (Ekor)', 'Afkir (Ekor)', 'Pakan Consumed (Kg)']);
            foreach ($dailyRecords as $record) {
                fputcsv($file, [
                    \Carbon\Carbon::parse($record->record_date)->format('Y-m-d'),
                    $record->mortality,
                    $record->culling,
                    $record->feed_consumed_kg
                ]);
            }
            fputcsv($file, []);

            // Harvest Records Section
            fputcsv($file, ['DATA PANEN']);
            fputcsv($file, ['Tanggal Panen', 'Jumlah Terjual (Ekor)', 'Total Berat (Kg)', 'Nama Pembeli', 'Pendapatan (Rp)']);
            foreach ($harvests as $harvest) {
                fputcsv($file, [
                    \Carbon\Carbon::parse($harvest->harvest_date)->format('Y-m-d'),
                    $harvest->total_chickens_sold,
                    $harvest->total_weight_kg,
                    $harvest->buyer_name,
                    $harvest->revenue
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Daily Record Sheet as printable HTML or download as PDF.
     */
    public function dailyRecordPreview(Request $request, Flock $flock)
    {
        Gate::authorize('view', $flock);

        $flock->load(['coop', 'worker']);
        $coop = $flock->coop;
        $dailyRecords = $flock->dailyRecords()->orderBy('record_date', 'asc')->get();

        $totalMortality = $dailyRecords->sum('mortality') + $dailyRecords->sum('culling');
        $totalFeedLegacy = $dailyRecords->sum('feed_consumed_kg');
        $totalFeedPhased = $dailyRecords->sum('feed_pre_starter_kg') + $dailyRecords->sum('feed_starter_kg') + $dailyRecords->sum('feed_finisher_kg');
        $totalFeed = $totalFeedLegacy > 0 ? $totalFeedLegacy : $totalFeedPhased;
        $livePopulation = max(0, $flock->initial_population - $totalMortality);

        $viewData = compact('flock', 'coop', 'dailyRecords', 'totalMortality', 'totalFeed', 'livePopulation');

        if ($request->boolean('download')) {
            $filename = 'recording_harian_' . Str::slug($flock->name) . '_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.daily-record-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.daily-record-preview', $viewData);
    }

    /**
     * Preview Cash Flow Statement as printable HTML or download as PDF.
     */
    public function cashFlowPreview(Request $request)
    {
        $coop = Coop::where('is_headquarters', true)->first();
        $summary = CashFlow::getFilteredSummary($request);

        $viewData = [
            'coop' => $coop,
            'records' => $summary['records'],
            'total_in' => $summary['total_in'],
            'total_out' => $summary['total_out'],
            'balance' => $summary['balance'],
            'opening_balance' => $summary['opening_balance'],
            'closing_balance' => $summary['closing_balance'],
            'current_real_balance' => $summary['current_real_balance'],
            'activeFilterType' => $summary['activeFilterType'],
            'periodLabel' => $summary['periodLabel'],
        ];

        if ($request->boolean('download')) {
            $filename = 'laporan_arus_kas_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.cashflow-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.cashflow-preview', $viewData);
    }

    /**
     * Preview Inventory Audit Report as printable HTML or download as PDF.
     */
    public function inventoryAuditPreview(Request $request)
    {
        $coop = Coop::where('is_headquarters', true)->first();
        $summary = FeedInventory::getFilteredSummary($request);

        $viewData = [
            'coop' => $coop,
            'records' => $summary['records'],
            'totalIn' => $summary['totalIn'],
            'totalOut' => $summary['totalOut'],
            'totalValue' => $summary['totalValue'],
            'activeFilterType' => $summary['activeFilterType'],
            'periodLabel' => $summary['periodLabel'],
        ];

        if ($request->boolean('download')) {
            $filename = 'laporan_audit_pakan_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.inventory-audit-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.inventory-audit-preview', $viewData);
    }

    /**
     * Preview Analytics & Benchmarking Report as printable HTML or download as PDF.
     */
    public function analyticsPreview(Request $request)
    {
        Gate::authorize('manage-enterprise');

        $selectedCoop = $request->filled('coop_id')
            ? Coop::find((int) $request->input('coop_id'))
            : null;
        $coop = $selectedCoop ?? Coop::where('is_headquarters', true)->first();

        $report = FlockMetricsService::buildBenchmarkReport($selectedCoop?->id);
        $viewData = [
            'coop' => $coop,
            'selectedCoop' => $selectedCoop,
            'unitLabel' => $selectedCoop ? $selectedCoop->name : 'Seluruh Unit Kandang',
            'analyticsData' => $report['analyticsData'],
            'farmAverages' => $report['farmAverages'],
            'coopBenchmarks' => $report['coopBenchmarks'],
            'activeFlockBenchmarks' => $report['activeFlockBenchmarks'],
            'activeSummary' => $report['activeSummary'],
        ];

        if ($selectedCoop && $selectedCoop->manager_name) {
            $viewData['leftSignerName'] = $selectedCoop->manager_name;
            $viewData['leftSignerPrefix'] = 'Mengetahui Unit,';
            $viewData['leftSignerRole'] = 'Penanggung Jawab Kandang';
            $viewData['leftSignerUnit'] = $selectedCoop->name;
        }

        if ($request->boolean('download')) {
            $scopeSlug = $selectedCoop ? Str::slug($selectedCoop->name) : 'semua_unit';
            $filename = 'laporan_analitik_benchmarking_' . $scopeSlug . '_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.analytics-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.analytics-preview', $viewData);
    }

    /**
     * Preview Farmer Profit & Loss (RHPP) Report as printable HTML or download as PDF.
     */
    public function rhppPreview(Request $request, Flock $flock)
    {
        Gate::authorize('manage-enterprise');
        Gate::authorize('view', $flock);

        $flock->load(['coop', 'worker', 'dailyRecords', 'harvests']);
        $coop = $flock->coop;

        $adjustments = [
            'bonus_market' => $request->input('bonus_market', 0),
            'bonus_fcr' => $request->input('bonus_fcr', 0),
            'bonus_depletion' => $request->input('bonus_depletion', 0),
            'doc_cost' => $request->input('doc_cost'),
            'feed_cost' => $request->input('feed_cost'),
            'ovk_cost' => $request->input('ovk_cost'),
            'stamp_duty' => $request->input('stamp_duty', 10000),
            'feed_upload_fee' => $request->input('feed_upload_fee', 0),
            'penalty' => $request->input('penalty', 0),
            'guarantee_percent' => $request->input('guarantee_percent', 10),
        ];

        $rhpp = FlockMetricsService::calculateRhppSummary($flock, $adjustments);
        $queryParams = array_filter($adjustments, fn ($v) => $v !== null && $v !== '');
        $viewData = compact('flock', 'coop', 'rhpp', 'queryParams');

        if ($request->boolean('download')) {
            $filename = 'laporan_rhpp_' . Str::slug($flock->name) . '_' . date('Y-m-d') . '.pdf';
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.rhpp-preview', $viewData + ['isPdf' => true])
                ->setPaper('a4', 'portrait')
                ->download($filename);
        }

        return view('reports.rhpp-preview', $viewData);
    }
}

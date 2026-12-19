@php
    $unitCoop = $coop ?? $flock->coop;
    $metrics = $rhpp['metrics'];
    $downloadUrl = route('reports.rhpp', array_merge(['flock' => $flock, 'download' => 1], $queryParams ?? []));
    $startDateLabel = \Carbon\Carbon::parse($flock->start_date)->format('d M Y');
    $endDateLabel = $flock->harvests->isNotEmpty()
        ? \Carbon\Carbon::parse($flock->harvests->max('harvest_date'))->format('d M Y')
        : ($flock->closed_at ? \Carbon\Carbon::parse($flock->closed_at)->format('d M Y') : now()->format('d M Y'));
@endphp
@extends('layouts.print', [
    'coop' => $unitCoop,
    'pdfDownloadUrl' => $downloadUrl,
    'leftSignerPrefix' => 'Peternak / Pengelola,',
    'leftSignerRole' => 'Pemilik Kandang',
    'leftSignerName' => $flock->worker->name ?? $unitCoop?->manager_name ?? 'Hadiannur',
    'leftSignerUnit' => $unitCoop?->name ?? 'Kandang Hanau',
    'rightSignerPrefix' => 'Mengetahui & Menyetujui,',
    'rightSignerRole' => 'Manajemen Pusat / Owner',
])

@section('title', 'Laporan Laba Rugi Peternak (RHPP) — ' . $flock->name)

@section('extra-styles')
    @if(!empty($isPdf))
        @page { margin: 10mm 11mm; size: A4 portrait; }
        body { line-height: 1.2 !important; font-size: 9px !important; }
        .divider { margin-bottom: 10px !important; }
        .doc-title { font-size: 12.5px !important; margin-bottom: 10px !important; }
        .doc-subtitle { font-size: 8.5px !important; margin-top: -8px !important; margin-bottom: 8px !important; }
        .section-title { font-size: 9px !important; padding: 3px 8px !important; margin-top: 8px !important; margin-bottom: 4px !important; }
        .data-table { margin-bottom: 4px !important; }
        .data-table th, .data-table td { padding: 3px 6px !important; font-size: 8.5px !important; line-height: 1.2 !important; }
        .signature-block { margin-top: 14px !important; }
        .signature-space { height: 34px !important; }
    @endif
@endsection

@section('content')
    @if(!($isPdf ?? false))
        <div class="no-print" style="margin-bottom:14px;padding:10px 12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:10px">
            <form method="GET" action="{{ route('reports.rhpp', $flock) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Bonus Pasar (Rp)</label>
                    <input type="number" step="0.01" name="bonus_market" value="{{ $rhpp['bonus_market'] }}" style="width:110px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Bonus FCR (Rp)</label>
                    <input type="number" step="0.01" name="bonus_fcr" value="{{ $rhpp['bonus_fcr'] }}" style="width:100px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Bonus Deplesi (Rp)</label>
                    <input type="number" step="0.01" name="bonus_depletion" value="{{ $rhpp['bonus_depletion'] }}" style="width:105px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Biaya DOC (Rp)</label>
                    <input type="number" step="0.01" name="doc_cost" value="{{ $rhpp['doc_cost'] }}" style="width:110px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Materai (Rp)</label>
                    <input type="number" step="0.01" name="stamp_duty" value="{{ $rhpp['stamp_duty'] }}" style="width:85px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <div>
                    <label style="display:block;font-weight:700;color:#166534;margin-bottom:2px">Jaminan (%)</label>
                    <input type="number" step="0.1" name="guarantee_percent" value="{{ $rhpp['guarantee_percent'] }}" style="width:65px;padding:4px 6px;border:1px solid #86efac;border-radius:4px;font-size:10px">
                </div>
                <button type="submit" style="padding:5px 12px;background:#059669;color:#fff;border:none;border-radius:5px;font-weight:700;cursor:pointer;font-size:10px">
                    Terapkan Hitungan
                </button>
            </form>
        </div>
    @endif

    <div class="doc-title">LAPORAN LABA / RUGI PETERNAK (RHPP)</div>
    <div class="doc-subtitle">{{ $flock->name }} | Periode: {{ $startDateLabel }} s/d {{ $endDateLabel }}</div>

    <!-- Identitas Siklus -->
    <div class="section-title">Identitas Kandang &amp; Siklus Budidaya</div>
    <table class="data-table">
        <tr>
            <th style="width:22%">Nama Peternak / PJ</th>
            <td style="width:28%" class="font-bold">{{ $flock->worker->name ?? $unitCoop?->manager_name ?? 'Hadiannur' }}</td>
            <th style="width:22%">Unit Kandang</th>
            <td style="width:28%" class="font-bold">{{ $unitCoop?->name ?? 'Kandang Hanau' }}</td>
        </tr>
        <tr>
            <th>Tanggal Chick-In</th>
            <td>{{ $startDateLabel }}</td>
            <th>Populasi Awal (DOC In)</th>
            <td>{{ number_format($flock->initial_population, 0, ',', '.') }} ekor</td>
        </tr>
        <tr>
            <th>Ras / Strain</th>
            <td>{{ $flock->breed }}</td>
            <th>Umur Panen Rata-rata</th>
            <td>{{ number_format($metrics['harvest_age'], 0, ',', '.') }} hari</td>
        </tr>
    </table>

    <!-- A. Penjualan Ayam Broiler -->
    <div class="section-title">A. Rincian Penjualan Ayam Broiler</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width:5%;text-align:center">No</th>
                <th style="width:15%">Tanggal</th>
                <th style="width:26%">Pembeli / Keterangan</th>
                <th style="width:12%;text-align:right">Ekor</th>
                <th style="width:14%;text-align:right">Berat (Kg)</th>
                <th style="width:13%;text-align:right">Harga/Kg</th>
                <th style="width:15%;text-align:right">Jumlah (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($flock->harvests->sortBy('harvest_date') as $idx => $h)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>{{ \Carbon\Carbon::parse($h->harvest_date)->format('d M Y') }}</td>
                    <td>{{ $h->buyer_name }}</td>
                    <td class="text-right">{{ number_format($h->total_chickens_sold, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($h->total_weight_kg, 1, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($h->chicken_price_per_kg, 0, ',', '.') }}</td>
                    <td class="text-right font-bold">{{ number_format($h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center" style="color:#64748b">Belum ada data penjualan panen tercatat.</td>
                </tr>
            @endforelse
            <tr style="background:#f8fafc;font-weight:700">
                <td colspan="3" class="text-right">Total Penjualan Ayam Besar</td>
                <td class="text-right">{{ number_format($metrics['total_harvest_sold'], 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format($metrics['total_harvest_weight_kg'], 1, ',', '.') }}</td>
                <td class="text-right">BW {{ number_format($metrics['avg_weight_kg'], 2, ',', '.') }}</td>
                <td class="text-right">{{ number_format($rhpp['gross_revenue'], 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <!-- B. Rekapitulasi Laba Rugi (RHPP) -->
    <div class="section-title">B. Rekapitulasi Laba / Rugi Peternak (RHPP)</div>
    <table class="data-table">
        <tr style="background:#f0fdf4">
            <td colspan="2" class="font-bold text-emerald">PENDAPATAN &amp; BONUS PERFORMA</td>
        </tr>
        <tr>
            <td style="width:70%;padding-left:18px">Penjualan Ayam Broiler ({{ number_format($metrics['total_harvest_sold'], 0, ',', '.') }} ekor / {{ number_format($metrics['total_harvest_weight_kg'], 1, ',', '.') }} Kg)</td>
            <td class="text-right">{{ number_format($rhpp['gross_revenue'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Bonus Pasar (Selisih Harga Pasar)</td>
            <td class="text-right">{{ number_format($rhpp['bonus_market'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Bonus FCR</td>
            <td class="text-right">{{ number_format($rhpp['bonus_fcr'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Bonus Deplesi / Standar Mortalitas</td>
            <td class="text-right">{{ number_format($rhpp['bonus_depletion'], 2, ',', '.') }}</td>
        </tr>
        <tr style="background:#f8fafc;font-weight:700">
            <td class="text-right">Jumlah Penjualan &amp; Bonus</td>
            <td class="text-right text-emerald">{{ number_format($rhpp['total_sales_and_bonus'], 2, ',', '.') }}</td>
        </tr>

        <tr style="background:#fef2f2">
            <td colspan="2" class="font-bold" style="color:#991b1b">BIAYA SAPRONAK &amp; POTONGAN</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Biaya Bibit Ayam (DOC — {{ number_format($flock->initial_population, 0, ',', '.') }} ekor)</td>
            <td class="text-right">{{ number_format($rhpp['doc_cost'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Biaya Pakan ({{ number_format($rhpp['total_feed_sak'], 0, ',', '.') }} zak / {{ number_format($metrics['total_feed_kg'], 0, ',', '.') }} Kg)</td>
            <td class="text-right">{{ number_format($rhpp['feed_cost'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Biaya Obat, Vaksin &amp; Kimia (OVK)</td>
            <td class="text-right">{{ number_format($rhpp['ovk_cost'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td style="padding-left:18px">Materai</td>
            <td class="text-right">{{ number_format($rhpp['stamp_duty'], 2, ',', '.') }}</td>
        </tr>
        @if($rhpp['feed_upload_fee'] > 0)
            <tr>
                <td style="padding-left:18px">Biaya Naik Pakan</td>
                <td class="text-right">{{ number_format($rhpp['feed_upload_fee'], 2, ',', '.') }}</td>
            </tr>
        @endif
        @if($rhpp['penalty'] > 0)
            <tr>
                <td style="padding-left:18px">Penalty / Denda</td>
                <td class="text-right">{{ number_format($rhpp['penalty'], 2, ',', '.') }}</td>
            </tr>
        @endif
        <tr style="background:#f8fafc;font-weight:700">
            <td class="text-right">Jumlah Pembelian / Biaya</td>
            <td class="text-right" style="color:#991b1b">{{ number_format($rhpp['total_purchases'], 2, ',', '.') }}</td>
        </tr>

        <tr style="background:#f8fafc;font-weight:700">
            <td class="text-right">LABA PETERNAK SEBELUM TABUNGAN JAMINAN</td>
            <td class="text-right">Rp {{ number_format($rhpp['profit_before_guarantee'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="text-right">Potongan {{ number_format($rhpp['guarantee_percent'], 1, ',', '.') }}% (Tabungan Jaminan)</td>
            <td class="text-right" style="color:#92400e">Rp {{ number_format($rhpp['guarantee_amount'], 2, ',', '.') }}</td>
        </tr>
        <tr style="background:#f0fdf4;border-top:2px solid #059669">
            <td class="font-bold text-right text-emerald" style="font-size:12px">NETTO LABA RHPP YANG DITERIMA</td>
            <td class="font-bold text-right text-emerald" style="font-size:12px">Rp {{ number_format($rhpp['net_rhpp_received'], 2, ',', '.') }}</td>
        </tr>
    </table>

    <!-- C. Prestasi Peternak -->
    <div class="section-title">C. Prestasi Peternak</div>
    <table class="data-table">
        <tr>
            <th style="width:28%">Total DOC In (ekor)</th>
            <td style="width:22%" class="text-right font-bold">{{ number_format($flock->initial_population, 0, ',', '.') }}</td>
            <th style="width:28%">FCR Aktual</th>
            <td style="width:22%" class="text-right font-bold">{{ number_format($metrics['fcr'], 3, ',', '.') }}</td>
        </tr>
        <tr>
            <th>Umur Panen (hari)</th>
            <td class="text-right">{{ number_format($metrics['harvest_age'], 1, ',', '.') }}</td>
            <th>Total Deplesi (ekor / %)</th>
            <td class="text-right">{{ number_format($rhpp['depletion_total'], 0, ',', '.') }} ({{ number_format($rhpp['depletion_pct'], 2, ',', '.') }}%)</td>
        </tr>
        <tr>
            <th>Total Pakan (zak / kg)</th>
            <td class="text-right">{{ number_format($rhpp['total_feed_sak'], 0, ',', '.') }} zak / {{ number_format($metrics['total_feed_kg'], 0, ',', '.') }} kg</td>
            <th>ADG (gram/hari)</th>
            <td class="text-right">{{ number_format($rhpp['adg_gram'], 2, ',', '.') }}</td>
        </tr>
        <tr>
            <th>BW Panen Rata-rata</th>
            <td class="text-right">{{ number_format($metrics['avg_weight_kg'], 2, ',', '.') }} kg/ekor</td>
            <th>Indeks Performansi (IP)</th>
            <td class="text-right font-bold text-emerald" style="font-size:12px">{{ number_format($metrics['ip'], 2, ',', '.') }}</td>
        </tr>
    </table>
@endsection

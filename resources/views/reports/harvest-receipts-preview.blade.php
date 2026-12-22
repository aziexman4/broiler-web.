@php
    $unitCoop = $flock->coop;
    $workerSigner = $flock->worker->name ?? ($unitCoop?->manager_name ?? 'Pekerja Kandang');
    $rightSignerName = $mode === 'combined_broker'
        ? $selectedBuyer
        : ($mode === 'single' && $harvests->isNotEmpty() ? $harvests->first()->buyer_name : 'Perwakilan Broker / Pembeli');
@endphp
@extends('layouts.print', [
    'coop' => $unitCoop,
    'pdfDownloadUrl' => $pdfDownloadUrl,
    'leftSignerPrefix' => 'Peternak / Penimbang,',
    'leftSignerRole' => 'Pekerja / Kepala Unit Kandang',
    'leftSignerName' => $workerSigner,
    'leftSignerUnit' => $unitCoop?->name ?? $flock->name,
    'rightSignerPrefix' => 'Diterima Oleh,',
    'rightSignerRole' => 'Broker / Pembeli',
    'rightSignerName' => $rightSignerName,
])

@section('title', $reportTitle)

@section('content')
    <div class="doc-title">{{ $reportTitle }}</div>
    <div class="doc-subtitle">
        Siklus: <strong>{{ $flock->name }}</strong>
        @if($unitCoop) | Unit: {{ $unitCoop->name }} @endif
        @if($harvests->isNotEmpty())
            | Periode: {{ \Carbon\Carbon::parse($harvests->min('harvest_date'))->format('d M Y') }}
            @if($harvests->min('harvest_date') !== $harvests->max('harvest_date'))
                — {{ \Carbon\Carbon::parse($harvests->max('harvest_date'))->format('d M Y') }}
            @endif
        @endif
    </div>

    <!-- KPI Ringkas (Hanya Data Penjualan & Timbangan — Tanpa HPP Internal) -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">Jumlah Nota</div>
            <div class="kpi-value text-indigo">{{ number_format($harvests->count()) }}</div>
            <div class="kpi-unit">{{ number_format($totalSacks) }} Karung Tercatat</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Ayam</div>
            <div class="kpi-value">{{ number_format($totalChickens, 0, ',', '.') }}</div>
            <div class="kpi-unit">Ekor</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Berat Netto</div>
            <div class="kpi-value text-indigo">{{ number_format($totalWeightKg, 2, ',', '.') }}</div>
            <div class="kpi-unit">Kg (Rata-rata {{ $totalChickens > 0 ? number_format($totalWeightKg / $totalChickens, 2, ',', '.') : '0,00' }} kg/ekor)</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Total Tagihan</div>
            <div class="kpi-value text-emerald">Rp {{ number_format($totalGross, 0, ',', '.') }}</div>
            <div class="kpi-unit">
                @if($totalUnpaid > 0)
                    Sisa Piutang: Rp {{ number_format($totalUnpaid, 0, ',', '.') }}
                @else
                    Status: Lunas
                @endif
            </div>
        </div>
    </div>

    @if($harvests->isEmpty())
        <div style="padding:20px; text-align:center; border:1px solid #cbd5e1; color:#64748b;">
            Belum ada nota panen yang cocok dengan filter ini.
        </div>
    @else
        <!-- Tabel Ringkasan Nota -->
        @if($mode !== 'single')
            <div class="section-title">1. Ringkasan Daftar Nota Panen</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:16%">No. Nota</th>
                        <th style="width:13%">Tanggal</th>
                        <th>Broker / Pembeli</th>
                        <th class="text-right" style="width:10%">Ekor</th>
                        <th class="text-right" style="width:12%">Berat (Kg)</th>
                        <th class="text-right" style="width:12%">Harga/Kg</th>
                        <th class="text-right" style="width:15%">Total (Rp)</th>
                        <th class="text-center" style="width:10%">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($harvests as $h)
                        @php
                            $rowTotal = (float) ($h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue);
                        @endphp
                        <tr>
                            <td class="font-bold">{{ $h->receipt_number ?? ('#' . $h->id) }}</td>
                            <td>{{ \Carbon\Carbon::parse($h->harvest_date)->format('d M Y') }}</td>
                            <td>{{ $h->buyer_name }}</td>
                            <td class="text-right">{{ number_format($h->total_chickens_sold, 0, ',', '.') }}</td>
                            <td class="text-right">{{ number_format($h->total_weight_kg, 2, ',', '.') }}</td>
                            <td class="text-right">Rp {{ number_format($h->chicken_price_per_kg, 0, ',', '.') }}</td>
                            <td class="text-right font-bold">Rp {{ number_format($rowTotal, 0, ',', '.') }}</td>
                            <td class="text-center">{{ $h->payment_label }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background:#f1f5f9">
                        <td colspan="3" class="font-bold text-right">TOTAL GABUNGAN</td>
                        <td class="text-right font-bold">{{ number_format($totalChickens, 0, ',', '.') }}</td>
                        <td class="text-right font-bold">{{ number_format($totalWeightKg, 2, ',', '.') }}</td>
                        <td></td>
                        <td class="text-right font-bold text-emerald">Rp {{ number_format($totalGross, 0, ',', '.') }}</td>
                        <td class="text-center font-bold">{{ $totalUnpaid > 0 ? 'Belum Lunas' : 'Lunas' }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif

        <!-- Rincian Timbangan per Karung untuk Setiap Nota -->
        <div class="section-title">{{ $mode !== 'single' ? '2. ' : '' }}Rincian Timbangan per Karung</div>
        @foreach($harvests as $h)
            @php
                $rowTotal = (float) ($h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue);
            @endphp
            <div style="margin-bottom:14px; border:1px solid #cbd5e1; padding:10px; page-break-inside:avoid;">
                <table style="width:100%; border-collapse:collapse; margin-bottom:6px; font-size:11px;">
                    <tr>
                        <td>
                            <strong>{{ $h->receipt_number ?? ('NP-' . $h->id) }}</strong>
                            &middot; {{ \Carbon\Carbon::parse($h->harvest_date)->format('d M Y') }}
                            &middot; Broker: <strong>{{ $h->buyer_name }}</strong>
                        </td>
                        <td style="text-align:right">
                            Status: <strong>{{ $h->payment_label }}</strong>
                            @if($h->remaining_amount > 0)
                                (Sisa: Rp {{ number_format($h->remaining_amount, 0, ',', '.') }})
                            @endif
                        </td>
                    </tr>
                </table>

                @if($h->weighings->isNotEmpty())
                    <table class="data-table" style="margin-bottom:6px">
                        <thead>
                            <tr>
                                <th style="width:20%">No. Karung</th>
                                <th class="text-right" style="width:25%">Jumlah Ekor</th>
                                <th class="text-right" style="width:25%">Berat (Kg)</th>
                                <th class="text-right" style="width:30%">Rata-rata / Ekor</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($h->weighings as $w)
                                <tr>
                                    <td>Karung #{{ $w->sack_number }}</td>
                                    <td class="text-right">{{ number_format($w->chicken_count) }} ekor</td>
                                    <td class="text-right font-bold">{{ number_format($w->weight_kg, 2, ',', '.') }} kg</td>
                                    <td class="text-right">{{ $w->chicken_count > 0 ? number_format($w->weight_kg / $w->chicken_count, 2, ',', '.') . ' kg' : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr style="background:#f8fafc">
                                <td class="font-bold">Total ({{ $h->weighings->count() }} Karung)</td>
                                <td class="text-right font-bold">{{ number_format($h->total_chickens_sold) }} ekor</td>
                                <td class="text-right font-bold">{{ number_format($h->total_weight_kg, 2, ',', '.') }} kg</td>
                                <td class="text-right font-bold">Rp {{ number_format($rowTotal, 0, ',', '.') }} (@ Rp {{ number_format($h->chicken_price_per_kg, 0, ',', '.') }}/kg)</td>
                            </tr>
                        </tfoot>
                    </table>
                @else
                    <div style="font-size:11px; color:#475569; padding:4px 0;">
                        Total langsung (tanpa rincian karung): <strong>{{ number_format($h->total_chickens_sold) }} ekor</strong> /
                        <strong>{{ number_format($h->total_weight_kg, 2, ',', '.') }} kg</strong> × Rp {{ number_format($h->chicken_price_per_kg, 0, ',', '.') }}/kg
                        = <strong>Rp {{ number_format($rowTotal, 0, ',', '.') }}</strong>.
                    </div>
                @endif

                @if($h->notes)
                    <div style="font-size:10px; color:#64748b; margin-top:4px;">Catatan: {{ $h->notes }}</div>
                @endif
            </div>
        @endforeach

        <!-- Rekap Pembayaran -->
        <table class="data-table" style="margin-top:8px">
            <tr>
                <th style="width:65%">Total Tagihan Seluruh Nota</th>
                <td class="text-right font-bold">Rp {{ number_format($totalGross, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <th>Total Sudah Dibayar</th>
                <td class="text-right text-emerald font-bold">Rp {{ number_format($totalPaid, 0, ',', '.') }}</td>
            </tr>
            <tr style="background:#f8fafc">
                <th>Sisa Tagihan (Piutang)</th>
                <td class="text-right font-bold {{ $totalUnpaid > 0 ? 'text-rose' : 'text-emerald' }}">
                    Rp {{ number_format($totalUnpaid, 0, ',', '.') }}
                </td>
            </tr>
        </table>
    @endif
@endsection

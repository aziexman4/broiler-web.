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

    <!-- KPI Ringkas (Tanpa HPP Internal) -->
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
        <!-- Tabel Ringkasan Nota (Mode Gabungan) -->
        @if($mode !== 'single')
            <div class="section-title">1. Ringkasan Daftar Nota Panen</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:15%">No. Nota</th>
                        <th style="width:12%">Tanggal</th>
                        <th>Broker / Nopol</th>
                        <th class="text-right" style="width:9%">Ekor</th>
                        <th class="text-right" style="width:12%">Netto (Kg)</th>
                        <th class="text-right" style="width:12%">Harga/Kg</th>
                        <th class="text-right" style="width:14%">Total (Rp)</th>
                        <th class="text-center" style="width:9%">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($harvests as $h)
                        @php
                            $rowTotal = (float) ($h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue);
                        @endphp
                        <tr>
                            <td class="font-bold">{{ $h->receipt_number ?? ('#' . $h->id) }}</td>
                            <td>{{ \Carbon\Carbon::parse($h->harvest_date)->format('d/m/Y') }}</td>
                            <td>{{ $h->buyer_name }} @if($h->vehicle_number) <span style="color:#64748b; font-size:9px">({{ $h->vehicle_number }})</span> @endif</td>
                            <td class="text-right">{{ number_format($h->total_chickens_sold, 0, ',', '.') }}</td>
                            <td class="text-right">{{ number_format($h->total_weight_kg, 1, ',', '.') }}</td>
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
                        <td class="text-right font-bold">{{ number_format($totalWeightKg, 1, ',', '.') }}</td>
                        <td></td>
                        <td class="text-right font-bold text-emerald">Rp {{ number_format($totalGross, 0, ',', '.') }}</td>
                        <td class="text-center font-bold">{{ $totalUnpaid > 0 ? 'Belum Lunas' : 'Lunas' }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif

        <!-- Rincian Grid 10x10 Ala Nota Timbang Ayam Kandang -->
        <div class="section-title">{{ $mode !== 'single' ? '2. ' : '' }}Rincian Nota Timbang Ayam Kandang (Grid 10×10)</div>
        @foreach($harvests as $h)
            @php
                $rowTotal = (float) ($h->gross_revenue > 0 ? $h->gross_revenue : $h->revenue);
                $gWeight = (float) ($h->gross_weight_kg > 0 ? $h->gross_weight_kg : $h->total_weight_kg);
                $tWeight = (float) ($h->tare_weight_kg ?? 0);
                $nWeight = (float) $h->total_weight_kg;
                $avgW = $h->total_chickens_sold > 0 ? $nWeight / $h->total_chickens_sold : 0;
                $pages = $h->weighings->values()->chunk(100);
            @endphp
            <div style="margin-bottom:14px; border:1px solid #334155; padding:8px; page-break-inside:avoid;">
                <table style="width:100%; border-collapse:collapse; margin-bottom:6px; font-size:10px;">
                    <tr>
                        <td>
                            <strong>{{ $h->receipt_number ?? ('NP-' . $h->id) }}</strong>
                            &middot; TGL: <strong>{{ \Carbon\Carbon::parse($h->harvest_date)->format('d/m/Y') }}</strong>
                            &middot; KEPADA: <strong>{{ $h->buyer_name }}</strong>
                            @if($h->vehicle_number) &middot; MOBIL: <strong>{{ $h->vehicle_number }}</strong> @endif
                        </td>
                        <td style="text-align:right">
                            <strong>{{ number_format($h->total_chickens_sold) }} Ekor</strong> |
                            <strong>{{ number_format($nWeight, 1) }} Kg</strong> |
                            Rata-rata: <strong>{{ number_format($avgW, 2) }}</strong>
                        </td>
                    </tr>
                </table>

                @if($h->weighings->isNotEmpty())
                    @foreach($pages as $pageRows)
                        @php $pageList = $pageRows->values(); @endphp
                        <table style="width:100%; border-collapse:collapse; font-size:9px; margin-bottom:6px;">
                            <thead>
                                <tr style="background:#f1f5f9">
                                    <th style="border:1px solid #334155; padding:2px; width:24px;">No</th>
                                    @for($c = 0; $c < 10; $c++)
                                        <th style="border:1px solid #334155; padding:2px; text-align:center;">Kg</th>
                                    @endfor
                                </tr>
                            </thead>
                            <tbody>
                                @for($r = 0; $r < 10; $r++)
                                    <tr>
                                        <td style="border:1px solid #334155; padding:2px; text-align:center; background:#f8fafc; font-weight:bold;">{{ $r + 1 }}.</td>
                                        @for($c = 0; $c < 10; $c++)
                                            @php $cell = $pageList->get(($c * 10) + $r); @endphp
                                            <td style="border:1px solid #334155; padding:2px; text-align:center;">
                                                @if($cell)
                                                    {{ number_format($cell->weight_kg, 1) }}@if($cell->chicken_count !== 10)<span style="font-size:7px; color:#64748b">({{ $cell->chicken_count }})</span>@endif
                                                @else
                                                    &nbsp;
                                                @endif
                                            </td>
                                        @endfor
                                    </tr>
                                @endfor
                            </tbody>
                            <tfoot>
                                <tr style="background:#f1f5f9; font-weight:bold;">
                                    <td style="border:1px solid #334155; padding:2px; text-align:center; font-size:8px;">TOT</td>
                                    @for($c = 0; $c < 10; $c++)
                                        @php
                                            $colTotal = 0;
                                            $hasAny = false;
                                            for ($r = 0; $r < 10; $r++) {
                                                $cell = $pageList->get(($c * 10) + $r);
                                                if ($cell) {
                                                    $colTotal += (float) $cell->weight_kg;
                                                    $hasAny = true;
                                                }
                                            }
                                        @endphp
                                        <td style="border:1px solid #334155; padding:2px; text-align:center;">
                                            {{ $hasAny ? number_format($colTotal, 1) : '' }}
                                        </td>
                                    @endfor
                                </tr>
                            </tfoot>
                        </table>
                    @endforeach
                @else
                    <div style="font-size:10px; color:#475569; padding:4px 0;">
                        Total langsung (tanpa rincian karung): <strong>{{ number_format($h->total_chickens_sold) }} ekor</strong> /
                        <strong>{{ number_format($nWeight, 2) }} kg</strong>.
                    </div>
                @endif

                <table style="width:100%; border-collapse:collapse; font-size:9px; margin-top:4px;">
                    <tr>
                        <td>
                            <strong>TK:</strong> {{ number_format($gWeight, 1) }} &minus; {{ number_format($tWeight, 1) }} = <strong>{{ number_format($nWeight, 1) }} kg</strong>
                            @if($h->weighings->isNotEmpty()) ({{ $h->weighings->count() }} karung) @endif
                            @if($h->notes) &middot; {{ $h->notes }} @endif
                        </td>
                        <td style="text-align:right">
                            Harga: Rp {{ number_format($h->chicken_price_per_kg, 0, ',', '.') }}/kg |
                            <strong>Total: Rp {{ number_format($rowTotal, 0, ',', '.') }}</strong> ({{ $h->payment_label }})
                        </td>
                    </tr>
                </table>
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

@section('signature')
    @if($harvests->isNotEmpty())
        <!-- 4 Kolom Tanda Tangan (Sesuai Foto Nota Asli) -->
        <table style="width:100%; border-collapse:collapse; margin-top:20px; font-size:10px; text-align:center;">
            <tr>
                <td style="border:1px solid #334155; padding:6px; width:25%;">
                    <strong>Sopir / Pembeli</strong>
                    <div style="height:40px;"></div>
                    <div style="border-top:1px solid #94a3b8; padding-top:2px;">{{ $rightSignerName }}</div>
                </td>
                <td style="border:1px solid #334155; padding:6px; width:25%;">
                    <strong>Bag. Penjualan</strong>
                    <div style="height:40px;"></div>
                    <div style="border-top:1px solid #94a3b8; padding-top:2px;">&nbsp;</div>
                </td>
                <td style="border:1px solid #334155; padding:6px; width:25%;">
                    <strong>Penimbang</strong>
                    <div style="height:40px;"></div>
                    <div style="border-top:1px solid #94a3b8; padding-top:2px;">&nbsp;</div>
                </td>
                <td style="border:1px solid #334155; padding:6px; width:25%;">
                    <strong>Peternak</strong>
                    <div style="height:40px;"></div>
                    <div style="border-top:1px solid #94a3b8; padding-top:2px;">{{ $workerSigner }}</div>
                </td>
            </tr>
        </table>
    @endif
@endsection

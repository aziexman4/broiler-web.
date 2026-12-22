<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2 print:hidden">
            <div>
                <h2 class="font-bold text-xl text-slate-800 dark:text-slate-100 leading-tight">
                    Nota Timbang: {{ $harvest->receipt_number ?? ('#' . $harvest->id) }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    {{ $flock->name }} — {{ $harvest->buyer_name }}
                    @if($harvest->vehicle_number) | {{ $harvest->vehicle_number }} @endif
                </p>
            </div>
            <div class="flex items-center gap-2 sm:gap-3">
                @if($flock->status === 'active')
                    <a href="{{ route('harvests.edit', [$flock, $harvest]) }}" class="px-3 py-2 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold transition">
                        Edit Nota
                    </a>
                    <a href="{{ route('harvests.create', $flock) }}" class="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                        + Nota Broker Berikutnya
                    </a>
                @endif
                <a href="{{ route('reports.harvest-receipts', ['flock' => $flock, 'harvest_id' => $harvest->id, 'download' => 1]) }}" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition">
                    ⬇️ PDF
                </a>
                <button type="button" onclick="window.print()" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition">
                    🖨️ Cetak Nota
                </button>
                <a href="{{ route('flocks.show', $flock) }}" class="text-sm text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition">
                    &larr; Kembali
                </a>
            </div>
        </div>
    </x-slot>

    @php
        $grossWeight = (float) ($harvest->gross_weight_kg > 0 ? $harvest->gross_weight_kg : $harvest->total_weight_kg);
        $tareWeight = (float) ($harvest->tare_weight_kg ?? 0);
        $netWeight = (float) $harvest->total_weight_kg;
        $avgWeight = $harvest->total_chickens_sold > 0 ? $netWeight / $harvest->total_chickens_sold : 0;
        $weighingPages = $harvest->weighings->values()->chunk(100);
    @endphp

    <div class="py-6 print:py-0">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 print:px-0">

            @if (session('success'))
                <div class="mb-4 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium print:hidden">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 shadow-md rounded-2xl border-2 border-slate-800 dark:border-slate-500 p-5 sm:p-7 print:shadow-none print:border-slate-900 print:rounded-none print:bg-white print:text-slate-900">
                <!-- Kop NOTA TIMBANG AYAM KANDANG -->
                <div class="flex flex-wrap justify-between items-start gap-2 pb-3 border-b-2 border-slate-900 dark:border-slate-500">
                    <div>
                        <h1 class="text-xl sm:text-2xl font-black tracking-tight uppercase">NOTA TIMBANG AYAM KANDANG</h1>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 print:text-slate-700">SmartCoop</div>
                    </div>
                    <div class="text-left sm:text-right">
                        <div class="text-sm font-black">No. {{ $harvest->receipt_number ?? ('NP-' . $harvest->id) }}</div>
                        <div class="text-xs text-slate-600 dark:text-slate-300 print:text-slate-800">
                            TGL: <strong>{{ \Carbon\Carbon::parse($harvest->harvest_date)->format('d/m/Y') }}</strong>
                        </div>
                    </div>
                </div>

                <!-- Header Identitas (Sesuai Format Nota Lapangan) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 py-3 border-b border-slate-300 dark:border-slate-600 text-xs sm:text-sm">
                    <div class="space-y-1">
                        <div class="flex gap-2">
                            <span class="w-24 font-bold uppercase text-slate-600 dark:text-slate-400">KEPADA</span>
                            <span class="font-bold">: {{ $harvest->buyer_name }}</span>
                        </div>
                        <div class="flex gap-2">
                            <span class="w-24 font-bold uppercase text-slate-600 dark:text-slate-400">NO. MOBIL</span>
                            <span class="font-semibold uppercase">: {{ $harvest->vehicle_number ?: '-' }}</span>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <div class="flex gap-2">
                            <span class="w-28 font-bold uppercase text-slate-600 dark:text-slate-400">KANDANG</span>
                            <span class="font-bold">: {{ $flock->name }} @if($flock->coop) ({{ $flock->coop->name }}) @endif</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-0.5">
                            <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-700 print:bg-slate-100 font-bold text-xs">
                                {{ number_format($harvest->total_chickens_sold) }} Ekor
                            </span>
                            <span class="px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-900/40 print:bg-slate-100 font-bold text-xs text-indigo-800 dark:text-indigo-200 print:text-slate-900">
                                {{ number_format($netWeight, 1) }} Kg
                            </span>
                            <span class="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-900/40 print:bg-slate-100 font-bold text-xs text-emerald-800 dark:text-emerald-200 print:text-slate-900">
                                Rata-rata {{ number_format($avgWeight, 2) }} Kg
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Grid Timbangan 10 x 10 (Sesuai Foto Nota Asli) -->
                <div class="mt-4 space-y-4">
                    @if($harvest->weighings->isNotEmpty())
                        @foreach($weighingPages as $pageIndex => $pageRows)
                            @php
                                $pageList = $pageRows->values();
                            @endphp
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse border border-slate-800 dark:border-slate-500 text-xs tabular-nums">
                                    <thead>
                                        <tr class="bg-slate-100 dark:bg-slate-700 print:bg-slate-100">
                                            <th class="border border-slate-800 dark:border-slate-500 py-1 px-1.5 text-center w-8">No.</th>
                                            @for($c = 0; $c < 10; $c++)
                                                <th class="border border-slate-800 dark:border-slate-500 py-1 px-1 text-center font-bold min-w-[60px]">Kg</th>
                                            @endfor
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @for($r = 0; $r < 10; $r++)
                                            <tr>
                                                <td class="border border-slate-800 dark:border-slate-500 py-1 px-1 text-center font-semibold bg-slate-50 dark:bg-slate-900/40 print:bg-slate-50">
                                                    {{ $r + 1 }}.
                                                </td>
                                                @for($c = 0; $c < 10; $c++)
                                                    @php
                                                        $idx = ($c * 10) + $r;
                                                        $cell = $pageList->get($idx);
                                                    @endphp
                                                    <td class="border border-slate-800 dark:border-slate-500 py-1 px-1 text-center font-medium">
                                                        @if($cell)
                                                            {{ number_format($cell->weight_kg, 1) }}@if($cell->chicken_count !== 10)<span class="text-[10px] text-slate-500">({{ $cell->chicken_count }})</span>@endif
                                                        @else
                                                            &nbsp;
                                                        @endif
                                                    </td>
                                                @endfor
                                            </tr>
                                        @endfor
                                    </tbody>
                                    <tfoot>
                                        <tr class="bg-slate-100 dark:bg-slate-700 print:bg-slate-100 font-bold">
                                            <td class="border border-slate-800 dark:border-slate-500 py-1 px-1 text-center text-[10px]">TOTAL</td>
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
                                                <td class="border border-slate-800 dark:border-slate-500 py-1 px-1 text-center">
                                                    {{ $hasAny ? number_format($colTotal, 1) : '' }}
                                                </td>
                                            @endfor
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endforeach
                    @else
                        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                            Nota ini dicatat menggunakan <strong>total langsung</strong> (tanpa rincian per karung):
                            <strong>{{ number_format($harvest->total_chickens_sold) }} ekor</strong> /
                            <strong>{{ number_format($netWeight, 2) }} kg</strong>.
                        </div>
                    @endif
                </div>

                <!-- Catatan TK (Bruto - Tara = Netto) & Ringkasan Harga -->
                <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                    <div class="p-3 rounded-lg border border-slate-400 dark:border-slate-600 text-xs space-y-1.5 min-h-[90px]">
                        <div class="font-bold uppercase text-[11px] text-slate-600 dark:text-slate-300">Catatan :</div>
                        <div class="font-mono font-bold text-sm text-slate-800 dark:text-slate-100 print:text-slate-900">
                            TK: {{ number_format($grossWeight, 1) }} &minus; {{ number_format($tareWeight, 1) }} = {{ number_format($netWeight, 1) }} kg
                        </div>
                        @if($harvest->weighings->isNotEmpty())
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                Total {{ $harvest->weighings->count() }} karung (potongan tara {{ number_format($tareWeight, 2) }} kg)
                            </div>
                        @endif
                        @if($harvest->notes)
                            <div class="text-xs text-slate-700 dark:text-slate-300 whitespace-pre-line pt-1 border-t border-slate-200 dark:border-slate-700">{{ $harvest->notes }}</div>
                        @endif
                    </div>

                    <div class="bg-emerald-50 dark:bg-emerald-950/40 print:bg-slate-50 border border-emerald-200 dark:border-emerald-800 print:border-slate-400 rounded-lg p-3.5 space-y-1 text-xs sm:text-sm">
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-300">Berat Netto</span>
                            <span class="font-semibold tabular-nums">{{ number_format($netWeight, 2) }} kg</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-300">Harga / Kg</span>
                            <span class="font-semibold tabular-nums">Rp {{ number_format($harvest->chicken_price_per_kg, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between pt-1.5 border-t border-emerald-200 dark:border-emerald-800 print:border-slate-300 text-base font-black">
                            <span>Total Nota</span>
                            <span class="text-emerald-700 dark:text-emerald-300 print:text-slate-900 tabular-nums">
                                Rp {{ number_format($harvest->gross_revenue, 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="flex justify-between pt-1.5 border-t border-emerald-200/70 dark:border-emerald-800/70 print:border-slate-300 text-xs">
                            <span class="text-slate-600 dark:text-slate-300">Status Pembayaran</span>
                            <span class="font-bold {{ $harvest->payment_status === 'paid' ? 'text-emerald-700 dark:text-emerald-300' : ($harvest->payment_status === 'partial' ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                                {{ $harvest->payment_label }}
                            </span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-slate-600 dark:text-slate-300">Sudah Dibayar</span>
                            <span class="font-semibold tabular-nums">Rp {{ number_format($harvest->paid_amount, 0, ',', '.') }}</span>
                        </div>
                        @if($harvest->remaining_amount > 0)
                        <div class="flex justify-between text-xs font-bold text-rose-600 dark:text-rose-400">
                            <span>Sisa Tagihan</span>
                            <span class="tabular-nums">Rp {{ number_format($harvest->remaining_amount, 0, ',', '.') }}</span>
                        </div>
                        @endif
                    </div>
                </div>

                <!-- Catat Pelunasan (Hanya Layar, Tidak Ikut Dicetak) -->
                @if($harvest->remaining_amount > 0)
                <div class="mt-4 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 print:hidden">
                    <div class="text-xs font-bold text-amber-900 dark:text-amber-200 mb-2">
                        Catat Pelunasan / Cicilan (Sisa: Rp {{ number_format($harvest->remaining_amount, 0, ',', '.') }})
                    </div>
                    <form action="{{ route('harvests.settle', [$flock, $harvest]) }}" method="POST" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <div>
                            <label class="block text-[11px] font-semibold text-amber-800 dark:text-amber-300 mb-1">Tanggal Bayar</label>
                            <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                                class="rounded-lg border-amber-300 dark:border-amber-700 dark:bg-slate-900 dark:text-slate-100 text-xs py-1.5 px-2.5">
                        </div>
                        <div class="flex-1 min-w-[160px]">
                            <label class="block text-[11px] font-semibold text-amber-800 dark:text-amber-300 mb-1">Nominal Diterima (Rp)</label>
                            <input type="number" name="payment_amount" min="1" max="{{ (int) ceil($harvest->remaining_amount) }}" step="1"
                                value="{{ (int) round($harvest->remaining_amount) }}" required
                                class="w-full rounded-lg border-amber-300 dark:border-amber-700 dark:bg-slate-900 dark:text-slate-100 text-xs py-1.5 px-2.5">
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm">
                            Simpan Pembayaran
                        </button>
                    </form>
                </div>
                @endif

                <!-- 4 Kolom Tanda Tangan (Sesuai Foto Nota Asli) -->
                <div class="mt-6 grid grid-cols-2 sm:grid-cols-4 border border-slate-800 dark:border-slate-500 text-center text-xs">
                    <div class="p-2.5 border-b sm:border-b-0 border-r border-slate-800 dark:border-slate-500">
                        <div class="font-semibold">Sopir / Pembeli</div>
                        <div class="h-14"></div>
                        <div class="text-[11px] border-t border-slate-400 pt-1 mx-2 truncate">{{ $harvest->buyer_name }}</div>
                    </div>
                    <div class="p-2.5 border-b sm:border-b-0 sm:border-r border-slate-800 dark:border-slate-500">
                        <div class="font-semibold">Bag. Penjualan</div>
                        <div class="h-14"></div>
                        <div class="text-[11px] border-t border-slate-400 pt-1 mx-2">&nbsp;</div>
                    </div>
                    <div class="p-2.5 border-r border-slate-800 dark:border-slate-500">
                        <div class="font-semibold">Penimbang</div>
                        <div class="h-14"></div>
                        <div class="text-[11px] border-t border-slate-400 pt-1 mx-2">&nbsp;</div>
                    </div>
                    <div class="p-2.5">
                        <div class="font-semibold">Peternak</div>
                        <div class="h-14"></div>
                        <div class="text-[11px] border-t border-slate-400 pt-1 mx-2">{{ $flock->worker->name ?? 'Peternak' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

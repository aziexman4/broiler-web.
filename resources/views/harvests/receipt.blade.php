<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2 print:hidden">
            <div>
                <h2 class="font-bold text-xl text-slate-800 dark:text-slate-100 leading-tight">
                    Nota Panen: {{ $harvest->receipt_number ?? ('#' . $harvest->id) }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    {{ $flock->name }} — {{ $harvest->buyer_name }}
                </p>
            </div>
            <div class="flex items-center gap-3">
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

    <div class="py-6 print:py-0">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 print:px-0">

            @if (session('success'))
                <div class="mb-4 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium print:hidden">
                    {{ session('success') }}
                </div>
            @endif

            <div class="bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 shadow-md rounded-2xl border border-slate-200 dark:border-slate-700 p-6 sm:p-8 print:shadow-none print:border-slate-300 print:rounded-none print:bg-white print:text-slate-900">
                <!-- Kop Nota -->
                <div class="flex flex-wrap justify-between items-start gap-4 pb-5 border-b-2 border-slate-800 dark:border-slate-500">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400 print:text-slate-700">SmartCoop</div>
                        <h1 class="text-2xl font-black tracking-tight mt-0.5">NOTA TIMBANGAN PANEN</h1>
                        <p class="text-xs text-slate-500 dark:text-slate-400 print:text-slate-600 mt-1">
                            Siklus: <strong>{{ $flock->name }}</strong>
                            @if($flock->coop)
                                | {{ $flock->coop->name }}
                            @endif
                        </p>
                    </div>
                    <div class="text-left sm:text-right text-sm space-y-0.5">
                        <div class="font-bold text-base">{{ $harvest->receipt_number ?? ('NP-' . $harvest->id) }}</div>
                        <div class="text-xs text-slate-600 dark:text-slate-300 print:text-slate-700">
                            Tanggal: <strong>{{ \Carbon\Carbon::parse($harvest->harvest_date)->format('d M Y') }}</strong>
                        </div>
                        <div class="text-xs text-slate-600 dark:text-slate-300 print:text-slate-700">
                            Broker / Pembeli: <strong>{{ $harvest->buyer_name }}</strong>
                        </div>
                    </div>
                </div>

                <!-- Rincian Timbangan per Karung -->
                <div class="mt-6">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-3">
                        Rincian Timbangan per Karung
                    </h2>

                    @if($harvest->weighings->isNotEmpty())
                        <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl print:border-slate-300">
                            <table class="w-full text-sm text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50 dark:bg-slate-700/60 print:bg-slate-100 text-xs uppercase text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700">
                                        <th class="py-2.5 px-4">No. Karung</th>
                                        <th class="py-2.5 px-4 text-right">Jumlah Ekor</th>
                                        <th class="py-2.5 px-4 text-right">Berat (Kg)</th>
                                        <th class="py-2.5 px-4 text-right">Rata-rata / Ekor</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60 print:divide-slate-200">
                                    @foreach($harvest->weighings as $row)
                                        <tr>
                                            <td class="py-2 px-4 font-semibold">Karung #{{ $row->sack_number }}</td>
                                            <td class="py-2 px-4 text-right tabular-nums">{{ number_format($row->chicken_count) }} ekor</td>
                                            <td class="py-2 px-4 text-right tabular-nums font-semibold">{{ number_format($row->weight_kg, 2) }} kg</td>
                                            <td class="py-2 px-4 text-right tabular-nums text-slate-500 dark:text-slate-400">
                                                {{ $row->chicken_count > 0 ? number_format($row->weight_kg / $row->chicken_count, 2) . ' kg' : '-' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-slate-50 dark:bg-slate-900/60 print:bg-slate-100 border-t-2 border-slate-300 dark:border-slate-600 font-bold">
                                        <td class="py-2.5 px-4">Total ({{ $harvest->weighings->count() }} Karung)</td>
                                        <td class="py-2.5 px-4 text-right tabular-nums">{{ number_format($harvest->total_chickens_sold) }} ekor</td>
                                        <td class="py-2.5 px-4 text-right tabular-nums">{{ number_format($harvest->total_weight_kg, 2) }} kg</td>
                                        <td class="py-2.5 px-4 text-right tabular-nums">
                                            {{ $harvest->total_chickens_sold > 0 ? number_format($harvest->total_weight_kg / $harvest->total_chickens_sold, 2) . ' kg' : '-' }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @else
                        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                            Nota ini dicatat menggunakan <strong>total langsung</strong> (tanpa rincian per karung):
                            <strong>{{ number_format($harvest->total_chickens_sold) }} ekor</strong> /
                            <strong>{{ number_format($harvest->total_weight_kg, 2) }} kg</strong>.
                        </div>
                    @endif
                </div>

                <!-- Ringkasan Harga & Total Tagihan -->
                <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                    <div class="text-xs text-slate-600 dark:text-slate-300 space-y-1">
                        @if($harvest->notes)
                            <div class="font-bold uppercase tracking-wider text-[11px] text-slate-500 dark:text-slate-400">Catatan</div>
                            <p class="whitespace-pre-line">{{ $harvest->notes }}</p>
                        @endif
                    </div>

                    <div class="bg-emerald-50 dark:bg-emerald-950/40 print:bg-slate-50 border border-emerald-200 dark:border-emerald-800 print:border-slate-300 rounded-xl p-4 space-y-1.5 text-sm">
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-300">Total Berat Netto</span>
                            <span class="font-semibold tabular-nums">{{ number_format($harvest->total_weight_kg, 2) }} kg</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-300">Harga / Kg</span>
                            <span class="font-semibold tabular-nums">Rp {{ number_format($harvest->chicken_price_per_kg, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between pt-2 border-t border-emerald-200 dark:border-emerald-800 print:border-slate-300 text-base font-black">
                            <span>Total Nota</span>
                            <span class="text-emerald-700 dark:text-emerald-300 print:text-slate-900 tabular-nums">
                                Rp {{ number_format($harvest->gross_revenue, 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="flex justify-between pt-2 border-t border-emerald-200/70 dark:border-emerald-800/70 print:border-slate-300 text-xs">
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

                @if($harvest->remaining_amount > 0)
                <div class="mt-6 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 print:hidden">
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

                <!-- Tanda Tangan -->
                <div class="mt-10 pt-4 grid grid-cols-2 gap-8 text-center text-xs text-slate-600 dark:text-slate-300">
                    <div>
                        <div>Peternak / Penimbang,</div>
                        <div class="h-14"></div>
                        <div class="font-semibold border-t border-slate-400 pt-1 mx-6">______________________</div>
                    </div>
                    <div>
                        <div>Broker / Pembeli,</div>
                        <div class="h-14"></div>
                        <div class="font-semibold border-t border-slate-400 pt-1 mx-6">{{ $harvest->buyer_name }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

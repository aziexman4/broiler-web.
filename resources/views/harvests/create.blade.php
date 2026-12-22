<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <div>
                <h2 class="font-bold text-xl text-slate-800 dark:text-slate-100 leading-tight">
                    Nota Panen &amp; Timbang per Karung: {{ $flock->name }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Catat setiap kedatangan broker, timbangan per karung (default 10 ekor/karung), lalu simpan sebagai nota panen.
                </p>
            </div>
            <a href="{{ route('flocks.show', $flock) }}" class="text-sm text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition">
                &larr; Kembali ke Detail Kandang
            </a>
        </div>
    </x-slot>

    @php
        $initialSackCount = min(10, max(1, (int) $livePopulation));
        $oldWeighings = old('weighings');
        $defaultRows = is_array($oldWeighings) && count($oldWeighings) > 0
            ? array_values(array_map(fn ($row) => [
                'chicken_count' => (int) ($row['chicken_count'] ?? 10),
                'weight_kg' => $row['weight_kg'] ?? '',
            ], $oldWeighings))
            : [['chicken_count' => $initialSackCount, 'weight_kg' => '']];
    @endphp

    <div class="py-6">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-slate-800 overflow-hidden shadow-md sm:rounded-2xl border border-slate-200 dark:border-slate-700"
                 x-data="harvestReceiptForm({
                    maxBirds: {{ (int) $livePopulation }},
                    defaultSackBirds: 10,
                    pricePerKg: {{ (float) old('chicken_price_per_kg', $defaultMarketPrice ?? 23000) }},
                    closeFlock: {{ old('close_flock', '0') == '1' ? 'true' : 'false' }},
                    rows: @js($defaultRows),
                    manualBirds: {{ (int) old('chickens_sold', $initialSackCount) }},
                    manualWeight: '{{ old('total_weight_kg', '') }}',
                    mode: '{{ old('total_weight_kg') && !old('weighings') ? 'manual' : 'sack' }}',
                    paymentStatus: '{{ old('payment_status', 'paid') }}',
                    paidAmount: {{ (float) old('paid_amount', 0) }},
                    tarePerSack: 0.2,
                    tareOverride: {{ old('tare_weight_kg') !== null && old('tare_weight_kg') !== '' ? json_encode((float) old('tare_weight_kg')) : 'null' }},
                    quickPasteText: '',
                    showQuickPaste: false
                 })">
                <div class="p-6 text-slate-900 dark:text-slate-100 space-y-6">

                    <!-- Info Stok Kandang -->
                    <div class="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 rounded-xl text-sm text-emerald-900 dark:text-emerald-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <div class="font-bold">
                                Sisa Ayam Tersedia di Kandang: {{ number_format($livePopulation) }} ekor
                            </div>
                            <p class="text-xs text-emerald-800/90 dark:text-emerald-300/90 mt-0.5">
                                @if(($alreadyHarvested ?? 0) > 0)
                                    Sudah dipanen sebelumnya: <strong>{{ number_format($alreadyHarvested) }} ekor</strong>.
                                @endif
                                Satu siklus dapat memiliki beberapa nota panen (multi-broker / bertahap) sebelum ditutup buku.
                            </p>
                        </div>
                        <div class="text-left sm:text-right shrink-0">
                            <div class="text-[11px] uppercase tracking-wider text-emerald-700 dark:text-emerald-300 font-semibold">Sisa Setelah Nota Ini</div>
                            <div class="text-lg font-black" :class="remainingBirds < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-300'"
                                 x-text="formatNumber(remainingBirds) + ' ekor'"></div>
                        </div>
                    </div>

                    @if($errors->any())
                        <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-800 text-sm text-rose-800 dark:text-rose-200 space-y-1">
                            <div class="font-bold">Periksa kembali data nota panen:</div>
                            <ul class="list-disc list-inside text-xs space-y-0.5">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('harvests.store', $flock) }}" class="space-y-6">
                        @csrf

                        <!-- Identitas Nota, Broker & Nopol -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div>
                                <x-input-label for="receipt_number" :value="__('No. Nota (Otomatis)')" />
                                <x-text-input id="receipt_number" class="block mt-1 w-full dark:bg-slate-900 dark:border-slate-700 dark:text-slate-100" type="text" name="receipt_number" :value="old('receipt_number', $nextReceiptNumber)" placeholder="{{ $nextReceiptNumber }}" />
                                <x-input-error :messages="$errors->get('receipt_number')" class="mt-1" />
                            </div>

                            <div>
                                <x-input-label for="harvest_date" :value="__('Tanggal Panen')" />
                                <x-text-input id="harvest_date" class="block mt-1 w-full dark:bg-slate-900 dark:border-slate-700 dark:text-slate-100" type="date" name="harvest_date" :value="old('harvest_date', date('Y-m-d'))" required />
                                <x-input-error :messages="$errors->get('harvest_date')" class="mt-1" />
                            </div>

                            <div>
                                <x-input-label for="buyer_name" :value="__('Nama Broker / Pembeli')" />
                                <x-text-input id="buyer_name" list="broker-suggestions" class="block mt-1 w-full dark:bg-slate-900 dark:border-slate-700 dark:text-slate-100" type="text" name="buyer_name" :value="old('buyer_name')" required autofocus placeholder="Contoh: M. Yunto" />
                                @if($recentBuyers->isNotEmpty())
                                    <datalist id="broker-suggestions">
                                        @foreach($recentBuyers as $buyer)
                                            <option value="{{ $buyer }}"></option>
                                        @endforeach
                                    </datalist>
                                @endif
                                <x-input-error :messages="$errors->get('buyer_name')" class="mt-1" />
                            </div>

                            <div>
                                <x-input-label for="vehicle_number" :value="__('No. Mobil / Nopol')" />
                                <x-text-input id="vehicle_number" class="block mt-1 w-full dark:bg-slate-900 dark:border-slate-700 dark:text-slate-100 uppercase" type="text" name="vehicle_number" :value="old('vehicle_number')" placeholder="Contoh: KH 8486 HL" />
                                <x-input-error :messages="$errors->get('vehicle_number')" class="mt-1" />
                            </div>
                        </div>

                        <!-- Harga Jual Broker -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                            <div>
                                <x-input-label for="chicken_price_per_kg" :value="__('Harga Jual Ayam per Kg (Rp)')" />
                                <input id="chicken_price_per_kg" x-model.number="pricePerKg" type="number" step="0.01" min="0" name="chicken_price_per_kg" required
                                    class="block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 shadow-sm focus:border-emerald-500 focus:ring-emerald-500 text-sm" />
                                <x-input-error :messages="$errors->get('chicken_price_per_kg')" class="mt-1" />
                            </div>

                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                                <div class="font-semibold text-slate-700 dark:text-slate-200">Harga Pakan (HPP Otomatis)</div>
                                <div>Mengikuti rata-rata beli di Gudang Pakan: <strong class="text-slate-900 dark:text-white">Rp {{ number_format($autoFeedPrice ?? 9000, 0, ',', '.') }}/kg</strong></div>
                            </div>
                        </div>

                        <!-- Mode Timbang -->
                        <div class="border border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-slate-50 dark:bg-slate-900/70 border-b border-slate-200 dark:border-slate-700">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Rincian Timbangan Nota</h3>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Tekan <kbd class="px-1 py-0.5 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded text-[10px]">Enter</kbd> di kolom berat untuk langsung menambah karung berikutnya.</p>
                                </div>
                                <div class="inline-flex rounded-lg bg-slate-200/80 dark:bg-slate-800 p-0.5 text-xs font-semibold">
                                    <button type="button" @click="mode = 'sack'"
                                        :class="mode === 'sack' ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-400'"
                                        class="px-3 py-1.5 rounded-md transition">
                                        Per Karung (10 Ekor)
                                    </button>
                                    <button type="button" @click="mode = 'manual'"
                                        :class="mode === 'manual' ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-400'"
                                        class="px-3 py-1.5 rounded-md transition">
                                        Input Total Langsung
                                    </button>
                                </div>
                            </div>

                            <!-- Mode 1: Timbang per Karung -->
                            <div x-show="mode === 'sack'" class="p-4 space-y-3">
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-sm">
                                        <thead>
                                            <tr class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                                                <th class="py-2 px-2 w-20">Karung</th>
                                                <th class="py-2 px-2 w-36">Jumlah Ekor</th>
                                                <th class="py-2 px-2 w-44">Berat (Kg)</th>
                                                <th class="py-2 px-2">Rata-rata / Ekor</th>
                                                <th class="py-2 px-2 w-16 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/70">
                                            <template x-for="(row, index) in rows" :key="index">
                                                <tr>
                                                    <td class="py-2 px-2 font-bold text-slate-700 dark:text-slate-200" x-text="'#' + (index + 1)"></td>
                                                    <td class="py-2 px-2">
                                                        <input type="number" min="1" max="500"
                                                            :name="mode === 'sack' ? `weighings[${index}][chicken_count]` : null"
                                                            x-model.number="row.chicken_count"
                                                            :required="mode === 'sack'"
                                                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-sm py-1.5 focus:border-emerald-500 focus:ring-emerald-500">
                                                    </td>
                                                    <td class="py-2 px-2">
                                                        <input type="number" step="0.01" min="0.01"
                                                            :name="mode === 'sack' ? `weighings[${index}][weight_kg]` : null"
                                                            :id="`sack-weight-${index}`"
                                                            x-model="row.weight_kg"
                                                            @keydown.enter.prevent="addRow(true)"
                                                            placeholder="Contoh: 18.50"
                                                            :required="mode === 'sack'"
                                                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-sm py-1.5 focus:border-emerald-500 focus:ring-emerald-500">
                                                    </td>
                                                    <td class="py-2 px-2 text-xs font-medium text-slate-600 dark:text-slate-300 tabular-nums"
                                                        x-text="rowAvg(row)"></td>
                                                    <td class="py-2 px-2 text-right">
                                                        <button type="button" @click="removeRow(index)"
                                                            :disabled="rows.length === 1"
                                                            class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/30 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                                            title="Hapus karung">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    <button type="button" @click="addRow(true)"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm">
                                        + Tambah Karung (10 Ekor)
                                    </button>
                                    <button type="button" @click="addBulkRows(5)"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-xs font-semibold transition">
                                        +5 Karung Sekaligus
                                    </button>
                                    <button type="button" @click="showQuickPaste = !showQuickPaste"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/40 dark:hover:bg-indigo-900/70 text-indigo-700 dark:text-indigo-300 text-xs font-semibold transition border border-indigo-200 dark:border-indigo-800">
                                        ⚡ Quick-Paste Berat
                                    </button>
                                </div>

                                <!-- Quick-Paste Panel -->
                                <div x-show="showQuickPaste" style="display:none"
                                     class="p-3.5 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 space-y-2">
                                    <label class="block text-xs font-bold text-indigo-900 dark:text-indigo-200">
                                        Tempel daftar berat per karung (pisahkan dengan spasi, koma, atau baris baru)
                                    </label>
                                    <textarea x-model="quickPasteText" rows="2"
                                        placeholder="Contoh: 18.5 19.2 18.0 19.4 18.8"
                                        class="w-full rounded-lg border-indigo-200 dark:border-indigo-700 dark:bg-slate-900 dark:text-slate-100 text-xs focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-[11px] text-indigo-700 dark:text-indigo-300">Otomatis membuat baris @ 10 ekor (koma desimal seperti <code>18,5</code> ikut terbaca).</span>
                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="applyQuickPaste(true)"
                                                class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition">
                                                Tambahkan ke Tabel
                                            </button>
                                            <button type="button" @click="applyQuickPaste(false)"
                                                class="px-3 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-indigo-200 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 text-xs font-semibold transition">
                                                Ganti Semua Baris
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Mode 2: Input Total Langsung -->
                            <div x-show="mode === 'manual'" class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-4" style="display:none">
                                <div>
                                    <x-input-label for="chickens_sold" :value="__('Total Ayam Dipanen (Ekor)')" />
                                    <input id="chickens_sold" type="number" min="1" max="{{ max(1, $livePopulation) }}"
                                        :name="mode === 'manual' ? 'chickens_sold' : null"
                                        x-model.number="manualBirds"
                                        :required="mode === 'manual'"
                                        class="block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 shadow-sm focus:border-emerald-500 focus:ring-emerald-500 text-sm" />
                                </div>
                                <div>
                                    <x-input-label for="total_weight_kg" :value="__('Total Berat Timbangan (Kg)')" />
                                    <input id="total_weight_kg" type="number" step="0.01" min="0.01"
                                        :name="mode === 'manual' ? 'total_weight_kg' : null"
                                        x-model="manualWeight"
                                        :required="mode === 'manual'"
                                        placeholder="Contoh: 185.50"
                                        class="block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 shadow-sm focus:border-emerald-500 focus:ring-emerald-500 text-sm" />
                                </div>
                            </div>

                            <!-- Potongan Tara Karung (TK) -->
                            <div class="px-4 py-3 bg-indigo-50/50 dark:bg-indigo-950/30 border-t border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3 text-xs">
                                <div class="text-slate-700 dark:text-slate-300">
                                    <strong>Potongan Tara Karung (TK)</strong>:
                                    <span x-show="mode === 'sack'">otomatis <strong x-text="rows.length + ' karung × 0.2 kg'"></strong> (bisa diubah manual bila perlu).</span>
                                    <span x-show="mode === 'manual'" style="display:none">opsional, kosongkan atau isi 0 jika berat di atas sudah bersih (Netto).</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <label for="tare_weight_kg" class="font-semibold text-slate-600 dark:text-slate-300">Tara (Kg):</label>
                                    <input id="tare_weight_kg" type="number" step="0.01" min="0" name="tare_weight_kg"
                                        :value="tareWeight.toFixed(2)"
                                        @input="tareOverride = $event.target.value === '' ? null : parseFloat($event.target.value)"
                                        class="w-24 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs py-1 px-2 text-right font-semibold">
                                    <button type="button" x-show="tareOverride !== null" @click="tareOverride = null"
                                        class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                        Reset Auto
                                    </button>
                                </div>
                            </div>

                            <!-- Ringkasan Live (Sticky) -->
                            <div class="sticky bottom-0 z-20 grid grid-cols-2 sm:grid-cols-5 gap-3 px-4 py-3.5 bg-slate-50/95 dark:bg-slate-900/95 backdrop-blur border-t border-slate-200 dark:border-slate-700 shadow-[0_-4px_12px_rgba(0,0,0,0.06)]">
                                <div>
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Total Ekor</div>
                                    <div class="text-base font-extrabold" :class="remainingBirds < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'"
                                         x-text="formatNumber(totalBirds) + ' ekor'"></div>
                                    <div class="text-[10px] text-slate-400" x-show="mode === 'sack'" x-text="rows.length + ' karung'"></div>
                                </div>
                                <div>
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Berat Netto</div>
                                    <div class="text-base font-extrabold text-indigo-600 dark:text-indigo-400" x-text="totalWeight.toFixed(2) + ' kg'"></div>
                                    <div class="text-[10px] text-slate-400" x-show="mode === 'sack'" x-text="grossWeight.toFixed(2) + ' - ' + tareWeight.toFixed(2)"></div>
                                </div>
                                <div>
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Rata-rata</div>
                                    <div class="text-base font-extrabold text-slate-900 dark:text-white" x-text="avgWeight.toFixed(2) + ' kg/ekor'"></div>
                                </div>
                                <div>
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Sisa Kandang</div>
                                    <div class="text-base font-extrabold" :class="remainingBirds < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'"
                                         x-text="formatNumber(remainingBirds) + ' ekor'"></div>
                                </div>
                                <div class="col-span-2 sm:col-span-1">
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Estimasi Nota</div>
                                    <div class="text-base font-extrabold text-emerald-600 dark:text-emerald-400" x-text="'Rp ' + formatNumber(Math.round(estimatedRevenue))"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Status Pembayaran Real-Life -->
                        <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Status Pembayaran Broker</h3>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Arus Kas hanya mencatat uang yang benar-benar sudah diterima.</p>
                                </div>
                                <div class="inline-flex rounded-lg bg-slate-200/80 dark:bg-slate-800 p-0.5 text-xs font-semibold">
                                    <label class="px-3 py-1.5 rounded-md cursor-pointer transition"
                                           :class="paymentStatus === 'paid' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400'">
                                        <input type="radio" name="payment_status" value="paid" x-model="paymentStatus" class="sr-only">
                                        Lunas
                                    </label>
                                    <label class="px-3 py-1.5 rounded-md cursor-pointer transition"
                                           :class="paymentStatus === 'partial' ? 'bg-amber-500 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400'">
                                        <input type="radio" name="payment_status" value="partial" x-model="paymentStatus" class="sr-only">
                                        DP / Sebagian
                                    </label>
                                    <label class="px-3 py-1.5 rounded-md cursor-pointer transition"
                                           :class="paymentStatus === 'unpaid' ? 'bg-rose-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400'">
                                        <input type="radio" name="payment_status" value="unpaid" x-model="paymentStatus" class="sr-only">
                                        Tempo
                                    </label>
                                </div>
                            </div>

                            <div x-show="paymentStatus === 'partial'" style="display:none" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <x-input-label for="paid_amount" :value="__('Nominal DP Diterima (Rp)')" />
                                    <input id="paid_amount" type="number" step="1" min="0" name="paid_amount" x-model.number="paidAmount"
                                        class="block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-sm focus:border-amber-500 focus:ring-amber-500" />
                                </div>
                                <div class="flex flex-col justify-end pb-1">
                                    <div class="text-[11px] uppercase font-semibold text-slate-500 dark:text-slate-400">Sisa Tagihan (Piutang)</div>
                                    <div class="text-base font-extrabold text-amber-600 dark:text-amber-400"
                                         x-text="'Rp ' + formatNumber(Math.max(0, Math.round(estimatedRevenue - (parseFloat(paidAmount) || 0))))"></div>
                                </div>
                            </div>

                            <div x-show="paymentStatus === 'unpaid'" style="display:none" class="text-xs text-rose-700 dark:text-rose-300 font-medium">
                                Belum ada uang masuk ke Arus Kas. Anda dapat mencatat pelunasan kapan saja dari halaman Nota Panen.
                            </div>
                        </div>

                        <!-- Peringatan Melebihi Populasi -->
                        <div x-show="remainingBirds < 0" style="display:none"
                             class="p-3 rounded-xl bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-800 text-xs font-semibold text-rose-700 dark:text-rose-300">
                            Total ayam yang ditimbang melebihi sisa ayam tersedia di kandang ({{ number_format($livePopulation) }} ekor). Kurangi jumlah ekor agar sesuai stok kandang.
                        </div>

                        <!-- Catatan Lapangan -->
                        <div>
                            <x-input-label for="notes" :value="__('Catatan Lapangan / Nota (Opsional)')" />
                            <textarea id="notes" name="notes" rows="2" placeholder="Contoh: Nopol pickup DA 1234 XY, supir Budi, pembayaran transfer lunas..."
                                class="block mt-1 w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 shadow-sm focus:border-emerald-500 focus:ring-emerald-500 text-sm">{{ old('notes') }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>

                        <!-- Opsi Panen Parsial (Default) vs Tutup Buku -->
                        <label for="close_flock" class="flex items-start gap-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-700 cursor-pointer">
                            <input type="hidden" name="close_flock" value="0">
                            <input id="close_flock" x-model="closeFlock" type="checkbox" name="close_flock" value="1" class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500">
                            <span class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                <strong class="block text-slate-900 dark:text-slate-100">Tutup Buku Siklus Ini (Panen Akhir / Kuras Kandang)</strong>
                                Biarkan <strong>tidak tercentang</strong> jika broker hanya mengambil sebagian ayam (kandang tetap <strong>Active</strong> untuk broker berikutnya). Centang hanya saat ayam sudah habis dan siklus siap ditutup.
                            </span>
                        </label>

                        <div class="flex items-center justify-end gap-3 pt-2">
                            <a href="{{ route('flocks.show', $flock) }}" class="px-4 py-2 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition">
                                Batal
                            </a>
                            <button type="submit" :disabled="remainingBirds < 0"
                                class="inline-flex items-center px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed border border-transparent rounded-xl font-bold text-xs text-white uppercase tracking-wider shadow-md transition">
                                <span x-text="closeFlock ? 'Simpan Nota & Tutup Siklus Kandang' : 'Simpan Nota Panen (Tetap Aktif)'">Simpan Nota Panen</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        function harvestReceiptForm(config) {
            return {
                maxBirds: config.maxBirds,
                defaultSackBirds: config.defaultSackBirds || 10,
                pricePerKg: config.pricePerKg || 0,
                closeFlock: !!config.closeFlock,
                rows: config.rows || [{ chicken_count: 10, weight_kg: '' }],
                manualBirds: config.manualBirds || 0,
                manualWeight: config.manualWeight || '',
                mode: config.mode || 'sack',
                paymentStatus: config.paymentStatus || 'paid',
                paidAmount: config.paidAmount || 0,
                tarePerSack: config.tarePerSack || 0.2,
                tareOverride: config.tareOverride ?? null,
                quickPasteText: config.quickPasteText || '',
                showQuickPaste: !!config.showQuickPaste,

                get totalBirds() {
                    if (this.mode === 'manual') {
                        return parseInt(this.manualBirds, 10) || 0;
                    }
                    return this.rows.reduce((sum, r) => sum + (parseInt(r.chicken_count, 10) || 0), 0);
                },
                get grossWeight() {
                    if (this.mode === 'manual') {
                        return parseFloat(this.manualWeight) || 0;
                    }
                    return this.rows.reduce((sum, r) => sum + (parseFloat(r.weight_kg) || 0), 0);
                },
                get tareWeight() {
                    if (this.tareOverride !== null && !isNaN(this.tareOverride)) {
                        return Math.max(0, parseFloat(this.tareOverride));
                    }
                    if (this.mode === 'manual') {
                        return 0;
                    }
                    const filledSacks = this.rows.filter(r => (parseFloat(r.weight_kg) || 0) > 0).length;
                    return Math.round((filledSacks || this.rows.length) * this.tarePerSack * 100) / 100;
                },
                get totalWeight() {
                    if (this.mode === 'manual') {
                        return this.grossWeight;
                    }
                    return Math.max(0, Math.round((this.grossWeight - this.tareWeight) * 100) / 100);
                },
                get avgWeight() {
                    return this.totalBirds > 0 ? this.totalWeight / this.totalBirds : 0;
                },
                get estimatedRevenue() {
                    return this.totalWeight * (parseFloat(this.pricePerKg) || 0);
                },
                get remainingBirds() {
                    return this.maxBirds - this.totalBirds;
                },
                rowAvg(row) {
                    const count = parseInt(row.chicken_count, 10) || 0;
                    const weight = parseFloat(row.weight_kg) || 0;
                    if (count <= 0 || weight <= 0) return '-';
                    return (weight / count).toFixed(2) + ' kg';
                },
                addRow(focusNew = false) {
                    const suggestedCount = this.remainingBirds > 0
                        ? Math.min(this.defaultSackBirds, this.remainingBirds)
                        : this.defaultSackBirds;
                    this.rows.push({ chicken_count: suggestedCount, weight_kg: '' });
                    if (focusNew) {
                        this.$nextTick(() => {
                            const idx = this.rows.length - 1;
                            const el = document.getElementById(`sack-weight-${idx}`);
                            if (el) el.focus();
                        });
                    }
                },
                addBulkRows(count) {
                    for (let i = 0; i < count; i++) {
                        this.rows.push({ chicken_count: this.defaultSackBirds, weight_kg: '' });
                    }
                },
                removeRow(index) {
                    if (this.rows.length > 1) {
                        this.rows.splice(index, 1);
                    }
                },
                applyQuickPaste(append = true) {
                    const tokens = (this.quickPasteText || '')
                        .replace(/(\d+),(\d+)/g, '$1.$2')
                        .split(/[\s,;]+/)
                        .map(v => parseFloat(v))
                        .filter(v => !isNaN(v) && v > 0);
                    if (tokens.length === 0) return;

                    const newRows = tokens.map(w => ({
                        chicken_count: this.defaultSackBirds,
                        weight_kg: w.toFixed(2),
                    }));

                    if (append) {
                        if (this.rows.length === 1 && !this.rows[0].weight_kg) {
                            this.rows = newRows;
                        } else {
                            this.rows.push(...newRows);
                        }
                    } else {
                        this.rows = newRows;
                    }
                    this.quickPasteText = '';
                    this.showQuickPaste = false;
                },
                formatNumber(val) {
                    return new Intl.NumberFormat('id-ID').format(val || 0);
                }
            };
        }
    </script>
</x-app-layout>

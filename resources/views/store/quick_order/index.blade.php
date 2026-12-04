@extends('store.layouts.store')
@section('title', 'Quick Order')
@section('content')
@include('store.partials.page_hero', ['deskOnly' => true, 'eyebrow' => 'Wholesale', 'title' => 'Quick order', 'sub' => 'Know your SKUs? Add dozens of items to the cart in one go.', 'img' => 1, 'crumbs' => [['Quick order', null]], 'chips' => ['Paste SKU, qty', 'CSV / Excel upload', 'Bulk add to cart']])
<div class="ecom-acc max-w-[1100px] mx-auto px-4 py-10">
    @include('store.account.partials.mobile_topbar', ['title' => 'Quick Order'])
    <p class="text-sm text-black/55 mb-8 max-w-2xl ecom-acc-desktop-only">Enter SKUs and quantities to add multiple items at once. Paste lines as <code class="text-xs bg-mist px-1 rounded">SKU, qty</code> or fill the table below.</p>
    <p class="text-sm text-black/55 mb-4 px-1 ecom-acc-mobile-only">Enter SKUs and quantities. Paste as <code class="text-xs bg-mist px-1 rounded">SKU, qty</code> or use the table.</p>

    <form method="post" action="{{ route('ecommerce.quick_order.submit', absolute: false) }}" class="space-y-6">
        @csrf

        <div class="rounded-xl bg-white border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center justify-between gap-3">
                <h2 class="font-extrabold text-sm uppercase tracking-wide">Order lines</h2>
                <button type="button" id="addRowBtn" class="text-sm font-bold text-brand">+ Add row</button>
            </div>
            <div class="p-4 overflow-x-auto">
                <table class="w-full text-sm" id="qoTable">
                    <thead>
                        <tr class="text-left text-black/45 text-xs uppercase tracking-wide">
                            <th class="pb-2 pr-2 font-bold">SKU</th>
                            <th class="pb-2 pr-2 font-bold w-32">Qty</th>
                            <th class="pb-2 w-10"></th>
                        </tr>
                    </thead>
                    <tbody id="qoBody">
                        @for($i = 0; $i < 8; $i++)
                        <tr class="qo-row border-t border-line">
                            <td class="py-2 pr-2">
                                <input name="rows[{{ $i }}][sku]" value="{{ old('rows.'.$i.'.sku') }}" class="input-w" placeholder="Item code or UPC" autocomplete="off">
                            </td>
                            <td class="py-2 pr-2">
                                <input type="number" name="rows[{{ $i }}][qty]" value="{{ old('rows.'.$i.'.qty', 1) }}" min="1" step="1" class="input-w">
                            </td>
                            <td class="py-2">
                                <button type="button" class="qo-remove text-rose-600 text-xs font-semibold">✕</button>
                            </td>
                        </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </div>

        <div class="gc-drop" id="qoDrop">
            <input type="file" id="qoFile" accept=".csv,.txt,.tsv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" class="sr-only">
            <div class="gc-drop__ic" aria-hidden="true">
                <svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 18v-6M9 15l3-3 3 3"/></svg>
            </div>
            <div class="min-w-0 flex-1">
                <div class="font-extrabold text-[15px]">Upload a CSV or Excel file</div>
                <p class="text-[13px] text-black/55 mt-0.5">Drop your file here or <label for="qoFile" class="font-bold text-[#c8102e] cursor-pointer hover:underline">browse</label>. We read the <b>SKU / UPC</b> and <b>Qty</b> columns and fill the list below.</p>
                <p class="text-[12px] mt-1.5" id="qoFileMsg" aria-live="polite"></p>
            </div>
            <a href="#" id="qoSample" class="shrink-0 rounded-xl border border-line bg-white px-3.5 py-2 text-[13px] font-bold text-[#13294b] hover:bg-mist">Sample CSV</a>
        </div>

        <div class="rounded-xl bg-white border border-line p-4">
            <label class="font-extrabold text-sm uppercase tracking-wide block mb-2" for="qoBulk">Or paste list</label>
            <textarea name="bulk" id="qoBulk" rows="5" class="input-w font-mono text-xs" placeholder="10025, 12&#10;20431, 6&#10;028200003843 24">{{ old('bulk') }}</textarea>
            <p class="text-xs text-black/45 mt-2">One product per line. Formats: <strong>SKU, qty</strong> or <strong>SKU qty</strong>.</p>
        </div>

        <div class="flex flex-wrap gap-3">
            <button class="btn-brand">Add to cart</button>
            <a href="{{ route('ecommerce.cart') }}" class="rounded-lg border border-line px-5 py-2.5 text-sm font-semibold hover:bg-mist">View cart</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const body = document.getElementById('qoBody');
    const addBtn = document.getElementById('addRowBtn');
    if (!body || !addBtn) return;
    let idx = body.querySelectorAll('.qo-row').length;

    function bindRemove(row) {
        row.querySelector('.qo-remove')?.addEventListener('click', () => {
            if (body.querySelectorAll('.qo-row').length <= 1) {
                row.querySelectorAll('input').forEach(i => { if (i.type === 'number') i.value = 1; else i.value = ''; });
                return;
            }
            row.remove();
        });
    }
    body.querySelectorAll('.qo-row').forEach(bindRemove);

    addBtn.addEventListener('click', () => {
        const tr = document.createElement('tr');
        tr.className = 'qo-row border-t border-line';
        tr.innerHTML = `
            <td class="py-2 pr-2"><input name="rows[${idx}][sku]" class="input-w" placeholder="SKU" autocomplete="off"></td>
            <td class="py-2 pr-2"><input type="number" name="rows[${idx}][qty]" value="1" min="1" step="1" class="input-w"></td>
            <td class="py-2"><button type="button" class="qo-remove text-rose-600 text-xs font-semibold">✕</button></td>`;
        body.appendChild(tr);
        bindRemove(tr);
        idx++;
    });
})();

// CSV / Excel upload: read SKU + qty columns in the browser and fill the "paste list" box.
(function () {
    const drop = document.getElementById('qoDrop');
    const input = document.getElementById('qoFile');
    const bulk = document.getElementById('qoBulk');
    const msg = document.getElementById('qoFileMsg');
    if (!drop || !input || !bulk) return;
    const MAX_CHARS = 20000;
    const say = (text, ok) => { msg.textContent = text; msg.style.color = ok ? '#15803d' : '#be123c'; msg.style.fontWeight = '700'; };

    function parseCsv(text) {
        const delim = (text.split(/\r?\n/)[0] || '').includes('\t') ? '\t' : (/;/.test(text.split(/\r?\n/)[0] || '') && !/,/.test(text.split(/\r?\n/)[0] || '') ? ';' : ',');
        const rows = []; let row = [], cell = '', q = false;
        for (let i = 0; i < text.length; i++) {
            const c = text[i];
            if (q) {
                if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; }
                else if (c === '"') q = false;
                else cell += c;
            } else if (c === '"') q = true;
            else if (c === delim) { row.push(cell); cell = ''; }
            else if (c === '\n' || c === '\r') {
                if (c === '\r' && text[i + 1] === '\n') i++;
                row.push(cell); rows.push(row); row = []; cell = '';
            } else cell += c;
        }
        if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
        return rows;
    }

    // Find the SKU and quantity columns from a header row, or assume column A = SKU, B = qty.
    function toLines(rows) {
        rows = rows.map((r) => r.map((c) => String(c ?? '').trim())).filter((r) => r.some((c) => c !== ''));
        if (!rows.length) return [];
        const head = rows[0].map((c) => c.toLowerCase().replace(/[^a-z]/g, ''));
        let skuCol = head.findIndex((h) => ['sku', 'itemcode', 'item', 'code', 'upc', 'barcode', 'itemno', 'itemnumber', 'productcode', 'partnumber'].includes(h));
        let qtyCol = head.findIndex((h) => ['qty', 'quantity', 'cases', 'case', 'qtyordered', 'orderqty', 'units'].includes(h));
        let start = 0;
        if (skuCol >= 0) start = 1;
        else {
            skuCol = 0;
            const looksHeader = rows[0].length > 1 && isNaN(parseFloat(rows[0][1])) && rows[0][1] !== '';
            if (looksHeader) start = 1;
        }
        if (qtyCol < 0) qtyCol = skuCol === 0 ? 1 : 0;
        const out = [];
        for (let i = start; i < rows.length; i++) {
            const sku = (rows[i][skuCol] || '').replace(/\s+/g, '');
            if (!sku) continue;
            const qty = Math.max(1, Math.round(parseFloat(rows[i][qtyCol]) || 1));
            out.push(sku + ', ' + qty);
        }
        return out;
    }

    function loadXlsxLib() {
        if (window.XLSX) return Promise.resolve(window.XLSX);
        return new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
            s.onload = () => (window.XLSX ? resolve(window.XLSX) : reject());
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    async function handle(file) {
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) { say('That file is larger than 5 MB. Please upload a smaller file.'); return; }
        say('Reading ' + file.name + '…', true);
        try {
            let rows;
            if (/\.(xlsx|xls)$/i.test(file.name)) {
                const XLSX = await loadXlsxLib();
                const wb = XLSX.read(await file.arrayBuffer(), { type: 'array' });
                rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], { header: 1, raw: false, defval: '' });
            } else {
                rows = parseCsv(await file.text());
            }
            const lines = toLines(rows);
            if (!lines.length) { say('No SKUs found in ' + file.name + '. Put SKU in the first column and quantity in the second.'); return; }
            const existing = bulk.value.trim();
            const next = (existing ? existing + '\n' : '') + lines.join('\n');
            if (next.length > MAX_CHARS) { say('This file has too many lines for one order. Split it into smaller files (about 1,000 lines each).'); return; }
            bulk.value = next;
            bulk.dispatchEvent(new Event('input'));
            say('Loaded ' + lines.length + ' ' + (lines.length === 1 ? 'line' : 'lines') + ' from ' + file.name + '. Check the list below, then press Add to cart.', true);
            bulk.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (e) {
            say('Could not read ' + file.name + '. Save it as CSV and try again.');
        } finally {
            input.value = '';
        }
    }

    input.addEventListener('change', () => handle(input.files[0]));
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('is-over'); }));
    drop.addEventListener('drop', (e) => handle(e.dataTransfer?.files?.[0]));
    document.getElementById('qoSample')?.addEventListener('click', (e) => {
        e.preventDefault();
        const blob = new Blob(['SKU,Qty\r\n10025,12\r\n20431,6\r\n028200003843,24\r\n'], { type: 'text/csv' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'quick-order-sample.csv';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    });
})();
</script>
@endpush

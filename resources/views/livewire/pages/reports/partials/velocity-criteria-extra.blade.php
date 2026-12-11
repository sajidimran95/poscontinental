{{-- Extra criteria for the Item Velocity Report (included by report-criteria via $rcExtraView) --}}
{{-- Multiple categories (none ticked = all categories) --}}
<div class="sbr-criteria-extra" x-data="{ q: '' }">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem">
        <span class="sbr-field-label">Categories
            <span style="font-weight:400; color:#64748b">
                ({{ count($categoryIds) ? count($categoryIds).' selected' : 'All' }})
            </span>
        </span>
        <span style="display:flex; gap:0.3rem">
            <button type="button" class="ivr-mini-btn"
                wire:click="$set('categoryIds', {{ json_encode(($categories ?? collect())->pluck('id')->map(fn ($v) => (string) $v)->values()) }})">Select all</button>
            <button type="button" class="ivr-mini-btn" wire:click="$set('categoryIds', [])">Clear</button>
        </span>
    </div>
    <input type="search" x-model="q" placeholder="Search categories…" class="sbr-select" style="margin:0.3rem 0" />
    <div class="ivr-cat-list">
        @forelse (($categories ?? collect()) as $cat)
            <label class="ivr-cat-item" x-show="q === '' || @js(mb_strtolower($cat->name)).includes(q.toLowerCase())">
                <input type="checkbox" value="{{ $cat->id }}" wire:model="categoryIds" />
                <span>{{ $cat->name }}</span>
            </label>
        @empty
            <div style="color:#64748b; font-size:12px">No categories.</div>
        @endforelse
    </div>
</div>

<div class="sbr-criteria-extra">
    <span class="sbr-field-label">Quick range</span>
    <div class="ivr-presets" style="margin-left:0">
        <button type="button" wire:click="presetRange('7')">Last 7 days</button>
        <button type="button" wire:click="presetRange('30')">Last 30 days</button>
        <button type="button" wire:click="presetRange('90')">Last 90 days</button>
        <button type="button" wire:click="presetRange('mtd')">Month to date</button>
        <button type="button" wire:click="presetRange('ytd')">Year to date</button>
        <button type="button" wire:click="presetRange('365')">Last 12 months</button>
    </div>
</div>

<div class="sbr-criteria-extra">
    <div class="ivr-grid2">
        <div>
            <label class="sbr-field-label" for="rc-basis">Rank velocity by</label>
            <select id="rc-basis" wire:model="basis" class="sbr-select">
                <option value="qty">Quantity sold</option>
                <option value="sales">Sales $</option>
            </select>
        </div>
        <div>
            <label class="sbr-field-label" for="rc-sort">Sort by</label>
            <select id="rc-sort" wire:model="sortBy" class="sbr-select">
                <option value="rank">Rank (fastest first)</option>
                <option value="qty">Qty sold</option>
                <option value="sales">Sales $</option>
                <option value="orders">Orders</option>
                <option value="supply">Days of supply (lowest first)</option>
                <option value="code">Item code</option>
            </select>
        </div>
        <div>
            <label class="sbr-field-label" for="rc-class">Velocity class</label>
            <select id="rc-class" wire:model="velocityClass" class="sbr-select">
                <option value="">All</option>
                <option value="A">A — Fast</option>
                <option value="B">B — Medium</option>
                <option value="C">C — Slow</option>
                <option value="N">No Sale</option>
            </select>
        </div>
    </div>
    <label class="ivr-check">
        <input type="checkbox" wire:model="includeNoSales" />
        Include active items with no sales (dead stock)
    </label>
</div>

@extends('ecom-admin.layouts.app')

@section('title', 'Store settings')

@section('content')
    @php
        $v = fn (string $key, string $col) => old($key, $company->{$col});
        $err = fn (string $key) => $errors->first($key);
        $enabled = old('_sent') ? (bool) old('ecommerce_enabled') : (bool) $company->ecommerce_enabled;
        $mode = old('nav_mode', $navCustom ? 'custom' : 'auto');
        $navIds = old('nav', $navIds);
    @endphp

    <form method="POST" action="{{ route('ecom.admin.settings.save') }}" class="ea-grid-side" id="eaSettings" novalidate>
        @csrf
        <input type="hidden" name="_sent" value="1">

        <div class="ea-stack">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Store details</h3></header>
                <div class="ea-fgrid">
                    <label class="ea-field"><span>Store name</span>
                        <input type="text" name="store_name" value="{{ $v('store_name', 'ecommerce_store_name') }}" maxlength="120" class="ea-input" placeholder="{{ $company->name }}">
                    </label>
                    <label class="ea-field"><span>Tagline</span>
                        <input type="text" name="tagline" value="{{ $v('tagline', 'ecommerce_tagline') }}" maxlength="160" class="ea-input" placeholder="Short line under the name">
                    </label>
                    <label class="ea-field"><span>Phone</span>
                        <input type="text" name="phone" value="{{ $v('phone', 'ecommerce_phone') }}" maxlength="40" class="ea-input" inputmode="tel">
                    </label>
                    <label class="ea-field"><span>Email</span>
                        <input type="email" name="email" value="{{ $v('email', 'ecommerce_email') }}" maxlength="191" class="ea-input @if ($err('email')) is-bad @endif">
                        @if ($err('email'))<em class="ea-ferr">{{ $err('email') }}</em>@endif
                    </label>
                    <label class="ea-field ea-span-2"><span>Opening hours</span>
                        <input type="text" name="hours" value="{{ $v('hours', 'ecommerce_hours') }}" maxlength="160" class="ea-input" placeholder="e.g. Mon–Sat 9 AM – 6 PM">
                    </label>
                </div>
            </section>

            <section class="ea-card ea-reveal" style="--d:.05s">
                <header class="ea-card-head"><h3>Header menu categories</h3></header>
                <p class="ea-muted ea-small">Up to {{ $limit }} categories show in the store's top menu.</p>
                <div class="ea-seg ea-seg-radio ea-mt">
                    <label><input type="radio" name="nav_mode" value="auto" @checked($mode === 'auto')><span>Automatic (most products)</span></label>
                    <label><input type="radio" name="nav_mode" value="custom" @checked($mode === 'custom')><span>Choose myself</span></label>
                </div>
                <ol class="ea-navpick" id="eaNavPick">
                    @for ($i = 0; $i < $limit; $i++)
                        <li>
                            <span class="ea-navpick-n">{{ $i + 1 }}</span>
                            <select name="nav[]" class="ea-input ea-select" aria-label="Menu position {{ $i + 1 }}" @disabled($mode !== 'custom')>
                                <option value="">— Empty —</option>
                                @foreach ($storeCategories as $c)
                                    <option value="{{ $c->id }}" @selected((int) ($navIds[$i] ?? 0) === (int) $c->id)>{{ $c->name }} ({{ $c->products_count }})</option>
                                @endforeach
                            </select>
                        </li>
                    @endfor
                </ol>
            </section>
        </div>

        <div class="ea-stack ea-sticky">
            <section class="ea-card ea-reveal">
                <header class="ea-card-head"><h3>Online store</h3></header>
                <label class="ea-switch"><input type="checkbox" name="ecommerce_enabled" value="1" @checked($enabled)><span class="ea-switch-ui"></span><span><b>Store is open</b><small>Off takes the online store offline</small></span></label>
                <dl class="ea-dl ea-mt">
                    <dt>Products on store</dt><dd>{{ number_format($sellableCount) }}</dd>
                    <dt>Categories</dt><dd>{{ $storeCategories->count() }}</dd>
                </dl>
                @if (Route::has('ecommerce.home'))
                    <a href="{{ route('ecommerce.home') }}" target="_blank" rel="noopener" class="ea-btn ea-btn-ghost ea-btn-block ea-mt">@include('ecom-admin.partials.icon', ['name' => 'store']) Open store</a>
                @endif
            </section>
            <div class="ea-savebar">
                <button type="submit" class="ea-btn ea-btn-dark ea-btn-block">@include('ecom-admin.partials.icon', ['name' => 'check']) Save settings</button>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('eaSettings');
    form.querySelectorAll('input[name=nav_mode]').forEach(function (r) {
        r.addEventListener('change', function () {
            var custom = form.querySelector('input[name=nav_mode]:checked').value === 'custom';
            form.querySelectorAll('#eaNavPick select').forEach(function (s) { s.disabled = !custom; });
        });
    });
})();
</script>
@endpush

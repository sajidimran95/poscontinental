<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Support\Store\StoreContext;
use App\Sync\SyncNode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app'), Title('Customer Groups')] class extends Component
{
    public string $q = '';

    /** list | create | edit | view */
    public string $mode = 'list';

    /** Group being viewed or edited. */
    public ?int $groupId = null;

    public string $name = '';

    public string $login_id = '';

    public string $password = '';

    public bool $is_active = true;

    public string $notes = '';

    public string $storeSearch = '';

    public string $statusMessage = '';

    private function companyId(): int
    {
        return (int) auth()->user()->company_id;
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(auth()->user()?->canAccessFeature('sales.customers', $action), 403);
    }

    private function findGroup(int $id): CustomerGroup
    {
        return CustomerGroup::query()->where('company_id', $this->companyId())->findOrFail($id);
    }

    public function create(): void
    {
        $this->authorizeAction('edit');
        $this->resetForm();
        $this->statusMessage = '';
        $this->mode = 'create';
    }

    public function openGroup(int $id): void
    {
        $group = $this->findGroup($id);
        $this->resetForm();
        $this->statusMessage = '';
        $this->groupId = (int) $group->id;
        $this->mode = 'view';
    }

    public function edit(int $id): void
    {
        $this->authorizeAction('edit');
        $group = $this->findGroup($id);
        $this->resetForm();
        $this->statusMessage = '';
        $this->groupId = (int) $group->id;
        $this->name = (string) $group->name;
        $this->login_id = (string) $group->login_id;
        $this->is_active = (bool) $group->is_active;
        $this->notes = (string) $group->notes;
        $this->mode = 'edit';
    }

    /** Cancel on the form: back to the group's view (edit) or to the list (create). */
    public function cancel(): void
    {
        if ($this->mode === 'edit' && $this->groupId) {
            $this->openGroup($this->groupId);

            return;
        }

        $this->closeGroup();
    }

    public function closeGroup(): void
    {
        $this->resetForm();
        $this->mode = 'list';
    }

    public function save(): void
    {
        $this->authorizeAction('edit');
        abort_unless(in_array($this->mode, ['create', 'edit'], true), 404);
        $companyId = $this->companyId();
        $isNew = $this->mode === 'create';
        $editingId = $isNew ? null : $this->groupId;
        $this->statusMessage = '';
        $this->name = trim($this->name);
        $this->login_id = CustomerGroup::normalizeLoginId($this->login_id);
        $this->notes = trim($this->notes);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'login_id' => [
                'required', 'string', 'max:120', 'regex:/^\S+$/',
                Rule::unique('customer_groups', 'login_id')->where('company_id', $companyId)->ignore($editingId),
            ],
            'password' => [$isNew ? 'required' : 'nullable', 'string', 'min:6', 'max:72'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Group name is required.',
            'login_id.required' => 'Login ID is required.',
            'login_id.regex' => 'Login ID cannot contain spaces.',
            'login_id.unique' => 'Another group already uses this login ID.',
            'password.required' => 'Set a password for the group login.',
            'password.min' => 'Password must be at least 6 characters.',
        ]);

        $attrs = [
            'company_id' => $companyId,
            'name' => $this->name,
            'login_id' => $this->login_id,
            'is_active' => $this->is_active,
            'notes' => $this->notes !== '' ? $this->notes : null,
        ];
        if ($this->password !== '') {
            $attrs['password'] = Hash::make($this->password);
        }

        if ($isNew) {
            $group = CustomerGroup::query()->create($attrs);
        } else {
            $group = $this->findGroup((int) $editingId);
            $group->update($attrs);
        }

        // After saving, show the group with its stores.
        $this->openGroup((int) $group->id);
        $this->statusMessage = $isNew
            ? 'Group “'.$group->name.'” created. Now search and add its stores below.'
            : 'Group “'.$group->name.'” saved.';
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeAction('edit');
        $group = $this->findGroup($id);
        $group->update(['is_active' => ! $group->is_active]);
        $this->statusMessage = '“'.$group->name.'” online login is now '.($group->is_active ? 'on' : 'off').'.';
    }

    public function delete(int $id): void
    {
        $this->authorizeAction('delete');
        $group = $this->findGroup($id);

        DB::transaction(function () use ($group) {
            // Untag the stores explicitly (not through the foreign key) so desktop PCs get the change too.
            Customer::query()
                ->where('company_id', $group->company_id)
                ->where('customer_group_id', $group->id)
                ->update(['customer_group_id' => null]);
            $group->delete();
        });

        if ($this->groupId === $id) {
            $this->closeGroup();
        }
        $this->statusMessage = 'Group “'.$group->name.'” deleted. Its stores stay as normal customers.';
    }

    public function addStore(int $customerId): void
    {
        $this->authorizeAction('edit');
        abort_unless($this->mode === 'view' && $this->groupId, 404);
        $group = $this->findGroup($this->groupId);
        $customer = Customer::query()->where('company_id', $this->companyId())->findOrFail($customerId);
        if ($customer->isWalkIn() || $customer->is_inactive) {
            $this->statusMessage = 'The walk-in customer and inactive customers cannot be added to a group.';

            return;
        }

        $movedFrom = $customer->customer_group_id && (int) $customer->customer_group_id !== (int) $group->id
            ? CustomerGroup::query()->whereKey($customer->customer_group_id)->value('name')
            : null;

        $customer->update(['customer_group_id' => $group->id]);
        $this->statusMessage = $customer->displayName().' added to “'.$group->name.'”'
            .($movedFrom ? ' (moved from “'.$movedFrom.'”)' : '').'.';
    }

    public function removeStore(int $customerId): void
    {
        $this->authorizeAction('edit');
        abort_unless($this->mode === 'view' && $this->groupId, 404);
        $customer = Customer::query()
            ->where('company_id', $this->companyId())
            ->where('customer_group_id', $this->groupId)
            ->findOrFail($customerId);

        $customer->update(['customer_group_id' => null]);
        $this->statusMessage = $customer->displayName().' removed from the group.';
    }

    public function closeDesk(): mixed
    {
        return $this->redirect(route('home'), navigate: true);
    }

    private function resetForm(): void
    {
        $this->reset(['groupId', 'name', 'login_id', 'password', 'is_active', 'notes', 'storeSearch']);
        $this->resetValidation();
    }

    public function with(): array
    {
        $companyId = $this->companyId();
        $user = auth()->user();
        $term = trim($this->q);

        $groups = $this->mode !== 'list' ? collect() : CustomerGroup::query()
            ->where('company_id', $companyId)
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.$term.'%';
                $query->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)
                        ->orWhere('login_id', 'like', $like)
                        ->orWhereHas('customers', function ($c) use ($like) {
                            $c->where(fn ($cw) => $cw->where('customer_id', 'like', $like)->orWhere('company_name', 'like', $like));
                        });
                });
            })
            ->withCount([
                'customers as stores_count',
                'customers as active_stores_count' => fn ($c) => $c->where('is_inactive', false),
            ])
            ->orderBy('name')
            ->get();

        $viewGroup = null;
        $groupStores = collect();
        $storeResults = collect();
        if ($this->mode === 'view' && $this->groupId) {
            $viewGroup = CustomerGroup::query()->where('company_id', $companyId)->find($this->groupId);
            if ($viewGroup) {
                $groupStores = Customer::orderForNameSearch(
                    Customer::query()
                        ->where('company_id', $companyId)
                        ->where('customer_group_id', $viewGroup->id)
                )->get(['id', 'customer_id', 'company_name', 'contact', 'city', 'state', 'telephone', 'mobile', 'is_inactive']);

                $storeTerm = trim($this->storeSearch);
                if (mb_strlen($storeTerm) >= 2) {
                    $like = '%'.$storeTerm.'%';
                    $storeResults = Customer::orderForNameSearch(
                        Customer::query()
                            ->where('company_id', $companyId)
                            ->where('is_inactive', false)
                            ->whereRaw('UPPER(customer_id) <> ?', [Customer::WALK_IN_CODE])
                            ->where(fn ($q) => $q->whereNull('customer_group_id')->orWhere('customer_group_id', '<>', $viewGroup->id))
                            ->where(function ($q) use ($like) {
                                $q->where('customer_id', 'like', $like)
                                    ->orWhere('company_name', 'like', $like)
                                    ->orWhere('contact', 'like', $like)
                                    ->orWhere('telephone', 'like', $like)
                                    ->orWhere('mobile', 'like', $like)
                                    ->orWhere('city', 'like', $like);
                            })
                            ->with('customerGroup:id,name'),
                        $storeTerm
                    )->limit(15)->get(['id', 'customer_id', 'company_name', 'contact', 'city', 'state', 'customer_group_id']);
                }
            }
        }

        return [
            'groups' => $groups,
            'viewGroup' => $viewGroup,
            'groupStores' => $groupStores,
            'storeResults' => $storeResults,
            'canEdit' => (bool) $user?->canAccessFeature('sales.customers', 'edit'),
            'canDelete' => (bool) $user?->canAccessFeature('sales.customers', 'delete'),
            'storeLoginUrl' => $this->storeLoginUrl(),
        ];
    }

    /** Online store sign-in page for the owner. A desktop PC shows the online server's address, not its own. */
    private function storeLoginUrl(): ?string
    {
        if (! StoreContext::enabled()) {
            return null;
        }

        if (SyncNode::isClient()) {
            $server = rtrim((string) (SyncNode::settings()['server_url'] ?? ''), '/');

            return $server !== '' ? $server.route('ecommerce.login', absolute: false) : null;
        }

        return route('ecommerce.login');
    }
}; ?>


<div class="stamp-inv-page">
    <x-action-bar title="Customer Groups">
        <x-slot:menu>
            @if ($canEdit)
                <x-action-item label="Create Group" kbd="Ctrl+N" wire:click="create" />
            @endif
            @if ($mode !== 'list')
                <x-action-item label="Back to Group List" sep wire:click="closeGroup" />
            @endif
            <x-action-item label="Close" kbd="Ctrl+Q" sep wire:click="closeDesk" />
        </x-slot:menu>
    </x-action-bar>

    <style>
        .cg-wrap { width: 100%; max-width: 72rem; display: flex; flex-direction: column; gap: .9rem; }
        .cg-card { background: #fff; border: 1px solid #dbe3ef; border-radius: .7rem; box-shadow: 0 1px 2px rgb(15 23 42 / .05), 0 6px 16px rgb(15 23 42 / .04); }
        .cg-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .65rem 1rem; padding: .9rem 1.15rem; border-bottom: 1px solid #eef2f7; }
        .cg-card-body { padding: 1rem 1.15rem; }
        .cg-card-foot { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .8rem 1.15rem; border-top: 1px solid #eef2f7; background: #f8fafc; border-radius: 0 0 .7rem .7rem; }
        .cg-headline { display: flex; align-items: center; gap: .8rem; min-width: 0; }
        .cg-avatar { flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; width: 2.6rem; height: 2.6rem; border-radius: .65rem; background: linear-gradient(135deg, #2b5797, #4677c4); color: #fff; font-weight: 800; font-size: 1.05rem; }
        .cg-avatar-sm { width: 2rem; height: 2rem; border-radius: .5rem; font-size: .85rem; }
        .cg-title { margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-size: .98rem; font-weight: 700; line-height: 1.3; color: #0f172a; }
        .cg-title-lg { font-size: 1.2rem; }
        .cg-sub { margin: .2rem 0 0; font-size: .8rem; line-height: 1.45; color: #64748b; }
        .cg-head-actions { display: flex; flex-wrap: wrap; gap: .45rem; }
        .cg-count { display: inline-flex; align-items: center; justify-content: center; min-width: 1.6rem; height: 1.45rem; padding: 0 .45rem; border-radius: 999px; background: #e0ecff; color: #1e40af; font-size: 12px; font-weight: 700; }
        .cg-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: 1rem 1.5rem; margin: 0; }
        .cg-meta dt { margin: 0 0 .25rem; font-size: .68rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #64748b; }
        .cg-meta dd { margin: 0; font-size: .92rem; color: #0f172a; word-break: break-word; }
        .cg-strip { padding: .65rem 1.15rem; border-top: 1px solid #eef2f7; background: #f8fafc; border-radius: 0 0 .7rem .7rem; font-size: 12.5px; color: #475569; }
        .cg-strip a { color: #1e40af; font-weight: 600; word-break: break-all; }
        .cg-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; }
        .cg-search { position: relative; }
        .cg-search-icon { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none; }
        .cg-search .desk-input { width: 100%; height: 2.6rem; padding-left: 2.4rem; font-size: 14px; border-radius: .55rem; }
        .cg-results { margin-top: .7rem; border: 1px solid #e2e8f0; border-radius: .6rem; max-height: 22rem; overflow-y: auto; background: #fff; }
        .cg-result { display: flex; align-items: center; gap: .85rem; width: 100%; padding: .6rem .85rem; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; text-align: left; cursor: pointer; }
        .cg-result:last-child { border-bottom: 0; }
        .cg-result:hover, .cg-result:focus-visible { background: #f5f9ff; outline: none; }
        .cg-result-id { flex: 0 0 auto; min-width: 4.5rem; font-size: 12px; color: #64748b; }
        .cg-result-main { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: .1rem; }
        .cg-result-main strong { font-size: 13.5px; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cg-result-main small { font-size: 12px; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cg-add { flex: 0 0 auto; display: inline-flex; align-items: center; height: 1.85rem; padding: 0 .75rem; border: 1px solid #c7d7f0; border-radius: 6px; background: #eef4ff; color: #1e40af; font-size: 12px; font-weight: 700; white-space: nowrap; }
        .cg-result:hover .cg-add, .cg-result:focus-visible .cg-add { background: #2b5797; border-color: #1a3f6d; color: #fff; }
        .cg-pill-warn { background: #fef3c7; color: #92400e; white-space: nowrap; }
        .cg-note { margin: .65rem 0 0; font-size: 12.5px; color: #64748b; }
        .cg-empty { padding: 2rem 1rem; text-align: center; font-size: 13px; line-height: 1.5; color: #64748b; }
        .cg-empty strong { display: block; margin-bottom: .2rem; font-size: 14px; color: #0f172a; }
        .cg-table-wrap { overflow: auto; border-radius: 0 0 .7rem .7rem; }
        .cg-table-wrap table { width: 100%; border-collapse: collapse; }
        .cg-table-wrap td { vertical-align: middle; }
        .cg-table-wrap tbody tr:last-child td { border-bottom: 0; }
        .cg-actions { display: flex; gap: .35rem; justify-content: flex-end; }
        .cg-name-cell { display: flex; align-items: center; gap: .6rem; }
        .cg-link { padding: 0; border: 0; background: none; font: inherit; font-weight: 700; color: #1e40af; text-align: left; text-decoration: none; cursor: pointer; }
        .cg-link:hover { text-decoration: underline; }
        .cg-muted { font-size: 12px; color: #64748b; }
        .desk-btn.cg-danger { color: #b91c1c; border-color: #fecaca; }
        .desk-btn.cg-danger:hover { background: #fef2f2; border-color: #f87171; color: #991b1b; }
        .cg-back { align-self: flex-start; }
        .cg-info { margin: 0; padding: .8rem 1rem; border: 1px solid #dbe3ef; border-left: 3px solid #2b5797; border-radius: .55rem; background: #f8fbff; font-size: 12.5px; line-height: 1.6; color: #475569; }
        .cg-info a { color: #1e40af; font-weight: 600; word-break: break-all; }
        .cg-form { max-width: 52rem; }
        .cg-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .95rem 1.1rem; }
        .cg-fields .desk-input { height: 2.4rem; font-size: 13.5px; }
        .cg-span-2 { grid-column: 1 / -1; }
        .stamp-inv-field small.cg-err { color: #b91c1c; font-weight: 600; }
        .desk-input.cg-input-err { border-color: #f87171; }
        .cg-check { display: flex; align-items: flex-start; gap: .65rem; justify-self: start; padding: .7rem .9rem; border: 1px solid #e2e8f0; border-radius: .55rem; background: #f8fafc; cursor: pointer; }
        .cg-check input { margin-top: .1rem; width: 1.05rem; height: 1.05rem; border-radius: .25rem; color: #2b5797; }
        .cg-check strong { display: block; font-size: 13px; color: #0f172a; }
        .cg-check small { display: block; font-size: 12px; color: #64748b; }
        @media (max-width: 640px) {
            .cg-fields { grid-template-columns: 1fr; }
        }
    </style>

    <div class="stamp-inv-body">
        <div class="cg-wrap">

            @if ($statusMessage !== '')
                <div class="stamp-inv-flash stamp-inv-flash-ok" role="status" style="margin:0;">{{ $statusMessage }}</div>
            @endif

            {{-- ===================== LIST ===================== --}}
            @if ($mode === 'list')
                <div class="cg-card">
                    <div class="cg-card-head">
                        <div>
                            <h3 class="cg-title cg-title-lg">Customer Groups <span class="cg-count">{{ $groups->count() }}</span></h3>
                            <p class="cg-sub">One login for an owner who has several stores.</p>
                        </div>
                        @if ($canEdit)
                            <button type="button" class="desk-btn desk-btn-primary" wire:click="create">+ Create Group</button>
                        @endif
                    </div>

                    <div class="cg-card-body">
                        <div class="cg-search" style="max-width:28rem;">
                            <svg class="cg-search-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="7" cy="7" r="4.75" /><path d="M10.6 10.6 14 14" /></svg>
                            <input type="search" class="desk-input" wire:model.live.debounce.250ms="q" placeholder="Search group, login ID or store…" aria-label="Search groups" />
                        </div>
                    </div>

                    @if ($groups->isEmpty())
                        <div class="cg-empty" style="border-top:1px solid #eef2f7;">
                            @if ($q !== '')
                                <strong>No groups match your search.</strong>
                                Try another name, login ID or store.
                            @else
                                <strong>No customer groups yet.</strong>
                                {{ $canEdit ? 'Click “+ Create Group” to make the first one.' : 'Ask an admin to create one.' }}
                            @endif
                        </div>
                    @else
                        <div class="cg-table-wrap chief-grid" style="border-top:1px solid #eef2f7;">
                            <table class="desk-table">
                                <thead>
                                    <tr>
                                        <th>Group</th>
                                        <th>Login ID</th>
                                        <th>Stores</th>
                                        <th>Last online login</th>
                                        <th>Online login</th>
                                        <th style="text-align:right;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($groups as $g)
                                        <tr wire:key="grp-{{ $g->id }}" @style(['opacity:.6' => ! $g->is_active])>
                                            <td>
                                                <div class="cg-name-cell">
                                                    <span class="cg-avatar cg-avatar-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr($g->name, 0, 1)) }}</span>
                                                    <div>
                                                        <button type="button" class="cg-link" wire:click="openGroup({{ $g->id }})">{{ $g->name }}</button>
                                                        @if ($g->notes)
                                                            <div class="cg-muted">{{ \Illuminate\Support\Str::limit($g->notes, 60) }}</div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="cg-mono">{{ $g->login_id }}</td>
                                            <td>
                                                <span class="cg-count">{{ $g->active_stores_count }}</span>
                                                @if ($g->stores_count > $g->active_stores_count)
                                                    <span class="cg-muted">+{{ $g->stores_count - $g->active_stores_count }} inactive</span>
                                                @endif
                                            </td>
                                            <td>{{ $g->last_login_at ? user_time($g->last_login_at, 'n/j/Y g:i A') : '—' }}</td>
                                            <td>
                                                <span @class(['desk-pill', 'desk-pill-invoiced' => $g->is_active, 'desk-pill-muted' => ! $g->is_active])>{{ $g->is_active ? 'On' : 'Off' }}</span>
                                            </td>
                                            <td>
                                                <div class="cg-actions">
                                                    <button type="button" class="desk-btn desk-btn-sm desk-btn-primary" wire:click="openGroup({{ $g->id }})">View</button>
                                                    @if ($canEdit)
                                                        <button type="button" class="desk-btn desk-btn-sm" wire:click="edit({{ $g->id }})">Edit</button>
                                                        <button type="button" class="desk-btn desk-btn-sm" wire:click="toggleActive({{ $g->id }})">{{ $g->is_active ? 'Turn login off' : 'Turn login on' }}</button>
                                                    @endif
                                                    @if ($canDelete)
                                                        <button type="button" class="desk-btn desk-btn-sm cg-danger" wire:click="delete({{ $g->id }})" wire:confirm="Delete this group? Its stores stay as normal customers.">Delete</button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <p class="cg-info">
                    <strong>How it works:</strong> open a group with <strong>View</strong> and add the owner’s stores (customers).
                    The owner signs in to the online store once with the group’s <strong>Login ID</strong> and password, then picks a store under <strong>Ordering for</strong>. Each order goes to the store picked.
                    In a Sales Order, choose the <strong>Customer Group</strong> to list its stores.
                    @if ($storeLoginUrl)
                        <br>Owner sign-in page: <a href="{{ $storeLoginUrl }}" target="_blank" rel="noopener">{{ $storeLoginUrl }}</a>
                    @endif
                </p>
            @endif

            {{-- ===================== CREATE / EDIT ===================== --}}
            @if (in_array($mode, ['create', 'edit'], true))
                <button type="button" class="desk-btn cg-back" wire:click="cancel">← {{ $mode === 'edit' ? 'Back to group' : 'Back to list' }}</button>

                <form wire:submit.prevent="save" class="cg-card cg-form" autocomplete="off">
                    <div class="cg-card-head">
                        <div>
                            <h3 class="cg-title cg-title-lg">{{ $mode === 'edit' ? 'Edit group' : 'Create group' }}</h3>
                            <p class="cg-sub">The owner signs in to the online store with this Login ID and password.</p>
                        </div>
                    </div>

                    <div class="cg-card-body">
                        <div class="cg-fields">
                            <label class="stamp-inv-field">
                                <span>Group name *</span>
                                <input type="text" wire:model="name" @class(['desk-input', 'cg-input-err' => $errors->has('name')]) maxlength="120" placeholder="e.g. Ahmad Stores" />
                                @error('name')
                                    <small class="cg-err">{{ $message }}</small>
                                @enderror
                            </label>
                            <label class="stamp-inv-field">
                                <span>Login ID *</span>
                                <input type="text" wire:model="login_id" @class(['desk-input', 'cg-input-err' => $errors->has('login_id')]) maxlength="120" placeholder="e.g. ahmad or owner@email.com" autocapitalize="none" autocomplete="off" spellcheck="false" />
                                @if ($errors->has('login_id'))
                                    <small class="cg-err">{{ $errors->first('login_id') }}</small>
                                @else
                                    <small>No spaces. The owner types this to sign in.</small>
                                @endif
                            </label>
                            <label class="stamp-inv-field">
                                <span>{{ $mode === 'edit' ? 'New password' : 'Password *' }}</span>
                                <input type="password" wire:model="password" @class(['desk-input', 'cg-input-err' => $errors->has('password')]) maxlength="72" autocomplete="new-password" placeholder="{{ $mode === 'edit' ? 'Leave blank to keep current' : 'At least 6 characters' }}" />
                                @if ($errors->has('password'))
                                    <small class="cg-err">{{ $errors->first('password') }}</small>
                                @else
                                    <small>{{ $mode === 'edit' ? 'Leave blank to keep the current password.' : 'At least 6 characters.' }}</small>
                                @endif
                            </label>
                            <label class="stamp-inv-field">
                                <span>Notes</span>
                                <input type="text" wire:model="notes" @class(['desk-input', 'cg-input-err' => $errors->has('notes')]) maxlength="500" placeholder="Owner name, phone…" />
                                @error('notes')
                                    <small class="cg-err">{{ $message }}</small>
                                @enderror
                            </label>
                            <label class="cg-check cg-span-2">
                                <input type="checkbox" wire:model="is_active" />
                                <span>
                                    <strong>Online login on</strong>
                                    <small>When off, the owner cannot sign in with this group login.</small>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="cg-card-foot">
                        <button type="submit" class="desk-btn desk-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $mode === 'edit' ? 'Save changes' : 'Create group' }}</button>
                        <button type="button" class="desk-btn" wire:click="cancel">Cancel</button>
                    </div>
                </form>
            @endif

            {{-- ===================== VIEW (group + its stores) ===================== --}}
            @if ($mode === 'view' && $viewGroup)
                @php
                    $activeStores = $groupStores->where('is_inactive', false)->count();
                    $inactiveStores = $groupStores->count() - $activeStores;
                @endphp

                <button type="button" class="desk-btn cg-back" wire:click="closeGroup">← Back to list</button>

                <div class="cg-card">
                    <div class="cg-card-head">
                        <div class="cg-headline">
                            <span class="cg-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($viewGroup->name, 0, 1)) }}</span>
                            <div style="min-width:0;">
                                <h3 class="cg-title cg-title-lg">
                                    {{ $viewGroup->name }}
                                    <span @class(['desk-pill', 'desk-pill-invoiced' => $viewGroup->is_active, 'desk-pill-muted' => ! $viewGroup->is_active])>Online login {{ $viewGroup->is_active ? 'on' : 'off' }}</span>
                                </h3>
                                <p class="cg-sub">Customer group · {{ $groupStores->count() }} {{ $groupStores->count() === 1 ? 'store' : 'stores' }}</p>
                            </div>
                        </div>
                        @if ($canEdit)
                            <div class="cg-head-actions">
                                <button type="button" class="desk-btn" wire:click="toggleActive({{ $viewGroup->id }})">{{ $viewGroup->is_active ? 'Turn login off' : 'Turn login on' }}</button>
                                <button type="button" class="desk-btn desk-btn-primary" wire:click="edit({{ $viewGroup->id }})">Edit group</button>
                            </div>
                        @endif
                    </div>
                    <div class="cg-card-body">
                        <dl class="cg-meta">
                            <div>
                                <dt>Login ID</dt>
                                <dd class="cg-mono">{{ $viewGroup->login_id }}</dd>
                            </div>
                            <div>
                                <dt>Stores</dt>
                                <dd>{{ $activeStores }} active{{ $inactiveStores > 0 ? ' · '.$inactiveStores.' inactive' : '' }}</dd>
                            </div>
                            <div>
                                <dt>Last online login</dt>
                                <dd>{{ $viewGroup->last_login_at ? user_time($viewGroup->last_login_at, 'n/j/Y g:i A') : 'Not yet' }}</dd>
                            </div>
                            @if ($viewGroup->notes)
                                <div>
                                    <dt>Notes</dt>
                                    <dd>{{ $viewGroup->notes }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                    @if ($storeLoginUrl)
                        <div class="cg-strip">
                            Owner signs in at <a href="{{ $storeLoginUrl }}" target="_blank" rel="noopener">{{ $storeLoginUrl }}</a> with this Login ID and the group password.
                        </div>
                    @endif
                </div>

                @if ($canEdit)
                    <div class="cg-card">
                        <div class="cg-card-head">
                            <div>
                                <h3 class="cg-title">Add stores</h3>
                                <p class="cg-sub">Search a customer and click it to add it to this group. A store can be in one group only.</p>
                            </div>
                        </div>
                        <div class="cg-card-body">
                            <div class="cg-search">
                                <svg class="cg-search-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="7" cy="7" r="4.75" /><path d="M10.6 10.6 14 14" /></svg>
                                <input type="search" wire:model.live.debounce.300ms="storeSearch" class="desk-input" placeholder="Customer ID, store name, contact, phone or city…" aria-label="Search customers to add" />
                            </div>

                            @if ($storeResults->count())
                                <div class="cg-results">
                                    @foreach ($storeResults as $r)
                                        @php
                                            $resultSub = collect([
                                                $r->company_name ? $r->contact : null,
                                                collect([$r->city, $r->state])->filter()->implode(', '),
                                            ])->filter()->implode(' · ');
                                        @endphp
                                        <button type="button" class="cg-result" wire:key="grp-add-{{ $r->id }}" wire:click="addStore({{ $r->id }})">
                                            <span class="cg-result-id cg-mono">{{ $r->customer_id }}</span>
                                            <span class="cg-result-main">
                                                <strong>{{ $r->company_name ?: ($r->contact ?: '—') }}</strong>
                                                @if ($resultSub !== '')
                                                    <small>{{ $resultSub }}</small>
                                                @endif
                                            </span>
                                            @if ($r->customerGroup)
                                                <span class="desk-pill cg-pill-warn">In “{{ $r->customerGroup->name }}” · will move</span>
                                            @endif
                                            <span class="cg-add">+ Add</span>
                                        </button>
                                    @endforeach
                                </div>
                            @elseif (mb_strlen(trim($storeSearch)) >= 2)
                                <p class="cg-note">No matching customers. Inactive customers and stores already in this group are not listed.</p>
                            @else
                                <p class="cg-note">Type at least 2 letters to search.</p>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="cg-card">
                    <div class="cg-card-head">
                        <h3 class="cg-title">Stores in this group <span class="cg-count">{{ $groupStores->count() }}</span></h3>
                    </div>

                    @if ($groupStores->isEmpty())
                        <div class="cg-empty">
                            <strong>No stores yet.</strong>
                            {{ $canEdit ? 'Search above and click a customer to add the owner’s stores.' : 'No stores have been added to this group.' }}
                        </div>
                    @else
                        <div class="cg-table-wrap chief-grid">
                            <table class="desk-table">
                                <thead>
                                    <tr>
                                        <th>Customer ID</th>
                                        <th>Store</th>
                                        <th>Contact</th>
                                        <th>City</th>
                                        <th>Phone</th>
                                        <th>Status</th>
                                        <th style="text-align:right;">{{ $canEdit ? 'Action' : '' }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($groupStores as $store)
                                        <tr wire:key="grp-store-{{ $store->id }}" @style(['opacity:.6' => $store->is_inactive])>
                                            <td class="cg-mono">{{ $store->customer_id }}</td>
                                            <td><strong>{{ $store->company_name ?: '—' }}</strong></td>
                                            <td>{{ $store->contact ?: '—' }}</td>
                                            <td>{{ collect([$store->city, $store->state])->filter()->implode(', ') ?: '—' }}</td>
                                            <td>{{ $store->telephone ?: ($store->mobile ?: '—') }}</td>
                                            <td>
                                                <span @class(['desk-pill', 'desk-pill-invoiced' => ! $store->is_inactive, 'desk-pill-muted' => $store->is_inactive])>{{ $store->is_inactive ? 'Inactive' : 'Active' }}</span>
                                            </td>
                                            <td>
                                                @if ($canEdit)
                                                    <div class="cg-actions">
                                                        <button type="button" class="desk-btn desk-btn-sm cg-danger" wire:click="removeStore({{ $store->id }})" wire:confirm="Remove this store from the group?">Remove</button>
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            @if ($mode === 'view' && ! $viewGroup)
                <div class="cg-card">
                    <div class="cg-empty">
                        <strong>This group no longer exists.</strong>
                        <button type="button" class="cg-link" wire:click="closeGroup">Back to list</button>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

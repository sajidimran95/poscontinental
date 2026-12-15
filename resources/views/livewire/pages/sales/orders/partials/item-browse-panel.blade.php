    @if ($showBrowse)
        <style>
            .so-browse-dock.so-browse-popup {
                position: fixed !important;
                top: 4.25rem;
                right: 1.5rem;
                left: auto;
                width: min(64rem, calc(100vw - 3rem));
                height: min(40rem, calc(100vh - 5.5rem));
                z-index: 80;
                display: flex !important;
                flex-direction: column !important;
                min-height: 0 !important;
                overflow: hidden;
                background: #fff;
                border: 1px solid #475569;
                border-radius: 6px;
                box-shadow: 0 18px 48px rgba(15, 23, 42, .38);
            }
            .so-browse-dock .desk-modal-close {
                margin-right: 0.4rem;
                padding: 0 0.45rem;
                flex-shrink: 0;
            }
            .so-browse-dock .desk-modal-head {
                display: flex !important;
                align-items: center !important;
                justify-content: flex-start !important;
                gap: .5rem !important;
                flex-shrink: 0;
                cursor: move;
                user-select: none;
            }
            .so-browse-head-count {
                margin-left: auto;
                margin-right: .35rem;
                font-size: 12px;
                font-weight: 600;
                color: #fff;
                white-space: nowrap;
            }
            .so-item-browse-toolbar {
                display: flex;
                align-items: center;
                gap: .65rem;
                padding: .45rem .75rem;
                background: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
                flex-shrink: 0;
            }
            .so-browse-alert {
                flex-shrink: 0;
                padding: .5rem .85rem;
                font-size: 13px;
                font-weight: 700;
                line-height: 1.35;
            }
            .so-browse-alert-error {
                background: #fef2f2;
                color: #991b1b;
                border-bottom: 1px solid #fecaca;
            }
            .so-browse-alert-warn {
                background: #fffbeb;
                color: #92400e;
                border-bottom: 1px solid #fde68a;
            }
            .so-browse-alert-ok {
                background: #ecfdf5;
                color: #065f46;
                border-bottom: 1px solid #a7f3d0;
            }
            .so-browse-action {
                position: relative;
            }
            .so-browse-action-btn {
                display: inline-flex;
                align-items: center;
                gap: .3rem;
                height: 1.85rem;
                padding: 0 .55rem;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                background: #fff;
                color: #0f172a;
                font-size: 12px;
                font-weight: 600;
                cursor: pointer;
            }
            .so-browse-action-btn:hover { background: #f1f5f9; }
            .so-browse-action-menu {
                position: absolute;
                top: calc(100% + 0.25rem);
                left: 0;
                z-index: 20;
                min-width: 15.5rem;
                padding: .25rem 0;
                background: #fff;
                border: 1px solid #cbd5e1;
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(15, 23, 42, .12);
            }
            .so-browse-action-item {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: .75rem;
                width: 100%;
                text-align: left;
                border: 0;
                background: transparent;
                color: #0f172a;
                font-size: 12px;
                padding: .4rem .7rem;
                cursor: pointer;
            }
            .so-browse-action-item:hover { background: #f1f5f9; }
            .so-browse-action-item .kbd {
                color: #94a3b8;
                font-size: 11px;
                white-space: nowrap;
            }
            .so-browse-action-sep {
                height: 1px;
                background: #e2e8f0;
                margin: .2rem 0;
            }
            .so-item-browse-table th.is-check,
            .so-item-browse-table td.is-check {
                width: 2.1rem;
                text-align: center;
                padding-left: .35rem;
                padding-right: .35rem;
            }
            .so-item-browse-table tr.is-focused {
                background: #eff6ff;
            }
            .so-item-browse-table tr.is-focused:hover {
                background: #dbeafe;
            }
            .so-item-browse-table tr.is-checked {
                background: #f0fdf4;
            }
            .so-item-browse-table tr.is-checked.is-focused {
                background: #dbeafe;
            }
            .so-item-browse-table th.is-check input[type="checkbox"],
            .so-item-browse-table td.is-check input[type="checkbox"] {
                width: 1rem;
                height: 1rem;
                cursor: pointer;
                accent-color: #2b5797;
            }
            .so-item-browse-check {
                display: inline-flex;
                align-items: center;
                gap: .35rem;
                font-size: 12px;
                color: #334155;
            }
            .so-item-browse-body {
                display: flex !important;
                flex: 1 1 auto !important;
                min-height: 0 !important;
                background: #fff;
            }
            .so-item-browse-scroll {
                flex: 1 1 auto !important;
                min-width: 0 !important;
                min-height: 0 !important;
                overflow: auto !important;
                background: #fff;
                scrollbar-gutter: stable;
            }
            .so-browse-side-tools {
                display: flex;
                flex-direction: column;
                gap: .3rem;
                padding: .4rem .3rem;
                border-left: 1px solid #e2e8f0;
                background: #f8fafc;
                flex-shrink: 0;
            }
            .so-browse-tool-btn {
                width: 1.75rem;
                height: 1.75rem;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                background: #fff;
                color: #334155;
                padding: 0;
                cursor: pointer;
            }
            .so-browse-tool-btn:hover {
                background: #f1f5f9;
                border-color: #94a3b8;
            }
            .so-browse-tool-btn:disabled,
            .so-browse-tool-btn.is-disabled {
                opacity: .38;
                cursor: not-allowed;
                pointer-events: none;
            }
            .so-browse-action-item:disabled {
                opacity: .42;
                cursor: not-allowed;
                color: #94a3b8;
            }
            .so-browse-action-item:disabled:hover {
                background: transparent;
            }
            .so-browse-tool-btn.is-primary {
                width: 2rem;
                height: 2rem;
                border: 2px solid #1d4ed8;
                background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%);
                color: #fff;
                box-shadow: 0 0 0 2px rgba(37, 99, 235, .22), 0 2px 6px rgba(37, 99, 235, .35);
            }
            .so-browse-tool-btn.is-primary:hover:not(:disabled) {
                background: linear-gradient(180deg, #60a5fa 0%, #2563eb 100%);
                border-color: #1e40af;
                color: #fff;
                box-shadow: 0 0 0 3px rgba(37, 99, 235, .28), 0 3px 8px rgba(37, 99, 235, .4);
            }
            .so-browse-tool-btn.is-primary:disabled,
            .so-browse-tool-btn.is-primary.is-disabled {
                opacity: .45;
                border-color: #93c5fd;
                background: #bfdbfe;
                color: #fff;
                box-shadow: none;
            }
            .so-browse-tool-btn.is-primary svg {
                stroke-width: 2.2;
            }
            .so-item-browse-scroll > .so-item-browse-table,
            .so-item-browse-table {
                width: 100% !important;
                min-width: 100% !important;
                max-width: none !important;
                table-layout: fixed !important;
                border-collapse: collapse;
                font-size: 13px;
            }
            /* Never leave a dead gap after Stock — col max-widths from resize must not win. */
            .so-item-browse-table colgroup col {
                max-width: none !important;
            }
            .so-item-browse-table col.col-check { width: 2.4rem; }
            .so-item-browse-table col.col-code { width: 7rem; }
            .so-item-browse-table col.col-desc {
                width: 55% !important;
                min-width: 14rem !important;
            }
            .so-item-browse-table col.col-uom { width: 3.75rem; }
            .so-item-browse-table col.col-price { width: 5.5rem; }
            .so-item-browse-table col.col-qty { width: 4.75rem; }
            .so-item-browse-table col.col-avail { width: 5rem; }
            .so-item-browse-table col.col-stock { width: 5rem; }
            .so-item-browse-table thead th[data-col="description"],
            .so-item-browse-table td.col-desc-cell {
                width: auto !important;
                max-width: none !important;
            }
            .so-item-browse-table thead th,
            .so-item-browse-table tbody td {
                box-sizing: border-box;
            }
            .so-item-browse-table thead th {
                position: sticky !important;
                top: 0 !important;
                z-index: 2 !important;
                background: #e8eef6 !important;
                border-bottom: 1px solid #c5cad3 !important;
                padding: .42rem .55rem !important;
                font-size: 12px !important;
                font-weight: 700 !important;
                color: #1e293b !important;
                text-align: left !important;
                white-space: nowrap !important;
                overflow: visible !important;
            }
            .so-item-browse-table .desk-col-resizer {
                position: absolute;
                top: 0;
                right: -3px;
                width: 10px;
                height: 100%;
                z-index: 6;
                cursor: col-resize;
            }
            .so-item-browse-table .desk-col-resizer:hover,
            .so-item-browse-table .desk-col-resizer.is-dragging {
                background: rgba(37, 99, 235, 0.4);
            }
            .so-item-browse-table thead th .so-browse-sort-btn {
                display: inline-flex !important;
                align-items: center !important;
                gap: .25rem !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                background: transparent !important;
                color: #1e293b !important;
                font-size: 12px !important;
                font-weight: 700 !important;
                line-height: 1.2 !important;
                cursor: pointer !important;
                text-align: inherit !important;
                white-space: nowrap !important;
            }
            .so-item-browse-table thead th.is-num {
                text-align: right !important;
            }
            .so-item-browse-table thead th.is-num .so-browse-sort-btn {
                justify-content: flex-end !important;
            }
            .so-item-browse-table thead th .so-browse-sort-ico {
                display: inline-flex !important;
                flex-shrink: 0 !important;
                width: 10px !important;
                height: 12px !important;
                color: #334155 !important;
            }
            .so-item-browse-table thead th .so-browse-sort-ico svg {
                width: 10px !important;
                height: 12px !important;
                display: block !important;
            }
            .so-item-browse-table thead th.is-sorted .so-browse-sort-btn,
            .so-item-browse-table thead th.is-sorted .so-browse-sort-ico {
                color: #0f766e !important;
            }
            .so-item-browse-table td.is-num {
                text-align: right !important;
                font-variant-numeric: tabular-nums;
            }
            .so-item-browse-table td {
                padding: .42rem .55rem;
                border-bottom: 1px solid #e2e8f0;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                color: #0f172a;
                line-height: 1.35;
            }
            .so-item-browse-table td.col-desc-cell {
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .so-item-browse-table td.col-desc-cell .item-desc-text {
                display: inline;
                white-space: nowrap;
            }
            .so-item-browse-table td.so-browse-qty-cell {
                overflow: visible;
                padding: .2rem .3rem !important;
            }
            .so-browse-qty-input {
                width: 100%;
                box-sizing: border-box;
                height: 1.7rem;
                display: block;
                text-align: right;
                font-variant-numeric: tabular-nums;
                font-size: 12px;
                font-weight: 700;
                color: #0f172a;
                border: 1px solid #cbd5e1;
                border-radius: 4px;
                padding: 0 .35rem;
                background: #fff;
            }
            .so-browse-qty-input:focus {
                outline: none;
                border-color: #2563eb;
                box-shadow: 0 0 0 2px rgba(37, 99, 235, .18);
            }
            .so-item-browse-table tr.is-pickable { cursor: pointer; }
            .so-item-browse-table tr.is-pickable:hover { background: #f1f5f9; }
            .so-item-browse-table tr.is-disabled { opacity: .55; cursor: not-allowed; }
            .so-item-browse-empty {
                text-align: center;
                color: #64748b;
                padding: 1.25rem !important;
                font-size: 13px;
            }
            .so-saved-search {
                position: static;
                flex: 0 0 auto;
            }
            .so-saved-search-btn {
                display: inline-flex;
                align-items: center;
                gap: .35rem;
                height: 2.35rem;
                max-width: 14rem;
                padding: 0 .7rem;
                border: 1px solid #94a3b8;
                border-radius: 4px;
                background: linear-gradient(180deg, #fff, #e8eef7);
                color: #0f172a;
                font-size: 13px;
                font-weight: 700;
                cursor: pointer;
                white-space: nowrap;
            }
            .so-saved-search-btn:hover,
            .so-saved-search-btn.is-open {
                background: #dbeafe;
                border-color: #2b5797;
            }
            .so-saved-search-btn .ss-label {
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .so-cat-popup {
                position: fixed !important;
                top: 2.15rem;
                right: 0;
                left: auto;
                bottom: 0;
                z-index: 200 !important;
                display: flex !important;
                flex-direction: column !important;
                width: 17.5rem;
                height: auto !important;
                max-height: none !important;
                min-height: 0 !important;
                background: #fff;
                border: 1px solid #334155;
                border-radius: 0;
                box-shadow: -10px 0 28px rgba(15, 23, 42, .28);
                overflow: hidden;
            }
            .so-cat-popup .desk-modal-head {
                cursor: move;
                user-select: none;
                flex-shrink: 0;
            }
            .so-cat-popup .desk-modal-close {
                margin-left: auto;
            }
            .so-saved-search-menu {
                display: flex;
                flex-direction: column;
                flex: 1 1 auto;
                min-height: 0;
                width: 100%;
                background: #fff;
                overflow: hidden;
            }
            .so-saved-search-list {
                flex: 1 1 auto;
                min-height: 0;
                overflow-y: auto;
                background: #fff;
            }
            .so-saved-search-item {
                display: block;
                width: 100%;
                text-align: left;
                border: 0;
                border-bottom: 1px solid #f1f5f9;
                background: transparent;
                color: #0f172a;
                font-size: 12px;
                font-weight: 600;
                padding: .28rem .55rem;
                cursor: pointer;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .so-saved-search-item.is-sub {
                padding-left: 1.35rem;
                font-weight: 500;
                color: #334155;
                background: #f8fafc;
            }
            .so-saved-search-item:hover { background: #e8f0fe; }
            .so-saved-search-item.is-selected {
                background: #316ac5;
                color: #fff;
            }
            .so-saved-search-empty {
                padding: .7rem .6rem;
                font-size: 12px;
                color: #94a3b8;
                font-style: italic;
            }
            .so-saved-search-heading {
                padding: .4rem .55rem .2rem;
                font-size: 10px;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                color: #64748b;
                background: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
            }
            .so-item-browse-foot-chief {
                display: flex;
                flex-wrap: nowrap;
                align-items: center;
                gap: .65rem;
                padding: .55rem .75rem;
                background: #f8fafc;
                border-top: 1px solid #e2e8f0;
                flex-shrink: 0;
                overflow: visible;
            }
            .so-item-browse-foot-search {
                display: flex;
                flex-wrap: nowrap;
                align-items: center;
                gap: .5rem;
                flex: 1 1 auto;
                min-width: 0;
                position: relative;
                max-width: none;
                overflow: visible;
            }
            .so-browse-foot-label {
                flex: 0 0 auto;
                font-size: 13px;
                font-weight: 600;
                color: #334155;
                white-space: nowrap;
                overflow: visible;
            }
            .so-browse-search-ico {
                position: absolute;
                left: .55rem;
                top: 50%;
                transform: translateY(-50%);
                color: #64748b;
                flex-shrink: 0;
                pointer-events: none;
                z-index: 1;
                width: 14px;
                height: 14px;
            }
            .so-item-browse-search-bottom {
                width: 100%;
                max-width: none;
                height: 2.35rem !important;
                padding-left: .5rem !important;
                margin: 0 !important;
                box-sizing: border-box;
            }
            .so-item-browse-foot-actions {
                margin-left: auto;
                display: flex;
                flex-wrap: nowrap;
                gap: .5rem;
                align-items: center;
                flex-shrink: 0;
                position: relative;
                z-index: 2;
            }
            .so-item-browse-foot-actions .desk-btn {
                height: 2.35rem;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }
            @media (max-width: 1100px) {
                .so-browse-dock.so-browse-popup {
                    width: min(56rem, calc(100vw - 1.5rem));
                    height: min(36rem, calc(100vh - 5rem));
                }
            }
            @media (max-width: 900px) {
                .so-browse-dock.so-browse-popup {
                    top: 3.85rem;
                    right: .4rem;
                    left: auto;
                    width: calc(100vw - .8rem);
                    height: min(34rem, calc(100dvh - 4.75rem));
                    max-height: calc(100dvh - 4.75rem);
                }
                .so-cat-popup {
                    width: min(17.5rem, 92vw);
                }
                .so-browse-dock .so-browse-lists-stack {
                    width: 9.75rem !important;
                    min-width: 9.75rem !important;
                }
                .so-item-browse-body {
                    flex-direction: row !important; /* same as desktop */
                }
                .so-browse-side-tools {
                    flex-direction: column !important;
                    border-left: 1px solid #e2e8f0 !important;
                    border-top: 0 !important;
                }
                .so-item-browse-table {
                    min-width: 100%;
                    font-size: 11.5px;
                }
            }
            @media (max-width: 640px) {
                .so-browse-dock.so-browse-popup {
                    top: 3.5rem;
                    right: 0;
                    left: 0;
                    width: 100vw;
                    height: calc(100dvh - 3.5rem);
                    max-height: calc(100dvh - 3.5rem);
                    border-radius: 0;
                    border-left: 0;
                    border-right: 0;
                }
                .so-browse-dock .so-browse-lists-stack {
                    width: 8rem !important;
                    min-width: 8rem !important;
                }
                .so-item-browse-table {
                    min-width: 32rem;
                    font-size: 11px;
                }
                .so-item-browse-table thead th,
                .so-item-browse-table td {
                    padding: .32rem .4rem;
                }
            }
        </style>
        <aside
            class="so-browse-dock so-browse-popup"
            role="dialog"
            aria-labelledby="item-browse-title"
            wire:keydown.escape.window="browseEscape"
            @keydown.ctrl.k.prevent="insertChecked()"
            @keydown.ctrl.n.prevent="$wire.openBrowseNewItem()"
            @keydown.ctrl.e.prevent="editSelected()"
            x-data="{
                x: (window.__soBrowsePos && window.__soBrowsePos.x != null) ? window.__soBrowsePos.x : null,
                y: (window.__soBrowsePos && window.__soBrowsePos.y != null) ? window.__soBrowsePos.y : null,
                drag: false,
                dx: 0,
                dy: 0,
                checked: @js(array_values(array_map('intval', $browseCheckedIds))),
                selected: {{ (int) ($browseSelectedId ?? 0) }},
                qtys: (window.__soBrowseQtys && typeof window.__soBrowseQtys === 'object') ? window.__soBrowseQtys : {},
                expanded: (window.__browseDescExpanded && typeof window.__browseDescExpanded === 'object') ? window.__browseDescExpanded : {},
                lastClickAt: 0,
                lastClickId: 0,
                fillBrowseTable() {
                    try {
                        Object.keys(localStorage)
                            .filter((k) => k.indexOf('desk.colw.so-item-browse') === 0)
                            .forEach((k) => localStorage.removeItem(k));
                    } catch (e) {}
                    const table = this.$root.querySelector('table.so-item-browse-table');
                    if (!table) return;
                    table.style.width = '100%';
                    table.style.minWidth = '100%';
                    table.style.maxWidth = 'none';
                    table.style.tableLayout = 'fixed';
                    table.querySelectorAll('colgroup col').forEach((col) => {
                        col.style.maxWidth = '';
                        if (col.classList.contains('col-desc')) {
                            col.style.width = '';
                            col.style.minWidth = '';
                        }
                    });
                    if (typeof window.applyDeskColWidths === 'function') {
                        window.applyDeskColWidths();
                    }
                },
                isChecked(id) { return this.checked.indexOf(Number(id)) !== -1; },
                isDescOpen(id) { return !!this.expanded[Number(id)]; },
                toggleDesc(id) {
                    id = Number(id);
                    this.expanded = { ...this.expanded, [id]: !this.expanded[id] };
                    window.__browseDescExpanded = this.expanded;
                },
                toggleRow(id) {
                    id = Number(id);
                    if (!id) return;
                    const now = Date.now();
                    if (this.lastClickId === id && (now - this.lastClickAt) < 320) {
                        this.lastClickAt = now;
                        return;
                    }
                    this.lastClickAt = now;
                    this.lastClickId = id;
                    if (this.isChecked(id)) {
                        this.checked = this.checked.filter((x) => x !== id);
                    } else {
                        this.checked = [...this.checked, id];
                    }
                    this.selected = this.checked.length === 1 ? this.checked[0] : 0;
                },
                qtyFor(id) {
                    const n = parseFloat(this.qtys[id]);
                    return Number.isFinite(n) && n > 0 ? n : 1;
                },
                qtyMap(ids) {
                    const map = {};
                    ids.forEach((id) => { map[id] = this.qtyFor(id); });
                    window.__soBrowseQtys = { ...this.qtys };
                    return map;
                },
                setQty(id, value) {
                    id = Number(id);
                    this.qtys = { ...this.qtys, [id]: value };
                    window.__soBrowseQtys = this.qtys;
                    if (!this.isChecked(id) && parseFloat(value) > 0) {
                        this.checked = [...this.checked, id];
                        this.selected = this.checked.length === 1 ? id : 0;
                    }
                },
                pickRow(id) {
                    $wire.pickBrowseItem(Number(id), true, this.qtyFor(id));
                },
                insertChecked() {
                    if (this.checkingAll) return;
                    const ids = [...this.checked];
                    if (!ids.length && this.selected) ids.push(this.selected);
                    if (!ids.length) return;
                    const qtys = this.qtyMap(ids);
                    this.clearChecked();
                    $wire.insertBrowseChecked(ids, qtys).then(() => this.clearChecked());
                },
                insertSelected() {
                    const id = this.checked.length === 1 ? this.checked[0] : this.selected;
                    if (!id) return;
                    $wire.pickBrowseItem(Number(id), true, this.qtyFor(id));
                },
                editSelected() {
                    if (this.checked.length !== 1) return;
                    $wire.openBrowseEditSelected(this.checked[0]);
                },
                selectAllVisible() {
                    this.checked = [...this.$root.querySelectorAll('tr[data-browse-id]')].map((el) => Number(el.dataset.browseId)).filter(Boolean);
                    this.selected = this.checked.length === 1 ? this.checked[0] : 0;
                },
                allChecked(ids) {
                    return ids.length > 0 && ids.every((id) => this.isChecked(id));
                },
                someChecked(ids) {
                    return ids.some((id) => this.isChecked(id)) && !this.allChecked(ids);
                },
                checkingAll: false,
                toggleAll(ids, total) {
                    ids = ids.map(Number).filter(Boolean);
                    if (this.allChecked(ids)) {
                        this.clearChecked();
                        return;
                    }
                    this.checked = [...new Set([...this.checked, ...ids])];
                    this.selected = this.checked.length === 1 ? this.checked[0] : 0;
                    if (Number(total) > ids.length && typeof $wire.browseAllMatchingIds === 'function') {
                        this.checkingAll = true;
                        $wire.browseAllMatchingIds().then((all) => {
                            this.checked = [...new Set([...this.checked, ...(all || []).map(Number).filter(Boolean)])];
                            this.selected = this.checked.length === 1 ? this.checked[0] : 0;
                        }).finally(() => { this.checkingAll = false; });
                    }
                },
                clearChecked() {
                    this.checked = [];
                    this.selected = 0;
                    this.$root.querySelectorAll('.so-item-browse-table input[type=checkbox]').forEach((el) => {
                        el.checked = false;
                    });
                    this.$root.querySelectorAll('.so-item-browse-table tr.is-checked').forEach((el) => {
                        el.classList.remove('is-checked');
                    });
                },
                actionOpen: false,
                start(e) {
                    if (e.button !== 0 || e.target.closest('button, input, select, a, label')) return;
                    const r = this.$el.getBoundingClientRect();
                    this.drag = true;
                    this.dx = e.clientX - r.left;
                    this.dy = e.clientY - r.top;
                    this.x = r.left;
                    this.y = r.top;
                },
                move(e) {
                    if (!this.drag) return;
                    const w = this.$el.offsetWidth;
                    const h = this.$el.offsetHeight;
                    this.x = Math.min(window.innerWidth - 96, Math.max(8 - w + 96, e.clientX - this.dx));
                    this.y = Math.min(window.innerHeight - 48, Math.max(8, e.clientY - this.dy));
                },
                stop() {
                    if (!this.drag) return;
                    this.drag = false;
                    window.__soBrowsePos = { x: this.x, y: this.y };
                }
            }"
            :style="x === null ? {} : { left: x + 'px', top: y + 'px', right: 'auto' }"
            x-init="fillBrowseTable(); $nextTick(() => fillBrowseTable()); setTimeout(() => fillBrowseTable(), 50)"
            @mousemove.window="move($event)"
            @mouseup.window="stop()"
            @browse-checks-cleared.window="clearChecked()"
            wire:key="browse-dock-checks-{{ $browseChecksVersion ?? 0 }}"
        >
            <div class="desk-modal-head" @mousedown="start($event)">
                    <span id="item-browse-title">Browse Items</span>
                    <span class="so-browse-head-count" wire:loading.remove wire:target="toggleBrowse,browseSearch,browseNewOnly,browseCategoryId,browseSubcategoryId,setBrowseCategory,setBrowseSubcategory,clearBrowseFilters,loadMoreBrowseItems,refreshBrowseItems">
                        Record Count: {{ number_format($browseTotal) }}
                    </span>
                    <button type="button" wire:click="closeBrowse" class="desk-modal-close" aria-label="Close">×</button>
                </div>
                <div class="so-item-browse-toolbar">
                    @php
                        $browseCheckedCount = collect($browseCheckedIds)->map(fn ($v) => (int) $v)->filter()->unique()->count();
                        $browseCanSingle = $browseCheckedCount <= 1 && ($browseCheckedCount === 1 || (int) ($browseSelectedId ?? 0) > 0);
                        $browseCanMultiInsert = $browseCheckedCount >= 1;
                    @endphp
                    <div class="so-browse-action" @keydown.escape.window="actionOpen = false" @click.outside="actionOpen = false">
                        <button type="button" class="so-browse-action-btn" @click="actionOpen = !actionOpen" :aria-expanded="actionOpen" aria-haspopup="menu">
                            Action
                            <svg viewBox="0 0 12 12" width="10" height="10" fill="currentColor" aria-hidden="true"><path d="M3 4.5L6 8l3-3.5H3z"/></svg>
                        </button>
                        <div class="so-browse-action-menu" x-show="actionOpen" x-cloak role="menu" @click="actionOpen = false">
                            <button
                                type="button"
                                class="so-browse-action-item"
                                role="menuitem"
                                @click="insertChecked()"
                                :disabled="checked.length < 1 && selected < 1"
                            >
                                <span>Insert All Checked Items</span>
                                <span class="kbd">Ctrl+K</span>
                            </button>
                            <button
                                type="button"
                                class="so-browse-action-item"
                                role="menuitem"
                                @click="insertSelected()"
                                :disabled="checked.length !== 1 && selected < 1"
                            >
                                <span>Insert Selected Item</span>
                                <span class="kbd">Ctrl+L</span>
                            </button>
                            <div class="so-browse-action-sep" role="separator"></div>
                            <button type="button" class="so-browse-action-item" role="menuitem" wire:click="openBrowseNewItem">
                                <span>Add New Item</span>
                                <span class="kbd">Ctrl+N</span>
                            </button>
                            <button
                                type="button"
                                class="so-browse-action-item"
                                role="menuitem"
                                @click="editSelected()"
                                :disabled="checked.length !== 1"
                            >
                                <span>View/Edit Selected Item</span>
                                <span class="kbd">Ctrl+E</span>
                            </button>
                            <div class="so-browse-action-sep" role="separator"></div>
                            <button type="button" class="so-browse-action-item" role="menuitem" wire:click="closeBrowse">
                                <span>Close</span>
                            </button>
                        </div>
                    </div>
                    <label class="so-item-browse-check">
                        <input type="checkbox" wire:model.live="browseNewOnly" />
                        New only ({{ $itemNewDays }} days)
                    </label>
                    <span class="so-item-browse-check" style="font-weight:700;color:#166534;" x-show="checked.length > 0 || checkingAll" x-cloak>
                        <span x-show="checkingAll">Checking all items…</span>
                        <span x-show="!checkingAll" x-text="checked.length.toLocaleString() + ' item' + (checked.length === 1 ? '' : 's') + ' checked'"></span>
                        @php $browseCheckAllLimit = (int) $this::BROWSE_CHECK_ALL_LIMIT; @endphp
                        @if ($browseTotal > $browseCheckAllLimit)
                            <span x-show="!checkingAll && checked.length >= {{ $browseCheckAllLimit }}" style="color:#92400e;font-weight:600;">(max {{ number_format($browseCheckAllLimit) }} — narrow the search to check the rest)</span>
                        @endif
                    </span>
                    <span class="so-item-browse-count" wire:loading wire:target="toggleBrowse,browseSearch,browseNewOnly,browseCategoryId,browseSubcategoryId,setBrowseCategory,setBrowseSubcategory,clearBrowseFilters,loadMoreBrowseItems,refreshBrowseItems,insertBrowseChecked,insertBrowseSelected,selectAllBrowseVisible,sortBrowseBy,pickBrowseItem">Loading…</span>
                </div>
                @if (filled($lineWarning))
                    <div
                        class="so-browse-alert so-browse-alert-{{ in_array($lineWarningKind, ['error', 'danger'], true) ? 'error' : (in_array($lineWarningKind, ['success', 'info'], true) ? 'ok' : 'warn') }}"
                        role="alert"
                        wire:key="so-browse-warning-{{ md5($lineWarning.'|'.$lineWarningKind) }}"
                        x-data
                        x-init="window.scheduleSoBannerDismiss && window.scheduleSoBannerDismiss('line')"
                    >
                        {{ $lineWarning }}
                    </div>
                @endif
                <div
                    class="so-item-browse-body"
                    tabindex="-1"
                >
                    <div
                        class="so-item-browse-scroll"
                        tabindex="0"
                        @scroll.passthrough="
                            const el = $event.target;
                            if (!el || {{ $browseHasMore ? 'false' : 'true' }}) return;
                            if (el.scrollTop + el.clientHeight >= el.scrollHeight - 120) {
                                $wire.loadMoreBrowseItems();
                            }
                        "
                    >
                        <table class="so-item-browse-table desk-table-resizable" data-col-resize="so-item-browse-v7" data-excel-grid>
                            <colgroup>
                                <col class="col-check" />
                                <col class="col-code" />
                                <col class="col-desc" />
                                <col class="col-uom" />
                                <col class="col-price" />
                                <col class="col-qty" />
                                <col class="col-avail" />
                                <col class="col-stock" />
                            </colgroup>
                            <thead>
                                @php
                                    $bsField = $browseSortField ?? 'quantity_in_stock';
                                    $bsDir = $browseSortDir ?? 'desc';
                                    $bsSvgBoth = '<svg viewBox="0 0 10 12" aria-hidden="true"><path fill="currentColor" d="M5 0l3.2 3.6H1.8L5 0zm0 12L1.8 8.4h6.4L5 12z"/></svg>';
                                    $bsSvgUp = '<svg viewBox="0 0 10 12" aria-hidden="true"><path fill="currentColor" d="M5 1l4 5H1l4-5z"/></svg>';
                                    $bsSvgDown = '<svg viewBox="0 0 10 12" aria-hidden="true"><path fill="currentColor" d="M5 11L1 6h8l-4 5z"/></svg>';
                                    $bsIco = function (string $field) use ($bsField, $bsDir, $bsSvgBoth, $bsSvgUp, $bsSvgDown) {
                                        if ($bsField !== $field) {
                                            return $bsSvgBoth;
                                        }

                                        return $bsDir === 'desc' ? $bsSvgDown : $bsSvgUp;
                                    };
                                @endphp
                                <tr>
                                    @php $browseRowIds = collect($browseRows)->map(fn ($r) => (int) $r['id'])->filter()->values()->all(); @endphp
                                    <th scope="col" class="is-check" data-col="_check" style="text-align:center !important">
                                        <input
                                            type="checkbox"
                                            class="so-browse-check-all"
                                            :checked="allChecked(@js($browseRowIds))"
                                            :indeterminate="someChecked(@js($browseRowIds))"
                                            @click="toggleAll(@js($browseRowIds), {{ (int) $browseTotal }})"
                                            @disabled(count($browseRowIds) === 0)
                                            title="Check / uncheck all items"
                                            aria-label="Check all items"
                                        />
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="item_code" @class(['is-sorted' => $bsField === 'item_code'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('item_code')" title="Sort by Item Code">
                                            <span>Item Code</span><span class="so-browse-sort-ico">{!! $bsIco('item_code') !!}</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="description" @class(['is-sorted' => $bsField === 'description'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('description')" title="Sort by Item Description">
                                            <span>Description</span><span class="so-browse-sort-ico">{!! $bsIco('description') !!}</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="uom" @class(['is-sorted' => $bsField === 'unit_of_measure'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('unit_of_measure')" title="Sort by U of M">
                                            <span>UOM</span><span class="so-browse-sort-ico">{!! $bsIco('unit_of_measure') !!}</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="price" @class(['is-num', 'is-sorted' => $bsField === 'list_price'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('list_price')" title="Sort by Price">
                                            <span>Price</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" class="is-num" data-col="qty" title="Quantity to add">
                                        Qty
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="avail" @class(['is-num', 'col-avail-head', 'is-sorted' => $bsField === 'available'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('available')" title="Sort by Available Qty">
                                            <span>Avail</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                    <th scope="col" data-col="stock" @class(['is-num', 'col-stock-head', 'is-sorted' => $bsField === 'quantity_in_stock'])>
                                        <button type="button" class="so-browse-sort-btn" wire:click="sortBrowseBy('quantity_in_stock')" title="Sort by Qty in Stock">
                                            <span>Stock</span>
                                        </button>
                                        <span class="desk-col-resizer" title="Drag to resize" aria-hidden="true"></span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($browseRows as $bi)
                                    @php
                                        $avail = (float) $bi['available'];
                                        $itemId = (int) $bi['id'];
                                    @endphp
                                    <tr
                                        wire:key="browse-item-{{ $itemId }}"
                                        data-browse-id="{{ $itemId }}"
                                        class="{{ ($avail > 0 || $oversellingOn) ? 'is-pickable' : 'is-disabled' }}"
                                        :class="{ 'is-focused': selected === {{ $itemId }} && checked.length === 1, 'is-checked': isChecked({{ $itemId }}) }"
                                        @click="toggleRow({{ $itemId }})"
                                        @dblclick.prevent="pickRow({{ $itemId }})"
                                        title="Click to select · double-click or + to insert"
                                    >
                                        <td class="is-check">
                                            <input
                                                type="checkbox"
                                                value="{{ $itemId }}"
                                                :checked="isChecked({{ $itemId }})"
                                                @click.stop="toggleRow({{ $itemId }})"
                                                aria-label="Check item {{ $bi['item_code'] }}"
                                            />
                                        </td>
                                        <td class="font-mono" data-excel-value="{{ $bi['item_code'] }}">{{ $bi['item_code'] }}</td>
                                        <td class="col-desc-cell" title="{{ $bi['description'] }}">
                                            <span class="item-desc-text">{{ $bi['description'] }}</span>
                                        </td>
                                        <td>{{ $bi['unit_of_measure'] ?: '—' }}</td>
                                        <td class="is-num">
                                            ${{ number_format((float) $bi['list_price'], 2) }}
                                            @if (! empty($bi['price_updated']))
                                                <div class="text-xs font-bold" style="color:#b45309;line-height:1.2;margin-top:2px">
                                                    {{ ($bi['alert_type'] ?? '') === 'cost' ? 'Cost' : 'Sales' }}
                                                    ${{ number_format((float) ($bi['previous_price'] ?? 0), 2) }} → ${{ number_format((float) ($bi['current_price'] ?? $bi['list_price']), 2) }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="is-num so-browse-qty-cell" @click.stop @dblclick.stop>
                                            <input
                                                type="number"
                                                min="0"
                                                step="any"
                                                inputmode="decimal"
                                                class="so-browse-qty-input"
                                                :value="qtys[{{ $itemId }}] ?? ''"
                                                placeholder="1"
                                                aria-label="Qty for {{ $bi['item_code'] }}"
                                                @input="setQty({{ $itemId }}, $event.target.value)"
                                                @keydown.enter.prevent="pickRow({{ $itemId }})"
                                            />
                                        </td>
                                        <td class="is-num {{ $avail <= 0 ? 'text-red-700 font-semibold' : '' }}">{{ number_format($avail, 0) }}</td>
                                        <td class="is-num">{{ number_format((float) ($bi['on_hand'] ?? $avail), 0) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="so-item-browse-empty">
                                            <span wire:loading.remove wire:target="toggleBrowse,browseSearch,browseNewOnly,browseCategoryId,browseSubcategoryId,setBrowseCategory,setBrowseSubcategory,clearBrowseFilters">No items found to match selected criteria.</span>
                                            <span wire:loading wire:target="toggleBrowse,browseSearch,browseNewOnly,browseCategoryId,browseSubcategoryId,setBrowseCategory,setBrowseSubcategory,clearBrowseFilters">Loading items…</span>
                                        </td>
                                    </tr>
                                @endforelse
                                @if ($browseHasMore && count($browseRows) > 0)
                                    <tr wire:key="browse-load-more">
                                        <td colspan="9" class="so-item-browse-empty" style="padding:0.75rem !important;">
                                            <button
                                                type="button"
                                                class="desk-btn desk-btn-sm"
                                                wire:click="loadMoreBrowseItems"
                                                wire:loading.attr="disabled"
                                                wire:target="loadMoreBrowseItems"
                                            >
                                                <span wire:loading.remove wire:target="loadMoreBrowseItems">Load more items…</span>
                                                <span wire:loading wire:target="loadMoreBrowseItems">Loading…</span>
                                            </button>
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    <div class="so-browse-side-tools" aria-label="Browse tools">
                        @php
                            $sideCheckedCount = collect($browseCheckedIds)->map(fn ($v) => (int) $v)->filter()->unique()->count();
                            $sideCanSingle = $sideCheckedCount <= 1 && ($sideCheckedCount === 1 || (int) ($browseSelectedId ?? 0) > 0);
                            $sideCanAdd = $sideCheckedCount >= 1 || $sideCanSingle;
                            $sideHasRows = count($browseRows) > 0;
                        @endphp
                        <button type="button" class="so-browse-tool-btn" title="Clear filters" aria-label="Clear filters" wire:click="clearBrowseFilters">
                            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                                <path d="M2 3h12l-4.5 5.5V13l-3-1.5V8.5L2 3z"/>
                            </svg>
                        </button>
                        <button type="button" class="so-browse-tool-btn" title="Refresh list" aria-label="Refresh list" wire:click="refreshBrowseItems">
                            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path d="M13.5 8a5.5 5.5 0 1 1-1.4-3.6"/>
                                <path d="M13.5 2.5v3.2h-3.2"/>
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="so-browse-tool-btn"
                            title="Select all loaded items"
                            aria-label="Select all loaded items"
                            @click="selectAllVisible()"
                            @disabled(! $sideHasRows)
                        >
                            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                                <rect x="2.5" y="2.5" width="11" height="11" rx="1.5"/>
                                <path d="M5 8l2 2 4-4" stroke-width="1.6"/>
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="so-browse-tool-btn is-primary"
                            title="Insert all checked items"
                            aria-label="Insert all checked items"
                            @click="insertChecked()"
                            :disabled="checked.length < 1 && selected < 1"
                        >
                            <svg viewBox="0 0 16 16" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                                <path d="M8 3v10M3 8h10"/>
                            </svg>
                        </button>
                        <button type="button" class="so-browse-tool-btn" title="Add new item (always available)" aria-label="Add new item" wire:click="openBrowseNewItem">
                            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.35" aria-hidden="true">
                                <path d="M11.5 2.5l2 2L6 12H4v-2l7.5-7.5z"/>
                                <path d="M12.5 9v5M10 11.5h5" stroke-width="1.5"/>
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="so-browse-tool-btn"
                            title="{{ $sideCanSingle ? 'View/edit selected item' : ($sideCheckedCount > 1 ? 'Edit disabled — multiple items checked' : 'Select one item to edit') }}"
                            aria-label="View/edit selected item"
                            @click="editSelected()"
                            :disabled="checked.length !== 1"
                        >
                            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path d="M11.5 2.5l2 2L6 12H4v-2l7.5-7.5z"/>
                            </svg>
                        </button>
                    </div>
                </div>
                @php
                    $qtyLtZero = (bool) ($browseQtyLtZero ?? false);
                    $savedSearchLabel = 'Saved Search';
                    $selectedCat = $browseCategoryId
                        ? $browseCategories->firstWhere('id', (int) $browseCategoryId)
                        : null;
                    if ($qtyLtZero) {
                        $savedSearchLabel = 'Qty < 0';
                    }
                    if ($selectedCat) {
                        $savedCode = strtoupper(trim((string) ($selectedCat->code ?? '')));
                        $savedName = trim((string) ($selectedCat->name ?? ''));
                        $catBit = $savedCode !== '' ? $savedCode : ($savedName !== '' ? $savedName : 'Category');
                        if ($browseSubcategoryId) {
                            $selectedSub = $browseSubcategories->firstWhere('id', (int) $browseSubcategoryId);
                            if ($selectedSub) {
                                $subCode = strtoupper(trim((string) ($selectedSub->code ?? '')));
                                $catBit .= ' / '.($subCode !== '' ? $subCode : trim((string) ($selectedSub->name ?? '')));
                            }
                        }
                        $savedSearchLabel = $qtyLtZero ? 'Qty < 0 · '.$catBit : $catBit;
                    }
                @endphp
                <div class="so-item-browse-foot so-item-browse-foot-chief">
                    <div class="so-item-browse-foot-search so-browse-scan-row">
                        <span class="so-browse-foot-label">Search All Items</span>
                        <div class="so-scan-bar so-browse-scan-bar">
                            <button
                                type="button"
                                wire:click="focusBrowseScan"
                                class="so-scan-btn"
                                title="Scan barcode — focus search or add on Enter"
                            >
                                <svg class="so-scan-ico" viewBox="0 0 20 16" fill="none" aria-hidden="true">
                                    <path d="M1 1h3v14H1V1zm5 0h1.2v14H6V1zm2.5 0h2v14h-2V1zm3.5 0h1.2v14H12V1zm2.5 0h1.5v14H14.5V1zm2.8 0H19v14h-1.7V1z" fill="currentColor"/>
                                </svg>
                                <span>Scan</span>
                            </button>
                            <input
                                type="text"
                                inputmode="text"
                                wire:ignore.self
                                x-data="{
                                    timer: null,
                                    scheduleSearch() {
                                        clearTimeout(this.timer);
                                        // Browse popup: ONLY filter list, NEVER auto-add
                                        // User must click item or use + button to add
                                        const delay = 300;
                                        this.timer = setTimeout(() => {
                                            $wire.set('browseSearch', $el.value);
                                        }, delay);
                                    }
                                }"
                                x-on:input="scheduleSearch()"
                                x-on:keydown.enter.prevent="clearTimeout(timer); $wire.set('browseSearch', $el.value);"
                                class="so-input so-item-browse-search-bottom"
                                placeholder="{{ $browseSearchPlaceholder ?? 'Code, UPC, alias, or words in the description' }}"
                                aria-label="Scan or search items"
                                id="so-browse-search"
                                data-pos-search
                                autocomplete="off"
                                value="{{ $browseSearch }}"
                            />
                        </div>
                    </div>
                    <div class="so-saved-search">
                        <button
                            type="button"
                            class="so-saved-search-btn{{ $browseSavedSearchOpen ? ' is-open' : '' }}"
                            wire:click="toggleBrowseSavedSearch"
                            aria-expanded="{{ $browseSavedSearchOpen ? 'true' : 'false' }}"
                            aria-haspopup="dialog"
                            title="Categories and saved search"
                        >
                            <span class="ss-label">{{ $savedSearchLabel }}</span>
                            <svg viewBox="0 0 12 12" width="10" height="10" fill="currentColor" aria-hidden="true"><path d="M3 4.5L6 8l3-3.5H3z"/></svg>
                        </button>
                    </div>
                    <div class="so-item-browse-foot-actions">
                        <button type="button" wire:click="closeBrowse" class="desk-btn">Close</button>
                    </div>
                </div>
        </aside>
        @if ($browseSavedSearchOpen)
        <template x-teleport="body">
        <aside
            class="so-cat-popup"
            role="dialog"
            aria-labelledby="so-cat-popup-title"
            x-data="{
                x: null,
                y: null,
                drag: false,
                dx: 0,
                dy: 0,
                pin() {
                    const menu = document.querySelector('.chief-menu');
                    const soBottom = document.querySelector('.so-bottom') || document.querySelector('.entity-footer');
                    const foot = document.querySelector('.chief-status-bar');
                    const top = menu ? Math.round(menu.getBoundingClientRect().bottom) : 34;
                    let end = window.innerHeight;
                    if (soBottom) {
                        end = Math.round(soBottom.getBoundingClientRect().top);
                    } else if (foot) {
                        end = Math.round(foot.getBoundingClientRect().top);
                    }
                    const h = Math.max(120, end - top);
                    this.$el.style.setProperty('top', top + 'px', 'important');
                    this.$el.style.setProperty('bottom', 'auto', 'important');
                    this.$el.style.setProperty('height', h + 'px', 'important');
                    this.$el.style.setProperty('max-height', h + 'px', 'important');
                    this.$el.style.setProperty('min-height', h + 'px', 'important');
                },
                start(e) {
                    if (e.button !== 0 || e.target.closest('button, input, select, a, label')) return;
                    const r = this.$el.getBoundingClientRect();
                    this.drag = true;
                    this.dx = e.clientX - r.left;
                    this.dy = e.clientY - r.top;
                    this.x = r.left;
                    this.y = r.top;
                },
                move(e) {
                    if (!this.drag) return;
                    const w = this.$el.offsetWidth;
                    this.x = Math.min(window.innerWidth - 96, Math.max(8 - w + 96, e.clientX - this.dx));
                    this.y = Math.min(window.innerHeight - 48, Math.max(8, e.clientY - this.dy));
                },
                stop() {
                    this.drag = false;
                }
            }"
            x-init="
                pin();
                const onResize = () => pin();
                window.addEventListener('resize', onResize);
                queueMicrotask(() => pin());
                return () => window.removeEventListener('resize', onResize);
            "
            :style="x === null ? {} : { left: x + 'px', top: y + 'px', right: 'auto' }"
            @mousemove.window="move($event)"
            @mouseup.window="stop()"
        >
            <div class="desk-modal-head" @mousedown="start($event)">
                <span id="so-cat-popup-title">Saved Search</span>
                <button type="button" class="desk-modal-close" wire:click.stop="closeBrowseSavedSearch" aria-label="Close">×</button>
            </div>
            <div class="so-saved-search-menu" role="listbox" aria-label="Saved searches">
                <div class="so-saved-search-list">
                    <button
                        type="button"
                        role="option"
                        class="so-saved-search-item"
                        wire:click.stop="clearBrowseFilters"
                    >Clear Searches</button>
                    <button
                        type="button"
                        role="option"
                        class="so-saved-search-item{{ ($browseCategoryId === null && ! ($browseQtyLtZero ?? false)) ? ' is-selected' : '' }}"
                        wire:click.stop="setBrowseCategory(null)"
                    >All Items</button>
                    <div class="so-saved-search-heading">Queries</div>
                    <button
                        type="button"
                        role="option"
                        class="so-saved-search-item{{ ($browseQtyLtZero ?? false) ? ' is-selected' : '' }}"
                        wire:click.stop="setBrowseQtyLtZero({{ ($browseQtyLtZero ?? false) ? 'false' : 'true' }})"
                    >Quantity less than zero</button>
                    <div class="so-saved-search-heading">Categories</div>
                    @foreach ($browseCategories as $cat)
                        @php
                            $catCode = trim((string) ($cat->code ?? ''));
                            $catName = trim((string) ($cat->name ?? ''));
                            $catLabel = $catCode !== '' ? strtoupper($catCode) : $catName;
                            if ($catCode !== '' && $catName !== '' && strcasecmp($catCode, $catName) !== 0) {
                                $catLabel = strtoupper($catCode).' — '.$catName;
                            }
                            $catOpen = (int) $browseCategoryId === (int) $cat->id;
                        @endphp
                        <button
                            type="button"
                            role="option"
                            class="so-saved-search-item{{ $catOpen ? ' is-selected' : '' }}"
                            wire:click.stop="setBrowseCategory({{ $cat->id }})"
                            title="{{ $catLabel }}"
                        >{{ $catLabel }}</button>
                        @if ($catOpen)
                            <button
                                type="button"
                                role="option"
                                class="so-saved-search-item is-sub{{ $browseSubcategoryId === null ? ' is-selected' : '' }}"
                                wire:click.stop="setBrowseSubcategory(null)"
                            >(All)</button>
                            @forelse ($browseSubcategories as $sub)
                                @php
                                    $subCode = trim((string) ($sub->code ?? ''));
                                    $subName = trim((string) ($sub->name ?? ''));
                                    $subLabel = $subCode !== '' ? strtoupper($subCode) : $subName;
                                    if ($subCode !== '' && $subName !== '' && strcasecmp($subCode, $subName) !== 0) {
                                        $subLabel = strtoupper($subCode).' — '.$subName;
                                    }
                                @endphp
                                <button
                                    type="button"
                                    role="option"
                                    class="so-saved-search-item is-sub{{ (int) $browseSubcategoryId === (int) $sub->id ? ' is-selected' : '' }}"
                                    wire:click.stop="setBrowseSubcategory({{ $sub->id }})"
                                    title="{{ $subLabel }}"
                                >{{ $subLabel }}</button>
                            @empty
                                <div class="so-saved-search-empty">No subcategories</div>
                            @endforelse
                        @endif
                    @endforeach
                    @if ($browseCategories->isEmpty())
                        <div class="so-saved-search-empty">No categories</div>
                    @endif
                </div>
            </div>
        </aside>
        </template>
        @endif
    @endif


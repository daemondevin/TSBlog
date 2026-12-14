/**
 * Themestrap Sortable
 *
 * Drag and drop reordering for lists, with touch and keyboard support. Items can also move between lists
 * that share a group name, which is how a widget moves from one area to another.
 *
 * Markup:
 *
 *   <ul data-plugin-sortable data-plugin-options='{"handle": ".grip", "group": "widgets"}'>
 *     <li data-id="a"><button class="grip" type="button">Move</button> First</li>
 *     <li data-id="b"><button class="grip" type="button">Move</button> Second</li>
 *   </ul>
 *
 * Without a handle option the whole item is the handle. Pressing Up or Down on a focused handle moves the item.
 *
 * Public API (via stored instance):
 *   const s = $('#list').data('__pluginSortable');
 *   s.toArray();     // the data-id of each item, in order
 *   s.enable(); s.disable(); s.destroy();
 *
 * Events (native CustomEvent, bubbling, dispatched on the list):
 *   ts.sortable.start    detail: { instance, item }
 *   ts.sortable.sort     detail: { instance, item, order, from, to }   fired when an item is dropped in a new place
 *   ts.sortable.end      detail: { instance, item }
 *
 * CSS custom properties (all optional):
 *   --ts-sort-ghost   background of the item while it is dragged
 *   --ts-sort-line    color of the drop marker
 *
 * Init.js wiring:
 *   if ($.isFunction($.fn['themestrapPluginSortable']) && $('[data-plugin-sortable]').length) {
 *       themestrap.fn.intObsInit('[data-plugin-sortable]:not(.manual)', 'themestrapPluginSortable');
 *   }
 */
// Sortable
(((themestrap = {}, $) => {
    const instanceName = '__pluginSortable';
    const STYLE_ID     = 'ts-sortable-styles';
    const EVENT        = 'ts.sortable';

    let instanceCount = 0;
    let seq           = 0;

    const CSS = `
        .ts-sort-item { position: relative; }
        .ts-sort-item.is-dragging { opacity: .55; background: var(--ts-sort-ghost, rgba(0,168,159,.08)); outline: 2px dashed var(--ts-sort-line, #00a89f); outline-offset: -2px; }
        .ts-sort-dragging, .ts-sort-dragging * { cursor: grabbing !important; user-select: none; -webkit-user-select: none; }
        .ts-sort-dragging .ts-sort-item.is-dragging { pointer-events: none; }
        .ts-sort-handle { cursor: grab; touch-action: none; }
        .ts-sort-list.is-over { outline: 2px dashed var(--ts-sort-line, #00a89f); outline-offset: 2px; border-radius: 6px; }
        .ts-sort-disabled .ts-sort-handle { cursor: default; opacity: .5; }
        @media (prefers-reduced-motion: reduce) { .ts-sort-item { transition: none; } }
    `;

    const groups = {};

    class PluginSortable {
        constructor($el, opts) {
            return this.initialize($el, opts);
        }

        initialize($el, opts) {
            if ($el.data(instanceName)) {
                return this;
            }

            this.$el       = $el;
            this._uid      = ++seq;
            this._ns       = `.tssort${this._uid}`;
            this._failed   = false;
            this._drag     = null;
            this._disabled = false;

            this
                .setData()
                .setOptions(opts)
                .build()
                .events();

            return this;
        }

        setData() {
            this.$el.data(instanceName, this);
            return this;
        }

        setOptions(opts) {
            this.options = $.extend(true, {}, PluginSortable.defaults, opts, { wrapper: this.$el });
            return this;
        }

        build() {
            const self = this;
            if (!document.getElementById(STYLE_ID)) {
                const st = document.createElement('style');
                st.id = STYLE_ID;
                st.textContent = CSS;
                document.head.appendChild(st);
            }
            instanceCount++;
            self.$el.addClass('ts-sort-list');
            if (self.options.group) (groups[self.options.group] = groups[self.options.group] || []).push(self);
            self._mark();
            return self;
        }

        _items() {
            return this.$el.children(this.options.items).toArray();
        }

        _mark() {
            const self = this;
            self._items().forEach((li) => {
                $(li).addClass('ts-sort-item');
                const $h = self.options.handle ? $(li).find(self.options.handle).first() : $(li);
                $h.addClass('ts-sort-handle');
                if (self.options.handle && $h.length && !$h.attr('aria-label') && !$h.attr('title')) $h.attr('aria-label', self.options.labels.move);
            });
        }

        _handleOf(target) {
            const self = this;
            const li = $(target).closest('.ts-sort-item', self.$el[0])[0];
            if (!li || li.parentNode !== self.$el[0]) return null;
            if (self.options.handle) {
                const h = $(target).closest(self.options.handle, li)[0];
                return h ? li : null;
            }
            if ($(target).closest('input,textarea,select,button,a,label,[contenteditable]', li).length) return null;
            return li;
        }

        events() {
            const self = this;
            self.$el.on('pointerdown' + self._ns, (e) => {
                if (self._disabled || (e.button != null && e.button !== 0)) return;
                const li = self._handleOf(e.target);
                if (!li) return;
                self._begin(li, e);
            });
            self.$el.on('keydown' + self._ns, (e) => {
                if (self._disabled || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
                if (!self.options.handle) return;
                const li = self._handleOf(e.target);
                if (!li) return;
                e.preventDefault();
                const before = self.toArray();
                const sib = e.key === 'ArrowUp' ? li.previousElementSibling : li.nextElementSibling;
                if (!sib || !$(sib).hasClass('ts-sort-item')) return;
                if (e.key === 'ArrowUp') self.$el[0].insertBefore(li, sib); else self.$el[0].insertBefore(sib, li);
                const h = self.options.handle ? $(li).find(self.options.handle)[0] : li;
                if (h && h.focus) h.focus();
                self._emit('sort', { item: li, order: self.toArray(), from: self, to: self, before });
            });
            return self;
        }

        _emit(name, detail) {
            const ev = new CustomEvent(`${EVENT}.${name}`, { bubbles: true, detail: Object.assign({ instance: this }, detail) });
            this.$el[0].dispatchEvent(ev);
            const cb = this.options['on' + name.charAt(0).toUpperCase() + name.slice(1)];
            if (typeof cb === 'function') cb.call(this, ev.detail);
        }

        _targets() {
            const g = this.options.group;
            return g && groups[g] ? groups[g] : [this];
        }

        _begin(li, e) {
            const self = this;
            e.preventDefault();
            self._drag = { li, from: self, fromOrder: self.toArray(), over: self, moved: false };
            li.classList.add('is-dragging');
            document.documentElement.classList.add('ts-sort-dragging');
            self._emit('start', { item: li });
            const move = (ev) => self._move(ev);
            const up = () => {
                $(document).off('pointermove' + self._ns + 'd pointerup' + self._ns + 'd pointercancel' + self._ns + 'd');
                self._finish();
            };
            $(document).on('pointermove' + self._ns + 'd', move).on('pointerup' + self._ns + 'd pointercancel' + self._ns + 'd', up);
        }

        _move(ev) {
            const self = this, d = self._drag;
            if (!d) return;
            let target = null;
            self._targets().forEach((s) => {
                const r = s.$el[0].getBoundingClientRect();
                if (ev.clientX >= r.left - 12 && ev.clientX <= r.right + 12 && ev.clientY >= r.top - 12 && ev.clientY <= r.bottom + 12) target = s;
            });
            self._targets().forEach((s) => s.$el.toggleClass('is-over', s === target && s !== d.from));
            if (!target) return;
            d.over = target;
            const items = target._items().filter((x) => x !== d.li);
            let before = null;
            for (const it of items) {
                const r = it.getBoundingClientRect();
                if (ev.clientY < r.top + r.height / 2) { before = it; break; }
            }
            const parent = target.$el[0];
            if (before) { if (d.li.nextElementSibling !== before || d.li.parentNode !== parent) parent.insertBefore(d.li, before); }
            else if (parent.lastElementChild !== d.li) parent.appendChild(d.li);
            d.moved = true;
        }

        _finish() {
            const self = this, d = self._drag;
            if (!d) return;
            self._drag = null;
            d.li.classList.remove('is-dragging');
            document.documentElement.classList.remove('ts-sort-dragging');
            self._targets().forEach((s) => s.$el.removeClass('is-over'));
            const to = d.li.parentNode === d.from.$el[0] ? d.from : (d.over || d.from);
            to._mark();
            const changed = to !== d.from || d.fromOrder.join('|') !== d.from.toArray().join('|');
            if (changed) {
                const detail = { item: d.li, order: to.toArray(), from: d.from, to };
                d.from._emit('sort', detail);
                if (to !== d.from) to._emit('sort', detail);
            }
            d.from._emit('end', { item: d.li });
        }

        toArray() {
            return this._items().map((li) => li.getAttribute(this.options.idAttr) || '');
        }

        refresh() {
            this._mark();
            return this;
        }

        enable() {
            this._disabled = false;
            this.$el.removeClass('ts-sort-disabled');
            return this;
        }

        disable() {
            this._disabled = true;
            this.$el.addClass('ts-sort-disabled');
            return this;
        }

        destroy() {
            const self = this;
            if (self._failed) return this;
            self.$el.off(self._ns);
            $(document).off(self._ns + 'd');
            self.$el.removeClass('ts-sort-list ts-sort-disabled is-over');
            self.$el.find('.ts-sort-item').removeClass('ts-sort-item is-dragging');
            self.$el.find('.ts-sort-handle').removeClass('ts-sort-handle');
            const g = self.options.group;
            if (g && groups[g]) groups[g] = groups[g].filter((x) => x !== self);
            self.$el.removeData(instanceName);
            instanceCount--;
            if (instanceCount <= 0) {
                instanceCount = 0;
                const st = document.getElementById(STYLE_ID);
                if (st) st.remove();
            }
            return this;
        }
    }

    PluginSortable.defaults = {
        items:   '*',               // which children can be moved
        handle:  '',               // selector of the grip inside each item. Empty: the whole item
        group:   '',               // lists with the same name accept each other's items
        idAttr:  'data-id',        // attribute that identifies an item in toArray()
        labels:  { move: 'Move. Use the Up and Down keys to change the order.' },
        onStart: null,
        onSort:  null,             // function ({ item, order, from, to }) {}
        onEnd:   null
    };

    $.extend(themestrap, { PluginSortable });

    $.fn.themestrapPluginSortable = function (opts) {
        const args = Array.prototype.slice.call(arguments, 1);
        return this.map(function () {
            const $this = $(this);
            const inst  = $this.data(instanceName);
            if (inst) {
                if (typeof opts === 'string' && typeof inst[opts] === 'function') {
                    return inst[opts].apply(inst, args);
                }
                return inst;
            }
            return new PluginSortable($this, typeof opts === 'object' ? opts : themestrap.fn.getOptions($this.attr('data-plugin-options')));
        });
    };

})).apply(this, [window.themestrap, jQuery]);

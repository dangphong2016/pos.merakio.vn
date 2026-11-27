/**
 * Menu QR gọi món tại bàn.
 *
 * Toàn bộ giá hiển thị ở đây chỉ để khách xem trước; server luôn tính lại
 * từ product_variants + modifiers khi nhận đơn.
 */
window.menuApp = function (config) {
    var cfg = config || {};

    return {
        catalog: cfg.catalog || [],
        table: cfg.table || { name: '', code: '', area: null },
        routes: cfg.routes || {},
        csrf: cfg.csrf || '',
        closed: !!cfg.closed,

        search: '',
        activeCat: null,

        activeProduct: null,
        form: {
            variantId: null,
            variantName: '',
            quantity: 1,
            note: '',
            mods: {},
        },

        cart: [],
        customerName: '',
        orderNote: '',

        sheetOpen: false,
        cartOpen: false,
        submitting: false,
        error: '',
        success: null,

        init: function () {
            if (this.categories.length) {
                this.activeCat = this.categories[0].id;
            }

            var self = this;
            this.$watch('sheetOpen', function (open) { self.lockScroll(); });
            this.$watch('cartOpen', function (open) { self.lockScroll(); });

            var ticking = false;
            window.addEventListener('scroll', function () {
                if (ticking) return;
                ticking = true;
                requestAnimationFrame(function () {
                    self.syncActiveCat();
                    ticking = false;
                });
            }, { passive: true });
        },

        lockScroll: function () {
            var locked = this.sheetOpen || this.cartOpen || !!this.success;
            document.body.classList.toggle('menu-noscroll', locked);
        },

        get categories() {
            return this.catalog.filter(function (cat) { return cat.products.length > 0; });
        },

        get filteredCategories() {
            var term = (this.search || '').trim().toLowerCase();

            if (term === '') {
                return this.categories;
            }

            return this.categories
                .map(function (cat) {
                    return {
                        id: cat.id,
                        name: cat.name,
                        products: cat.products.filter(function (product) {
                            return product.name.toLowerCase().indexOf(term) !== -1;
                        }),
                    };
                })
                .filter(function (cat) { return cat.products.length > 0; });
        },

        get cartCount() {
            return this.cart.reduce(function (sum, line) { return sum + line.quantity; }, 0);
        },

        get cartTotal() {
            return this.cart.reduce(function (sum, line) { return sum + line.unitPrice * line.quantity; }, 0);
        },

        get currentVariant() {
            if (!this.activeProduct) return null;
            var id = this.form.variantId;
            return this.activeProduct.variants.find(function (variant) { return variant.id === id; }) || null;
        },

        get pickedModifiers() {
            if (!this.activeProduct) return [];
            var picked = [];

            for (var i = 0; i < this.activeProduct.modifier_groups.length; i++) {
                var group = this.activeProduct.modifier_groups[i];
                var ids = this.form.mods[group.id] || [];

                for (var j = 0; j < group.modifiers.length; j++) {
                    if (ids.indexOf(group.modifiers[j].id) !== -1) {
                        picked.push(group.modifiers[j]);
                    }
                }
            }

            return picked;
        },

        get unitPrice() {
            var variant = this.currentVariant;
            var base = variant ? Number(variant.price) : 0;

            return base + this.pickedModifiers.reduce(function (sum, m) { return sum + Number(m.price); }, 0);
        },

        get sheetTotal() {
            return this.unitPrice * this.form.quantity;
        },

        get canAdd() {
            if (!this.activeProduct || !this.form.variantId) return false;
            if (this.form.quantity < 1) return false;

            for (var i = 0; i < this.activeProduct.modifier_groups.length; i++) {
                if (this.groupMissing(this.activeProduct.modifier_groups[i])) return false;
            }

            return true;
        },

        money: function (value) {
            var number = Math.round(Number(value) || 0);
            return new Intl.NumberFormat('vi-VN').format(number) + 'đ';
        },

        priceLabel: function (product) {
            if (!product.variants.length) return '';
            var min = Math.min.apply(null, product.variants.map(function (v) { return Number(v.price); }));
            return (product.variants.length > 1 ? 'Từ ' : '') + this.money(min);
        },

        groupRule: function (group) {
            if (group.selection_type === 'single') {
                return group.min_select >= 1 ? 'Chọn 1 · bắt buộc' : 'Chọn 1';
            }
            if (Number(group.max_select) > 0) {
                return 'Chọn tối đa ' + group.max_select;
            }
            return 'Chọn nhiều';
        },

        groupMissing: function (group) {
            var count = (this.form.mods[group.id] || []).length;
            var min = Number(group.min_select) || 0;

            if (count < min) {
                return 'Chọn thêm ' + (min - count) + ' lựa chọn.';
            }

            return null;
        },

        isPicked: function (modifierId) {
            return this.pickedModifiers.some(function (m) { return m.id === modifierId; });
        },

        toggleModifier: function (group, modifier) {
            var current = (this.form.mods[group.id] || []).slice();

            if (group.selection_type === 'single') {
                if (current.length === 1 && current[0] === modifier.id && (Number(group.min_select) || 0) === 0) {
                    this.form.mods[group.id] = [];
                } else {
                    this.form.mods[group.id] = [modifier.id];
                }
                return;
            }

            var index = current.indexOf(modifier.id);

            if (index !== -1) {
                current.splice(index, 1);
                this.form.mods[group.id] = current;
                return;
            }

            var max = Number(group.max_select) || 0;
            if (max > 0 && current.length >= max) {
                return;
            }

            current.push(modifier.id);
            this.form.mods[group.id] = current;
        },

        openProduct: function (product) {
            this.error = '';

            // Món một lựa chọn, không tùy chọn: thêm nhanh vào giỏ.
            if (product.variants.length === 1 && product.modifier_groups.length === 0) {
                this.cart.push(this.makeLine(product, product.variants[0], [], 1, ''));
                this.cartOpen = false;
                return;
            }

            var variantId = product.variants.length ? product.variants[0].id : null;
            var mods = {};

            product.modifier_groups.forEach(function (group) {
                var defaults = group.modifiers
                    .filter(function (m) { return m.is_default; })
                    .map(function (m) { return m.id; });

                if (defaults.length === 0 && group.selection_type === 'single' && Number(group.min_select) >= 1) {
                    defaults = group.modifiers.length ? [group.modifiers[0].id] : [];
                }

                mods[group.id] = group.selection_type === 'single' ? defaults.slice(0, 1) : defaults;
            });

            this.activeProduct = product;
            this.form = {
                variantId: variantId,
                variantName: product.variants.length ? product.variants[0].name : '',
                quantity: 1,
                note: '',
                mods: mods,
            };
            this.sheetOpen = true;
        },

        closeSheet: function () {
            this.sheetOpen = false;
            this.activeProduct = null;
        },

        makeLine: function (product, variant, modifiers, quantity, note) {
            var modifierIds = modifiers.map(function (m) { return m.id; }).sort(function (a, b) { return a - b; });
            var variantName = variant && variant.name ? variant.name : '';
            var displayName = product.name;

            if (variantName && variantName !== 'Ly' && variantName !== 'Lon 330ml') {
                displayName += ' - ' + variantName;
            }

            var unitPrice = Number(variant ? variant.price : 0);

            modifiers.forEach(function (m) { unitPrice += Number(m.price); });

            return {
                key: [variant ? variant.id : 0, modifierIds.join(','), note || ''].join('|'),
                variantId: variant ? variant.id : null,
                name: displayName,
                variantName: variantName,
                note: note || '',
                quantity: quantity,
                unitPrice: unitPrice,
                modifierIds: modifiers.map(function (m) { return m.id; }),
                modifiersText: modifiers.map(function (m) { return m.name; }).join(' · '),
            };
        },

        addFromSheet: function () {
            if (!this.canAdd) return;

            var line = this.makeLine(
                this.activeProduct,
                this.currentVariant,
                this.pickedModifiers,
                this.form.quantity,
                this.form.note.trim()
            );

            var existing = this.cart.find(function (item) { return item.key === line.key; });

            if (existing) {
                existing.quantity = Math.min(20, existing.quantity + line.quantity);
            } else {
                this.cart.push(line);
            }

            this.closeSheet();
            this.cartOpen = false;
        },

        changeQty: function (index, delta) {
            var line = this.cart[index];
            if (!line) return;

            line.quantity = Math.min(20, Math.max(1, line.quantity + delta));
        },

        jumpTo: function (id) {
            this.activeCat = id;
            var section = document.getElementById('cat-' + id);
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        },

        syncActiveCat: function () {
            if (this.search.trim() !== '') return;

            var sections = document.querySelectorAll('.menu-section');
            var offset = 140;
            var current = this.activeCat;

            sections.forEach(function (section) {
                if (section.getBoundingClientRect().top <= offset) {
                    current = Number(section.dataset.cat);
                }
            });

            if (current !== this.activeCat) {
                this.activeCat = current;
            }
        },

        submit: function () {
            if (this.submitting || this.cart.length === 0) return;

            var self = this;
            this.submitting = true;
            this.error = '';

            var payload = {
                customer_name: this.customerName.trim(),
                note: this.orderNote.trim(),
                items: this.cart.map(function (line) {
                    return {
                        variant_id: line.variantId,
                        quantity: line.quantity,
                        note: line.note,
                        modifiers: line.modifierIds,
                    };
                }),
            };

            fetch(this.routes.order, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrf,
                },
                body: JSON.stringify(payload),
            })
                .then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (data) {
                        if (!response.ok) {
                            var message = data.message;

                            if (!message && data.errors) {
                                var keys = Object.keys(data.errors);
                                if (keys.length) {
                                    message = data.errors[keys[0]][0];
                                }
                            }

                            throw new Error(message || 'Không gửi được đơn. Vui lòng thử lại.');
                        }

                        return data;
                    });
                })
                .then(function (data) {
                    self.success = data;
                    self.cart = [];
                    self.customerName = '';
                    self.orderNote = '';
                    self.cartOpen = false;
                    self.lockScroll();
                })
                .catch(function (error) {
                    self.error = error.message || 'Không gửi được đơn. Kiểm tra kết nối và thử lại.';
                })
                .finally(function () {
                    self.submitting = false;
                });
        },

        reload: function () {
            var url = this.routes.show || window.location.href;
            window.location.href = url;
        },
    };
};


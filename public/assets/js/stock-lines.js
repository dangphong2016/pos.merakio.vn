/* Dòng hàng của phiếu kho (nhập / xuất).
 *
 * Thay các <select> dài (nguyên liệu, sản phẩm, đơn vị) bằng ô chọn có tìm
 * kiếm: gõ không dấu vẫn khớp tên/mã, điều hướng bằng phím, danh sách dài chỉ
 * render 60 dòng đầu. Id thật vẫn nằm trong input hidden nên controller và
 * Request rules không đổi.
 *
 * Dùng chung: app/Modules/Stock/Views/receipts/form.blade.php và issues/form.blade.php
 */
(function () {
    'use strict';

    // Số dòng tối đa render trong một menu; phần còn lại gợi ý thu hẹp từ khóa.
    var RESULT_LIMIT = 60;

    var FIELDS = ['ingredient', 'product', 'unit'];

    /** Bỏ dấu tiếng Việt + gộp khoảng trắng để tìm kiếm không cần gõ dấu. */
    function normalize(value) {
        return String(value == null ? '' : value)
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function pickerState() {
        return { q: '', typing: false, open: false, hl: 0, list: [], total: 0 };
    }

    function resetPicker(line, field) {
        var state = line.pickers[field];
        state.q = '';
        state.typing = false;
        state.open = false;
        state.hl = 0;
        state.list = [];
        state.total = 0;
    }

    window.stockLineForm = function (config) {
        var uid = 0;
        var withCost = config.withCost !== false;

        var ingredients = (config.ingredients || []).map(function (item) {
            item._search = normalize(item.name + ' ' + item.code + ' ' + (item.group || ''));
            item.units = (item.units || []).map(function (unit) {
                unit._search = normalize(unit.symbol + ' ' + (unit.name || ''));
                return unit;
            });
            return item;
        });

        var products = (config.products || []).map(function (item) {
            item._search = normalize(item.name + ' ' + item.code);
            return item;
        });

        function blank(type) {
            uid += 1;
            return {
                uid: 'l' + uid,
                item_type: type || 'ingredient',
                ingredient_id: '',
                product_id: '',
                unit_id: '',
                quantity: 1,
                unit_cost: 0,
                note: '',
                pickers: {
                    ingredient: pickerState(),
                    product: pickerState(),
                    unit: pickerState()
                }
            };
        }

        var initial = (config.initial && config.initial.length ? config.initial : [{}]).map(function (row) {
            var line = blank(row.item_type || 'ingredient');
            line.ingredient_id = row.ingredient_id ? Number(row.ingredient_id) : '';
            line.product_id = row.product_id ? Number(row.product_id) : '';
            line.unit_id = row.unit_id ? Number(row.unit_id) : '';
            line.quantity = row.quantity !== undefined && row.quantity !== '' ? Number(row.quantity) : 1;
            line.unit_cost = row.unit_cost !== undefined && row.unit_cost !== '' ? Number(row.unit_cost) : 0;
            line.note = row.note || '';
            return line;
        });

        return {
            lines: initial,
            ingredients: ingredients,
            products: products,
            withCost: withCost,

            init: function () {
                var self = this;

                this.lines.forEach(function (line) {
                    self.refreshLabels(line);
                });
            },

            /* ------------------------------------------------ Dòng hàng */

            addLine: function (type) {
                this.lines.push(blank(type));
            },

            removeLine: function (index) {
                if (this.lines.length === 1) {
                    return;
                }

                this.lines.splice(index, 1);
            },

            onTypeChange: function (line) {
                line.ingredient_id = '';
                line.product_id = '';
                line.unit_id = '';
                line.unit_cost = 0;

                FIELDS.forEach(function (field) {
                    resetPicker(line, field);
                });
            },

            /* ------------------------------------------------ Dữ liệu nguồn */

            ingredientFor: function (line) {
                var id = Number(line.ingredient_id);

                if (! id) {
                    return null;
                }

                return this.ingredients.find(function (item) {
                    return item.id === id;
                }) || null;
            },

            productFor: function (line) {
                var id = Number(line.product_id);

                if (! id) {
                    return null;
                }

                return this.products.find(function (item) {
                    return item.id === id;
                }) || null;
            },

            unitOptions: function (line) {
                var ingredient = this.ingredientFor(line);

                if (! ingredient || ! ingredient.units) {
                    return [];
                }

                return ingredient.units;
            },

            unitsFor: function (line) {
                return this.unitOptions(line);
            },

            optionsFor: function (line, field) {
                if (field === 'ingredient') {
                    return this.ingredients;
                }

                if (field === 'product') {
                    return this.products;
                }

                return this.unitOptions(line);
            },

            labelFor: function (line, field, id) {
                var wanted = Number(id);

                if (! wanted) {
                    return '';
                }

                if (field === 'unit') {
                    var unit = this.unitOptions(line).find(function (item) {
                        return Number(item.id) === wanted;
                    });

                    return unit ? unit.symbol : '';
                }

                var source = field === 'ingredient' ? this.ingredients : this.products;
                var found = source.find(function (item) {
                    return Number(item.id) === wanted;
                });

                if (! found) {
                    return '';
                }

                return found.name + (found.code ? ' (' + found.code + ')' : '');
            },

            /** Cập nhật lại chữ trong ô chọn theo id đang lưu (khi mở lại form có lỗi). */
            refreshLabels: function (line) {
                if (line.item_type === 'ingredient' && line.ingredient_id && ! line.unit_id) {
                    this.applyDefaultUnit(line);
                }

                line.pickers.ingredient.q = this.labelFor(line, 'ingredient', line.ingredient_id);
                line.pickers.product.q = this.labelFor(line, 'product', line.product_id);
                line.pickers.unit.q = this.labelFor(line, 'unit', line.unit_id);
            },

            /* ------------------------------------------------ Tìm kiếm */

            fieldNoun: function (field) {
                if (field === 'ingredient') {
                    return 'nguyên liệu';
                }

                return field === 'product' ? 'sản phẩm' : 'đơn vị';
            },

            buildResults: function (line, field) {
                var state = line.pickers[field];
                var query = state.typing ? normalize(state.q) : '';
                var list;

                if (query === '') {
                    list = this.optionsFor(line, field).slice();
                } else {
                    list = this.optionsFor(line, field).filter(function (item) {
                        return item._search.indexOf(query) !== -1;
                    });

                    if (field !== 'unit') {
                        // Ưu tiên mục bắt đầu bằng từ khóa, sau đó theo tên A→Z.
                        list.sort(function (a, b) {
                            var aStart = a._search.indexOf(query) === 0 ? 0 : 1;
                            var bStart = b._search.indexOf(query) === 0 ? 0 : 1;

                            if (aStart !== bStart) {
                                return aStart - bStart;
                            }

                            return a.name.localeCompare(b.name, 'vi');
                        });
                    }
                }

                state.total = list.length;
                state.list = list.slice(0, RESULT_LIMIT);
                state.hl = 0;

                // Mở danh sách khi chưa gõ: đặt highlight đúng dòng đang chọn.
                if (! state.typing) {
                    var selectedId = Number(line[field + '_id']);
                    var selectedIndex = state.list.findIndex(function (item) {
                        return Number(item.id) === selectedId;
                    });

                    if (selectedIndex > -1) {
                        state.hl = selectedIndex;
                    }
                }
            },

            openPicker: function (line, field, element) {
                var self = this;
                var state = line.pickers[field];

                // Mỗi lúc chỉ mở một menu để tránh chồng lên nhau.
                this.lines.forEach(function (other) {
                    FIELDS.forEach(function (key) {
                        if (other === line && key === field) {
                            return;
                        }

                        var otherState = other.pickers[key];

                        if (otherState.open && ! otherState.typing) {
                            self.closePicker(other, key);
                        }
                    });
                });

                state.open = true;
                state.hl = 0;

                if (! state.typing) {
                    this.buildResults(line, field);
                }

                this.$nextTick(function () {
                    var wrap = element && element.closest ? element.closest('.st-pick') : null;
                    var option = wrap ? wrap.querySelector('.st-pick__opt.is-selected') : null;

                    if (option && option.scrollIntoView) {
                        option.scrollIntoView({ block: 'nearest' });
                    }
                });
            },

            closePicker: function (line, field) {
                var state = line.pickers[field];

                state.typing = false;
                state.open = false;
                state.hl = 0;
                state.list = [];
                state.total = 0;
                state.q = this.labelFor(line, field, line[field + '_id']);
            },

            searchPicker: function (line, field, event) {
                var state = line.pickers[field];

                // Đọc thẳng từ event: x-model chưa chắc đã ghi giá trị mới.
                state.q = event && event.target ? event.target.value : state.q;
                state.typing = true;
                state.open = true;

                this.buildResults(line, field);
            },

            choosePicker: function (line, field, item) {
                if (! item) {
                    return;
                }

                line[field + '_id'] = Number(item.id);

                var state = line.pickers[field];
                state.q = this.labelFor(line, field, item.id);
                state.typing = false;
                state.open = false;
                state.hl = 0;
                state.list = [];
                state.total = 0;

                if (field === 'ingredient') {
                    this.applyDefaultUnit(line);
                }
            },

            chooseHighlighted: function (line, field) {
                var state = line.pickers[field];

                if (! state.open) {
                    this.openPicker(line, field);
                    return;
                }

                var item = state.list[state.hl] || state.list[0];

                if (item) {
                    this.choosePicker(line, field, item);
                }
            },

            moveHighlight: function (line, field, delta, element) {
                var state = line.pickers[field];

                if (! state.open) {
                    this.openPicker(line, field);
                    return;
                }

                if (! state.list.length) {
                    return;
                }

                var total = state.list.length;
                state.hl = (Number(state.hl) + delta + total) % total;

                var index = state.hl;

                this.$nextTick(function () {
                    var wrap = element && element.closest ? element.closest('.st-pick') : null;
                    var options = wrap ? wrap.querySelectorAll('.st-pick__opt') : [];
                    var option = options[index];

                    if (option && option.scrollIntoView) {
                        option.scrollIntoView({ block: 'nearest' });
                    }
                });
            },

            clearPicker: function (line, field, element) {
                line[field + '_id'] = '';

                if (field === 'ingredient') {
                    line.unit_id = '';
                    resetPicker(line, 'unit');
                }

                var state = line.pickers[field];
                resetPicker(line, field);
                state.typing = true;
                state.open = true;

                this.buildResults(line, field);

                // Giữ focus trong ô tìm kiếm để gõ tiếp ngay.
                if (element && element.closest) {
                    var wrap = element.closest('.st-pick');
                    var input = wrap ? wrap.querySelector('.st-pick__input') : null;

                    if (input) {
                        input.focus();
                    }
                }
            },

            /* ------------------------------------------------ Đơn vị / quy đổi */

            applyDefaultUnit: function (line) {
                var units = this.unitOptions(line);
                var exists = units.some(function (unit) {
                    return Number(unit.id) === Number(line.unit_id);
                });

                if (! exists) {
                    line.unit_id = units.length ? Number(units[0].id) : '';
                }

                line.pickers.unit.q = this.labelFor(line, 'unit', line.unit_id);
            },

            onIngredientChange: function (line) {
                this.applyDefaultUnit(line);
            },

            unitFor: function (line) {
                var unitId = Number(line.unit_id);

                return this.unitOptions(line).find(function (unit) {
                    return Number(unit.id) === unitId;
                }) || null;
            },

            unitFactor: function (line) {
                var unit = this.unitFor(line);

                return unit ? Number(unit.factor || 1) : 1;
            },

            unitMeta: function (line, unit) {
                var ingredient = this.ingredientFor(line);
                var factor = Number(unit.factor) || 1;
                var parts = [];

                if (unit.name && normalize(unit.name) !== normalize(unit.symbol)) {
                    parts.push(unit.name);
                }

                if (! unit.is_base && factor !== 1 && ingredient) {
                    parts.push('1 ' + unit.symbol + ' = ' + this.number(factor) + ' ' + ingredient.base_unit);
                }

                return parts.join(' · ');
            },

            baseLabel: function (line) {
                var ingredient = this.ingredientFor(line);

                if (! ingredient) {
                    return '';
                }

                var total = (Number(line.quantity) || 0) * this.unitFactor(line);

                return this.number(total) + ' ' + ingredient.base_unit;
            },

            currentStock: function (line) {
                if (line.item_type === 'product') {
                    var product = this.productFor(line);

                    return product ? this.number(product.stock) + ' phần' : '';
                }

                var ingredient = this.ingredientFor(line);

                return ingredient ? this.number(ingredient.stock) + ' ' + ingredient.base_unit : '';
            },

            stockHint: function (item) {
                return 'tồn ' + this.number(item.stock) + ' ' + item.base_unit;
            },

            productStockHint: function (item) {
                return 'tồn ' + this.number(item.stock) + ' phần';
            },

            /* ------------------------------------------------ Tiền */

            lineTotal: function (line) {
                return (Number(line.quantity) || 0) * (Number(line.unit_cost) || 0);
            },

            totalAmount: function () {
                var self = this;

                return this.lines.reduce(function (sum, line) {
                    return sum + self.lineTotal(line);
                }, 0);
            },

            number: function (value) {
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 4 }).format(Number(value) || 0);
            },

            money: function (value) {
                return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(Number(value) || 0) + 'đ';
            }
        };
    };
})();

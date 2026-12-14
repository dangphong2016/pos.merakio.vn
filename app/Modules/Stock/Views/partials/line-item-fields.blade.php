{{-- Hai trường chọn hàng của một dòng phiếu kho: hàng hóa (nguyên liệu / sản phẩm)
     và đơn vị. Dùng bên trong <template x-for="(line, index) in lines"> nên mọi
     binding tham chiếu biến Alpine `line`/`index`. Logic nằm ở assets/js/stock-lines.js. --}}

<div class="st-line__field st-line__item-field">
    <label x-text="line.item_type === 'product' ? 'Sản phẩm' : 'Nguyên liệu'"></label>

    <template x-if="line.item_type === 'ingredient'">
        <div class="st-pick" :class="{ 'is-open': line.pickers.ingredient.open }"
             x-on:click.outside="closePicker(line, 'ingredient')">
            <div class="st-pick__field">
                <i class="bi bi-search st-pick__icon" aria-hidden="true"></i>
                <input type="text" class="form-control st-pick__input"
                       x-model="line.pickers.ingredient.q"
                       x-on:focus="openPicker(line, 'ingredient', $el)"
                       x-on:click="openPicker(line, 'ingredient', $el)"
                       x-on:input="searchPicker(line, 'ingredient', $event)"
                       x-on:keydown.arrow-down.prevent="moveHighlight(line, 'ingredient', 1, $el)"
                       x-on:keydown.arrow-up.prevent="moveHighlight(line, 'ingredient', -1, $el)"
                       x-on:keydown.enter.prevent="chooseHighlighted(line, 'ingredient')"
                       x-on:keydown.escape.prevent="closePicker(line, 'ingredient')"
                       x-on:keydown.tab="closePicker(line, 'ingredient')"
                       placeholder="Tên hoặc mã nguyên liệu…"
                       autocomplete="off" spellcheck="false"
                       role="combobox" aria-autocomplete="list"
                       :aria-expanded="line.pickers.ingredient.open ? 'true' : 'false'">
                <button type="button" class="st-pick__clear"
                        x-show="line.pickers.ingredient.q !== ''"
                        x-on:click="clearPicker(line, 'ingredient', $el)"
                        x-on:mousedown.prevent tabindex="-1" title="Bỏ chọn nguyên liệu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <input type="hidden" :name="'lines[' + index + '][ingredient_id]'" :value="line.ingredient_id">

            <div class="st-pick__menu" x-show="line.pickers.ingredient.open" x-cloak>
                <div class="st-pick__head">
                    <span x-text="line.pickers.ingredient.typing ? 'Kết quả tìm kiếm' : 'Chọn nguyên liệu'"></span>
                    <span x-text="line.pickers.ingredient.total + ' nguyên liệu'"></span>
                </div>

                <template x-for="(item, optionIndex) in line.pickers.ingredient.list" :key="item.id">
                    <button type="button" class="st-pick__opt"
                            :class="{ 'is-active': optionIndex === line.pickers.ingredient.hl, 'is-selected': Number(line.ingredient_id) === Number(item.id) }"
                            x-on:mousedown.prevent="choosePicker(line, 'ingredient', item)"
                            x-on:mouseenter="line.pickers.ingredient.hl = optionIndex">
                        <span class="st-pick__opt-main">
                            <span class="st-pick__opt-name" x-text="item.name"></span>
                            <span class="st-pick__opt-code" x-text="item.code"></span>
                        </span>
                        <span class="st-pick__opt-meta">
                            <span x-text="item.group"></span>
                            <span class="st-pick__opt-stock" x-text="stockHint(item)"></span>
                        </span>
                    </button>
                </template>

                <div class="st-pick__empty" x-show="line.pickers.ingredient.list.length === 0">
                    <i class="bi bi-search"></i>
                    <span x-show="line.pickers.ingredient.typing && line.pickers.ingredient.q !== ''"
                          x-text="'Không tìm thấy nguyên liệu khớp “' + line.pickers.ingredient.q + '”.'"></span>
                    <span x-show="! line.pickers.ingredient.typing || line.pickers.ingredient.q === ''">
                        Chưa có nguyên liệu nào.
                        <a href="{{ route('admin.ingredients.create') }}" target="_blank" rel="noopener">Tạo nguyên liệu</a>.
                    </span>
                </div>

                <div class="st-pick__more"
                     x-show="line.pickers.ingredient.list.length > 0 && line.pickers.ingredient.total > line.pickers.ingredient.list.length"
                     x-text="'Đang hiển thị ' + line.pickers.ingredient.list.length + '/' + line.pickers.ingredient.total + ' — nhập thêm để thu hẹp'"></div>
            </div>
        </div>
    </template>

    <template x-if="line.item_type === 'product'">
        <div class="st-pick" :class="{ 'is-open': line.pickers.product.open }"
             x-on:click.outside="closePicker(line, 'product')">
            <div class="st-pick__field">
                <i class="bi bi-search st-pick__icon" aria-hidden="true"></i>
                <input type="text" class="form-control st-pick__input"
                       x-model="line.pickers.product.q"
                       x-on:focus="openPicker(line, 'product', $el)"
                       x-on:click="openPicker(line, 'product', $el)"
                       x-on:input="searchPicker(line, 'product', $event)"
                       x-on:keydown.arrow-down.prevent="moveHighlight(line, 'product', 1, $el)"
                       x-on:keydown.arrow-up.prevent="moveHighlight(line, 'product', -1, $el)"
                       x-on:keydown.enter.prevent="chooseHighlighted(line, 'product')"
                       x-on:keydown.escape.prevent="closePicker(line, 'product')"
                       x-on:keydown.tab="closePicker(line, 'product')"
                       placeholder="Tên hoặc mã sản phẩm…"
                       autocomplete="off" spellcheck="false"
                       role="combobox" aria-autocomplete="list"
                       :aria-expanded="line.pickers.product.open ? 'true' : 'false'">
                <button type="button" class="st-pick__clear"
                        x-show="line.pickers.product.q !== ''"
                        x-on:click="clearPicker(line, 'product', $el)"
                        x-on:mousedown.prevent tabindex="-1" title="Bỏ chọn sản phẩm">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <input type="hidden" :name="'lines[' + index + '][product_id]'" :value="line.product_id">

            <div class="st-pick__menu" x-show="line.pickers.product.open" x-cloak>
                <div class="st-pick__head">
                    <span x-text="line.pickers.product.typing ? 'Kết quả tìm kiếm' : 'Chọn sản phẩm'"></span>
                    <span x-text="line.pickers.product.total + ' sản phẩm'"></span>
                </div>

                <template x-for="(item, optionIndex) in line.pickers.product.list" :key="item.id">
                    <button type="button" class="st-pick__opt"
                            :class="{ 'is-active': optionIndex === line.pickers.product.hl, 'is-selected': Number(line.product_id) === Number(item.id) }"
                            x-on:mousedown.prevent="choosePicker(line, 'product', item)"
                            x-on:mouseenter="line.pickers.product.hl = optionIndex">
                        <span class="st-pick__opt-main">
                            <span class="st-pick__opt-name" x-text="item.name"></span>
                            <span class="st-pick__opt-code" x-text="item.code"></span>
                        </span>
                        <span class="st-pick__opt-meta">
                            <span x-text="productStockHint(item)"></span>
                        </span>
                    </button>
                </template>

                <div class="st-pick__empty" x-show="line.pickers.product.list.length === 0">
                    <i class="bi bi-search"></i>
                    <span x-show="line.pickers.product.typing && line.pickers.product.q !== ''"
                          x-text="'Không tìm thấy sản phẩm khớp “' + line.pickers.product.q + '”.'"></span>
                    <span x-show="! line.pickers.product.typing || line.pickers.product.q === ''">
                        Chưa có sản phẩm bán trực tiếp nào.
                    </span>
                </div>

                <div class="st-pick__more"
                     x-show="line.pickers.product.list.length > 0 && line.pickers.product.total > line.pickers.product.list.length"
                     x-text="'Đang hiển thị ' + line.pickers.product.list.length + '/' + line.pickers.product.total + ' — nhập thêm để thu hẹp'"></div>
            </div>
        </div>
    </template>
</div>

<div class="st-line__field st-line__unit-field">
    <label>Đơn vị</label>

    <template x-if="line.item_type === 'ingredient'">
        <div class="st-pick" :class="{ 'is-open': line.pickers.unit.open }"
             x-on:click.outside="closePicker(line, 'unit')">
            <div class="st-pick__field">
                <input type="text" class="form-control st-pick__input st-pick__input--plain"
                       x-model="line.pickers.unit.q"
                       x-on:focus="openPicker(line, 'unit', $el)"
                       x-on:click="openPicker(line, 'unit', $el)"
                       x-on:input="searchPicker(line, 'unit', $event)"
                       x-on:keydown.arrow-down.prevent="moveHighlight(line, 'unit', 1, $el)"
                       x-on:keydown.arrow-up.prevent="moveHighlight(line, 'unit', -1, $el)"
                       x-on:keydown.enter.prevent="chooseHighlighted(line, 'unit')"
                       x-on:keydown.escape.prevent="closePicker(line, 'unit')"
                       x-on:keydown.tab="closePicker(line, 'unit')"
                       placeholder="Đơn vị"
                       autocomplete="off" spellcheck="false"
                       role="combobox" aria-autocomplete="list"
                       :aria-expanded="line.pickers.unit.open ? 'true' : 'false'">
            </div>

            <input type="hidden" :name="'lines[' + index + '][unit_id]'" :value="line.unit_id">

            <div class="st-pick__menu st-pick__menu--compact" x-show="line.pickers.unit.open" x-cloak>
                <div class="st-pick__head">
                    <span x-text="line.pickers.unit.typing ? 'Kết quả tìm kiếm' : 'Chọn đơn vị'"></span>
                    <span x-text="line.pickers.unit.total + ' đơn vị'"></span>
                </div>

                <template x-for="(item, optionIndex) in line.pickers.unit.list" :key="item.id">
                    <button type="button" class="st-pick__opt"
                            :class="{ 'is-active': optionIndex === line.pickers.unit.hl, 'is-selected': Number(line.unit_id) === Number(item.id) }"
                            x-on:mousedown.prevent="choosePicker(line, 'unit', item)"
                            x-on:mouseenter="line.pickers.unit.hl = optionIndex">
                        <span class="st-pick__opt-main">
                            <span class="st-pick__opt-name" x-text="item.symbol"></span>
                        </span>
                        <span class="st-pick__opt-meta">
                            <span x-text="unitMeta(line, item)"></span>
                        </span>
                    </button>
                </template>

                <div class="st-pick__empty" x-show="line.pickers.unit.list.length === 0">
                    <i class="bi bi-rulers"></i>
                    <span x-show="line.ingredient_id">Không có đơn vị phù hợp.</span>
                    <span x-show="! line.ingredient_id">Chọn nguyên liệu trước để xem đơn vị.</span>
                </div>

                <div class="st-pick__more"
                     x-show="line.pickers.unit.list.length > 0 && line.pickers.unit.total > line.pickers.unit.list.length"
                     x-text="'Đang hiển thị ' + line.pickers.unit.list.length + '/' + line.pickers.unit.total + ' — nhập thêm để thu hẹp'"></div>
            </div>
        </div>
    </template>

    <template x-if="line.item_type === 'product'">
        <input type="text" class="form-control" value="phần" readonly>
    </template>
</div>

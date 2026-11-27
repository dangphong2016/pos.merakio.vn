{{-- Bảng phím tắt dùng chung cho sơ đồ bàn & màn hình gọi món.
     Cần component Alpine cha có: shortcutsOpen (bool) và shortcutRows (array). --}}
<div class="modal fade" :class="{ 'show d-block': shortcutsOpen }" x-show="shortcutsOpen" x-cloak
     style="background:rgba(20,19,18,.55)" @click.self="shortcutsOpen = false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0"><i class="bi bi-keyboard me-1"></i> Phím tắt quầy thu ngân</h5>
                    <div class="text-muted" style="font-size:14px">Dùng bàn phím để thao tác nhanh, không cần rời tay khỏi máy.</div>
                </div>
                <button type="button" class="btn-close" @click="shortcutsOpen = false" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <div class="shortcut-list">
                    <template x-for="row in shortcutRows" :key="row.label">
                        <div class="shortcut-row">
                            <span class="shortcut-row__keys">
                                <template x-for="k in row.keys" :key="k">
                                    <kbd x-text="k"></kbd>
                                </template>
                            </span>
                            <span class="shortcut-row__label" x-text="row.label"></span>
                        </div>
                    </template>
                </div>
                <div class="form-text mt-3">
                    Phím <kbd>+</kbd> / <kbd>−</kbd> ở cụm numpad cũng dùng được. Nhấn <kbd>?</kbd> để mở lại bảng này.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-soft" @click="shortcutsOpen = false">Đóng</button>
            </div>
        </div>
    </div>
</div>

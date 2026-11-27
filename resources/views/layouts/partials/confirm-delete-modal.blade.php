{{--
    Popup xác nhận xoá dùng chung — đồng bộ thiết kế với modal "Duyệt hoàn tiền".
    Gắn cho nút [data-confirm-delete] các data-* sau:
      data-action  (bắt buộc) URL xử lý DELETE
      data-name    tên đối tượng (hiện lớn ở hero)
      data-code    mã đối tượng (dòng meta, tuỳ chọn)
      data-meta    mô tả thêm (dòng meta, tuỳ chọn)
      data-title   tiêu đề popup (mặc định "Xoá <name>?")
      data-note    ghi chú (mặc định "Thao tác này không thể hoàn tác.")
      data-warn    cảnh báo thêm (khối vàng, tuỳ chọn)
--}}
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered confirm-modal">
        <div class="modal-content confirm-sheet">
            <form method="POST" action="" id="confirmDeleteForm">
                @csrf
                @method('DELETE')
                <div class="confirm-hero confirm-hero--danger">
                    <span class="confirm-hero__icon" aria-hidden="true">
                        <i class="bi bi-trash3" style="font-size:28px"></i>
                    </span>
                    <div class="confirm-hero__code" id="confirmDeleteName">—</div>
                    <div class="confirm-hero__meta">
                        <span id="confirmDeleteCode">—</span>
                        <span class="confirm-hero__dot">·</span>
                        <span id="confirmDeleteMeta">—</span>
                    </div>
                    <span class="confirm-hero__badge status--danger">
                        <span class="status-dot__bullet" aria-hidden="true"></span>
                        <span>Sắp xoá</span>
                    </span>
                </div>

                <div class="confirm-body">
                    <h5 class="confirm-title" id="confirmDeleteTitle">Xoá mục này?</h5>
                    <p class="confirm-text" id="confirmDeleteText">
                        Mục này sẽ bị xoá khỏi hệ thống.
                    </p>

                    <div class="confirm-note">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span id="confirmDeleteNote">Thao tác này không thể hoàn tác.</span>
                    </div>

                    <div class="confirm-note confirm-note--warn" id="confirmDeleteWarnBox" hidden>
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span id="confirmDeleteWarn"></span>
                    </div>
                </div>

                <div class="modal-footer confirm-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Huỷ
                    </button>
                    <button type="submit" class="btn btn-danger" id="confirmDeleteSubmit">
                        <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Xoá vĩnh viễn
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                var modalEl = document.getElementById('confirmDeleteModal');
                if (!modalEl) {
                    return;
                }

                var form = document.getElementById('confirmDeleteForm');
                var fields = {
                    name: document.getElementById('confirmDeleteName'),
                    code: document.getElementById('confirmDeleteCode'),
                    meta: document.getElementById('confirmDeleteMeta'),
                    title: document.getElementById('confirmDeleteTitle'),
                    text: document.getElementById('confirmDeleteText'),
                    note: document.getElementById('confirmDeleteNote'),
                    warnBox: document.getElementById('confirmDeleteWarnBox'),
                    warn: document.getElementById('confirmDeleteWarn')
                };

                document.addEventListener('click', function (event) {
                    var trigger = event.target.closest('[data-confirm-delete]');
                    if (!trigger) {
                        return;
                    }

                    event.preventDefault();

                    var name = trigger.dataset.name || 'mục này';

                    form.action = trigger.dataset.action || '';
                    fields.name.textContent = name;
                    fields.code.textContent = trigger.dataset.code || '—';
                    fields.meta.textContent = trigger.dataset.meta || '—';
                    fields.title.textContent = trigger.dataset.title || ('Xoá ' + name + '?');
                    fields.text.textContent = trigger.dataset.text
                        || ('“' + name + '” sẽ bị xoá khỏi hệ thống. Dữ liệu liên quan không còn truy cập được.');
                    fields.note.textContent = trigger.dataset.note || 'Thao tác này không thể hoàn tác.';

                    var warn = trigger.dataset.warn || '';
                    fields.warn.textContent = warn;
                    fields.warnBox.hidden = warn === '';

                    if (window.bootstrap) {
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                });

                if (window.bootstrap) {
                    modalEl.addEventListener('shown.bs.modal', function () {
                        var submit = document.getElementById('confirmDeleteSubmit');
                        if (submit) {
                            submit.focus();
                        }
                    });
                }
            })();
        </script>
    @endpush
@endonce

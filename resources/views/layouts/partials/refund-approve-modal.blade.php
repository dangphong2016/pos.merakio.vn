{{--
    Popup xác nhận duyệt hoàn tiền — đồng bộ thiết kế với modal "Mở bàn & tạo đơn" ở màn POS.
    Mở bằng các nút [data-refund-approve]; form thật nằm trong modal để tránh submit nhầm.
--}}
<div class="modal fade" id="refundApproveModal" tabindex="-1" aria-labelledby="refundApproveTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered confirm-modal">
        <div class="modal-content confirm-sheet">
            <form method="POST" action="" id="refundApproveForm">
                @csrf
                <div class="confirm-hero confirm-hero--occupied">
                    <span class="confirm-hero__icon" aria-hidden="true">
                        <i class="bi bi-arrow-counterclockwise" style="font-size:28px"></i>
                    </span>
                    <div class="confirm-hero__code" id="refundApproveCode">—</div>
                    <div class="confirm-hero__meta">
                        <span id="refundApproveOrder">—</span>
                        <span class="confirm-hero__dot">•</span>
                        <span id="refundApproveTable">—</span>
                    </div>
                    <span class="confirm-hero__badge status--occupied">
                        <span class="status-dot__bullet" aria-hidden="true"></span>
                        <span>Chờ duyệt</span>
                    </span>
                </div>

                <div class="confirm-body">
                    <h5 class="confirm-title" id="refundApproveTitle">
                        Duyệt hoàn <span id="refundApproveAmount">—</span>?
                    </h5>
                    <p class="confirm-text">
                        Yêu cầu do <strong id="refundApproveRequester">—</strong> lập,
                        hoàn qua <span id="refundApproveMethod">—</span>.
                    </p>

                    <div class="confirm-note">
                        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
                        <span>Lý do: <strong id="refundApproveReason">—</strong></span>
                    </div>

                    <div class="confirm-note confirm-note--warn">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span>Sau khi duyệt, đơn gốc được đánh dấu <strong>đã hoàn tiền</strong> và ghi vào nhật ký. Thao tác không thể hoàn tác.</span>
                    </div>
                </div>

                <div class="modal-footer confirm-footer">
                    <button type="button" class="btn btn-soft" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Hủy
                    </button>
                    <button type="submit" class="btn btn-brand" id="refundApproveSubmit">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Duyệt hoàn tiền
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
                var modalEl = document.getElementById('refundApproveModal');
                if (!modalEl) {
                    return;
                }

                var form = document.getElementById('refundApproveForm');
                var fields = {
                    code: document.getElementById('refundApproveCode'),
                    order: document.getElementById('refundApproveOrder'),
                    table: document.getElementById('refundApproveTable'),
                    amount: document.getElementById('refundApproveAmount'),
                    requester: document.getElementById('refundApproveRequester'),
                    method: document.getElementById('refundApproveMethod'),
                    reason: document.getElementById('refundApproveReason')
                };

                document.addEventListener('click', function (event) {
                    var trigger = event.target.closest('[data-refund-approve]');
                    if (!trigger) {
                        return;
                    }

                    form.action = trigger.dataset.action || '';
                    fields.code.textContent = trigger.dataset.code || '—';
                    fields.order.textContent = trigger.dataset.order || '—';
                    fields.table.textContent = trigger.dataset.table || '—';
                    fields.amount.textContent = trigger.dataset.amount || '—';
                    fields.requester.textContent = trigger.dataset.requester || '—';
                    fields.method.textContent = trigger.dataset.method || '—';
                    fields.reason.textContent = trigger.dataset.reason || '—';

                    if (window.bootstrap) {
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                });

                if (window.bootstrap) {
                    modalEl.addEventListener('shown.bs.modal', function () {
                        var submit = document.getElementById('refundApproveSubmit');
                        if (submit) {
                            submit.focus();
                        }
                    });
                }
            })();
        </script>
    @endpush
@endonce

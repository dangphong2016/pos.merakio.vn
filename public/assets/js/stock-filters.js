/* Hành vi dùng chung cho thanh lọc module Kho: tự lọc, debounce, xóa nhanh, URL gọn. */
(function () {
    'use strict';

    function initFilterForm(form) {
        var searchInput = form.querySelector('[data-filter-search]');
        var clearButton = form.querySelector('[data-filter-clear]');
        var submitTimer = null;
        var isComposing = false;

        function pruneForm() {
            Array.prototype.forEach.call(form.elements, function (field) {
                if (!field.name || field.type === 'submit' || field.type === 'button') return;

                if (field.type === 'radio') {
                    if (field.value === '') field.disabled = true;
                    return;
                }

                var value = (field.value || '').trim();
                var fallback = field.getAttribute('data-default-value');

                if (fallback !== null) {
                    field.disabled = value === fallback;
                } else {
                    field.disabled = value === '';
                }
            });
        }

        function submitFilters() {
            clearTimeout(submitTimer);
            pruneForm();
            form.classList.add('is-loading');
            form.submit();
        }

        function scheduleSearch() {
            if (isComposing) return;
            clearTimeout(submitTimer);
            submitTimer = setTimeout(submitFilters, 550);
        }

        Array.prototype.forEach.call(form.querySelectorAll('[data-auto-submit]'), function (control) {
            control.addEventListener('change', function () {
                submitFilters();
            });
        });

        if (searchInput) {
            searchInput.addEventListener('compositionstart', function () {
                isComposing = true;
            });

            searchInput.addEventListener('compositionend', function () {
                isComposing = false;
                scheduleSearch();
            });

            searchInput.addEventListener('input', function () {
                if (clearButton) clearButton.hidden = searchInput.value === '';
                scheduleSearch();
            });

            searchInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    submitFilters();
                }

                if (event.key === 'Escape' && searchInput.value !== '') {
                    event.preventDefault();
                    searchInput.value = '';
                    if (clearButton) clearButton.hidden = true;
                    submitFilters();
                }
            });

            // Sau khi lọc lại trang, đặt con trỏ cuối ô tìm kiếm để gõ tiếp.
            if (searchInput.value !== '' && window.matchMedia('(min-width: 768px)').matches) {
                searchInput.focus();
                var end = searchInput.value.length;
                searchInput.setSelectionRange(end, end);
            }
        }

        if (clearButton) {
            clearButton.addEventListener('click', function () {
                if (!searchInput) return;
                searchInput.value = '';
                clearButton.hidden = true;
                submitFilters();
            });
        }

        form.addEventListener('submit', function () {
            pruneForm();
            form.classList.add('is-loading');
        });

        // Khi quay lại bằng Back/Forward, bỏ trạng thái disabled đã dùng để làm gọn URL.
        window.addEventListener('pageshow', function () {
            Array.prototype.forEach.call(form.elements, function (field) {
                field.disabled = false;
            });
        });
    }

    function boot() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-stock-filter]'), initFilterForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

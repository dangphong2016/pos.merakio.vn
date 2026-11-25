/* Ca làm việc – quầy kiểm đếm tiền & tiện ích UI */
(function () {
    'use strict';

    var VND = new Intl.NumberFormat('vi-VN');

    window.shiftMoney = function (value) {
        return VND.format(Math.round(Number(value) || 0)) + 'đ';
    };

    window.cashCounter = function (denoms, options) {
        options = options || {};
        var qty = {};
        denoms.forEach(function (d) { qty[d] = 0; });

        return {
            denoms: denoms,
            qty: qty,
            note: '',
            get total() {
                return this.denoms.reduce(function (sum, d) {
                    return sum + d * (Number(this.qty[d]) || 0);
                }.bind(this), 0);
            },
            get totalText() {
                return window.shiftMoney(this.total);
            },
            get notes() {
                return this.denoms.reduce(function (sum, d) {
                    return sum + (Number(this.qty[d]) || 0);
                }.bind(this), 0);
            },
            get difference() {
                if (options.expected === undefined) return 0;
                return this.total - Number(options.expected || 0);
            },
            get differenceText() {
                return window.shiftMoney(this.difference);
            },
            get differenceTone() {
                var d = this.difference;
                if (Math.abs(d) < 1) return 'zero';
                return d > 0 ? 'plus' : 'minus';
            },
            step: function (d, delta) {
                var next = (Number(this.qty[d]) || 0) + delta;
                this.qty[d] = next < 0 ? 0 : next;
            },
            clear: function () {
                var self = this;
                this.denoms.forEach(function (d) { self.qty[d] = 0; });
            },
            fill: function (amount) {
                // Gợi ý phân bổ số tiền theo mệnh giá lớn trước.
                var rest = Math.max(0, Math.round(Number(amount) || 0));
                var self = this;
                this.denoms.forEach(function (d) {
                    var n = Math.floor(rest / d);
                    self.qty[d] = n;
                    rest -= n * d;
                });
            },
        };
    };

    // Đếm thời gian ca đang mở: cập nhật mỗi phút.
    document.addEventListener('DOMContentLoaded', function () {
        var el = document.getElementById('shiftLiveClock');
        if (!el) return;
        var started = el.getAttribute('data-start');
        var start = started ? new Date(started) : null;
        if (!start || isNaN(start.getTime())) return;

        function tick() {
            var mins = Math.max(0, Math.floor((Date.now() - start.getTime()) / 60000));
            var h = Math.floor(mins / 60);
            var m = mins % 60;
            el.textContent = (h > 0 ? h + 'g ' : '') + m + 'p';
        }
        tick();
        setInterval(tick, 30000);
    });
})();

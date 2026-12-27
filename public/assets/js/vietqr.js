/*!
 * POS SieuThiTraSua - dung chuoi payload VietQR (EMVCo Merchant-Presented QR / NAPAS 247)
 * ngay tren trinh duyet, de hop thoai Thanh toan -> Chuyen khoan hien ma dung so tien cua don.
 *
 * PHAI cho ra chuoi giong het App\Modules\Order\Support\VietQr::payload() (PHP):
 *   00 = 01              phien ban payload
 *   01 = 12 | 11         QR dong (co so tien) | QR tinh
 *   38                   00 = A000000727, 01 (00 = BIN ngan hang, 01 = so tai khoan), 02 = QRIBFTTA
 *   53 = 704             VND
 *   54                   so tien (QR dong)
 *   58 = VN
 *   62.08                noi dung chuyen khoan (chi chu, so, dau cach; toi da 25 ky tu)
 *   63                   CRC16-CCITT (0xFFFF, da thuc 0x1021) tinh toi het "6304"
 *
 * API: window.VietQr
 *   payload(amount, bankBin, accountNo, content) -> string|null
 *   content(text) -> string
 *   crc16(data) -> string
 */
(function (root, factory) {
    'use strict';

    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.VietQr = factory();
    }
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    const GUID = 'A000000727';
    const SERVICE_TO_ACCOUNT = 'QRIBFTTA';
    const MAX_CONTENT = 25;

    /** TLV: ma truong (2 ky tu) + do dai (2 chu so) + gia tri. */
    function tlv(id, value) {
        return id + ('0' + value.length).slice(-2) + value;
    }

    /** Bo dau tieng Viet (giong Str::ascii cua Laravel o muc du dung cho ma don). */
    function ascii(text) {
        return String(text || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/Đ/g, 'D');
    }

    /** Noi dung chuyen khoan hop le: chi chu, so va dau cach, toi da 25 ky tu. */
    function content(text) {
        return ascii(text)
            .replace(/[^A-Za-z0-9 ]+/g, '')
            .replace(/\s+/g, ' ')
            .trim()
            .slice(0, MAX_CONTENT);
    }

    /** CRC16-CCITT (khoi tao 0xFFFF, da thuc 0x1021, khong dao bit) - 4 ky tu hex in hoa. */
    function crc16(data) {
        let crc = 0xFFFF;

        for (let i = 0; i < data.length; i++) {
            crc ^= data.charCodeAt(i) << 8;

            for (let bit = 0; bit < 8; bit++) {
                crc = (crc & 0x8000) ? ((crc << 1) ^ 0x1021) : (crc << 1);
                crc &= 0xFFFF;
            }
        }

        return ('0000' + crc.toString(16).toUpperCase()).slice(-4);
    }

    /**
     * Chuoi payload VietQR. amount = 0 => QR tinh (khong so tien).
     * Tra ve null neu BIN / so tai khoan khong hop le.
     */
    function payload(amount, bankBin, accountNo, info) {
        const bin = String(bankBin || '').replace(/\D/g, '');
        const account = String(accountNo || '').replace(/\s+/g, '');
        const value = Math.max(0, Math.round(Number(amount) || 0));

        if (!/^\d{6}$/.test(bin) || account === '' || account.length > 19) {
            return null;
        }

        let data = tlv('00', '01')
            + tlv('01', value > 0 ? '12' : '11')
            + tlv('38', tlv('00', GUID)
                + tlv('01', tlv('00', bin) + tlv('01', account))
                + tlv('02', SERVICE_TO_ACCOUNT))
            + tlv('53', '704');

        if (value > 0) {
            data += tlv('54', String(value));
        }

        data += tlv('58', 'VN');

        const text = content(info);

        if (text !== '') {
            data += tlv('62', tlv('08', text));
        }

        return data + '6304' + crc16(data + '6304');
    }

    return { payload: payload, content: content, crc16: crc16 };
}));

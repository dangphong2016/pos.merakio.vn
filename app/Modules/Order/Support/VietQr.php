<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Models\Order;
use Illuminate\Support\Str;

/**
 * Mã VietQR (EMVCo Merchant-Presented QR / NAPAS 247) in trên hoá đơn.
 *
 * Chuỗi QR là các trường TLV (Tag-Length-Value) theo đúng mẫu do VietQR phát hành:
 *
 *   00 = 01              Phiên bản định dạng payload
 *   01 = 12 | 11         QR động (có số tiền) | QR tĩnh (không số tiền)
 *   38                   Thông tin tài khoản thụ hưởng
 *     00 = A000000727    GUID của NAPAS
 *     01                 00 = mã BIN ngân hàng (6 số), 01 = số tài khoản
 *     02 = QRIBFTTA      Chuyển khoản tới tài khoản (QRIBFTTC: tới thẻ)
 *   53 = 704             Tiền tệ VND
 *   54                   Số tiền (chỉ có ở QR động)
 *   58 = VN              Quốc gia
 *   62.08                Nội dung chuyển khoản (chỉ chữ, số và dấu cách)
 *   63                   CRC16-CCITT (0xFFFF, đa thức 0x1021) tính tới hết "6304"
 *
 * Mẫu đối chiếu (api.vietqr.io/v2/generate, BIN 970415, STK 0011001932418,
 * 120.000đ, nội dung POS-261226-0001):
 *   00020101021238570010A00000072701270006970415011300110019324180208QRIBFTTA
 *   530370454061200005802VN62170813POS26122600016304CCC3
 */
final class VietQr
{
    private const GUID = 'A000000727';

    private const SERVICE_TO_ACCOUNT = 'QRIBFTTA';

    /** Nội dung chuyển khoản tối đa theo chuẩn EMVCo (trường 62.08). */
    private const MAX_CONTENT = 25;

    /**
     * Mã BIN => tên ngân hàng rút gọn, dùng để in tên ngân hàng lên hoá đơn.
     * Nguồn: danh sách ngân hàng VietQR (api.vietqr.io/v2/banks).
     *
     * @var array<string, string>
     */
    private const BANKS = [
        '422589' => 'CIMB',
        '546034' => 'CAKE',
        '546035' => 'Ubank',
        '668888' => 'KBank',
        '963388' => 'Timo',
        '970400' => 'SaigonBank',
        '970403' => 'Sacombank',
        '970405' => 'Agribank',
        '970407' => 'Techcombank',
        '970409' => 'BacABank',
        '970412' => 'PVcomBank',
        '970414' => 'MBV',
        '970415' => 'VietinBank',
        '970416' => 'ACB',
        '970418' => 'BIDV',
        '970419' => 'NCB',
        '970422' => 'MBBank',
        '970423' => 'TPBank',
        '970424' => 'ShinhanBank',
        '970425' => 'ABBANK',
        '970426' => 'MSB',
        '970427' => 'VietABank',
        '970428' => 'NamABank',
        '970429' => 'SCB',
        '970430' => 'PGBank',
        '970431' => 'Eximbank',
        '970432' => 'VPBank',
        '970433' => 'VietBank',
        '970434' => 'IndovinaBank',
        '970436' => 'Vietcombank',
        '970437' => 'HDBank',
        '970438' => 'BaoVietBank',
        '970440' => 'SeABank',
        '970441' => 'VIB',
        '970443' => 'SHB',
        '970444' => 'CBBank',
        '970446' => 'COOPBANK',
        '970448' => 'OCB',
        '970449' => 'LPBank',
        '970452' => 'KienLongBank',
        '970454' => 'VietCapitalBank',
        '970457' => 'Woori',
        '970462' => 'KookminHN',
        '970463' => 'KookminHCM',
        '971022' => 'BaoKim',
        '971025' => 'MoMo',
        '971032' => 'MVAS',
        '971101' => 'ZaloPay',
        '971133' => 'PVcomBank Pay',
    ];

    /**
     * Cấu hình ngân hàng thụ hưởng đang dùng (từ /admin/settings).
     * Trả về null khi chưa điền đủ hoặc sai định dạng.
     *
     * @return array{bin: string, bank_name: ?string, account_no: string, account_name: string}|null
     */
    public static function config(): ?array
    {
        $bin = preg_replace('/\D/', '', (string) setting('vietqr_bank_bin', '')) ?? '';
        $accountNo = preg_replace('/\s+/', '', (string) setting('vietqr_account_no', '')) ?? '';

        if (! preg_match('/^\d{6}$/', $bin) || ! preg_match('/^[A-Za-z0-9]{1,19}$/', $accountNo)) {
            return null;
        }

        return [
            'bin' => $bin,
            'bank_name' => self::bankName($bin),
            'account_no' => $accountNo,
            'account_name' => self::normaliseName((string) setting('vietqr_account_name', '')),
        ];
    }

    /** Tên ngân hàng theo mã BIN, null nếu không có trong danh sách. */
    public static function bankName(string $bin): ?string
    {
        return self::BANKS[$bin] ?? null;
    }

    /** Tên chủ tài khoản: bỏ dấu tiếng Việt, in hoa, gọn khoảng trắng. */
    public static function normaliseName(string $name): string
    {
        $name = preg_replace('/\s+/', ' ', trim(Str::ascii($name))) ?? '';

        return mb_strtoupper($name);
    }

    /** Nội dung chuyển khoản hợp lệ: chỉ chữ, số và dấu cách, tối đa 25 ký tự. */
    public static function content(string $text): string
    {
        $text = preg_replace('/[^A-Za-z0-9 ]+/', '', Str::ascii($text)) ?? '';
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        return substr($text, 0, self::MAX_CONTENT);
    }

    /**
     * Chuỗi payload VietQR. $amount = 0 nghĩa là QR tĩnh (không gắn số tiền).
     * Trả về null nếu mã BIN / số tài khoản không hợp lệ.
     */
    public static function payload(int $amount, string $bankBin, string $accountNo, string $content = ''): ?string
    {
        $bankBin = preg_replace('/\D/', '', $bankBin) ?? '';
        $accountNo = preg_replace('/\s+/', '', $accountNo) ?? '';
        $amount = max(0, $amount);

        if (! preg_match('/^\d{6}$/', $bankBin) || $accountNo === '' || strlen($accountNo) > 19) {
            return null;
        }

        $data = self::tlv('00', '01')
            .self::tlv('01', $amount > 0 ? '12' : '11')
            .self::tlv('38', self::tlv('00', self::GUID)
                .self::tlv('01', self::tlv('00', $bankBin).self::tlv('01', $accountNo))
                .self::tlv('02', self::SERVICE_TO_ACCOUNT))
            .self::tlv('53', '704');

        if ($amount > 0) {
            $data .= self::tlv('54', (string) $amount);
        }

        $data .= self::tlv('58', 'VN');

        $content = self::content($content);

        if ($content !== '') {
            $data .= self::tlv('62', self::tlv('08', $content));
        }

        // CRC tính trên toàn bộ chuỗi phía trước, kể cả "6304".
        return $data.'6304'.self::crc16($data.'6304');
    }

    /** CRC16-CCITT (khởi tạo 0xFFFF, đa thức 0x1021, không đảo bit) — 4 ký tự hex in hoa. */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;

        foreach (str_split($data) as $char) {
            $crc ^= ord($char) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Thông tin VietQR để in trên hoá đơn đã thanh toán.
     * Trả về null khi tắt trong cấu hình, đơn chưa/không còn ở trạng thái đã thanh toán,
     * hoặc chưa điền thông tin ngân hàng thụ hưởng.
     *
     * @return array{payload: string, amount: int, bin: string, bank_name: ?string, account_no: string, account_name: string, content: string}|null
     */
    public static function forOrder(Order $order): ?array
    {
        if (! setting_bool('vietqr_enabled', true)) {
            return null;
        }

        // Chỉ in mã cho đơn đã thu tiền xong (đơn hoàn tiền / huỷ / tạm tính thì không).
        if ($order->status !== Order::STATUS_COMPLETED) {
            return null;
        }

        $config = self::config();
        $amount = (int) round((float) $order->total);

        if ($config === null || $amount <= 0) {
            return null;
        }

        $content = self::content((string) $order->code);
        $payload = self::payload($amount, $config['bin'], $config['account_no'], $content);

        if ($payload === null) {
            return null;
        }

        return [
            'payload' => $payload,
            'amount' => $amount,
            'bin' => $config['bin'],
            'bank_name' => $config['bank_name'],
            'account_no' => $config['account_no'],
            'account_name' => $config['account_name'],
            'content' => $content,
        ];
    }

    private static function tlv(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }
}

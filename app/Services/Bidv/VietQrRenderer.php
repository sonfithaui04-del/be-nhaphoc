<?php

namespace App\Services\Bidv;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

/*
| Dựng chuỗi VietQR (chuẩn EMVCo/Napas 247) và vẽ thành ảnh QR.
| Dùng cho:
|   - Chế độ mô phỏng (mock): tạo QR gắn tài khoản định danh giả để xem trước luồng.
|   - Khi tích hợp thật: BIDV trả về chuỗi QR/ảnh -> chỉ cần vẽ lại (pngDataUri).
| Định dạng đã đối chiếu khớp output thật của VietQR.io (kể cả CRC).
*/
class VietQrRenderer
{
    /**
     * Tạo chuỗi VietQR EMVCo.
     *
     * @param  string   $bankBin    Mã ngân hàng Napas (BIDV = 970418, SHB = 970443).
     * @param  string   $accountNo  Số tài khoản nhận (hoặc TKĐD).
     * @param  int|null $amount      Số tiền VND (null = QR không cố định tiền).
     * @param  string   $content    Nội dung chuyển khoản (nên viết không dấu).
     */
    public function buildEmvco(string $bankBin, string $accountNo, ?int $amount, string $content = ''): string
    {
        // Thông tin tài khoản thụ hưởng (Merchant Account Information, tag 38)
        $mai = $this->tlv('00', 'A000000727')                                   // GUID Napas
             . $this->tlv('01', $this->tlv('00', $bankBin) . $this->tlv('01', $accountNo))
             . $this->tlv('02', 'QRIBFTTA');                                     // dịch vụ chuyển tới tài khoản

        $s  = $this->tlv('00', '01');                     // Payload Format Indicator
        $s .= $this->tlv('01', $amount ? '12' : '11');    // 12 = QR động (cố định tiền), 11 = tĩnh
        $s .= $this->tlv('38', $mai);
        $s .= $this->tlv('53', '704');                    // tiền tệ VND
        if ($amount) {
            $s .= $this->tlv('54', (string) $amount);     // số tiền
        }
        $s .= $this->tlv('58', 'VN');                     // quốc gia
        if ($content !== '') {
            $s .= $this->tlv('62', $this->tlv('08', $content)); // nội dung (Additional Data > Purpose)
        }
        $s .= '6304';                                     // CRC id+len, giá trị tính ngay sau

        return $s . $this->crc16($s);
    }

    /** Vẽ 1 chuỗi thành ảnh QR PNG, trả về data URI (data:image/png;base64,...). */
    public function pngDataUri(string $data, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'scale'           => $scale,
            'outputBase64'    => true,
        ]);

        return (new QRCode($options))->render($data);
    }

    private function tlv(string $id, string $val): string
    {
        return $id . sprintf('%02d', strlen($val)) . $val;
    }

    /** CRC-16/CCITT-FALSE (poly 0x1021, init 0xFFFF) — theo chuẩn EMVCo. */
    private function crc16(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(sprintf('%04X', $crc));
    }
}

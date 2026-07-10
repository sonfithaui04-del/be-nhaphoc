<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| [REFERENCE] Sinh QR thanh toán: ưu tiên SHB (virtual account), fallback VietQR.
| Dựng theo QRService của OASS (generateQR → generateSHBQR → generateVietQR).
|
| ⚠️ Phần gọi API SHB (createAlias) là STUB: cần điền đúng theo TÀI LIỆU API của SHB
|    (payload/endpoint WSO2). Ở đây chỉ dựng khung: auth + ký PEM + tham số.
*/
class ShbService
{
    /**
     * Tạo QR cho 1 khoản thu. Trả về mảng thông tin QR + cập nhật bản ghi Payment.
     */
    public function createQr(Payment $payment): array
    {
        try {
            return $this->generateShbQr($payment);           // ưu tiên SHB
        } catch (\Throwable $e) {
            Log::channel('shb')->error('SHB QR fail, fallback VietQR', ['err' => $e->getMessage()]);
            return $this->generateVietQr($payment);           // fallback QR tĩnh
        }
    }

    /**
     * Gọi SHB tạo số TK định danh (alias) + QR động.
     * TODO: thay phần Http::… bằng đúng contract API SHB (WSO2) từ tài liệu ngân hàng.
     */
    protected function generateShbQr(Payment $payment): array
    {
        $endpoint = rtrim((string) config('shb.domain'), '/').'/…'; // TODO: đúng path create-alias của SHB

        $response = Http::withHeaders([
                'Authorization' => (string) config('shb.authorization_token'),
                // TODO: header ký PEM theo yêu cầu SHB (chữ ký request bằng vju.pem)
            ])
            ->withOptions([
                // Ký/verify PEM 2 chiều
                'cert' => base_path((string) config('shb.vju_pem_file_path')),
                'verify' => base_path((string) config('shb.pem_file_path')),
            ])
            ->timeout(30)
            ->post($endpoint, [
                'accountNo'   => config('shb.account_no'),
                'prefixAlias' => config('shb.prefix_alias'),
                'saleTypeCd'  => config('shb.sale_type_cd'),
                'provinceCd'  => config('shb.province_cd'),
                'amount'      => $payment->amount_expected,
                'billCode'    => $payment->bill_code,
                'description' => $payment->debt_description,
            ]);

        if ($response->failed() || ! $response->json('aliasAccountNo')) {
            throw new \RuntimeException('Failed to generate SHB QR code');
        }

        $data = $response->json();
        $payment->update([
            'alias_account_no'   => $data['aliasAccountNo'] ?? null,
            'alias_account_name' => $data['aliasAccountName'] ?? config('shb.vietqr.account_name'),
            'qr_type'            => 'SHB',
            'path_qr'            => $data['qrImage'] ?? null,   // hoặc lưu file theo config('shb.path_save_qr')
        ]);

        return [
            'qr_type'          => 'SHB',
            'alias_account_no' => $payment->alias_account_no,
            'path_qr'          => $payment->path_qr,
            'bill_code'        => $payment->bill_code,
            'amount'           => $payment->amount_expected,
            'bank_name'        => config('shb.bank_name'),
            'branch_name'      => config('shb.branch_name'),
        ];
    }

    /**
     * VietQR: QR tĩnh dựng bằng URL ảnh (không có webhook → phải gạch nợ tay).
     */
    protected function generateVietQr(Payment $payment): array
    {
        $cfg = config('shb.vietqr');
        $qrUrl = sprintf(
            '%s/%s-%s-%s.png?amount=%d&addInfo=%s&accountName=%s',
            rtrim($cfg['base_url'], '/'),
            $cfg['bank_id'],
            $cfg['account_no'],
            $cfg['template'],
            $payment->amount_expected,
            rawurlencode((string) $payment->bill_code),
            rawurlencode((string) $cfg['account_name']),
        );

        $payment->update(['qr_type' => 'VIETQR', 'path_qr' => $qrUrl]);

        return [
            'qr_type'          => 'VIETQR',
            'alias_account_no' => $cfg['account_no'],
            'path_qr'          => $qrUrl,
            'bill_code'        => $payment->bill_code,
            'amount'           => $payment->amount_expected,
            'bank_name'        => $cfg['bank_name'],
            'branch_name'      => $cfg['branch_name'],
            'note'             => 'QR tĩnh — KHÔNG tự gạch nợ, cần đối soát thủ công',
        ];
    }
}

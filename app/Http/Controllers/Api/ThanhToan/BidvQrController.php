<?php

namespace App\Http\Controllers\Api\ThanhToan;

use App\Http\Controllers\Controller;
use App\Services\Bidv\BidvPaygateClient;
use App\Services\Bidv\VietQrRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/*
| [REFERENCE] Tạo mã VietQR "thu hộ định danh" qua BIDV OpenAPI Paygate.
| 3 chế độ:
|  - mock=1   : dựng QR mô phỏng (TKĐD giả) + vẽ ảnh -> XEM ĐƯỢC NGAY, không cần BIDV.
|  - dry_run=1: chỉ mã hoá + ký rồi trả về request sẽ gửi (KHÔNG gọi BIDV).
|  - mặc định : gọi BIDV thật (cần client_id/secret + KEK + cert BIDV cấp).
| NOTE: các trường trong "Data" phải khớp đặc tả genVietQR của BIDV (bản V1).
*/
class BidvQrController extends Controller
{
    public function __construct(
        private readonly BidvPaygateClient $bidv,
        private readonly VietQrRenderer $qr,
    ) {}

    public function generate(Request $request): JsonResponse
    {
        $v = $request->validate([
            'application_id' => ['required', 'string', 'max:16'],  // dùng làm 'code' (String(16))
            'amount'         => ['required', 'integer', 'min:1000'],
            'content'        => ['nullable', 'string', 'max:500'],
            'name'           => ['nullable', 'string', 'max:50'],   // tên chủ TKĐD
            'account_no'     => ['nullable', 'string'],
            'dry_run'        => ['nullable', 'boolean'],
            'mock'           => ['nullable', 'boolean'],
        ]);

        $accountNo = $v['account_no'] ?? ((config('bidv.va_prefix') ?: '9666') . $v['application_id']);
        $content   = $v['content'] ?? ($v['application_id'] . ' le phi nhap hoc');
        $name      = $v['name'] ?? 'TRUONG DH VIET NHAT';

        // Body genVietQR theo đặc tả BIDV (phẳng): serviceId/code/name/amount/description
        $data = [
            'serviceId'   => (string) config('bidv.service_id'),
            'code'        => $v['application_id'],
            'name'        => $name,
            'amount'      => (string) $v['amount'],
            'description' => $content,
        ];

        try {
            // Chế độ mô phỏng: dựng QR ngay để xem trước (chưa cần BIDV).
            if ($request->boolean('mock')) {
                $emvco = $this->qr->buildEmvco('970418', $accountNo, (int) $v['amount'], $content);

                return response()->json([
                    'mode'       => 'mock',
                    'message'    => 'QR MÔ PHỎNG (tài khoản định danh giả) — thay bằng chuỗi BIDV trả khi go-live.',
                    'bank'       => 'BIDV (970418)',
                    'account_no' => $accountNo,
                    'amount'     => (int) $v['amount'],
                    'content'    => $content,
                    'qr_code'    => $emvco,                         // chuỗi EMVCo
                    'qr_data_url'=> $this->qr->pngDataUri($emvco),  // ảnh PNG (data URI)
                ]);
            }

            if ($request->boolean('dry_run')) {
                $req = $this->bidv->buildGenVietQrRequest($data);

                // Rút gọn cho dễ đọc — chứng minh đã mã hoá + ký thành công.
                return response()->json([
                    'mode'    => 'dry_run',
                    'message' => 'Đã mã hoá JWE + ký JWS (chưa gửi BIDV).',
                    'url'     => $req['url'],
                    'headers' => collect($req['headers'])->map(
                        fn ($v, $k) => in_array($k, ['X-JWS-Signature', 'X-Client-Certificate'])
                            ? substr((string) $v, 0, 48) . '…'
                            : $v
                    ),
                    'body_preview' => substr($req['body'], 0, 160) . '…',
                    'payload_giaima_de_kiem' => $req['payload'],
                ]);
            }

            $result = $this->bidv->genVietQr($data);

            // BIDV báo lỗi nghiệp vụ (errorCode != 000)
            if (($result['errorCode'] ?? null) !== '000') {
                return response()->json([
                    'mode'    => 'live',
                    'message' => 'BIDV: ' . ($result['errorDesc'] ?? 'lỗi') . ' (' . ($result['errorCode'] ?? '?') . ')',
                    'data'    => $result,
                ], 502);
            }

            // Chuẩn hoá về cùng dạng với mock để FE dùng chung
            $vietQr = (string) ($result['vietQR'] ?? '');
            $img    = (string) ($result['vietQRImage'] ?? '');
            if ($img !== '' && ! str_starts_with($img, 'data:')) {
                $img = 'data:image/png;base64,' . $img;
            }
            // Trích số tài khoản định danh từ chuỗi VietQR (sau mã NH 970418)
            $va = $accountNo;
            if (preg_match('/970418 01 (\d{2})/x', $vietQr, $m, PREG_OFFSET_CAPTURE)) {
                $va = substr($vietQr, $m[0][1] + strlen($m[0][0]), (int) $m[1][0]);
            }

            return response()->json([
                'mode'        => 'live',
                'bank'        => 'BIDV (970418)',
                'account_no'  => $va,
                'amount'      => (int) $v['amount'],
                'content'     => $content,
                'qr_code'     => $vietQr,
                'qr_data_url' => $img,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'hint'    => 'Nếu lỗi OAuth/kết nối: cần BIDV cấp client_id/secret + KEK + cert (xem .env & BIDV-PAYGATE-README.md).',
            ], 502);
        }
    }
}

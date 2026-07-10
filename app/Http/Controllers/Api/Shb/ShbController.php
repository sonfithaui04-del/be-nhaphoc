<?php

namespace App\Http\Controllers\Api\Shb;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessShbPayment;
use App\Models\Payment;
use App\Services\Payment\ShbService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/*
| [REFERENCE] Cổng thanh toán SHB cho Nhập học.
| Dựng theo ShbController của OASS: createAlias() + verifyPayment().
*/
class ShbController extends Controller
{
    public function __construct(private readonly ShbService $shb) {}

    /**
     * Sinh QR cho một khoản thu (thực tế: gọi sau khi thí sinh bấm "Nộp lệ phí").
     * NOTE: route này cần bảo vệ bằng auth thí sinh (Sanctum) — bỏ qua trong skeleton.
     */
    public function createQr(Request $request): JsonResponse
    {
        $data = $request->validate([
            'application_id'  => ['required', 'integer'],
            'amount_expected' => ['required', 'integer', 'min:1'],
        ]);

        // Mã hồ sơ / nội dung CK sinh sẵn (mẫu: VJU + id). Thực tế theo quy tắc thống nhất.
        $billCode = config('shb.prefix_alias', 'VJU').str_pad((string) $data['application_id'], 6, '0', STR_PAD_LEFT);

        $payment = Payment::firstOrCreate(
            ['application_id' => $data['application_id'], 'status' => Payment::STATUS_UNPAID],
            [
                'bill_code'        => $billCode,
                'amount_expected'  => $data['amount_expected'],
                'debt_description' => "Le phi nhap hoc $billCode",
            ]
        );

        $qr = $this->shb->createQr($payment);

        return response()->json(['data' => $qr]);
    }

    /**
     * Webhook SHB báo có tiền. Bảo vệ bởi ShbTokenMiddleware (header X-Api-Token).
     * Chỉ nhận & đẩy job async — xử lý nặng nằm ở ProcessShbPayment.
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        Log::channel('shb')->info('SHB webhook', $request->all());

        // Chỉ chấp nhận đúng dịch vụ
        if ($request->input('serviceId') !== 'SHB') {
            return $this->shbResponse('Invalid service ID', 'SERVER_ERROR', 400);
        }

        try {
            ProcessShbPayment::dispatch($request->all());
            return $this->shbResponse('Received request successfully', '00');
        } catch (\Throwable $e) {
            Log::channel('shb')->error('SHB webhook dispatch error', ['err' => $e->getMessage()]);
            return $this->shbResponse('Received request error', 'SERVER_ERROR', 500);
        }
    }

    /** Định dạng phản hồi theo chuẩn SHB mong đợi. */
    private function shbResponse(string $message, string $code, int $http = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $http);
    }
}

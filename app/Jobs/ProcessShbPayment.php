<?php

namespace App\Jobs;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/*
| [REFERENCE] Xử lý webhook thanh toán SHB (async).
| Dựng theo UpdateTransactionStatus của OASS, VÁ 2 điểm hệ cũ còn thiếu:
|   (1) IDEMPOTENT: chống webhook trùng bằng shb_txn_id (unique) + trạng thái đã trả.
|   (2) ĐỐI CHIẾU SỐ TIỀN: so số tiền webhook với số phải nộp → đủ / thiếu / thừa.
*/
class ProcessShbPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public array $backoff = [10, 30, 60, 120, 300]; // retry giãn dần

    public function __construct(private readonly array $payload) {}

    public function handle(): void
    {
        // --- Ánh xạ trường từ payload SHB (điều chỉnh key theo contract thật của SHB) ---
        $txnId    = (string) ($this->payload['transactionId'] ?? $this->payload['ftNo'] ?? '');
        $billCode = (string) ($this->payload['billCode'] ?? '');
        $alias    = (string) ($this->payload['aliasAccountNo'] ?? '');
        $amount   = (int)    ($this->payload['amount'] ?? 0);
        $bankCode = (string) ($this->payload['bankCode'] ?? 'SHB');

        $this->logWebhook($txnId, $billCode, $amount, 'received');

        // (1a) IDEMPOTENT — đã xử lý đúng giao dịch này rồi thì bỏ qua
        if ($txnId !== '' && Payment::where('shb_txn_id', $txnId)->exists()) {
            $this->logWebhook($txnId, $billCode, $amount, 'duplicated');
            return;
        }

        $payment = Payment::where('bill_code', $billCode)
            ->when($alias !== '', fn ($q) => $q->where('alias_account_no', $alias))
            ->first();

        if (! $payment) {
            $this->logWebhook($txnId, $billCode, $amount, 'error');
            throw new \RuntimeException("Payment not found for billCode=$billCode");
        }

        // (1b) IDEMPOTENT — hồ sơ đã nộp đủ rồi thì không xử lý lại
        if ($payment->status === Payment::STATUS_PAID) {
            $this->logWebhook($txnId, $billCode, $amount, 'duplicated');
            return;
        }

        DB::beginTransaction();
        try {
            // (2) ĐỐI CHIẾU SỐ TIỀN
            $expected = (int) $payment->amount_expected;
            $status = match (true) {
                $amount <  $expected => Payment::STATUS_SHORT, // thiếu → KHÔNG coi là hoàn tất
                $amount >  $expected => Payment::STATUS_OVER,  // thừa → nhận nhưng cần đối soát/hoàn
                default              => Payment::STATUS_PAID,  // đủ
            };

            $wasPaid = $payment->status === Payment::STATUS_PAID;

            $payment->update([
                'amount_paid' => $amount,
                'status'      => $status,
                'shb_txn_id'  => $txnId ?: $payment->shb_txn_id,
                'bank_code'   => $bankCode,
                'paid_at'     => now(),
                'meta'        => $this->payload,
            ]);

            if ($status === Payment::STATUS_PAID && ! $wasPaid) {
                // TODO: cập nhật trạng thái hồ sơ (application) → "đã nộp phí"
                // TODO: gửi mail xác nhận + biên lai (qua AMS/Mailgun) — dispatch job notify
                $this->logWebhook($txnId, $billCode, $amount, 'applied');
            } else {
                // thiếu/thừa → ghi nhận để cán bộ đối soát, KHÔNG tự hoàn tất
                $this->logWebhook($txnId, $billCode, $amount, 'amount_mismatch');
                Log::channel('shb')->warning('Số tiền không khớp', [
                    'bill_code' => $billCode, 'expected' => $expected, 'paid' => $amount,
                ]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->logWebhook($txnId, $billCode, $amount, 'error');
            Log::channel('shb')->error('ProcessShbPayment error', ['err' => $e->getMessage()]);
            throw $e; // để queue retry
        }
    }

    private function logWebhook(string $txnId, string $billCode, int $amount, string $result): void
    {
        DB::table('payment_webhook_logs')->insert([
            'shb_txn_id' => $txnId ?: null,
            'bill_code'  => $billCode ?: null,
            'amount'     => $amount ?: null,
            'result'     => $result,
            'payload'    => json_encode($this->payload, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

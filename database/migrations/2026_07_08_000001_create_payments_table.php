<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| [REFERENCE] Bảng thanh toán cho Nhập học.
| Bổ sung so với hệ cũ: shb_txn_id (idempotent) + amount_expected/amount_paid (đối chiếu số tiền).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            // Liên kết hồ sơ (application) của thí sinh
            $table->unsignedBigInteger('application_id')->index();

            // Định danh giao dịch phía ngân hàng
            $table->string('bill_code')->index();            // mã hồ sơ / nội dung CK sinh sẵn
            $table->string('alias_account_no')->nullable();  // số TK định danh (virtual account) SHB
            $table->string('alias_account_name')->nullable();

            // Số tiền — để ĐỐI CHIẾU (điểm hệ cũ còn thiếu)
            $table->unsignedBigInteger('amount_expected');            // số phải nộp (VND)
            $table->unsignedBigInteger('amount_paid')->nullable();    // số thực nhận từ webhook

            // Trạng thái: 0 chưa nộp · 1 đã nộp đủ · 2 thiếu tiền · 3 thừa tiền (cần đối soát)
            $table->tinyInteger('status')->default(0)->index();

            // QR
            $table->string('qr_type')->nullable();   // SHB | VIETQR
            $table->string('path_qr')->nullable();
            $table->text('debt_description')->nullable();

            // Idempotency: mã giao dịch SHB — DUY NHẤT để chống webhook trùng
            $table->string('shb_txn_id')->nullable()->unique();
            $table->string('bank_code')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->json('meta')->nullable();        // lưu payload gốc phục vụ đối soát
            $table->timestamps();
        });

        // (Tuỳ chọn — nên có cho đối soát EOD) log mọi webhook nhận được
        Schema::create('payment_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('shb_txn_id')->nullable()->index();
            $table->string('bill_code')->nullable()->index();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('result');                 // received | duplicated | amount_mismatch | applied | error
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('payments');
    }
};

# Tích hợp thanh toán SHB — code tham chiếu cho Nhập học

> **Đây là code SKELETON/tham chiếu**, dựng theo tài liệu `OASS_Functions_Detail.md` (không phải code gốc của khách).
> Cải tiến so với hệ cũ: **webhook idempotent** + **đối chiếu số tiền** (đủ / thiếu / thừa).

## File đã tạo

| File | Vai trò |
|---|---|
| `config/shb.php` | Cấu hình SHB + VietQR (đọc từ `.env`) |
| `database/migrations/..._create_payments_table.php` | Bảng `payments` (có `shb_txn_id` unique + `amount_expected/paid`) và `payment_webhook_logs` |
| `app/Models/Payment.php` | Model + hằng trạng thái (0 chưa nộp · 1 đủ · 2 thiếu · 3 thừa) |
| `app/Http/Middleware/ShbTokenMiddleware.php` | Xác thực webhook qua header `X-Api-Token` |
| `app/Http/Controllers/Api/Shb/ShbController.php` | `createQr()` + `verifyPayment()` (webhook) |
| `app/Services/Payment/ShbService.php` | Sinh QR: SHB → fallback VietQR |
| `app/Jobs/ProcessShbPayment.php` | Xử lý webhook async — **idempotent + đối chiếu tiền** |
| `routes/shb.php` | 2 route: create-qr, verify-payment |

## Cách ráp nối (wiring)

1. **Bật API routing + Sanctum** (Laravel 12 chưa có `routes/api.php` mặc định):
   ```bash
   php artisan install:api
   ```
2. **Nạp routes SHB** — thêm vào `bootstrap/app.php`:
   ```php
   ->withRouting(
       // ...web, api, commands...
       then: function () {
           Route::group([], base_path('routes/shb.php'));
       },
   )
   ```
   *(hoặc đơn giản: copy nội dung `routes/shb.php` vào `routes/api.php`.)*
3. **Khai báo log channel `shb`** trong `config/logging.php`:
   ```php
   'shb' => ['driver' => 'daily', 'path' => storage_path('logs/shb-payment.log'), 'days' => 30],
   ```
4. **Điền `.env`** (lấy giá trị THẬT từ kho bí mật, không commit):
   ```
   SHB_DOMAIN= SHB_TOKEN= SHB_ACCOUNT_NO= SHB_PREFIX_ALIAS=VJU ...
   VIETQR_BANK_ID=970443 VIETQR_DEFAULT_ACCOUNT_NO= VIETQR_DEFAULT_ACCOUNT_NAME=...
   ```
5. **Đặt file PEM** vào `key/shb/shb.pem`, `key/vju/vju.pem` (quyền 600, không commit).
6. **Chạy migration + queue worker** (webhook xử lý async):
   ```bash
   php artisan migrate
   php artisan queue:work
   ```

## Còn phải hoàn thiện (TODO)

- `ShbService::generateShbQr()` đang **STUB** — cần điền đúng **endpoint + payload + cách ký PEM** theo **tài liệu API của SHB** (chưa có trong bộ tài liệu này).
- Ánh xạ key payload webhook trong `ProcessShbPayment` (`transactionId`, `billCode`, `aliasAccountNo`, `amount`…) — chỉnh theo contract thật của SHB.
- Nối cập nhật trạng thái **hồ sơ (application)** + gửi **mail xác nhận/biên lai** (qua AMS/Mailgun) tại chỗ đã đánh dấu `TODO`.
- Quy tắc sinh `bill_code` — hiện tạm `VJU + id`, cần theo quy ước thống nhất (xem `CAN-XAC-NHAN.md`).

## Test nhanh webhook (sau khi wiring)

```bash
# tạo QR (giả lập)
curl -X POST http://127.0.0.1:8000/api/v1/shb/create-qr \
  -H "Content-Type: application/json" \
  -d '{"application_id":1,"amount_expected":18700000}'

# webhook báo đủ tiền (đúng token)
curl -X POST http://127.0.0.1:8000/api/v1/shb/verify-payment \
  -H "Content-Type: application/json" -H "X-Api-Token: <SHB_TOKEN>" \
  -d '{"serviceId":"SHB","transactionId":"TXN001","billCode":"VJU000001","aliasAccountNo":"","amount":18700000}'

# gửi lại y hệt → phải bị bỏ qua (idempotent), không cộng trùng
# gửi amount thiếu (vd 10000000) → trạng thái "thiếu", KHÔNG hoàn tất
```

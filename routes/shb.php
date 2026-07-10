<?php

use App\Http\Controllers\Api\Shb\ShbController;
use App\Http\Middleware\ShbTokenMiddleware;
use Illuminate\Support\Facades\Route;

/*
| [REFERENCE] Routes tích hợp SHB cho Nhập học.
| Nạp file này trong bootstrap/app.php (xem SHB-INTEGRATION-README.md) hoặc dán vào routes/api.php.
*/

Route::prefix('api/v1')->group(function () {

    // Sinh QR — thực tế cần middleware auth thí sinh (Sanctum): ->middleware('auth:sanctum')
    Route::post('shb/create-qr', [ShbController::class, 'createQr']);

    // Webhook SHB báo có tiền — bảo vệ bằng token, KHÔNG dùng Sanctum
    Route::post('shb/verify-payment', [ShbController::class, 'verifyPayment'])
        ->middleware(ShbTokenMiddleware::class);
});

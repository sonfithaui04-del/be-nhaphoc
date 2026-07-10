<?php

use App\Http\Controllers\Api\ThanhToan\BidvQrController;
use Illuminate\Support\Facades\Route;

/*
| [REFERENCE] Route tạo QR thu hộ định danh qua BIDV OpenAPI Paygate.
| Thực tế thêm ->middleware('auth:sanctum'). Xem BIDV-PAYGATE-README.md.
*/
Route::prefix('api/v1')->group(function () {
    Route::post('thanh-toan/bidv/qr', [BidvQrController::class, 'generate']);
});

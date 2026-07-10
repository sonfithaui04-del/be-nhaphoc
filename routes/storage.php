<?php

use App\Http\Controllers\Api\HoSo\UploadController;
use Illuminate\Support\Facades\Route;

/*
| [REFERENCE] Routes upload hồ sơ lên MinIO/S3 (pre-signed URL).
| Nạp giống routes/shb.php (xem MINIO-STORAGE-README.md).
*/
Route::prefix('api/v1')->group(function () {
    // Thực tế thêm ->middleware('auth:sanctum')
    Route::post('ho-so/upload-url', [UploadController::class, 'requestUploadUrl']);
    Route::post('ho-so/upload-confirm', [UploadController::class, 'confirmUpload']);
    Route::get('ho-so/tai-lieu', [UploadController::class, 'listDocuments']);
});

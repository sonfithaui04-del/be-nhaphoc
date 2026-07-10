<?php

namespace App\Http\Controllers\Api\HoSo;

use App\Http\Controllers\Controller;
use App\Models\TaiLieuHoSo;
use App\Services\Storage\StorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/*
| [REFERENCE] Upload ảnh/giấy tờ hồ sơ lên MinIO/S3 bằng pre-signed URL + lưu DB.
| Luồng: FE xin link (upload-url) → FE PUT thẳng lên MinIO → FE báo xong (upload-confirm)
|        → BE verify + lưu bản ghi (trạng thái 'chờ duyệt'). GET tai-lieu để liệt kê.
| NOTE: thực tế 2 route ghi cần ->middleware('auth:sanctum').
*/
class UploadController extends Controller
{
    public function __construct(private readonly StorageService $storage) {}

    /** B1: FE xin pre-signed PUT URL. */
    public function requestUploadUrl(Request $request): JsonResponse
    {
        $data = $request->validate([
            'application_id' => ['required', 'string'],
            'doc_type'       => ['required', 'string'],
            'filename'       => ['required', 'string'],
            'content_type'   => ['required', 'string'],
        ]);

        $key = sprintf(
            'ho-so/%s/%s/%s-%s',
            date('Y'),
            $data['application_id'],
            $data['doc_type'],
            preg_replace('/[^A-Za-z0-9._-]/', '_', $data['filename'])
        );

        $presigned = $this->storage->presignedUpload($key, 10, [
            'ContentType' => $data['content_type'],
        ]);

        return response()->json(['data' => $presigned]);
    }

    /** B2: FE báo đã upload xong → BE verify + lưu DB. */
    public function confirmUpload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'application_id' => ['required', 'string'],
            'key'           => ['required', 'string'],
            'doc_type'      => ['required', 'string'],
            'original_name' => ['nullable', 'string'],
        ]);

        $minImage = $data['doc_type'] === 'anh_3x4' ? [600, 750] : null;

        try {
            $info = $this->storage->verifyUploaded(
                $data['key'],
                10 * 1024 * 1024,
                ['image/jpeg', 'image/png', 'application/pdf'],
                $minImage,
            );
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Lưu / cập nhật bản ghi tài liệu (nộp lại thì ghi đè)
        $doc = TaiLieuHoSo::updateOrCreate(
            ['application_id' => $data['application_id'], 'doc_type' => $data['doc_type']],
            [
                'storage_key'   => $info['key'],
                'original_name' => $data['original_name'] ?? null,
                'size'          => $info['size'],
                'mime'          => $info['mime'],
                'width'         => $info['width'] ?? null,
                'height'        => $info['height'] ?? null,
                'status'        => TaiLieuHoSo::CHO_DUYET,
                'ly_do_tra'     => null,
                'uploaded_at'   => now(),
            ]
        );

        return response()->json([
            'data'    => $doc,
            'message' => 'Đã nhận file, chờ duyệt',
        ]);
    }

    /** Liệt kê tài liệu đã nộp của 1 hồ sơ (kèm link xem tạm). */
    public function listDocuments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'application_id' => ['required', 'string'],
        ]);

        $docs = TaiLieuHoSo::where('application_id', $data['application_id'])
            ->orderBy('doc_type')
            ->get()
            ->map(fn (TaiLieuHoSo $d) => [
                'id'            => $d->id,
                'doc_type'      => $d->doc_type,
                'original_name' => $d->original_name,
                'size'          => $d->size,
                'mime'          => $d->mime,
                'width'         => $d->width,
                'height'        => $d->height,
                'status'        => $d->status,
                'ly_do_tra'     => $d->ly_do_tra,
                'uploaded_at'   => $d->uploaded_at,
                'view_url'      => $this->storage->presignedDownload($d->storage_key, 10),
            ]);

        return response()->json(['data' => $docs]);
    }
}

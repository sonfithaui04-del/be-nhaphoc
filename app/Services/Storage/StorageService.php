<?php

namespace App\Services\Storage;

use Illuminate\Support\Facades\Storage;

/*
| [REFERENCE] Lưu file hồ sơ lên S3/MinIO theo mô hình pre-signed URL.
| Đúng đề án: file đi THẲNG từ FE lên MinIO, app server không giữ file.
| Cấu hình disk 's3' trong config/filesystems.php (đổi AWS_ENDPOINT sang MinIO).
*/
class StorageService
{
    private string $disk = 's3';

    /**
     * B1: Sinh pre-signed PUT URL để FE upload thẳng lên MinIO/S3.
     * Trả về url + headers mà FE phải gửi kèm khi PUT.
     */
    public function presignedUpload(string $key, int $minutes = 10, array $options = []): array
    {
        $result = Storage::disk($this->disk)->temporaryUploadUrl($key, now()->addMinutes($minutes), $options);

        return [
            'key'        => $key,
            'url'        => $result['url'],
            'headers'    => $result['headers'],
            'expires_at' => now()->addMinutes($minutes)->toIso8601String(),
        ];
    }

    /** Link xem lại file (bucket private) — hết hạn ngắn. */
    public function presignedDownload(string $key, int $minutes = 10): string
    {
        return Storage::disk($this->disk)->temporaryUrl($key, now()->addMinutes($minutes));
    }

    /**
     * B2: Xác minh sau khi FE báo upload xong (KHÔNG tin client).
     * Kiểm: tồn tại + dung lượng + định dạng thật (+ kích thước ảnh nếu cần).
     * Ném exception nếu vi phạm; trả mảng thông tin nếu hợp lệ.
     */
    public function verifyUploaded(
        string $key,
        int $maxBytes = 10485760,          // 10MB
        array $allowedMimes = [],
        ?array $minImage = null            // [rộng, cao] tối thiểu, vd [600, 750]
    ): array {
        $disk = Storage::disk($this->disk);

        if (! $disk->exists($key)) {
            throw new \RuntimeException("File chưa tồn tại trên storage: $key");
        }

        $size = $disk->size($key);
        if ($size <= 0 || $size > $maxBytes) {
            throw new \RuntimeException("Dung lượng không hợp lệ ($size bytes, tối đa $maxBytes)");
        }

        $mime = $disk->mimeType($key) ?: 'application/octet-stream';
        if ($allowedMimes && ! in_array($mime, $allowedMimes, true)) {
            throw new \RuntimeException("Định dạng không hợp lệ: $mime");
        }

        $info = ['key' => $key, 'size' => $size, 'mime' => $mime];

        // Kiểm kích thước ảnh (vd ảnh 3x4 ≥ 600x750) — tải bytes để đo
        if ($minImage && str_starts_with($mime, 'image/')) {
            $dim = @getimagesizefromstring($disk->get($key));
            if (! $dim) {
                throw new \RuntimeException('Không đọc được ảnh');
            }
            [$w, $h] = $dim;
            if ($w < $minImage[0] || $h < $minImage[1]) {
                throw new \RuntimeException("Ảnh quá nhỏ ({$w}x{$h}), yêu cầu ≥ {$minImage[0]}x{$minImage[1]}");
            }
            $info['width'] = $w;
            $info['height'] = $h;
        }

        return $info;
    }
}

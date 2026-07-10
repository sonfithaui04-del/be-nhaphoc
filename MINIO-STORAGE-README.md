# Lưu hồ sơ lên MinIO/S3 — hướng dẫn ráp nối

> Upload ảnh/giấy tờ hồ sơ **thẳng từ FE lên MinIO** bằng pre-signed URL (app server không giữ file).
> MinIO tương thích S3 API → dùng driver `s3` sẵn có của Laravel, chỉ đổi endpoint.

## File đã tạo

| File | Vai trò |
|---|---|
| `app/Services/Storage/StorageService.php` | Sinh pre-signed URL (upload/download) + verify sau upload |
| `app/Http/Controllers/Api/HoSo/UploadController.php` | 2 endpoint: `upload-url`, `upload-confirm` |
| `routes/storage.php` | Khai báo route |
| `config/filesystems.php` | Disk `s3` (mặc định Laravel — **không cần sửa**) |

Thư viện cần: `league/flysystem-aws-s3-v3` (đã `composer require`).

## 1. Cấu hình `.env`

```
FILESYSTEM_DISK=s3
AWS_ENDPOINT=https://minio.vju.ac.vn      # địa chỉ MinIO nhà mình
AWS_ACCESS_KEY_ID=<access key MinIO>
AWS_SECRET_ACCESS_KEY=<secret key MinIO>
AWS_BUCKET=nhaphoc
AWS_DEFAULT_REGION=us-east-1              # MinIO không quan trọng, để mặc định
AWS_USE_PATH_STYLE_ENDPOINT=true          # ⚠️ MinIO BẮT BUỘC true
```

## 2. Chuẩn bị MinIO (dùng client `mc`)

```bash
# trỏ mc tới MinIO
mc alias set vju https://minio.vju.ac.vn <ROOT_USER> <ROOT_PASS>

# tạo bucket (mặc định private)
mc mb vju/nhaphoc

# tạo tài khoản riêng cho app (đừng dùng root)
mc admin user svcacct add vju <ROOT_USER>
# → lấy Access Key / Secret Key điền vào .env

# CORS: cho phép FE (browser) PUT thẳng lên MinIO
# tạo file cors.json rồi:
mc cors set vju/nhaphoc cors.json
```

`cors.json` mẫu (thay domain FE thật):

```json
{ "cors": [ {
  "allowedOrigins": ["https://nhaphoc.vju.ac.vn"],
  "allowedMethods": ["PUT","GET","HEAD"],
  "allowedHeaders": ["*"],
  "exposeHeaders": ["ETag"],
  "maxAgeSeconds": 3000
} ] }
```

> Không có CORS → trình duyệt sẽ chặn khi FE upload trực tiếp.

## 3. Nạp routes

Giống `routes/shb.php`: `php artisan install:api` rồi thêm `routes/storage.php` trong `bootstrap/app.php`, hoặc dán nội dung vào `routes/api.php`.

## 4. Luồng & test

```bash
# B1: FE xin link upload
curl -X POST http://127.0.0.1:8000/api/v1/ho-so/upload-url \
  -H "Content-Type: application/json" \
  -d '{"application_id":"VJU26A0123","doc_type":"anh_3x4","filename":"chan-dung.jpg","content_type":"image/jpeg"}'
# → trả { url, headers, key }

# B2: FE PUT file THẲNG lên MinIO (dùng url + headers vừa nhận)
curl -X PUT "<url>" -H "Content-Type: image/jpeg" --data-binary "@chan-dung.jpg"

# B3: FE báo xong → BE verify (size/mime/kích thước ảnh)
curl -X POST http://127.0.0.1:8000/api/v1/ho-so/upload-confirm \
  -H "Content-Type: application/json" \
  -d '{"key":"<key>","doc_type":"anh_3x4"}'
# → 200 nếu hợp lệ; 422 nếu quá 10MB / sai định dạng / ảnh < 600x750
```

## 5. Lưu ý an toàn

- Bucket **private** + chỉ truy cập qua **pre-signed URL** hết hạn ngắn (10').
- BE **verify sau upload** (đã làm) — không tin client khai.
- Access key **chỉ ở BE**, không nhúng vào FE.
- Key file có cấu trúc `ho-so/{năm}/{mã hồ sơ}/{loại}-{tên}` để dễ tra & phân quyền.

## TODO khi tích hợp thật

- Nối `upload-confirm` với **bảng tài liệu hồ sơ** (lưu `key`, trạng thái "chờ duyệt").
- Thêm `->middleware('auth:sanctum')` cho 2 route.
- Chốt danh mục `doc_type` theo đúng danh sách giấy tờ (xem `CAN-XAC-NHAN.md` B1).

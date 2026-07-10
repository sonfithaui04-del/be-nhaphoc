# Tích hợp BIDV OpenAPI Paygate — genVietQR / Thu hộ định danh

Module tạo mã **VietQR gắn tài khoản định danh** qua cổng **BIDV OpenAPI Paygate**.
Mục tiêu: mỗi thí sinh một số tài khoản định danh (TKĐD) → tiền nộp vào **tự khớp mã hồ sơ**,
bỏ được khâu đối soát thủ công (điểm yếu của luồng SHB hiện tại).

> Dựng theo bộ `Tài liệu làm việc/Sample Postman OpenAPI-Paygate` + `CodeSample/encoderandsignature` (Java).

---

## 1. Giải thích thuật ngữ (tiếng Anh → tiếng Việt)

| Từ | Nghĩa |
|---|---|
| **OAuth2 / access token** | "Vé vào cửa" tạm thời. App VJU đưa `client_id`+`client_secret` để BIDV cấp token, mọi request sau kèm token này. |
| **client_id / client_secret** | Tài khoản **máy-với-máy** do BIDV cấp cho VJU (không phải tài khoản người dùng). |
| **JWE** | *JSON Web Encryption* — "gói tin đã mã hoá", giấu nội dung body. |
| **JWS** | *JSON Web Signature* — "chữ ký số", chứng minh đúng VJU gửi & không bị sửa. |
| **KEK** | *Key Encryption Key* — khoá đối xứng (BIDV cấp) dùng để mã hoá JWE. Chuỗi hex 64 ký tự. |
| **detached signature** | Chữ ký "tách rời": chỉ gửi `header..chữ_ký` (bỏ phần giữa) trong header `X-JWS-Signature`. |
| **certificate (chứng thư)** | "Chứng minh thư số" chứa khoá công khai của VJU; BIDV dùng để kiểm chữ ký JWS. |
| **CA bundle** | Danh sách chứng thư gốc để **kiểm TLS** máy chủ BIDV (chống giả mạo máy chủ). |
| **TKĐD** | Tài khoản định danh — số tài khoản ảo riêng từng thí sinh để thu tiền. |

---

## 2. Luồng 1 request genVietQR

```
[App VJU] --(1) client_id/secret--> [BIDV OAuth2]  --> access token ("vé")
[App VJU] --(2) đóng gói body {accountNo, amount, content,...}
          --(3) MÃ HOÁ thành JWE   (A256KW bọc khoá + A128CBC-HS256 mã nội dung, dùng KEK)
          --(4) KÝ JWS RS256 tách rời (bằng private key VJU)  --> X-JWS-Signature
          --(5) POST JWE + các header (token, cert, chữ ký) --> [BIDV genVietQR]
[BIDV]    --> trả về chuỗi/ảnh QR gắn TKĐD
```

---

## 3. Các file trong module

| File | Vai trò |
|---|---|
| `config/bidv.php` | Cấu hình endpoint, credentials, KEK, đường dẫn khoá, CA. |
| `app/Services/Bidv/BidvCryptoService.php` | Mã hoá/giải mã JWE + ký/kiểm JWS (OpenSSL thuần). |
| `app/Services/Bidv/BidvPaygateClient.php` | Lấy token → mã hoá → ký → gọi API. Có `buildGenVietQrRequest()` để **dry-run**. |
| `app/Http/Controllers/Api/ThanhToan/BidvQrController.php` | Endpoint `POST /api/v1/thanh-toan/bidv/qr`. |
| `routes/bidv.php` | Khai báo route (nạp trong `bootstrap/app.php`). |
| `storage/keys/bidv/` | Khoá + chứng thư (KHÔNG commit — đã có `.gitignore`). |

---

## 4. Trạng thái đã kiểm chứng ✔

- **Crypto đúng:** JWE mã hoá → giải mã ra đúng bản gốc (round-trip); JWS ký → kiểm chữ ký hợp lệ (với đúng cặp khoá). `A256KW` khớp chuẩn RFC 3394 (đã đối vector + round-trip).
- **Khoá thật của VJU** (`key.pem` + `certificate.pem`, CN=SONNV/OU=VJU, hạn 2026→2036) đã nạp và dùng để ký.
- **TLS tới BIDV** đã ghim CA (`bidv_ca.pem`) — **không tắt kiểm tra bảo mật**.
- **Đường live chạm được BIDV thật:** gọi OAuth `https://bidv.net:9303/.../oauth2/token` trả về
  `401 unauthorized_client` → toàn bộ đường ống đúng, **chỉ còn thiếu credentials sống**.

---

## 5. ❗ BIDV phải cấp cho VJU (điền vào `.env`) để go-live

| Biến `.env` | Ý nghĩa | Trạng thái |
|---|---|---|
| `BIDV_CLIENT_ID` / `BIDV_CLIENT_SECRET` | Tài khoản máy-với-máy (OAuth2) | ⏳ chờ BIDV |
| `BIDV_KEK_HEX` | Khoá đối xứng mã hoá JWE (hex 64 ký tự) | ⏳ chờ BIDV (đang để KEK **test**) |
| `BIDV_VA_PREFIX` | Tiền tố dải tài khoản định danh cấp cho VJU | ⏳ chờ BIDV |
| `BIDV_CHANNEL` / `BIDV_USER_AGENT` | Tên kênh BIDV gán cho VJU | ⏳ xác nhận (đang để `VJU`) |
| Chứng thư VJU đã đăng ký với BIDV | Để BIDV kiểm chữ ký JWS | ✅ đã có (`certificate.pem`) — **cần nộp cho BIDV** |

Ngoài ra cần **chốt với BIDV**:
- Thuật toán `enc`: CodeSample dùng `A128CBC-HS256`, còn Postman có bản `A128GCM`. Đang để `A128CBC-HS256` (`BIDV_JWE_ENC`), đổi 1 dòng nếu BIDV yêu cầu khác.
- Cấu trúc chính xác các trường trong `Data` của genVietQR (bản đặc tả V1).

---

## 6. Cách test

```bash
# Dry-run (mã hoá + ký, KHÔNG gửi BIDV) — luôn chạy được, không cần creds
curl -X POST http://127.0.0.1:8000/api/v1/thanh-toan/bidv/qr \
  -H "Content-Type: application/json" \
  -d '{"application_id":"VJU26A0123","amount":2300000,"dry_run":true}'

# Live (gọi BIDV thật) — chỉ thành công khi đã có creds sống
curl -X POST http://127.0.0.1:8000/api/v1/thanh-toan/bidv/qr \
  -H "Content-Type: application/json" \
  -d '{"application_id":"VJU26A0123","amount":2300000}'
```

---

## 7. Lưu ý an toàn

- **`storage/keys/bidv/vju_private.pem` là khoá bí mật** — không commit, không chia sẻ (đã có `.gitignore`).
- **KEK** (`BIDV_KEK_HEX`) và **client_secret** là bí mật — chỉ để trong `.env` (không đưa vào code/chat).
- **Không** đặt `verify=false` để bỏ qua lỗi TLS trên môi trường thật — dùng CA đã ghim (`bidv_ca.pem`).
- Sinh lại khoá VJU (nếu cần): `openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out key.pem` rồi tạo chứng thư `openssl req -new -x509 -key key.pem -out certificate.pem -days 3650`.

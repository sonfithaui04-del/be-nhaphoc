<?php

/*
|--------------------------------------------------------------------------
| Cấu hình BIDV OpenAPI Paygate — genVietQR / thu hộ định danh
|--------------------------------------------------------------------------
| Dựng theo bộ Postman "Sample Postman OpenAPI-Paygate" + CodeSample (JWE/JWS).
| MỌI bí mật đọc từ .env — KHÔNG hardcode. Xem BIDV-PAYGATE-README.md.
|
| Những thứ BIDV PHẢI cấp cho VJU trước khi go-live (điền vào .env):
|   BIDV_CLIENT_ID / BIDV_CLIENT_SECRET   — tài khoản máy-với-máy (OAuth2)
|   BIDV_KEK_HEX                          — khoá đối xứng chia sẻ (hex 64 ký tự) để mã hoá JWE
|   BIDV_CLIENT_CERTIFICATE               — chứng thư số VJU đăng ký với BIDV (base64 DER, 1 dòng)
|   BIDV_VA_PREFIX                        — tiền tố dải tài khoản định danh cấp cho VJU
| VJU tự tạo & giữ: private key RSA (ký JWS) — xem lệnh trong README.
*/

return [
    // Cổng OpenAPI của BIDV (môi trường test theo Postman)
    'base_url' => env('BIDV_BASE_URL', 'https://bidv.net:9303/bidvorg/service'),

    // Lấy access token (OAuth2 client_credentials)
    'oauth' => [
        'token_path'    => env('BIDV_OAUTH_TOKEN_PATH', 'openapi/oauth2/token'),
        'client_id'     => env('BIDV_CLIENT_ID'),
        'client_secret' => env('BIDV_CLIENT_SECRET'),
        'scope'         => env('BIDV_OAUTH_SCOPE', 'read'),
    ],

    // Đường dẫn API genVietQR (tạo mã QR gắn tài khoản định danh)
    'gen_vietqr_path' => env('BIDV_GENVIETQR_PATH', 'open-banking/paygate/virtualAccount/genVietQR/v1'),

    // Header định danh kênh (theo Postman mẫu là "Salework" — đổi thành tên kênh VJU được BIDV cấp)
    'channel'    => env('BIDV_CHANNEL', 'VJU'),
    'user_agent' => env('BIDV_USER_AGENT', 'VJU'),

    // Chứng thư số client gửi kèm (X-Client-Certificate) — base64 DER, 1 dòng.
    // Bỏ trống thì tự đọc từ 'cert_path' (khuyến nghị, khỏi dán chuỗi dài vào .env).
    'client_certificate' => env('BIDV_CLIENT_CERTIFICATE'),
    'cert_path'          => env('BIDV_CERT_PATH', storage_path('keys/bidv/vju_cert.pem')),

    // Kiểm tra TLS máy chủ BIDV: đường dẫn CA bundle của BIDV (đã ghim) — an toàn hơn tắt verify.
    'verify' => env('BIDV_CA_BUNDLE', storage_path('keys/bidv/bidv_ca.pem')),

    // Cấu hình mã hoá/ký
    'crypto' => [
        'kek_hex'          => env('BIDV_KEK_HEX'),                 // khoá đối xứng BIDV cấp
        'enc'              => env('BIDV_JWE_ENC', 'A128CBC-HS256'), // Postman v khác dùng A128GCM — chốt với BIDV
        'private_key_path' => env('BIDV_PRIVATE_KEY_PATH', storage_path('keys/bidv/vju_private.pem')),
    ],

    // Dải tài khoản định danh (thu hộ định danh) — BIDV cấp tiền tố
    'va_prefix' => env('BIDV_VA_PREFIX'),

    // serviceId + providerId BIDV cấp cho đối tác khi tích hợp
    'service_id'  => env('BIDV_SERVICE_ID'),   // bắt buộc trong genVietQR
    'provider_id' => env('BIDV_PROVIDER_ID'),  // dùng cho API đối soát

    // Ngôn ngữ mặc định trong body
    'language' => env('BIDV_LANGUAGE', 'vi'),
];

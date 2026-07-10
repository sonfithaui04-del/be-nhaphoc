<?php

/*
|--------------------------------------------------------------------------
| Cấu hình tích hợp SHB (thanh toán) + VietQR (fallback)
|--------------------------------------------------------------------------
| [REFERENCE] Dựng cho module Nhập học theo tài liệu OASS_Functions_Detail.md.
| Mọi secret đọc từ .env — KHÔNG hardcode. Xem SHB-INTEGRATION-README.md.
*/

return [
    // Gateway WSO2 của SHB
    'domain'             => env('SHB_DOMAIN', 'https://p-wso2.shb.com.vn/'),
    'authorization_token'=> env('SHB_AUTHORIZATION_TOKEN'),
    'client_id'          => env('SHB_CLIENT_ID'),
    'client_secret'      => env('SHB_CLIENT_SECRET'),
    'consumer_key'       => env('SHB_CONSUMER_KEY'),
    'consumer_secret'    => env('SHB_CONSUMER_SECRET'),

    // Tài khoản thu hộ VJU
    'account_no'         => env('SHB_ACCOUNT_NO'),
    'tax_no'             => env('SHB_TAX_NO'),
    'prefix_alias'       => env('SHB_PREFIX_ALIAS', 'VJU'),
    'sale_type_cd'       => env('SHB_SALE_TYPE_CD'),
    'province_cd'        => env('SHB_PROVINCE_CD'),
    'branch_name'        => env('SHB_BRANCH_NAME'),
    'bank_name'          => env('SHB_BANK_NAME', 'Ngân hàng TMCP Sài Gòn – Hà Nội (SHB)'),

    // Ký PEM 2 chiều
    'pem_file_path'      => env('SHB_PEM_FILE_PATH', 'key/shb/shb.pem'),
    'vju_pem_file_path'  => env('VJU_PEM_FILE_PATH', 'key/vju/vju.pem'),

    // Nơi lưu ảnh QR
    'path_save_qr'       => env('SHB_PATH_SAVE_QR', 'storage/qrcodes/'),

    // Token xác thực webhook đến (header X-Api-Token) — ShbTokenMiddleware
    'token'              => env('SHB_TOKEN'),

    // Fallback VietQR (QR tĩnh khi SHB gián đoạn — LƯU Ý: không có webhook)
    'vietqr' => [
        'base_url'          => env('VIETQR_BASE_URL', 'https://img.vietqr.io/image'),
        'api_url'           => env('VIETQR_API_URL', 'https://api.vietqr.io/v2/generate'),
        'client_id'         => env('VIETQR_CLIENT_ID'),
        'api_key'           => env('VIETQR_API_KEY'),
        'bank_id'           => env('VIETQR_BANK_ID', '970443'),
        'account_no'        => env('VIETQR_DEFAULT_ACCOUNT_NO'),
        'account_name'      => env('VIETQR_DEFAULT_ACCOUNT_NAME'),
        'bank_name'         => env('VIETQR_BANK_NAME'),
        'branch_name'       => env('VIETQR_BANK_BRANCH_NAME'),
        'template'          => env('VIETQR_TEMPLATE', 'compact2'),
        'path_save'         => env('VIETQR_PATH_SAVE', 'storage/qrcodes'),
    ],
];

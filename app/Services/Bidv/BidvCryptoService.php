<?php

namespace App\Services\Bidv;

/*
| Mã hoá/ký tin cho BIDV OpenAPI Paygate — port từ CodeSample Java (jose4j).
|   - JWE: alg=A256KW (bọc khoá bằng AES-256 Key Wrap RFC 3394),
|          enc=A128CBC-HS256 (mã hoá nội dung AES-128-CBC + xác thực HMAC-SHA256).
|          Khoá bọc (KEK) là khoá đối xứng BIDV cấp (chuỗi hex 64 ký tự = 32 byte).
|   - JWS: RS256, ký bằng private key RSA của VJU, trả chữ ký "tách rời" (detached)
|          dạng  header..signature  để đặt vào header X-JWS-Signature.
|
| Đã kiểm: aes-256-wrap của OpenSSL (IV=A6x8) khớp RFC 3394; round-trip mã/giải OK.
*/
class BidvCryptoService
{
    /** IV cố định của AES Key Wrap theo RFC 3394 (0xA6 x 8). */
    private const KW_IV = "\xA6\xA6\xA6\xA6\xA6\xA6\xA6\xA6";

    public function __construct(
        private readonly string $enc = 'A128CBC-HS256',
    ) {}

    /**
     * Mã hoá payload thành JWE (JSON serialization) đúng định dạng BIDV cần.
     *
     * @param  string $plaintext  Chuỗi JSON body cần mã hoá.
     * @param  string $kekHex     Khoá đối xứng BIDV cấp, dạng hex 64 ký tự (32 byte).
     * @return array{recipients: array, protected: string, ciphertext: string, iv: string, tag: string}
     */
    public function encryptJwe(string $plaintext, string $kekHex): array
    {
        $kek = $this->hexKek($kekHex);

        // Header được bảo vệ (chỉ alg + enc), base64url không đệm.
        $protected = $this->b64u(json_encode(
            ['alg' => 'A256KW', 'enc' => $this->enc],
            JSON_UNESCAPED_SLASHES
        ));

        // CEK 32 byte: 16 byte đầu = khoá HMAC, 16 byte sau = khoá AES.
        $cek    = random_bytes(32);
        $macKey = substr($cek, 0, 16);
        $encKey = substr($cek, 16, 16);

        // Bọc CEK bằng KEK (A256KW).
        $encryptedKey = openssl_encrypt($cek, 'aes-256-wrap', $kek, OPENSSL_RAW_DATA, self::KW_IV);
        if ($encryptedKey === false) {
            throw new \RuntimeException('Không bọc được CEK (A256KW): ' . openssl_error_string());
        }

        // Mã hoá nội dung: AES-128-CBC (PKCS7) + IV 16 byte.
        $iv         = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new \RuntimeException('Không mã hoá được nội dung (AES-128-CBC): ' . openssl_error_string());
        }

        // Thẻ xác thực (authentication tag) theo RFC 7518 §5.2.2.1.
        $tag = $this->cbcHmacTag($protected, $iv, $ciphertext, $macKey);

        return [
            'recipients' => [[
                'header'        => new \stdClass(), // giữ nguyên {} rỗng như mẫu BIDV
                'encrypted_key' => $this->b64u($encryptedKey),
            ]],
            'protected'  => $protected,
            'ciphertext' => $this->b64u($ciphertext),
            'iv'         => $this->b64u($iv),
            'tag'        => $this->b64u($tag),
        ];
    }

    /**
     * Giải mã JWE (dùng để tự kiểm thử / xử lý phản hồi mã hoá từ BIDV).
     */
    public function decryptJwe(array $jwe, string $kekHex): string
    {
        $kek = $this->hexKek($kekHex);

        $encryptedKey = $this->b64uDecode($jwe['recipients'][0]['encrypted_key']);
        $cek          = openssl_decrypt($encryptedKey, 'aes-256-wrap', $kek, OPENSSL_RAW_DATA, self::KW_IV);
        if ($cek === false || strlen($cek) !== 32) {
            throw new \RuntimeException('Mở khoá CEK thất bại (KEK sai?)');
        }
        $macKey = substr($cek, 0, 16);
        $encKey = substr($cek, 16, 16);

        $iv         = $this->b64uDecode($jwe['iv']);
        $ciphertext = $this->b64uDecode($jwe['ciphertext']);

        // Kiểm thẻ xác thực trước khi giải mã.
        $expectedTag = $this->cbcHmacTag($jwe['protected'], $iv, $ciphertext, $macKey);
        if (! hash_equals($expectedTag, $this->b64uDecode($jwe['tag']))) {
            throw new \RuntimeException('Thẻ xác thực (tag) không khớp — dữ liệu bị sửa hoặc KEK sai');
        }

        $plaintext = openssl_decrypt($ciphertext, 'aes-128-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            throw new \RuntimeException('Giải mã nội dung thất bại');
        }

        return $plaintext;
    }

    /**
     * Ký JWS RS256 và trả về chữ ký tách rời (detached): "header..signature".
     *
     * @param  string $payload        Chuỗi JSON JWE (kết quả json_encode của encryptJwe()).
     * @param  string $privateKeyPem  Private key RSA (PKCS#8 PEM) của VJU.
     */
    public function signJwsDetached(string $payload, string $privateKeyPem): string
    {
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) {
            throw new \RuntimeException('Private key không hợp lệ: ' . openssl_error_string());
        }

        $header       = $this->b64u(json_encode(['alg' => 'RS256'], JSON_UNESCAPED_SLASHES));
        $signingInput = $header . '.' . $this->b64u($payload);

        $signature = '';
        if (! openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Ký JWS thất bại: ' . openssl_error_string());
        }

        // Detached: bỏ phần payload ở giữa (header..signature).
        return $header . '..' . $this->b64u($signature);
    }

    /**
     * Kiểm chữ ký JWS tách rời (dùng để tự kiểm thử).
     */
    public function verifyJwsDetached(string $detachedJws, string $payload, string $publicKeyPem): bool
    {
        [$header, , $sig] = explode('.', $detachedJws) + [null, null, null];
        if ($header === null || $sig === null) {
            return false;
        }

        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            throw new \RuntimeException('Public key không hợp lệ: ' . openssl_error_string());
        }

        $signingInput = $header . '.' . $this->b64u($payload);

        return openssl_verify($signingInput, $this->b64uDecode($sig), $key, OPENSSL_ALGO_SHA256) === 1;
    }

    // ---- Nội bộ ----------------------------------------------------------

    /** Tính thẻ xác thực cho A128CBC-HS256 (AAD = protected header). */
    private function cbcHmacTag(string $protectedB64u, string $iv, string $ciphertext, string $macKey): string
    {
        $aad = $protectedB64u;                       // ASCII của protected header
        $al  = pack('J', strlen($aad) * 8);          // độ dài AAD (bit), 64-bit big-endian
        $mac = hash_hmac('sha256', $aad . $iv . $ciphertext . $al, $macKey, true);

        return substr($mac, 0, 16);                  // 16 byte đầu
    }

    private function hexKek(string $kekHex): string
    {
        $kekHex = trim($kekHex);
        if (! ctype_xdigit($kekHex) || strlen($kekHex) !== 64) {
            throw new \InvalidArgumentException('KEK phải là chuỗi hex 64 ký tự (AES-256 = 32 byte)');
        }

        return hex2bin($kekHex);
    }

    private function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private function b64uDecode(string $s): string
    {
        return base64_decode(strtr($s, '-_', '+/'));
    }
}

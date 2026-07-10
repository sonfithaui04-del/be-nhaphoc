<?php

namespace App\Services\Bidv;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
| Client gọi BIDV OpenAPI Paygate — genVietQR (thu hộ định danh).
| Luồng 1 request genVietQR:
|   1) Lấy access token (OAuth2 client_credentials).
|   2) Đóng gói body -> mã hoá JWE (A256KW + A128CBC-HS256) bằng khoá đối xứng BIDV cấp.
|   3) Ký JWS RS256 (detached) bằng private key VJU -> header X-JWS-Signature.
|   4) POST JWE (JSON) kèm các header định danh.
| Xem cấu hình ở config/bidv.php, tài liệu ở BIDV-PAYGATE-README.md.
*/
class BidvPaygateClient
{
    public function __construct(private readonly BidvCryptoService $crypto) {}

    /** Lấy access token OAuth2 (trả về "Bearer xxx"). */
    public function requestAccessToken(): string
    {
        $cfg = config('bidv');

        $resp = Http::asForm()
            ->withOptions(['verify' => $cfg['verify']])
            ->timeout(20)
            ->post($this->url($cfg['oauth']['token_path']), [
                'grant_type'    => 'client_credentials',
                'client_id'     => $cfg['oauth']['client_id'],
                'client_secret' => $cfg['oauth']['client_secret'],
                'scope'         => $cfg['oauth']['scope'],
            ]);

        $resp->throw();

        return 'Bearer ' . $resp->json('access_token');
    }

    /**
     * Đóng gói + mã hoá + ký một request genVietQR — KHÔNG gửi mạng.
     * Dùng để dry-run / kiểm tra chữ ký trước khi có credentials sống.
     *
     * @param  array  $data   Phần "Data" theo đặc tả BIDV (accountNo/amount/content/...).
     * @param  string|null $accessToken  "Bearer xxx" nếu muốn gắn sẵn; null để dry-run.
     * @return array{url: string, headers: array, body: string, payload: string}
     */
    public function buildGenVietQrRequest(array $data, ?string $accessToken = null): array
    {
        $cfg = config('bidv');

        // 1) Body phẳng theo đặc tả genVietQR (serviceId/code/name/amount/description/extraInfo...)
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 2) Mã hoá JWE
        $kek = (string) $cfg['crypto']['kek_hex'];
        if ($kek === '') {
            throw new \RuntimeException('Thiếu BIDV_KEK_HEX (khoá đối xứng BIDV cấp) trong .env');
        }
        $jwe     = (new BidvCryptoService($cfg['crypto']['enc']))->encryptJwe($payload, $kek);
        $jweJson = json_encode($jwe, JSON_UNESCAPED_SLASHES);

        // 3) Ký JWS detached bằng private key VJU
        $keyPath = $cfg['crypto']['private_key_path'];
        if (! is_file($keyPath)) {
            throw new \RuntimeException("Không thấy private key VJU tại: $keyPath");
        }
        $jws = $this->crypto->signJwsDetached($jweJson, file_get_contents($keyPath));

        // 4) Header
        $headers = [
            'Content-Type'         => 'application/json',
            'Channel'              => $cfg['channel'],
            'User-Agent'           => $cfg['user_agent'],
            'X-Client-Certificate' => $this->clientCertificate($cfg),
            'X-API-Interaction-ID' => (string) Str::uuid(),
            'Timestamp'            => gmdate('Y-m-d\TH:i:s.') . '000Z',
            'X-JWS-Signature'      => $jws,
        ];
        if ($accessToken !== null) {
            $headers['Authorization'] = $accessToken;
        }

        return [
            'url'     => $this->url($cfg['gen_vietqr_path']),
            'headers' => $headers,
            'body'    => $jweJson,
            'payload' => $payload,
        ];
    }

    /**
     * Gọi genVietQR đầy đủ (lấy token -> ký -> gửi). Trả JWE giải mã (nếu BIDV mã hoá phản hồi).
     */
    public function genVietQr(array $data): array
    {
        $token = $this->requestAccessToken();
        $req   = $this->buildGenVietQrRequest($data, $token);

        $resp = Http::withHeaders(collect($req['headers'])->except('Content-Type')->all())
            ->withOptions(['verify' => config('bidv.verify')])
            ->withBody($req['body'], 'application/json')
            ->timeout(30)
            ->post($req['url']);

        $resp->throw();

        $raw = $resp->json();

        // Nếu BIDV trả JWE (có ciphertext) -> giải mã ra JSON gốc.
        if (is_array($raw) && isset($raw['ciphertext'], $raw['protected'])) {
            $plain = (new BidvCryptoService($this->configEnc()))
                ->decryptJwe($raw, (string) config('bidv.crypto.kek_hex'));

            return json_decode($plain, true) ?? ['raw' => $plain];
        }

        return is_array($raw) ? $raw : ['raw' => $resp->body()];
    }

    private function configEnc(): string
    {
        return (string) config('bidv.crypto.enc', 'A128CBC-HS256');
    }

    /** Lấy X-Client-Certificate: ưu tiên .env, không thì đọc từ file cert (base64 DER 1 dòng). */
    private function clientCertificate(array $cfg): string
    {
        if (! empty($cfg['client_certificate'])) {
            return (string) $cfg['client_certificate'];
        }

        $path = $cfg['cert_path'] ?? null;
        if ($path && is_file($path)) {
            $pem = file_get_contents($path);

            return preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem);
        }

        return '';
    }

    private function url(string $path): string
    {
        return rtrim((string) config('bidv.base_url'), '/') . '/' . ltrim($path, '/');
    }
}

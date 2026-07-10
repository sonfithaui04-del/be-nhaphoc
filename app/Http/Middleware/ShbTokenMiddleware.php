<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
| [REFERENCE] Xác thực webhook SHB qua header `X-Api-Token` (không dùng Sanctum).
| Giống ShbTokenMiddleware của OASS. So khớp an toàn bằng hash_equals.
*/
class ShbTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('shb.token');
        $received = (string) $request->header('X-Api-Token', '');

        if ($expected === '' || ! hash_equals($expected, $received)) {
            // Trả theo format SHB để phía ngân hàng đọc được, đồng thời 401
            return response()->json([
                'code'    => 'UNAUTHORIZED',
                'message' => 'Invalid API token',
            ], 401);
        }

        return $next($request);
    }
}

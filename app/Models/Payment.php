<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
| [REFERENCE] Bản ghi thanh toán. status: 0 chưa nộp · 1 đủ · 2 thiếu · 3 thừa (đối soát).
*/
class Payment extends Model
{
    protected $fillable = [
        'application_id', 'bill_code', 'alias_account_no', 'alias_account_name',
        'amount_expected', 'amount_paid', 'status', 'qr_type', 'path_qr',
        'debt_description', 'shb_txn_id', 'bank_code', 'paid_at', 'meta',
    ];

    protected $casts = [
        'amount_expected' => 'integer',
        'amount_paid'     => 'integer',
        'status'          => 'integer',
        'paid_at'         => 'datetime',
        'meta'            => 'array',
    ];

    public const STATUS_UNPAID   = 0;
    public const STATUS_PAID     = 1;
    public const STATUS_SHORT    = 2; // thiếu tiền
    public const STATUS_OVER     = 3; // thừa tiền (cần đối soát/hoàn)
}

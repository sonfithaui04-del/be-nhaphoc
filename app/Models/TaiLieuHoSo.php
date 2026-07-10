<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaiLieuHoSo extends Model
{
    protected $table = 'tai_lieu_ho_so';

    protected $fillable = [
        'application_id', 'doc_type', 'storage_key', 'original_name',
        'size', 'mime', 'width', 'height', 'status', 'ly_do_tra', 'uploaded_at',
    ];

    protected $casts = [
        'size'        => 'integer',
        'width'       => 'integer',
        'height'      => 'integer',
        'uploaded_at' => 'datetime',
    ];

    // Trạng thái
    public const CHUA_NOP     = 'chua_nop';
    public const CHO_DUYET    = 'cho_duyet';
    public const DANG_DUYET   = 'dang_duyet';
    public const DA_DUYET     = 'da_duyet';
    public const CAN_BO_SUNG  = 'can_bo_sung';
    public const NOP_BAN_GIAY = 'nop_ban_giay';
}

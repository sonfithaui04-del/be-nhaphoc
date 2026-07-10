<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Tài liệu hồ sơ thí sinh đã nộp (ảnh/giấy tờ lưu trên MinIO).
| Mỗi (mã hồ sơ + loại giấy tờ) = 1 bản ghi; nộp lại thì cập nhật.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tai_lieu_ho_so', function (Blueprint $table) {
            $table->id();
            $table->string('application_id')->index();   // mã hồ sơ thí sinh
            $table->string('doc_type');                   // cccd | hoc_ba | anh_3x4 | ...
            $table->string('storage_key');                // key file trên MinIO
            $table->string('original_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            // chua_nop | cho_duyet | dang_duyet | da_duyet | can_bo_sung | nop_ban_giay
            $table->string('status')->default('cho_duyet')->index();
            $table->string('ly_do_tra')->nullable();      // lý do khi cán bộ trả hồ sơ
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'doc_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tai_lieu_ho_so');
    }
};

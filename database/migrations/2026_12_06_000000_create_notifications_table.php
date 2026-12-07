<?php

/** Laravel標準のデータベース通知を保存する表を追加する。 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 通知の受信者・内容・既読日時を標準構造で保持する。
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * 追加した通知表だけを削除する。
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};

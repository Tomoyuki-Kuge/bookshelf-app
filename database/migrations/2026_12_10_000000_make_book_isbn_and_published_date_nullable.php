<?php

/** 書籍のISBNと出版日を既存値・索引を保持して任意化する。 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 列のNULL許容だけを変更する。 */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('isbn', 13)->nullable()->change();
            $table->date('published_date')->nullable()->change();
        });
    }

    /** NULLがある場合は両列の変更前に中止する。書き込み停止下で実行する。 */
    public function down(): void
    {
        if (DB::table('books')->whereNull('isbn')->orWhereNull('published_date')->exists()) {
            throw new RuntimeException('ISBNまたは出版日が未登録のため、NOT NULLへ戻せません。');
        }
        Schema::table('books', function (Blueprint $table) {
            $table->string('isbn', 13)->nullable(false)->change();
            $table->date('published_date')->nullable(false)->change();
        });
    }
};

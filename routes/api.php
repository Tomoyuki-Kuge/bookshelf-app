<?php

/** 公開取得とBearer認証付き書き込みの書籍APIを定義する。 */

use App\Http\Controllers\Api\V1\BookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function () {
    Route::get('books', [BookController::class, 'index'])->name('books.index');
    Route::post('books', [BookController::class, 'store'])->middleware('auth:sanctum')->name('books.store');
    Route::get('books/{book}', [BookController::class, 'show'])->name('books.show');
    Route::put('books/{book}', [BookController::class, 'update'])->middleware(['auth:sanctum', 'can:update,book'])->name('books.update');
    Route::delete('books/{book}', [BookController::class, 'destroy'])->middleware(['auth:sanctum', 'can:delete,book'])->name('books.destroy');
});

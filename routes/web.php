<?php

/** 既存Bladeの認証経路と接続段階の業務経路を定義する。 */
use App\Http\Controllers\BookController;
use App\Http\Controllers\BookIsbnController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\GenreController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\ReadingPlanController;
use App\Http\Controllers\RegisteredUserController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewLikeController;
use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::bind('book', function (string $value) {
    abort_unless(preg_match('/\A[0-9]+\z/D', $value), 404);

    return Book::findOrFail($value);
});
Route::bind('review', function (string $value) {
    abort_unless(preg_match('/\A[0-9]+\z/D', $value), 404);

    return Review::findOrFail($value);
});
Route::bind('genre', function (string $value) {
    abort_unless(preg_match('/\A[0-9]+\z/D', $value), 404);

    return Genre::findOrFail($value);
});
Route::bind('reading_plan', function (string $value) {
    abort_unless(preg_match('/\A[0-9]+\z/D', $value), 404);

    return ReadingPlan::findOrFail($value);
});
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::get('/', [BookController::class, 'index'])->name('books.index');
Route::get('/books/isbn/{isbn}', BookIsbnController::class)->middleware('auth')->name('books.isbn');
Route::get('/books/create', [BookController::class, 'create'])->middleware('auth')->name('books.create');
Route::post('/books', [BookController::class, 'store'])->middleware(['auth'])->name('books.store');
Route::get('/books/{book}', [BookController::class, 'show'])->whereNumber('book')->name('books.show');
Route::get('/books/{book}/edit', [BookController::class, 'edit'])->middleware(['auth', 'can:update,book'])->name('books.edit');
Route::put('/books/{book}', [BookController::class, 'update'])->middleware(['auth', 'can:update,book'])->name('books.update');
Route::delete('/books/{book}', [BookController::class, 'destroy'])->middleware(['auth', 'can:delete,book'])->name('books.destroy');
Route::get('/genres', [GenreController::class, 'index'])->middleware(['auth'])->name('genres.index');
Route::get('/genres/create', [GenreController::class, 'create'])->middleware(['auth'])->name('genres.create');
Route::post('/genres', [GenreController::class, 'store'])->middleware(['auth'])->name('genres.store');
Route::get('/genres/{genre}', [GenreController::class, 'show'])->middleware(['auth'])->name('genres.show');
Route::get('/genres/{genre}/edit', [GenreController::class, 'edit'])->middleware(['auth'])->name('genres.edit');
Route::put('/genres/{genre}', [GenreController::class, 'update'])->middleware(['auth'])->name('genres.update');
Route::delete('/genres/{genre}', [GenreController::class, 'destroy'])->middleware(['auth'])->name('genres.destroy');
Route::post('/books/{book}/reviews', [ReviewController::class, 'store'])->middleware(['auth'])->name('reviews.store');
Route::get('/reviews/{review}/edit', [ReviewController::class, 'edit'])->middleware(['auth', 'can:update,review'])->name('reviews.edit');
Route::put('/reviews/{review}', [ReviewController::class, 'update'])->middleware(['auth', 'can:update,review'])->name('reviews.update');
Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->middleware(['auth', 'can:delete,review'])->name('reviews.destroy');
Route::post('/reviews/{review}/like', ReviewLikeController::class)->middleware(['auth'])->name('reviews.like');
Route::post('/books/{book}/favorites', [FavoriteController::class, 'toggle'])->middleware(['auth'])->name('favorites.toggle');
Route::get('/favorites', [FavoriteController::class, 'index'])->middleware(['auth'])->name('favorites.index');
Route::get('/ranking', [RankingController::class, 'index'])->name('ranking.index');

Route::get('/reports', [ReportController::class, 'index'])->middleware('auth')->name('reports.index');

// 会員向けの読書計画と本人宛て通知を接続する。
Route::middleware('auth')->group(function () {
    Route::get('/reading-plans', [ReadingPlanController::class, 'index'])->name('reading-plans.index');
    Route::get('/reading-plans/create', [ReadingPlanController::class, 'create'])->name('reading-plans.create');
    Route::post('/reading-plans', [ReadingPlanController::class, 'store'])->name('reading-plans.store');
    Route::get('/reading-plans/{reading_plan}/edit', [ReadingPlanController::class, 'edit'])->middleware('can:update,reading_plan')->name('reading-plans.edit');
    Route::put('/reading-plans/{reading_plan}', [ReadingPlanController::class, 'update'])->middleware('can:update,reading_plan')->name('reading-plans.update');
    Route::post('/reading-plans/{reading_plan}/complete', [ReadingPlanController::class, 'complete'])->middleware('can:update,reading_plan')->name('reading-plans.complete');
    Route::delete('/reading-plans/{reading_plan}', [ReadingPlanController::class, 'destroy'])->middleware('can:delete,reading_plan')->name('reading-plans.destroy');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
});

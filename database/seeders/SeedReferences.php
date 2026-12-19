<?php

/** 初期データの依存先を検査し自然キーから参照する。 */

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use RuntimeException;

final class SeedReferences
{
    /** 書き込み前に依存不足を日本語の理由とともに通知する。 */
    public static function require(bool $condition, string $seeder, string $target): void
    {
        if (! $condition) {
            throw new RuntimeException($seeder.'：初期データの依存先が不足しています（'.$target.'）。');
        }
    }

    /** 利用者と書籍を自然キーで全件検査し、サンプル記号に対応付ける。 */
    public static function usersAndBooks(string $seeder, array $userDefinitions = UserSeeder::USERS, array $bookDefinitions = BookSeeder::BOOKS): array
    {
        $users = [];
        foreach ($userDefinitions as $index => [$name, $email]) {
            $user = User::where('email', $email)->first();
            self::require($user !== null, $seeder, '利用者 '.$email);
            $users[chr(65 + $index)] = $user;
        }
        $books = [];
        foreach ($bookDefinitions as $index => [, , $isbn]) {
            $book = Book::where('isbn', $isbn)->first();
            self::require($book !== null, $seeder, '書籍ISBN '.$isbn);
            $books[$index + 1] = $book;
        }

        return [$users, $books];
    }

    /** 明示された今回のIDを全件検査し、本文検索で対象を広げない。 */
    public static function reviewsForIds(string $seeder, array $reviewIds, array $users, array $books): array
    {
        self::require(count(array_unique($reviewIds)) === count($reviewIds), $seeder, '今回作成したレビューの対象ID');
        $reviews = Review::whereIn('id', $reviewIds)->lockForUpdate()->get()->keyBy('id');
        $userIds = array_map(fn ($user) => $user->id, $users);
        $bookIds = array_map(fn ($book) => $book->id, $books);
        $targets = [];
        foreach (array_values($reviewIds) as $index => $reviewId) {
            $review = $reviews->get($reviewId);
            self::require($review !== null && in_array($review->book_id, $bookIds, true) && in_array($review->user_id, $userIds, true), $seeder, '今回作成したレビュー行 '.($index + 1));
            $targets[] = [array_search($review->user_id, $userIds, true), $review];
        }

        return $targets;
    }
}

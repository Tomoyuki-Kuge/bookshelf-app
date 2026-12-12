<?php

/** 本人の全期間レビューをDBで集約し、レポートの表示値へ変換する。 */

namespace App\Support;

use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class ReadingReport
{
    /** ジャンル展開による水増しを防ぐため、四つの集計を独立させる。 */
    public function forUser(int $userId): array
    {
        $summary = DB::table('reviews')->where('user_id', $userId)
            ->selectRaw('COUNT(*) AS total_reviews, COUNT(DISTINCT book_id) AS books_read, SUM(rating) AS rating_sum')->first();
        $distribution = DB::table('reviews')->where('user_id', $userId)
            ->selectRaw('rating, COUNT(*) AS review_count')->groupBy('rating')->pluck('review_count', 'rating');
        $bookScores = DB::table('reviews')->where('user_id', $userId)
            ->selectRaw('book_id, SUM(rating) AS rating_sum, COUNT(*) AS review_count')->groupBy('book_id');
        $books = DB::table('books')->joinSub($bookScores, 'scored', 'scored.book_id', '=', 'books.id')
            ->select('books.id', 'books.title', 'books.author', 'scored.rating_sum', 'scored.review_count')->get();
        $genres = DB::table('reviews as r')->join('book_genre as bg', 'bg.book_id', '=', 'r.book_id')
            ->join('genres as g', 'g.id', '=', 'bg.genre_id')->where('r.user_id', $userId)
            ->select('g.id', 'g.name')->selectRaw('SUM(r.rating) AS rating_sum, COUNT(*) AS review_count')
            ->groupBy('g.id', 'g.name')->get();

        // 全候補を正確に比較してからTOP5を選び、表示値は最後に作る。
        $order = new ReportRatingOrder;
        $topBooks = $books->filter(fn ($row) => BigInteger::of((string) $row->rating_sum)
            ->compareTo(BigInteger::of((string) $row->review_count)->multipliedBy(4)) >= 0)
            ->sort($order)->take(5)->values()->map(fn ($row) => [
                'id' => (int) $row->id, 'title' => $row->title, 'author' => $row->author,
                'rating' => BigRational::of((string) $row->rating_sum)->dividedBy((string) $row->review_count)
                    ->toScale(0, RoundingMode::HALF_UP)->toInt(),
            ]);
        $topGenres = $genres->sort($order)->take(5)->values()->map(fn ($row) => [
            'id' => (int) $row->id, 'name' => $row->name, 'count' => (int) $row->review_count,
            'average_rating' => $this->average($row->rating_sum, $row->review_count),
        ]);

        return [
            'summary' => ['total_reviews' => (int) $summary->total_reviews, 'books_read' => (int) $summary->books_read,
                'average_rating' => $summary->total_reviews > 0 ? $this->average($summary->rating_sum, $summary->total_reviews) : null],
            'rating_distribution' => collect(range(1, 5))->map(fn ($rating) => (int) ($distribution[$rating] ?? 0)),
            'top_rated_books' => $topBooks, 'genre_ratings' => $topGenres,
        ];
    }

    /** 有限桁のSQL AVGを経由せず、表示専用の数値を返す。 */
    private function average(string|int $sum, string|int $count): float
    {
        return BigRational::of((string) $sum)->dividedBy((string) $count)->toFloat();
    }
}

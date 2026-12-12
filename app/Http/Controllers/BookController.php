<?php

/** 公開の書籍一覧・詳細と登録フォームに実データを渡す。 */

namespace App\Http\Controllers;

use App\Actions\DeleteBookReadingPlans;
use App\Http\Requests\BookIndexRequest;
use App\Http\Requests\BookRequest;
use App\Models\Book;
use App\Models\Genre;
use App\Support\BookRatingOrder;
use Brick\Math\BigRational;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookController extends Controller
{
    /** GET検索を先に適用し、指定順で10件ずつ公開する。 */
    public function index(BookIndexRequest $request): View
    {
        $input = $request->validated();
        $query = Book::query();
        if (($input['keyword'] ?? '') !== '') {
            $keyword = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $input['keyword']).'%';
            $query->where(function ($query) use ($keyword) {
                $query->whereRaw("LOWER(title) COLLATE utf8mb4_bin LIKE LOWER(?) COLLATE utf8mb4_bin ESCAPE '!'", [$keyword])
                    ->orWhereRaw("LOWER(author) COLLATE utf8mb4_bin LIKE LOWER(?) COLLATE utf8mb4_bin ESCAPE '!'", [$keyword]);
            });
        }
        if (isset($input['genre'])) {
            $query->whereHas('genres', fn ($query) => $query->where('genres.id', $input['genre']));
        }
        $page = $input['page'];
        if ($input['sort'] === 'rating') {
            $candidates = $query->withSum('reviews as rating_sum', 'rating')->withCount('reviews')
                ->get()->sort(new BookRatingOrder)->values();
            $total = $candidates->count();
            // 先にページ範囲を確認し、巨大なpageのoffset演算を避ける。
            $items = $page > max(1, (int) ceil($total / 10)) ? collect() : $candidates->slice(($page - 1) * 10, 10)->values();
            foreach ($items as $book) {
                $book->reviews_avg_rating = $book->reviews_count === 0 ? null
                    : BigRational::of((string) $book->rating_sum)->dividedBy((string) $book->reviews_count)->toFloat();
            }
            (new Book)->newCollection($items->all())->load('genres');
        } else {
            $total = (clone $query)->count();
            $query = match ($input['sort']) {
                'oldest' => $query->orderBy('created_at')->orderBy('id'),
                'title' => $query->orderBy('title')->orderByDesc('id'),
                default => $query->orderByDesc('created_at')->orderByDesc('id'),
            };
            $items = $page > max(1, (int) ceil($total / 10)) ? collect()
                : $query->with('genres')->withAvg('reviews', 'rating')->forPage($page, 10)->get();
        }
        $books = new LengthAwarePaginator($items, $total, 10, $page, ['path' => $request->url()]);
        $books->appends(array_intersect_key($input, array_flip(['keyword', 'genre', 'sort'])));

        return view('books.index', ['books' => $books, 'genres' => Genre::orderBy('name')->orderBy('id')->get()]);
    }

    /** 対象書籍の全レビューと表示に必要な関連・利用者の状態を取得する。 */
    public function show(Request $request, Book $book): View
    {
        $book->load([
            'genres',
            'reviews' => fn ($query) => $query->orderByDesc('created_at'),
            'reviews.user',
            'reviews.likedByUsers',
        ]);
        $request->user()?->load(['favoriteBooks', 'likedReviews']);

        return view('books.show', ['book' => $book]);
    }

    /** 入力から利用者または既存画面の応答を作る。 */
    public function create(): View
    {
        return view('books.create', ['genres' => Genre::orderBy('name')->orderBy('id')->get()]);
    }

    /** 現在の書籍項目とジャンル集合を編集フォームへ渡す。 */
    public function edit(Book $book): View
    {
        $book->load('genres');

        return view('books.edit', ['book' => $book, 'genres' => Genre::orderBy('name')->orderBy('id')->get()]);
    }

    /** 認証利用者を作成者として書籍とジャンルを原子的に登録する。 */
    public function store(BookRequest $request): RedirectResponse
    {
        return $this->saveBook($request);
    }

    /** ロック後にも本人権限を確認して書籍とジャンルを置き換える。 */
    public function update(BookRequest $request, Book $book): RedirectResponse
    {
        return $this->saveBook($request, $book);
    }

    /** 関連行のCASCADEを使い、本人の書籍を物理削除する。 */
    public function destroy(Book $book): RedirectResponse
    {
        DB::transaction(function () use ($book) {
            $current = Book::whereKey($book->id)->lockForUpdate()->firstOrFail();
            $this->authorize('delete', $current);
            app(DeleteBookReadingPlans::class)->execute($current);
        });

        return redirect()->route('books.index')->with('success', '書籍を削除しました。');
    }

    /** 保存失敗を全体取消しし、原因を特定できる入力競合だけをフォームへ戻す。 */
    private function saveBook(BookRequest $request, ?Book $book = null): RedirectResponse
    {
        try {
            $savedBook = $this->persistBookWithGenres($request, $book);
        } catch (ValidationException $exception) {
            return $request->invalidResponse($exception->errors());
        } catch (QueryException $exception) {
            $databaseErrorMessage = $exception->errorInfo[2] ?? '';
            if (($exception->errorInfo[1] ?? null) === 1062 && preg_match('/[\x27`](?:books\.)?books_isbn_unique[\x27`]/', $databaseErrorMessage)) {
                return $request->invalidResponse(['isbn' => BookRequest::duplicateMessage()]);
            }
            if (($exception->errorInfo[1] ?? null) === 1452 && str_contains($databaseErrorMessage, 'book_genre_genre_id_foreign')) {
                return $request->invalidResponse(['genres' => BookRequest::missingGenreMessage()]);
            }
            throw $exception;
        }

        return redirect()->route('books.show', $savedBook)->with('success', $book ? '書籍情報を更新しました。' : '書籍を登録しました。');
    }

    /** 対象と選択ジャンルを再確認し、本体と紐付けを一括保存する。 */
    private function persistBookWithGenres(BookRequest $request, ?Book $book): Book
    {
        return DB::transaction(function () use ($request, $book) {
            $bookToSave = $book ? Book::whereKey($book->id)->lockForUpdate()->firstOrFail() : new Book;
            if ($book) {
                $this->authorize('update', $bookToSave);
            } else {
                $bookToSave->user_id = $request->user()->id;
            }
            $genreIds = $request->validated('genres');
            // 選択先を共有ロックし、確認後の削除による部分保存も防ぐ。
            if (Genre::whereKey($genreIds)->sharedLock()->get(['id'])->count() !== count($genreIds)) {
                throw ValidationException::withMessages(['genres' => BookRequest::missingGenreMessage()]);
            }
            $attributes = $request->safe()->except('genres');
            $attributes['isbn'] = $attributes['isbn'] ?? null;
            $attributes['published_date'] = isset($attributes['published_date']) ? Carbon::parse($attributes['published_date'])->format('Y-m-d') : null;
            $bookToSave->fill($attributes);
            $bookToSave->save();
            $bookToSave->genres()->sync($genreIds);

            return $bookToSave;
        });
    }
}

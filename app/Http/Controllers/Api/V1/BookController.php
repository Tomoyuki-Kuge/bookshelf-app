<?php

/** 公開書籍APIの取得・一括保存・物理削除を扱う。 */

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeleteBookReadingPlans;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BookIndexRequest;
use App\Http\Requests\Api\BookSaveRequest;
use App\Http\Resources\BookCollection;
use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class BookController extends Controller
{
    /**
     * 条件をページ分割前に適用し、適用中のクエリだけをリンクへ渡す。
     *
     * @param  BookIndexRequest  $request  検証済みの検索条件とページ指定
     * @return BookCollection 書籍一覧と公開契約のページ情報
     */
    public function index(BookIndexRequest $request): BookCollection
    {
        $input = $request->validated();
        $query = Book::matchingKeyword($input['keyword'] ?? '')
            ->with('genres')->withCount('reviews')->withAvg('reviews', 'rating');
        if (isset($input['genre_id'])) {
            $query->whereHas('genres', fn ($query) => $query->where('genres.id', $input['genre_id']));
        }
        $perPage = (int) ($input['per_page'] ?? 20);
        $page = (int) ($input['page'] ?? 1);
        $total = (clone $query)->count();
        // 範囲外はoffsetを計算せず、整数上限付近でも要求ページを維持する。
        $items = $page > max(1, (int) ceil($total / $perPage)) ? collect() : $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $perPage)->get();
        $books = new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => $request->url()]);
        $books->appends(array_intersect_key($input, array_flip(['keyword', 'genre_id', 'per_page'])));

        return new BookCollection($books);
    }

    /**
     * 対象書籍の全レビューと集計を公開する。
     *
     * @param  Book  $book  経路から取得した公開対象の書籍
     * @return BookResource ジャンル・レビュー・集計を含む書籍詳細
     */
    public function show(Book $book): BookResource
    {
        return new BookResource($this->loadDetail($book));
    }

    /**
     * 検証済みJSONから登録し201を返す。
     *
     * @param  BookSaveRequest  $request  認証主体と検証済みの登録内容
     * @return JsonResponse 保存後の書籍詳細と作成成功のHTTP応答
     */
    public function store(BookSaveRequest $request): JsonResponse
    {
        return (new BookResource($this->save($request)))->response()->setStatusCode(201);
    }

    /**
     * 認証主体を登録者として必須項目とジャンル集合を置換する。
     *
     * @param  BookSaveRequest  $request  認証主体と検証済みの更新内容
     * @param  Book  $book  本人認可の対象となる既存書籍
     * @return BookResource 保存後の書籍詳細
     */
    public function update(BookSaveRequest $request, Book $book): BookResource
    {
        return new BookResource($this->save($request, $book));
    }

    /**
     * 認証主体と所有者を再確認して物理削除する。
     *
     * @param  Request  $request  有効なBearer認証を持つ要求
     * @param  Book  $book  本人認可の対象となる削除対象
     * @return Response 本文を持たない削除成功の204応答
     */
    public function destroy(Request $request, Book $book): Response
    {
        DB::transaction(function () use ($request, $book) {
            $this->lockPrincipal($request);
            $target = Book::whereKey($book->id)->lockForUpdate()->firstOrFail();
            $this->authorize('delete', $target);
            app(DeleteBookReadingPlans::class)->execute($target);
        });

        return response()->noContent();
    }

    /**
     * 一覧以外は全レビューと投稿者・集計を同じ形で読み込む。
     *
     * @param  Book  $book  詳細応答を組み立てる書籍
     * @return Book 関連と集計の取得を終えた書籍
     */
    private function loadDetail(Book $book): Book
    {
        return $book->load(['genres', 'reviews' => fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'), 'reviews.user'])->loadCount('reviews')->loadAvg('reviews', 'rating');
    }

    /**
     * 既知の制約違反だけを項目エラーへ戻す。
     *
     * @param  BookSaveRequest  $request  認証主体と検証済みの保存内容
     * @param  Book|null  $book  更新対象。新規登録時はnull
     * @return Book 保存内容と詳細応答用の関連を確定した書籍
     */
    private function save(BookSaveRequest $request, ?Book $book = null): Book
    {
        try {
            $saved = DB::transaction(function () use ($request, $book) {
                $this->lockPrincipal($request);
                $target = $book ? Book::whereKey($book->id)->lockForUpdate()->firstOrFail() : new Book;
                $input = $request->validated();
                if ($book) {
                    $this->authorize('update', $target);
                }
                $input['user_id'] = Auth::id();
                // ID順の共有ロックで参照先の削除を保存完了まで待機させる。
                $existing = Genre::whereKey($input['genres'])->orderBy('id')->sharedLock()->pluck('id')->all();
                $this->checkGenres($input['genres'], $existing);
                $target->fill(array_diff_key($input, ['genres' => true]));
                $target->save();
                $target->genres()->sync($input['genres']);

                // ロック解放後の親削除と集計再取得の競合を避け、保存時点の応答を確定する。
                return $this->loadDetail($target);
            });
        } catch (QueryException $exception) {
            $message = $exception->errorInfo[2] ?? '';
            $code = $exception->errorInfo[1] ?? null;
            if ($code === 1062 && preg_match('/[\x27`](?:books\.)?books_isbn_unique[\x27`]/', $message)) {
                throw ValidationException::withMessages(['isbn' => 'そのISBNは既に使用されています。']);
            }
            if ($code === 1452 && str_contains($message, 'book_genre_genre_id_foreign')) {
                $this->checkGenres($request->validated('genres'), Genre::whereKey($request->validated('genres'))->pluck('id')->all());
            }
            throw $exception;
        }

        return $saved;
    }

    /**
     * 主体とトークンをこの順で共有ロックし、失効・期限を保存直前に再確認する。
     *
     * @param  Request  $request  再確認する認証主体とトークンを持つ要求
     * @return void 有効性を確認し、無効な場合は認証例外を送出する
     */
    private function lockPrincipal(Request $request): void
    {
        $user = $request->user();
        $authenticated = $user?->currentAccessToken();
        $principal = $user ? User::whereKey($user->id)->sharedLock()->first() : null;
        $token = $authenticated instanceof PersonalAccessToken
            ? PersonalAccessToken::whereKey($authenticated->id)->sharedLock()->first() : null;
        $now = now();
        if (! $principal || ! $token || $token->tokenable_type !== $principal->getMorphClass()
            || (int) $token->tokenable_id !== $principal->id
            || ! $token->created_at || $token->created_at->addMinutes(config('sanctum.expiration'))->lte($now)
            || ($token->expires_at && $token->expires_at->lte($now))) {
            throw new AuthenticationException;
        }
    }

    /**
     * 元の配列位置を保って消失した選択先を通知する。
     *
     * @param  array<int, int>  $requested  入力で選択したジャンルID
     * @param  array<int, int>  $existing  保存時点で存在するジャンルID
     * @return void 存在を確認し、消失した場合は入力検証例外を送出する
     */
    private function checkGenres(array $requested, array $existing): void
    {
        $errors = [];
        foreach ($requested as $index => $id) {
            if (! in_array($id, $existing, true)) {
                $errors['genres.'.$index] = '選択されたジャンルは存在しません。';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}

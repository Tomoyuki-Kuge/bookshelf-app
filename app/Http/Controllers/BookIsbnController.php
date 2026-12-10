<?php

/** Google Booksの先頭候補を保存せずフォーム補完用に取得する。 */

namespace App\Http\Controllers;

use App\Http\Requests\BookIsbnRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class BookIsbnController extends Controller
{
    /** 外部障害を限定した分類と安全な文言へ変換する。 */
    public function __invoke(BookIsbnRequest $request): JsonResponse
    {
        $query = ['q' => 'isbn:'.$request->validated('isbn')];
        if ($key = config('services.google_books.key')) {
            $query['key'] = $key;
        }
        try {
            $response = Http::connectTimeout(3)->timeout(10)->get('https://www.googleapis.com/books/v1/volumes', $query);
        } catch (ConnectionException $exception) {
            return $this->failure(500);
        }
        $data = $response->json();
        if ($response->status() === 429 || $this->quotaExceeded($data)) {
            return $this->failure(429);
        }
        // 連想配列化では空オブジェクトと空配列を区別できないため、JSONの型を維持する。
        $document = json_decode($response->body());
        if (! $response->successful() || ! $document instanceof \stdClass) {
            return $this->failure(500);
        }
        if (property_exists($document, 'items') && ! is_array($document->items)) {
            return $this->failure(500);
        }
        if (($document->items ?? null) === [] || (! property_exists($document, 'items') && ($document->totalItems ?? null) === 0)) {
            return $this->failure(404);
        }
        $candidate = $document->items[0] ?? null;
        if (! $candidate instanceof \stdClass || ! ($candidate->volumeInfo ?? null) instanceof \stdClass) {
            return $this->failure(500);
        }
        $info = (array) $candidate->volumeInfo;
        if (isset($info['imageLinks']) && $info['imageLinks'] instanceof \stdClass) {
            $info['imageLinks'] = (array) $info['imageLinks'];
        }
        $authors = $info['authors'] ?? [];
        $images = $info['imageLinks'] ?? [];
        $image = null;
        foreach (['thumbnail', 'smallThumbnail'] as $field) {
            $url = is_array($images) ? ($images[$field] ?? null) : null;
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)) {
                $image = $url;
                break;
            }
        }
        $date = $info['publishedDate'] ?? null;
        // 不完全な日付は推測せず、実在する完全な年月日だけを返す。
        if (! is_string($date) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $date = null;
        }
        $description = $this->text($info['description'] ?? null);

        return response()->json([
            'title' => $this->text($info['title'] ?? null),
            'author' => is_array($authors) ? implode('、', array_filter($authors, 'is_string')) : '',
            'published_date' => $date,
            'description' => html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'image_url' => $image,
        ]);
    }

    /** 欠落や不正型は入力欄の空欄へ接続する。 */
    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** Googleの既知のエラー形式で明示された制限だけを識別する。 */
    private function quotaExceeded(mixed $data): bool
    {
        if (! is_array($data)) {
            return false;
        }
        $errors = $data['error']['errors'] ?? [];
        if (is_array($errors)) {
            foreach ($errors as $error) {
                if (is_array($error) && in_array($error['reason'] ?? null, ['quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'], true)) {
                    return true;
                }
            }
        }

        return ($data['error']['status'] ?? null) === 'RESOURCE_EXHAUSTED';
    }

    /** 外部の本文やキーを応答へ含めない。 */
    private function failure(int $status): JsonResponse
    {
        return response()->json(['error' => match ($status) {
            404 => '書籍が見つかりませんでした。',
            429 => '取得回数の上限に達しました。時間をおいて再度お試しください。',
            default => '書籍情報を取得できませんでした。手入力するか、時間をおいて再度お試しください。',
        }], $status);
    }
}

<?php

/** 公開Web一覧のGET条件を検証し、フォームとページリンクの補正をそろえる。 */

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class BookIndexRequest extends FormRequest
{
    /** 一覧はログインなしでも閲覧できる。 */
    public function authorize(): bool
    {
        return true;
    }

    /** 補正はGETクエリだけへ適用し、本文を検索に使わない。 */
    protected function prepareForValidation(): void
    {
        foreach (['keyword', 'genre', 'sort'] as $key) {
            $value = $this->query->all()[$key] ?? null;
            abort_if($value !== null && ! is_string($value), 400);
        }
        $genre = $this->query('genre');
        if ($genre !== null && $genre !== '') {
            abort_unless($this->validPositiveDecimal($genre, '18446744073709551615'), 400);
            $this->query->set('genre', ltrim($genre, '0'));
        } else {
            $this->query->remove('genre');
        }
        $sort = $this->query('sort');
        $this->query->set('sort', in_array($sort, ['newest', 'oldest', 'title', 'rating'], true) ? $sort : 'newest');
        $page = $this->query('page');
        $this->query->set('page', is_string($page) && $this->validPositiveDecimal($page, (string) PHP_INT_MAX) ? (int) $page : 1);
        if ($this->query('keyword') === null || $this->query('keyword') === '') {
            $this->query->remove('keyword');
        }
        // Bladeのrequest()も補正後の選択値を見るよう、元のRequestと同期する。
        $this->container->make('request')->query->replace($this->query->all());
    }

    /** PHP整数変換前にASCII表現と十進上限を検証する。 */
    private function validPositiveDecimal(string $value, string $maximum): bool
    {
        if (! preg_match('/\A[0-9]+\z/D', $value)) {
            return false;
        }
        $normalized = ltrim($value, '0');

        return $normalized !== '' && (strlen($normalized) < strlen($maximum)
            || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) <= 0));
    }

    /** APIとは独立したWeb一覧用の検証対象を返す。 */
    public function validationData(): array
    {
        return $this->query->all();
    }

    /** 検索語に長さ上限を追加しない。 */
    public function rules(): array
    {
        return ['keyword' => ['sometimes', 'string'], 'genre' => ['sometimes', 'string'], 'sort' => ['required', 'string'], 'page' => ['required', 'integer']];
    }

    /** 項目別エラーを持たない既存画面には標準400で返す。 */
    protected function failedValidation(Validator $validator): void
    {
        abort(400);
    }
}

<?php

/** ISBN補完取得の経路入力を検証し、指定の400応答を返す。 */

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BookIsbnRequest extends FormRequest
{
    /** 認証は経路のauthで先に確認する。 */
    public function authorize(): bool
    {
        return true;
    }

    /** クエリではなく経路のISBNを使用する。 */
    public function validationData(): array
    {
        return ['isbn' => $this->route('isbn')];
    }

    /** 桁数を先に判定する。 */
    public function rules(): array
    {
        return ['isbn' => ['bail', 'required', 'string', 'size:13', 'regex:/\A[0-9]{13}\z/D']];
    }

    /** 提供フォームが表示する日本語文言を返す。 */
    public function messages(): array
    {
        return ['isbn.required' => 'ISBNは13桁で入力してください。', 'isbn.size' => 'ISBNは13桁で入力してください。', 'isbn.regex' => 'ISBNは半角数字で入力してください。'];
    }

    /** 補完失敗は通常フォームの422と区別する。 */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['error' => $validator->errors()->first('isbn')], 400));
    }
}

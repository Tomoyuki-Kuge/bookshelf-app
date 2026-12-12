<?php

/** 一覧GETの状態フィルターだけを型と値で検証する。 */

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReadingPlanIndexRequest extends FormRequest
{
    /** 認証経路を通過した一覧取得を許可する。 */
    public function authorize(): bool
    {
        return true;
    }

    /** GET本文を採用せず、クエリだけを検証する。 */
    public function validationData(): array
    {
        return ['status' => $this->query('status') ?? ''];
    }

    /** 空文字か正式な状態値だけを受け付ける。 */
    public function rules(): array
    {
        return ['status' => ['bail', 'string', Rule::in(array_column(ReadingPlanStatus::cases(), 'value'))]];
    }

    /** 状態入力のエラー文言を日本語で定義する。 */
    public function messages(): array
    {
        return ['status.string' => '状態が不正です。', 'status.in' => '状態が不正です。'];
    }

    /** 既存一覧の契約どおり標準400を返す。 */
    protected function failedValidation(Validator $validator): void
    {
        abort(400);
    }
}

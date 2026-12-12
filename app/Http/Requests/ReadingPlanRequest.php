<?php

/** 計画の入力境界と型安全なフォーム復元を扱う。 */

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;

class ReadingPlanRequest extends FormRequest
{
    /** 経路の本人認可を通過した入力を検証する。 */
    public function authorize(): bool
    {
        return true;
    }

    /** 正式な書籍と日本時間の期日条件を適用する。 */
    public function rules(): array
    {
        $rules = ['target_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Tokyo')->format('Y-m-d')]];
        if (! $this->route('reading_plan')) {
            $rules['book_id'] = ['bail', 'required', function ($attribute, $value, $fail) {
                if ((! is_string($value) && ! is_int($value)) || ! preg_match('/\A[0-9]+\z/D', (string) $value)) {
                    $fail('選択された書籍は存在しません。');
                }
            }, 'exists:books,id'];
        }

        return $rules;
    }

    /** 各入力欄の正式な日本語エラーを返す。 */
    public function messages(): array
    {
        return ['book_id.required' => '書籍を選択してください。', 'book_id.exists' => '選択された書籍は存在しません。', 'target_date.required' => '期日は必須です。', 'target_date.string' => '期日は有効な日付形式で入力してください。', 'target_date.date_format' => '期日は有効な日付形式で入力してください。', 'target_date.after_or_equal' => '期日は今日以降の日付を指定してください。'];
    }

    /** 許可した型の旧入力だけを元のフォームへ戻す。 */
    public function invalidResponse(array $errors): RedirectResponse
    {
        $plan = $this->route('reading_plan');
        $old = ['target_date' => is_string($this->input('target_date')) ? $this->input('target_date') : ''];
        if (! $plan) {
            $value = $this->input('book_id');
            $old['book_id'] = is_string($value) || is_int($value) ? $value : '';
        }

        return redirect()->route($plan ? 'reading-plans.edit' : 'reading-plans.create', $plan)->withErrors($errors)->withInput($old);
    }

    /** 検証失敗を安全なフォーム応答へ変換する。 */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException($this->invalidResponse($validator->errors()->toArray()));
    }
}

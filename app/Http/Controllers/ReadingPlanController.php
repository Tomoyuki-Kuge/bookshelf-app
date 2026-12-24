<?php

/** 本人の読書計画画面と保存結果を既存Bladeへ接続する。 */

namespace App\Http\Controllers;

use App\Actions\SaveReadingPlan;
use App\Http\Requests\ReadingPlanIndexRequest;
use App\Http\Requests\ReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReadingPlanController extends Controller
{
    /**
     * 本人・状態をDBで絞り込み全件を期日とID順で表示する。
     *
     * @param  ReadingPlanIndexRequest  $request  認証本人と検証済みの状態条件
     * @return View 本人の計画と選択状態を表示する一覧画面
     */
    public function index(ReadingPlanIndexRequest $request): View
    {
        $currentStatus = $request->validated('status');
        $readingPlans = $request->user()->readingPlans()->with('book')->when($currentStatus !== '', fn ($query) => $query->where('status', $currentStatus))->orderBy('target_date')->orderBy('id')->get();
        foreach ($readingPlans as $plan) {
            if ($plan->completed_at) {
                $plan->completed_at = $plan->completed_at->timezone('Asia/Tokyo');
            }
        }

        return view('reading-plans.index', compact('readingPlans', 'currentStatus'));
    }

    /**
     * 全書籍をタイトル順に取得し、候補なしでは案内へ戻す。
     *
     * @return View|RedirectResponse 書籍候補を持つ作成画面、または登録案内付きの書籍一覧への遷移
     */
    public function create(): View|RedirectResponse
    {
        $books = Book::orderBy('title')->get();
        if ($books->isEmpty()) {
            return redirect()->route('books.index')->with('error', '計画に登録できる書籍がありません。先に書籍を登録してください。');
        }

        return view('reading-plans.create', compact('books'));
    }

    /**
     * 認可済み計画の期日編集画面を表示する。
     *
     * @param  ReadingPlan  $readingPlan  本人認可を通過した編集対象
     * @return View 書籍情報と現在の期日を持つ編集画面
     */
    public function edit(ReadingPlan $readingPlan): View
    {
        return view('reading-plans.edit', ['readingPlan' => $readingPlan->load('book')]);
    }

    /**
     * 認証本人の進行中計画を作成する。
     *
     * @param  ReadingPlanRequest  $request  認証本人と検証済みの書籍・期日
     * @return RedirectResponse 成功時の一覧、または入力エラー付きの作成画面への遷移
     */
    public function store(ReadingPlanRequest $request): RedirectResponse
    {
        return $this->save($request, 'create');
    }

    /**
     * 本人かつ未完了の計画に変更を許可する。
     *
     * @param  ReadingPlanRequest  $request  認証本人と検証済みの変更期日
     * @param  ReadingPlan  $readingPlan  本人認可を通過した更新対象
     * @return RedirectResponse 成功時の一覧、または入力エラー付きの編集画面への遷移
     */
    public function update(ReadingPlanRequest $request, ReadingPlan $readingPlan): RedirectResponse
    {
        return $this->save($request, 'update', $readingPlan);
    }

    /**
     * 保存時の競合エラーを正式な入力欄へ戻す。
     *
     * @param  ReadingPlanRequest  $request  認証本人と検証済みの保存内容
     * @param  string  $operation  作成または更新の操作種別
     * @param  ReadingPlan|null  $plan  更新対象。新規作成時はnull
     * @return RedirectResponse 保存結果に対応する一覧または入力フォームへの遷移
     */
    private function save(ReadingPlanRequest $request, string $operation, ?ReadingPlan $plan = null): RedirectResponse
    {
        try {
            app(SaveReadingPlan::class)->execute($request->user(), $operation, $request->validated(), $plan);
        } catch (ValidationException $exception) {
            return $request->invalidResponse($exception->errors());
        }

        return redirect()->route('reading-plans.index')->with('success', $plan ? '読書計画を更新しました。' : '読書計画を作成しました。');
    }

    /**
     * 未完了の本人計画に初回読了日時を記録する。
     *
     * @param  Request  $request  読了を記録する認証本人の要求
     * @param  ReadingPlan  $readingPlan  本人認可を通過した読了対象
     * @return RedirectResponse 完了結果を表示する一覧への遷移
     */
    public function complete(Request $request, ReadingPlan $readingPlan): RedirectResponse
    {
        app(SaveReadingPlan::class)->execute($request->user(), 'complete', [], $readingPlan);

        return redirect()->route('reading-plans.index')->with('success', '読書計画を完了しました。');
    }

    /**
     * 本人の計画と関連通知を原子的に削除する。
     *
     * @param  Request  $request  削除する認証本人の要求
     * @param  ReadingPlan  $readingPlan  本人認可を通過した削除対象
     * @return RedirectResponse 削除結果を表示する一覧への遷移
     */
    public function destroy(Request $request, ReadingPlan $readingPlan): RedirectResponse
    {
        app(SaveReadingPlan::class)->execute($request->user(), 'delete', [], $readingPlan);

        return redirect()->route('reading-plans.index')->with('success', '読書計画を削除しました。');
    }
}

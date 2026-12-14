<?php

/** 本人の読書計画画面と保存結果を既存Bladeへ接続する。 */

namespace App\Http\Controllers;

use App\Actions\SaveReadingPlan;
use App\Http\Requests\ReadingPlanIndexRequest;
use App\Http\Requests\ReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReadingPlanController extends Controller
{
    /** 本人・状態をDBで絞り込み全件を期日とID順で表示する。 */
    public function index(ReadingPlanIndexRequest $request)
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

    /** 全書籍をタイトル順に取得し、候補なしでは案内へ戻す。 */
    public function create()
    {
        $books = Book::orderBy('title')->get();
        if ($books->isEmpty()) {
            return redirect()->route('books.index')->with('error', '計画に登録できる書籍がありません。先に書籍を登録してください。');
        }

        return view('reading-plans.create', compact('books'));
    }

    /** 認可済み計画の期日編集画面を表示する。 */
    public function edit(ReadingPlan $readingPlan)
    {
        return view('reading-plans.edit', ['readingPlan' => $readingPlan->load('book')]);
    }

    /** 認証本人の進行中計画を作成する。 */
    public function store(ReadingPlanRequest $request)
    {
        return $this->save($request, 'create');
    }

    /** 本人かつ未完了の計画に変更を許可する。 */
    public function update(ReadingPlanRequest $request, ReadingPlan $readingPlan)
    {
        return $this->save($request, 'update', $readingPlan);
    }

    /** 保存時の競合エラーを正式な入力欄へ戻す。 */
    private function save(ReadingPlanRequest $request, string $operation, ?ReadingPlan $plan = null)
    {
        try {
            app(SaveReadingPlan::class)->execute($request->user(), $operation, $request->validated(), $plan);
        } catch (ValidationException $exception) {
            return $request->invalidResponse($exception->errors());
        }

        return redirect()->route('reading-plans.index')->with('success', $plan ? '読書計画を更新しました。' : '読書計画を作成しました。');
    }

    /** 未完了の本人計画に初回読了日時を記録する。 */
    public function complete(Request $request, ReadingPlan $readingPlan)
    {
        app(SaveReadingPlan::class)->execute($request->user(), 'complete', [], $readingPlan);

        return redirect()->route('reading-plans.index')->with('success', '読書計画を完了しました。');
    }

    /** 本人の計画と関連通知を原子的に削除する。 */
    public function destroy(Request $request, ReadingPlan $readingPlan)
    {
        app(SaveReadingPlan::class)->execute($request->user(), 'delete', [], $readingPlan);

        return redirect()->route('reading-plans.index')->with('success', '読書計画を削除しました。');
    }
}

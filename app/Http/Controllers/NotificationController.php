<?php

/** 本人宛て通知の全件表示と初回既読日時の保存を担当する。 */

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** 受信者の型とIDを標準関連で限定し、同日時も順序を固定する。 */
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->reorder()->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('notifications.index', compact('notifications'));
    }

    /** ロック後の状態で未読を判定し、再操作では初回の保存値を保持する。 */
    public function read(Request $request, string $id): RedirectResponse
    {
        abort_unless(Str::isUuid($id), 404);

        DB::transaction(function () use ($request, $id) {
            $notification = $request->user()->notifications()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($notification->read_at === null) {
                $notification->markAsRead();
            }
        });

        return redirect()->route('notifications.index')->with('success', '通知を既読にしました。');
    }
}

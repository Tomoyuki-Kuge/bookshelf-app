<?php

/** 認証利用者本人の読書レポートを既存画面へ渡す。 */

namespace App\Http\Controllers;

use App\Support\ReadingReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /** 外部の利用者IDや期間指定を使わず、本人の全期間を表示する。 */
    public function index(Request $request, ReadingReport $report): View
    {
        return view('reports.index', ['stats' => $report->forUser($request->user()->id)]);
    }
}

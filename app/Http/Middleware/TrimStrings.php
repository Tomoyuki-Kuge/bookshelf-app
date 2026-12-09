<?php

/** 一覧GETの条件だけは元の空白を保ち、他の入力には通常の空白除去を適用する。 */

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /** 一覧GETの条件だけを退避し、他経路や次のリクエストへ例外状態を残さない。 */
    protected function clean($request)
    {
        if (! $request->isMethod('GET') || $request->path() !== '/') {
            parent::clean($request);

            return;
        }

        $conditions = array_intersect_key($request->query->all(), array_flip(['keyword', 'genre', 'sort', 'page']));
        foreach ($conditions as $key => $value) {
            $request->query->remove($key);
        }
        try {
            parent::clean($request);
        } finally {
            $request->query->add($conditions);
        }
    }

    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];
}

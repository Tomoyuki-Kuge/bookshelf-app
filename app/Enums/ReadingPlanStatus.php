<?php

/** 読書計画の状態と既存画面の表示を定義する。 */

namespace App\Enums;

enum ReadingPlanStatus: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Expired = 'expired';

    /** 画面で使う日本語の状態名を返す。 */
    public function label(): string
    {
        return match ($this) {
            self::InProgress => '進行中', self::Completed => '完了', self::Expired => '期限切れ'
        };
    }

    /** 状態別のバッジ配色を返す。 */
    public function badgeClass(): string
    {
        return match ($this) {
            self::InProgress => 'bg-blue-100 text-blue-800', self::Completed => 'bg-green-100 text-green-800', self::Expired => 'bg-red-100 text-red-800'
        };
    }
}

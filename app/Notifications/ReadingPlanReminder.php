<?php

/** 送信時点の書名と期日を保持する読書計画のDB通知。 */

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class ReadingPlanReminder extends Notification
{
    public function __construct(public int $planId, public string $bookTitle, public string $targetDate, public string $timing) {}

    /** キューを介さず標準DB通知として保存する。 */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** 通知後の計画変更に影響されない表示値と重複判定値を保存する。 */
    public function toDatabase(object $notifiable): array
    {
        $title = match ($this->timing) {
            'three_days_before' => '読了予定日まであと3日です',
            'on_due_date' => '本日が読了予定日です',
            'three_days_after' => '読了予定日から3日が経過しました',
        };
        $ending = $this->timing === 'three_days_after' ? 'でした。' : 'です。';

        return ['plan_id' => $this->planId, 'book_title' => $this->bookTitle, 'timing' => $this->timing, 'title' => $title,
            'body' => "『{$this->bookTitle}』の読了予定日は{$this->targetDate}{$ending}", 'target_date' => $this->targetDate];
    }
}

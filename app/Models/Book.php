<?php

/** 書籍情報と検索条件・作成者・ジャンル・レビューの関連を管理する。 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 書籍と関連データを扱うモデル。
 */
class Book extends Model
{
    use HasFactory;

    protected $casts = ['published_date' => 'date'];

    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = ['user_id', 'title', 'author', 'isbn', 'published_date', 'image_url', 'description'];

    /** WebとAPIで同じ文字比較・記号エスケープによる部分一致検索を適用する。 */
    public function scopeMatchingKeyword(Builder $query, string $keyword): void
    {
        if ($keyword === '') {
            return;
        }
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword).'%';
        $query->where(function (Builder $query) use ($pattern) {
            $query->whereRaw("LOWER(title) COLLATE utf8mb4_bin LIKE LOWER(?) COLLATE utf8mb4_bin ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(author) COLLATE utf8mb4_bin LIKE LOWER(?) COLLATE utf8mb4_bin ESCAPE '!'", [$pattern]);
        });
    }

    /**
     * 書籍を登録した利用者を取得する。
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 書籍のジャンルと紐付け日時を取得する。
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class)->withTimestamps();
    }

    /**
     * 書籍に投稿されたレビューを取得する。
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * この書籍をお気に入り登録した利用者を取得する。
     */
    public function favoritedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    /** 関連する読書計画の履歴を取得する。 */
    public function readingPlans(): HasMany
    {
        return $this->hasMany(ReadingPlan::class);
    }
}

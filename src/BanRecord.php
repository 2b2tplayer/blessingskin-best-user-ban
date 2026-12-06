<?php

namespace UserBan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class BanRecord extends Model
{
    protected $table = 'user_bans';

    protected $fillable = [
        'user_id',
        'reason',
        'banned_at',
        'expires_at',
        'is_permanent',
        'banned_by',
    ];

    protected $casts = [
        'is_permanent' => 'boolean',
        'banned_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * 关联被封禁的用户
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'uid');
    }

    /**
     * 关联执行封禁的管理员
     */
    public function bannedBy()
    {
        return $this->belongsTo(User::class, 'banned_by', 'uid');
    }

    /**
     * 检查用户是否被封禁
     */
    public static function isBanned($userId): bool
    {
        return self::where('user_id', $userId)
            ->where(function ($query) {
                $query->where('is_permanent', true)
                    ->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    /**
     * 获取用户的有效封禁记录
     * 如果封禁已过期，自动解封（恢复 permission 为 NORMAL）
     */
    public static function getActiveBan($userId): ?BanRecord
    {
        $ban = self::where('user_id', $userId)
            ->where(function ($query) {
                $query->where('is_permanent', true)
                    ->orWhere('expires_at', '>', now());
            })
            ->first();

        // 如果没有有效封禁，检查用户是否需要自动解封
        if (!$ban) {
            $user = User::find($userId);
            if ($user && $user->permission == User::BANNED) {
                // 检查是否存在已过期的封禁记录
                $expiredBan = self::where('user_id', $userId)
                    ->where('is_permanent', false)
                    ->where('expires_at', '<=', now())
                    ->latest()
                    ->first();

                if ($expiredBan) {
                    // 自动解封：恢复 permission 为 NORMAL
                    $user->permission = User::NORMAL;
                    $user->save();
                }
            }
        }

        return $ban;
    }

    /**
     * 检查并自动解封已过期的用户
     * 用于批量检查时调用
     */
    public static function autoUnbanExpired(): int
    {
        $count = 0;

        // 查找所有已过期但 permission 仍为 BANNED 的用户
        $expiredBans = self::where('is_permanent', false)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expiredBans as $ban) {
            $user = User::find($ban->user_id);
            if ($user && $user->permission == User::BANNED) {
                $user->permission = User::NORMAL;
                $user->save();
                $count++;
            }
        }

        return $count;
    }
}
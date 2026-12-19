<?php

namespace App\Policies;

use App\Models\User;
use App\Models\AttendanceRecord;
use Illuminate\Auth\Access\HandlesAuthorization;

class AttendanceRecordPolicy
{
    /**
     * 自分の勤怠記録のみ更新・削除許可
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id || (string) $user->admin_status === '管理者';
    }

    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id || (string) $user->admin_status === '管理者';
    }
}

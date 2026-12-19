<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use Laravel\Sanctum\Sanctum;

class AttendanceRecordController extends Controller
{
    /**
     * 勤怠一覧API
     */
    public function index(IndexAttendanceRecordRequest $request)
    {
        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = AttendanceRecord::query()->with(['user', 'break_times', 'applications'])
        ->when($validated['user_id'] ?? null, function ($query, $userId) {
            $query->where('user_id', $userId);
        })
        ->when($validated['date'] ?? null, function ($query, $date) {
            $query->whereDate('date', $date);
        })
        ->when($validated['month'] ?? null, function ($query, $month) {
            $date = strlen($month) === 7
                ? Carbon::createFromFormat('Y-m', $month)
                : Carbon::parse($month);
            $query->whereBetween('date', [
                $date->copy()->startOfMonth()->toDateString(),
                $date->copy()->endOfMonth()->toDateString(),
            ]);
        });

        $records = $query->paginate($perPage);
        $attendanceRecord = $query->latest('date')->paginate($perPage);

        return AttendanceRecordResource::collection($attendanceRecord);
    }

    /**
     * 勤怠詳細API
     */
    public function show(AttendanceRecord $attendanceRecord)
    {
        $attendanceRecord->load(['user', 'break_times', 'applications']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 勤怠登録API
     */
    public function store(StoreAttendanceRecordRequest $request)
    {
        $validated = $request->validated();

        $totalTime = $this->calculateTotalTimeSeconds(
            $validated['date'],
            $validated['clock_in'] ?? null,
            $validated['clock_out'] ?? null,
            0
        );

        $attendanceRecord = $request->user()->attendance_records()->create([
            ...$validated,
            'total_time' => $totalTime,
            'total_break_time' => '1:00:00',
            'attendance_status' => '3',
        ]);
        $attendanceRecord->load(['user', 'break_times']);

        return (new AttendanceRecordResource($attendanceRecord))
            ->response()
            ->setStatusCode(201);
    }
    //total_time計算用コード
    private function calculateTotalTimeSeconds(string $date, ?string $clockIn, ?string $clockOut, int $breakSeconds = 0): string
    {
        if (! $clockIn || ! $clockOut) {
            return '00:00:00';
        }

        $start = Carbon::parse($date . ' ' . $clockIn);
        $end = Carbon::parse($date . ' ' . $clockOut);

        $workSeconds = $start->diffInSeconds($end);
        //休憩は1時間としました
        $breakSeconds = '3600';
        $netSeconds = max(0, $workSeconds - $breakSeconds);

        $hours = intdiv($netSeconds, 3600);
        $minutes = intdiv($netSeconds % 3600, 60);
        $seconds = $netSeconds % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    /**
     * 勤怠更新API
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord)
    {
        \Illuminate\Support\Facades\Log::info('auth_user_check', [
    'id' => $request->user()?->id,
    'admin_status' => $request->user()?->admin_status,
    'type' => gettype($request->user()?->admin_status),
]);

        $validated = $request->validated();

        $date = $validated['date'] ?? $attendanceRecord->date;
        $clockIn = array_key_exists('clock_in', $validated) ? $validated['clock_in'] : $attendanceRecord->clock_in;
        $clockOut = array_key_exists('clock_out', $validated) ? $validated['clock_out'] : $attendanceRecord->clock_out;

        //休憩は1時間としました
        $breakSeconds = '3600';

        $totalTime = $this->calculateTotalTimeSeconds(
            (string) $date,
            $clockIn,
            $clockOut,
            $breakSeconds
        );

        $this->authorize('update', $attendanceRecord);
        $attendanceRecord->update([
            ...$validated,
            'total_time' => $totalTime,
        ]);
        $attendanceRecord->load(['user', 'break_times']);

        return new AttendancerecordResource($attendanceRecord);
    }

    /**
     * 勤怠削除API
     */
    public function destroy(Request $request, AttendanceRecord $attendanceRecord)
    {
        $this->authorize('delete', $attendanceRecord);
        $attendanceRecord->delete();

        return response()->json(null, 204);
    }
}

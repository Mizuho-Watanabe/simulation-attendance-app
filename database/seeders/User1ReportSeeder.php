<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\AttendanceRecord;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class User1ReportSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //過去5ヶ月分の勤怠記録（平日の中からランダムに15日選び、レコードを生成する）
        for ($i = 5; $i >= 1; $i--) {
            $targetMonth = Carbon::now()->subMonths($i);
            $startOfMonth = $targetMonth->copy()->startOfMonth();
            $endOfMonth = $targetMonth->copy()->endOfMonth();

            $weekdays = [];
            foreach (CarbonPeriod::create($startOfMonth, $endOfMonth) as $date) {
                if (!$date->isWeekend()) {
                    $weekdays[] = $date->copy();
                }
            }
            $selectedDates = collect($weekdays)
                ->random(min(15, count($weekdays)))
                ->sortBy(fn ($date) => $date->timestamp)
                ->values();
            foreach ($selectedDates as $workDate) {
                AttendanceRecord::factory()->create([
                        'user_id' => 1,
                        'date' => $workDate->format('Y-m-d'),
                        'total_break_time' => '1:00',
                        'total_time' => '8:00',
                        'attendance_status' => '3',
                ]);
            }
        }
        //当月17日分の勤怠記録（平日の中からランダムで17日、指定された勤務内容をシャッフルして当てはめる）
        $startOfMonth = Carbon::now()->startOfMonth();
        $endOfMonth = Carbon::now()->endOfMonth();

        $thisMonthWeekdays = [];
        foreach (CarbonPeriod::create($startOfMonth, $endOfMonth) as $date) {
            if (!$date->isWeekend()) {
                $thisMonthWeekdays[] = $date->copy();
            }
        }

        $selectedDates = collect($thisMonthWeekdays)
            ->random(min(17, count($thisMonthWeekdays)))
            ->sortBy(fn ($date) => $date->timestamp)
            ->values();

        $patterns = array_merge(
            array_fill(0, 10, ['clock_in' => '09:00', 'clock_out' => '18:00', 'total_time' => '8:00']), // 通常
            array_fill(0, 3,  ['clock_in' => '09:00', 'clock_out' => '20:00', 'total_time' => '10:00']), // 残業
            array_fill(0, 2,  ['clock_in' => '09:30', 'clock_out' => '18:00', 'total_time' => '7:30']), // 遅刻
            array_fill(0, 1,  ['clock_in' => '09:00', 'clock_out' => '17:00', 'total_time' => '7:00']), // 早退
            array_fill(0, 1,  ['clock_in' => '08:00', 'clock_out' => '21:00', 'total_time' => '12:00'])  // 長時間労働
        );

        shuffle($patterns);

        foreach ($selectedDates as $index => $workDate) {
            $pattern = $patterns[$index];

            $clockIn = $workDate->copy()->setTimeFromTimeString($pattern['clock_in']);
            $clockOut = $workDate->copy()->setTimeFromTimeString($pattern['clock_out']);
            $totalTime = $workDate->copy()->setTimeFromTimeString($pattern['total_time']);

            AttendanceRecord::factory()->create([
                'user_id' => 1,
                'date' => $workDate->format('Y-m-d'),
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'total_break_time' => '1:00',
                'total_time' => $totalTime,
                'attendance_status' => '3',
            ]);
        }
    }
}

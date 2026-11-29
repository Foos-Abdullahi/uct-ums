<?php

namespace App\Actions\Academics;

use App\Models\Course;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class BuildSemesterAttendance
{
    /**
     * Semester-by-semester attendance overview across every recorded lecture.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(?int $programId = null): array
    {
        $statusCounts = StudentAttendance::query()
            ->join('courses', 'courses.id', '=', 'student_attendances.course_id')
            ->when($programId, fn (Builder $query) => $query->where('courses.program_id', $programId))
            ->selectRaw('courses.semester as semester, student_attendances.status as status, count(*) as total, max(student_attendances.date) as last_date')
            ->groupBy('courses.semester', 'student_attendances.status')
            ->get()
            ->groupBy('semester');

        $sessions = StudentAttendance::query()
            ->join('courses', 'courses.id', '=', 'student_attendances.course_id')
            ->when($programId, fn (Builder $query) => $query->where('courses.program_id', $programId))
            ->select('courses.semester as semester', 'student_attendances.course_id', 'student_attendances.date')
            ->distinct()
            ->get()
            ->groupBy('semester')
            ->map->count();

        $students = Student::query()
            ->where('enrollment_status', 'enrolled')
            ->when($programId, fn (Builder $query) => $query->where('program_id', $programId))
            ->selectRaw('current_semester, count(*) as total')
            ->groupBy('current_semester')
            ->pluck('total', 'current_semester');

        $courses = Course::query()
            ->when($programId, fn (Builder $query) => $query->where('program_id', $programId))
            ->selectRaw('semester, count(*) as total')
            ->groupBy('semester')
            ->pluck('total', 'semester');

        return collect(range(1, (int) config('academic.total_semesters')))
            ->map(function (int $number) use ($statusCounts, $sessions, $students, $courses): array {
                $rows = $statusCounts->get($number, collect());
                $count = fn (string $status): int => (int) ($rows->firstWhere('status', $status)?->total ?? 0);
                $records = (int) $rows->sum('total');
                $lastDate = $rows->max('last_date');

                return [
                    'semester_number' => $number,
                    'name' => "Semester {$number}",
                    'level' => 'Year '.(int) ceil($number / 2),
                    'students_count' => (int) ($students[$number] ?? 0),
                    'courses_count' => (int) ($courses[$number] ?? 0),
                    'sessions_count' => (int) ($sessions[$number] ?? 0),
                    'records_count' => $records,
                    'present' => $count('present'),
                    'late' => $count('late'),
                    'absent' => $count('absent'),
                    'excused' => $count('excused'),
                    'rate' => $this->rate($count('present'), $count('late'), $records),
                    'last_recorded' => $lastDate ? substr((string) $lastDate, 0, 10) : null,
                ];
            })
            ->all();
    }

    /**
     * Paginated attendance rows (one per student, lecture day and course).
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function records(int $semester, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->query($semester, $filters)
            ->with(['student.user:id,name', 'course:id,code,name'])
            ->orderByDesc('date')
            ->orderBy('course_id')
            ->orderBy('student_id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (StudentAttendance $record): array => $this->row($record));
    }

    /**
     * Status totals for the current filters (ignoring the status filter itself).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int|float|null>
     */
    public function summary(int $semester, array $filters): array
    {
        $counts = $this->query($semester, [...$filters, 'status' => null])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $records = (int) $counts->sum();

        return [
            'records' => $records,
            'present' => (int) ($counts['present'] ?? 0),
            'late' => (int) ($counts['late'] ?? 0),
            'absent' => (int) ($counts['absent'] ?? 0),
            'excused' => (int) ($counts['excused'] ?? 0),
            'rate' => $this->rate((int) ($counts['present'] ?? 0), (int) ($counts['late'] ?? 0), $records),
            'students' => Student::query()
                ->where('enrollment_status', 'enrolled')
                ->where('current_semester', $semester)
                ->when($filters['program_id'] ?? null, fn (Builder $query, int $programId) => $query->where('program_id', $programId))
                ->count(),
            'lecture_days' => $this->query($semester, [...$filters, 'status' => null])
                ->select('course_id', 'date')
                ->distinct()
                ->get()
                ->count(),
        ];
    }

    /**
     * Attendance rate per course in the semester for the current filters.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function courseBreakdown(int $semester, array $filters): array
    {
        $counts = $this->query($semester, [...$filters, 'course_id' => null, 'status' => null])
            ->selectRaw('course_id, status, count(*) as total')
            ->groupBy('course_id', 'status')
            ->get()
            ->groupBy('course_id');

        return Course::query()
            ->where('semester', $semester)
            ->when($filters['program_id'] ?? null, fn (Builder $query, int $programId) => $query->where('program_id', $programId))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(function (Course $course) use ($counts): array {
                $rows = $counts->get($course->id, collect());
                $records = (int) $rows->sum('total');

                return [
                    'id' => $course->id,
                    'code' => $course->code,
                    'name' => $course->name,
                    'records' => $records,
                    'rate' => $this->rate((int) ($rows->firstWhere('status', 'present')?->total ?? 0), (int) ($rows->firstWhere('status', 'late')?->total ?? 0), $records),
                ];
            })
            ->all();
    }

    /**
     * One student's whole-semester attendance, grouped by course.
     *
     * @return array{
     *     summary: array<string, int|float|null>,
     *     courses: list<array<string, mixed>>
     * }
     */
    public function studentReport(int $semester, Student $student, ?int $courseId = null): array
    {
        $records = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereHas('course', fn (Builder $course) => $course->where('semester', $semester))
            ->when($courseId, fn (Builder $query) => $query->where('course_id', $courseId))
            ->with('course:id,code,name')
            ->orderBy('date')
            ->get();

        $summarise = function ($group): array {
            $count = fn (string $status): int => $group->where('status', $status)->count();

            return [
                'total' => $group->count(),
                'present' => $count('present'),
                'late' => $count('late'),
                'absent' => $count('absent'),
                'excused' => $count('excused'),
                'rate' => $this->rate($count('present'), $count('late'), $group->count()),
            ];
        };

        return [
            'summary' => $summarise($records),
            'courses' => $records->groupBy('course_id')
                ->map(fn ($group): array => [
                    'code' => $group->first()->course?->code,
                    'name' => $group->first()->course?->name ?? $group->first()->course_name,
                    ...$summarise($group),
                    'records' => $group->map(fn (StudentAttendance $record): array => [
                        'id' => $record->id,
                        'date' => $record->date->toDateString(),
                        'status' => $record->status,
                        'notes' => $record->notes,
                    ])->values()->all(),
                ])
                ->sortBy('code')
                ->values()
                ->all(),
        ];
    }

    /**
     * Every matching row, for the CSV export.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function export(int $semester, array $filters): array
    {
        return $this->query($semester, $filters)
            ->with(['student.user:id,name', 'course:id,code,name'])
            ->orderByDesc('date')
            ->orderBy('course_id')
            ->orderBy('student_id')
            ->get()
            ->map(fn (StudentAttendance $record): array => $this->row($record))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentAttendance>
     */
    private function query(int $semester, array $filters): Builder
    {
        return StudentAttendance::query()
            ->whereHas('course', function (Builder $course) use ($semester, $filters) {
                $course->where('semester', $semester)
                    ->when($filters['program_id'] ?? null, fn (Builder $query, int $programId) => $query->where('program_id', $programId));
            })
            ->when($filters['course_id'] ?? null, fn (Builder $query, int $courseId) => $query->where('course_id', $courseId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('date', '<=', $to))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->whereHas('student', function (Builder $student) use ($search) {
                    $student->where('matric_no', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%"));
                });
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function row(StudentAttendance $record): array
    {
        return [
            'id' => $record->id,
            'date' => $record->date->toDateString(),
            'status' => $record->status,
            'notes' => $record->notes,
            'student' => [
                'id' => $record->student_id,
                'name' => $record->student?->user?->name ?? 'Unknown',
                'matric_no' => $record->student?->matric_no,
            ],
            'course' => [
                'code' => $record->course?->code,
                'name' => $record->course?->name ?? $record->course_name,
            ],
        ];
    }

    private function rate(int $present, int $late, int $records): ?float
    {
        return $records > 0 ? round((($present + $late) / $records) * 100, 1) : null;
    }
}

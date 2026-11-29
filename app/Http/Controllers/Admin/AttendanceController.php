<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Academics\BuildSemesterAttendance;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    /**
     * Semester-level attendance overview.
     */
    public function index(Request $request, BuildSemesterAttendance $attendance): Response
    {
        $programId = $request->integer('program_id') ?: null;
        $semesters = collect($attendance->overview($programId));

        $records = $semesters->sum('records_count');
        $attended = $semesters->sum(fn (array $semester): int => $semester['present'] + $semester['late']);

        return Inertia::render('Admin/attendance/index', [
            'stats' => Inertia::defer(fn () => [
                'total_students' => $semesters->sum('students_count'),
                'total_sessions' => $semesters->sum('sessions_count'),
                'total_records' => $records,
                'overall_rate' => $records > 0 ? round(($attended / $records) * 100, 1) : null,
            ]),
            'semesters' => $semesters->all(),
            'programs' => Program::query()->orderBy('name')->get(['id', 'name', 'code']),
            'filters' => ['program_id' => $programId ? (string) $programId : 'all'],
        ]);
    }

    /**
     * Attendance list (student, date, course, status) for one semester.
     */
    public function show(Request $request, int $semester, BuildSemesterAttendance $attendance): Response
    {
        $this->guardSemester($semester);

        $filters = $this->filters($request);
        $perPage = in_array($request->integer('per_page'), [10, 15, 25, 50, 100], true) ? $request->integer('per_page') : 15;

        return Inertia::render('Admin/attendance/show', [
            'semester' => [
                'number' => $semester,
                'name' => "Semester {$semester}",
                'level' => 'Year '.(int) ceil($semester / 2),
            ],
            'records' => $attendance->records($semester, $filters, $perPage),
            'summary' => $attendance->summary($semester, $filters),
            'course_stats' => $attendance->courseBreakdown($semester, $filters),
            'courses' => Course::query()->where('semester', $semester)->orderBy('code')->get(['id', 'code', 'name']),
            'programs' => Program::query()->orderBy('name')->get(['id', 'name', 'code']),
            'filters' => [
                'course_id' => $filters['course_id'] ? (string) $filters['course_id'] : 'all',
                'program_id' => $filters['program_id'] ? (string) $filters['program_id'] : 'all',
                'search' => $filters['search'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'status' => $filters['status'] ?? 'all',
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Download the filtered attendance list as CSV.
     */
    public function export(Request $request, int $semester, BuildSemesterAttendance $attendance): StreamedResponse
    {
        $this->guardSemester($semester);

        $rows = $attendance->export($semester, $this->filters($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Matric No', 'Student', 'Date', 'Course Code', 'Course', 'Status', 'Notes']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['student']['matric_no'],
                    $row['student']['name'],
                    $row['date'],
                    $row['course']['code'],
                    $row['course']['name'],
                    ucfirst($row['status']),
                    $row['notes'],
                ]);
            }

            fclose($out);
        }, "attendance-semester-{$semester}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * One student's whole-semester attendance (printable).
     */
    public function student(Request $request, int $semester, Student $student, BuildSemesterAttendance $attendance): Response
    {
        $this->guardSemester($semester);

        $courseId = $request->integer('course_id') ?: null;
        $student->load(['user', 'program']);

        return Inertia::render('Admin/attendance/student', [
            'semester' => ['number' => $semester, 'name' => "Semester {$semester}"],
            'student' => [
                'id' => $student->id,
                'name' => $student->user?->name ?? 'Unknown',
                'matric_no' => $student->matric_no,
                'photo_url' => $student->photo_url,
                'program' => $student->program?->name,
                'section' => $student->section,
                'academic_year' => $student->academic_year,
            ],
            'report' => $attendance->studentReport($semester, $student, $courseId),
            'course_id' => $courseId,
            'generated_at' => now()->format('d M Y'),
        ]);
    }

    /**
     * Download one student's semester attendance as CSV.
     */
    public function studentExport(Request $request, int $semester, Student $student, BuildSemesterAttendance $attendance): StreamedResponse
    {
        $this->guardSemester($semester);

        $student->load('user');
        $report = $attendance->studentReport($semester, $student, $request->integer('course_id') ?: null);
        $name = $student->user?->name ?? 'Unknown';

        return response()->streamDownload(function () use ($report, $student, $name) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Matric No', 'Student', 'Date', 'Course Code', 'Course', 'Status', 'Notes']);

            foreach ($report['courses'] as $course) {
                foreach ($course['records'] as $record) {
                    fputcsv($out, [$student->matric_no, $name, $record['date'], $course['code'], $course['name'], ucfirst($record['status']), $record['notes']]);
                }
            }

            fclose($out);
        }, "attendance-{$student->matric_no}-semester-{$semester}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{course_id: int|null, program_id: int|null, search: string|null, from: string|null, to: string|null, status: string|null}
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'program_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'status' => ['nullable', 'in:all,present,absent,late,excused'],
        ]);

        return [
            'course_id' => ! empty($validated['course_id']) ? (int) $validated['course_id'] : null,
            'program_id' => ! empty($validated['program_id']) ? (int) $validated['program_id'] : null,
            'search' => $validated['search'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'status' => ! empty($validated['status']) && $validated['status'] !== 'all' ? $validated['status'] : null,
        ];
    }

    private function guardSemester(int $semester): void
    {
        abort_unless($semester >= 1 && $semester <= (int) config('academic.total_semesters'), 404);
    }
}

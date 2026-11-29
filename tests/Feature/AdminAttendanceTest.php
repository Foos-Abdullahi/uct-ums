<?php

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function attendanceFixture(): array
{
    $program = Program::factory()->create();
    $course = Course::factory()->create(['program_id' => $program->id, 'semester' => 3]);
    $otherCourse = Course::factory()->create(['program_id' => $program->id, 'semester' => 4]);

    $present = Student::factory()->create(['program_id' => $program->id, 'current_semester' => 3, 'enrollment_status' => 'enrolled']);
    $absent = Student::factory()->create(['program_id' => $program->id, 'current_semester' => 3, 'enrollment_status' => 'enrolled']);

    foreach (['2026-10-01', '2026-10-02'] as $date) {
        StudentAttendance::factory()->create(['student_id' => $present->id, 'course_id' => $course->id, 'date' => $date, 'status' => 'present']);
        StudentAttendance::factory()->create(['student_id' => $absent->id, 'course_id' => $course->id, 'date' => $date, 'status' => 'absent']);
    }

    StudentAttendance::factory()->create(['student_id' => $present->id, 'course_id' => $otherCourse->id, 'date' => '2026-10-03', 'status' => 'absent']);

    return compact('course', 'present', 'absent');
}

test('overview aggregates attendance per semester', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    attendanceFixture();

    $this->actingAs($admin)
        ->get(route('admin.attendance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/attendance/index')
            ->has('semesters', 8)
            ->where('semesters.2.semester_number', 3)
            ->where('semesters.2.sessions_count', 2)
            ->where('semesters.2.records_count', 4)
            ->where('semesters.2.rate', 50)
            ->where('semesters.3.absent', 1));
});

test('semester list shows student, date, course and status rows', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    ['course' => $course, 'absent' => $absent] = attendanceFixture();

    $this->actingAs($admin)
        ->get(route('admin.attendance.show', 3))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/attendance/show')
            ->has('records.data', 4)
            ->where('records.data.0.date', '2026-10-02')
            ->where('records.data.0.course.code', $course->code)
            ->has('records.data.0.student.name')
            ->where('summary.records', 4)
            ->where('summary.absent', 2)
            ->where('summary.rate', 50)
            ->where('summary.lecture_days', 2));

    $this->actingAs($admin)
        ->get(route('admin.attendance.show', ['semester' => 3, 'status' => 'absent']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.student.id', $absent->id)
            ->where('records.data.0.status', 'absent')
            ->where('summary.records', 4));
});

test('semester list can be limited by course, date range and search', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    ['course' => $course, 'present' => $present] = attendanceFixture();
    $present->user->update(['name' => 'Zainab Matrix']);

    $this->actingAs($admin)
        ->get(route('admin.attendance.show', ['semester' => 3, 'course_id' => $course->id, 'search' => 'Matrix', 'from' => '2026-10-02']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.student.id', $present->id)
            ->where('records.data.0.date', '2026-10-02'));
});

test('attendance can be exported as csv and unknown semesters 404', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    attendanceFixture();

    $response = $this->actingAs($admin)->get(route('admin.attendance.export', 3));
    $response->assertOk();
    expect($response->streamedContent())->toContain('Matric No')->toContain('2026-10-01')->toContain('Absent');

    $this->actingAs($admin)->get(route('admin.attendance.show', 9))->assertNotFound();
});

test('attendance requires the attendance permission', function () {
    $this->seed(RolePermissionSeeder::class);

    $this->actingAs(User::factory()->role(UserRole::Registrar)->create())
        ->get(route('admin.attendance.index'))->assertOk();

    $this->actingAs(User::factory()->role(UserRole::Finance)->create())
        ->get(route('admin.attendance.index'))->assertForbidden();
});

test('a student semester attendance report lists every course and can be exported', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    ['course' => $course, 'absent' => $absent] = attendanceFixture();

    $this->actingAs($admin)
        ->get(route('admin.attendance.student', ['semester' => 3, 'student' => $absent->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/attendance/student')
            ->where('student.id', $absent->id)
            ->where('report.summary.total', 2)
            ->where('report.summary.absent', 2)
            ->where('report.summary.rate', 0)
            ->has('report.courses', 1)
            ->where('report.courses.0.code', $course->code)
            ->has('report.courses.0.records', 2));

    $response = $this->actingAs($admin)->get(route('admin.attendance.student.export', ['semester' => 3, 'student' => $absent->id]));
    $response->assertOk();
    expect($response->streamedContent())->toContain($absent->matric_no)->toContain('2026-10-02')->toContain('Absent');
});

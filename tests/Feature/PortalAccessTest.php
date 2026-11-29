<?php

use App\Enums\FeeStatus;
use App\Enums\UserRole;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\User;

test('unpaid students are redirected to the locked fees screen', function () {
    $student = Student::factory()->create(['fee_status' => FeeStatus::Unpaid]);
    $this->actingAs($student->user);

    $response = $this->get(route('student.dashboard'));

    $response->assertRedirect(route('student.fees.locked'));
});

test('paid students can access their dashboard', function () {
    $student = Student::factory()->paid()->create();
    $this->actingAs($student->user);

    $response = $this->get(route('student.dashboard'));

    $response->assertOk();
});

test('unpaid students can access the fees payment page', function () {
    $student = Student::factory()->create(['fee_status' => FeeStatus::Unpaid]);
    $this->actingAs($student->user);

    $response = $this->get(route('student.fees.index'));

    $response->assertOk();
});

test('locked screen shows the exact outstanding balance', function () {
    $student = Student::factory()->create(['fee_status' => FeeStatus::Partial]);
    StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'amount' => 250,
        'paid_amount' => 150,
    ]);

    $this->actingAs($student->user)
        ->get(route('student.fees.locked'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Student/fees/locked')
            ->where('balance', 100));
});

test('locked students can only reach finance pages', function () {
    $student = Student::factory()->create(['fee_status' => FeeStatus::Unpaid]);
    $this->actingAs($student->user);

    foreach (['student.grades.index', 'student.attendance.index', 'student.courses.index', 'profile.edit'] as $name) {
        $this->get(route($name))->assertRedirect(route('student.fees.locked'));
    }

    $this->get(route('student.fees.index'))->assertOk();
    $this->get(route('student.fees.statement'))->assertOk();
});

test('paid students are sent away from the locked screen', function () {
    $student = Student::factory()->paid()->create();

    $this->actingAs($student->user)
        ->get(route('student.fees.locked'))
        ->assertRedirect(route('student.dashboard'));
});

test('registrar cannot access finance portal routes', function () {
    $user = User::factory()->role(UserRole::Registrar)->create();
    $this->actingAs($user);

    $response = $this->get(route('finance.dashboard'));

    $response->assertForbidden();
});

test('super admin cannot access another role portal routes', function () {
    $user = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($user);

    $response = $this->get(route('registrar.dashboard'));

    $response->assertForbidden();
});

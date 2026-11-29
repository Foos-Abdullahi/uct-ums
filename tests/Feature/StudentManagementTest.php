<?php

use App\Enums\UserRole;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentGrade;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/**
 * Build an in-memory .xlsx file matching the student import template columns.
 */
function makeStudentImportFile(array $rows): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    $headers = [
        'Name', 'Email', 'Password', 'Matric No', 'Program', 'Current Semester',
        'Phone', 'Gender', 'Date of Birth', 'Address', 'Fee Status',
        'Enrollment Status', 'Enrollment Date', 'GPA', 'Graduation Date',
    ];
    $sheet->fromArray($headers, null, 'A1');

    foreach ($rows as $index => $row) {
        $sheet->fromArray($row, null, 'A'.($index + 2));
    }

    $writer = new Xlsx($spreadsheet);
    ob_start();
    $writer->save('php://output');
    $content = ob_get_clean();

    return UploadedFile::fake()->createWithContent('students.xlsx', $content);
}

/**
 * Build an in-memory .xlsx file matching the legacy MPU list layout:
 * title rows on top, then a Number/ID/Full Names header.
 */
function makeLegacyStudentImportFile(array $rows, string $fileName = 'legacy_students.xlsx'): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setCellValue('A1', 'MPU University');
    $sheet->setCellValue('B2', 'Department List');
    $sheet->fromArray([null, 'Number', 'ID', 'Full Names'], null, 'A3');

    foreach ($rows as $index => $row) {
        $sheet->fromArray([null, $index + 1, $row['id'], $row['name']], null, 'A'.($index + 4));
    }

    $writer = new Xlsx($spreadsheet);
    ob_start();
    $writer->save('php://output');
    $content = ob_get_clean();

    return UploadedFile::fake()->createWithContent($fileName, $content);
}

// ─── Import ───────────────────────────────────────────────────────────────────

test('admin can import students from an excel file', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create(['name' => 'Bachelor of Science in Software Engineering']);

    $rows = [
        ['Kwame Mensah', 'kwame.mensah@example.com', 'password123', 'UCT-2026-00001', $program->name, '1', '+233241234567', 'Male', '2002-05-15', 'Accra, Ghana', 'unpaid', 'enrolled', '2026-09-01', '', ''],
        ['Ama Owusu', 'ama.owusu@example.com', '', '', $program->name, '3', '', 'Female', '', '', '', '', '', '3.40', ''],
    ];

    $response = $this->post(route('admin.students.import'), ['file' => makeStudentImportFile($rows)]);

    $response->assertOk()
        ->assertJson(['imported' => 2, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('users', [
        'email' => 'kwame.mensah@example.com',
        'role' => UserRole::Student->value,
    ]);
    $this->assertDatabaseHas('users', ['email' => 'ama.owusu@example.com']);
    $this->assertDatabaseHas('students', [
        'matric_no' => 'UCT-2026-00001',
        'program_id' => $program->id,
        'current_semester' => 1,
        'gender' => 'Male',
        'enrollment_status' => 'enrolled',
    ]);
    $this->assertDatabaseHas('students', [
        'matric_no' => 'UCT-2026-00002',
        'current_semester' => 3,
        'gpa' => 3.40,
        'enrollment_status' => 'enrolled',
    ]);
});

test('import generates a matric number automatically when omitted', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create();

    $rows = [['John Doe', 'john.doe@example.com', '', '', $program->name, '', '', '', '', '', '', '', '', '', '']];

    $response = $this->post(route('admin.students.import'), ['file' => makeStudentImportFile($rows)]);

    $response->assertOk()->assertJson(['imported' => 1, 'failed' => 0]);

    $this->assertDatabaseHas('students', [
        'matric_no' => 'UCT-'.date('Y').'-00001',
    ]);
});

test('import reports failed rows with their errors', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create(['name' => 'Bachelor of Science in Software Engineering']);
    User::factory()->create(['email' => 'duplicate@example.com']);

    $rows = [
        ['', 'missing-name@example.com', '', '', $program->name, '', '', '', '', '', '', '', '', '', ''],
        ['No Program', 'no-program@example.com', '', '', 'Unknown Program', '', '', '', '', '', '', '', '', '', ''],
        ['Dupe User', 'duplicate@example.com', '', '', $program->name, '', '', '', '', '', '', '', '', '', ''],
        ['Valid Student', 'valid.student@example.com', '', '', $program->name, '', '', '', '', '', '', '', '', '', ''],
    ];

    $response = $this->post(route('admin.students.import'), ['file' => makeStudentImportFile($rows)]);

    $response->assertOk()
        ->assertJson(['imported' => 1, 'failed' => 3])
        ->assertJsonCount(3, 'errors');

    $this->assertDatabaseHas('users', ['email' => 'valid.student@example.com']);
    $this->assertDatabaseMissing('users', ['email' => 'no-program@example.com']);
    $this->assertDatabaseMissing('users', ['email' => 'missing-name@example.com']);
});

test('student import rejects semester numbers above eight', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create();

    $rows = [['Future Student', 'future.student@example.com', '', '', $program->name, '9', '', '', '', '', '', '', '', '', '']];

    $this->post(route('admin.students.import'), ['file' => makeStudentImportFile($rows)])
        ->assertOk()
        ->assertJson(['imported' => 0, 'failed' => 1]);
});

test('import requires an xlsx file', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->post(route('admin.students.import'), [
        'file' => UploadedFile::fake()->create('students.csv', 100),
    ]);

    $response->assertSessionHasErrors('file');
});

test('student role users cannot import students', function () {
    $student = Student::factory()->create();
    $this->actingAs($student->user);

    $response = $this->post(route('admin.students.import'), []);

    $response->assertForbidden();
});

test('admin can import legacy MPU list files when a program is selected', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create(['name' => 'Bsc Network Engineering']);

    $rows = [
        ['id' => '10076', 'name' => 'Abdulkadir Mohamed Hassan'],
        ['id' => '10077', 'name' => 'Omar Ibrahim'],
    ];

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile($rows),
        'program' => $program->name,
    ]);

    $response->assertOk()
        ->assertJson(['imported' => 2, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('students', [
        'matric_no' => '10076',
        'program_id' => $program->id,
    ]);
    $this->assertDatabaseHas('users', ['email' => 'abdulkadir.hassan@uct.edu.so']);
    $this->assertDatabaseHas('users', ['email' => 'omar.ibrahim@uct.edu.so']);
});

test('legacy MPU list files require a program selection', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile([
            ['id' => '10076', 'name' => 'Abdulkadir Mohamed Hassan'],
        ]),
    ]);

    $response->assertOk()->assertJson([
        'imported' => 0,
        'failed' => 0,
        'errors' => ['This file does not include a Program column. Select a program and try again.'],
    ]);

    $this->assertDatabaseCount('students', 0);
});

test('legacy MPU list files with an unknown program are rejected', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile([
            ['id' => '10076', 'name' => 'Abdulkadir Mohamed Hassan'],
        ]),
        'program' => 'Unknown Program',
    ]);

    $response->assertOk()->assertJson([
        'imported' => 0,
        'failed' => 0,
        'errors' => ["Program 'Unknown Program' was not found in the system."],
    ]);

    $this->assertDatabaseCount('students', 0);
});

test('import stamps the academic year when provided', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    Program::factory()->create(['name' => 'Bsc Network Engineering']);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile([
            ['id' => '100320', 'name' => 'Abdulahi Hussein Mohamed'],
        ]),
        'program' => 'Bsc Network Engineering',
        'academic_year' => '2016',
    ]);

    $response->assertOk()->assertJson(['imported' => 1, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('students', [
        'matric_no' => '100320',
        'academic_year' => '2016',
    ]);
});

test('import auto-detects the year from the file name', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    Program::factory()->create(['name' => 'Bsc Software Engineering']);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile(
            [['id' => '100115', 'name' => 'Abdiaziiz Ali Nuur']],
            '2016F-DOSE-Dpartment of Software Engineering_List.xlsx'
        ),
        'program' => 'Bsc Software Engineering',
    ]);

    $response->assertOk()->assertJson(['imported' => 1, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('students', [
        'matric_no' => '100115',
        'academic_year' => '2016',
    ]);
});

test('import stamps the enrollment status when provided', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    Program::factory()->create(['name' => 'Bsc Network Engineering']);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile([
            ['id' => '100907', 'name' => 'Abas Hassan Elmi'],
        ]),
        'program' => 'Bsc Network Engineering',
        'academic_year' => '2026',
        'enrollment_status' => 'graduated',
    ]);

    $response->assertOk()->assertJson(['imported' => 1, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('students', [
        'matric_no' => '100907',
        'academic_year' => '2026',
        'enrollment_status' => 'graduated',
    ]);
});

test('import suffixes the email when the account already exists', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    Program::factory()->create(['name' => 'Bsc Software Engineering']);
    User::factory()->create([
        'name' => 'Abdirahman Mohamed',
        'email' => 'abdirahman.mohamed@uct.edu.so',
    ]);

    $response = $this->post(route('admin.students.import'), [
        'file' => makeLegacyStudentImportFile([
            ['id' => '100643', 'name' => 'Abdirahman Mohamed'],
        ]),
        'program' => 'Bsc Software Engineering',
    ]);

    $response->assertOk()->assertJson(['imported' => 1, 'failed' => 0, 'errors' => []]);

    $this->assertDatabaseHas('users', [
        'email' => 'abdirahman.mohamed.100643@uct.edu.so',
    ]);
});

// ─── Index ────────────────────────────────────────────────────────────────────

test('admin can view the students index page', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->get(route('admin.students.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/students/index'));
});

test('admin sees programs and filters on the students index', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    Program::factory()->count(2)->create();

    $response = $this->get(route('admin.students.index'));

    $response->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->has('programs')
                ->has('filters')
        );
});

// ─── Create ───────────────────────────────────────────────────────────────────

test('admin can view the create student form', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->get(route('admin.students.create'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/students/create'));
});

test('admin can create a new student with auto-generated matric number', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create();

    $response = $this->post(route('admin.students.store'), [
        'name' => 'Fatima Ali',
        'email' => 'fatima.ali@example.com',
        'program_id' => $program->id,
        'academic_year' => '2016',
        'current_semester' => 1,
        'gender' => 'Female',
        'date_of_birth' => '2001-03-10',
        'phone' => '+252615550099',
        'address' => 'Hargeisa, Somaliland',
        'enrollment_status' => 'enrolled',
    ]);

    $response->assertRedirect();

    $user = User::where('email', 'fatima.ali@example.com')->first();
    expect($user)->not->toBeNull()->and($user->role)->toBe(UserRole::Student);

    $student = Student::where('user_id', $user->id)->first();
    expect($student)->not->toBeNull()
        ->and($student->matric_no)->toStartWith('UCT-')
        ->and($student->academic_year)->toBe('2016');
});

test('student creation validates required fields', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);

    $response = $this->post(route('admin.students.store'), []);

    $response->assertSessionHasErrors(['name', 'email', 'program_id']);
});

test('student creation enforces unique email', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $program = Program::factory()->create();
    User::factory()->create(['email' => 'duplicate@example.com']);

    $response = $this->post(route('admin.students.store'), [
        'name' => 'Dupe User',
        'email' => 'duplicate@example.com',
        'program_id' => $program->id,
        'current_semester' => 1,
        'enrollment_status' => 'enrolled',
    ]);

    $response->assertSessionHasErrors(['email']);
});

// ─── Show ─────────────────────────────────────────────────────────────────────

test('admin can view a student profile page', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create(['student_id' => $student->id]);
    StudentPayment::factory()->paid()->create([
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
    ]);

    $response = $this->get(route('admin.students.show', $student));

    $response->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('Admin/students/show')
                ->has('student')
                ->where('student.id', $student->id)
                ->has('student.invoices')
                ->has('student.payments')
                ->has('financialSummary')
                ->has('academicSummary')
                ->has('attendanceSummary')
        );
});

// ─── Edit & Update ────────────────────────────────────────────────────────────

test('admin can view the edit student form', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->get(route('admin.students.edit', $student));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/students/edit'));
});

test('admin can update student profile', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create(['current_semester' => 1]);

    $response = $this->put(route('admin.students.update', $student), [
        'name' => 'Updated Name',
        'email' => $student->user->email,
        'matric_no' => $student->matric_no,
        'program_id' => $student->program_id,
        'current_semester' => 3,
        'enrollment_status' => 'enrolled',
        'fee_status' => 'paid',
        'phone' => '+252615550001',
        'gender' => 'Male',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('students', [
        'id' => $student->id,
        'current_semester' => 3,
        'fee_status' => $student->fee_status->value,
    ]);
});

// ─── Toggle Status ────────────────────────────────────────────────────────────

test('admin can suspend an enrolled student', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create(['enrollment_status' => 'enrolled']);

    $response = $this->post(route('admin.students.toggle-status', $student));

    $response->assertRedirect();
    $this->assertDatabaseHas('students', [
        'id' => $student->id,
        'enrollment_status' => 'suspended',
    ]);
});

test('admin can reactivate a suspended student', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create(['enrollment_status' => 'suspended']);

    $response = $this->post(route('admin.students.toggle-status', $student));

    $response->assertRedirect();
    $this->assertDatabaseHas('students', [
        'id' => $student->id,
        'enrollment_status' => 'enrolled',
    ]);
});

// ─── Password Reset ───────────────────────────────────────────────────────────

test('admin can reset a student user password', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->post(route('admin.students.reset-password', $student), [
        'password' => 'NewPassword123',
        'password_confirmation' => 'NewPassword123',
    ]);

    $response->assertRedirect();

    $updatedUser = User::find($student->user_id);
    expect(Hash::check('NewPassword123', $updatedUser->password))->toBeTrue();
});

// ─── Invoices ─────────────────────────────────────────────────────────────────

test('admin can create a student fee invoice', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create([
        'academic_year' => '2026/2027',
        'current_semester' => 2,
    ]);

    $response = $this->post(route('admin.students.invoices.store', $student), [
        'title' => 'Semester 2 Tuition Fee',
        'type' => 'tuition',
        'academic_year' => '2026/2027',
        'semester' => 2,
        'amount' => 1500.00,
        'due_date' => now()->addDays(30)->toDateString(),
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_invoices', [
        'student_id' => $student->id,
        'title' => 'Semester 2 Tuition Fee',
        'type' => 'tuition',
    ]);
});

test('invoice creation validates required fields', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->post(route('admin.students.invoices.store', $student), []);

    $response->assertSessionHasErrors(['title', 'type', 'amount']);
});

// ─── Payments ─────────────────────────────────────────────────────────────────

test('admin can record a student payment', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->for($student)->create(['amount' => 1000.00]);

    $response = $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 500.00,
        'payment_method' => 'bank_transfer',
        'payment_date' => now()->toDateString(),
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_payments', [
        'student_id' => $student->id,
        'amount' => 500.00,
        'payment_method' => 'bank_transfer',
    ]);

    $invoice->refresh();

    expect((float) $invoice->paid_amount)->toBe(500.00)
        ->and($invoice->status)->toBe('partial');
});

test('a pending payment is not applied to the invoice until paid', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->for($student)->create(['amount' => 1000.00]);

    $response = $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 400.00,
        'payment_method' => 'bank_transfer',
        'payment_date' => now()->toDateString(),
        'status' => 'pending',
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_payments', [
        'student_id' => $student->id,
        'amount' => 400.00,
        'status' => 'pending',
    ]);

    $invoice->refresh();

    expect((float) $invoice->paid_amount)->toBe(0.0)
        ->and($invoice->status)->toBe('unpaid');
});

test('admin can mark a pending payment as paid', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->for($student)->create(['amount' => 1000.00]);
    $payment = StudentPayment::factory()->for($student)->create([
        'invoice_id' => $invoice->id,
        'amount' => 1000.00,
        'status' => 'pending',
    ]);

    $response = $this->patch(route('admin.students.payments.status', [
        'student' => $student->id,
        'payment' => $payment->id,
    ]), ['status' => 'paid']);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_payments', [
        'id' => $payment->id,
        'status' => 'paid',
    ]);

    expect($invoice->fresh()->paid_amount)->toBe('1000.00')
        ->and($invoice->fresh()->status)->toBe('paid');
});

// ─── Grades ───────────────────────────────────────────────────────────────────

test('admin can add a grade record for a student', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->post(route('admin.students.grades.store', $student), [
        'course_name' => 'Introduction to Computer Science',
        'course_code' => 'CS101',
        'semester' => 1,
        'credits' => 3,
        'grade' => 'A',
        'grade_point' => 4.0,
        'status' => 'passed',
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_grades', [
        'student_id' => $student->id,
        'course_code' => 'CS101',
        'grade' => 'A',
    ]);
});

test('admin cannot add a grade outside the eight semester structure', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $this->post(route('admin.students.grades.store', $student), [
        'course_name' => 'Future Course',
        'course_code' => 'FUT901',
        'semester' => 9,
        'credits' => 3,
        'status' => 'in_progress',
    ])->assertSessionHasErrors('semester');
});

test('admin can delete a grade record', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();
    $grade = StudentGrade::factory()->for($student)->create();

    $response = $this->delete(route('admin.students.grades.destroy', [
        'student' => $student->id,
        'grade' => $grade->id,
    ]));

    $response->assertRedirect();
    $this->assertDatabaseMissing('student_grades', ['id' => $grade->id]);
});

// ─── Documents ────────────────────────────────────────────────────────────────

test('admin can upload a student document', function () {
    Storage::fake('public');
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->post(route('admin.students.documents.store', $student), [
        'title' => 'Official Transcript',
        'category' => 'academic',
        'file' => UploadedFile::fake()->create('transcript.pdf', 200, 'application/pdf'),
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('student_documents', [
        'student_id' => $student->id,
        'title' => 'Official Transcript',
        'category' => 'academic',
    ]);
});

// ─── Delete ───────────────────────────────────────────────────────────────────

test('admin can delete a student record', function () {
    $admin = User::factory()->role(UserRole::SuperAdmin)->create();
    $this->actingAs($admin);
    $student = Student::factory()->create();

    $response = $this->delete(route('admin.students.destroy', $student));

    $response->assertRedirect(route('admin.students.index'));
    $this->assertSoftDeleted('students', ['id' => $student->id]);
});

// ─── Authorization ────────────────────────────────────────────────────────────

test('unauthenticated users cannot access admin students routes', function () {
    $response = $this->get(route('admin.students.index'));

    $response->assertRedirect(route('login'));
});

test('student role users cannot access admin student management routes', function () {
    $student = Student::factory()->create();
    $this->actingAs($student->user);

    $response = $this->get(route('admin.students.index'));

    $response->assertForbidden();
});

test('finance role cannot access admin student management routes', function () {
    $finance = User::factory()->role(UserRole::Finance)->create();
    $this->actingAs($finance);

    $response = $this->get(route('admin.students.index'));

    $response->assertForbidden();
});

test('initial partial and full fees create real payments that every page reads', function (string $feeStatus, ?string $paid, string $expectedInvoice, float $expectedPaid) {
    $this->actingAs(User::factory()->role(UserRole::SuperAdmin)->create());
    $program = Program::factory()->create();

    $this->post(route('admin.students.store'), [
        'name' => 'Initial Payer',
        'email' => 'payer@example.com',
        'program_id' => $program->id,
        'academic_year' => '2026/2027',
        'current_semester' => 1,
        'enrollment_status' => 'enrolled',
        'initial_fee_amount' => 1000,
        'fee_status' => $feeStatus,
        'initial_paid_amount' => $paid,
    ])->assertSessionHasNoErrors();

    $student = Student::where('academic_year', '2026/2027')->latest('id')->firstOrFail();
    $invoice = StudentInvoice::where('student_id', $student->id)->sole();

    expect($invoice->status)->toBe($expectedInvoice)
        ->and((float) $invoice->paid_amount)->toBe($expectedPaid)
        ->and($invoice->semester)->toBe(1)
        ->and($invoice->academic_year)->toBe('2026/2027')
        ->and($student->fresh()->fee_status->value)->toBe($feeStatus)
        ->and(StudentPayment::where('student_id', $student->id)->count())->toBe($expectedPaid > 0 ? 1 : 0);
})->with([
    'partial' => ['partial', '300', 'partial', 300.0],
    'paid' => ['paid', null, 'paid', 1000.0],
    'unpaid' => ['unpaid', null, 'unpaid', 0.0],
]);

test('a partial initial payment requires an amount below the invoice', function () {
    $this->actingAs(User::factory()->role(UserRole::SuperAdmin)->create());
    $program = Program::factory()->create();

    $base = [
        'name' => 'Bad Partial',
        'email' => 'bad@example.com',
        'program_id' => $program->id,
        'initial_fee_amount' => 500,
        'fee_status' => 'partial',
    ];

    $this->post(route('admin.students.store'), $base)->assertSessionHasErrors('initial_paid_amount');
    $this->post(route('admin.students.store'), $base + ['initial_paid_amount' => 500])->assertSessionHasErrors('initial_paid_amount');
});

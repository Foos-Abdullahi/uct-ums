<?php

use App\Enums\FeeStatus;
use App\Enums\UserRole;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->actingAs(User::factory()->role(UserRole::SuperAdmin)->create());
});

test('student profile and finance roster share one payment workflow', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'amount' => 450,
        'paid_amount' => 0,
        'status' => 'unpaid',
    ]);

    $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 450,
        'payment_method' => 'evc_plus',
        'payment_date' => '2026-10-18',
        'status' => 'pending',
    ])->assertSessionHas('success');

    $payment = StudentPayment::sole();

    expect($payment->status)->toBe('pending')
        ->and($invoice->fresh()->paid_amount)->toBe('0.00')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Unpaid);

    $this->patch(route('admin.finance.payments.status', $payment), [
        'status' => 'paid',
    ])->assertSessionHas('success');

    expect($payment->fresh()->status)->toBe('paid')
        ->and($invoice->fresh()->paid_amount)->toBe('450.00')
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Paid);

    $this->get(route('admin.students.show', $student))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/students/show')
            ->where('financialSummary.total_paid', fn ($value) => (float) $value === 450.0)
            ->where('financialSummary.total_outstanding', fn ($value) => (float) $value === 0.0));

    $this->actingAs($student->user);

    $this->get(route('student.fees.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Student/fees/index')
            ->where('summary.total_paid', fn ($value) => (float) $value === 450.0)
            ->where('summary.outstanding_balance', fn ($value) => (float) $value === 0.0)
            ->where('summary.fee_status', FeeStatus::Paid->value));
});

test('payment entry points enforce the canonical status and method vocabulary', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create(['student_id' => $student->id]);

    $this->post(route('admin.finance.payments.store'), [
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'amount' => 50,
        'payment_method' => 'card',
        'payment_date' => '2026-10-18',
        'status' => 'approved',
    ])->assertSessionHasErrors(['payment_method', 'status']);

    expect(StudentPayment::count())->toBe(0);
});

test('a payment can be edited and every balance follows', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'amount' => 500,
        'paid_amount' => 0,
        'status' => 'unpaid',
    ]);

    $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 200,
        'payment_method' => 'cash',
        'payment_date' => '2026-01-10',
        'status' => 'paid',
    ]);

    $payment = StudentPayment::sole();

    expect($invoice->fresh()->status)->toBe('partial')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Partial);

    $this->put(route('admin.finance.payments.update', $payment), [
        'amount' => 500,
        'payment_method' => 'bank_transfer',
        'payment_date' => '2026-01-12',
        'status' => 'paid',
        'notes' => 'Corrected',
    ])->assertSessionHasNoErrors();

    expect($payment->fresh()->amount)->toBe('500.00')
        ->and($invoice->fresh()->paid_amount)->toBe('500.00')
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Paid);

    $this->put(route('admin.finance.payments.update', $payment), [
        'amount' => 600,
        'payment_method' => 'cash',
        'payment_date' => '2026-01-12',
        'status' => 'paid',
    ])->assertSessionHasErrors('amount');

    $this->put(route('admin.finance.payments.update', $payment), [
        'amount' => 500,
        'payment_method' => 'cash',
        'payment_date' => '2026-01-12',
        'status' => 'rejected',
    ]);

    expect($invoice->fresh()->paid_amount)->toBe('0.00')
        ->and($invoice->fresh()->status)->toBe('unpaid');
});

test('deleting a payment re-opens the invoice balance', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'amount' => 300,
        'paid_amount' => 0,
        'status' => 'unpaid',
    ]);

    $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 300,
        'payment_method' => 'cash',
        'payment_date' => '2026-01-10',
        'status' => 'paid',
    ]);

    $this->delete(route('admin.finance.payments.destroy', StudentPayment::sole()))
        ->assertSessionHas('success');

    expect(StudentPayment::count())->toBe(0)
        ->and($invoice->fresh()->paid_amount)->toBe('0.00')
        ->and($invoice->fresh()->status)->toBe('unpaid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Unpaid);
});

test('a partially paid invoice can be edited but not below what was paid', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'semester' => 1,
        'amount' => 400,
        'paid_amount' => 0,
        'status' => 'unpaid',
    ]);

    $this->post(route('admin.students.payments.store', $student), [
        'invoice_id' => $invoice->id,
        'amount' => 250,
        'payment_method' => 'cash',
        'payment_date' => '2025-02-01',
        'status' => 'paid',
    ]);

    $payload = fn (float $amount): array => [
        'title' => 'Adjusted fee',
        'type' => 'tuition',
        'amount' => $amount,
        'due_date' => '2025-03-01',
    ];

    $this->put(route('admin.finance.invoices.update', $invoice), $payload(100))
        ->assertSessionHasErrors('amount');

    $this->put(route('admin.finance.invoices.update', $invoice), $payload(250))
        ->assertSessionHasNoErrors();

    expect($invoice->fresh()->amount)->toBe('250.00')
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Paid);
});

test('an invoice can be set to partial, paid or unpaid in one step', function () {
    $student = Student::factory()->create();
    $invoice = StudentInvoice::factory()->create([
        'student_id' => $student->id,
        'amount' => 52,
        'paid_amount' => 0,
        'status' => 'unpaid',
    ]);

    $pending = StudentPayment::factory()->create([
        'student_id' => $student->id,
        'invoice_id' => $invoice->id,
        'amount' => 52,
        'status' => 'pending',
    ]);

    $url = route('admin.finance.invoices.payment', $invoice);

    $this->patch($url, ['status' => 'partial', 'amount_paid' => 52])->assertSessionHasErrors('amount_paid');
    $this->patch($url, ['status' => 'partial'])->assertSessionHasErrors('amount_paid');

    $this->patch($url, ['status' => 'partial', 'amount_paid' => 20])->assertSessionHasNoErrors();

    expect($invoice->fresh()->paid_amount)->toBe('20.00')
        ->and($invoice->fresh()->status)->toBe('partial')
        ->and($pending->fresh()->status)->toBe('paid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Partial);

    $this->patch($url, ['status' => 'paid', 'payment_method' => 'cash'])->assertSessionHasNoErrors();

    expect($invoice->fresh()->paid_amount)->toBe('52.00')
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Paid);

    $this->patch($url, ['status' => 'unpaid'])->assertSessionHasNoErrors();

    expect($invoice->fresh()->paid_amount)->toBe('0.00')
        ->and($invoice->fresh()->status)->toBe('unpaid')
        ->and(StudentPayment::where('invoice_id', $invoice->id)->count())->toBe(0)
        ->and($student->fresh()->fee_status)->toBe(FeeStatus::Unpaid);
});

<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Finance\AssignSemesterFee;
use App\Actions\Finance\BuildStudentSemesterFinance;
use App\Actions\Finance\CreateStudentInvoice;
use App\Actions\Finance\GenerateStudentFinanceStatement;
use App\Actions\Finance\ManageStudentPayment;
use App\Enums\AccountType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSemesterFeeRequest;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentInvoiceItem;
use App\Models\StudentPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    /**
     * Fee categories available when issuing a student invoice.
     *
     * @var list<string>
     */
    private const FEE_TYPES = [
        'tuition',
        'registration',
        'admission',
        'exam',
        'examination',
        'lab',
        'laboratory',
        'library',
        'graduation',
        'hostel',
        'other',
    ];

    /**
     * Display the Finance Overview control center.
     */
    public function overview(): Response
    {
        return Inertia::render('Admin/finance/index', [
            'stats' => Inertia::defer(fn () => [
                'total_invoiced' => (float) StudentInvoice::sum('amount'),
                'total_collected' => (float) StudentPayment::where('status', 'paid')->sum('amount'),
                'total_outstanding' => (float) StudentInvoice::selectRaw('COALESCE(SUM(amount - paid_amount), 0) as balance')->value('balance'),
                'pending_payments' => (int) StudentPayment::where('status', 'pending')->count(),
                'overdue_invoices' => (int) StudentInvoice::where('status', '!=', 'paid')
                    ->whereNotNull('due_date')
                    ->where('due_date', '<', now()->toDateString())
                    ->count(),
            ]),
            'recent_payments' => Inertia::defer(fn () => StudentPayment::with(['student.user', 'student.program', 'invoice'])
                ->latest('payment_date')
                ->take(8)
                ->get()
            ),
            'recent_invoices' => Inertia::defer(fn () => StudentInvoice::with(['student.user', 'student.program'])
                ->latest()
                ->take(6)
                ->get()
            ),
            'revenue_by_method' => Inertia::defer(fn () => StudentPayment::where('status', 'paid')
                ->select('payment_method', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
                ->groupBy('payment_method')
                ->get()
            ),
            'invoices_by_type' => Inertia::defer(fn () => StudentInvoice::select('type', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
                ->groupBy('type')
                ->get()
            ),
            'expense_stats' => Inertia::defer(fn () => [
                'total_spent' => (float) Expense::includedInTotals()->sum('amount'),
                'pending_approval' => (int) Expense::where('status', 'pending_approval')->count(),
                'total_expenses' => (int) Expense::count(),
            ]),
            'expenses_by_type' => Inertia::defer(fn () => Expense::includedInTotals()
                ->select('expense_type', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'))
                ->groupBy('expense_type')
                ->get()
            ),
            'recent_expenses' => Inertia::defer(fn () => Expense::with(['creator'])
                ->latest('expense_date')
                ->take(6)
                ->get()
            ),
        ]);
    }

    /**
     * Search students and open their complete finance record.
     */
    public function students(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $feeStatus = $request->query('fee_status', 'all');

        $students = Student::query()
            ->with(['user:id,name,email', 'program:id,name'])
            ->withSum('invoices as total_billed', 'amount')
            ->withSum('invoices as total_paid', 'paid_amount')
            ->search($search)
            ->when(
                in_array($feeStatus, ['paid', 'partial', 'unpaid'], true),
                fn ($query) => $query->where('fee_status', $feeStatus),
            )
            ->orderBy('matric_no')
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Admin/finance/students', [
            'students' => $students,
            'filters' => [
                'search' => $search,
                'fee_status' => in_array($feeStatus, ['paid', 'partial', 'unpaid'], true) ? $feeStatus : 'all',
            ],
        ]);
    }

    /**
     * Show a student's overview, current semester and every past semester's finance.
     */
    public function studentFinance(
        Student $student,
        BuildStudentSemesterFinance $buildSemesterFinance,
        GenerateStudentFinanceStatement $generateStatement,
    ): Response {
        $student->load(['user', 'program', 'invoices', 'payments.invoice']);

        $totalInvoiced = round((float) $student->invoices->sum('amount'), 2);
        $totalPaid = round((float) $student->invoices->sum('paid_amount'), 2);
        $semesterFinance = $buildSemesterFinance->execute($student);

        return Inertia::render('Admin/finance/student-detail', [
            'student' => $student->only([
                'id', 'matric_no', 'academic_year', 'current_semester', 'section',
                'enrollment_status', 'fee_status', 'phone', 'photo_url', 'gpa',
            ]) + [
                'user' => $student->user?->only(['id', 'name', 'email']),
                'program' => $student->program?->only(['id', 'name', 'degree_level', 'duration_semesters']),
            ],
            'summary' => [
                'total_invoiced' => $totalInvoiced,
                'total_paid' => $totalPaid,
                'total_outstanding' => round(max(0, $totalInvoiced - $totalPaid), 2),
                'pending_payments' => $student->payments->where('status', 'pending')->count(),
                'overdue_count' => collect($semesterFinance['semesters'])->sum('overdue_count'),
            ],
            'semesters' => $semesterFinance['semesters'],
            'unallocatedPayments' => $semesterFinance['unallocated_payments'],
            'financeStatement' => $generateStatement->execute($student),
            'openInvoices' => $student->invoices
                ->filter(fn (StudentInvoice $invoice): bool => (float) $invoice->amount > (float) $invoice->paid_amount)
                ->values()
                ->map(fn (StudentInvoice $invoice): array => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'title' => $invoice->title,
                    'amount' => (float) $invoice->amount,
                    'paid_amount' => (float) $invoice->paid_amount,
                ]),
        ]);
    }

    /**
     * Display Tuition & Fee Structure management.
     */
    public function fees(Request $request): Response
    {
        $search = $request->query('search');
        $programId = $request->query('program_id');
        $feeStatus = $request->query('fee_status');
        $perPage = (int) $request->query('per_page', 10);

        $studentsQuery = Student::query()
            ->with(['user', 'program', 'invoices'])
            ->withSum('invoices as total_billed', 'amount')
            ->withSum('invoices as total_paid', 'paid_amount')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('matric_no', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($programId && $programId !== 'all', fn ($q) => $q->where('program_id', $programId))
            ->when($feeStatus && $feeStatus !== 'all', fn ($q) => $q->where('fee_status', $feeStatus))
            ->orderBy('matric_no');

        $programs = Program::query()->orderBy('name')->get(['id', 'name', 'code', 'degree_level']);
        $recordingStudents = Student::query()
            ->with(['user', 'invoices'])
            ->orderBy('matric_no')
            ->get()
            ->map(fn (Student $student) => [
                'id' => $student->id,
                'matric_no' => $student->matric_no,
                'name' => $student->user?->name ?? 'Unknown',
                'program_id' => $student->program_id,
                'academic_year' => $student->academic_year,
                'current_semester' => $student->current_semester,
                'enrollment_status' => $student->enrollment_status,
                'invoices' => $student->invoices->map(fn (StudentInvoice $invoice) => [
                    'academic_year' => $invoice->academic_year,
                    'semester' => $invoice->semester,
                    'type' => $invoice->type,
                    'billing_month' => $invoice->billing_month?->toDateString(),
                ])->values(),
            ]);

        return Inertia::render('Admin/finance/fees', [
            'stats' => Inertia::defer(fn () => [
                'total_students' => Student::count(),
                'fully_paid_students' => Student::where('fee_status', 'paid')->count(),
                'partial_students' => Student::where('fee_status', 'partial')->count(),
                'unpaid_students' => Student::where('fee_status', 'unpaid')->count(),
                'total_receivables' => (float) StudentInvoice::selectRaw('COALESCE(SUM(amount - paid_amount), 0) as balance')->value('balance'),
            ]),
            'students' => Inertia::defer(fn () => $studentsQuery->paginate($perPage)->withQueryString()),
            'programs' => $programs,
            'recording_students' => $recordingStudents,
            'academic_years' => Student::query()
                ->whereNotNull('academic_year')
                ->distinct()
                ->orderByDesc('academic_year')
                ->pluck('academic_year'),
            'available_semesters' => range(1, (int) config('academic.total_semesters')),
            'filters' => [
                'search' => $search ?? '',
                'program_id' => $programId ?? 'all',
                'fee_status' => $feeStatus ?? 'all',
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Assign one semester fee to every matching enrolled student.
     */
    public function storeSemesterFee(
        StoreSemesterFeeRequest $request,
        AssignSemesterFee $assignSemesterFee,
    ): RedirectResponse {
        $result = $assignSemesterFee->handle($request->validated());

        if ($result['eligible'] === 0) {
            return back()->with('error', 'No enrolled students match the selected academic year, semester, and program.');
        }

        $message = "Semester fee assigned to {$result['created']} students.";

        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} existing assignments were skipped.";
        }

        return back()->with('success', $message);
    }

    /**
     * Display Payments roster with filters and recording modal.
     */
    public function payments(Request $request): Response
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $method = $request->query('payment_method');
        $perPage = (int) $request->query('per_page', 10);

        $query = StudentPayment::query()
            ->with(['student.user', 'student.program', 'invoice'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('transaction_no', 'like', "%{$search}%")
                        ->orWhereHas('student.user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('student', fn ($s) => $s->where('matric_no', 'like', "%{$search}%"));
                });
            })
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($method && $method !== 'all', fn ($q) => $q->where('payment_method', $method))
            ->latest('payment_date');

        $students = Student::query()
            ->with([
                'user',
                'invoices' => fn ($query) => $query
                    ->where('status', '!=', 'paid')
                    ->orderBy('due_date'),
            ])
            ->orderBy('matric_no')
            ->get()
            ->map(fn (Student $student) => [
                'id' => $student->id,
                'matric_no' => $student->matric_no,
                'name' => $student->user?->name ?? 'Unknown',
                'invoices' => $student->invoices->map(fn (StudentInvoice $invoice) => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'title' => $invoice->title,
                    'balance' => $invoice->balance(),
                ])->values(),
            ]);

        return Inertia::render('Admin/finance/payments', [
            'stats' => Inertia::defer(fn () => [
                'total_collected' => (float) StudentPayment::where('status', 'paid')->sum('amount'),
                'pending_verification' => (int) StudentPayment::where('status', 'pending')->count(),
                'total_transactions' => (int) StudentPayment::count(),
                'today_collected' => (float) StudentPayment::where('status', 'paid')->whereDate('payment_date', now()->toDateString())->sum('amount'),
            ]),
            'payments' => Inertia::defer(fn () => $query->paginate($perPage)->withQueryString()),
            'students' => $students,
            'payment_accounts' => Account::query()
                ->where('status', 'active')
                ->where('type', AccountType::Asset->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? 'all',
                'payment_method' => $method ?? 'all',
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Record a new student payment.
     */
    public function storePayment(Request $request, ManageStudentPayment $manageStudentPayment): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'invoice_id' => [
                'required',
                Rule::exists('student_invoices', 'id')->where(
                    fn ($query) => $query->where('student_id', $request->integer('student_id')),
                ),
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'string', Rule::in(PaymentMethod::values())],
            'payment_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_date' => ['required', 'date'],
            'status' => ['required', 'string', Rule::in(PaymentStatus::values())],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['payment_account_id'])) {
            $paymentAccount = Account::findOrFail((int) $validated['payment_account_id']);
            if ($paymentAccount->type !== AccountType::Asset) {
                return back()->withErrors(['payment_account_id' => 'Choose a cash, bank, or mobile money asset account.'])->withInput();
            }
        }

        $student = Student::findOrFail((int) $validated['student_id']);
        $payment = $manageStudentPayment->record($student, $validated);

        return back()->with('success', "Payment {$payment->transaction_no} of \${$payment->amount} recorded successfully.");
    }

    /**
     * Update payment verification status (Approve / Reject).
     */
    public function updatePaymentStatus(
        Request $request,
        StudentPayment $payment,
        ManageStudentPayment $manageStudentPayment,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(PaymentStatus::values())],
        ]);

        $newStatus = PaymentStatus::from($validated['status']);
        $manageStudentPayment->changeStatus($payment, $newStatus);

        return back()->with('success', "Payment {$payment->transaction_no} marked as {$newStatus->value}.");
    }

    /**
     * Set an invoice to unpaid, partially paid (with the amount) or fully paid.
     */
    public function updateInvoicePayment(
        Request $request,
        StudentInvoice $invoice,
        ManageStudentPayment $manageStudentPayment,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['unpaid', 'partial', 'paid'])],
            'amount_paid' => [
                Rule::requiredIf(fn () => $request->input('status') === 'partial'),
                'nullable',
                'numeric',
                'gt:0',
                'lt:'.(float) $invoice->amount,
            ],
            'payment_method' => ['nullable', 'string', Rule::in(PaymentMethod::values())],
            'payment_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'amount_paid.lt' => 'A partial payment must be less than the invoice amount of $'.number_format((float) $invoice->amount, 2).'. Choose "Fully paid" instead.',
        ]);

        $target = match ($validated['status']) {
            'paid' => (float) $invoice->amount,
            'partial' => (float) $validated['amount_paid'],
            default => 0.0,
        };

        $manageStudentPayment->setInvoicePaidAmount($invoice, $target, $validated);

        return back()->with('success', "Invoice {$invoice->invoice_no} updated: ".$validated['status'].'.');
    }

    /**
     * Edit a recorded payment and re-balance its invoice.
     */
    public function updatePayment(
        Request $request,
        StudentPayment $payment,
        ManageStudentPayment $manageStudentPayment,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['required', 'string', Rule::in(PaymentMethod::values())],
            'payment_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', 'string', Rule::in(PaymentStatus::values())],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $manageStudentPayment->update($payment, $validated);

        return back()->with('success', "Payment {$payment->transaction_no} updated successfully.");
    }

    /**
     * Delete a recorded payment and re-balance its invoice.
     */
    public function destroyPayment(StudentPayment $payment, ManageStudentPayment $manageStudentPayment): RedirectResponse
    {
        $manageStudentPayment->delete($payment);

        return back()->with('success', "Payment {$payment->transaction_no} deleted and the invoice balance updated.");
    }

    /**
     * Display Invoices roster with filters and creation modal.
     */
    public function invoices(Request $request): Response
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $type = $request->query('type');
        $perPage = (int) $request->query('per_page', 10);

        $query = StudentInvoice::query()
            ->with(['student.user', 'student.program'])
            ->withCount('items')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_no', 'like', "%{$search}%")
                        ->orWhere('student_id', $search)
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhereHas('student.user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('student', fn ($s) => $s->where('matric_no', 'like', "%{$search}%"));
                });
            })
            ->when($status && $status !== 'all', function ($q) use ($status) {
                if ($status === 'overdue') {
                    $q->where('status', '!=', 'paid')
                        ->whereNotNull('due_date')
                        ->where('due_date', '<', now()->toDateString());
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($type && $type !== 'all', fn ($q) => $q->where('type', $type))
            ->latest();

        $students = Student::with('user')->get()->map(fn ($s) => [
            'id' => $s->id,
            'matric_no' => $s->matric_no,
            'name' => $s->user->name ?? 'Unknown',
        ]);

        return Inertia::render('Admin/finance/invoices', [
            'stats' => Inertia::defer(fn () => [
                'total_billed' => (float) StudentInvoice::sum('amount'),
                'total_paid' => (float) StudentInvoice::sum('paid_amount'),
                'total_balance' => (float) StudentInvoice::selectRaw('COALESCE(SUM(amount - paid_amount), 0) as balance')->value('balance'),
                'total_invoices' => (int) StudentInvoice::count(),
                'overdue_count' => (int) StudentInvoice::where('status', '!=', 'paid')
                    ->whereNotNull('due_date')
                    ->where('due_date', '<', now()->toDateString())
                    ->count(),
            ]),
            'invoices' => Inertia::defer(fn () => $query->paginate($perPage)->withQueryString()),
            'students' => $students,
            'filters' => [
                'search' => $search ?? '',
                'status' => $status ?? 'all',
                'type' => $type ?? 'all',
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Create a new student invoice.
     */
    public function storeInvoice(Request $request, CreateStudentInvoice $createStudentInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', 'string', 'max:100'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:'.config('academic.total_semesters')],
            'amount' => ['required', 'numeric', 'min:1'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'issue_date' => ['nullable', 'date'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
        ]);

        $items = array_map(fn (array $item) => [
            'description' => $item['description'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
            'amount' => $item['amount'],
        ], $validated['items'] ?? []);
        $student = Student::findOrFail((int) $validated['student_id']);
        $result = $createStudentInvoice->handle($student, [...$validated, 'items' => $items]);

        if (! $result['created']) {
            return back()->withErrors(['type' => 'This fee type has already been charged to the student for this month, academic year, and semester.'])->withInput();
        }

        $invoice = $result['invoice'];
        $invoiceNo = $invoice->invoice_no;
        $student->recalculateFinancials();

        return back()->with('success', "Invoice {$invoiceNo} for \${$invoice->amount} issued successfully.");
    }

    /**
     * Display a single invoice with line items, tax, discount, and payment history.
     */
    public function invoiceDetails(StudentInvoice $invoice): Response
    {
        $invoice->load(['student.user', 'student.program', 'items', 'payments']);

        return Inertia::render('Admin/finance/invoice-details', [
            'invoice' => $invoice,
            'invoice_types' => self::FEE_TYPES,
        ]);
    }

    /**
     * Update an invoice's details, line items, tax, and discount.
     */
    public function updateInvoice(
        Request $request,
        StudentInvoice $invoice,
        ManageStudentPayment $manageStudentPayment,
    ): RedirectResponse {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:'.max(0.01, (float) $invoice->paid_amount)],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'issue_date' => ['nullable', 'date'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:'.config('academic.total_semesters')],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.id' => ['nullable', 'exists:student_invoice_items,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
        ]);

        $billingMonth = StudentInvoice::billingMonthFor(
            $validated['due_date'] ?? null,
            $validated['issue_date'] ?? $invoice->issue_date?->toDateString(),
        );
        $academicYear = $validated['academic_year'] ?? $invoice->academic_year;
        $semester = $validated['semester'] ?? $invoice->semester;
        $duplicatePeriod = StudentInvoice::query()
            ->where('student_id', $invoice->student_id)
            ->where('type', $validated['type'])
            ->where('semester', $semester)
            ->where('billing_month', $billingMonth)
            ->where(fn ($query) => $query->where('academic_year', $academicYear)->orWhereNull('academic_year'))
            ->where('id', '!=', $invoice->id)
            ->exists();

        if ($duplicatePeriod) {
            return back()->withErrors(['type' => 'This fee type has already been charged to the student for this month, academic year, and semester.'])->withInput();
        }

        $invoice->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'tax_amount' => $validated['tax_amount'] ?? 0.00,
            'discount_amount' => $validated['discount_amount'] ?? 0.00,
            'due_date' => $validated['due_date'] ?? null,
            'issue_date' => $validated['issue_date'] ?? $invoice->issue_date?->toDateString(),
            'academic_year' => $validated['academic_year'] ?? $invoice->academic_year,
            'semester' => $validated['semester'] ?? $invoice->semester,
            'billing_month' => $billingMonth,
        ]);

        // Status and paid amount are always derived from the recorded payments.
        $manageStudentPayment->syncInvoice($invoice);

        // Sync line items: update existing, delete missing, create new
        if (array_key_exists('items', $validated)) {
            $existingIds = [];

            foreach ($validated['items'] as $item) {
                if (! is_array($item) || empty($item['id'])) {
                    continue;
                }

                $existingIds[] = $item['id'];
            }

            $invoice->items()->whereNotIn('id', $existingIds)->delete();

            foreach ($validated['items'] as $item) {
                if (! empty($item['id'])) {
                    StudentInvoiceItem::where('id', $item['id'])
                        ->where('invoice_id', $invoice->id)
                        ->update([
                            'description' => $item['description'],
                            'quantity' => $item['quantity'],
                            'unit_price' => $item['unit_price'],
                            'amount' => $item['amount'],
                        ]);
                } else {
                    $invoice->items()->create([
                        'description' => $item['description'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'amount' => $item['amount'],
                    ]);
                }
            }
        }

        return back()->with('success', "Invoice {$invoice->invoice_no} updated successfully.");
    }

    /**
     * Generate the next sequential invoice number.
     */
    private function nextInvoiceNo(): string
    {
        return 'INV-'.date('Y').'-'.str_pad((string) (StudentInvoice::count() + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Delete an invoice if no paid payments attached.
     */
    public function destroyInvoice(StudentInvoice $invoice): RedirectResponse
    {
        if ($invoice->paid_amount > 0) {
            return back()->with('error', "Cannot delete invoice {$invoice->invoice_no} because payments have already been collected. Delete those payments first.");
        }

        $student = $invoice->student;
        $invoice->delete();
        $student?->recalculateFinancials();

        return back()->with('success', "Invoice {$invoice->invoice_no} deleted successfully.");
    }
}

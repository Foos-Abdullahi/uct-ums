<?php

namespace App\Actions\Finance;

use App\Enums\PaymentStatus;
use App\Models\Student;
use App\Models\StudentInvoice;
use App\Models\StudentPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageStudentPayment
{
    /**
     * @param  array{invoice_id: int, amount: numeric-string|float|int, payment_method: string, payment_date: string, status: string, payment_account_id?: int|null, notes?: string|null, receipt_path?: string|null}  $data
     */
    public function record(Student $student, array $data): StudentPayment
    {
        return DB::transaction(function () use ($student, $data): StudentPayment {
            $invoice = StudentInvoice::query()
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->findOrFail($data['invoice_id']);

            $status = PaymentStatus::from($data['status']);
            $untrackedPaidAmount = $this->untrackedPaidAmount($invoice);

            if ($status === PaymentStatus::Paid) {
                $this->ensurePaymentFitsInvoice(
                    $invoice,
                    (float) $data['amount'],
                    (float) $invoice->paid_amount,
                );
            }

            $payment = StudentPayment::create([
                'student_id' => $student->id,
                'invoice_id' => $invoice->id,
                'transaction_no' => $this->transactionNumber(),
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'payment_date' => $data['payment_date'],
                'receipt_path' => $data['receipt_path'] ?? null,
                'status' => $status->value,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->reconcileInvoice($invoice, $untrackedPaidAmount);
            $student->recalculateFinancials();

            return $payment;
        });
    }

    public function changeStatus(StudentPayment $payment, PaymentStatus $status): StudentPayment
    {
        return DB::transaction(function () use ($payment, $status): StudentPayment {
            $lockedPayment = StudentPayment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            $invoice = $lockedPayment->invoice_id
                ? StudentInvoice::query()->lockForUpdate()->find($lockedPayment->invoice_id)
                : null;
            $untrackedPaidAmount = $invoice ? $this->untrackedPaidAmount($invoice) : 0.0;

            if ($invoice && $status === PaymentStatus::Paid && $lockedPayment->status !== PaymentStatus::Paid->value) {
                $this->ensurePaymentFitsInvoice(
                    $invoice,
                    (float) $lockedPayment->amount,
                    (float) $invoice->paid_amount,
                    'status',
                );
            }

            $lockedPayment->update(['status' => $status->value]);

            if ($invoice) {
                $this->reconcileInvoice($invoice, $untrackedPaidAmount);
            }

            $lockedPayment->student?->recalculateFinancials();

            return $lockedPayment->refresh();
        });
    }

    /**
     * Edit a recorded payment (amount, method, date, status, account, notes) and
     * re-sync its invoice and the student's fee status.
     *
     * @param  array{amount: numeric-string|float|int, payment_method: string, payment_date: string, status: string, payment_account_id?: int|null, notes?: string|null, receipt_path?: string|null}  $data
     */
    public function update(StudentPayment $payment, array $data): StudentPayment
    {
        return DB::transaction(function () use ($payment, $data): StudentPayment {
            $lockedPayment = StudentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $invoice = $lockedPayment->invoice_id
                ? StudentInvoice::query()->lockForUpdate()->find($lockedPayment->invoice_id)
                : null;

            $status = PaymentStatus::from($data['status']);
            $untrackedPaidAmount = $invoice ? $this->untrackedPaidAmount($invoice) : 0.0;

            if ($invoice && $status === PaymentStatus::Paid) {
                $otherPaid = (float) $invoice->payments()
                    ->where('status', PaymentStatus::Paid->value)
                    ->whereKeyNot($lockedPayment->id)
                    ->sum('amount');

                $this->ensurePaymentFitsInvoice(
                    $invoice,
                    (float) $data['amount'],
                    $untrackedPaidAmount + $otherPaid,
                );
            }

            $lockedPayment->update([
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],
                'payment_account_id' => $data['payment_account_id'] ?? null,
                'payment_date' => $data['payment_date'],
                'status' => $status->value,
                'notes' => $data['notes'] ?? null,
                ...(isset($data['receipt_path']) ? ['receipt_path' => $data['receipt_path']] : []),
            ]);

            if ($invoice) {
                $this->reconcileInvoice($invoice, $untrackedPaidAmount);
            }

            $lockedPayment->student?->recalculateFinancials();

            return $lockedPayment->refresh();
        });
    }

    /**
     * Remove a payment and re-sync its invoice and the student's fee status.
     */
    public function delete(StudentPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $lockedPayment = StudentPayment::query()->lockForUpdate()->findOrFail($payment->id);
            $invoice = $lockedPayment->invoice_id
                ? StudentInvoice::query()->lockForUpdate()->find($lockedPayment->invoice_id)
                : null;
            $untrackedPaidAmount = $invoice ? $this->untrackedPaidAmount($invoice) : 0.0;
            $student = $lockedPayment->student;

            $lockedPayment->delete();

            if ($invoice) {
                $this->reconcileInvoice($invoice, $untrackedPaidAmount);
            }

            $student?->recalculateFinancials();
        });
    }

    /**
     * Set how much of an invoice has been paid: 0 (unpaid), part, or all of it.
     *
     * Pending payments are settled first (approved if they fit, rejected if
     * not). Then payments are added, or the newest ones trimmed/removed, until
     * the invoice's paid total equals the target.
     *
     * @param  array{payment_method?: string|null, payment_date?: string|null, notes?: string|null}  $details
     */
    public function setInvoicePaidAmount(StudentInvoice $invoice, float $target, array $details = []): StudentInvoice
    {
        return DB::transaction(function () use ($invoice, $target, $details): StudentInvoice {
            $locked = StudentInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $untracked = $this->untrackedPaidAmount($locked);
            $invoiceAmount = (float) $locked->amount;
            $target = round(min(max($target, 0), $invoiceAmount), 2);

            if ($target < $untracked) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Part of this invoice was paid before payments were tracked ($'.number_format($untracked, 2).'); it cannot be reduced below that.',
                ]);
            }

            $paidSoFar = $untracked + (float) $locked->payments()
                ->where('status', PaymentStatus::Paid->value)
                ->sum('amount');

            foreach ($locked->payments()->where('status', PaymentStatus::Pending->value)->orderBy('id')->get() as $pending) {
                if ($paidSoFar + (float) $pending->amount <= $invoiceAmount) {
                    $pending->update(['status' => PaymentStatus::Paid->value]);
                    $paidSoFar += (float) $pending->amount;
                } else {
                    $pending->update(['status' => PaymentStatus::Rejected->value]);
                }
            }

            $difference = round($target - $paidSoFar, 2);

            if ($difference > 0) {
                StudentPayment::create([
                    'student_id' => $locked->student_id,
                    'invoice_id' => $locked->id,
                    'transaction_no' => $this->transactionNumber(),
                    'amount' => $difference,
                    'payment_method' => $details['payment_method'] ?? 'cash',
                    'payment_date' => $details['payment_date'] ?? now()->toDateString(),
                    'status' => PaymentStatus::Paid->value,
                    'notes' => $details['notes'] ?? null,
                ]);
            } elseif ($difference < 0) {
                $excess = abs($difference);

                foreach ($locked->payments()->where('status', PaymentStatus::Paid->value)->orderByDesc('id')->get() as $payment) {
                    if ($excess <= 0) {
                        break;
                    }

                    if ((float) $payment->amount <= $excess) {
                        $excess = round($excess - (float) $payment->amount, 2);
                        $payment->delete();
                    } else {
                        $payment->update(['amount' => round((float) $payment->amount - $excess, 2)]);
                        $excess = 0;
                    }
                }
            }

            $this->reconcileInvoice($locked, $untracked);
            $locked->student?->recalculateFinancials();

            return $locked->refresh();
        });
    }

    /**
     * Re-derive an invoice's paid amount and status after its amount changed.
     */
    public function syncInvoice(StudentInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = StudentInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->reconcileInvoice($locked, $this->untrackedPaidAmount($locked));
            $locked->student?->recalculateFinancials();
        });
    }

    private function reconcileInvoice(StudentInvoice $invoice, float $untrackedPaidAmount = 0.0): void
    {
        $paidAmount = $untrackedPaidAmount + (float) $invoice->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->sum('amount');

        $invoice->update([
            'paid_amount' => $paidAmount,
            'status' => match (true) {
                $paidAmount >= (float) $invoice->amount => 'paid',
                $paidAmount > 0 => 'partial',
                default => 'unpaid',
            },
        ]);
    }

    private function ensurePaymentFitsInvoice(
        StudentInvoice $invoice,
        float $paymentAmount,
        float $alreadyPaid,
        string $errorKey = 'amount',
    ): void {
        $remainingBalance = max(0, (float) $invoice->amount - $alreadyPaid);

        if ($paymentAmount > $remainingBalance) {
            throw ValidationException::withMessages([
                $errorKey => 'The payment cannot exceed the selected invoice balance of $'.number_format($remainingBalance, 2).'.',
            ]);
        }
    }

    private function untrackedPaidAmount(StudentInvoice $invoice): float
    {
        $trackedPaidAmount = (float) $invoice->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->sum('amount');

        return max(0, (float) $invoice->paid_amount - $trackedPaidAmount);
    }

    private function transactionNumber(): string
    {
        do {
            $transactionNumber = 'TXN-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        } while (StudentPayment::where('transaction_no', $transactionNumber)->exists());

        return $transactionNumber;
    }
}

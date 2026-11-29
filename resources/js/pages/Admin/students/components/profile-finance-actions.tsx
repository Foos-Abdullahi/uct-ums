import { router } from '@inertiajs/react';
import { CreditCard, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Student, StudentInvoice, StudentPayment } from '@/types/student';
import { formatMoney, SectionCard } from './profile-shared';
import { RecordPaymentModal } from './record-payment-modal';
import type { EditablePayment } from './record-payment-modal';
import { StudentFeeBadge } from './student-fee-badge';

/**
 * Invoices and payments for a student, with the same record / edit / delete
 * actions as the Student Finance workspace so both screens stay in step.
 */
export function ProfileFinanceActions({ student }: { student: Student }) {
    const invoices: StudentInvoice[] = student.invoices ?? [];
    const payments: StudentPayment[] = student.payments ?? [];
    const [recordFor, setRecordFor] = useState<number | 'any' | null>(null);
    const [editing, setEditing] = useState<EditablePayment | null>(null);

    const openInvoices = invoices.filter(
        (inv) => Number(inv.amount) > Number(inv.paid_amount),
    );

    const remove = (payment: StudentPayment) => {
        if (
            !window.confirm(
                `Delete payment ${payment.transaction_no}? The invoice balance will be recalculated.`,
            )
        ) {
            return;
        }

        router.delete(`/admin/finance/payments/${payment.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Payment deleted.'),
            onError: () => toast.error('Failed to delete payment.'),
        });
    };

    return (
        <>
            <SectionCard
                title="Invoices & payments"
                description="Record, edit or remove payments for any semester."
            >
                <div className="mb-3 flex justify-end">
                    <Button
                        size="sm"
                        disabled={openInvoices.length === 0}
                        onClick={() => setRecordFor('any')}
                    >
                        <CreditCard className="mr-1.5 h-3.5 w-3.5" />
                        Record payment
                    </Button>
                </div>

                {invoices.length === 0 ? (
                    <p className="py-4 text-center text-sm text-muted-foreground">
                        No invoices yet.
                    </p>
                ) : (
                    <ul className="divide-y text-sm">
                        {invoices.map((inv) => (
                            <li
                                key={inv.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2"
                            >
                                <span className="font-mono text-xs font-semibold">
                                    {inv.invoice_no}
                                </span>
                                <span className="flex-1 truncate">
                                    {inv.title}
                                </span>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {formatMoney(inv.paid_amount)} /{' '}
                                    {formatMoney(inv.amount)}
                                </span>
                                <StudentFeeBadge status={inv.status} />
                                {Number(inv.amount) > Number(inv.paid_amount) && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="h-7 px-2 text-xs"
                                        onClick={() => setRecordFor(inv.id)}
                                    >
                                        Record payment
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {payments.length > 0 && (
                    <div className="mt-4">
                        <p className="mb-1.5 text-xs font-semibold text-muted-foreground uppercase">
                            Payments
                        </p>
                        <ul className="divide-y rounded-md border text-xs">
                            {payments.map((p) => (
                                <li
                                    key={p.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2"
                                >
                                    <span className="font-mono font-semibold">
                                        {p.transaction_no}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {p.payment_date} ·{' '}
                                        {p.payment_method.replace('_', ' ')}
                                    </span>
                                    <span className="ml-auto font-semibold tabular-nums">
                                        {formatMoney(p.amount)}
                                    </span>
                                    <Badge variant="outline" className="capitalize">
                                        {p.status}
                                    </Badge>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="h-6 w-6 p-0"
                                        aria-label={`Edit payment ${p.transaction_no}`}
                                        onClick={() =>
                                            setEditing({
                                                id: p.id,
                                                transaction_no: p.transaction_no,
                                                amount: Number(p.amount),
                                                payment_method: p.payment_method,
                                                payment_date: p.payment_date,
                                                status: p.status,
                                                notes: p.notes ?? null,
                                                invoice_no:
                                                    invoices.find(
                                                        (i) =>
                                                            i.id === p.invoice_id,
                                                    )?.invoice_no ?? null,
                                            })
                                        }
                                    >
                                        <Pencil className="h-3 w-3" />
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="h-6 w-6 p-0 text-destructive"
                                        aria-label={`Delete payment ${p.transaction_no}`}
                                        onClick={() => remove(p)}
                                    >
                                        <Trash2 className="h-3 w-3" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </SectionCard>

            <RecordPaymentModal
                key={`record-${recordFor ?? 'none'}`}
                open={recordFor !== null}
                onOpenChange={(open) => !open && setRecordFor(null)}
                studentId={student.id}
                invoices={openInvoices}
                defaultInvoiceId={
                    typeof recordFor === 'number' ? recordFor : null
                }
            />
            {editing && (
                <RecordPaymentModal
                    key={`edit-${editing.id}`}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    studentId={student.id}
                    payment={editing}
                />
            )}
        </>
    );
}

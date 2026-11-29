import { useForm } from '@inertiajs/react';
import { CreditCard, Loader2 } from 'lucide-react';
import React from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { StudentInvoice } from '@/types/student';

interface RecordPaymentModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    studentId: number;
    invoices?: StudentInvoice[];
    /** Pre-select an invoice (e.g. from a past semester row). */
    defaultInvoiceId?: number | null;
    /** When set, the modal edits this recorded payment instead of creating one. */
    payment?: EditablePayment | null;
}

export interface EditablePayment {
    id: number;
    transaction_no: string;
    amount: number;
    payment_method: string;
    payment_date: string | null;
    status: string;
    notes: string | null;
    invoice_no: string | null;
}

const today = () => new Date().toISOString().split('T')[0];

export function RecordPaymentModal({
    open,
    onOpenChange,
    studentId,
    invoices = [],
    defaultInvoiceId = null,
    payment = null,
}: RecordPaymentModalProps) {
    const isEdit = payment !== null;
    const defaultInvoice = invoices.find((inv) => inv.id === defaultInvoiceId);
    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm({
            invoice_id: defaultInvoice ? String(defaultInvoice.id) : '',
            amount: defaultInvoice
                ? String(
                      Math.max(
                          0,
                          Number(defaultInvoice.amount) -
                              Number(defaultInvoice.paid_amount),
                      ),
                  )
                : payment
                  ? String(payment.amount)
                  : '',
            payment_method: payment?.payment_method ?? 'bank_transfer',
            payment_date: payment?.payment_date ?? today(),
            status: payment?.status ?? 'paid',
            notes: payment?.notes ?? '',
            receipt: null as File | null,
        });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    isEdit
                        ? 'Payment updated successfully.'
                        : 'Payment recorded successfully.',
                );
                reset();
                clearErrors();
                onOpenChange(false);
            },
            onError: () => {
                toast.error('Failed to save payment. Please check the form.');
            },
        };

        if (payment) {
            put(`/admin/finance/payments/${payment.id}`, options);

            return;
        }

        post(`/admin/students/${studentId}/payments`, options);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[640px]">
                <form onSubmit={handleSubmit} className="grid min-w-0 gap-2">
                    <DialogHeader className="gap-2">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600">
                                <CreditCard className="h-5 w-5" />
                            </div>
                            <div>
                                <DialogTitle className="text-base font-semibold">
                                    {isEdit
                                        ? `Edit Payment ${payment?.transaction_no}`
                                        : 'Record Fee Payment'}
                                </DialogTitle>
                                <p className="text-xs text-muted-foreground">
                                    {isEdit
                                        ? 'Correct the amount, date, method or status. The invoice balance updates automatically.'
                                        : 'Process and record a student tuition or fee payment, including payments from past semesters.'}
                                </p>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="grid min-w-0 gap-5 py-4">
                        {isEdit ? (
                            <p className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                                Applied to invoice{' '}
                                <span className="font-mono font-semibold text-foreground">
                                    {payment?.invoice_no ?? 'none'}
                                </span>
                            </p>
                        ) : invoices.length > 0 ? (
                            <div className="grid gap-2">
                                <Label htmlFor="invoice_id">
                                    Apply to Invoice
                                </Label>
                                <Select
                                    value={data.invoice_id}
                                    onValueChange={(val) => {
                                        setData('invoice_id', val);
                                        const selected = invoices.find(
                                            (inv) => String(inv.id) === val,
                                        );

                                        if (selected && !data.amount) {
                                            const remaining = Math.max(
                                                0,
                                                Number(selected.amount) -
                                                    Number(
                                                        selected.paid_amount,
                                                    ),
                                            );

                                            if (remaining > 0) {
                                                setData((d) => ({
                                                    ...d,
                                                    invoice_id: val,
                                                    amount: String(remaining),
                                                }));
                                            }
                                        }
                                    }}
                                >
                                    <SelectTrigger id="invoice_id" className="w-full min-w-0">
                                        <SelectValue className="min-w-0 flex-1 truncate" placeholder="Select an outstanding invoice" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {invoices.map((inv) => (
                                            <SelectItem
                                                key={inv.id}
                                                value={String(inv.id)}
                                            >
                                                {inv.invoice_no} - {inv.title}{' '}
                                                ($
                                                {Number(inv.amount).toFixed(2)})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {errors.invoice_id && (
                                    <p className="text-xs text-destructive">
                                        {errors.invoice_id}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <p className="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-700">
                                This student has no outstanding invoice. Create
                                an invoice before recording a payment.
                            </p>
                        )}

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="amount">Amount ($ USD)</Label>
                                <Input
                                    id="amount"
                                    type="number"
                                    step="0.01"
                                    min="1"
                                    placeholder="1200.00"
                                    value={data.amount}
                                    onChange={(e) =>
                                        setData('amount', e.target.value)
                                    }
                                    required
                                />
                                {errors.amount && (
                                    <p className="text-xs text-destructive">
                                        {errors.amount}
                                    </p>
                                )}
                            </div>

                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="payment_method">
                                    Payment Method
                                </Label>
                                <Select
                                    value={data.payment_method}
                                    onValueChange={(val: any) =>
                                        setData('payment_method', val)
                                    }
                                >
                                    <SelectTrigger id="payment_method" className="w-full min-w-0">
                                        <SelectValue className="min-w-0 flex-1 truncate" placeholder="Payment Method" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="bank_transfer">
                                            Bank Transfer
                                        </SelectItem>
                                        <SelectItem value="cash">
                                            Cash Desk
                                        </SelectItem>
                                        <SelectItem value="credit_card">
                                            Credit/Debit Card
                                        </SelectItem>
                                        <SelectItem value="evc_plus">
                                            EVC Plus
                                        </SelectItem>
                                        <SelectItem value="zaad">
                                            Zaad
                                        </SelectItem>
                                        <SelectItem value="sahay">
                                            Sahay
                                        </SelectItem>
                                        <SelectItem value="cheque">
                                            Cheque
                                        </SelectItem>
                                        <SelectItem value="online">
                                            Online
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                {errors.payment_method && (
                                    <p className="text-xs text-destructive">
                                        {errors.payment_method}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="payment_date">
                                    Payment Date
                                </Label>
                                <DatePicker
                                    id="payment_date"
                                    value={data.payment_date}
                                    onChange={(val) =>
                                        setData('payment_date', val)
                                    }
                                    maxDate={new Date()}
                                />
                                {errors.payment_date && (
                                    <p className="text-xs text-destructive">
                                        {errors.payment_date}
                                    </p>
                                )}
                            </div>

                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="status">Payment Status</Label>
                                <Select
                                    value={data.status}
                                    onValueChange={(val: any) =>
                                        setData('status', val)
                                    }
                                >
                                    <SelectTrigger id="status" className="w-full min-w-0">
                                        <SelectValue className="min-w-0 flex-1 truncate" placeholder="Select status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="paid">
                                            Paid - Apply to Balance
                                        </SelectItem>
                                        <SelectItem value="pending">
                                            Pending - Await Verification
                                        </SelectItem>
                                        {isEdit && (
                                            <SelectItem value="rejected">
                                                Rejected - Do Not Apply
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                                {errors.status && (
                                    <p className="text-xs text-destructive">
                                        {errors.status}
                                    </p>
                                )}
                            </div>
                        </div>

                        {!isEdit && (
                        <div className="grid gap-2">
                            <Label htmlFor="receipt">
                                Receipt File (Optional)
                            </Label>
                            <Input
                                id="receipt"
                                type="file"
                                className="cursor-pointer text-xs"
                                onChange={(e) =>
                                    setData(
                                        'receipt',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                            {errors.receipt && (
                                <p className="text-xs text-destructive">
                                    {errors.receipt}
                                </p>
                            )}
                        </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="notes">Notes / Reference No.</Label>
                            <Input
                                id="notes"
                                placeholder="e.g. Bank Ref #PRM-891024"
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                            />
                            {errors.notes && (
                                <p className="text-xs text-destructive">
                                    {errors.notes}
                                </p>
                            )}
                        </div>
                    </div>

                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={processing}
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                processing || (!isEdit && invoices.length === 0)
                            }
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            {processing && (
                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                            )}
                            {isEdit ? 'Save Changes' : 'Record Payment'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

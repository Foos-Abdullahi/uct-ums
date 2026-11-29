import { useForm } from '@inertiajs/react';
import { Loader2, Wallet } from 'lucide-react';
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

export interface PayableInvoice {
    id: number;
    invoice_no: string;
    title: string;
    amount: number;
    paid_amount: number;
    status: string;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    invoice: PayableInvoice;
}

type PayStatus = 'unpaid' | 'partial' | 'paid';

const money = (value: number) =>
    `$${value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const OPTIONS: { value: PayStatus; label: string; hint: string }[] = [
    { value: 'unpaid', label: 'Unpaid', hint: 'Nothing received' },
    { value: 'partial', label: 'Partially paid', hint: 'Enter amount received' },
    { value: 'paid', label: 'Fully paid', hint: 'Whole invoice settled' },
];

const today = () => new Date().toISOString().split('T')[0];

/**
 * One simple dialog to set an invoice's payment: unpaid, part-paid or paid.
 * The recorded payments, balances and statuses are adjusted to match.
 */
export function InvoicePaymentModal({ open, onOpenChange, invoice }: Props) {
    const amount = Number(invoice.amount);
    const paid = Number(invoice.paid_amount);
    const initialStatus: PayStatus =
        paid >= amount ? 'paid' : paid > 0 ? 'partial' : 'unpaid';

    const { data, setData, patch, processing, errors } = useForm({
        status: initialStatus as PayStatus,
        amount_paid: initialStatus === 'partial' ? String(paid) : '',
        payment_method: 'cash',
        payment_date: today(),
        notes: '',
    });

    const partialValue = Number(data.amount_paid);
    const partialTooHigh = data.status === 'partial' && partialValue >= amount;
    const partialInvalid =
        data.status === 'partial' && (!(partialValue > 0) || partialTooHigh);
    const target =
        data.status === 'paid'
            ? amount
            : data.status === 'partial'
              ? partialValue || 0
              : 0;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        patch(`/admin/finance/invoices/${invoice.id}/payment`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Payment updated.');
                onOpenChange(false);
            },
            onError: () => toast.error('Please check the form.'),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[600px]">
                <form onSubmit={submit} className="grid min-w-0 gap-5">
                    <DialogHeader>
                        <div className="flex items-center gap-3">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-500/10 text-emerald-600">
                                <Wallet className="h-5 w-5" />
                            </div>
                            <div className="min-w-0 text-left">
                                <DialogTitle className="text-base font-semibold">
                                    Update payment
                                </DialogTitle>
                                <p className="truncate text-xs text-muted-foreground">
                                    <span className="font-mono">
                                        {invoice.invoice_no}
                                    </span>{' '}
                                    · {invoice.title}
                                </p>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="grid grid-cols-3 gap-3 rounded-lg border bg-muted/30 p-3 text-center">
                        <div>
                            <p className="text-[11px] text-muted-foreground uppercase">
                                Invoice
                            </p>
                            <p className="text-sm font-bold tabular-nums">
                                {money(amount)}
                            </p>
                        </div>
                        <div>
                            <p className="text-[11px] text-muted-foreground uppercase">
                                Paid now
                            </p>
                            <p className="text-sm font-bold text-emerald-600 tabular-nums">
                                {money(paid)}
                            </p>
                        </div>
                        <div>
                            <p className="text-[11px] text-muted-foreground uppercase">
                                After saving
                            </p>
                            <p className="text-sm font-bold tabular-nums">
                                {money(Math.max(0, amount - target))} due
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label>Payment status</Label>
                        <div className="grid grid-cols-3 gap-2">
                            {OPTIONS.map((option) => (
                                <button
                                    key={option.value}
                                    type="button"
                                    onClick={() => setData('status', option.value)}
                                    className={`rounded-lg border px-3 py-2.5 text-left transition-colors ${
                                        data.status === option.value
                                            ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                            : 'hover:bg-muted/50'
                                    }`}
                                >
                                    <span className="block text-sm font-semibold">
                                        {option.label}
                                    </span>
                                    <span className="block text-[11px] text-muted-foreground">
                                        {option.hint}
                                    </span>
                                </button>
                            ))}
                        </div>
                        {errors.status && (
                            <p className="text-xs text-destructive">{errors.status}</p>
                        )}
                    </div>

                    {data.status === 'partial' && (
                        <div className="grid gap-2">
                            <Label htmlFor="amount_paid">
                                Amount paid ($) — less than {money(amount)}
                            </Label>
                            <Input
                                id="amount_paid"
                                type="number"
                                step="0.01"
                                min="0.01"
                                max={Math.max(0.01, amount - 0.01)}
                                autoFocus
                                placeholder="e.g. 200.00"
                                value={data.amount_paid}
                                onChange={(e) => setData('amount_paid', e.target.value)}
                                required
                            />
                            {partialTooHigh ? (
                                <p className="text-xs text-destructive">
                                    Cannot be {money(amount)} or more — choose
                                    “Fully paid” instead.
                                </p>
                            ) : (
                                partialValue > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Remaining balance:{' '}
                                        {money(amount - partialValue)}
                                    </p>
                                )
                            )}
                            {errors.amount_paid && (
                                <p className="text-xs text-destructive">
                                    {errors.amount_paid}
                                </p>
                            )}
                        </div>
                    )}

                    {data.status !== 'unpaid' && (
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="ip_method">Payment method</Label>
                                <Select
                                    value={data.payment_method}
                                    onValueChange={(v) => setData('payment_method', v)}
                                >
                                    <SelectTrigger id="ip_method" className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="cash">Cash Desk</SelectItem>
                                        <SelectItem value="bank_transfer">Bank Transfer</SelectItem>
                                        <SelectItem value="evc_plus">EVC Plus</SelectItem>
                                        <SelectItem value="zaad">Zaad</SelectItem>
                                        <SelectItem value="sahay">Sahay</SelectItem>
                                        <SelectItem value="credit_card">Credit/Debit Card</SelectItem>
                                        <SelectItem value="cheque">Cheque</SelectItem>
                                        <SelectItem value="online">Online</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="ip_date">Payment date</Label>
                                <DatePicker
                                    id="ip_date"
                                    value={data.payment_date}
                                    onChange={(v) => setData('payment_date', v)}
                                    maxDate={new Date()}
                                />
                                {errors.payment_date && (
                                    <p className="text-xs text-destructive">
                                        {errors.payment_date}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="ip_notes">Notes / reference (optional)</Label>
                                <Input
                                    id="ip_notes"
                                    placeholder="e.g. Bank ref #PRM-891024"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                />
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || partialInvalid}
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            {processing && (
                                <Loader2 className="mr-1.5 h-4 w-4 animate-spin" />
                            )}
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

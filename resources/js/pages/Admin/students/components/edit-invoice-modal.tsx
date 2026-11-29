import { useForm } from '@inertiajs/react';
import { Loader2, Receipt } from 'lucide-react';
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

export interface EditableInvoice {
    id: number;
    invoice_no: string;
    title: string;
    type: string;
    amount: number;
    paid_amount: number;
    due_date: string | null;
    academic_year: string | null;
    semester: number | null;
}

interface EditInvoiceModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    invoice: EditableInvoice;
}

const FEE_TYPES = [
    ['tuition', 'Tuition'],
    ['registration', 'Registration'],
    ['exam', 'Examination'],
    ['lab', 'Lab / Tech Fee'],
    ['library', 'Library'],
    ['other', 'Other'],
] as const;

export function EditInvoiceModal({
    open,
    onOpenChange,
    invoice,
}: EditInvoiceModalProps) {
    const { data, setData, put, processing, errors } = useForm({
        title: invoice.title,
        type: invoice.type,
        amount: String(invoice.amount),
        due_date: invoice.due_date ?? '',
        academic_year: invoice.academic_year ?? '',
        semester: invoice.semester ? String(invoice.semester) : '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/admin/finance/invoices/${invoice.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Invoice ${invoice.invoice_no} updated.`);
                onOpenChange(false);
            },
            onError: () => toast.error('Failed to update invoice.'),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[640px]">
                <form onSubmit={handleSubmit}>
                    <DialogHeader className="gap-2">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <Receipt className="h-5 w-5" />
                            </div>
                            <div>
                                <DialogTitle className="text-base font-semibold">
                                    Edit Invoice {invoice.invoice_no}
                                </DialogTitle>
                                <p className="text-xs text-muted-foreground">
                                    {invoice.paid_amount > 0
                                        ? `$${invoice.paid_amount.toFixed(2)} already paid — the amount cannot go below this.`
                                        : 'Status updates automatically from the recorded payments.'}
                                </p>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="grid gap-5 py-4">
                        <div className="grid gap-2">
                            <Label htmlFor="edit-title">Title</Label>
                            <Input
                                id="edit-title"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                required
                            />
                            {errors.title && (
                                <p className="text-xs text-destructive">{errors.title}</p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-type">Fee Type</Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(val) => setData('type', val)}
                                >
                                    <SelectTrigger id="edit-type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {FEE_TYPES.map(([value, label]) => (
                                            <SelectItem key={value} value={value}>
                                                {label}
                                            </SelectItem>
                                        ))}
                                        {!FEE_TYPES.some(([v]) => v === data.type) && (
                                            <SelectItem value={data.type}>
                                                {data.type}
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                                {errors.type && (
                                    <p className="text-xs text-destructive">{errors.type}</p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-amount">Amount ($ USD)</Label>
                                <Input
                                    id="edit-amount"
                                    type="number"
                                    step="0.01"
                                    min={Math.max(0.01, invoice.paid_amount)}
                                    value={data.amount}
                                    onChange={(e) => setData('amount', e.target.value)}
                                    required
                                />
                                {errors.amount && (
                                    <p className="text-xs text-destructive">{errors.amount}</p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-year">Academic year</Label>
                                <Input
                                    id="edit-year"
                                    value={data.academic_year}
                                    onChange={(e) => setData('academic_year', e.target.value)}
                                />
                                {errors.academic_year && (
                                    <p className="text-xs text-destructive">
                                        {errors.academic_year}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="edit-semester">Semester</Label>
                                <Input
                                    id="edit-semester"
                                    type="number"
                                    min="1"
                                    max="8"
                                    value={data.semester}
                                    onChange={(e) => setData('semester', e.target.value)}
                                />
                                {errors.semester && (
                                    <p className="text-xs text-destructive">{errors.semester}</p>
                                )}
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="edit-due">Due Date</Label>
                            <DatePicker
                                id="edit-due"
                                value={data.due_date}
                                onChange={(val) => setData('due_date', val)}
                            />
                            {errors.due_date && (
                                <p className="text-xs text-destructive">{errors.due_date}</p>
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
                        <Button type="submit" size="sm" disabled={processing}>
                            {processing && (
                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                            )}
                            Save Changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

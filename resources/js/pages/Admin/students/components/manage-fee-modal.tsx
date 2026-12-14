import { useForm } from '@inertiajs/react';
import { Receipt, Loader2 } from 'lucide-react';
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

interface ManageFeeModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    studentId: number;
    academicYear: string | null;
    semester: number;
}

export function ManageFeeModal({
    open,
    onOpenChange,
    studentId,
    academicYear,
    semester,
}: ManageFeeModalProps) {
    const currentYear = new Date().getFullYear();
    const { data, setData, post, processing, errors, reset } = useForm({
        title: '',
        type: 'tuition',
        academic_year: academicYear ?? `${currentYear}/${currentYear + 1}`,
        semester: String(semester),
        amount: '',
        due_date: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/admin/students/${studentId}/invoices`, {
            onSuccess: () => {
                toast.success('Fee invoice created successfully.');
                reset();
                onOpenChange(false);
            },
            onError: () => {
                toast.error(
                    'Failed to create fee invoice. Please check the form.',
                );
            },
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
                                    Issue Fee Invoice
                                </DialogTitle>
                                <p className="text-xs text-muted-foreground">
                                    Assign a new fee invoice or charge to this
                                    student.
                                </p>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="grid gap-5 py-4">
                        <div className="grid gap-2">
                            <Label htmlFor="title">
                                Invoice Title / Description
                            </Label>
                            <Input
                                id="title"
                                placeholder="e.g. Semester 2 Tuition Fee"
                                value={data.title}
                                onChange={(e) =>
                                    setData('title', e.target.value)
                                }
                                required
                            />
                            {errors.title && (
                                <p className="text-xs text-destructive">
                                    {errors.title}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="type">Fee Type</Label>
                                <Select
                                    value={data.type}
                                    onValueChange={(val) =>
                                        setData('type', val)
                                    }
                                >
                                    <SelectTrigger id="type">
                                        <SelectValue placeholder="Select type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="tuition">
                                            Tuition
                                        </SelectItem>
                                        <SelectItem value="registration">
                                            Registration
                                        </SelectItem>
                                        <SelectItem value="exam">
                                            Examination
                                        </SelectItem>
                                        <SelectItem value="lab">
                                            Lab / Tech Fee
                                        </SelectItem>
                                        <SelectItem value="library">
                                            Library
                                        </SelectItem>
                                        <SelectItem value="other">
                                            Other
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                {errors.type && (
                                    <p className="text-xs text-destructive">
                                        {errors.type}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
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
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="academic_year">Academic year</Label>
                                <Input id="academic_year" value={data.academic_year} onChange={(e) => setData('academic_year', e.target.value)} required />
                                {errors.academic_year && <p className="text-xs text-destructive">{errors.academic_year}</p>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="semester">Semester</Label>
                                <Input id="semester" type="number" min="1" max="8" value={data.semester} onChange={(e) => setData('semester', e.target.value)} required />
                                {errors.semester && <p className="text-xs text-destructive">{errors.semester}</p>}
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="due_date">Due Date</Label>
                            <DatePicker
                                id="due_date"
                                value={data.due_date}
                                onChange={(val) => setData('due_date', val)}
                            />
                            <p className="text-xs text-muted-foreground">
                                The due date month is the billing month. Only one matching fee can be issued per month.
                            </p>
                            {errors.due_date && (
                                <p className="text-xs text-destructive">
                                    {errors.due_date}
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
                        <Button type="submit" size="sm" disabled={processing}>
                            {processing && (
                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                            )}
                            Create Invoice
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

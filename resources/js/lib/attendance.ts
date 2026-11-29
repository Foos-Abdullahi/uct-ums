export function rateTone(rate: number | null) {
    if (rate === null) {
        return {
            text: 'text-muted-foreground',
            bar: 'bg-muted-foreground/30',
        };
    }

    if (rate >= 85) {
        return { text: 'text-emerald-600', bar: 'bg-emerald-500' };
    }

    if (rate >= 75) {
        return { text: 'text-amber-600', bar: 'bg-amber-500' };
    }

    return { text: 'text-destructive', bar: 'bg-destructive' };
}

export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';

export const ATTENDANCE_STATUS: Record<
    AttendanceStatus,
    { label: string; className: string }
> = {
    present: {
        label: 'Present',
        className:
            'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    absent: {
        label: 'Absent',
        className:
            'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
    },
    late: {
        label: 'Late',
        className:
            'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    },
    excused: {
        label: 'Excused',
        className:
            'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-300',
    },
};

export const formatAttendanceDate = (date: string): string =>
    new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });

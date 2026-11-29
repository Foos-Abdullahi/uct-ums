import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    ATTENDANCE_STATUS,
    formatAttendanceDate,
    rateTone,
} from '@/lib/attendance';
import type { AttendanceStatus } from '@/lib/attendance';
import { cn } from '@/lib/utils';

interface Totals {
    total: number;
    present: number;
    late: number;
    absent: number;
    excused: number;
    rate: number | null;
}

interface CourseReport extends Totals {
    code: string | null;
    name: string;
    records: Array<{
        id: number;
        date: string;
        status: AttendanceStatus;
        notes: string | null;
    }>;
}

interface Props {
    semester: { number: number; name: string };
    student: {
        id: number;
        name: string;
        matric_no: string;
        photo_url: string | null;
        program: string | null;
        section: string | null;
        academic_year: string | null;
    };
    report: { summary: Totals; courses: CourseReport[] };
    course_id: number | null;
    generated_at: string;
}

export default function AdminAttendanceStudent({
    semester,
    student,
    report,
    course_id,
    generated_at,
}: Props) {
    const backUrl = `/admin/attendance/semesters/${semester.number}`;
    const exportUrl = `${backUrl}/students/${student.id}/export${course_id ? `?course_id=${course_id}` : ''}`;
    const { summary } = report;

    const tiles: Array<{ label: string; value: number; className: string }> = [
        { label: 'Records', value: summary.total, className: 'text-slate-900' },
        {
            label: 'Present',
            value: summary.present,
            className: 'text-emerald-600',
        },
        { label: 'Late', value: summary.late, className: 'text-amber-600' },
        { label: 'Absent', value: summary.absent, className: 'text-rose-600' },
        {
            label: 'Excused',
            value: summary.excused,
            className: 'text-blue-600',
        },
    ];

    return (
        <>
            <Head title={`${student.name} — ${semester.name} Attendance`} />

            <style>{`
                @media print {
                    @page { size: A4; margin: 12mm; }
                    body { background: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    .no-print { display: none !important; }
                    .attendance-sheet { box-shadow: none !important; border: 1px solid #cbd5e1 !important; margin: 0 !important; max-width: 100% !important; }
                    .course-block { break-inside: avoid; }
                }
            `}</style>

            <div className="min-h-screen space-y-4 bg-slate-100 p-4 sm:p-8 print:bg-white print:p-0">
                <div className="no-print mx-auto flex max-w-4xl items-center justify-between gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={backUrl}>
                            <ArrowLeft className="mr-2 size-4" />
                            Back to {semester.name}
                        </Link>
                    </Button>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={exportUrl}>
                                <Download className="mr-2 size-4" />
                                Download CSV
                            </a>
                        </Button>
                        <Button size="sm" onClick={() => window.print()}>
                            <Printer className="mr-2 size-4" />
                            Print
                        </Button>
                    </div>
                </div>

                <section className="attendance-sheet mx-auto max-w-4xl overflow-hidden rounded-md border border-slate-200 bg-white text-slate-900 shadow-sm">
                    <header className="flex flex-col gap-4 border-b border-slate-200 p-6 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-4">
                            <Avatar className="size-20 rounded-md border-2 border-slate-200">
                                <AvatarImage
                                    src={student.photo_url ?? undefined}
                                    alt={student.name}
                                    className="object-cover"
                                />
                                <AvatarFallback className="rounded-md bg-slate-100 text-xl font-bold text-slate-700">
                                    {student.name
                                        .split(' ')
                                        .map((n) => n[0])
                                        .join('')
                                        .slice(0, 2)
                                        .toUpperCase()}
                                </AvatarFallback>
                            </Avatar>
                            <div>
                                <p className="text-xs font-semibold tracking-wider text-slate-500 uppercase">
                                    Attendance Report — {semester.name}
                                </p>
                                <h1 className="mt-0.5 text-2xl font-bold text-slate-950">
                                    {student.name}
                                </h1>
                                <p className="mt-0.5 text-sm text-slate-600">
                                    <span className="font-semibold text-slate-800">
                                        ID:
                                    </span>{' '}
                                    {student.matric_no}
                                    {student.program && ` · ${student.program}`}
                                    {student.section &&
                                        ` · Section ${student.section}`}
                                </p>
                            </div>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-xs text-slate-500">
                                Attendance rate
                            </p>
                            <p
                                className={cn(
                                    'text-3xl font-bold tabular-nums',
                                    rateTone(summary.rate).text,
                                )}
                            >
                                {summary.rate !== null
                                    ? `${summary.rate}%`
                                    : '—'}
                            </p>
                            <p className="text-[11px] text-slate-500">
                                Generated {generated_at}
                            </p>
                        </div>
                    </header>

                    <div className="grid grid-cols-2 divide-x divide-y divide-slate-200 border-b border-slate-200 sm:grid-cols-5 sm:divide-y-0">
                        {tiles.map((tile) => (
                            <div key={tile.label} className="p-4 text-center">
                                <p className="text-[11px] font-semibold tracking-wider text-slate-500 uppercase">
                                    {tile.label}
                                </p>
                                <p
                                    className={cn(
                                        'text-2xl font-bold tabular-nums',
                                        tile.className,
                                    )}
                                >
                                    {tile.value}
                                </p>
                            </div>
                        ))}
                    </div>

                    {report.courses.length === 0 ? (
                        <p className="p-12 text-center text-sm text-slate-500">
                            No attendance has been recorded for this student in{' '}
                            {semester.name} yet.
                        </p>
                    ) : (
                        <div className="space-y-6 p-6">
                            {report.courses.map((course) => (
                                <div
                                    key={`${course.code}-${course.name}`}
                                    className="course-block overflow-hidden rounded-md border border-slate-200"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-4 py-2.5">
                                        <div className="flex items-center gap-2">
                                            {course.code && (
                                                <Badge
                                                    variant="outline"
                                                    className="font-mono text-[11px]"
                                                >
                                                    {course.code}
                                                </Badge>
                                            )}
                                            <span className="text-sm font-semibold">
                                                {course.name}
                                            </span>
                                        </div>
                                        <p className="text-xs text-slate-600">
                                            <span className="font-semibold text-emerald-600">
                                                {course.present + course.late}
                                            </span>{' '}
                                            attended ·{' '}
                                            <span className="font-semibold text-rose-600">
                                                {course.absent}
                                            </span>{' '}
                                            absent ·{' '}
                                            <span
                                                className={cn(
                                                    'font-bold',
                                                    rateTone(course.rate).text,
                                                )}
                                            >
                                                {course.rate !== null
                                                    ? `${course.rate}%`
                                                    : '—'}
                                            </span>
                                        </p>
                                    </div>
                                    <table className="w-full text-left text-xs">
                                        <thead className="border-y border-slate-200 text-[11px] tracking-wider text-slate-500 uppercase">
                                            <tr>
                                                <th className="w-10 px-4 py-2">
                                                    #
                                                </th>
                                                <th className="px-4 py-2">
                                                    Date
                                                </th>
                                                <th className="px-4 py-2">
                                                    Attendance
                                                </th>
                                                <th className="px-4 py-2">
                                                    Notes
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {course.records.map(
                                                (record, index) => {
                                                    const status =
                                                        ATTENDANCE_STATUS[
                                                            record.status
                                                        ] ??
                                                        ATTENDANCE_STATUS.present;

                                                    return (
                                                        <tr key={record.id}>
                                                            <td className="px-4 py-2 text-slate-400">
                                                                {index + 1}
                                                            </td>
                                                            <td className="px-4 py-2 font-medium whitespace-nowrap">
                                                                {formatAttendanceDate(
                                                                    record.date,
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-2">
                                                                <Badge
                                                                    variant="outline"
                                                                    className={cn(
                                                                        'text-[11px]',
                                                                        status.className,
                                                                    )}
                                                                >
                                                                    {
                                                                        status.label
                                                                    }
                                                                </Badge>
                                                            </td>
                                                            <td className="px-4 py-2 text-slate-500">
                                                                {record.notes ||
                                                                    '—'}
                                                            </td>
                                                        </tr>
                                                    );
                                                },
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

AdminAttendanceStudent.layout = (page: ReactNode) => page;

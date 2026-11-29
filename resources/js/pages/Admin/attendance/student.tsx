import { Head, Link } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    ArrowLeft,
    BookOpen,
    CheckCircle2,
    ClipboardList,
    Clock,
    Download,
    Percent,
    Printer,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import { MetricCard } from '@/components/tools/MetricCard';
import { DataTable } from '@/components/tools/table/main-table';
import { UctPanelCard } from '@/components/tools/uct-panel-card';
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

interface RecordRow {
    id: number;
    date: string;
    status: AttendanceStatus;
    notes: string | null;
}

interface CourseReport extends Totals {
    code: string | null;
    name: string;
    records: RecordRow[];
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

const columns: ColumnDef<RecordRow>[] = [
    {
        id: 'index',
        header: '#',
        cell: ({ row }) => (
            <span className="text-xs text-muted-foreground">
                {row.index + 1}
            </span>
        ),
    },
    {
        accessorKey: 'date',
        header: 'Date',
        cell: ({ row }) => (
            <span className="text-xs font-medium whitespace-nowrap text-foreground">
                {formatAttendanceDate(row.original.date)}
            </span>
        ),
    },
    {
        accessorKey: 'status',
        header: 'Attendance',
        cell: ({ row }) => {
            const status =
                ATTENDANCE_STATUS[row.original.status] ??
                ATTENDANCE_STATUS.present;

            return (
                <Badge
                    variant="outline"
                    className={cn('text-[11px]', status.className)}
                >
                    {status.label}
                </Badge>
            );
        },
    },
    {
        accessorKey: 'notes',
        header: 'Notes',
        cell: ({ row }) => (
            <span className="block max-w-[320px] truncate text-xs text-muted-foreground">
                {row.original.notes || '—'}
            </span>
        ),
    },
];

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

    return (
        <>
            <Head title={`${student.name} — ${semester.name} Attendance`} />

            <style>{`
                @media print {
                    @page { size: A4; margin: 10mm; }
                    body { background: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    [data-slot="sidebar"], [data-slot="sidebar-rail"], header, .no-print { display: none !important; }
                    [data-slot="sidebar-inset"] { margin: 0 !important; }
                    .print-block { break-inside: avoid; }
                }
            `}</style>

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="flex items-start gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            className="no-print h-8 w-8"
                            asChild
                        >
                            <Link
                                href={backUrl}
                                aria-label={`Back to ${semester.name}`}
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <Avatar className="h-10 w-10">
                            <AvatarImage
                                src={student.photo_url ?? undefined}
                                alt={student.name}
                            />
                            <AvatarFallback className="text-xs font-semibold">
                                {student.name
                                    .split(' ')
                                    .map((n) => n[0])
                                    .join('')
                                    .slice(0, 2)
                                    .toUpperCase()}
                            </AvatarFallback>
                        </Avatar>
                        <div>
                            <h1 className="text-lg font-semibold tracking-tight text-foreground">
                                {student.name}
                                <Badge
                                    variant="secondary"
                                    className="ml-2 text-[10px] uppercase"
                                >
                                    {semester.name}
                                </Badge>
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                <span className="font-mono">
                                    {student.matric_no}
                                </span>
                                {student.program && ` · ${student.program}`}
                                {student.section &&
                                    ` · Section ${student.section}`}
                                {` · Generated ${generated_at}`}
                            </p>
                        </div>
                    </div>

                    <div className="no-print flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={exportUrl}>
                                <Download className="mr-1.5 h-4 w-4" />
                                Download CSV
                            </a>
                        </Button>
                        <Button size="sm" onClick={() => window.print()}>
                            <Printer className="mr-1.5 h-4 w-4" />
                            Print
                        </Button>
                    </div>
                </div>

                <div className="no-print grid animate-in grid-cols-2 gap-2 duration-1000 ease-in-out fade-in slide-in-from-top-6 md:gap-4 lg:grid-cols-5">
                    <MetricCard
                        title="Records"
                        value={summary.total}
                        icon={ClipboardList}
                        color="primary"
                    />
                    <MetricCard
                        title="Present"
                        value={summary.present}
                        description={`${summary.late} late`}
                        icon={CheckCircle2}
                        color="success"
                    />
                    <MetricCard
                        title="Absent"
                        value={summary.absent}
                        icon={XCircle}
                        color="destructive"
                    />
                    <MetricCard
                        title="Excused"
                        value={summary.excused}
                        icon={ShieldCheck}
                        color="info"
                    />
                    <MetricCard
                        title="Attendance Rate"
                        value={summary.rate !== null ? `${summary.rate}%` : '—'}
                        icon={Percent}
                        color="warning"
                    />
                </div>

                {report.courses.length === 0 ? (
                    <div className="rounded-lg border border-dashed py-16 text-center text-sm text-muted-foreground">
                        <Clock className="mx-auto mb-2 h-8 w-8 opacity-50" />
                        No attendance has been recorded for this student in{' '}
                        {semester.name} yet.
                    </div>
                ) : (
                    report.courses.map((course) => (
                        <div
                            key={`${course.code}-${course.name}`}
                            className="print-block"
                        >
                            <UctPanelCard
                                title={course.name}
                                icon={BookOpen}
                                badge={
                                    course.code ? (
                                        <Badge
                                            variant="outline"
                                            className="px-1 py-0 font-mono text-[10px]"
                                        >
                                            {course.code}
                                        </Badge>
                                    ) : undefined
                                }
                                description={`${course.present + course.late} attended · ${course.absent} absent · ${course.excused} excused`}
                                actions={
                                    <span
                                        className={cn(
                                            'text-lg font-bold tabular-nums',
                                            rateTone(course.rate).text,
                                        )}
                                    >
                                        {course.rate !== null
                                            ? `${course.rate}%`
                                            : '—'}
                                    </span>
                                }
                            >
                                <DataTable
                                    title={course.name}
                                    searchTitle=""
                                    searchable={false}
                                    hidePagination
                                    columns={columns}
                                    data={course.records}
                                />
                            </UctPanelCard>
                        </div>
                    ))
                )}
            </div>
        </>
    );
}

AdminAttendanceStudent.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/admin/dashboard' },
        { title: 'Attendance', href: '/admin/attendance' },
        { title: 'Student', href: '#' },
    ],
};

import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import {
    ArrowLeft,
    CalendarDays,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    Percent,
    ShieldCheck,
    Users,
    XCircle,
} from 'lucide-react';
import type { ComponentType } from 'react';
import { MetricCard } from '@/components/tools/MetricCard';
import { DataTable } from '@/components/tools/table/main-table';
import type { DataTableServerFilter } from '@/components/tools/table/types';
import { UctPanelCard } from '@/components/tools/uct-panel-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { rateTone } from '@/lib/attendance';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';

interface AttendanceRow {
    id: number;
    date: string;
    status: AttendanceStatus;
    notes: string | null;
    student: { id: number; name: string; matric_no: string | null };
    course: { code: string | null; name: string };
}

interface Props {
    semester: { number: number; name: string; level: string };
    records: {
        data: AttendanceRow[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    summary: {
        records: number;
        present: number;
        late: number;
        absent: number;
        excused: number;
        rate: number | null;
        students: number;
        lecture_days: number;
    };
    course_stats: Array<{
        id: number;
        code: string;
        name: string;
        records: number;
        rate: number | null;
    }>;
    courses: Array<{ id: number; code: string; name: string }>;
    programs: Array<{ id: number; name: string; code: string | null }>;
    filters: {
        course_id: string;
        program_id: string;
        search: string;
        from: string;
        to: string;
        status: string;
        per_page: number;
    };
}

const STATUS: Record<
    AttendanceStatus,
    {
        label: string;
        className: string;
        icon: ComponentType<{ className?: string }>;
    }
> = {
    present: {
        label: 'Present',
        className:
            'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
        icon: CheckCircle2,
    },
    absent: {
        label: 'Absent',
        className:
            'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
        icon: XCircle,
    },
    late: {
        label: 'Late',
        className:
            'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
        icon: Clock,
    },
    excused: {
        label: 'Excused',
        className:
            'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-300',
        icon: ShieldCheck,
    },
};

const formatDate = (date: string) =>
    new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });

export default function AdminAttendanceShow({
    semester,
    records,
    summary,
    course_stats,
    courses,
    programs,
    filters,
}: Props) {
    const base = `/admin/attendance/semesters/${semester.number}`;

    const cleanQuery = (overrides: Record<string, string | number> = {}) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...overrides }).filter(
                ([, value]) => value !== '' && value !== 'all',
            ),
        );

    const visit = (overrides: Record<string, string | number> = {}) =>
        router.get(base, cleanQuery(overrides), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    const columns: ColumnDef<AttendanceRow>[] = [
        {
            id: 'student',
            header: 'Student',
            cell: ({ row }) => (
                <div className="max-w-[240px]">
                    <p className="truncate text-sm font-medium text-foreground">
                        {row.original.student.name}
                    </p>
                    <p className="truncate font-mono text-xs text-muted-foreground">
                        {row.original.student.matric_no ?? '—'}
                    </p>
                </div>
            ),
        },
        {
            accessorKey: 'date',
            header: 'Date',
            cell: ({ row }) => (
                <span className="text-xs font-medium whitespace-nowrap text-foreground">
                    {formatDate(row.original.date)}
                </span>
            ),
        },
        {
            id: 'course',
            header: 'Course',
            cell: ({ row }) => (
                <div className="flex max-w-[260px] items-center gap-1.5">
                    {row.original.course.code && (
                        <Badge
                            variant="outline"
                            className="shrink-0 px-1 py-0 font-mono text-[10px]"
                        >
                            {row.original.course.code}
                        </Badge>
                    )}
                    <span className="truncate text-xs font-medium">
                        {row.original.course.name}
                    </span>
                </div>
            ),
        },
        {
            accessorKey: 'status',
            header: 'Attendance',
            cell: ({ row }) => {
                const status = STATUS[row.original.status] ?? STATUS.present;
                const Icon = status.icon;

                return (
                    <Badge
                        variant="outline"
                        className={cn('gap-1 text-[11px]', status.className)}
                    >
                        <Icon className="h-3 w-3" />
                        {status.label}
                    </Badge>
                );
            },
        },
        {
            accessorKey: 'notes',
            header: 'Notes',
            cell: ({ row }) => (
                <span className="block max-w-[220px] truncate text-xs text-muted-foreground">
                    {row.original.notes || '—'}
                </span>
            ),
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Actions</span>,
            cell: ({ row }) => (
                <div className="flex items-center justify-end">
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-7 px-2 text-xs"
                        asChild
                    >
                        <Link
                            href={`${base}/students/${row.original.student.id}`}
                        >
                            <Eye className="mr-1 h-3.5 w-3.5" />
                            View
                        </Link>
                    </Button>
                </div>
            ),
        },
    ];

    const serverFilters: DataTableServerFilter[] = [
        {
            key: 'status',
            title: 'Attendance',
            options: [
                { label: 'All', value: 'all' },
                { label: 'Present', value: 'present' },
                { label: 'Absent', value: 'absent' },
                { label: 'Late', value: 'late' },
                { label: 'Excused', value: 'excused' },
            ],
            value: filters.status,
        },
        {
            key: 'course_id',
            title: 'Course',
            options: [
                { label: 'All courses', value: 'all' },
                ...courses.map((course) => ({
                    label: `${course.code} — ${course.name}`,
                    value: String(course.id),
                })),
            ],
            value: filters.course_id,
        },
        {
            key: 'program_id',
            title: 'Program',
            options: [
                { label: 'All programs', value: 'all' },
                ...programs.map((program) => ({
                    label: program.name,
                    value: String(program.id),
                })),
            ],
            value: filters.program_id,
        },
    ];

    const exportQuery = new URLSearchParams(
        Object.fromEntries(
            Object.entries(cleanQuery()).filter(
                ([key]) => key !== 'per_page',
            ) as Array<[string, string]>,
        ),
    ).toString();

    return (
        <>
            <Head title={`${semester.name} Attendance`} />

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="flex items-start gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            className="h-8 w-8"
                            asChild
                        >
                            <Link
                                href="/admin/attendance"
                                aria-label="Back to attendance"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-lg font-semibold tracking-tight text-foreground">
                                {semester.name} Attendance
                                <Badge
                                    variant="secondary"
                                    className="ml-2 text-[10px] uppercase"
                                >
                                    {semester.level}
                                </Badge>
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Every attendance record lecturers saved for this
                                semester: who, when, which course, and whether
                                they attended.
                            </p>
                        </div>
                    </div>

                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={`${base}/export${exportQuery ? `?${exportQuery}` : ''}`}
                        >
                            <Download className="mr-1.5 h-4 w-4" />
                            Export CSV
                        </a>
                    </Button>
                </div>

                <div className="grid animate-in grid-cols-2 gap-2 duration-1000 ease-in-out fade-in slide-in-from-top-6 md:gap-4 lg:grid-cols-5">
                    <MetricCard
                        title="Registered Students"
                        value={summary.students}
                        icon={Users}
                        color="primary"
                    />
                    <MetricCard
                        title="Lecture Days"
                        value={summary.lecture_days}
                        icon={CalendarDays}
                        color="info"
                    />
                    <MetricCard
                        title="Present"
                        value={summary.present + summary.late}
                        description={`${summary.late} late`}
                        icon={CheckCircle2}
                        color="success"
                    />
                    <MetricCard
                        title="Absent"
                        value={summary.absent}
                        description={`${summary.excused} excused`}
                        icon={XCircle}
                        color="destructive"
                    />
                    <MetricCard
                        title="Attendance Rate"
                        value={summary.rate !== null ? `${summary.rate}%` : '—'}
                        icon={Percent}
                        color="warning"
                    />
                </div>

                {course_stats.length > 0 && (
                    <UctPanelCard
                        title="Courses in this semester"
                        description="Attendance rate per course. Click a course to filter the list."
                        icon={CalendarDays}
                    >
                        <div className="grid gap-2 pt-1 sm:grid-cols-2 lg:grid-cols-3">
                            {course_stats.map((course) => {
                                const active =
                                    filters.course_id === String(course.id);

                                return (
                                    <button
                                        key={course.id}
                                        type="button"
                                        onClick={() =>
                                            visit({
                                                course_id: active
                                                    ? 'all'
                                                    : course.id,
                                                page: 1,
                                            })
                                        }
                                        className={cn(
                                            'flex items-center justify-between gap-2 rounded border border-border/40 bg-muted/20 px-2.5 py-2 text-left text-xs transition-colors hover:bg-muted/50',
                                            active &&
                                                'border-primary bg-primary/5',
                                        )}
                                    >
                                        <span className="flex min-w-0 items-center gap-1.5">
                                            <Badge
                                                variant="outline"
                                                className="px-1 py-0 font-mono text-[10px]"
                                            >
                                                {course.code}
                                            </Badge>
                                            <span className="truncate font-medium">
                                                {course.name}
                                            </span>
                                        </span>
                                        <span
                                            className={cn(
                                                'font-bold tabular-nums',
                                                rateTone(course.rate).text,
                                            )}
                                        >
                                            {course.rate !== null
                                                ? `${course.rate}%`
                                                : '—'}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </UctPanelCard>
                )}

                <div className="rounded-md border border-border/60 bg-card p-4">
                    <DataTable
                        title="Attendance List"
                        searchTitle="Search student name or matric no…"
                        searchValue={filters.search}
                        onSearchChange={(search) => visit({ search, page: 1 })}
                        columns={columns}
                        data={records.data}
                        pagination={{
                            current_page: records.current_page,
                            last_page: records.last_page,
                            per_page: records.per_page,
                            total: records.total,
                        }}
                        onPageChange={(page) => visit({ page })}
                        onPageSizeChange={(per_page) =>
                            visit({ per_page, page: 1 })
                        }
                        serverFilters={serverFilters}
                        onServerFilterChange={(key, values) =>
                            visit({ [key]: values?.[0] ?? 'all', page: 1 })
                        }
                        onServerFilterClear={() =>
                            router.get(
                                base,
                                {},
                                { preserveState: true, replace: true },
                            )
                        }
                        dateRangeFilter={{
                            start_date: filters.from,
                            end_date: filters.to,
                        }}
                        onDateRangeChange={(range) =>
                            visit({
                                from: range.start_date ?? '',
                                to: range.end_date ?? '',
                                page: 1,
                            })
                        }
                        onRowClick={(row) =>
                            router.visit(
                                `/admin/students/${row.original.student.id}`,
                            )
                        }
                    />
                </div>
            </div>
        </>
    );
}

AdminAttendanceShow.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/admin/dashboard' },
        { title: 'Attendance', href: '/admin/attendance' },
        { title: 'Semester', href: '#' },
    ] satisfies BreadcrumbItem[],
};

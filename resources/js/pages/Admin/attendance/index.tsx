import { Deferred, Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarCheck,
    CalendarDays,
    ClipboardCheck,
    Percent,
    Users,
} from 'lucide-react';
import { MetricCardsSkeleton } from '@/components/tools/metric-cards-skeleton';
import { MetricCard } from '@/components/tools/MetricCard';
import { UctPanelCard } from '@/components/tools/uct-panel-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { rateTone } from '@/lib/attendance';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

export interface AttendanceSemester {
    semester_number: number;
    name: string;
    level: string;
    students_count: number;
    courses_count: number;
    sessions_count: number;
    records_count: number;
    present: number;
    late: number;
    absent: number;
    excused: number;
    rate: number | null;
    last_recorded: string | null;
}

interface Stats {
    total_students: number;
    total_sessions: number;
    total_records: number;
    overall_rate: number | null;
}

interface Props {
    stats?: Stats;
    semesters: AttendanceSemester[];
    programs: Array<{ id: number; name: string; code: string | null }>;
    filters: { program_id: string };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/admin/dashboard' },
    { title: 'Attendance', href: '/admin/attendance' },
];

export default function AdminAttendanceIndex({
    stats,
    semesters = [],
    programs = [],
    filters,
}: Props) {
    const handleProgramChange = (programId: string) => {
        router.get(
            '/admin/attendance',
            programId === 'all' ? {} : { program_id: programId },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Student Attendance" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-lg font-semibold tracking-tight text-foreground">
                            Student Attendance by Semester
                        </h1>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            Pick a semester to see every registered student and
                            the lecture days they attended, as recorded by
                            lecturers.
                        </p>
                    </div>

                    <Select
                        value={filters.program_id || 'all'}
                        onValueChange={handleProgramChange}
                    >
                        <SelectTrigger size="sm" className="w-56">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All programs</SelectItem>
                            {programs.map((program) => (
                                <SelectItem
                                    key={program.id}
                                    value={String(program.id)}
                                >
                                    {program.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <Deferred data="stats" fallback={<MetricCardsSkeleton />}>
                    {stats && (
                        <div className="grid animate-in grid-cols-1 gap-2 duration-1000 ease-in-out fade-in slide-in-from-top-6 sm:grid-cols-2 md:gap-4 lg:grid-cols-4">
                            <MetricCard
                                title="Enrolled Students"
                                value={stats.total_students}
                                icon={Users}
                                color="primary"
                            />
                            <MetricCard
                                title="Lectures Recorded"
                                value={stats.total_sessions}
                                icon={CalendarDays}
                                color="info"
                            />
                            <MetricCard
                                title="Attendance Records"
                                value={stats.total_records.toLocaleString()}
                                icon={ClipboardCheck}
                                color="warning"
                            />
                            <MetricCard
                                title="Overall Attendance"
                                value={
                                    stats.overall_rate !== null
                                        ? `${stats.overall_rate}%`
                                        : '—'
                                }
                                icon={Percent}
                                color="success"
                            />
                        </div>
                    )}
                </Deferred>

                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                    {semesters.map((sem) => {
                        const tone = rateTone(sem.rate);

                        return (
                            <UctPanelCard
                                key={sem.semester_number}
                                title={sem.name}
                                icon={CalendarCheck}
                                badge={
                                    <Badge
                                        variant="secondary"
                                        className="text-[10px] font-semibold uppercase"
                                    >
                                        {sem.level}
                                    </Badge>
                                }
                                description={`${sem.courses_count} courses · ${sem.sessions_count} lectures recorded`}
                                actions={
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="h-7 px-1.5 text-xs text-muted-foreground hover:text-foreground"
                                        asChild
                                    >
                                        <Link
                                            href={`/admin/attendance/semesters/${sem.semester_number}`}
                                            aria-label={`Open ${sem.name} attendance`}
                                        >
                                            <ArrowRight className="h-3.5 w-3.5" />
                                        </Link>
                                    </Button>
                                }
                            >
                                <div className="space-y-3 pt-1">
                                    <div className="space-y-1.5">
                                        <div className="flex items-end justify-between">
                                            <span className="text-[10px] font-semibold text-muted-foreground uppercase">
                                                Attendance rate
                                            </span>
                                            <span
                                                className={cn(
                                                    'text-lg font-bold tabular-nums',
                                                    tone.text,
                                                )}
                                            >
                                                {sem.rate !== null
                                                    ? `${sem.rate}%`
                                                    : '—'}
                                            </span>
                                        </div>
                                        <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className={cn(
                                                    'h-full rounded-full transition-all duration-700',
                                                    tone.bar,
                                                )}
                                                style={{
                                                    width: `${sem.rate ?? 0}%`,
                                                }}
                                            />
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                        <div className="rounded border border-border/40 bg-muted/40 p-2">
                                            <span className="block text-[10px] font-semibold text-muted-foreground uppercase">
                                                Students
                                            </span>
                                            <span className="text-sm font-bold text-foreground">
                                                {sem.students_count}
                                            </span>
                                        </div>
                                        <div className="rounded border border-border/40 bg-muted/40 p-2">
                                            <span className="block text-[10px] font-semibold text-muted-foreground uppercase">
                                                Absences
                                            </span>
                                            <span className="text-sm font-bold text-foreground">
                                                {sem.absent}
                                            </span>
                                        </div>
                                    </div>

                                    <div className="flex items-center justify-between border-t border-border/40 pt-2 text-[11px] text-muted-foreground">
                                        <span>
                                            {sem.last_recorded
                                                ? `Last lecture ${sem.last_recorded}`
                                                : 'No attendance yet'}
                                        </span>
                                        <Link
                                            href={`/admin/attendance/semesters/${sem.semester_number}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            View
                                        </Link>
                                    </div>
                                </div>
                            </UctPanelCard>
                        );
                    })}
                </div>
            </div>
        </>
    );
}

AdminAttendanceIndex.layout = { breadcrumbs };

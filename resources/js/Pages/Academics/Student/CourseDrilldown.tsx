import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface SessionRecord {
  session_id: number;
  session_date: string;
  start_time: string;
  end_time: string;
  session_type: string;
  session_topic: string | null;
  status: 'PRESENT' | 'ABSENT' | 'LATE' | 'EXCUSED';
  remarks: string | null;
  is_makeup: boolean;
}

interface Props {
  student: { id: number; student_number: string; full_name: string };
  delivery: {
    id: number;
    delivery_code: string;
    course?: { code: string; name: string };
  };
  summary: {
    total_conducted: number;
    attended_sessions: number;
    present_count: number;
    absent_count: number;
    late_count: number;
    excused_count: number;
    percentage: number;
    min_required_percentage: number;
    is_defaulter: boolean;
    needed_classes_to_clear: number;
    margin_classes_allowed_to_miss: number;
  };
  history: SessionRecord[];
}

export default function CourseDrilldown({ delivery, summary, history }: Props) {
  return (
    <StudentPortalShell title="Course Attendance History">
      <Head title={`Attendance — ${delivery.course?.code || 'Course'}`} />
      <div className="space-y-6 max-w-5xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <Link
              href="/student/attendance"
              className="text-xs text-primary-600 hover:underline flex items-center gap-1 mb-2"
            >
              &larr; Back to Attendance Overview
            </Link>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
              {delivery.course?.name} ({delivery.course?.code})
            </h1>
            <p className="text-xs text-slate-500 font-mono">Delivery Code: {delivery.delivery_code}</p>
          </div>

          <div className="text-right">
            <div className="text-3xl font-black text-slate-900 dark:text-white">
              {summary.percentage.toFixed(1)}%
            </div>
            <Badge variant={summary.is_defaulter ? 'danger' : 'success'}>
              {summary.is_defaulter ? 'Shortage Alert' : 'Eligible for Exams'}
            </Badge>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <Card className="p-4 text-center bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <div className="text-2xl font-bold text-emerald-600">{summary.present_count}</div>
            <div className="text-xs font-semibold text-slate-500">Present</div>
          </Card>
          <Card className="p-4 text-center bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <div className="text-2xl font-bold text-rose-600">{summary.absent_count}</div>
            <div className="text-xs font-semibold text-slate-500">Absent</div>
          </Card>
          <Card className="p-4 text-center bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <div className="text-2xl font-bold text-amber-600">{summary.late_count}</div>
            <div className="text-xs font-semibold text-slate-500">Late</div>
          </Card>
          <Card className="p-4 text-center bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
            <div className="text-2xl font-bold text-blue-600">{summary.excused_count}</div>
            <div className="text-xs font-semibold text-slate-500">Excused</div>
          </Card>
        </div>

        <Card className="overflow-hidden bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <div className="px-6 py-4 border-b border-slate-200 dark:border-slate-800 font-bold text-sm text-slate-900 dark:text-white">
            Conducted Session Timeline ({history.length} sessions)
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
              <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                <tr>
                  <th className="px-6 py-3">Date & Time</th>
                  <th className="px-6 py-3">Session Type</th>
                  <th className="px-6 py-3">Topic / Diary</th>
                  <th className="px-6 py-3 text-center">Status</th>
                  <th className="px-6 py-3">Remarks</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                {history.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-6 py-8 text-center text-slate-400">
                      No conducted sessions recorded yet for this course.
                    </td>
                  </tr>
                ) : (
                  history.map((s) => (
                    <tr key={s.session_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                      <td className="px-6 py-4">
                        <div className="font-semibold text-slate-900 dark:text-white">
                          {s.session_date}
                        </div>
                        <div className="text-xs text-slate-500 font-mono">
                          {s.start_time.slice(0, 5)} – {s.end_time.slice(0, 5)}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        <Badge variant="neutral">{s.session_type}</Badge>
                        {s.is_makeup && <Badge variant="warning" className="ml-1">Makeup</Badge>}
                      </td>
                      <td className="px-6 py-4 text-xs">
                        {s.session_topic || <span className="text-slate-400 italic">No topic logged</span>}
                      </td>
                      <td className="px-6 py-4 text-center">
                        <Badge
                          variant={
                            s.status === 'PRESENT'
                              ? 'success'
                              : s.status === 'ABSENT'
                              ? 'danger'
                              : s.status === 'LATE'
                              ? 'warning'
                              : 'brand'
                          }
                        >
                          {s.status}
                        </Badge>
                      </td>
                      <td className="px-6 py-4 text-xs text-slate-500">
                        {s.remarks || '—'}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </StudentPortalShell>
  );
}

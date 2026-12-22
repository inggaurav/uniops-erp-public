import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface StudentRosterItem {
  student_id: number;
  student_number: string;
  full_name: string;
  status: 'PRESENT' | 'ABSENT' | 'LATE' | 'EXCUSED';
  remarks: string | null;
  record_id?: number;
}

interface Props {
  session: {
    id: number;
    uuid: string;
    session_date: string;
    start_time: string;
    end_time: string;
    session_type: string;
    session_topic: string | null;
    status: string;
    total_enrolled: number;
    is_makeup: boolean;
    course_delivery?: {
      id: number;
      delivery_code: string;
      course?: { code: string; name: string };
    };
    room?: { code: string; name: string };
  };
  roster: StudentRosterItem[];
}

export default function MarkAttendance({ session, roster: initialRoster }: Props) {
  const [roster, setRoster] = useState<StudentRosterItem[]>(initialRoster);
  const [topic, setTopic] = useState(session.session_topic || '');
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  const isFinalized = session.status === 'FINALIZED';

  const setAllStatus = (status: 'PRESENT' | 'ABSENT') => {
    if (isFinalized) return;
    setRoster(roster.map((s) => ({ ...s, status })));
  };

  const toggleStatus = (studentId: number) => {
    if (isFinalized) return;
    setRoster(
      roster.map((s) => {
        if (s.student_id !== studentId) return s;
        const nextStatus: Record<string, 'PRESENT' | 'ABSENT' | 'LATE' | 'EXCUSED'> = {
          PRESENT: 'ABSENT',
          ABSENT: 'LATE',
          LATE: 'EXCUSED',
          EXCUSED: 'PRESENT',
        };
        return { ...s, status: nextStatus[s.status] || 'PRESENT' };
      })
    );
  };

  const handleSave = async (andFinalize = false) => {
    setSaving(true);
    setMessage(null);

    try {
      const res = await fetch(`/api/v1/uniops/academics/sessions/${session.id}/mark`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          records: roster.map((r) => ({
            student_id: r.student_id,
            status: r.status,
            remarks: r.remarks,
          })),
        }),
      });

      if (!res.ok) {
        throw new Error('Failed to save attendance records.');
      }

      if (andFinalize) {
        const finRes = await fetch(`/api/v1/uniops/academics/sessions/${session.id}/finalize`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });
        if (!finRes.ok) throw new Error('Failed to finalize session.');
      }

      setMessage(andFinalize ? 'Attendance finalized and locked successfully.' : 'Attendance saved successfully.');
      router.reload();
    } catch (err: any) {
      setMessage(err.message || 'An error occurred.');
    } finally {
      setSaving(false);
    }
  };

  const presentCount = roster.filter((r) => r.status === 'PRESENT').length;
  const absentCount = roster.filter((r) => r.status === 'ABSENT').length;
  const lateCount = roster.filter((r) => r.status === 'LATE').length;
  const excusedCount = roster.filter((r) => r.status === 'EXCUSED').length;

  return (
    <AppShell title="Mark Attendance">
      <Head title={`Attendance — ${session.course_delivery?.course?.code || 'Session'}`} />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <div className="flex items-center gap-2">
              <Link href="/academics/sessions" className="text-xs text-primary-600 hover:underline">
                &larr; Back to Sessions
              </Link>
              <Badge variant={isFinalized ? 'success' : 'warning'}>{session.status}</Badge>
            </div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white mt-1">
              {session.course_delivery?.course?.name} ({session.course_delivery?.course?.code})
            </h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              {session.session_date} | {session.start_time.slice(0, 5)} – {session.end_time.slice(0, 5)} | Room:{' '}
              {session.room?.code || 'N/A'}
            </p>
          </div>

          {!isFinalized && (
            <div className="flex gap-2">
              <Button variant="outline" onClick={() => setAllStatus('PRESENT')} disabled={saving}>
                All Present
              </Button>
              <Button variant="outline" onClick={() => setAllStatus('ABSENT')} disabled={saving}>
                All Absent
              </Button>
              <Button variant="primary" onClick={() => handleSave(false)} disabled={saving}>
                Save Roster
              </Button>
              <Button variant="danger" onClick={() => handleSave(true)} disabled={saving}>
                Finalize & Lock
              </Button>
            </div>
          )}
        </div>

        {message && (
          <div className="p-4 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-sm">
            {message}
          </div>
        )}

        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <Card className="p-4 text-center border border-emerald-200 dark:border-emerald-800 bg-emerald-50/50 dark:bg-emerald-950/20">
            <div className="text-2xl font-bold text-emerald-600">{presentCount}</div>
            <div className="text-xs font-semibold text-emerald-700 dark:text-emerald-400">Present</div>
          </Card>
          <Card className="p-4 text-center border border-rose-200 dark:border-rose-800 bg-rose-50/50 dark:bg-rose-950/20">
            <div className="text-2xl font-bold text-rose-600">{absentCount}</div>
            <div className="text-xs font-semibold text-rose-700 dark:text-rose-400">Absent</div>
          </Card>
          <Card className="p-4 text-center border border-amber-200 dark:border-amber-800 bg-amber-50/50 dark:bg-amber-950/20">
            <div className="text-2xl font-bold text-amber-600">{lateCount}</div>
            <div className="text-xs font-semibold text-amber-700 dark:text-amber-400">Late</div>
          </Card>
          <Card className="p-4 text-center border border-blue-200 dark:border-blue-800 bg-blue-50/50 dark:bg-blue-950/20">
            <div className="text-2xl font-bold text-blue-600">{excusedCount}</div>
            <div className="text-xs font-semibold text-blue-700 dark:text-blue-400">Excused</div>
          </Card>
        </div>

        <Card className="overflow-hidden bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
              <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                <tr>
                  <th className="px-6 py-3">#</th>
                  <th className="px-6 py-3">Student Number</th>
                  <th className="px-6 py-3">Full Name</th>
                  <th className="px-6 py-3 text-center">Status</th>
                  <th className="px-6 py-3">Remarks</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                {roster.map((student, idx) => (
                  <tr key={student.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                    <td className="px-6 py-4 text-slate-400 text-xs font-mono">{idx + 1}</td>
                    <td className="px-6 py-4 font-mono text-xs font-semibold text-slate-900 dark:text-white">
                      {student.student_number}
                    </td>
                    <td className="px-6 py-4 font-medium text-slate-900 dark:text-white">
                      {student.full_name}
                    </td>
                    <td className="px-6 py-4 text-center">
                      <button
                        type="button"
                        disabled={isFinalized}
                        onClick={() => toggleStatus(student.student_id)}
                        className={`px-4 py-1.5 rounded-full text-xs font-bold transition-all shadow-sm ${
                          student.status === 'PRESENT'
                            ? 'bg-emerald-600 text-white hover:bg-emerald-700'
                            : student.status === 'ABSENT'
                            ? 'bg-rose-600 text-white hover:bg-rose-700'
                            : student.status === 'LATE'
                            ? 'bg-amber-500 text-white hover:bg-amber-600'
                            : 'bg-blue-600 text-white hover:bg-blue-700'
                        } ${isFinalized ? 'cursor-not-allowed opacity-80' : 'cursor-pointer'}`}
                      >
                        {student.status}
                      </button>
                    </td>
                    <td className="px-6 py-4">
                      <input
                        type="text"
                        disabled={isFinalized}
                        placeholder="Optional remarks..."
                        value={student.remarks || ''}
                        onChange={(e) => {
                          const val = e.target.value;
                          setRoster(
                            roster.map((s) =>
                              s.student_id === student.student_id ? { ...s, remarks: val } : s
                            )
                          );
                        }}
                        className="text-xs w-full rounded border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                      />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </AppShell>
  );
}

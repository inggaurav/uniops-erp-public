import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface Props {
  sessions: {
    data: Array<{
      id: number;
      uuid: string;
      session_date: string;
      start_time: string;
      end_time: string;
      session_type: string;
      session_topic: string | null;
      status: string;
      total_enrolled: number;
      total_present: number;
      total_absent: number;
      is_makeup: boolean;
      course_delivery?: {
        id: number;
        delivery_code: string;
        course?: { code: string; name: string };
      };
      room?: { id: number; code: string; name: string };
    }>;
    links: any[];
    total: number;
  };
  filters: {
    campus_id?: string;
    course_delivery_id?: string;
    session_date?: string;
    status?: string;
  };
  campuses: Array<{ id: number; name: string; code: string }>;
  deliveries: Array<{ id: number; delivery_code: string; section_code: string }>;
}

export default function FacultySessionsIndex({ sessions, filters, deliveries }: Props) {
  const [sessionDate, setSessionDate] = useState(filters.session_date || '');
  const [deliveryId, setDeliveryId] = useState(filters.course_delivery_id || '');

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/academics/sessions', {
      session_date: sessionDate || undefined,
      course_delivery_id: deliveryId || undefined,
    }, { preserveState: true });
  };

  return (
    <AppShell title="Faculty Class Sessions">
      <Head title="Class Sessions & Attendance — Faculty" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Teaching Sessions & Attendance</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Mark attendance rosters, log lecture diaries, and finalize conducted teaching sessions.
            </p>
          </div>
        </div>

        <Card className="p-4 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
              <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Session Date
              </label>
              <input
                type="date"
                value={sessionDate}
                onChange={(e) => setSessionDate(e.target.value)}
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Course Delivery
              </label>
              <select
                value={deliveryId}
                onChange={(e) => setDeliveryId(e.target.value)}
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
              >
                <option value="">All Course Deliveries</option>
                {deliveries.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.delivery_code} ({d.section_code || 'Main'})
                  </option>
                ))}
              </select>
            </div>
            <div className="flex gap-2">
              <Button type="submit" variant="primary">Filter</Button>
              <Button
                type="button"
                variant="outline"
                onClick={() => {
                  setSessionDate('');
                  setDeliveryId('');
                  router.get('/academics/sessions');
                }}
              >
                Reset
              </Button>
            </div>
          </form>
        </Card>

        <Card className="overflow-hidden bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
              <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                <tr>
                  <th className="px-6 py-3">Date & Time</th>
                  <th className="px-6 py-3">Course</th>
                  <th className="px-6 py-3">Type & Venue</th>
                  <th className="px-6 py-3">Status</th>
                  <th className="px-6 py-3">Attendance Stats</th>
                  <th className="px-6 py-3 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                {sessions.data.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-6 py-8 text-center text-slate-400">
                      No teaching sessions found for the selected date or filter.
                    </td>
                  </tr>
                ) : (
                  sessions.data.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                      <td className="px-6 py-4">
                        <div className="font-semibold text-slate-900 dark:text-white">
                          {item.session_date}
                        </div>
                        <div className="text-xs text-slate-500 font-mono">
                          {item.start_time.slice(0, 5)} – {item.end_time.slice(0, 5)}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        <div className="font-medium text-slate-900 dark:text-white">
                          {item.course_delivery?.course?.name || 'N/A'}
                        </div>
                        <div className="text-xs text-slate-500 font-mono">
                          {item.course_delivery?.course?.code || item.course_delivery?.delivery_code}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        <div className="flex items-center gap-2">
                          <Badge variant="neutral">{item.session_type}</Badge>
                          {item.is_makeup && <Badge variant="warning">Makeup</Badge>}
                        </div>
                        <div className="text-xs text-slate-500 mt-1">
                          Room: {item.room?.code || 'Not assigned'}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        <Badge
                          variant={
                            item.status === 'FINALIZED'
                              ? 'success'
                              : item.status === 'CONDUCTED'
                              ? 'brand'
                              : 'neutral'
                          }
                        >
                          {item.status}
                        </Badge>
                      </td>
                      <td className="px-6 py-4 text-xs">
                        <span className="text-emerald-600 font-semibold">{item.total_present} P</span> /{' '}
                        <span className="text-rose-600 font-semibold">{item.total_absent} A</span>{' '}
                        <span className="text-slate-400">({item.total_enrolled} enrolled)</span>
                      </td>
                      <td className="px-6 py-4 text-right">
                        <Link href={`/academics/sessions/${item.id}/mark`}>
                          <Button variant="primary" size="sm">
                            {item.status === 'FINALIZED' ? 'View Roster' : 'Mark Attendance'}
                          </Button>
                        </Link>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </AppShell>
  );
}

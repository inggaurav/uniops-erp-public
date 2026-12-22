import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface Props {
  enrolments: {
    data: Array<{
      id: number;
      uuid: string;
      enrolment_type: string;
      status: string;
      enrolled_at: string;
      student?: { id: number; student_number: string; full_name: string };
      course?: { id: number; code: string; name: string };
      course_delivery?: { id: number; delivery_code: string; section_code: string };
      regulation_term?: { id: number; name: string };
    }>;
    links: any[];
    total: number;
  };
  filters: {
    campus_id?: string;
    course_delivery_id?: string;
    student_id?: string;
    status?: string;
  };
  campuses: Array<{ id: number; name: string; code: string }>;
  deliveries: Array<{ id: number; delivery_code: string; section_code: string }>;
}

export default function EnrolmentsIndex({ enrolments, filters, campuses, deliveries }: Props) {
  const [deliveryId, setDeliveryId] = useState(filters.course_delivery_id || '');
  const [status, setStatus] = useState(filters.status || '');

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/academics/enrolments', {
      course_delivery_id: deliveryId || undefined,
      status: status || undefined,
    }, { preserveState: true });
  };

  return (
    <AppShell title="Course Enrolments">
      <Head title="Course Enrolments — Academics" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Student Course Enrolments</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Manage student registrations, section allocations, and backlog course enrolments.
            </p>
          </div>
        </div>

        <Card className="p-4 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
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
            <div>
              <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Status
              </label>
              <select
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
              >
                <option value="">All Statuses</option>
                <option value="ENROLLED">Enrolled</option>
                <option value="DROPPED">Dropped</option>
                <option value="WITHDRAWN">Withdrawn</option>
                <option value="COMPLETED">Completed</option>
              </select>
            </div>
            <div className="flex gap-2">
              <Button type="submit" variant="primary">Filter</Button>
              <Button
                type="button"
                variant="outline"
                onClick={() => {
                  setDeliveryId('');
                  setStatus('');
                  router.get('/academics/enrolments');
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
                  <th className="px-6 py-3">Student</th>
                  <th className="px-6 py-3">Course</th>
                  <th className="px-6 py-3">Delivery Code</th>
                  <th className="px-6 py-3">Enrolment Type</th>
                  <th className="px-6 py-3">Status</th>
                  <th className="px-6 py-3">Enrolled At</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                {enrolments.data.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="px-6 py-8 text-center text-slate-400">
                      No course enrolments found matching your query.
                    </td>
                  </tr>
                ) : (
                  enrolments.data.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                      <td className="px-6 py-4">
                        <div className="font-medium text-slate-900 dark:text-white">
                          {item.student?.full_name || 'N/A'}
                        </div>
                        <div className="text-xs text-slate-500 font-mono">
                          {item.student?.student_number || 'N/A'}
                        </div>
                      </td>
                      <td className="px-6 py-4">
                        <div className="font-medium text-slate-900 dark:text-white">
                          {item.course?.name || 'N/A'}
                        </div>
                        <div className="text-xs text-slate-500 font-mono">
                          {item.course?.code || 'N/A'}
                        </div>
                      </td>
                      <td className="px-6 py-4 font-mono text-xs">
                        {item.course_delivery?.delivery_code || 'N/A'}
                      </td>
                      <td className="px-6 py-4">
                        <Badge variant="neutral">{item.enrolment_type}</Badge>
                      </td>
                      <td className="px-6 py-4">
                        <Badge
                          variant={item.status === 'ENROLLED' ? 'success' : item.status === 'DROPPED' ? 'danger' : 'neutral'}
                        >
                          {item.status}
                        </Badge>
                      </td>
                      <td className="px-6 py-4 text-xs text-slate-500">
                        {item.enrolled_at ? new Date(item.enrolled_at).toLocaleDateString() : 'N/A'}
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

import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface Defaulter {
  student_id: number;
  student_number: string;
  full_name: string;
  total_conducted: number;
  attended_sessions: number;
  percentage: number;
  needed_classes: number;
}

interface Props {
  defaulters: Defaulter[];
  selectedDelivery: {
    id: number;
    delivery_code: string;
    course?: { code: string; name: string };
  } | null;
  filters: {
    course_delivery_id?: string;
    campus_id?: string;
  };
  deliveries: Array<{ id: number; delivery_code: string; section_code: string }>;
}

export default function AttendanceSummary({ defaulters, selectedDelivery, filters, deliveries }: Props) {
  const [deliveryId, setDeliveryId] = useState(filters.course_delivery_id || '');

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/academics/reports', {
      course_delivery_id: deliveryId || undefined,
    }, { preserveState: true });
  };

  return (
    <AppShell title="Attendance Reports">
      <Head title="Attendance Reports & Defaulters" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Attendance Summary & Defaulter Tracking</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Audit course-level attendance distribution and generate examination shortage notices.
            </p>
          </div>
        </div>

        <Card className="p-4 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
              <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                Select Course Delivery
              </label>
              <select
                value={deliveryId}
                onChange={(e) => setDeliveryId(e.target.value)}
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
              >
                <option value="">Select a Course Delivery...</option>
                {deliveries.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.delivery_code} ({d.section_code || 'Main'})
                  </option>
                ))}
              </select>
            </div>
            <div className="flex gap-2">
              <Button type="submit" variant="primary">Load Report</Button>
            </div>
          </form>
        </Card>

        {selectedDelivery && (
          <Card className="p-6 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
            <div className="flex justify-between items-center mb-4">
              <div>
                <h2 className="text-lg font-bold text-slate-900 dark:text-white">
                  {selectedDelivery.course?.name} ({selectedDelivery.course?.code})
                </h2>
                <p className="text-xs text-slate-500 font-mono">Delivery Code: {selectedDelivery.delivery_code}</p>
              </div>
              <Badge variant={defaulters.length > 0 ? 'danger' : 'success'}>
                {defaulters.length} Defaulters Detected (&lt; 75%)
              </Badge>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm text-slate-600 dark:text-slate-300">
                <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                  <tr>
                    <th className="px-6 py-3">Student Number</th>
                    <th className="px-6 py-3">Full Name</th>
                    <th className="px-6 py-3 text-center">Conducted</th>
                    <th className="px-6 py-3 text-center">Attended</th>
                    <th className="px-6 py-3 text-center">Percentage</th>
                    <th className="px-6 py-3 text-center">Classes Needed to Clear</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                  {defaulters.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="px-6 py-8 text-center text-emerald-600 font-medium">
                        All enrolled students satisfy the minimum attendance threshold!
                      </td>
                    </tr>
                  ) : (
                    defaulters.map((d) => (
                      <tr key={d.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                        <td className="px-6 py-4 font-mono text-xs font-semibold text-slate-900 dark:text-white">
                          {d.student_number}
                        </td>
                        <td className="px-6 py-4 font-medium text-slate-900 dark:text-white">
                          {d.full_name}
                        </td>
                        <td className="px-6 py-4 text-center">{d.total_conducted}</td>
                        <td className="px-6 py-4 text-center">{d.attended_sessions}</td>
                        <td className="px-6 py-4 text-center">
                          <span className="px-2 py-1 rounded text-xs font-bold bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-400">
                            {d.percentage.toFixed(1)}%
                          </span>
                        </td>
                        <td className="px-6 py-4 text-center font-bold text-amber-600">
                          +{d.needed_classes} classes
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </Card>
        )}
      </div>
    </AppShell>
  );
}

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
      session_code: string;
      session_name: string;
      session_type: string;
      academic_year: string;
      start_date: string;
      end_date: string;
      status: string;
      course_exams_count?: number;
    }>;
    links: any[];
    total: number;
  };
  filters: {
    campus_id?: string;
    academic_year?: string;
    status?: string;
  };
}

export default function ExamSessionsIndex({ sessions, filters }: Props) {
  const [academicYear, setAcademicYear] = useState(filters.academic_year || '');
  const [status, setStatus] = useState(filters.status || '');

  const handleFilter = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/examinations/sessions', {
      academic_year: academicYear || undefined,
      status: status || undefined,
    }, { preserveState: true });
  };

  const getStatusBadge = (st: string) => {
    switch (st) {
      case 'PUBLISHED':
        return <Badge variant="success">Published</Badge>;
      case 'FINALIZED':
        return <Badge variant="brand">Finalized</Badge>;
      case 'ONGOING':
        return <Badge variant="warning">Ongoing</Badge>;
      case 'SCHEDULED':
        return <Badge variant="info">Scheduled</Badge>;
      default:
        return <Badge variant="neutral">{st}</Badge>;
    }
  };

  return (
    <AppShell title="Examination Sessions">
      <Head title="Exam Sessions — UniOps ERP" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Examination Sessions</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Manage semester and annual examination sessions, scheduling, and publication cycles.
            </p>
          </div>
        </div>

        <Card className="p-4 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800">
          <form onSubmit={handleFilter} className="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
              <label className="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase mb-1">
                Academic Year
              </label>
              <input
                type="text"
                value={academicYear}
                onChange={(e) => setAcademicYear(e.target.value)}
                placeholder="e.g. 2026-2027"
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase mb-1">
                Status
              </label>
              <select
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-white"
              >
                <option value="">All Statuses</option>
                <option value="DRAFT">Draft</option>
                <option value="SCHEDULED">Scheduled</option>
                <option value="REGISTRATION_OPEN">Registration Open</option>
                <option value="REGISTRATION_CLOSED">Registration Closed</option>
                <option value="ONGOING">Ongoing</option>
                <option value="EVALUATION">Evaluation</option>
                <option value="FINALIZED">Finalized</option>
                <option value="PUBLISHED">Published</option>
              </select>
            </div>
            <div>
              <Button type="submit" variant="primary" className="w-full">
                Filter Sessions
              </Button>
            </div>
          </form>
        </Card>

        <div className="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700 uppercase text-xs">
              <tr>
                <th className="px-6 py-3">Session Code</th>
                <th className="px-6 py-3">Session Name</th>
                <th className="px-6 py-3">Type</th>
                <th className="px-6 py-3">Academic Year</th>
                <th className="px-6 py-3">Period</th>
                <th className="px-6 py-3">Status</th>
                <th className="px-6 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {sessions.data.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-6 py-8 text-center text-slate-500">
                    No examination sessions found matching criteria.
                  </td>
                </tr>
              ) : (
                sessions.data.map((sess) => (
                  <tr key={sess.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                    <td className="px-6 py-4 font-mono font-medium text-slate-900 dark:text-white">
                      {sess.session_code}
                    </td>
                    <td className="px-6 py-4 font-medium text-slate-800 dark:text-slate-200">
                      {sess.session_name}
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {sess.session_type}
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {sess.academic_year}
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {sess.start_date} to {sess.end_date}
                    </td>
                    <td className="px-6 py-4">
                      {getStatusBadge(sess.status)}
                    </td>
                    <td className="px-6 py-4 text-right space-x-2">
                      <Link
                        href={`/examinations/sessions/${sess.id}/registrations`}
                        className="text-xs text-blue-600 hover:underline dark:text-blue-400"
                      >
                        Registrations
                      </Link>
                      <span className="text-slate-300">|</span>
                      <Link
                        href={`/examinations/sessions/${sess.id}/results`}
                        className="text-xs text-indigo-600 hover:underline dark:text-indigo-400"
                      >
                        Results
                      </Link>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </AppShell>
  );
}

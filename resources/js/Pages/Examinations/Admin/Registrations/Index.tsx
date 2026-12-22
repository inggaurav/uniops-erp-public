import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Props {
  session: {
    id: number;
    session_name: string;
    session_code: string;
  };
  registrations: {
    data: Array<{
      id: number;
      student_id: number;
      anonymous_roll_number: string | null;
      hall_ticket_number: string | null;
      attempt_type: string;
      status: string;
      is_hall_ticket_issued: boolean;
      course_exam?: {
        course?: { code: string; name: string };
        exam_date: string;
      };
    }>;
    total: number;
  };
}

export default function ExamRegistrationsIndex({ session, registrations }: Props) {
  return (
    <AppShell title={`Registrations — ${session.session_name}`}>
      <Head title="Exam Registrations — UniOps ERP" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Exam Registrations</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Session: {session.session_name} ({session.session_code})
            </p>
          </div>
        </div>

        <div className="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700 uppercase text-xs">
              <tr>
                <th className="px-6 py-3">Student ID</th>
                <th className="px-6 py-3">Anonymous Roll</th>
                <th className="px-6 py-3">Course</th>
                <th className="px-6 py-3">Attempt</th>
                <th className="px-6 py-3">Status</th>
                <th className="px-6 py-3">Hall Ticket</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {registrations.data.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-6 py-8 text-center text-slate-500">
                    No student registrations found for this session.
                  </td>
                </tr>
              ) : (
                registrations.data.map((reg) => (
                  <tr key={reg.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                    <td className="px-6 py-4 font-mono font-medium text-slate-900 dark:text-white">
                      #{reg.student_id}
                    </td>
                    <td className="px-6 py-4 font-mono text-slate-700 dark:text-slate-300">
                      {reg.anonymous_roll_number || '—'}
                    </td>
                    <td className="px-6 py-4 text-slate-800 dark:text-slate-200">
                      {reg.course_exam?.course?.name} ({reg.course_exam?.course?.code})
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {reg.attempt_type}
                    </td>
                    <td className="px-6 py-4">
                      <Badge variant={reg.status === 'ELIGIBLE' || reg.status === 'REGISTERED' ? 'success' : 'danger'}>
                        {reg.status}
                      </Badge>
                    </td>
                    <td className="px-6 py-4 font-mono text-xs">
                      {reg.is_hall_ticket_issued ? (
                        <span className="text-green-600 dark:text-green-400 font-semibold">
                          {reg.hall_ticket_number}
                        </span>
                      ) : (
                        <span className="text-slate-400">Not Issued</span>
                      )}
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

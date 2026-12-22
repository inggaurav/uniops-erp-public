import React from 'react';
import { Head } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface ResultItem {
  id: number;
  total_scaled_marks: number;
  grade_letter: string;
  grade_points: number;
  credits_earned: number;
  is_pass: boolean;
  course_exam?: {
    exam_date: string;
    course?: { code: string; name: string };
    exam_session?: { session_name: string };
  };
}

interface RegistrationItem {
  id: number;
  is_hall_ticket_issued: boolean;
  hall_ticket_number: string | null;
  course_exam?: {
    exam_date: string;
    course?: { code: string; name: string };
  };
}

interface Props {
  results: ResultItem[];
  registrations: RegistrationItem[];
}

export default function StudentExamResults({ results, registrations }: Props) {
  return (
    <AppShell title="Student Examination Portal">
      <Head title="Exam Results & Hall Tickets — Student Portal" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Examination Portal</h1>
          <p className="text-sm text-slate-500 dark:text-slate-400">
            View your published semester grade cards, official results, and download examination hall tickets.
          </p>
        </div>

        {/* Hall Tickets Section */}
        <Card className="p-5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
          <h3 className="text-base font-bold text-slate-900 dark:text-white">Upcoming Examinations & Hall Tickets</h3>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {registrations.filter(r => r.is_hall_ticket_issued).length === 0 ? (
              <p className="text-sm text-slate-500 col-span-2">No active hall tickets issued.</p>
            ) : (
              registrations.filter(r => r.is_hall_ticket_issued).map(reg => (
                <div key={reg.id} className="p-4 border rounded-lg border-emerald-200 bg-emerald-50/30 dark:bg-emerald-950/20 flex justify-between items-center">
                  <div>
                    <h4 className="font-semibold text-slate-900 dark:text-white text-sm">
                      {reg.course_exam?.course?.name} ({reg.course_exam?.course?.code})
                    </h4>
                    <p className="text-xs text-slate-500">Exam Date: {reg.course_exam?.exam_date}</p>
                    <p className="text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">
                      Ticket #{reg.hall_ticket_number}
                    </p>
                  </div>
                  <Badge variant="success">Issued</Badge>
                </div>
              ))
            )}
          </div>
        </Card>

        {/* Published Results Section */}
        <div className="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
          <div className="p-4 border-b border-slate-200 dark:border-slate-800 font-bold text-slate-900 dark:text-white">
            Published Grade Cards
          </div>
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700 uppercase text-xs">
              <tr>
                <th className="px-6 py-3">Course</th>
                <th className="px-6 py-3">Session</th>
                <th className="px-6 py-3">Marks</th>
                <th className="px-6 py-3">Grade</th>
                <th className="px-6 py-3">Points</th>
                <th className="px-6 py-3">Credits</th>
                <th className="px-6 py-3">Outcome</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {results.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-6 py-8 text-center text-slate-500">
                    No published results available at this time.
                  </td>
                </tr>
              ) : (
                results.map(res => (
                  <tr key={res.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                    <td className="px-6 py-4 font-medium text-slate-900 dark:text-white">
                      {res.course_exam?.course?.name} ({res.course_exam?.course?.code})
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {res.course_exam?.exam_session?.session_name}
                    </td>
                    <td className="px-6 py-4 font-semibold text-slate-900 dark:text-white">
                      {res.total_scaled_marks}
                    </td>
                    <td className="px-6 py-4 font-bold text-slate-900 dark:text-white">
                      {res.grade_letter}
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {res.grade_points}
                    </td>
                    <td className="px-6 py-4 text-slate-600 dark:text-slate-400">
                      {res.credits_earned}
                    </td>
                    <td className="px-6 py-4">
                      <Badge variant={res.is_pass ? 'success' : 'danger'}>
                        {res.is_pass ? 'PASS' : 'FAIL'}
                      </Badge>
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

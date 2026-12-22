import React from 'react';
import { Head } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Props {
  session: {
    id: number;
    session_name: string;
    session_code: string;
  };
  results: {
    data: Array<{
      id: number;
      student_id: number;
      total_scaled_marks: number;
      grade_letter: string;
      grade_points: number;
      credits_earned: number;
      is_pass: boolean;
      status: string;
      course_exam?: {
        course?: { code: string; name: string };
      };
    }>;
    total: number;
  };
}

export default function ExamResultsIndex({ session, results }: Props) {
  return (
    <AppShell title={`Results — ${session.session_name}`}>
      <Head title="Course Results — UniOps ERP" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Examination Results</h1>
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
                <th className="px-6 py-3">Course</th>
                <th className="px-6 py-3">Total Marks</th>
                <th className="px-6 py-3">Grade</th>
                <th className="px-6 py-3">Grade Points</th>
                <th className="px-6 py-3">Credits</th>
                <th className="px-6 py-3">Result</th>
                <th className="px-6 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {results.data.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-6 py-8 text-center text-slate-500">
                    No results computed yet for this examination session.
                  </td>
                </tr>
              ) : (
                results.data.map((res) => (
                  <tr key={res.id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                    <td className="px-6 py-4 font-mono font-medium text-slate-900 dark:text-white">
                      #{res.student_id}
                    </td>
                    <td className="px-6 py-4 text-slate-800 dark:text-slate-200">
                      {res.course_exam?.course?.name} ({res.course_exam?.course?.code})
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
                    <td className="px-6 py-4">
                      <Badge variant={res.status === 'PUBLISHED' ? 'success' : 'info'}>
                        {res.status}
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

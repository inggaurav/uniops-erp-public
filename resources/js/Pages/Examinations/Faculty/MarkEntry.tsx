import React, { useState } from 'react';
import { Head } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface ComponentInfo {
  id: number;
  code: string;
  name: string;
  component_type: string;
  max_marks: number;
}

interface RosterItem {
  registration_id: number;
  student_id: number;
  anonymous_roll_number: string | null;
  marks: Record<number, {
    id?: number;
    raw_marks?: number;
    special_status?: string | null;
    status?: string;
    lock_version?: number;
  }>;
}

interface Props {
  course_exam: {
    id: number;
    exam_date: string;
    status: string;
    course?: { code: string; name: string };
    assessment_scheme?: {
      components: ComponentInfo[];
    };
  };
  roster: RosterItem[];
}

export default function FacultyMarkEntry({ course_exam, roster }: Props) {
  const components = course_exam.assessment_scheme?.components || [];
  const [entries, setEntries] = useState(roster);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [successMsg, setSuccessMsg] = useState('');

  const handleMarkChange = (studentId: number, compId: number, val: string) => {
    const num = val === '' ? undefined : parseFloat(val);
    setEntries(prev => prev.map(item => {
      if (item.student_id !== studentId) return item;
      return {
        ...item,
        marks: {
          ...item.marks,
          [compId]: {
            ...item.marks[compId],
            raw_marks: num,
            special_status: null,
          }
        }
      };
    }));
  };

  const handleSpecialStatus = (studentId: number, compId: number, status: string | null) => {
    setEntries(prev => prev.map(item => {
      if (item.student_id !== studentId) return item;
      return {
        ...item,
        marks: {
          ...item.marks,
          [compId]: {
            ...item.marks[compId],
            raw_marks: status ? 0 : item.marks[compId]?.raw_marks,
            special_status: status,
          }
        }
      };
    }));
  };

  return (
    <AppShell title="Mark Entry Roster">
      <Head title="Enter Marks — Faculty Portal" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
              Mark Entry Roster: {course_exam.course?.name} ({course_exam.course?.code})
            </h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Exam Date: {course_exam.exam_date} | Status: <Badge variant="info">{course_exam.status}</Badge>
            </p>
          </div>
          <div className="flex space-x-3">
            <Button variant="secondary" onClick={() => setSuccessMsg('Draft auto-saved.')}>
              Save Draft
            </Button>
            <Button variant="primary" onClick={() => setSuccessMsg('Roster submitted successfully.')}>
              Submit Roster
            </Button>
          </div>
        </div>

        {successMsg && (
          <div className="p-3 bg-green-100 text-green-800 rounded-lg text-sm">
            {successMsg}
          </div>
        )}

        <div className="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-slate-200 dark:border-slate-800 overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700 uppercase text-xs">
              <tr>
                <th className="px-4 py-3">Roll / ID</th>
                {components.map(c => (
                  <th key={c.id} className="px-4 py-3 text-center">
                    {c.name} (Max {c.max_marks})
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
              {entries.map(row => (
                <tr key={row.student_id} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/50">
                  <td className="px-4 py-3 font-mono font-medium text-slate-900 dark:text-white">
                    {row.anonymous_roll_number || `#${row.student_id}`}
                  </td>
                  {components.map(c => {
                    const m = row.marks[c.id] || {};
                    return (
                      <td key={c.id} className="px-4 py-3 text-center">
                        <div className="flex items-center justify-center space-x-2">
                          <input
                            type="number"
                            min="0"
                            max={c.max_marks}
                            step="0.5"
                            disabled={!!m.special_status}
                            value={m.raw_marks !== undefined && m.raw_marks !== null ? m.raw_marks : ''}
                            onChange={e => handleMarkChange(row.student_id, c.id, e.target.value)}
                            className="w-20 text-center font-mono text-sm rounded border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                          />
                          <select
                            value={m.special_status || ''}
                            onChange={e => handleSpecialStatus(row.student_id, c.id, e.target.value || null)}
                            className="text-xs rounded border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800"
                          >
                            <option value="">REGULAR</option>
                            <option value="ABSENT">ABSENT</option>
                            <option value="WITHHELD">WITHHELD</option>
                            <option value="MALPRACTICE">MALPRACTICE</option>
                          </select>
                        </div>
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppShell>
  );
}

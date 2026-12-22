import React from 'react';
import { usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Term { id: number; term_sequence: number; label: string | null; }
interface Course { id: number; code: string; title: string; credits: number; course_type: string; }

interface Props {
  student: any;
  program: any | null;
  regulation: any | null;
  terms: Term[];
  courses: Course[];
}

export default function MyProgram() {
  const { student, program, regulation, terms, courses } = usePage<any>().props as Props;

  const totalCredits = (courses ?? []).reduce((sum, c) => sum + (c.credits ?? 0), 0);

  return (
    <StudentPortalShell title="My Program">
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-foreground">My Program</h1>
        <p className="text-sm text-muted-foreground">Program, regulation and course catalogue for your enrollment.</p>
      </div>

      {/* Program summary */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
        <Card level={0} className="p-5">
          <div className="text-xs uppercase text-muted-foreground tracking-wider font-semibold mb-2">Program</div>
          {program ? (
            <>
              <div className="text-lg font-bold text-foreground">{program.name}</div>
              <div className="text-xs font-mono text-muted-foreground mt-1">{program.code}</div>
              <div className="mt-3 flex items-center gap-2 flex-wrap">
                {program.level && <Badge variant="info" size="sm">{program.level}</Badge>}
                {program.duration_years && <Badge variant="neutral" size="sm">{program.duration_years} years</Badge>}
              </div>
            </>
          ) : (
            <div className="text-sm text-muted-foreground">Not yet assigned.</div>
          )}
        </Card>

        <Card level={0} className="p-5">
          <div className="text-xs uppercase text-muted-foreground tracking-wider font-semibold mb-2">Regulation</div>
          {regulation ? (
            <>
              <div className="text-lg font-bold text-foreground">{regulation.name}</div>
              <div className="text-xs font-mono text-muted-foreground mt-1">{regulation.code}</div>
              <div className="mt-3 flex items-center gap-2 flex-wrap">
                {regulation.effective_from_year && <Badge variant="info" size="sm">From {regulation.effective_from_year}</Badge>}
                {regulation.status && <Badge variant={regulation.status === 'active' ? 'success' : 'neutral'} size="sm">{regulation.status}</Badge>}
              </div>
            </>
          ) : (
            <div className="text-sm text-muted-foreground">Not yet assigned.</div>
          )}
        </Card>
      </div>

      {/* Terms */}
      {terms.length > 0 && (
        <Card level={0} className="p-5 mb-6">
          <div className="font-bold text-sm text-foreground mb-3">Regulation terms</div>
          <div className="flex flex-wrap gap-2">
            {terms.map((t) => (
              <div key={t.id} className="px-3 py-1.5 rounded-lg bg-muted text-xs">
                <span className="font-mono font-semibold text-foreground">T{t.term_sequence}</span>
                {t.label && <span className="text-muted-foreground ml-1.5">{t.label}</span>}
              </div>
            ))}
          </div>
        </Card>
      )}

      {/* Courses */}
      <Card level={0} className="overflow-hidden">
        <div className="px-5 py-3 border-b border-border flex items-center justify-between bg-muted/30">
          <div className="font-bold text-sm text-foreground">Courses</div>
          <div className="text-xs text-muted-foreground">
            {courses.length} courses · {totalCredits} credits total
          </div>
        </div>
        <table className="w-full text-xs">
          <thead className="text-muted-foreground bg-muted/50">
            <tr>
              <th className="text-left px-4 py-2 font-semibold">Code</th>
              <th className="text-left px-4 py-2 font-semibold">Title</th>
              <th className="text-left px-4 py-2 font-semibold">Type</th>
              <th className="text-right px-4 py-2 font-semibold">Credits</th>
            </tr>
          </thead>
          <tbody>
            {courses.length === 0 && (
              <tr><td colSpan={4} className="text-center text-muted-foreground py-8">No courses defined in this regulation yet.</td></tr>
            )}
            {courses.map((c) => (
              <tr key={c.id} className="border-t border-border hover:bg-muted/30 transition">
                <td className="px-4 py-2 font-mono font-semibold text-foreground">{c.code}</td>
                <td className="px-4 py-2 text-foreground">{c.title}</td>
                <td className="px-4 py-2"><Badge variant="neutral" size="sm">{c.course_type}</Badge></td>
                <td className="px-4 py-2 text-right font-semibold text-foreground">{c.credits}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </StudentPortalShell>
  );
}

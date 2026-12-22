import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { UserCheck, ArrowRight, Mail, Phone, School } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { FilterBar } from '@/Components/UI/FilterBar';

interface Student {
  id: number;
  student_number: string;
  first_name: string;
  last_name: string;
  primary_email: string;
  primary_phone: string;
  program?: { name: string };
  campus?: { name: string };
  current_status: string;
}

interface StudentsProps {
  students: {
    data: Student[];
    links: any[];
    current_page: number;
    total: number;
  };
  filters: { search?: string; status?: string };
}

export default function Students({ students, filters }: StudentsProps) {
  return (
    <AppShell title="Enrolled Students Registry">
      <div className="space-y-6">
        <SectionHeader
          title="Enrolled Students Registry"
          description="Active matriculated students converted from accepted admission offers."
        />

        <FilterBar
          searchPlaceholder="Search student number, name, email..."
          baseUrl="/uniops/students/students"
          currentFilters={filters}
          filters={[
            {
              key: 'status',
              label: 'Status',
              options: [
                { label: 'Active', value: 'ACTIVE' },
                { label: 'Enrolled', value: 'ENROLLED' },
                { label: 'Graduated', value: 'GRADUATED' },
              ],
            },
          ]}
        />

        <div className="bg-card border border-border rounded-xl overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-muted/50 border-b border-border text-xs uppercase font-semibold text-muted-foreground">
              <tr>
                <th className="px-5 py-3.5">Matriculation #</th>
                <th className="px-5 py-3.5">Student Name</th>
                <th className="px-5 py-3.5">Program</th>
                <th className="px-5 py-3.5">Campus</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {students.data.map((stud) => (
                <tr key={stud.id} className="hover:bg-muted/30 transition">
                  <td className="px-5 py-4 font-mono font-bold text-primary">{stud.student_number}</td>
                  <td className="px-5 py-4">
                    <div className="font-semibold text-foreground">
                      {stud.first_name} {stud.last_name}
                    </div>
                    <div className="text-xs text-muted-foreground">{stud.primary_email}</div>
                  </td>
                  <td className="px-5 py-4 font-medium text-foreground">{stud.program?.name || 'Program'}</td>
                  <td className="px-5 py-4 text-xs text-muted-foreground">{stud.campus?.name || 'Main Campus'}</td>
                  <td className="px-5 py-4">
                    <Badge variant="success">{stud.current_status}</Badge>
                  </td>
                  <td className="px-5 py-4 text-right">
                    <Link href={`/uniops/students/students/${stud.id}`}>
                      <Button variant="outline" size="sm">
                        View Dossier <ArrowRight className="w-3.5 h-3.5 ml-1" />
                      </Button>
                    </Link>
                  </td>
                </tr>
              ))}

              {students.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-5 py-12 text-center text-muted-foreground">
                    No enrolled students found.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </AppShell>
  );
}

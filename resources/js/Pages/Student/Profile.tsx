import React from 'react';
import { usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Props {
  student: Record<string, any>;
}

export default function StudentProfile() {
  const { student } = usePage<any>().props as Props;

  const fields: [string, string, string?][] = [
    ['Student number', student.student_number, 'font-mono'],
    ['First name', student.first_name],
    ['Middle name', student.middle_name || '—'],
    ['Last name', student.last_name],
    ['Primary email', student.primary_email],
    ['Primary phone', student.primary_phone],
    ['Date of birth', student.date_of_birth],
    ['Gender', student.gender],
    ['Admission date', student.admission_date],
    ['Entry type', student.entry_type],
  ];

  const academic: [string, any][] = [
    ['University ID', student.university_id],
    ['Campus ID', student.campus_id],
    ['Faculty ID', student.faculty_id],
    ['Department ID', student.department_id],
    ['Program ID', student.program_id],
    ['Regulation ID', student.regulation_id],
    ['Admission cycle ID', student.admission_cycle_id],
  ];

  return (
    <StudentPortalShell title="Profile">
      <div className="mb-6 flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-foreground">My Profile</h1>
          <p className="text-sm text-muted-foreground">Personal and academic identity as recorded on file.</p>
        </div>
        <Badge variant="success" size="sm">{student.current_status}</Badge>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <Card level={0} className="p-5">
          <div className="font-bold text-base text-foreground mb-4">Personal details</div>
          <dl className="space-y-3">
            {fields.map(([k, v, cls]) => (
              <div key={k} className="flex items-center justify-between border-b border-border pb-2 last:border-0">
                <dt className="text-xs text-muted-foreground">{k}</dt>
                <dd className={`text-xs font-semibold text-foreground ${cls ?? ''}`}>{v ?? '—'}</dd>
              </div>
            ))}
          </dl>
        </Card>

        <Card level={0} className="p-5">
          <div className="font-bold text-base text-foreground mb-4">Academic identity</div>
          <dl className="space-y-3">
            {academic.map(([k, v]) => (
              <div key={k} className="flex items-center justify-between border-b border-border pb-2 last:border-0">
                <dt className="text-xs text-muted-foreground">{k}</dt>
                <dd className="text-xs font-semibold font-mono text-foreground">{v ?? '—'}</dd>
              </div>
            ))}
          </dl>
          <p className="text-[10px] text-muted-foreground mt-4">
            To update these details, contact your admissions counselor. Structural fields are locked once you enroll.
          </p>
        </Card>
      </div>
    </StudentPortalShell>
  );
}

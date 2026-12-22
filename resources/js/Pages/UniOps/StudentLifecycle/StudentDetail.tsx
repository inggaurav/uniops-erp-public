import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, User, School, Calendar, Mail, Phone, ShieldCheck } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface StudentDetailProps {
  student: any;
  canManage?: boolean;
}

export default function StudentDetail({ student }: StudentDetailProps) {
  return (
    <AppShell title={`Student: ${student.first_name} ${student.last_name}`}>
      <div className="space-y-6">
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <Link href="/uniops/students/students" className="hover:underline flex items-center">
            <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to Students
          </Link>
        </div>

        <SectionHeader
          title={`${student.first_name} ${student.last_name}`}
          description={`Matriculation Number: ${student.student_number} • Status: ${student.current_status}`}
        />

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Identity & Contact</div>
            <div className="font-bold text-base text-foreground">
              {student.first_name} {student.last_name}
            </div>
            <div className="text-xs text-muted-foreground space-y-1">
              <div>Email: {student.primary_email}</div>
              <div>Phone: {student.primary_phone}</div>
              <div>DOB: {student.date_of_birth ? student.date_of_birth.substring(0, 10) : 'N/A'}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Academic Program</div>
            <div className="font-bold text-base text-primary">{student.program?.name || 'Program'}</div>
            <div className="text-xs text-muted-foreground space-y-1">
              <div>Regulation: {student.regulation?.name || 'Default Regulation'}</div>
              <div>Campus: {student.campus?.name || 'Main Campus'}</div>
              <div>Admission Date: {student.admission_date?.substring(0, 10) || 'N/A'}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Enrolment Status</div>
            <div>
              <Badge variant="success">{student.current_status}</Badge>
            </div>
            <div className="text-xs text-muted-foreground pt-1">
              Converted from Offer Reference #{student.admission?.offer_id || 'N/A'}
            </div>
          </Card>
        </div>
      </div>
    </AppShell>
  );
}

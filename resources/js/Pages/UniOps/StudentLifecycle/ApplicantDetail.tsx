import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, User, Mail, Phone, Calendar, Globe, GraduationCap, FileCheck, Plus, Check } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface ApplicantDetailProps {
  applicant: any;
  canManage?: boolean;
}

export default function ApplicantDetail({ applicant, canManage = true }: ApplicantDetailProps) {
  const [isEditing, setIsEditing] = useState<boolean>(false);
  const [formData, setFormData] = useState({
    first_name: applicant.first_name || '',
    middle_name: applicant.middle_name || '',
    last_name: applicant.last_name || '',
    primary_email: applicant.primary_email || '',
    primary_phone: applicant.primary_phone || '',
    nationality: applicant.nationality || 'Indian',
    country_of_residence: applicant.country_of_residence || 'India',
  });

  const handleUpdate = (e: React.FormEvent) => {
    e.preventDefault();
    router.put(`/uniops/students/applicants/${applicant.id}`, formData, {
      onSuccess: () => setIsEditing(false),
    });
  };

  return (
    <AppShell title={`Applicant: ${applicant.first_name} ${applicant.last_name}`}>
      <div className="space-y-6">
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <Link href="/uniops/students/applicants" className="hover:underline flex items-center">
            <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to Applicants
          </Link>
        </div>

        <SectionHeader
          title={`${applicant.first_name} ${applicant.last_name}`}
          description={`Applicant ID #${applicant.id} • Registered ${applicant.created_at?.substring(0, 10) || ''}`}
          actions={
            <Button variant="outline" onClick={() => setIsEditing(!isEditing)}>
              {isEditing ? 'Cancel' : 'Edit Profile'}
            </Button>
          }
        />

        {/* Profile Card / Edit Form */}
        <Card className="p-6">
          {isEditing ? (
            <form onSubmit={handleUpdate} className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">First Name</label>
                  <input
                    type="text"
                    required
                    value={formData.first_name}
                    onChange={(e) => setFormData({ ...formData, first_name: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Middle Name</label>
                  <input
                    type="text"
                    value={formData.middle_name}
                    onChange={(e) => setFormData({ ...formData, middle_name: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Last Name</label>
                  <input
                    type="text"
                    required
                    value={formData.last_name}
                    onChange={(e) => setFormData({ ...formData, last_name: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Email</label>
                  <input
                    type="email"
                    required
                    value={formData.primary_email}
                    onChange={(e) => setFormData({ ...formData, primary_email: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Phone</label>
                  <input
                    type="text"
                    required
                    value={formData.primary_phone}
                    onChange={(e) => setFormData({ ...formData, primary_phone: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Nationality</label>
                  <input
                    type="text"
                    value={formData.nationality}
                    onChange={(e) => setFormData({ ...formData, nationality: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
              </div>

              <div className="flex justify-end pt-2">
                <Button type="submit" variant="primary">
                  Save Changes
                </Button>
              </div>
            </form>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div>
                <div className="text-xs font-semibold text-muted-foreground uppercase">Email</div>
                <div className="text-sm font-medium text-foreground mt-0.5">{applicant.primary_email}</div>
              </div>
              <div>
                <div className="text-xs font-semibold text-muted-foreground uppercase">Phone</div>
                <div className="text-sm font-medium text-foreground mt-0.5">{applicant.primary_phone}</div>
              </div>
              <div>
                <div className="text-xs font-semibold text-muted-foreground uppercase">Date of Birth</div>
                <div className="text-sm font-medium text-foreground mt-0.5">
                  {applicant.date_of_birth ? applicant.date_of_birth.substring(0, 10) : 'N/A'} ({applicant.gender})
                </div>
              </div>
              <div>
                <div className="text-xs font-semibold text-muted-foreground uppercase">Nationality</div>
                <div className="text-sm font-medium text-foreground mt-0.5">{applicant.nationality || 'Indian'}</div>
              </div>
            </div>
          )}
        </Card>

        {/* Qualifications Sub-Panel */}
        <Card className="p-6 space-y-4">
          <div className="flex items-center justify-between border-b border-border pb-3">
            <h3 className="font-bold text-base text-foreground flex items-center gap-2">
              <GraduationCap className="w-5 h-5 text-primary" />
              <span>Academic Qualifications</span>
            </h3>
          </div>

          <div className="divide-y divide-border">
            {applicant.qualifications?.map((q: any) => (
              <div key={q.id} className="py-3 flex items-center justify-between">
                <div>
                  <div className="font-semibold text-sm text-foreground">
                    {q.qualification_type} — {q.institution_name}
                  </div>
                  <div className="text-xs text-muted-foreground mt-0.5">
                    Board/University: {q.board_or_university} • Year: {q.year_of_passing}
                  </div>
                </div>
                <Badge variant="neutral">{q.percentage_or_gpa}%</Badge>
              </div>
            ))}

            {(!applicant.qualifications || applicant.qualifications.length === 0) && (
              <div className="py-4 text-xs text-muted-foreground text-center">No qualifications recorded yet.</div>
            )}
          </div>
        </Card>

        {/* Applications Sub-Panel */}
        <Card className="p-6 space-y-4">
          <div className="flex items-center justify-between border-b border-border pb-3">
            <h3 className="font-bold text-base text-foreground flex items-center gap-2">
              <FileCheck className="w-5 h-5 text-primary" />
              <span>Applications Submitted</span>
            </h3>
          </div>

          <div className="divide-y divide-border">
            {applicant.applications?.map((app: any) => (
              <div key={app.id} className="py-3 flex items-center justify-between">
                <div>
                  <div className="font-semibold text-sm text-foreground">
                    Application #{app.application_number} — {app.offering?.program?.name || 'Program Offering'}
                  </div>
                  <div className="text-xs text-muted-foreground mt-0.5">
                    Stage: <span className="font-semibold">{app.stage}</span> • Status: {app.status}
                  </div>
                </div>
                <Link href={`/uniops/students/applications/${app.id}`}>
                  <Button variant="outline" size="sm">
                    Open Review
                  </Button>
                </Link>
              </div>
            ))}

            {(!applicant.applications || applicant.applications.length === 0) && (
              <div className="py-4 text-xs text-muted-foreground text-center">No applications filed by this candidate.</div>
            )}
          </div>
        </Card>
      </div>
    </AppShell>
  );
}

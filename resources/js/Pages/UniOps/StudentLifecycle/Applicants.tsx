import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Contact, Plus, Eye, Phone, Mail, Globe, Calendar, ArrowRight } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { FilterBar } from '@/Components/UI/FilterBar';

interface Applicant {
  id: number;
  first_name: string;
  middle_name?: string;
  last_name: string;
  primary_email: string;
  primary_phone: string;
  nationality?: string;
  date_of_birth?: string;
  qualifications?: any[];
  applications?: any[];
}

interface ApplicantsProps {
  applicants: {
    data: Applicant[];
    links: any[];
    current_page: number;
    total: number;
  };
  filters: { search?: string; nationality?: string };
  nationalities: string[];
}

export default function Applicants({ applicants, filters, nationalities }: ApplicantsProps) {
  return (
    <AppShell title="Applicants Directory">
      <div className="space-y-6">
        <SectionHeader
          title="Applicants Directory"
          description="Registered prospective students across admission cycles and program offerings."
          actions={
            <div className="flex gap-2">
              <Link href="/uniops/students/applicants/create">
                <Button variant="primary">
                  <Plus className="w-4 h-4 mr-1" /> New Application Wizard
                </Button>
              </Link>
            </div>
          }
        />

        <FilterBar
          searchPlaceholder="Search by name, email, phone..."
          baseUrl="/uniops/students/applicants"
          currentFilters={filters}
          filters={[
            {
              key: 'nationality',
              label: 'Nationality',
              options: nationalities.map((n) => ({ label: n, value: n })),
            },
          ]}
        />

        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {applicants.data.map((app) => (
            <Card key={app.id} className="p-5 hover:shadow-md transition border border-border flex flex-col justify-between">
              <div className="space-y-3">
                <div className="flex items-start justify-between">
                  <div>
                    <h3 className="font-bold text-base text-foreground">
                      {app.first_name} {app.last_name}
                    </h3>
                    <div className="text-xs text-muted-foreground mt-0.5">Applicant #{app.id}</div>
                  </div>
                  <Badge variant="neutral">{app.nationality || 'Indian'}</Badge>
                </div>

                <div className="space-y-1.5 text-xs text-muted-foreground pt-1 border-t border-border">
                  <div className="flex items-center gap-2">
                    <Mail className="w-3.5 h-3.5 text-primary" />
                    <span className="truncate">{app.primary_email}</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <Phone className="w-3.5 h-3.5 text-primary" />
                    <span>{app.primary_phone}</span>
                  </div>
                  {app.date_of_birth && (
                    <div className="flex items-center gap-2">
                      <Calendar className="w-3.5 h-3.5 text-primary" />
                      <span>DOB: {app.date_of_birth.substring(0, 10)}</span>
                    </div>
                  )}
                </div>

                <div className="text-xs text-muted-foreground">
                  <span className="font-semibold text-foreground">
                    {app.applications?.length || 0}
                  </span>{' '}
                  Application(s) filed
                </div>
              </div>

              <div className="pt-4 mt-2 border-t border-border flex justify-end">
                <Link href={`/uniops/students/applicants/${app.id}`}>
                  <Button variant="outline" size="sm">
                    View Profile <ArrowRight className="w-3.5 h-3.5 ml-1" />
                  </Button>
                </Link>
              </div>
            </Card>
          ))}

          {applicants.data.length === 0 && (
            <div className="col-span-full py-12 text-center text-muted-foreground bg-card border border-border rounded-xl">
              No applicants found matching your criteria.
            </div>
          )}
        </div>
      </div>
    </AppShell>
  );
}

import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { ClipboardList, Plus, ArrowRight, CheckCircle2, Clock, XCircle } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { FilterBar } from '@/Components/UI/FilterBar';

interface Application {
  id: number;
  application_number: string;
  applicant?: { id: number; first_name: string; last_name: string; primary_email: string };
  offering?: { program?: { name: string } };
  cycle?: { name: string };
  stage: string;
  status: string;
  created_at?: string;
}

interface ApplicationsProps {
  applications: {
    data: Application[];
    links: any[];
    current_page: number;
    total: number;
  };
  filters: { search?: string; cycle_id?: string; stage?: string; status?: string };
  cycles: { id: number; name: string }[];
  stages: string[];
}

export default function Applications({ applications, filters, cycles, stages }: ApplicationsProps) {
  const getStageBadgeVariant = (stage: string) => {
    switch (stage) {
      case 'OFFERED':
      case 'OFFER_ACCEPTED':
      case 'ADMITTED':
      case 'ELIGIBLE':
        return 'success';
      case 'REJECTED':
      case 'WITHDRAWN':
        return 'danger';
      case 'UNDER_REVIEW':
      case 'DOCUMENT_VERIFICATION':
      case 'ELIGIBILITY_CHECK':
        return 'warning';
      default:
        return 'neutral';
    }
  };

  return (
    <AppShell title="Applications Workspace">
      <div className="space-y-6">
        <SectionHeader
          title="Applications Workspace"
          description="Review, evaluate eligibility, and manage admission decisions across cycles."
          actions={
            <Link href="/uniops/students/applicants/create">
              <Button variant="primary">
                <Plus className="w-4 h-4 mr-1" /> New Application Wizard
              </Button>
            </Link>
          }
        />

        <FilterBar
          searchPlaceholder="Search application number, candidate name..."
          baseUrl="/uniops/students/applications"
          currentFilters={filters}
          filters={[
            {
              key: 'cycle_id',
              label: 'Cycle',
              options: cycles.map((c) => ({ label: c.name, value: c.id })),
            },
            {
              key: 'stage',
              label: 'Stage',
              options: stages.map((s) => ({ label: s.replace(/_/g, ' '), value: s })),
            },
          ]}
        />

        <div className="bg-card border border-border rounded-xl overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-muted/50 border-b border-border text-xs uppercase font-semibold text-muted-foreground">
              <tr>
                <th className="px-5 py-3.5">App Number</th>
                <th className="px-5 py-3.5">Candidate</th>
                <th className="px-5 py-3.5">Program Offering</th>
                <th className="px-5 py-3.5">Cycle</th>
                <th className="px-5 py-3.5">Funnel Stage</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {applications.data.map((app) => (
                <tr key={app.id} className="hover:bg-muted/30 transition">
                  <td className="px-5 py-4 font-mono font-bold text-primary">
                    {app.application_number}
                  </td>
                  <td className="px-5 py-4">
                    <div className="font-semibold text-foreground">
                      {app.applicant?.first_name} {app.applicant?.last_name}
                    </div>
                    <div className="text-xs text-muted-foreground">{app.applicant?.primary_email}</div>
                  </td>
                  <td className="px-5 py-4 font-medium text-foreground">
                    {app.offering?.program?.name || 'Program Offering'}
                  </td>
                  <td className="px-5 py-4 text-xs text-muted-foreground">{app.cycle?.name || 'AY 2026'}</td>
                  <td className="px-5 py-4">
                    <Badge variant={getStageBadgeVariant(app.stage) as any}>
                      {app.stage.replace(/_/g, ' ')}
                    </Badge>
                  </td>
                  <td className="px-5 py-4 text-xs font-semibold">{app.status}</td>
                  <td className="px-5 py-4 text-right">
                    <Link href={`/uniops/students/applications/${app.id}`}>
                      <Button variant="outline" size="sm">
                        Review <ArrowRight className="w-3.5 h-3.5 ml-1" />
                      </Button>
                    </Link>
                  </td>
                </tr>
              ))}

              {applications.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-5 py-12 text-center text-muted-foreground">
                    No applications found matching your criteria.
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

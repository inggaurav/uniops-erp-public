import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock, Award, FileText, XCircle } from 'lucide-react';
import PortalShell from '@/Layouts/PortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface ApplicationStatusProps {
  application: any;
}

const TIMELINE_STEPS = [
  { key: 'SUBMITTED', label: 'Application Submitted' },
  { key: 'DOCUMENT_VERIFICATION', label: 'Document Verification' },
  { key: 'ELIGIBILITY_CHECK', label: 'Eligibility Evaluation' },
  { key: 'OFFERED', label: 'Offer Issued' },
  { key: 'ADMITTED', label: 'Enrolment Complete' },
];

export default function ApplicationStatus({ application }: ApplicationStatusProps) {
  const handleWithdraw = () => {
    if (confirm('Are you sure you want to withdraw this application? This action cannot be undone.')) {
      router.post(`/apply/applications/${application.id}/withdraw`);
    }
  };

  return (
    <PortalShell title={`Application #${application.application_number}`}>
      <div className="max-w-4xl mx-auto space-y-6">
        <Link href="/apply/dashboard" className="text-xs text-muted-foreground hover:underline flex items-center">
          <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to My Applications
        </Link>

        <div className="bg-card border border-border rounded-2xl p-6 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="flex items-center gap-2">
              <span className="font-mono font-bold text-primary text-sm">#{application.application_number}</span>
              <Badge variant="brand">{application.stage}</Badge>
            </div>
            <h1 className="text-xl font-bold text-foreground mt-1">
              {application.offering?.program?.name || 'Program Offering'}
            </h1>
            <div className="text-xs text-muted-foreground mt-0.5">
              Cycle: {application.cycle?.name || 'Fall 2026'} • Status: {application.status}
            </div>
          </div>

          {application.offers && application.offers.length > 0 && (
            <Link href={`/apply/offers/${application.offers[0].id}`}>
              <Button variant="primary" className="bg-emerald-600 hover:bg-emerald-700 text-white">
                <Award className="w-4 h-4 mr-1" /> View Official Offer
              </Button>
            </Link>
          )}
        </div>

        {/* Timeline Progress */}
        <Card className="p-6">
          <h3 className="font-bold text-sm text-foreground uppercase tracking-wider mb-6">Application Progress</h3>
          <div className="grid grid-cols-1 sm:grid-cols-5 gap-3">
            {TIMELINE_STEPS.map((t, idx) => (
              <div key={t.key} className="flex flex-col items-center text-center p-3 rounded-xl bg-muted/40 border border-border">
                <div className="w-7 h-7 rounded-full bg-primary/20 text-primary flex items-center justify-center text-xs font-bold mb-2">
                  {idx + 1}
                </div>
                <div className="text-xs font-semibold text-foreground">{t.label}</div>
              </div>
            ))}
          </div>
        </Card>

        {/* Action button */}
        {application.status === 'ACTIVE' && (
          <div className="flex justify-end">
            <Button variant="ghost" size="sm" onClick={handleWithdraw} className="text-destructive hover:bg-destructive/10">
              <XCircle className="w-4 h-4 mr-1" /> Withdraw Application
            </Button>
          </div>
        )}
      </div>
    </PortalShell>
  );
}

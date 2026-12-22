import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { PlusCircle, ArrowRight, Award, FileCheck, Clock, CheckCircle2, FileText, Download } from 'lucide-react';
import PortalShell from '@/Layouts/PortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface PortalDashboardProps {
  applicant: any;
  applications: any[];
}

export default function Dashboard({ applicant, applications = [] }: PortalDashboardProps) {
  return (
    <PortalShell title="Applicant Dashboard">
      <div className="space-y-8">
        {/* Hero Welcome Banner */}
        <div className="bg-gradient-to-r from-primary/10 via-primary/5 to-transparent border border-primary/20 rounded-2xl p-6 sm:p-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-foreground">Welcome, {applicant.first_name}!</h1>
            <p className="text-sm text-muted-foreground mt-1">
              Track your submitted admission applications, upload documentation, and view official admission offers.
            </p>
          </div>
          <Link href="/apply/applications/new">
            <Button variant="primary" size="lg" className="shadow-md">
              <PlusCircle className="w-4 h-4 mr-2" /> Start New Application
            </Button>
          </Link>
        </div>

        {/* Applications List */}
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h2 className="text-lg font-bold text-foreground">My Applications ({applications.length})</h2>
          </div>

          <div className="grid grid-cols-1 gap-4">
            {applications.map((app) => (
              <Card key={app.id} className="p-6 border border-border hover:shadow-md transition">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                  <div className="space-y-2">
                    <div className="flex items-center gap-2">
                      <span className="font-mono font-bold text-primary text-sm">#{app.application_number}</span>
                      <Badge variant="brand">{app.stage}</Badge>
                      <Badge variant="neutral">{app.status}</Badge>
                    </div>

                    <h3 className="font-bold text-lg text-foreground">
                      {app.offering?.program?.name || 'Academic Program'}
                    </h3>

                    <div className="text-xs text-muted-foreground flex flex-wrap gap-4">
                      <span>Cycle: {app.cycle?.name || 'Fall 2026'}</span>
                      <span>•</span>
                      <span>Submitted: {app.submitted_at ? app.submitted_at.substring(0, 10) : 'Draft'}</span>
                    </div>
                  </div>

                  <div className="flex items-center gap-3">
                    {app.offers && app.offers.length > 0 && (
                      <Link href={`/apply/offers/${app.offers[0].id}`}>
                        <Button variant="primary" className="bg-emerald-600 hover:bg-emerald-700 text-white">
                          <Award className="w-4 h-4 mr-1" /> View Admission Offer
                        </Button>
                      </Link>
                    )}

                    <Link href={`/apply/applications/${app.id}`}>
                      <Button variant="outline">
                        Application Status <ArrowRight className="w-4 h-4 ml-1" />
                      </Button>
                    </Link>
                  </div>
                </div>
              </Card>
            ))}

            {applications.length === 0 && (
              <div className="py-16 text-center text-muted-foreground bg-card border border-border rounded-2xl space-y-4">
                <FileText className="w-10 h-10 mx-auto text-muted-foreground/60" />
                <div>
                  <div className="font-bold text-base text-foreground">No applications started yet</div>
                  <div className="text-xs text-muted-foreground mt-1">
                    Select your preferred program offering and submit your details in 4 simple steps.
                  </div>
                </div>
                <Link href="/apply/applications/new">
                  <Button variant="primary">
                    <PlusCircle className="w-4 h-4 mr-1" /> Begin Application
                  </Button>
                </Link>
              </div>
            )}
          </div>
        </div>
      </div>
    </PortalShell>
  );
}

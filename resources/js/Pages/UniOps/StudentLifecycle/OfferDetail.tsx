import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Download, CheckCircle, XCircle, UserCheck, FileCheck, Calendar } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface OfferDetailProps {
  offer: any;
  canManage?: boolean;
}

export default function OfferDetail({ offer, canManage = true }: OfferDetailProps) {
  const handleAccept = () => {
    router.post(`/uniops/students/offers/${offer.id}/accept`);
  };

  const handleDecline = () => {
    router.post(`/uniops/students/offers/${offer.id}/decline`);
  };

  const handleConvertToStudent = () => {
    router.post(`/uniops/students/offers/${offer.id}/convert`);
  };

  return (
    <AppShell title={`Offer #${offer.offer_number}`}>
      <div className="space-y-6">
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <Link href="/uniops/students/offers" className="hover:underline flex items-center">
            <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to Offers
          </Link>
        </div>

        <SectionHeader
          title={`Admission Offer #${offer.offer_number}`}
          description={`Program: ${offer.program?.name || 'Program'} • Status: ${offer.status}`}
          actions={
            <div className="flex flex-wrap gap-2">
              <a href={`/uniops/students/offers/${offer.id}/pdf`} target="_blank" rel="noreferrer">
                <Button variant="outline">
                  <Download className="w-4 h-4 mr-1" /> Download Letter PDF
                </Button>
              </a>

              {offer.status === 'ISSUED' && (
                <>
                  <Button variant="outline" onClick={handleDecline} className="text-destructive hover:bg-destructive/10">
                    Decline Offer
                  </Button>
                  <Button variant="primary" onClick={handleAccept} className="bg-emerald-600 hover:bg-emerald-700 text-white">
                    <CheckCircle className="w-4 h-4 mr-1" /> Accept Offer
                  </Button>
                </>
              )}

              {offer.status === 'ACCEPTED' && (
                <Button variant="primary" onClick={handleConvertToStudent} className="bg-primary text-white">
                  <UserCheck className="w-4 h-4 mr-1" /> Convert to Enrolled Student
                </Button>
              )}
            </div>
          }
        />

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Candidate</div>
            <div className="font-bold text-base text-foreground">
              {offer.application?.applicant?.first_name} {offer.application?.applicant?.last_name}
            </div>
            <div className="text-xs text-muted-foreground">
              <div>Email: {offer.application?.applicant?.primary_email}</div>
              <div>Phone: {offer.application?.applicant?.primary_phone}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Academic Target</div>
            <div className="font-bold text-base text-primary">{offer.program?.name || 'Program'}</div>
            <div className="text-xs text-muted-foreground">
              <div>Campus: {offer.application?.offering?.campus?.name || 'Main Campus'}</div>
              <div>Application #: {offer.application?.application_number}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Offer Timeline</div>
            <div className="flex items-center gap-2">
              <Badge variant="brand">{offer.status}</Badge>
            </div>
            <div className="text-xs text-muted-foreground pt-1">
              <div>Expires: {offer.expires_at ? offer.expires_at.substring(0, 10) : 'Indefinite'}</div>
              <div>Issued: {offer.created_at?.substring(0, 10)}</div>
            </div>
          </Card>
        </div>

        {offer.conditions && (
          <Card className="p-6 space-y-2 border-l-4 border-l-amber-500 bg-amber-500/5">
            <div className="text-xs font-bold text-amber-600 uppercase">Conditions of Admission</div>
            <div className="text-sm text-foreground leading-relaxed">{offer.conditions}</div>
          </Card>
        )}
      </div>
    </AppShell>
  );
}

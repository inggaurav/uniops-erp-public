import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Award, Download, CheckCircle, XCircle, Calendar, School, FileText } from 'lucide-react';
import PortalShell from '@/Layouts/PortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface MyOfferProps {
  offer: any;
}

export default function MyOffer({ offer }: MyOfferProps) {
  const handleAccept = () => {
    router.post(`/apply/offers/${offer.id}/accept`);
  };

  const handleDecline = () => {
    if (confirm('Are you sure you wish to decline this admission offer?')) {
      router.post(`/apply/offers/${offer.id}/decline`);
    }
  };

  return (
    <PortalShell title={`Admission Offer #${offer.offer_number}`}>
      <div className="max-w-4xl mx-auto space-y-6">
        <Link href="/apply/dashboard" className="text-xs text-muted-foreground hover:underline flex items-center">
          <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to Dashboard
        </Link>

        {/* Offer Hero Banner */}
        <div className="bg-gradient-to-r from-emerald-500/10 via-emerald-500/5 to-transparent border border-emerald-500/20 rounded-2xl p-6 sm:p-8 space-y-4">
          <div className="flex items-center gap-2">
            <Award className="w-6 h-6 text-emerald-600" />
            <span className="font-bold text-xs uppercase tracking-wider text-emerald-600">
              Official Admission Offer
            </span>
          </div>

          <h1 className="text-2xl font-bold text-foreground">
            Congratulations! You have been offered admission to {offer.program?.name || 'Program'}.
          </h1>

          <p className="text-sm text-muted-foreground">
            Offer Reference: <strong>{offer.offer_number}</strong> • Issued on{' '}
            {offer.created_at ? offer.created_at.substring(0, 10) : ''}
          </p>

          <div className="flex flex-wrap items-center gap-3 pt-2">
            <a href={`/apply/offers/${offer.id}/pdf`} target="_blank" rel="noreferrer">
              <Button variant="outline">
                <Download className="w-4 h-4 mr-1" /> Download Official Letter (PDF)
              </Button>
            </a>

            {offer.status === 'ISSUED' && (
              <>
                <Button variant="primary" onClick={handleAccept} className="bg-emerald-600 hover:bg-emerald-700 text-white">
                  <CheckCircle className="w-4 h-4 mr-1" /> Accept Offer & Reserve Seat
                </Button>
                <Button variant="ghost" onClick={handleDecline} className="text-destructive hover:bg-destructive/10">
                  <XCircle className="w-4 h-4 mr-1" /> Decline Offer
                </Button>
              </>
            )}

            {offer.status === 'ACCEPTED' && (
              <Badge variant="success" className="px-3 py-1.5 text-sm">
                Offer Accepted! Orientation instructions will follow.
              </Badge>
            )}
          </div>
        </div>

        {/* Offer Details Table */}
        <Card className="p-6 space-y-4">
          <h3 className="font-bold text-base text-foreground border-b border-border pb-3">
            Program & Intake Information
          </h3>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div>
              <div className="text-xs font-semibold text-muted-foreground uppercase">Program</div>
              <div className="font-bold text-foreground mt-0.5">{offer.program?.name}</div>
            </div>
            <div>
              <div className="text-xs font-semibold text-muted-foreground uppercase">Campus Location</div>
              <div className="font-bold text-foreground mt-0.5">
                {offer.application?.offering?.campus?.name || 'Main Campus'}
              </div>
            </div>
            <div>
              <div className="text-xs font-semibold text-muted-foreground uppercase">Expiry Date</div>
              <div className="font-bold text-emerald-600 mt-0.5">
                {offer.expires_at ? offer.expires_at.substring(0, 10) : 'Valid until further notice'}
              </div>
            </div>
          </div>

          {offer.conditions && (
            <div className="p-4 bg-muted/40 border border-border rounded-xl space-y-1 text-xs text-muted-foreground">
              <div className="font-bold text-foreground uppercase">Conditions of Admission</div>
              <div>{offer.conditions}</div>
            </div>
          )}
        </Card>
      </div>
    </PortalShell>
  );
}

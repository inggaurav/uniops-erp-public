import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { FileCheck, ArrowRight, Download, CheckCircle, XCircle } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { FilterBar } from '@/Components/UI/FilterBar';

interface Offer {
  id: number;
  offer_number: string;
  application?: { applicant?: { first_name: string; last_name: string; primary_email: string } };
  program?: { name: string };
  status: string;
  expires_at?: string;
  accepted_at?: string;
}

interface OffersProps {
  offers: {
    data: Offer[];
    links: any[];
    current_page: number;
    total: number;
  };
  filters: { search?: string; status?: string };
}

export default function Offers({ offers, filters }: OffersProps) {
  const getOfferStatusVariant = (st: string) => {
    switch (st) {
      case 'ACCEPTED':
      case 'CONVERTED':
        return 'success';
      case 'DECLINED':
      case 'EXPIRED':
      case 'CANCELLED':
        return 'danger';
      case 'ISSUED':
      case 'SENT':
        return 'brand';
      default:
        return 'neutral';
    }
  };

  return (
    <AppShell title="Admission Offers Ledger">
      <div className="space-y-6">
        <SectionHeader
          title="Admission Offers Ledger"
          description="Issued admission offers, acceptance tracking, PDF downloads and student enrolment."
        />

        <FilterBar
          searchPlaceholder="Search offer number, candidate name..."
          baseUrl="/uniops/students/offers"
          currentFilters={filters}
          filters={[
            {
              key: 'status',
              label: 'Status',
              options: [
                { label: 'Issued', value: 'ISSUED' },
                { label: 'Accepted', value: 'ACCEPTED' },
                { label: 'Declined', value: 'DECLINED' },
                { label: 'Converted', value: 'CONVERTED' },
              ],
            },
          ]}
        />

        <div className="bg-card border border-border rounded-xl overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-muted/50 border-b border-border text-xs uppercase font-semibold text-muted-foreground">
              <tr>
                <th className="px-5 py-3.5">Offer Number</th>
                <th className="px-5 py-3.5">Candidate</th>
                <th className="px-5 py-3.5">Program</th>
                <th className="px-5 py-3.5">Status</th>
                <th className="px-5 py-3.5">Expires At</th>
                <th className="px-5 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {offers.data.map((off) => (
                <tr key={off.id} className="hover:bg-muted/30 transition">
                  <td className="px-5 py-4 font-mono font-bold text-primary">{off.offer_number}</td>
                  <td className="px-5 py-4">
                    <div className="font-semibold text-foreground">
                      {off.application?.applicant?.first_name} {off.application?.applicant?.last_name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                      {off.application?.applicant?.primary_email}
                    </div>
                  </td>
                  <td className="px-5 py-4 font-medium text-foreground">{off.program?.name || 'Program'}</td>
                  <td className="px-5 py-4">
                    <Badge variant={getOfferStatusVariant(off.status) as any}>{off.status}</Badge>
                  </td>
                  <td className="px-5 py-4 text-xs text-muted-foreground">
                    {off.expires_at ? off.expires_at.substring(0, 10) : 'No Expiry'}
                  </td>
                  <td className="px-5 py-4 text-right space-x-2">
                    <a href={`/uniops/students/offers/${off.id}/pdf`} target="_blank" rel="noreferrer">
                      <Button variant="outline" size="sm">
                        <Download className="w-3.5 h-3.5 mr-1" /> PDF
                      </Button>
                    </a>
                    <Link href={`/uniops/students/offers/${off.id}`}>
                      <Button variant="primary" size="sm">
                        Inspect <ArrowRight className="w-3.5 h-3.5 ml-1" />
                      </Button>
                    </Link>
                  </td>
                </tr>
              ))}

              {offers.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-5 py-12 text-center text-muted-foreground">
                    No admission offers found.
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

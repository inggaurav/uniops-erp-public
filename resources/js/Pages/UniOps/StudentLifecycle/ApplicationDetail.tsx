import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, User, GraduationCap, CheckCircle, Award, FileCheck, Send, CheckSquare } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';

interface ApplicationDetailProps {
  application: any;
  canManage?: boolean;
}

export default function ApplicationDetail({ application, canManage = true }: ApplicationDetailProps) {
  const [isReviewModalOpen, setIsReviewModalOpen] = useState<boolean>(false);
  const [isOfferModalOpen, setIsOfferModalOpen] = useState<boolean>(false);

  const [reviewForm, setReviewForm] = useState({
    decision: 'RECOMMEND_OFFER',
    stage: 'ADMISSION_REVIEW',
    score: 85,
    notes: 'Candidate demonstrates strong academic background.',
  });

  const [offerForm, setOfferForm] = useState({
    application_id: application.id,
    expires_at: new Date(Date.now() + 14 * 86400000).toISOString().substring(0, 10),
    conditions: 'Subject to verification of original transcripts prior to orientation.',
  });

  const handleEvaluateEligibility = () => {
    router.post(`/uniops/students/applications/${application.id}/evaluate-eligibility`);
  };

  const handleReviewSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(`/uniops/students/applications/${application.id}/review`, reviewForm, {
      onSuccess: () => setIsReviewModalOpen(false),
    });
  };

  const handleIssueOffer = (e: React.FormEvent) => {
    e.preventDefault();
    router.post('/uniops/students/offers', offerForm, {
      onSuccess: () => setIsOfferModalOpen(false),
    });
  };

  return (
    <AppShell title={`Application #${application.application_number}`}>
      <div className="space-y-6">
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <Link href="/uniops/students/applications" className="hover:underline flex items-center">
            <ArrowLeft className="w-3.5 h-3.5 mr-1" /> Back to Applications
          </Link>
        </div>

        <SectionHeader
          title={`Application #${application.application_number}`}
          description={`Target: ${application.offering?.program?.name || 'Program'} • Stage: ${application.stage}`}
          actions={
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={handleEvaluateEligibility}>
                <CheckSquare className="w-4 h-4 mr-1" /> Evaluate Eligibility
              </Button>
              <Button variant="outline" onClick={() => setIsReviewModalOpen(true)}>
                <Award className="w-4 h-4 mr-1" /> Record Review
              </Button>
              <Button variant="primary" onClick={() => setIsOfferModalOpen(true)}>
                <Send className="w-4 h-4 mr-1" /> Issue Admission Offer
              </Button>
            </div>
          }
        />

        {/* Summary Grid */}
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Applicant Profile</div>
            <div className="font-bold text-base text-foreground">
              {application.applicant?.first_name} {application.applicant?.last_name}
            </div>
            <div className="text-xs text-muted-foreground">
              <div>Email: {application.applicant?.primary_email}</div>
              <div>Phone: {application.applicant?.primary_phone}</div>
              <div>Nationality: {application.applicant?.nationality || 'Indian'}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Academic Offering</div>
            <div className="font-bold text-base text-primary">
              {application.offering?.program?.name || 'Program Offering'}
            </div>
            <div className="text-xs text-muted-foreground">
              <div>Cycle: {application.cycle?.name || 'Fall 2026'}</div>
              <div>Source: {application.source_channel || 'Online Portal'}</div>
              <div>Submitted: {application.submitted_at?.substring(0, 10) || 'Pending'}</div>
            </div>
          </Card>

          <Card className="p-5 space-y-2">
            <div className="text-xs font-bold text-muted-foreground uppercase">Decision State</div>
            <div className="flex items-center gap-2">
              <Badge variant="brand">{application.stage}</Badge>
              <Badge variant="neutral">{application.status}</Badge>
            </div>
            <div className="text-xs text-muted-foreground pt-1">
              <div>Eligibility: {application.eligibility_status || 'NOT_EVALUATED'}</div>
              <div>Offers Issued: {application.offers?.length || 0}</div>
            </div>
          </Card>
        </div>

        {/* Qualifications Sub-Panel */}
        <Card className="p-6 space-y-4">
          <h3 className="font-bold text-base text-foreground flex items-center gap-2 border-b border-border pb-3">
            <GraduationCap className="w-5 h-5 text-primary" />
            <span>Academic Qualifications</span>
          </h3>

          <div className="divide-y divide-border">
            {application.applicant?.qualifications?.map((q: any) => (
              <div key={q.id} className="py-3 flex justify-between items-center text-sm">
                <div>
                  <div className="font-semibold text-foreground">
                    {q.qualification_type} — {q.institution_name}
                  </div>
                  <div className="text-xs text-muted-foreground">
                    Board: {q.board_or_university} • Year: {q.year_of_passing}
                  </div>
                </div>
                <Badge variant="neutral">{q.percentage_or_gpa}%</Badge>
              </div>
            ))}
          </div>
        </Card>

        {/* Review Log */}
        <Card className="p-6 space-y-4">
          <h3 className="font-bold text-base text-foreground flex items-center gap-2 border-b border-border pb-3">
            <Award className="w-5 h-5 text-primary" />
            <span>Review History & Scores</span>
          </h3>

          <div className="divide-y divide-border">
            {application.reviews?.map((rev: any) => (
              <div key={rev.id} className="py-3 text-sm space-y-1">
                <div className="flex items-center justify-between">
                  <span className="font-semibold text-foreground">
                    Decision: <Badge variant="brand">{rev.decision}</Badge>
                  </span>
                  <span className="text-xs text-muted-foreground">
                    Score: <strong>{rev.score ?? 'N/A'}</strong> / 100
                  </span>
                </div>
                {rev.notes && <div className="text-xs text-muted-foreground italic">"{rev.notes}"</div>}
              </div>
            ))}

            {(!application.reviews || application.reviews.length === 0) && (
              <div className="py-4 text-xs text-muted-foreground text-center">No review recorded yet.</div>
            )}
          </div>
        </Card>

        {/* Review Modal */}
        {isReviewModalOpen && (
          <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div className="bg-card border border-border rounded-xl max-w-md w-full p-6 space-y-4 shadow-xl">
              <h3 className="font-bold text-base text-foreground">Record Application Review</h3>
              <form onSubmit={handleReviewSubmit} className="space-y-4">
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Decision</label>
                  <select
                    value={reviewForm.decision}
                    onChange={(e) => setReviewForm({ ...reviewForm, decision: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  >
                    <option value="APPROVE">Approve / Recommend Offer</option>
                    <option value="SHORTLIST">Shortlist</option>
                    <option value="RETURN_FOR_INFORMATION">Request Additional Information</option>
                    <option value="REJECT">Reject</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Score (0-100)</label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    value={reviewForm.score}
                    onChange={(e) => setReviewForm({ ...reviewForm, score: parseFloat(e.target.value) })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Review Notes</label>
                  <textarea
                    rows={3}
                    value={reviewForm.notes}
                    onChange={(e) => setReviewForm({ ...reviewForm, notes: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg p-3 text-sm"
                  />
                </div>
                <div className="flex justify-end gap-2 pt-2">
                  <Button type="button" variant="outline" onClick={() => setIsReviewModalOpen(false)}>
                    Cancel
                  </Button>
                  <Button type="submit" variant="primary">
                    Save Review
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Offer Modal */}
        {isOfferModalOpen && (
          <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div className="bg-card border border-border rounded-xl max-w-md w-full p-6 space-y-4 shadow-xl">
              <h3 className="font-bold text-base text-foreground">Issue Admission Offer</h3>
              <form onSubmit={handleIssueOffer} className="space-y-4">
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Expiry Date</label>
                  <input
                    type="date"
                    required
                    value={offerForm.expires_at}
                    onChange={(e) => setOfferForm({ ...offerForm, expires_at: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">
                    Admission Conditions
                  </label>
                  <textarea
                    rows={3}
                    value={offerForm.conditions}
                    onChange={(e) => setOfferForm({ ...offerForm, conditions: e.target.value })}
                    className="w-full bg-background border border-input rounded-lg p-3 text-sm"
                  />
                </div>
                <div className="flex justify-end gap-2 pt-2">
                  <Button type="button" variant="outline" onClick={() => setIsOfferModalOpen(false)}>
                    Cancel
                  </Button>
                  <Button type="submit" variant="primary" className="bg-emerald-600 hover:bg-emerald-700 text-white">
                    Issue Formal Offer
                  </Button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AppShell>
  );
}

import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import {
  User,
  GraduationCap,
  Briefcase,
  Clock,
  ArrowRight,
  AlertTriangle,
  FileText,
  Calendar,
  DollarSign,
  CheckCircle,
} from 'lucide-react';
import { Modal } from '@/Components/UI/Modal';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { Card } from '@/Components/UI/Card';

export interface DealApplication {
  id: number;
  deal_id: number;
  application_id: number;
  applicant_id: number | null;
  admission_cycle_id: number | null;
  lead_id: number | null;
  current_funnel_stage: string;
  stage_synced_at: string | null;
  created_at: string;
  deal?: {
    id: number;
    name: string;
    value?: number;
    status?: string;
    lead?: {
      id: number;
      name: string;
      email?: string;
      phone?: string;
      company?: string;
    };
  };
  application?: {
    id: number;
    application_number: string;
    status: string;
    submitted_at?: string;
    applicant?: {
      id: number;
      first_name: string;
      last_name: string;
      email: string;
      phone?: string;
    };
  };
  admission_cycle?: {
    id: number;
    name: string;
    academic_year?: string;
  };
}

interface DealDetailModalProps {
  isOpen: boolean;
  onClose: () => void;
  dealApp: DealApplication | null;
  transitions: Record<string, string[]>;
  lossCategories: { value: string; label: string }[];
  onRefresh?: () => void;
}

export const STAGE_COLOR_MAP: Record<string, 'neutral' | 'brand' | 'purple' | 'success' | 'warning' | 'danger' | 'info'> = {
  ENQUIRY: 'info',
  APPLICATION_STARTED: 'purple',
  APPLICATION_SUBMITTED: 'info',
  DOCUMENT_VERIFICATION: 'warning',
  ELIGIBILITY_APPROVED: 'success',
  OFFER_ISSUED: 'warning',
  OFFER_ACCEPTED: 'success',
  ENROLLED: 'success',
  REJECTED: 'danger',
  WITHDRAWN: 'neutral',
  LOST: 'danger',
};

function formatStageLabel(stage: string): string {
  return stage.replace(/_/g, ' ');
}

export const DealDetailModal: React.FC<DealDetailModalProps> = ({
  isOpen,
  onClose,
  dealApp,
  transitions,
  lossCategories,
  onRefresh,
}) => {
  const [selectedTargetStage, setSelectedTargetStage] = useState<string>('');
  const [transitionNotes, setTransitionNotes] = useState<string>('');
  const [isTransitioning, setIsTransitioning] = useState<boolean>(false);
  const [transitionError, setTransitionError] = useState<string | null>(null);

  // Loss state
  const [showLossSection, setShowLossSection] = useState<boolean>(false);
  const [lossCategory, setLossCategory] = useState<string>('');
  const [lossReason, setLossReason] = useState<string>('');
  const [lossNotes, setLossNotes] = useState<string>('');
  const [isRecordingLoss, setIsRecordingLoss] = useState<boolean>(false);
  const [lossError, setLossError] = useState<string | null>(null);

  if (!dealApp) return null;

  const currentStage = dealApp.current_funnel_stage;
  const allowedNextStages = transitions[currentStage] || [];
  const isTerminal = ['ENROLLED', 'REJECTED', 'WITHDRAWN', 'LOST'].includes(currentStage);

  const handleTransition = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedTargetStage) return;

    setIsTransitioning(true);
    setTransitionError(null);

    try {
      const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
      const res = await fetch(`/api/v1/crm-admissions/deals/${dealApp.id}/transition`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          target_stage: selectedTargetStage,
          notes: transitionNotes || undefined,
        }),
      });

      const json = await res.json();
      if (!res.ok) {
        throw new Error(json.message || 'Failed to transition stage');
      }

      setSelectedTargetStage('');
      setTransitionNotes('');
      onClose();
      if (onRefresh) onRefresh();
      router.reload({ only: ['dealApplications', 'metrics'] });
    } catch (err: any) {
      setTransitionError(err.message || 'An error occurred while transitioning stage.');
    } finally {
      setIsTransitioning(false);
    }
  };

  const handleRecordLoss = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!lossCategory || !lossReason) return;

    setIsRecordingLoss(true);
    setLossError(null);

    try {
      const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content;
      const res = await fetch(`/api/v1/crm-admissions/deals/${dealApp.deal_id}/loss`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          loss_category: lossCategory,
          loss_reason: lossReason,
          notes: lossNotes || undefined,
        }),
      });

      const json = await res.json();
      if (!res.ok) {
        throw new Error(json.message || 'Failed to record loss');
      }

      setShowLossSection(false);
      setLossCategory('');
      setLossReason('');
      setLossNotes('');
      onClose();
      if (onRefresh) onRefresh();
      router.reload({ only: ['dealApplications', 'metrics'] });
    } catch (err: any) {
      setLossError(err.message || 'An error occurred while recording loss.');
    } finally {
      setIsRecordingLoss(false);
    }
  };

  const applicant = dealApp.application?.applicant;
  const lead = dealApp.deal?.lead;

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title={dealApp.deal?.name || `Deal Application #${dealApp.id}`}
      description="View admissions details, transition funnel status, or record deal loss."
      maxWidth="3xl"
    >
      <div className="space-y-6">
        {/* Stage & Status Header Banner */}
        <div className="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-[var(--surface-2)] border border-[var(--border-subtle)]">
          <div className="flex items-center gap-3">
            <span className="text-xs font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">
              Current Funnel Stage:
            </span>
            <Badge variant={STAGE_COLOR_MAP[currentStage] || 'neutral'} size="md">
              {formatStageLabel(currentStage)}
            </Badge>
          </div>

          <div className="flex items-center gap-2 text-xs text-[var(--text-secondary)]">
            <Clock className="w-3.5 h-3.5" />
            <span>Synced: {dealApp.stage_synced_at ? new Date(dealApp.stage_synced_at).toLocaleString() : 'Just now'}</span>
          </div>
        </div>

        {/* 2-Column Info Grid */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {/* CRM Deal & Lead Info */}
          <Card level={0} className="space-y-3">
            <div className="flex items-center gap-2 text-xs font-semibold text-[var(--text-primary)] uppercase tracking-wider pb-2 border-b border-[var(--border-subtle)]">
              <Briefcase className="w-4 h-4 text-sky-400" />
              <span>CRM Deal & Lead Details</span>
            </div>

            <div className="space-y-2 text-xs">
              <div className="flex justify-between">
                <span className="text-[var(--text-secondary)]">Deal Name:</span>
                <span className="font-medium text-[var(--text-primary)]">{dealApp.deal?.name || 'N/A'}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-[var(--text-secondary)]">Estimated Value:</span>
                <span className="font-medium text-emerald-400">
                  ${Number(dealApp.deal?.value || 0).toLocaleString()}
                </span>
              </div>
              <div className="flex justify-between">
                <span className="text-[var(--text-secondary)]">Deal Status:</span>
                <Badge variant={dealApp.deal?.status === 'won' ? 'success' : dealApp.deal?.status === 'lost' ? 'danger' : 'info'} size="sm">
                  {dealApp.deal?.status || 'Open'}
                </Badge>
              </div>
              {lead && (
                <>
                  <div className="flex justify-between pt-2 border-t border-[var(--border-subtle)]">
                    <span className="text-[var(--text-secondary)]">Contact Name:</span>
                    <span className="font-medium text-[var(--text-primary)]">{lead.name}</span>
                  </div>
                  {lead.email && (
                    <div className="flex justify-between">
                      <span className="text-[var(--text-secondary)]">Email:</span>
                      <span className="text-[var(--text-primary)]">{lead.email}</span>
                    </div>
                  )}
                  {lead.phone && (
                    <div className="flex justify-between">
                      <span className="text-[var(--text-secondary)]">Phone:</span>
                      <span className="text-[var(--text-primary)]">{lead.phone}</span>
                    </div>
                  )}
                </>
              )}
            </div>
          </Card>

          {/* Student Lifecycle & Application Info */}
          <Card level={0} className="space-y-3">
            <div className="flex items-center gap-2 text-xs font-semibold text-[var(--text-primary)] uppercase tracking-wider pb-2 border-b border-[var(--border-subtle)]">
              <GraduationCap className="w-4 h-4 text-purple-400" />
              <span>Admissions & Student Lifecycle</span>
            </div>

            <div className="space-y-2 text-xs">
              <div className="flex justify-between">
                <span className="text-[var(--text-secondary)]">Application Number:</span>
                <span className="font-mono font-medium text-[var(--text-primary)]">
                  {dealApp.application?.application_number || `#APP-${dealApp.application_id}`}
                </span>
              </div>
              <div className="flex justify-between">
                <span className="text-[var(--text-secondary)]">Lifecycle Status:</span>
                <Badge variant="neutral" size="sm">
                  {dealApp.application?.status || 'N/A'}
                </Badge>
              </div>
              {applicant && (
                <>
                  <div className="flex justify-between pt-2 border-t border-[var(--border-subtle)]">
                    <span className="text-[var(--text-secondary)]">Applicant:</span>
                    <span className="font-medium text-[var(--text-primary)]">
                      {applicant.first_name} {applicant.last_name}
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-[var(--text-secondary)]">Applicant Email:</span>
                    <span className="text-[var(--text-primary)]">{applicant.email}</span>
                  </div>
                </>
              )}
              {dealApp.admission_cycle && (
                <div className="flex justify-between pt-2 border-t border-[var(--border-subtle)]">
                  <span className="text-[var(--text-secondary)]">Admission Cycle:</span>
                  <span className="font-medium text-[var(--text-primary)]">
                    {dealApp.admission_cycle.name} ({dealApp.admission_cycle.academic_year || 'Current'})
                  </span>
                </div>
              )}
            </div>
          </Card>
        </div>

        {/* Transition Form */}
        {!isTerminal && (
          <Card level={1} className="space-y-4 border border-indigo-500/20 bg-indigo-950/10">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2 text-sm font-semibold text-[var(--text-primary)]">
                <ArrowRight className="w-4 h-4 text-indigo-400" />
                <span>Advance Funnel Stage</span>
              </div>
              <span className="text-xs text-[var(--text-tertiary)]">
                {allowedNextStages.length} allowed transition{allowedNextStages.length === 1 ? '' : 's'}
              </span>
            </div>

            {transitionError && (
              <div className="p-3 rounded-lg bg-rose-500/10 border border-rose-500/20 text-xs text-rose-400 flex items-center gap-2">
                <AlertTriangle className="w-4 h-4 shrink-0" />
                <span>{transitionError}</span>
              </div>
            )}

            {allowedNextStages.length > 0 ? (
              <form onSubmit={handleTransition} className="space-y-3">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-medium text-[var(--text-secondary)] mb-1">
                      Next Permitted Stage <span className="text-rose-400">*</span>
                    </label>
                    <select
                      value={selectedTargetStage}
                      onChange={(e) => setSelectedTargetStage(e.target.value)}
                      required
                      className="w-full rounded-xl bg-[var(--surface-2)] border border-[var(--border-medium)] px-3 py-2 text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                      <option value="">-- Select Valid Next Stage --</option>
                      {allowedNextStages.map((stage) => (
                        <option key={stage} value={stage}>
                          {formatStageLabel(stage)}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-medium text-[var(--text-secondary)] mb-1">
                      Transition Notes (Optional)
                    </label>
                    <input
                      type="text"
                      placeholder="e.g. Verification complete, eligibility certified."
                      value={transitionNotes}
                      onChange={(e) => setTransitionNotes(e.target.value)}
                      className="w-full rounded-xl bg-[var(--surface-2)] border border-[var(--border-medium)] px-3 py-2 text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                  </div>
                </div>

                <div className="flex justify-end gap-2 pt-2">
                  <Button
                    type="submit"
                    variant="primary"
                    size="sm"
                    disabled={!selectedTargetStage || isTransitioning}
                    loading={isTransitioning}
                  >
                    Confirm Transition to {selectedTargetStage ? formatStageLabel(selectedTargetStage) : 'Next Stage'}
                  </Button>
                </div>
              </form>
            ) : (
              <p className="text-xs text-[var(--text-tertiary)] italic">
                No further forward transitions allowed from this stage.
              </p>
            )}
          </Card>
        )}

        {/* Record Loss Section */}
        {!isTerminal && (
          <div className="pt-2 border-t border-[var(--border-subtle)]">
            {!showLossSection ? (
              <div className="flex items-center justify-between">
                <span className="text-xs text-[var(--text-secondary)]">
                  Did the candidate withdraw, decline, or become ineligible?
                </span>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => setShowLossSection(true)}
                  className="text-rose-400 hover:text-rose-300 border-rose-500/30 hover:bg-rose-950/20"
                >
                  Record Deal Loss
                </Button>
              </div>
            ) : (
              <Card level={1} className="space-y-4 border border-rose-500/30 bg-rose-950/10">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2 text-sm font-semibold text-rose-400">
                    <AlertTriangle className="w-4 h-4" />
                    <span>Record Admissions Deal Loss</span>
                  </div>
                  <button
                    type="button"
                    onClick={() => setShowLossSection(false)}
                    className="text-xs text-[var(--text-tertiary)] hover:text-[var(--text-primary)]"
                  >
                    Cancel
                  </button>
                </div>

                {lossError && (
                  <div className="p-3 rounded-lg bg-rose-500/10 border border-rose-500/20 text-xs text-rose-400">
                    {lossError}
                  </div>
                )}

                <form onSubmit={handleRecordLoss} className="space-y-3">
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label className="block text-xs font-medium text-[var(--text-secondary)] mb-1">
                        Loss Category <span className="text-rose-400">*</span>
                      </label>
                      <select
                        value={lossCategory}
                        onChange={(e) => setLossCategory(e.target.value)}
                        required
                        className="w-full rounded-xl bg-[var(--surface-2)] border border-[var(--border-medium)] px-3 py-2 text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-rose-500"
                      >
                        <option value="">-- Select Category --</option>
                        {lossCategories.map((cat) => (
                          <option key={cat.value} value={cat.value}>
                            {cat.label}
                          </option>
                        ))}
                      </select>
                    </div>

                    <div>
                      <label className="block text-xs font-medium text-[var(--text-secondary)] mb-1">
                        Internal Notes (Optional)
                      </label>
                      <input
                        type="text"
                        placeholder="Additional internal context"
                        value={lossNotes}
                        onChange={(e) => setLossNotes(e.target.value)}
                        className="w-full rounded-xl bg-[var(--surface-2)] border border-[var(--border-medium)] px-3 py-2 text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-rose-500"
                      />
                    </div>
                  </div>

                  <div>
                    <label className="block text-xs font-medium text-[var(--text-secondary)] mb-1">
                      Reason for Loss <span className="text-rose-400">*</span>
                    </label>
                    <textarea
                      rows={2}
                      placeholder="Detailed explanation for reporting and analytics..."
                      value={lossReason}
                      onChange={(e) => setLossReason(e.target.value)}
                      required
                      className="w-full rounded-xl bg-[var(--surface-2)] border border-[var(--border-medium)] p-3 text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-rose-500"
                    />
                  </div>

                  <div className="flex justify-end gap-2 pt-1">
                    <Button
                      type="submit"
                      variant="danger"
                      size="sm"
                      disabled={!lossCategory || !lossReason || isRecordingLoss}
                      loading={isRecordingLoss}
                    >
                      Record Loss
                    </Button>
                  </div>
                </form>
              </Card>
            )}
          </div>
        )}
      </div>
    </Modal>
  );
};

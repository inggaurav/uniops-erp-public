import React, { useState, useMemo } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
  Filter,
  BarChart3,
  Search,
  Users,
  GraduationCap,
  Briefcase,
  CheckCircle2,
  Clock,
  AlertCircle,
  Eye,
  EyeOff,
  ChevronRight,
  TrendingUp,
  FileCheck,
} from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card, MetricCard } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { DealDetailModal, DealApplication, STAGE_COLOR_MAP } from './Components/DealDetailModal';

interface StageMeta {
  value: string;
  label: string;
  is_terminal: boolean;
}

interface FunnelBoardProps {
  dealApplications: DealApplication[];
  metrics: {
    stages: Record<string, number>;
    losses: Record<string, number>;
    total_admissions_deals: number;
    total_losses: number;
  };
  transitions: Record<string, string[]>;
  lossCategories: { value: string; label: string }[];
  stages: StageMeta[];
}

const ACTIVE_STAGES = [
  'ENQUIRY',
  'APPLICATION_STARTED',
  'APPLICATION_SUBMITTED',
  'DOCUMENT_VERIFICATION',
  'ELIGIBILITY_APPROVED',
  'OFFER_ISSUED',
  'OFFER_ACCEPTED',
  'ENROLLED',
];

const TERMINAL_STAGES = ['LOST', 'REJECTED', 'WITHDRAWN'];

export default function FunnelBoard({
  dealApplications = [],
  metrics = { stages: {}, losses: {}, total_admissions_deals: 0, total_losses: 0 },
  transitions = {},
  lossCategories = [],
  stages = [],
}: FunnelBoardProps) {
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [showTerminal, setShowTerminal] = useState<boolean>(false);
  const [selectedDealApp, setSelectedDealApp] = useState<DealApplication | null>(null);
  const [isModalOpen, setIsModalOpen] = useState<boolean>(false);

  // Group deals by funnel stage
  const filteredDeals = useMemo(() => {
    if (!searchQuery.trim()) return dealApplications;
    const query = searchQuery.toLowerCase();
    return dealApplications.filter((da) => {
      const dealName = da.deal?.name?.toLowerCase() || '';
      const leadName = da.deal?.lead?.name?.toLowerCase() || '';
      const applicantName = `${da.application?.applicant?.first_name || ''} ${da.application?.applicant?.last_name || ''}`.toLowerCase();
      const appNum = da.application?.application_number?.toLowerCase() || '';
      return dealName.includes(query) || leadName.includes(query) || applicantName.includes(query) || appNum.includes(query);
    });
  }, [dealApplications, searchQuery]);

  const dealsByStage = useMemo(() => {
    const map: Record<string, DealApplication[]> = {};
    [...ACTIVE_STAGES, ...TERMINAL_STAGES].forEach((s) => {
      map[s] = [];
    });
    filteredDeals.forEach((deal) => {
      const stage = deal.current_funnel_stage;
      if (!map[stage]) {
        map[stage] = [];
      }
      map[stage].push(deal);
    });
    return map;
  }, [filteredDeals]);

  const displayedStages = useMemo(() => {
    return showTerminal ? [...ACTIVE_STAGES, ...TERMINAL_STAGES] : ACTIVE_STAGES;
  }, [showTerminal]);

  const openDealDetail = (dealApp: DealApplication) => {
    setSelectedDealApp(dealApp);
    setIsModalOpen(true);
  };

  const activePipelineDeals = dealApplications.filter(
    (d) => !['ENROLLED', 'LOST', 'REJECTED', 'WITHDRAWN'].includes(d.current_funnel_stage)
  ).length;

  const enrolledCount = metrics.stages['ENROLLED'] || 0;
  const submittedCount = metrics.stages['APPLICATION_SUBMITTED'] || 0;
  const offersCount = (metrics.stages['OFFER_ISSUED'] || 0) + (metrics.stages['OFFER_ACCEPTED'] || 0);

  return (
    <AppShell>
      <Head title="Admissions Funnel" />

      <div className="space-y-6">
        {/* Top Header & Navigation Actions */}
        <SectionHeader
          title="Admissions Funnel"
          description="Track prospective students, verify application documents, issue admission offers, and record enrollments."
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <Button
                variant="outline"
                size="sm"
                onClick={() => setShowTerminal(!showTerminal)}
                className="flex items-center gap-1.5"
              >
                {showTerminal ? <EyeOff className="w-4 h-4 text-slate-400" /> : <Eye className="w-4 h-4 text-slate-400" />}
                <span>{showTerminal ? 'Hide Terminal / Archived' : 'Show Terminal / Archived'}</span>
              </Button>

              <Link href="/admissions/metrics">
                <Button variant="primary" size="sm" className="flex items-center gap-1.5">
                  <BarChart3 className="w-4 h-4" />
                  <span>Metrics & Analytics</span>
                </Button>
              </Link>
            </div>
          }
        />

        {/* Metrics Summary Strip */}
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
          <MetricCard
            title="Active Funnel Deals"
            value={activePipelineDeals}
            icon={<Filter className="w-4 h-4 text-indigo-400" />}
            subtitle="In active workflow"
          />
          <MetricCard
            title="Applications Submitted"
            value={submittedCount}
            icon={<FileCheck className="w-4 h-4 text-sky-400" />}
            subtitle="Awaiting review"
          />
          <MetricCard
            title="Offers In Progress"
            value={offersCount}
            icon={<GraduationCap className="w-4 h-4 text-amber-400" />}
            subtitle="Issued or accepted"
          />
          <MetricCard
            title="Total Enrolled"
            value={enrolledCount}
            icon={<CheckCircle2 className="w-4 h-4 text-emerald-400" />}
            subtitle="Successfully converted"
          />
          <MetricCard
            title="Recorded Losses"
            value={metrics.total_losses}
            icon={<AlertCircle className="w-4 h-4 text-rose-400" />}
            subtitle="Closed lost"
          />
        </div>

        {/* Filter / Search Bar */}
        <div className="flex flex-wrap items-center justify-between gap-3 p-3 rounded-2xl bg-[var(--surface-1)] border border-[var(--border-subtle)]">
          <div className="relative flex-1 min-w-[240px] max-w-md">
            <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[var(--text-tertiary)]" />
            <input
              type="text"
              placeholder="Search candidate, deal, application #, or email..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full pl-9 pr-3 py-1.5 rounded-xl bg-[var(--surface-2)] border border-[var(--border-subtle)] text-xs text-[var(--text-primary)] focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
          </div>

          <div className="flex items-center gap-2 text-xs text-[var(--text-tertiary)]">
            <span>Showing {filteredDeals.length} of {dealApplications.length} deals</span>
          </div>
        </div>

        {/* Kanban Columns Board */}
        <div className="flex gap-4 overflow-x-auto pb-6 min-h-[620px] snap-x">
          {displayedStages.map((stageKey) => {
            const columnDeals = dealsByStage[stageKey] || [];
            const isColTerminal = TERMINAL_STAGES.includes(stageKey) || stageKey === 'ENROLLED';

            return (
              <div
                key={stageKey}
                className="w-72 shrink-0 flex flex-col rounded-2xl bg-[var(--surface-1)] border border-[var(--border-subtle)] overflow-hidden snap-start"
              >
                {/* Column Header */}
                <div className="p-3.5 border-b border-[var(--border-subtle)] bg-[var(--surface-2)]/60 flex items-center justify-between">
                  <div className="flex items-center gap-2 truncate">
                    <Badge variant={STAGE_COLOR_MAP[stageKey] || 'neutral'} size="sm">
                      {columnDeals.length}
                    </Badge>
                    <span className="text-xs font-bold text-[var(--text-primary)] uppercase tracking-wider truncate">
                      {stageKey.replace(/_/g, ' ')}
                    </span>
                  </div>
                </div>

                {/* Column Cards Container */}
                <div className="p-2.5 flex-1 space-y-2.5 overflow-y-auto max-h-[560px]">
                  {columnDeals.length === 0 ? (
                    <div className="h-32 flex flex-col items-center justify-center rounded-xl border border-dashed border-[var(--border-subtle)] p-4 text-center">
                      <span className="text-xs text-[var(--text-tertiary)] italic">No candidates in this stage</span>
                    </div>
                  ) : (
                    columnDeals.map((dealApp) => {
                      const applicant = dealApp.application?.applicant;
                      const lead = dealApp.deal?.lead;

                      return (
                        <div
                          key={dealApp.id}
                          onClick={() => openDealDetail(dealApp)}
                          className="group p-3.5 rounded-xl bg-[var(--surface-2)] hover:bg-[var(--surface-3)] border border-[var(--border-subtle)] hover:border-indigo-500/40 shadow-sm transition-all duration-200 cursor-pointer space-y-2.5"
                        >
                          {/* Card Header: Deal / Candidate */}
                          <div className="flex items-start justify-between gap-2">
                            <h4 className="text-xs font-semibold text-[var(--text-primary)] group-hover:text-indigo-400 transition-colors line-clamp-1">
                              {dealApp.deal?.name || (applicant ? `${applicant.first_name} ${applicant.last_name}` : `Deal #${dealApp.deal_id}`)}
                            </h4>
                            <ChevronRight className="w-3.5 h-3.5 text-[var(--text-tertiary)] group-hover:text-indigo-400 shrink-0 mt-0.5" />
                          </div>

                          {/* Applicant & Lead Details */}
                          <div className="space-y-1 text-[11px] text-[var(--text-secondary)]">
                            {applicant && (
                              <div className="flex items-center gap-1.5 truncate">
                                <Users className="w-3 h-3 text-[var(--text-tertiary)] shrink-0" />
                                <span className="truncate">{applicant.first_name} {applicant.last_name}</span>
                              </div>
                            )}

                            {dealApp.application?.application_number && (
                              <div className="flex items-center gap-1.5 font-mono text-[10px] text-purple-400">
                                <GraduationCap className="w-3 h-3 text-[var(--text-tertiary)] shrink-0" />
                                <span>{dealApp.application.application_number}</span>
                              </div>
                            )}

                            {dealApp.admission_cycle && (
                              <div className="text-[10px] text-[var(--text-tertiary)] truncate">
                                {dealApp.admission_cycle.name}
                              </div>
                            )}
                          </div>

                          {/* Card Footer: Timestamp & Value */}
                          <div className="pt-2 border-t border-[var(--border-subtle)] flex items-center justify-between text-[10px]">
                            <span className="font-semibold text-emerald-400">
                              ${Number(dealApp.deal?.value || 0).toLocaleString()}
                            </span>

                            <span className="text-[var(--text-tertiary)]">
                              {dealApp.stage_synced_at ? new Date(dealApp.stage_synced_at).toLocaleDateString() : 'Active'}
                            </span>
                          </div>
                        </div>
                      );
                    })
                  )}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Deal Detail & Stage Transition Modal */}
      <DealDetailModal
        isOpen={isModalOpen}
        onClose={() => {
          setIsModalOpen(false);
          setSelectedDealApp(null);
        }}
        dealApp={selectedDealApp}
        transitions={transitions}
        lossCategories={lossCategories}
      />
    </AppShell>
  );
}

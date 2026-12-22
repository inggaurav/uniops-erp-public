import React from 'react';
import { Head, Link } from '@inertiajs/react';
import {
  BarChart3,
  TrendingUp,
  Percent,
  CheckCircle2,
  AlertTriangle,
  ArrowLeft,
  Filter,
  GraduationCap,
  Users,
  Activity,
  Layers,
} from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';
import { Card, MetricCard } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { SimpleBarChart, ProgressDistribution } from '@/Components/UI/Charts';

interface StageMeta {
  value: string;
  label: string;
  is_terminal: boolean;
}

interface MetricsDashboardProps {
  metrics: {
    stages: Record<string, number>;
    losses: Record<string, number>;
    total_admissions_deals: number;
    total_losses: number;
  };
  lossCategories: { value: string; label: string }[];
  stages: StageMeta[];
}

const ORDERED_STAGES = [
  'ENQUIRY',
  'APPLICATION_STARTED',
  'APPLICATION_SUBMITTED',
  'DOCUMENT_VERIFICATION',
  'ELIGIBILITY_APPROVED',
  'OFFER_ISSUED',
  'OFFER_ACCEPTED',
  'ENROLLED',
];

export default function MetricsDashboard({
  metrics = { stages: {}, losses: {}, total_admissions_deals: 0, total_losses: 0 },
  lossCategories = [],
  stages = [],
}: MetricsDashboardProps) {
  const totalDeals = metrics.total_admissions_deals || 0;
  const enrolledCount = metrics.stages['ENROLLED'] || 0;
  const totalLosses = metrics.total_losses || 0;

  const conversionRate = totalDeals > 0 ? ((enrolledCount / totalDeals) * 100).toFixed(1) : '0.0';
  const lossRate = totalDeals > 0 ? ((totalLosses / totalDeals) * 100).toFixed(1) : '0.0';

  // Format stage data for BarChart
  const stageBarData = ORDERED_STAGES.map((sKey) => {
    const count = metrics.stages[sKey] || 0;
    const stageName = sKey.replace(/_/g, ' ');
    return {
      label: stageName.length > 12 ? stageName.substring(0, 10) + '..' : stageName,
      value: count,
      formattedValue: `${count} candidates`,
    };
  });

  // Stage Distribution for Progress Distribution
  const stageDistributionItems = ORDERED_STAGES.map((sKey) => {
    const count = metrics.stages[sKey] || 0;
    return {
      name: sKey.replace(/_/g, ' '),
      value: count,
      formattedValue: `${count}`,
    };
  });

  // Format loss data for Progress Distribution
  const lossDistributionItems = lossCategories.map((cat) => {
    const count = metrics.losses[cat.value] || 0;
    return {
      name: cat.label,
      value: count,
      formattedValue: `${count} lost`,
    };
  });

  return (
    <AppShell>
      <Head title="Admissions Funnel Metrics" />

      <div className="space-y-6">
        {/* Header with Back Button */}
        <SectionHeader
          title="Admissions Funnel Analytics"
          description="Real-time conversion metrics, stage-by-stage throughput, and drop-off analysis."
          actions={
            <Link href="/admissions/funnel">
              <Button variant="outline" size="sm" className="flex items-center gap-1.5">
                <ArrowLeft className="w-4 h-4" />
                <span>Back to Funnel Board</span>
              </Button>
            </Link>
          }
        />

        {/* Executive KPI Metric Cards */}
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
          <MetricCard
            title="Total Admissions Deals"
            value={totalDeals}
            icon={<Users className="w-4 h-4 text-indigo-400" />}
            subtitle="Total registered"
          />
          <MetricCard
            title="Enrolled Students"
            value={enrolledCount}
            icon={<GraduationCap className="w-4 h-4 text-emerald-400" />}
            subtitle="Successfully admitted"
          />
          <MetricCard
            title="Conversion Rate"
            value={`${conversionRate}%`}
            icon={<Percent className="w-4 h-4 text-emerald-400" />}
            trend={{ value: `${conversionRate}%`, positive: Number(conversionRate) > 0 }}
            subtitle="Enrolled vs Total"
          />
          <MetricCard
            title="Total Deal Losses"
            value={totalLosses}
            icon={<AlertTriangle className="w-4 h-4 text-rose-400" />}
            subtitle="Disqualified or lost"
          />
          <MetricCard
            title="Loss Rate"
            value={`${lossRate}%`}
            icon={<Activity className="w-4 h-4 text-rose-400" />}
            subtitle="Lost vs Total"
          />
        </div>

        {/* 2-Column Analytics Charts */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Stage Throughput Bar Chart */}
          <Card level={0} className="space-y-4">
            <div className="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
              <div className="space-y-0.5">
                <h3 className="text-sm font-bold text-[var(--text-primary)]">
                  Funnel Stage Throughput
                </h3>
                <p className="text-xs text-[var(--text-secondary)]">
                  Candidate volume across active admissions stages
                </p>
              </div>
              <Badge variant="info" size="sm">Active Funnel</Badge>
            </div>

            <SimpleBarChart
              data={stageBarData}
              primaryLabel="Candidates"
              primaryColor="bg-indigo-500"
              height={200}
              emptyMessage="No active deals currently in the admissions pipeline."
            />
          </Card>

          {/* Funnel Stage Share Distribution */}
          <Card level={0} className="space-y-4">
            <div className="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
              <div className="space-y-0.5">
                <h3 className="text-sm font-bold text-[var(--text-primary)]">
                  Stage Share Breakdown
                </h3>
                <p className="text-xs text-[var(--text-secondary)]">
                  Proportion of deals residing in each pipeline milestone
                </p>
              </div>
              <Badge variant="purple" size="sm">Distribution</Badge>
            </div>

            <ProgressDistribution items={stageDistributionItems} />
          </Card>
        </div>

        {/* Drop-off & Loss Category Breakdown */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <Card level={0} className="lg:col-span-2 space-y-4">
            <div className="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
              <div className="space-y-0.5">
                <h3 className="text-sm font-bold text-[var(--text-primary)]">
                  Loss Root Causes & Disqualification Categories
                </h3>
                <p className="text-xs text-[var(--text-secondary)]">
                  Breakdown of why candidates dropped out, declined offers, or were ineligible
                </p>
              </div>
              <Badge variant="danger" size="sm">
                {totalLosses} Total Losses
              </Badge>
            </div>

            {totalLosses === 0 ? (
              <div className="h-44 flex flex-col items-center justify-center rounded-xl border border-dashed border-[var(--border-subtle)] p-6 text-center">
                <CheckCircle2 className="w-8 h-8 text-emerald-400 mb-2 opacity-80" />
                <span className="text-xs text-[var(--text-secondary)] font-medium">
                  Zero recorded admissions losses
                </span>
                <span className="text-[11px] text-[var(--text-tertiary)]">
                  All active candidates are progressing or enrolled.
                </span>
              </div>
            ) : (
              <ProgressDistribution items={lossDistributionItems} />
            )}
          </Card>

          {/* Quick Guidance Panel */}
          <Card level={0} className="space-y-4 bg-gradient-to-br from-[var(--surface-1)] to-[var(--surface-2)]">
            <div className="flex items-center gap-2 pb-2 border-b border-[var(--border-subtle)]">
              <Layers className="w-4 h-4 text-indigo-400" />
              <h3 className="text-xs font-bold text-[var(--text-primary)] uppercase tracking-wider">
                Funnel Stage Lifecycle Rules
              </h3>
            </div>

            <div className="space-y-3 text-xs text-[var(--text-secondary)] leading-relaxed">
              <p>
                <strong className="text-[var(--text-primary)]">1. Enquiry to Offer:</strong> Stages follow a validated progression from initial lead inquiry through document verification and eligibility check.
              </p>
              <p>
                <strong className="text-[var(--text-primary)]">2. Enrollment Synced:</strong> Moving a candidate to <span className="text-emerald-400 font-semibold">ENROLLED</span> automatically marks the CRM Deal as <span className="text-emerald-400 font-semibold">Won</span>.
              </p>
              <p>
                <strong className="text-[var(--text-primary)]">3. Loss Governance:</strong> Recording a loss categorizes root causes for institutional reporting and closes the deal as <span className="text-rose-400 font-semibold">Lost</span>.
              </p>
            </div>
          </Card>
        </div>
      </div>
    </AppShell>
  );
}

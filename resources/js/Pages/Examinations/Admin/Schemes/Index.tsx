import React from 'react';
import { Head } from '@inertiajs/react';
import AppShell from '@/Layouts/AppShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Props {
  schemes: {
    data: Array<{
      id: number;
      code: string;
      name: string;
      version: number;
      total_marks: number;
      is_active: boolean;
      components: Array<{
        id: number;
        code: string;
        name: string;
        component_type: string;
        max_marks: number;
        weightage_percentage: number;
      }>;
    }>;
    total: number;
  };
}

export default function ExamSchemesIndex({ schemes }: Props) {
  return (
    <AppShell title="Assessment Schemes">
      <Head title="Assessment Schemes — UniOps ERP" />
      <div className="space-y-6 p-6 max-w-7xl mx-auto">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Assessment Schemes</h1>
            <p className="text-sm text-slate-500 dark:text-slate-400">
              Regulation-bound evaluation schemes, internal/external component splits, and drift control.
            </p>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          {schemes.data.length === 0 ? (
            <div className="col-span-2 text-center py-12 text-slate-500">
              No assessment schemes configured yet.
            </div>
          ) : (
            schemes.data.map((sch) => (
              <Card key={sch.id} className="p-5 border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm space-y-4">
                <div className="flex items-start justify-between">
                  <div>
                    <h3 className="text-base font-bold text-slate-900 dark:text-white">{sch.name}</h3>
                    <p className="text-xs font-mono text-slate-500">{sch.code} (v{sch.version})</p>
                  </div>
                  <Badge variant={sch.is_active ? 'success' : 'neutral'}>
                    {sch.is_active ? 'Active' : 'Inactive'}
                  </Badge>
                </div>

                <div className="border-t border-slate-100 dark:border-slate-800 pt-3">
                  <h4 className="text-xs font-semibold uppercase text-slate-500 mb-2">Components Breakdown</h4>
                  <div className="space-y-2">
                    {sch.components.map((c) => (
                      <div key={c.id} className="flex justify-between items-center text-xs py-1 px-2 bg-slate-50 dark:bg-slate-800/50 rounded">
                        <span className="font-medium text-slate-700 dark:text-slate-300">
                          {c.name} <span className="text-slate-400 font-mono">({c.component_type})</span>
                        </span>
                        <div className="space-x-3 text-slate-600 dark:text-slate-400">
                          <span>Max: {c.max_marks}</span>
                          <span className="font-semibold text-slate-900 dark:text-white">{c.weightage_percentage}% wt</span>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              </Card>
            ))
          )}
        </div>
      </div>
    </AppShell>
  );
}

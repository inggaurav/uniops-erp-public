import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Wallet, AlertTriangle, CheckCircle2, DollarSign } from 'lucide-react';

interface Invoice {
  id: number;
  invoice_number: string;
  invoice_date: string;
  due_date: string;
  total_payable: number;
  paid_amount: number;
  outstanding_amount: number;
  status: string;
}

interface Props {
  invoices: { data: Invoice[]; total: number; per_page: number; current_page: number };
  summary: { total_billed: number; total_paid: number; total_outstanding: number; overdue_count: number };
}

export default function MyFees() {
  const { invoices, summary } = usePage<any>().props as Props;

  const fmt = (n: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n ?? 0);

  return (
    <StudentPortalShell title="Fees">
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-foreground">My Fees</h1>
        <p className="text-sm text-muted-foreground">Invoices, payments and outstanding balance.</p>
      </div>

      {/* Summary tiles */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
        <Card level={0} className="p-4">
          <div className="flex items-center gap-2 mb-1">
            <DollarSign className="w-4 h-4 text-blue-500" />
            <div className="text-[10px] uppercase text-muted-foreground font-semibold">Total Billed</div>
          </div>
          <div className="text-lg font-bold text-foreground">{fmt(summary.total_billed)}</div>
        </Card>
        <Card level={0} className="p-4">
          <div className="flex items-center gap-2 mb-1">
            <CheckCircle2 className="w-4 h-4 text-emerald-500" />
            <div className="text-[10px] uppercase text-muted-foreground font-semibold">Total Paid</div>
          </div>
          <div className="text-lg font-bold text-foreground">{fmt(summary.total_paid)}</div>
        </Card>
        <Card level={0} className="p-4">
          <div className="flex items-center gap-2 mb-1">
            <Wallet className="w-4 h-4 text-amber-500" />
            <div className="text-[10px] uppercase text-muted-foreground font-semibold">Outstanding</div>
          </div>
          <div className="text-lg font-bold text-foreground">{fmt(summary.total_outstanding)}</div>
        </Card>
        <Card level={0} className="p-4">
          <div className="flex items-center gap-2 mb-1">
            <AlertTriangle className="w-4 h-4 text-red-500" />
            <div className="text-[10px] uppercase text-muted-foreground font-semibold">Overdue</div>
          </div>
          <div className="text-lg font-bold text-foreground">{summary.overdue_count}</div>
        </Card>
      </div>

      {/* Invoice table */}
      <Card level={0} className="overflow-hidden">
        <table className="w-full text-xs">
          <thead className="bg-muted/50 text-muted-foreground">
            <tr>
              <th className="text-left px-4 py-3 font-semibold">Invoice #</th>
              <th className="text-left px-4 py-3 font-semibold">Issued</th>
              <th className="text-left px-4 py-3 font-semibold">Due</th>
              <th className="text-right px-4 py-3 font-semibold">Total</th>
              <th className="text-right px-4 py-3 font-semibold">Paid</th>
              <th className="text-right px-4 py-3 font-semibold">Outstanding</th>
              <th className="text-center px-4 py-3 font-semibold">Status</th>
            </tr>
          </thead>
          <tbody>
            {invoices.data.length === 0 && (
              <tr><td colSpan={7} className="text-center text-muted-foreground py-8">No invoices raised yet.</td></tr>
            )}
            {invoices.data.map((i) => (
              <tr key={i.id} className="border-t border-border hover:bg-muted/30 transition">
                <td className="px-4 py-3">
                  <Link href={`/student/fees/${i.id}`} className="font-mono font-semibold text-primary hover:underline">
                    {i.invoice_number}
                  </Link>
                </td>
                <td className="px-4 py-3 text-muted-foreground">{new Date(i.invoice_date).toLocaleDateString()}</td>
                <td className="px-4 py-3 text-muted-foreground">{new Date(i.due_date).toLocaleDateString()}</td>
                <td className="px-4 py-3 text-right font-semibold text-foreground">{fmt(i.total_payable)}</td>
                <td className="px-4 py-3 text-right text-emerald-600">{fmt(i.paid_amount)}</td>
                <td className="px-4 py-3 text-right font-semibold text-red-600">{fmt(i.outstanding_amount)}</td>
                <td className="px-4 py-3 text-center">
                  <Badge
                    variant={i.status === 'paid' ? 'success' : i.status === 'overdue' ? 'danger' : 'neutral'}
                    size="sm"
                  >
                    {i.status}
                  </Badge>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </StudentPortalShell>
  );
}

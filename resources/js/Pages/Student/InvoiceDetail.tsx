import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { ChevronLeft } from 'lucide-react';

interface InvoiceItem {
  id: number;
  fee_head_id: number;
  description: string | null;
  amount: number;
}

interface Payment {
  id: number;
  payment_number: string;
  payment_date: string;
  amount: number;
  method: string;
  status: string;
}

interface Props {
  invoice: any;
  items: InvoiceItem[];
  payments: Payment[];
}

export default function InvoiceDetail() {
  const { invoice, items, payments } = usePage<any>().props as Props;

  const fmt = (n: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n ?? 0);

  return (
    <StudentPortalShell title={`Invoice ${invoice.invoice_number}`}>
      <div className="mb-6">
        <Link href="/student/fees" className="text-xs text-primary hover:underline flex items-center gap-1 mb-2">
          <ChevronLeft className="w-3 h-3" /> Back to Fees
        </Link>
        <div className="flex items-center justify-between">
          <div>
            <h1 className="text-2xl font-bold font-mono text-foreground">{invoice.invoice_number}</h1>
            <p className="text-sm text-muted-foreground">
              Issued {new Date(invoice.invoice_date).toLocaleDateString()} · Due {new Date(invoice.due_date).toLocaleDateString()}
            </p>
          </div>
          <Badge variant={invoice.status === 'paid' ? 'success' : invoice.status === 'overdue' ? 'danger' : 'neutral'} size="sm">
            {invoice.status}
          </Badge>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {/* Line items */}
        <Card level={0} className="lg:col-span-2 overflow-hidden">
          <div className="px-5 py-3 border-b border-border font-bold text-sm text-foreground">Line items</div>
          <table className="w-full text-xs">
            <thead className="bg-muted/50 text-muted-foreground">
              <tr>
                <th className="text-left px-4 py-2 font-semibold">Description</th>
                <th className="text-right px-4 py-2 font-semibold">Amount</th>
              </tr>
            </thead>
            <tbody>
              {(items ?? []).length === 0 && (
                <tr><td colSpan={2} className="text-center text-muted-foreground py-6">No itemized breakdown available.</td></tr>
              )}
              {items?.map((it) => (
                <tr key={it.id} className="border-t border-border">
                  <td className="px-4 py-2 text-foreground">{it.description ?? `Fee head #${it.fee_head_id}`}</td>
                  <td className="px-4 py-2 text-right font-semibold text-foreground">{fmt(it.amount)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="bg-muted/30">
              <tr>
                <td className="px-4 py-2 text-right text-muted-foreground">Subtotal</td>
                <td className="px-4 py-2 text-right font-semibold text-foreground">{fmt(invoice.subtotal_amount)}</td>
              </tr>
              <tr>
                <td className="px-4 py-2 text-right text-muted-foreground">Concessions</td>
                <td className="px-4 py-2 text-right text-emerald-600">-{fmt(invoice.concession_amount)}</td>
              </tr>
              <tr>
                <td className="px-4 py-2 text-right text-muted-foreground">Fines</td>
                <td className="px-4 py-2 text-right text-red-600">+{fmt(invoice.fine_amount)}</td>
              </tr>
              <tr className="border-t-2 border-border">
                <td className="px-4 py-2 text-right font-bold text-foreground">Total payable</td>
                <td className="px-4 py-2 text-right font-bold text-foreground">{fmt(invoice.total_payable)}</td>
              </tr>
            </tfoot>
          </table>
        </Card>

        {/* Summary + payments */}
        <div className="space-y-4">
          <Card level={0} className="p-5">
            <div className="font-bold text-sm text-foreground mb-3">Balance</div>
            <dl className="space-y-2 text-xs">
              <div className="flex justify-between"><dt className="text-muted-foreground">Paid</dt><dd className="font-semibold text-emerald-600">{fmt(invoice.paid_amount)}</dd></div>
              <div className="flex justify-between"><dt className="text-muted-foreground">Refunded</dt><dd className="font-semibold text-muted-foreground">{fmt(invoice.refunded_amount)}</dd></div>
              <div className="flex justify-between border-t border-border pt-2"><dt className="font-bold text-foreground">Outstanding</dt><dd className="font-bold text-red-600">{fmt(invoice.outstanding_amount)}</dd></div>
            </dl>
          </Card>

          <Card level={0} className="p-5">
            <div className="font-bold text-sm text-foreground mb-3">Payment history</div>
            {(payments ?? []).length === 0 && (
              <div className="text-xs text-muted-foreground text-center py-4">No payments recorded.</div>
            )}
            <div className="space-y-2">
              {payments?.map((p) => (
                <div key={p.id} className="text-xs border border-border rounded-lg p-3">
                  <div className="flex items-center justify-between">
                    <div className="font-mono font-semibold text-foreground">{p.payment_number}</div>
                    <Badge variant={p.status === 'succeeded' ? 'success' : 'neutral'} size="sm">{p.status}</Badge>
                  </div>
                  <div className="mt-1 text-muted-foreground">
                    {new Date(p.payment_date).toLocaleDateString()} · {p.method}
                  </div>
                  <div className="mt-1 font-semibold text-foreground text-right">{fmt(p.amount)}</div>
                </div>
              ))}
            </div>
          </Card>
        </div>
      </div>
    </StudentPortalShell>
  );
}

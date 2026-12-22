import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Wallet, Bell, FileText, Calendar, ArrowRight } from 'lucide-react';

interface Invoice {
  id: number;
  invoice_number: string;
  invoice_date: string;
  due_date: string;
  total_payable: number;
  outstanding_amount: number;
  status: string;
}

interface Announcement {
  id: number;
  uuid: string;
  title: string;
  body: string;
  category: string;
  created_at: string;
  read_at: string | null;
}

interface Props {
  student: {
    id: number;
    student_number: string;
    name: string;
    current_status: string;
    admission_date: string;
    primary_email: string;
    primary_phone: string;
  };
  metrics: {
    outstandingFees: number;
    unreadAnnouncements: number;
    invoicesCount: number;
  };
  recentInvoices: Invoice[];
  recentAnnouncements: Announcement[];
}

export default function StudentDashboard() {
  const { student, metrics, recentInvoices, recentAnnouncements } = usePage<any>().props as unknown as Props;

  const fmtMoney = (n: number) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n ?? 0);

  return (
    <StudentPortalShell title="Dashboard">
      {/* Hero */}
      <div className="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-6">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Welcome back, {student.name.split(' ')[0]}</h1>
          <p className="text-sm text-muted-foreground mt-1">
            Student number <span className="font-mono font-semibold text-foreground">{student.student_number}</span>
            {' · '}
            <Badge variant="success" size="sm">{student.current_status}</Badge>
          </p>
        </div>
        <div className="text-xs text-muted-foreground">
          Admitted {new Date(student.admission_date).toLocaleDateString()}
        </div>
      </div>

      {/* Metrics */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        <Card level={0} className="p-5">
          <div className="flex items-center gap-3 mb-2">
            <div className="w-10 h-10 rounded-xl bg-red-500/10 flex items-center justify-center">
              <Wallet className="w-5 h-5 text-red-500" />
            </div>
            <div className="text-xs uppercase text-muted-foreground tracking-wider font-semibold">Outstanding Fees</div>
          </div>
          <div className="text-2xl font-bold text-foreground">{fmtMoney(metrics.outstandingFees)}</div>
          <Link href="/student/fees" className="text-xs text-primary mt-2 flex items-center gap-1 hover:underline">
            Pay now <ArrowRight className="w-3 h-3" />
          </Link>
        </Card>

        <Card level={0} className="p-5">
          <div className="flex items-center gap-3 mb-2">
            <div className="w-10 h-10 rounded-xl bg-amber-500/10 flex items-center justify-center">
              <Bell className="w-5 h-5 text-amber-500" />
            </div>
            <div className="text-xs uppercase text-muted-foreground tracking-wider font-semibold">Unread Announcements</div>
          </div>
          <div className="text-2xl font-bold text-foreground">{metrics.unreadAnnouncements}</div>
          <Link href="/student/announcements" className="text-xs text-primary mt-2 flex items-center gap-1 hover:underline">
            View all <ArrowRight className="w-3 h-3" />
          </Link>
        </Card>

        <Card level={0} className="p-5">
          <div className="flex items-center gap-3 mb-2">
            <div className="w-10 h-10 rounded-xl bg-blue-500/10 flex items-center justify-center">
              <FileText className="w-5 h-5 text-blue-500" />
            </div>
            <div className="text-xs uppercase text-muted-foreground tracking-wider font-semibold">Invoices Issued</div>
          </div>
          <div className="text-2xl font-bold text-foreground">{metrics.invoicesCount}</div>
          <Link href="/student/fees" className="text-xs text-primary mt-2 flex items-center gap-1 hover:underline">
            All invoices <ArrowRight className="w-3 h-3" />
          </Link>
        </Card>
      </div>

      {/* Two-column: invoices + announcements */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <Card level={0} className="p-5">
          <div className="flex items-center justify-between mb-4">
            <div className="font-bold text-base text-foreground flex items-center gap-2">
              <Wallet className="w-4 h-4 text-primary" /> Recent invoices
            </div>
            <Link href="/student/fees" className="text-xs text-primary hover:underline">View all</Link>
          </div>
          {recentInvoices?.length === 0 && (
            <div className="text-xs text-muted-foreground py-4 text-center">No invoices yet.</div>
          )}
          <div className="space-y-2">
            {recentInvoices?.map((i) => (
              <Link
                key={i.id}
                href={`/student/fees/${i.id}`}
                className="block px-3 py-2 rounded-lg hover:bg-muted transition"
              >
                <div className="flex items-center justify-between">
                  <div className="font-mono font-semibold text-xs text-foreground">{i.invoice_number}</div>
                  <Badge
                    variant={i.status === 'paid' ? 'success' : i.status === 'overdue' ? 'danger' : 'neutral'}
                    size="sm"
                  >
                    {i.status}
                  </Badge>
                </div>
                <div className="flex items-center justify-between mt-1">
                  <div className="text-[10px] text-muted-foreground">
                    Due {new Date(i.due_date).toLocaleDateString()}
                  </div>
                  <div className="text-xs font-semibold text-foreground">
                    {fmtMoney(i.outstanding_amount)} outstanding
                  </div>
                </div>
              </Link>
            ))}
          </div>
        </Card>

        <Card level={0} className="p-5">
          <div className="flex items-center justify-between mb-4">
            <div className="font-bold text-base text-foreground flex items-center gap-2">
              <Bell className="w-4 h-4 text-primary" /> Recent announcements
            </div>
            <Link href="/student/announcements" className="text-xs text-primary hover:underline">View all</Link>
          </div>
          {recentAnnouncements?.length === 0 && (
            <div className="text-xs text-muted-foreground py-4 text-center">No announcements yet.</div>
          )}
          <div className="space-y-2">
            {recentAnnouncements?.map((a) => (
              <div
                key={a.id}
                className={`px-3 py-2 rounded-lg ${a.read_at ? 'bg-transparent' : 'bg-primary/5'}`}
              >
                <div className="flex items-center gap-2">
                  {!a.read_at && <div className="w-1.5 h-1.5 rounded-full bg-primary" />}
                  <div className="font-semibold text-xs text-foreground">{a.title}</div>
                </div>
                <div className="text-[10px] text-muted-foreground mt-1 line-clamp-2">{a.body}</div>
                <div className="text-[10px] text-muted-foreground mt-1">
                  {new Date(a.created_at).toLocaleDateString()}
                </div>
              </div>
            ))}
          </div>
        </Card>
      </div>
    </StudentPortalShell>
  );
}

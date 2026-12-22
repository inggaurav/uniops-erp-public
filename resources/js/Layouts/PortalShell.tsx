import React from 'react';
import { Head, Link, usePage, router } from '@inertiajs/react';
import { GraduationCap, LogOut, LayoutDashboard, PlusCircle, User } from 'lucide-react';
import { Button } from '@/Components/UI/Button';

interface PortalShellProps {
  title?: string;
  children: React.ReactNode;
}

export default function PortalShell({ title, children }: PortalShellProps) {
  const { auth, flash } = usePage<any>().props;
  const user = auth?.user;

  const handleLogout = () => {
    router.post('/apply/logout');
  };

  return (
    <div className="min-h-screen bg-background text-foreground flex flex-col">
      <Head title={title ? `${title} — Admissions Portal` : 'Admissions Portal'} />

      {/* Top Header */}
      <header className="border-b border-border bg-card sticky top-0 z-40">
        <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
          <Link href="/apply/dashboard" className="flex items-center space-x-3">
            <div className="w-10 h-10 rounded-xl bg-primary flex items-center justify-center text-primary-foreground shadow-sm">
              <GraduationCap className="w-6 h-6" />
            </div>
            <div>
              <div className="font-bold text-base leading-tight text-foreground">UniOps Admissions Portal</div>
              <div className="text-xs text-muted-foreground">Higher Education Student Gateway</div>
            </div>
          </Link>

          {user && (
            <div className="flex items-center space-x-4">
              <nav className="hidden sm:flex items-center space-x-1">
                <Link
                  href="/apply/dashboard"
                  className="px-3 py-1.5 text-xs font-semibold rounded-lg text-muted-foreground hover:text-foreground hover:bg-muted transition"
                >
                  My Applications
                </Link>
                <Link
                  href="/apply/applications/new"
                  className="px-3 py-1.5 text-xs font-semibold rounded-lg text-primary hover:bg-primary/10 transition flex items-center gap-1"
                >
                  <PlusCircle className="w-3.5 h-3.5" /> Apply Now
                </Link>
              </nav>

              <div className="flex items-center space-x-3 pl-4 border-l border-border">
                <div className="text-right hidden md:block">
                  <div className="text-xs font-bold text-foreground">{user.name}</div>
                  <div className="text-[10px] text-muted-foreground">{user.email}</div>
                </div>

                <Button variant="ghost" size="sm" onClick={handleLogout} className="text-muted-foreground hover:text-destructive">
                  <LogOut className="w-4 h-4" />
                </Button>
              </div>
            </div>
          )}
        </div>
      </header>

      {/* Flash Messages */}
      {flash?.success && (
        <div className="max-w-6xl mx-auto px-4 mt-4 w-full">
          <div className="p-3 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 rounded-xl text-sm font-medium">
            {flash.success}
          </div>
        </div>
      )}

      {/* Page Content */}
      <main className="flex-1 max-w-6xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8">{children}</main>

      {/* Footer */}
      <footer className="border-t border-border py-6 bg-card text-center text-xs text-muted-foreground">
        <div>UniOps Student Lifecycle & Admissions Management System</div>
      </footer>
    </div>
  );
}

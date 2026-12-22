import React from 'react';
import { Head, Link, usePage, router } from '@inertiajs/react';
import {
  GraduationCap, LogOut, LayoutDashboard, User, Wallet, CalendarDays, BookOpen, Bell,
} from 'lucide-react';
import { Button } from '@/Components/UI/Button';

interface StudentPortalShellProps {
  title?: string;
  children: React.ReactNode;
}

const navItems = [
  { href: '/student/dashboard',     label: 'Dashboard',     icon: LayoutDashboard },
  { href: '/student/profile',       label: 'Profile',       icon: User },
  { href: '/student/fees',          label: 'Fees',          icon: Wallet },
  { href: '/student/timetable',     label: 'Timetable',     icon: CalendarDays },
  { href: '/student/program',       label: 'My Program',    icon: BookOpen },
  { href: '/student/announcements', label: 'Announcements', icon: Bell },
];

export default function StudentPortalShell({ title, children }: StudentPortalShellProps) {
  const { auth, flash, url } = usePage<any>().props;
  const user = auth?.user;
  const currentUrl = typeof window !== 'undefined' ? window.location.pathname : (url ?? '');

  const handleLogout = () => {
    router.post('/logout');
  };

  return (
    <div className="min-h-screen bg-background text-foreground flex flex-col">
      <Head title={title ? `${title} — Student Portal` : 'Student Portal'} />

      {/* Header */}
      <header className="border-b border-border bg-card sticky top-0 z-40">
        <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
          <Link href="/student/dashboard" className="flex items-center space-x-3">
            <div className="w-10 h-10 rounded-xl bg-primary flex items-center justify-center text-primary-foreground shadow-sm">
              <GraduationCap className="w-6 h-6" />
            </div>
            <div>
              <div className="font-bold text-base leading-tight text-foreground">UniOps Student Portal</div>
              <div className="text-xs text-muted-foreground">Higher Education Student Experience</div>
            </div>
          </Link>

          {user && (
            <div className="flex items-center space-x-3 pl-4 border-l border-border">
              <div className="text-right hidden md:block">
                <div className="text-xs font-bold text-foreground">{user.name}</div>
                <div className="text-[10px] text-muted-foreground">{user.email}</div>
              </div>
              <Button variant="ghost" size="sm" onClick={handleLogout} className="text-muted-foreground hover:text-destructive">
                <LogOut className="w-4 h-4" />
              </Button>
            </div>
          )}
        </div>

        {/* Secondary nav */}
        {user && (
          <div className="border-t border-border bg-background/50">
            <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-12 flex items-center gap-1 overflow-x-auto">
              {navItems.map((item) => {
                const isActive = currentUrl.startsWith(item.href);
                const Icon = item.icon;
                return (
                  <Link
                    key={item.href}
                    href={item.href}
                    className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition flex items-center gap-1.5 whitespace-nowrap ${
                      isActive
                        ? 'text-primary bg-primary/10'
                        : 'text-muted-foreground hover:text-foreground hover:bg-muted'
                    }`}
                  >
                    <Icon className="w-3.5 h-3.5" />
                    {item.label}
                  </Link>
                );
              })}
            </div>
          </div>
        )}
      </header>

      {/* Flash */}
      {flash?.success && (
        <div className="max-w-6xl mx-auto px-4 mt-4 w-full">
          <div className="p-3 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 rounded-xl text-sm font-medium">
            {flash.success}
          </div>
        </div>
      )}
      {flash?.error && (
        <div className="max-w-6xl mx-auto px-4 mt-4 w-full">
          <div className="p-3 bg-red-500/10 border border-red-500/20 text-red-600 dark:text-red-400 rounded-xl text-sm font-medium">
            {flash.error}
          </div>
        </div>
      )}

      {/* Page */}
      <main className="flex-1 max-w-6xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8">{children}</main>

      {/* Footer */}
      <footer className="border-t border-border py-6 bg-card text-center text-xs text-muted-foreground">
        <div>UniOps Student Portal · Higher Education Management System</div>
      </footer>
    </div>
  );
}

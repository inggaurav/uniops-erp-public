import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { GraduationCap, ArrowRight, Mail, Lock } from 'lucide-react';
import { Button } from '@/Components/UI/Button';
import { Card } from '@/Components/UI/Card';

interface LoginProps {
  orgName?: string;
  errors?: Record<string, string>;
}

export default function Login({ orgName = 'University Admissions', errors = {} }: LoginProps) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setIsSubmitting(true);
    router.post(
      '/apply/login',
      { email, password, remember },
      {
        onFinish: () => setIsSubmitting(false),
      }
    );
  };

  return (
    <div className="min-h-screen bg-background flex flex-col justify-center py-12 sm:px-6 lg:px-8">
      <Head title="Applicant Sign In — Admissions Portal" />

      <div className="sm:mx-auto sm:w-full sm:max-w-md text-center space-y-2">
        <div className="w-12 h-12 rounded-2xl bg-primary mx-auto flex items-center justify-center text-primary-foreground shadow-md">
          <GraduationCap className="w-7 h-7" />
        </div>
        <h2 className="text-2xl font-bold tracking-tight text-foreground">{orgName}</h2>
        <p className="text-sm text-muted-foreground">Sign in to your applicant portal</p>
      </div>

      <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <Card className="p-8 shadow-sm">
          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Email Address</label>
              <input
                type="email"
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="name@example.com"
                className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
              />
              {errors.email && <p className="text-xs text-destructive mt-1">{errors.email}</p>}
            </div>

            <div>
              <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Password</label>
              <input
                type="password"
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
              />
              {errors.password && <p className="text-xs text-destructive mt-1">{errors.password}</p>}
            </div>

            <div className="flex items-center justify-between text-xs">
              <label className="flex items-center space-x-2 cursor-pointer text-muted-foreground">
                <input
                  type="checkbox"
                  checked={remember}
                  onChange={(e) => setRemember(e.target.checked)}
                  className="rounded border-input text-primary"
                />
                <span>Remember me</span>
              </label>
            </div>

            <Button type="submit" variant="primary" disabled={isSubmitting} className="w-full mt-2">
              {isSubmitting ? 'Signing In...' : 'Sign In'}
            </Button>
          </form>

          <div className="mt-6 text-center text-xs text-muted-foreground">
            Don't have an applicant account yet?{' '}
            <Link href="/apply/register" className="font-semibold text-primary hover:underline">
              Register Here
            </Link>
          </div>
        </Card>
      </div>
    </div>
  );
}

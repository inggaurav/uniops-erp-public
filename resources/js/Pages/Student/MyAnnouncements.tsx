import React from 'react';
import { router, usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';
import { Button } from '@/Components/UI/Button';
import { CheckCircle2 } from 'lucide-react';

interface Notification {
  id: number;
  uuid: string;
  title: string;
  body: string;
  category: string;
  action_url: string | null;
  created_at: string;
  read_at: string | null;
}

interface Props {
  notifications: { data: Notification[]; total: number; current_page: number };
  unreadCount: number;
}

export default function MyAnnouncements() {
  const { notifications, unreadCount } = usePage<any>().props as Props;

  const markRead = (uuid: string) => {
    router.post(`/student/announcements/${uuid}/read`, {}, { preserveScroll: true });
  };

  return (
    <StudentPortalShell title="Announcements">
      <div className="mb-6 flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Announcements</h1>
          <p className="text-sm text-muted-foreground">Notices and messages from your institution.</p>
        </div>
        {unreadCount > 0 && (
          <Badge variant="warning" size="sm">{unreadCount} unread</Badge>
        )}
      </div>

      {notifications.data.length === 0 && (
        <Card level={0} className="p-8 text-center">
          <div className="text-sm text-muted-foreground">No announcements yet.</div>
        </Card>
      )}

      <div className="space-y-3">
        {notifications.data.map((n) => (
          <Card
            key={n.id}
            level={0}
            className={`p-5 ${n.read_at ? '' : 'ring-2 ring-primary/20 bg-primary/5'}`}
          >
            <div className="flex items-start justify-between gap-4">
              <div className="flex-1">
                <div className="flex items-center gap-2 mb-1">
                  {!n.read_at && <div className="w-2 h-2 rounded-full bg-primary" />}
                  <div className="font-bold text-sm text-foreground">{n.title}</div>
                  {n.category && <Badge variant="neutral" size="sm">{n.category}</Badge>}
                </div>
                <div className="text-xs text-muted-foreground mt-2 whitespace-pre-line">{n.body}</div>
                <div className="text-[10px] text-muted-foreground mt-3">
                  {new Date(n.created_at).toLocaleString()}
                </div>
              </div>
              {!n.read_at && (
                <Button variant="ghost" size="sm" onClick={() => markRead(n.uuid)}>
                  <CheckCircle2 className="w-4 h-4 mr-1" /> Mark read
                </Button>
              )}
            </div>
          </Card>
        ))}
      </div>
    </StudentPortalShell>
  );
}

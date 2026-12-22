import React from 'react';
import { usePage } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface Session {
  id: number;
  day_of_week: number | null;
  courseDelivery?: { course?: { code: string; title: string } };
  room?: { name: string; code: string };
  teachingResource?: { name: string };
  timeSlot?: { day_of_week: number; start_time: string; end_time: string };
}

interface Props {
  student: { id: number; campus_id: number | null; program_id: number | null };
  sessions: Session[];
  byDay: Record<string, Session[]>;
}

const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export default function MyTimetable() {
  const { sessions, byDay } = usePage<any>().props as Props;

  const days = Object.keys(byDay ?? {}).sort((a, b) => Number(a) - Number(b));

  return (
    <StudentPortalShell title="Timetable">
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-foreground">My Timetable</h1>
        <p className="text-sm text-muted-foreground">
          Scheduled class sessions for your program & campus.
        </p>
      </div>

      {(sessions ?? []).length === 0 && (
        <Card level={0} className="p-8 text-center">
          <div className="text-sm text-muted-foreground">No published timetable yet.</div>
          <div className="text-xs text-muted-foreground mt-2">
            Your timetable will appear here once the scheduling office publishes the term plan.
          </div>
        </Card>
      )}

      <div className="space-y-4">
        {days.map((d) => (
          <Card key={d} level={0} className="overflow-hidden">
            <div className="px-5 py-3 border-b border-border font-bold text-sm text-foreground bg-muted/30">
              {DAY_NAMES[Number(d)] ?? 'Unspecified day'}
            </div>
            <div className="divide-y divide-border">
              {byDay[d].map((s) => (
                <div key={s.id} className="px-5 py-3 flex items-center justify-between">
                  <div className="flex-1">
                    <div className="text-sm font-semibold text-foreground">
                      {s.courseDelivery?.course?.code ?? '—'}
                      <span className="text-muted-foreground font-normal ml-2">
                        {s.courseDelivery?.course?.title ?? ''}
                      </span>
                    </div>
                    <div className="text-xs text-muted-foreground mt-1 flex items-center gap-3">
                      {s.teachingResource?.name && (
                        <span>👤 {s.teachingResource.name}</span>
                      )}
                      {s.room?.name && (
                        <span>📍 {s.room.name} ({s.room.code})</span>
                      )}
                    </div>
                  </div>
                  <div className="text-right">
                    {s.timeSlot ? (
                      <>
                        <div className="text-xs font-mono font-semibold text-foreground">
                          {s.timeSlot.start_time?.slice(0, 5)} – {s.timeSlot.end_time?.slice(0, 5)}
                        </div>
                      </>
                    ) : (
                      <Badge variant="neutral" size="sm">No slot</Badge>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </Card>
        ))}
      </div>
    </StudentPortalShell>
  );
}

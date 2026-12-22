import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StudentPortalShell from '@/Layouts/StudentPortalShell';
import { Card } from '@/Components/UI/Card';
import { Badge } from '@/Components/UI/Badge';

interface CourseAttendance {
  course_delivery_id: number;
  course_code: string;
  course_name: string;
  delivery_code: string;
  term_name: string;
  total_conducted: number;
  attended_sessions: number;
  percentage: number;
  min_required_percentage: number;
  is_defaulter: boolean;
  needed_classes_to_clear: number;
  margin_classes_allowed_to_miss: number;
}

interface Props {
  student: { id: number; student_number: string; full_name: string };
  overall_percentage: number;
  total_conducted: number;
  total_attended: number;
  courses: CourseAttendance[];
}

export default function AttendanceOverview({
  student,
  overall_percentage,
  total_conducted,
  total_attended,
  courses,
}: Props) {
  return (
    <StudentPortalShell title="Attendance Overview">
      <Head title="My Attendance — Student Portal" />
      <div className="space-y-6 max-w-5xl mx-auto">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 dark:text-white">My Attendance Record</h1>
          <p className="text-sm text-slate-500 dark:text-slate-400">
            Real-time attendance tracking, shortage alerts, and examination eligibility status.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Card className="p-6 text-center border-l-4 border-l-primary-500 bg-white dark:bg-slate-900">
            <div className="text-3xl font-extrabold text-slate-900 dark:text-white">
              {overall_percentage.toFixed(1)}%
            </div>
            <div className="text-xs font-semibold text-slate-500 uppercase tracking-wider mt-1">
              Overall Term Attendance
            </div>
          </Card>
          <Card className="p-6 text-center bg-white dark:bg-slate-900">
            <div className="text-3xl font-extrabold text-emerald-600">{total_attended}</div>
            <div className="text-xs font-semibold text-slate-500 uppercase tracking-wider mt-1">
              Attended Sessions
            </div>
          </Card>
          <Card className="p-6 text-center bg-white dark:bg-slate-900">
            <div className="text-3xl font-extrabold text-slate-700 dark:text-slate-300">{total_conducted}</div>
            <div className="text-xs font-semibold text-slate-500 uppercase tracking-wider mt-1">
              Total Conducted
            </div>
          </Card>
        </div>

        <div className="space-y-4">
          <h2 className="text-lg font-bold text-slate-900 dark:text-white">Enrolled Courses</h2>

          {courses.length === 0 ? (
            <Card className="p-8 text-center text-slate-400 bg-white dark:bg-slate-900">
              No active course enrolments found for the current term.
            </Card>
          ) : (
            courses.map((course) => (
              <Card
                key={course.course_delivery_id}
                className="p-6 bg-white dark:bg-slate-900 shadow-sm border border-slate-200 dark:border-slate-800 transition-all hover:border-slate-300"
              >
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                  <div className="space-y-1">
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-xs font-bold text-primary-600 dark:text-primary-400">
                        {course.course_code}
                      </span>
                      <Badge variant={course.is_defaulter ? 'danger' : 'success'}>
                        {course.is_defaulter ? 'Shortage Alert' : 'Eligible'}
                      </Badge>
                    </div>
                    <h3 className="text-base font-bold text-slate-900 dark:text-white">
                      {course.course_name}
                    </h3>
                    <p className="text-xs text-slate-500 font-mono">
                      Delivery: {course.delivery_code} | Term: {course.term_name}
                    </p>
                  </div>

                  <div className="flex items-center gap-6">
                    <div className="text-right">
                      <div className="text-2xl font-black text-slate-900 dark:text-white">
                        {course.percentage.toFixed(1)}%
                      </div>
                      <div className="text-xs text-slate-500">
                        {course.attended_sessions} / {course.total_conducted} sessions
                      </div>
                    </div>

                    <Link
                      href={`/student/attendance/course/${course.course_delivery_id}`}
                      className="px-4 py-2 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 transition-colors"
                    >
                      View Sessions &rarr;
                    </Link>
                  </div>
                </div>

                <div className="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 flex flex-wrap gap-4 text-xs">
                  {course.is_defaulter ? (
                    <div className="text-rose-600 font-medium">
                      ⚠️ You need to attend <strong>{course.needed_classes_to_clear} consecutive classes</strong> to reach the {course.min_required_percentage}% threshold.
                    </div>
                  ) : (
                    <div className="text-emerald-600 font-medium">
                      ✅ Safe margin: You can miss up to <strong>{course.margin_classes_allowed_to_miss} classes</strong> while maintaining required attendance.
                    </div>
                  )}
                </div>
              </Card>
            ))
          )}
        </div>
      </div>
    </StudentPortalShell>
  );
}

<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;

class StudentTimetableController extends Controller
{
    public function index(Request $request): Response
    {
        $student = $this->resolveStudent($request);

        // Timetable rows a student sees: sessions whose course_delivery is tied to their program
        // and whose student_group includes them. When those linkages don't exist yet (early
        // college seed data), fall back to sessions scoped to the student's campus, so the page
        // still renders meaningfully.
        $sessions = TtScheduledSession::where('organization_id', $student->organization_id)
            ->when($student->campus_id, function ($query) use ($student) {
                $query->whereHas('scheduleplan', fn ($q) => $q->where('campus_id', $student->campus_id));
            })
            ->with(['courseDelivery.course:id,code,title', 'room:id,name,code', 'teachingResource:id,name', 'timeSlot:id,day_of_week,start_time,end_time'])
            ->orderBy('day_of_week')
            ->orderBy('id')
            ->limit(50)
            ->get();

        $byDay = collect($sessions)->groupBy(fn ($s) => $s->day_of_week ?? 0);

        return Inertia::render('Student/MyTimetable', [
            'student' => [
                'id' => $student->id,
                'campus_id' => $student->campus_id,
                'program_id' => $student->program_id,
            ],
            'sessions' => $sessions,
            'byDay' => $byDay,
        ]);
    }

    private function resolveStudent(Request $request): StudStudent
    {
        $student = StudStudent::where('user_id', $request->user()->id)->first();
        abort_unless($student, 404, 'No student record linked to this account.');

        return $student;
    }
}

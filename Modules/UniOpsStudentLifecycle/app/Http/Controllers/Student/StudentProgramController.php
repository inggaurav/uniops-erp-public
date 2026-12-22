<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class StudentProgramController extends Controller
{
    public function index(Request $request): Response
    {
        $student = $this->resolveStudent($request);

        $program = CurrProgram::find($student->program_id);
        $regulation = CurrRegulation::find($student->regulation_id);

        $terms = $regulation
            ? CurrRegulationTerm::where('regulation_id', $regulation->id)->orderBy('term_sequence')->get()
            : collect();

        // Courses across all terms in the regulation, ordered by term
        $courses = $regulation
            ? CurrCourse::whereIn('id', function ($q) use ($regulation) {
                $q->select('course_id')
                    ->from('curr_term_courses')
                    ->whereIn('regulation_term_id', function ($qq) use ($regulation) {
                        $qq->select('id')->from('curr_regulation_terms')->where('regulation_id', $regulation->id);
                    });
            })->get(['id', 'code', 'title', 'credits', 'course_type'])
            : collect();

        return Inertia::render('Student/MyProgram', [
            'student' => [
                'id' => $student->id,
                'student_number' => $student->student_number,
                'name' => trim("{$student->first_name} {$student->middle_name} {$student->last_name}"),
                'entry_type' => $student->entry_type,
                'current_status' => $student->current_status,
            ],
            'program' => $program,
            'regulation' => $regulation,
            'terms' => $terms,
            'courses' => $courses,
        ]);
    }

    private function resolveStudent(Request $request): StudStudent
    {
        $student = StudStudent::where('user_id', $request->user()->id)->first();
        abort_unless($student, 404, 'No student record linked to this account.');

        return $student;
    }
}

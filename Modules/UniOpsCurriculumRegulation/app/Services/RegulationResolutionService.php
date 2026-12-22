<?php

namespace Modules\UniOpsCurriculumRegulation\Services;

use Carbon\Carbon;
use DateTimeInterface;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumNotFoundException;
use Modules\UniOpsCurriculumRegulation\Exceptions\CurriculumValidationException;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;

class RegulationResolutionService
{
    /**
     * Deterministically resolve the active regulation for a programme and admission context.
     *
     * @param  DateTimeInterface|int|string  $admissionContext  (e.g. 2023, '2023-08-15', Carbon instance)
     *
     * @throws CurriculumNotFoundException|CurriculumValidationException
     */
    public function resolveForAdmission(CurrProgram|int $program, DateTimeInterface|int|string $admissionContext): CurrRegulation
    {
        $programModel = $program instanceof CurrProgram ? $program : CurrProgram::find($program);
        if (! $programModel) {
            throw new CurriculumNotFoundException('Academic programme not found.');
        }

        $year = null;
        $date = null;

        if (is_numeric($admissionContext)) {
            $year = (int) $admissionContext;
            $date = Carbon::createFromDate($year, 1, 1);
        } elseif ($admissionContext instanceof DateTimeInterface) {
            $date = Carbon::instance($admissionContext);
            $year = (int) $date->format('Y');
        } else {
            $date = Carbon::parse((string) $admissionContext);
            $year = (int) $date->format('Y');
        }

        $query = CurrRegulation::where('program_id', $programModel->id)
            ->whereIn('status', [RegulationStatus::ACTIVE, RegulationStatus::APPROVED])
            ->where(function ($q) use ($year, $date) {
                // 1. Explicit admission year bounds
                $q->where(function ($sub) use ($year) {
                    $sub->whereNotNull('admission_year_from')
                        ->where('admission_year_from', '<=', $year)
                        ->where(function ($to) use ($year) {
                            $to->whereNull('admission_year_to')
                                ->orWhere('admission_year_to', '>=', $year);
                        });
                })
                // 2. Or effective date bounds
                    ->orWhere(function ($sub) use ($date) {
                        $sub->whereNull('admission_year_from')
                            ->whereNotNull('effective_from')
                            ->where('effective_from', '<=', $date->toDateString())
                            ->where(function ($to) use ($date) {
                                $to->whereNull('effective_until')
                                    ->orWhere('effective_until', '>=', $date->toDateString());
                            });
                    })
                // 3. Or catalog year fallback
                    ->orWhere(function ($sub) use ($year) {
                        $sub->whereNull('admission_year_from')
                            ->whereNull('effective_from')
                            ->where('catalog_year', $year);
                    });
            });

        $matches = $query->get();

        if ($matches->isEmpty()) {
            throw new CurriculumNotFoundException(
                "No active regulation matches programme [{$programModel->code}] for admission context year [{$year}]."
            );
        }

        if ($matches->count() > 1) {
            $codes = $matches->pluck('code')->implode(', ');
            throw new CurriculumValidationException(
                "Multiple conflicting regulations [{$codes}] matched programme [{$programModel->code}] for admission year [{$year}]. Overlapping active regulation ranges are invalid."
            );
        }

        return $matches->first();
    }
}

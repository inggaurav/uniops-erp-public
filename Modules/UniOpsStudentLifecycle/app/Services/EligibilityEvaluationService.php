<?php

namespace Modules\UniOpsStudentLifecycle\Services;

use Modules\UniOpsStudentLifecycle\Enums\ReviewDecision;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class EligibilityEvaluationService
{
    /**
     * Evaluate eligibility of an application against offering criteria.
     * Uses strictly structured operators — NEVER eval() or dynamic expressions.
     */
    public function evaluate(StudApplication $application): array
    {
        $application->loadMissing(['applicant.qualifications', 'scores', 'offering']);
        $criteria = $application->offering?->eligibility_criteria;

        if (empty($criteria) || empty($criteria['rules'])) {
            return [
                'decision' => ReviewDecision::ELIGIBLE,
                'reasons' => ['No explicit eligibility rules configured. Auto-eligible.'],
                'rule_results' => [],
            ];
        }

        $context = $this->buildEvaluationContext($application);
        $ruleResults = [];
        $failures = [];
        $manualReviewTriggers = [];

        // Check manual review triggers if defined
        if (! empty($criteria['requires_manual_review_if'])) {
            foreach ($criteria['requires_manual_review_if'] as $index => $condition) {
                if ($this->evaluateCondition($condition, $context)) {
                    $manualReviewTriggers[] = $condition['reason'] ?? "Condition [{$condition['field']} {$condition['operator']}] triggered manual review.";
                }
            }
        }

        // Check mandatory rules
        foreach ($criteria['rules'] as $index => $rule) {
            $passed = $this->evaluateCondition($rule, $context);
            $ruleResults[] = [
                'field' => $rule['field'] ?? 'unknown',
                'operator' => $rule['operator'] ?? 'unknown',
                'expected' => $rule['value'] ?? null,
                'passed' => $passed,
            ];

            if (! $passed) {
                $failures[] = $rule['failure_message'] ?? "Failed requirement: {$rule['field']} {$rule['operator']} {$rule['value']}";
            }
        }

        if (! empty($failures)) {
            return [
                'decision' => ReviewDecision::INELIGIBLE,
                'reasons' => $failures,
                'rule_results' => $ruleResults,
            ];
        }

        if (! empty($manualReviewTriggers)) {
            return [
                'decision' => ReviewDecision::MANUAL_REVIEW,
                'reasons' => $manualReviewTriggers,
                'rule_results' => $ruleResults,
            ];
        }

        return [
            'decision' => ReviewDecision::ELIGIBLE,
            'reasons' => ['All eligibility criteria successfully satisfied.'],
            'rule_results' => $ruleResults,
        ];
    }

    protected function buildEvaluationContext(StudApplication $application): array
    {
        $context = [
            'applicant' => [
                'date_of_birth' => $application->applicant?->date_of_birth?->toDateString(),
                'gender' => $application->applicant?->gender,
                'nationality' => $application->applicant?->nationality,
            ],
            'qualifications' => [],
            'scores' => [],
        ];

        foreach ($application->applicant?->qualifications ?? [] as $q) {
            $typeKey = is_object($q->qualification_type) ? $q->qualification_type->value : (string) $q->qualification_type;
            $context['qualifications'][$typeKey] = [
                'percentage' => (float) $q->percentage,
                'cgpa' => (float) $q->cgpa,
                'result_status' => $q->result_status,
                'year_of_passing' => (int) $q->year_of_passing,
            ];
        }

        foreach ($application->scores ?? [] as $s) {
            $scoreType = is_object($s->score_type) ? $s->score_type->value : (string) $s->score_type;
            $context['scores'][$scoreType] = [
                'score' => (float) $s->score,
                'percentile' => (float) $s->percentile,
                'rank' => (int) $s->rank,
                'category_rank' => (int) $s->category_rank,
                'verified_status' => $s->verified_status,
            ];
        }

        return $context;
    }

    protected function evaluateCondition(array $condition, array $context): bool
    {
        $field = $condition['field'] ?? '';
        $operator = strtoupper($condition['operator'] ?? 'EQ');
        $expected = $condition['value'] ?? null;

        $actual = data_get($context, $field);

        if ($actual === null && $operator !== 'NOT_EXISTS') {
            return false;
        }

        return match ($operator) {
            'GTE' => (float) $actual >= (float) $expected,
            'GT' => (float) $actual > (float) $expected,
            'LTE' => (float) $actual <= (float) $expected,
            'LT' => (float) $actual < (float) $expected,
            'EQ' => (string) $actual === (string) $expected,
            'NEQ' => (string) $actual !== (string) $expected,
            'IN' => is_array($expected) && in_array($actual, $expected, true),
            'NOT_IN' => is_array($expected) && ! in_array($actual, $expected, true),
            'EXISTS' => $actual !== null,
            'NOT_EXISTS' => $actual === null,
            default => false,
        };
    }
}

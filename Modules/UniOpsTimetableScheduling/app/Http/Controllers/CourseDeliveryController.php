<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Services\CourseDeliveryService;

class CourseDeliveryController extends Controller
{
    public function __construct(
        protected CourseDeliveryService $deliveryService
    ) {}

    protected function getTenantOrgId($user): int
    {
        if (! $user) {
            return 0;
        }
        if (isset($user->current_organization_id)) {
            return (int) $user->current_organization_id;
        }

        return (int) ($user->organizations()->first()?->id ?? 0);
    }

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $deliveries = TtCourseDelivery::query()
            ->where('organization_id', $orgId)
            ->when($request->filled('campus_id'), fn ($q) => $q->where('campus_id', $request->input('campus_id')))
            ->when($request->filled('scheduling_period_id'), fn ($q) => $q->where('scheduling_period_id', $request->input('scheduling_period_id')))
            ->with(['course', 'sessionRequirements'])
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($deliveries);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $validated = $request->validate([
            'campus_id' => 'required|integer',
            'program_id' => 'required|integer',
            'program_offering_id' => 'required|integer',
            'regulation_id' => 'required|integer',
            'regulation_term_id' => 'required|integer',
            'course_id' => 'required|integer',
            'scheduling_period_id' => 'required|integer',
            'delivery_code' => 'nullable|string|max:50',
            'section_code' => 'nullable|string|max:30',
            'expected_strength' => 'nullable|integer|min:0',
            'delivery_mode' => 'nullable|string|max:20',
        ]);

        try {
            $delivery = $this->deliveryService->create($orgId, (int) $validated['campus_id'], $validated);

            return response()->json($delivery, 201);
        } catch (TimetableValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (TimetableSecurityException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = $this->getTenantOrgId($request->user());
        $delivery = TtCourseDelivery::query()
            ->where('organization_id', $orgId)
            ->with(['course', 'sessionRequirements'])
            ->find($id);

        if (! $delivery) {
            return response()->json(['message' => 'Course delivery not found.'], 404);
        }

        return response()->json($delivery);
    }
}

<?php

namespace Database\Seeders;

use App\Models\CrmDeal;
use App\Models\CrmLead;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmDealApplication;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;

class CrmAdmissionsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'admin@acme.com')->first();
        if (! $user) {
            return;
        }

        $org = Organization::where('owner_id', $user->id)->first();
        if (! $org) {
            return;
        }

        $ws = Workspace::where('organization_id', $org->id)->first();
        if (! $ws) {
            return;
        }

        // 1. Create or find Admission Cycle, Program & Offering
        $cycle = StudAdmissionCycle::firstOrCreate(
            [
                'organization_id' => $org->id,
                'code' => 'AY-2026-FALL',
            ],
            [
                'name' => 'Fall 2026 Admissions',
                'academic_year' => '2026-2027',
                'start_date' => '2026-08-01',
                'end_date' => '2026-12-31',
                'status' => 'OPEN',
            ]
        );

        $program = CurrProgram::firstOrCreate(
            [
                'organization_id' => $org->id,
                'code' => 'BTECH-CS',
            ],
            [
                'name' => 'Bachelor of Technology in Computer Science',
                'short_name' => 'B.Tech CS',
                'status' => 'ACTIVE',
            ]
        );

        $offering = StudAdmissionOffering::firstOrCreate(
            [
                'organization_id' => $org->id,
                'admission_cycle_id' => $cycle->id,
                'program_id' => $program->id,
            ],
            [
                'capacity' => 100,
                'status' => 'OPEN',
            ]
        );

        // 2. Ensure pipeline and stage exist
        $pipeline = CrmPipeline::firstOrCreate(
            ['organization_id' => $org->id, 'name' => 'Admissions Pipeline'],
            ['workspace_id' => $ws->id, 'is_default' => true]
        );

        $crmStage = CrmStage::firstOrCreate(
            ['pipeline_id' => $pipeline->id, 'name' => 'Active Inquiry'],
            ['position' => 1]
        );

        // 3. Create sample candidates across funnel stages
        $sampleCandidates = [
            [
                'lead_name' => 'Aarav Sharma',
                'email' => 'aarav.sharma@example.com',
                'deal_name' => 'Aarav Sharma - B.Tech CS Admission',
                'value' => 12500,
                'stage' => AdmissionsFunnelStage::ENQUIRY,
                'app_num' => 'APP-2026-00101',
            ],
            [
                'lead_name' => 'Priya Patel',
                'email' => 'priya.patel@example.com',
                'deal_name' => 'Priya Patel - MBA Tech Program',
                'value' => 18000,
                'stage' => AdmissionsFunnelStage::APPLICATION_STARTED,
                'app_num' => 'APP-2026-00102',
            ],
            [
                'lead_name' => 'Rohan Mehta',
                'email' => 'rohan.mehta@example.com',
                'deal_name' => 'Rohan Mehta - M.Tech AI & Data Science',
                'value' => 15000,
                'stage' => AdmissionsFunnelStage::APPLICATION_SUBMITTED,
                'app_num' => 'APP-2026-00103',
            ],
            [
                'lead_name' => 'Ananya Verma',
                'email' => 'ananya.verma@example.com',
                'deal_name' => 'Ananya Verma - B.Des UX Design',
                'value' => 14000,
                'stage' => AdmissionsFunnelStage::DOCUMENT_VERIFICATION,
                'app_num' => 'APP-2026-00104',
            ],
            [
                'lead_name' => 'Vikram Malhotra',
                'email' => 'vikram.malhotra@example.com',
                'deal_name' => 'Vikram Malhotra - BBA Global Business',
                'value' => 11000,
                'stage' => AdmissionsFunnelStage::ELIGIBILITY_APPROVED,
                'app_num' => 'APP-2026-00105',
            ],
            [
                'lead_name' => 'Sneha Iyer',
                'email' => 'sneha.iyer@example.com',
                'deal_name' => 'Sneha Iyer - M.Sc Data Analytics',
                'value' => 16500,
                'stage' => AdmissionsFunnelStage::OFFER_ISSUED,
                'app_num' => 'APP-2026-00106',
            ],
            [
                'lead_name' => 'Kavya Nair',
                'email' => 'kavya.nair@example.com',
                'deal_name' => 'Kavya Nair - B.Tech Robotics & Automation',
                'value' => 13500,
                'stage' => AdmissionsFunnelStage::OFFER_ACCEPTED,
                'app_num' => 'APP-2026-00107',
            ],
            [
                'lead_name' => 'Arjun Reddy',
                'email' => 'arjun.reddy@example.com',
                'deal_name' => 'Arjun Reddy - B.Tech Electrical Eng',
                'value' => 12000,
                'stage' => AdmissionsFunnelStage::ENROLLED,
                'app_num' => 'APP-2026-00108',
            ],
        ];

        foreach ($sampleCandidates as $candidate) {
            $lead = CrmLead::firstOrCreate(
                ['organization_id' => $org->id, 'email' => $candidate['email']],
                [
                    'workspace_id' => $ws->id,
                    'name' => $candidate['lead_name'],
                    'phone' => '+1-555-0199',
                    'status' => 'open',
                    'estimated_value' => $candidate['value'],
                    'user_id' => $user->id,
                    'pipeline_id' => $pipeline->id,
                    'stage_id' => $crmStage->id,
                ]
            );

            $deal = CrmDeal::firstOrCreate(
                ['organization_id' => $org->id, 'name' => $candidate['deal_name']],
                [
                    'workspace_id' => $ws->id,
                    'lead_id' => $lead->id,
                    'pipeline_id' => $pipeline->id,
                    'stage_id' => $crmStage->id,
                    'value' => $candidate['value'],
                    'status' => $candidate['stage'] === AdmissionsFunnelStage::ENROLLED ? 'won' : 'open',
                    'user_id' => $user->id,
                ]
            );

            $nameParts = explode(' ', $candidate['lead_name'], 2);
            $firstName = $nameParts[0];
            $lastName = $nameParts[1] ?? 'Candidate';

            $applicant = StudApplicant::firstOrCreate(
                ['organization_id' => $org->id, 'primary_email' => $candidate['email']],
                [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'primary_phone' => '+1-555-0199',
                    'date_of_birth' => '2004-05-15',
                    'gender' => 'OTHER',
                    'nationality' => 'US',
                ]
            );

            $application = StudApplication::firstOrCreate(
                ['organization_id' => $org->id, 'application_number' => $candidate['app_num']],
                [
                    'workspace_id' => $ws->id,
                    'applicant_id' => $applicant->id,
                    'admission_cycle_id' => $cycle->id,
                    'admission_offering_id' => $offering->id,
                    'program_id' => $program->id,
                    'program_offering_id' => $offering->id,
                    'campus_id' => 1,
                    'status' => $candidate['stage'] === AdmissionsFunnelStage::ENROLLED ? 'CONVERTED_TO_STUDENT' : 'SUBMITTED',
                    'submitted_at' => now()->subDays(rand(1, 10)),
                ]
            );

            CrmAdmDealApplication::firstOrCreate(
                [
                    'organization_id' => $org->id,
                    'deal_id' => $deal->id,
                ],
                [
                    'workspace_id' => $ws->id,
                    'application_id' => $application->id,
                    'applicant_id' => $applicant->id,
                    'admission_cycle_id' => $cycle->id,
                    'lead_id' => $lead->id,
                    'current_funnel_stage' => $candidate['stage'],
                    'stage_synced_at' => now()->subHours(rand(2, 48)),
                ]
            );
        }
    }
}

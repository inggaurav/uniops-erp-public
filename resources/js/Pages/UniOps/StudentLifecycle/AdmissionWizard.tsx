import React, { useState } from 'react';
import { router, Head } from '@inertiajs/react';
import { User, GraduationCap, School, CheckCircle, Plus, Trash2, Calendar, FileText } from 'lucide-react';
import AppShell from '@/Layouts/AppShell';
import PortalShell from '@/Layouts/PortalShell';
import { WizardShell, WizardStep } from '@/Components/UI/WizardShell';
import { SectionHeader } from '@/Components/UI/SectionHeader';

interface Offering {
  id: number;
  capacity?: number;
  program?: { id: number; name: string; code?: string };
  cycle?: { id: number; name: string; academic_year?: string };
  campus?: { id: number; name: string };
}

interface AdmissionWizardProps {
  mode?: 'staff' | 'portal';
  applicant?: any;
  offerings?: Offering[];
  cycles?: any[];
  submitUrl: string;
}

const STEPS: WizardStep[] = [
  { id: 1, title: 'Personal Details', description: 'Name, DOB & contact info' },
  { id: 2, title: 'Qualifications', description: 'Academic records & scores' },
  { id: 3, title: 'Target Program', description: 'Intake cycle & offering' },
  { id: 4, title: 'Review & Submit', description: 'Verification & terms' },
];

export default function AdmissionWizard({
  mode = 'staff',
  applicant = {},
  offerings = [],
  cycles = [],
  submitUrl,
}: AdmissionWizardProps) {
  const [step, setStep] = useState<number>(1);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const [formData, setFormData] = useState({
    applicant: {
      first_name: applicant.first_name || '',
      middle_name: applicant.middle_name || '',
      last_name: applicant.last_name || '',
      date_of_birth: applicant.date_of_birth ? applicant.date_of_birth.substring(0, 10) : '2004-05-15',
      gender: applicant.gender || 'MALE',
      primary_email: applicant.primary_email || '',
      primary_phone: applicant.primary_phone || '',
      nationality: applicant.nationality || 'Indian',
      country_of_residence: applicant.country_of_residence || 'India',
    },
    address: {
      street_line1: applicant.addresses?.[0]?.street_line1 || '123 College Avenue',
      city: applicant.addresses?.[0]?.city || 'Bengaluru',
      state: applicant.addresses?.[0]?.state || 'Karnataka',
      postal_code: applicant.addresses?.[0]?.postal_code || '560001',
      country: applicant.addresses?.[0]?.country || 'India',
    },
    qualifications: applicant.qualifications?.length
      ? applicant.qualifications.map((q: any) => ({
          qualification_type: q.qualification_type || 'CLASS_12',
          institution_name: q.institution_name || '',
          board_or_university: q.board_or_university || 'State Board',
          year_of_passing: q.year_of_passing || 2024,
          percentage_or_gpa: q.percentage_or_gpa || 88.5,
        }))
      : [
          {
            qualification_type: 'CLASS_12',
            institution_name: 'National Public School',
            board_or_university: 'CBSE',
            year_of_passing: 2024,
            percentage_or_gpa: 88.5,
          },
        ],
    admission_offering_id: offerings[0]?.id || '',
    source_channel: mode === 'staff' ? 'STAFF_WIZARD' : 'PORTAL',
    notes: '',
    agreedToTerms: false,
  });

  const updateApplicantField = (field: string, val: any) => {
    setFormData((prev) => ({
      ...prev,
      applicant: { ...prev.applicant, [field]: val },
    }));
  };

  const updateAddressField = (field: string, val: any) => {
    setFormData((prev) => ({
      ...prev,
      address: { ...prev.address, [field]: val },
    }));
  };

  const addQualification = () => {
    setFormData((prev) => ({
      ...prev,
      qualifications: [
        ...prev.qualifications,
        {
          qualification_type: 'UNDERGRADUATE',
          institution_name: '',
          board_or_university: '',
          year_of_passing: 2024,
          percentage_or_gpa: 80.0,
        },
      ],
    }));
  };

  const removeQualification = (index: number) => {
    setFormData((prev) => ({
      ...prev,
      qualifications: prev.qualifications.filter((_: any, i: number) => i !== index),
    }));
  };

  const updateQualification = (index: number, field: string, val: any) => {
    setFormData((prev) => {
      const copy = [...prev.qualifications];
      copy[index] = { ...copy[index], [field]: val };
      return { ...prev, qualifications: copy };
    });
  };

  const handleNext = () => {
    setStep((s) => Math.min(s + 1, 4));
  };

  const handlePrev = () => {
    setStep((s) => Math.max(s - 1, 1));
  };

  const handleSubmit = () => {
    setIsSubmitting(true);
    setErrors({});

    router.post(submitUrl, formData, {
      onError: (errs) => {
        setErrors(errs);
        setIsSubmitting(false);
      },
      onFinish: () => setIsSubmitting(false),
    });
  };

  const selectedOffering = offerings.find((o) => String(o.id) === String(formData.admission_offering_id));

  const content = (
    <div className="space-y-6">
      <SectionHeader
        title={mode === 'staff' ? 'New Application Entry Wizard' : 'Apply for Admission'}
        description={
          mode === 'staff'
            ? 'Complete candidate profile, academic credentials and program selection on behalf of applicant.'
            : 'Fill out your admission form in 4 straightforward steps.'
        }
      />

      <WizardShell
        steps={STEPS}
        currentStep={step}
        onStepChange={setStep}
        onNext={handleNext}
        onPrev={handlePrev}
        onSubmit={handleSubmit}
        isSubmitting={isSubmitting}
        canNext={step < 4 || (formData.agreedToTerms && Boolean(formData.admission_offering_id))}
      >
        {/* Step 1: Personal Details */}
        {step === 1 && (
          <div className="space-y-6">
            <div className="flex items-center space-x-2 text-primary font-semibold border-b border-border pb-2">
              <User className="w-5 h-5" />
              <span>Personal Information</span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">First Name *</label>
                <input
                  type="text"
                  required
                  value={formData.applicant.first_name}
                  onChange={(e) => updateApplicantField('first_name', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Middle Name</label>
                <input
                  type="text"
                  value={formData.applicant.middle_name}
                  onChange={(e) => updateApplicantField('middle_name', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Last Name *</label>
                <input
                  type="text"
                  required
                  value={formData.applicant.last_name}
                  onChange={(e) => updateApplicantField('last_name', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Date of Birth *</label>
                <input
                  type="date"
                  required
                  value={formData.applicant.date_of_birth}
                  onChange={(e) => updateApplicantField('date_of_birth', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Gender *</label>
                <select
                  value={formData.applicant.gender}
                  onChange={(e) => updateApplicantField('gender', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                >
                  <option value="MALE">Male</option>
                  <option value="FEMALE">Female</option>
                  <option value="OTHER">Other</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Nationality</label>
                <input
                  type="text"
                  value={formData.applicant.nationality}
                  onChange={(e) => updateApplicantField('nationality', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Email Address *</label>
                <input
                  type="email"
                  required
                  value={formData.applicant.primary_email}
                  onChange={(e) => updateApplicantField('primary_email', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Phone Number *</label>
                <input
                  type="tel"
                  required
                  value={formData.applicant.primary_phone}
                  onChange={(e) => updateApplicantField('primary_phone', e.target.value)}
                  className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/20"
                />
              </div>
            </div>

            {/* Address */}
            <div className="pt-4 border-t border-border">
              <label className="block text-xs font-semibold text-muted-foreground uppercase mb-2">Permanent Address</label>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div className="md:col-span-3">
                  <input
                    type="text"
                    placeholder="Street Address Line 1"
                    value={formData.address.street_line1}
                    onChange={(e) => updateAddressField('street_line1', e.target.value)}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <input
                    type="text"
                    placeholder="City"
                    value={formData.address.city}
                    onChange={(e) => updateAddressField('city', e.target.value)}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <input
                    type="text"
                    placeholder="State / Province"
                    value={formData.address.state}
                    onChange={(e) => updateAddressField('state', e.target.value)}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <input
                    type="text"
                    placeholder="Postal Code"
                    value={formData.address.postal_code}
                    onChange={(e) => updateAddressField('postal_code', e.target.value)}
                    className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                  />
                </div>
              </div>
            </div>
          </div>
        )}

        {/* Step 2: Academic Qualifications */}
        {step === 2 && (
          <div className="space-y-6">
            <div className="flex items-center justify-between border-b border-border pb-2">
              <div className="flex items-center space-x-2 text-primary font-semibold">
                <GraduationCap className="w-5 h-5" />
                <span>Academic Credentials & Prior Education</span>
              </div>
              <button
                type="button"
                onClick={addQualification}
                className="inline-flex items-center text-xs font-semibold text-primary hover:underline"
              >
                <Plus className="w-3.5 h-3.5 mr-1" /> Add Qualification
              </button>
            </div>

            {formData.qualifications.map((q: any, idx: number) => (
              <div key={idx} className="p-4 bg-muted/40 border border-border rounded-xl space-y-3 relative">
                {formData.qualifications.length > 1 && (
                  <button
                    type="button"
                    onClick={() => removeQualification(idx)}
                    className="absolute top-3 right-3 text-muted-foreground hover:text-destructive"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                )}

                <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Type *</label>
                    <select
                      value={q.qualification_type}
                      onChange={(e) => updateQualification(idx, 'qualification_type', e.target.value)}
                      className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                    >
                      <option value="CLASS_10">Secondary (Class 10)</option>
                      <option value="CLASS_12">Higher Secondary (Class 12)</option>
                      <option value="DIPLOMA">Diploma</option>
                      <option value="UNDERGRADUATE">Bachelor's Degree</option>
                      <option value="POSTGRADUATE">Master's Degree</option>
                    </select>
                  </div>
                  <div className="md:col-span-2">
                    <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">
                      Institution / School Name *
                    </label>
                    <input
                      type="text"
                      required
                      placeholder="e.g. National Public School"
                      value={q.institution_name}
                      onChange={(e) => updateQualification(idx, 'institution_name', e.target.value)}
                      className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                    />
                  </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">
                      Board / University
                    </label>
                    <input
                      type="text"
                      placeholder="e.g. CBSE / State Board"
                      value={q.board_or_university}
                      onChange={(e) => updateQualification(idx, 'board_or_university', e.target.value)}
                      className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">Passing Year *</label>
                    <input
                      type="number"
                      min={1980}
                      max={2030}
                      value={q.year_of_passing}
                      onChange={(e) => updateQualification(idx, 'year_of_passing', parseInt(e.target.value, 10))}
                      className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">
                      Percentage / GPA *
                    </label>
                    <input
                      type="number"
                      step="0.01"
                      min={0}
                      max={100}
                      value={q.percentage_or_gpa}
                      onChange={(e) => updateQualification(idx, 'percentage_or_gpa', parseFloat(e.target.value))}
                      className="w-full bg-background border border-input rounded-lg px-3 py-2 text-sm"
                    />
                  </div>
                </div>
              </div>
            ))}
          </div>
        )}

        {/* Step 3: Program & Cycle Selection */}
        {step === 3 && (
          <div className="space-y-6">
            <div className="flex items-center space-x-2 text-primary font-semibold border-b border-border pb-2">
              <School className="w-5 h-5" />
              <span>Target Academic Program & Intake</span>
            </div>

            <div>
              <label className="block text-xs font-semibold text-muted-foreground uppercase mb-2">
                Select Program Offering *
              </label>
              <div className="grid grid-cols-1 gap-3">
                {offerings.map((off) => {
                  const isSelected = String(formData.admission_offering_id) === String(off.id);
                  return (
                    <div
                      key={off.id}
                      onClick={() => setFormData((p) => ({ ...p, admission_offering_id: off.id }))}
                      className={`p-4 rounded-xl border cursor-pointer transition flex items-center justify-between ${
                        isSelected
                          ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                          : 'border-border bg-card hover:bg-muted/40'
                      }`}
                    >
                      <div>
                        <div className="font-bold text-base text-foreground">
                          {off.program?.name || 'Academic Program'}
                        </div>
                        <div className="text-xs text-muted-foreground mt-1 flex items-center gap-3">
                          <span>Code: {off.program?.code || 'N/A'}</span>
                          <span>•</span>
                          <span>Cycle: {off.cycle?.name || 'Fall 2026'}</span>
                          <span>•</span>
                          <span>Campus: {off.campus?.name || 'Main Campus'}</span>
                        </div>
                      </div>
                      <div
                        className={`w-5 h-5 rounded-full border flex items-center justify-center ${
                          isSelected ? 'border-primary bg-primary text-white' : 'border-input'
                        }`}
                      >
                        {isSelected && <CheckCircle className="w-4 h-4" />}
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-muted-foreground uppercase mb-1">
                Applicant Statement / Notes
              </label>
              <textarea
                rows={3}
                placeholder="Optional remarks or notes for admission counselors..."
                value={formData.notes}
                onChange={(e) => setFormData((p) => ({ ...p, notes: e.target.value }))}
                className="w-full bg-background border border-input rounded-lg p-3 text-sm focus:ring-2 focus:ring-primary/20"
              />
            </div>
          </div>
        )}

        {/* Step 4: Review & Submit */}
        {step === 4 && (
          <div className="space-y-6">
            <div className="flex items-center space-x-2 text-primary font-semibold border-b border-border pb-2">
              <FileText className="w-5 h-5" />
              <span>Application Summary & Declarations</span>
            </div>

            {/* Readback cards */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="bg-muted/40 border border-border rounded-xl p-4 space-y-2">
                <div className="text-xs font-bold text-muted-foreground uppercase">Candidate Profile</div>
                <div className="font-bold text-base text-foreground">
                  {formData.applicant.first_name} {formData.applicant.last_name}
                </div>
                <div className="text-xs text-muted-foreground space-y-1">
                  <div>Email: {formData.applicant.primary_email}</div>
                  <div>Phone: {formData.applicant.primary_phone}</div>
                  <div>DOB: {formData.applicant.date_of_birth} ({formData.applicant.gender})</div>
                  <div>Nationality: {formData.applicant.nationality}</div>
                </div>
              </div>

              <div className="bg-muted/40 border border-border rounded-xl p-4 space-y-2">
                <div className="text-xs font-bold text-muted-foreground uppercase">Target Program Offering</div>
                <div className="font-bold text-base text-primary">
                  {selectedOffering?.program?.name || 'Selected Program'}
                </div>
                <div className="text-xs text-muted-foreground space-y-1">
                  <div>Cycle: {selectedOffering?.cycle?.name || 'AY 2026'}</div>
                  <div>Campus: {selectedOffering?.campus?.name || 'Main Campus'}</div>
                  <div>Entry Mode: {mode === 'staff' ? 'Staff Direct Entry' : 'Online Applicant Portal'}</div>
                </div>
              </div>
            </div>

            {/* Qualifications Summary */}
            <div className="bg-muted/40 border border-border rounded-xl p-4">
              <div className="text-xs font-bold text-muted-foreground uppercase mb-2">Academic Qualifications</div>
              <div className="space-y-1">
                {formData.qualifications.map((q: any, i: number) => (
                  <div key={i} className="text-xs flex justify-between border-b border-border/50 py-1.5">
                    <span>
                      <strong>{q.qualification_type}</strong> — {q.institution_name} ({q.board_or_university})
                    </span>
                    <span className="font-semibold text-foreground">
                      {q.percentage_or_gpa}% ({q.year_of_passing})
                    </span>
                  </div>
                ))}
              </div>
            </div>

            {/* Terms checkbox */}
            <div className="pt-2">
              <label className="flex items-start space-x-3 cursor-pointer">
                <input
                  type="checkbox"
                  checked={formData.agreedToTerms}
                  onChange={(e) => setFormData((p) => ({ ...p, agreedToTerms: e.target.checked }))}
                  className="mt-1 rounded border-input text-primary focus:ring-primary h-4 w-4"
                />
                <span className="text-xs text-muted-foreground leading-relaxed">
                  I hereby declare that all information provided in this application is true, accurate, and complete. I
                  understand that any false statement or omission may result in the disqualification of this
                  application or cancellation of admission.
                </span>
              </label>
            </div>

            {Object.keys(errors).length > 0 && (
              <div className="p-3 bg-destructive/10 border border-destructive/20 rounded-lg text-xs text-destructive">
                Please correct the highlighted errors before submitting.
              </div>
            )}
          </div>
        )}
      </WizardShell>
    </div>
  );

  return mode === 'staff' ? (
    <AppShell title="Admission Wizard">{content}</AppShell>
  ) : (
    <PortalShell title="New Admission Application">{content}</PortalShell>
  );
}

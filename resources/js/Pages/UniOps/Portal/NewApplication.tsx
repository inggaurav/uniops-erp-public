import React from 'react';
import AdmissionWizard from '../StudentLifecycle/AdmissionWizard';

interface NewApplicationProps {
  applicant: any;
  offerings: any[];
  cycles: any[];
  submitUrl: string;
}

export default function NewApplication(props: NewApplicationProps) {
  return <AdmissionWizard mode="portal" {...props} />;
}

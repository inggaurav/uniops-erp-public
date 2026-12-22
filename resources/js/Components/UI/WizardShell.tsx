import React from 'react';
import { Check } from 'lucide-react';
import { Card } from './Card';
import { Button } from './Button';

export interface WizardStep {
  id: number;
  title: string;
  description?: string;
}

interface WizardShellProps {
  steps: WizardStep[];
  currentStep: number;
  onStepChange?: (step: number) => void;
  onNext?: () => void;
  onPrev?: () => void;
  onSubmit?: () => void;
  isSubmitting?: boolean;
  canNext?: boolean;
  children: React.ReactNode;
  submitLabel?: string;
}

export const WizardShell: React.FC<WizardShellProps> = ({
  steps,
  currentStep,
  onStepChange,
  onNext,
  onPrev,
  onSubmit,
  isSubmitting = false,
  canNext = true,
  children,
  submitLabel = 'Submit Application',
}) => {
  const isFirst = currentStep === 1;
  const isLast = currentStep === steps.length;
  const progressPercent = ((currentStep - 1) / (steps.length - 1)) * 100;

  return (
    <div className="max-w-4xl mx-auto space-y-6">
      {/* Progress Bar & Steps */}
      <div className="bg-card border border-border rounded-xl p-6 shadow-sm">
        <div className="relative mb-6">
          <div className="overflow-hidden h-2 mb-4 text-xs flex rounded-full bg-secondary">
            <div
              style={{ width: `${progressPercent}%` }}
              className="shadow-none flex flex-col text-center whitespace-nowrap text-white justify-center bg-primary transition-all duration-500"
            />
          </div>
        </div>

        <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
          {steps.map((step) => {
            const isCompleted = currentStep > step.id;
            const isCurrent = currentStep === step.id;

            return (
              <div
                key={step.id}
                onClick={() => isCompleted && onStepChange && onStepChange(step.id)}
                className={`flex items-center space-x-3 p-2 rounded-lg transition ${
                  isCompleted ? 'cursor-pointer hover:bg-secondary/40' : ''
                }`}
              >
                <div
                  className={`w-8 h-8 rounded-full flex items-center justify-center font-bold text-xs shrink-0 transition ${
                    isCompleted
                      ? 'bg-emerald-500 text-white'
                      : isCurrent
                      ? 'bg-primary text-primary-foreground ring-4 ring-primary/20'
                      : 'bg-secondary text-muted-foreground'
                  }`}
                >
                  {isCompleted ? <Check className="w-4 h-4" /> : step.id}
                </div>
                <div className="min-w-0">
                  <div
                    className={`text-xs font-semibold truncate ${
                      isCurrent ? 'text-primary' : isCompleted ? 'text-foreground' : 'text-muted-foreground'
                    }`}
                  >
                    {step.title}
                  </div>
                  {step.description && (
                    <div className="text-[10px] text-muted-foreground truncate hidden md:block">
                      {step.description}
                    </div>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Main Form Content */}
      <Card className="p-6 md:p-8 shadow-sm">{children}</Card>

      {/* Step Navigation Controls */}
      <div className="flex items-center justify-between pt-2">
        <Button
          type="button"
          variant="outline"
          onClick={onPrev}
          disabled={isFirst || isSubmitting}
          className="px-6"
        >
          Previous Step
        </Button>

        {isLast ? (
          <Button
            type="button"
            variant="primary"
            onClick={onSubmit}
            disabled={!canNext || isSubmitting}
            className="px-8 bg-emerald-600 hover:bg-emerald-700 text-white"
          >
            {isSubmitting ? 'Submitting...' : submitLabel}
          </Button>
        ) : (
          <Button
            type="button"
            variant="primary"
            onClick={onNext}
            disabled={!canNext || isSubmitting}
            className="px-8"
          >
            Continue to Step {currentStep + 1}
          </Button>
        )}
      </div>
    </div>
  );
};

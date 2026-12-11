import { useState } from "react";
import { Flag, CheckCircle, ShieldAlert } from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";

type ReportTargetType = "user" | "post" | "comment" | "story" | "message_reference";

interface ReportSubmitOutcome {
  ok: boolean;
  reportId?: string;
  status?: string;
  error?: string;
}

interface ReportUserModalProps {
  isOpen: boolean;
  onClose: () => void;
  targetUserId: string;
  targetUserName: string;
  targetType?: ReportTargetType;
  targetId?: string;
  targetLabel?: string;
  onSubmitReport: (
    userId: string,
    userName: string,
    reason: string,
    notes: string,
    options?: { targetType?: ReportTargetType; targetId?: string }
  ) => Promise<ReportSubmitOutcome | boolean | void> | ReportSubmitOutcome | boolean | void;
}

const REPORT_REASONS = [
  "Cyberbullying",
  "Harassment",
  "Suspicious behavior",
  "Grooming concern",
  "Inappropriate content",
  "Threats",
  "Something else"
];

export function ReportUserModal({
  isOpen,
  onClose,
  targetUserId,
  targetUserName,
  targetType = "user",
  targetId,
  targetLabel,
  onSubmitReport
}: ReportUserModalProps) {
  const [selectedReason, setSelectedReason] = useState<string>("");
  const [notes, setNotes] = useState<string>("");
  const [isSubmitted, setIsSubmitted] = useState<boolean>(false);
  const [submittedMeta, setSubmittedMeta] = useState<{ reportId?: string; status?: string }>({});
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  const targetTypeTitle =
    targetType === "post"
      ? "Post"
      : targetType === "story"
      ? "Story"
      : targetType === "message_reference"
      ? "Message"
      : targetType === "comment"
      ? "Comment"
      : "User";

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedReason || isSubmitting) return;
    setSubmitError(null);
    setIsSubmitting(true);
    try {
      const result = await onSubmitReport(targetUserId, targetUserName, selectedReason, notes, {
        targetType,
        targetId
      });
      if (result === false || (typeof result === "object" && result !== null && !result.ok)) {
        const errMsg = typeof result === "object" && result !== null ? result.error : undefined;
        setSubmitError(errMsg || "Unable to submit report right now. Please try again.");
        return;
      }
      if (typeof result === "object" && result !== null) {
        setSubmittedMeta({ reportId: result.reportId, status: result.status });
      }
      setIsSubmitted(true);
    } catch (err: any) {
      setSubmitError(err?.message || "Unable to submit report right now.");
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleModalClose = () => {
    setIsSubmitted(false);
    setSubmittedMeta({});
    setSelectedReason("");
    setNotes("");
    setSubmitError(null);
    onClose();
  };

  return (
    <Dialog open={isOpen} onOpenChange={handleModalClose}>
      <DialogContent className="sm:max-w-md p-6 rounded-2xl bg-white border-border shadow-xl">
        {!isSubmitted ? (
          <form onSubmit={handleSubmit} className="space-y-5">
            <DialogHeader className="text-left space-y-1 pr-8">
              <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                <div className="w-10 h-10 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center">
                  <Flag className="w-5 h-5" />
                </div>
                <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                  Reporting {targetTypeTitle}
                </span>
              </div>
              <DialogTitle className="text-xl font-bold text-foreground">
                Report {targetUserName}
              </DialogTitle>
              <DialogDescription className="text-sm text-muted-foreground">
                {targetLabel ? `${targetLabel} · ` : ""}
                Why are you reporting this {targetTypeTitle.toLowerCase()}? Raw private message logs remain protected.
              </DialogDescription>
            </DialogHeader>

            {/* Categorical Reasons */}
            <div className="space-y-2">
              <label className="text-xs font-semibold text-foreground uppercase tracking-wider">
                Select a reason
              </label>
              <div className="grid grid-cols-1 gap-1.5 max-h-48 overflow-y-auto pr-1">
                {REPORT_REASONS.map(reason => (
                  <label
                    key={reason}
                    className={`flex items-center gap-3 p-2.5 rounded-xl border text-sm cursor-pointer transition-all ${
                      selectedReason === reason
                        ? "border-primary bg-accent/40 font-medium text-foreground"
                        : "border-border hover:bg-muted/50 text-foreground"
                    }`}
                  >
                    <input
                      type="radio"
                      name="reportReason"
                      value={reason}
                      checked={selectedReason === reason}
                      onChange={() => setSelectedReason(reason)}
                      className="text-primary focus:ring-primary h-4 w-4"
                    />
                    <span>{reason}</span>
                  </label>
                ))}
              </div>
            </div>

            {/* Additional Information */}
            <div className="space-y-2">
              <label className="text-xs font-semibold text-foreground uppercase tracking-wider">
                Additional information (Optional)
              </label>
              <Textarea
                placeholder="Describe what occurred or paste relevant details..."
                value={notes}
                onChange={e => setNotes(e.target.value)}
                rows={3}
                className="resize-none rounded-xl border-border focus-visible:ring-primary text-sm"
              />
            </div>

            {submitError && (
              <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-medium">
                {submitError}
              </div>
            )}

            <DialogFooter className="flex flex-row justify-end gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={handleModalClose}
                className="rounded-xl border-border hover:bg-muted px-4"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={!selectedReason || isSubmitting}
                className="rounded-xl bg-primary hover:bg-primary/90 text-white font-medium px-5"
              >
                {isSubmitting ? "Submitting..." : "Submit Report"}
              </Button>
            </DialogFooter>
          </form>
        ) : (
          <div className="text-center py-4 space-y-4">
            <div className="w-14 h-14 rounded-full bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center animate-in zoom-in-75">
              <CheckCircle className="w-8 h-8" />
            </div>
            <div className="space-y-1.5">
              <h3 className="text-lg font-bold text-foreground">Report submitted</h3>
              <p className="text-sm text-muted-foreground max-w-xs mx-auto">
                Thank you for helping keep SafeSphere safe. An authorized guardian reviewer can now inspect this report.
              </p>
              {submittedMeta.reportId && (
                <div className="text-[11px] font-mono text-muted-foreground pt-1">
                  Reference: <strong className="text-foreground">{submittedMeta.reportId}</strong> · Status:{" "}
                  <span className="capitalize font-semibold text-primary">{submittedMeta.status || "submitted"}</span>
                </div>
              )}
            </div>
            <div className="p-3 bg-muted/60 rounded-xl text-xs text-muted-foreground flex items-center gap-2 text-left">
              <ShieldAlert className="w-4 h-4 text-primary shrink-0" />
              <span>Guardians see high-level safety signals only; private chat logs are never exposed.</span>
            </div>
            <Button
              type="button"
              onClick={handleModalClose}
              className="w-full rounded-xl bg-primary text-white font-medium"
            >
              Done
            </Button>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

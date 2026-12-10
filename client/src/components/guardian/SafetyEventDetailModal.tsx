import { useState, useEffect } from "react";
import {
  ShieldAlert,
  Lock,
  Clock,
  CheckCircle,
  AlertTriangle,
  Ban,
  UserX,
  FileCheck
} from "lucide-react";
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
import { SafetyEvent } from "@/contexts/SocialStateContext";

interface SafetyEventDetailModalProps {
  event: SafetyEvent | null;
  isOpen: boolean;
  onClose: () => void;
  onMarkReviewed: (
    eventId: string,
    options?: { reviewDecision?: string; resolutionNotes?: string }
  ) => Promise<boolean> | void;
  onRestrictContact: (
    contactId: string,
    contactName: string,
    childId?: string
  ) => Promise<boolean> | void;
  onBlockContact: (
    contactId: string,
    contactName: string,
    childId?: string
  ) => Promise<boolean> | void;
  onResolveEvent: (
    eventId: string,
    options?: { reviewDecision?: string; resolutionNotes?: string }
  ) => Promise<boolean> | void;
}

export function SafetyEventDetailModal({
  event,
  isOpen,
  onClose,
  onMarkReviewed,
  onRestrictContact,
  onBlockContact,
  onResolveEvent
}: SafetyEventDetailModalProps) {
  const [reviewDecision, setReviewDecision] = useState<string>("acknowledged");
  const [resolutionNotes, setResolutionNotes] = useState<string>("");
  const [isBusy, setIsBusy] = useState<boolean>(false);

  useEffect(() => {
    if (event) {
      setReviewDecision(
        event.reviewDecision && event.reviewDecision !== "none" ? event.reviewDecision : "acknowledged"
      );
      setResolutionNotes(event.resolutionNotes || "");
    }
  }, [event?.id]);

  if (!event) return null;

  const runAction = async (fn: () => Promise<boolean> | void) => {
    if (isBusy) return;
    setIsBusy(true);
    try {
      const ok = await fn();
      if (ok !== false) {
        onClose();
      }
    } finally {
      setIsBusy(false);
    }
  };

  const getSeverityBadge = () => {
    switch (event.severity) {
      case "high":
        return (
          <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
            HIGH · Requires Review
          </span>
        );
      case "medium":
        return (
          <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
            MEDIUM · Attention
          </span>
        );
      case "low":
        return (
          <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
            LOW · Informational
          </span>
        );
    }
  };

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent className="sm:max-w-lg p-6 rounded-2xl bg-white border-border shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
        <DialogHeader className="space-y-2 text-left">
          <div className="flex items-center justify-between">
            {getSeverityBadge()}
            <div className="text-xs text-muted-foreground flex items-center gap-1.5 font-medium">
              <Clock className="w-3.5 h-3.5" />
              {event.timestamp}
            </div>
          </div>
          <DialogTitle className="text-xl font-black text-foreground">
            {event.title}
          </DialogTitle>
          <DialogDescription className="text-xs text-muted-foreground">
            Category: <strong className="text-foreground">{event.category}</strong> · Status:{" "}
            <span className="capitalize font-semibold text-foreground">{event.status}</span>
          </DialogDescription>
        </DialogHeader>

        {/* General Reason & Context */}
        <div className="p-3.5 bg-muted/30 rounded-xl border border-border text-sm text-foreground leading-relaxed">
          {event.detail}
        </div>

        {/* Detected Contextual Signals */}
        <div className="space-y-2">
          <label className="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
            <AlertTriangle className="w-3.5 h-3.5 text-amber-500" />
            Detected Contextual Signals
          </label>
          <div className="p-3 bg-amber-50/40 border border-amber-200/60 rounded-xl space-y-1.5 text-xs text-amber-950">
            {event.signals && event.signals.length > 0 ? (
              event.signals.map((sig, idx) => (
                <div key={idx} className="flex items-start gap-2">
                  <span className="text-amber-600 font-bold">•</span>
                  <span>{sig}</span>
                </div>
              ))
            ) : (
              <div>Standard safety scan threshold verified.</div>
            )}
          </div>
        </div>

        {/* Conversation Content Privacy Guarantee */}
        <div className="p-3.5 bg-indigo-50/70 border border-indigo-200 rounded-xl flex items-center justify-between text-xs text-indigo-950">
          <div className="flex items-center gap-2">
            <Lock className="w-4 h-4 text-primary shrink-0" />
            <div>
              <div className="font-bold">Conversation content: 🔒 Private</div>
              <div className="text-[11px] text-indigo-900/80">
                SafeSphere protects child peer confidentiality. Message logs are masked.
              </div>
            </div>
          </div>
          <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white text-indigo-700 border border-indigo-200 shrink-0">
            Private Access
          </span>
        </div>

        {/* Recommended Action */}
        <div className="space-y-1.5">
          <label className="text-xs font-bold text-foreground uppercase tracking-wider">
            Recommended Action
          </label>
          <div className="text-xs text-muted-foreground bg-muted/20 p-3 rounded-xl border border-border">
            {event.recommendedAction}
          </div>
        </div>

        {/* Review Decision & Notes */}
        <div className="space-y-2">
          <div className="flex items-center justify-between gap-2">
            <label className="text-xs font-bold text-foreground uppercase tracking-wider">
              Review Decision
            </label>
            <select
              value={reviewDecision}
              onChange={e => setReviewDecision(e.target.value)}
              className="h-8 rounded-lg border border-border bg-white px-2.5 text-xs font-medium text-foreground"
            >
              <option value="acknowledged">Acknowledged</option>
              <option value="warning_issued">Guidance / Warning Issued</option>
              <option value="contact_restricted">Contact Restricted</option>
              <option value="user_blocked">User Blocked</option>
              <option value="content_removed">Content Flagged / Removed</option>
              <option value="dismissed">Dismissed (No Risk)</option>
            </select>
          </div>
          <Textarea
            value={resolutionNotes}
            onChange={e => setResolutionNotes(e.target.value)}
            placeholder="Optional reviewer decision notes..."
            rows={2}
            className="resize-none rounded-xl border-border text-xs"
          />
        </div>

        {/* Working Action Buttons */}
        <DialogFooter className="flex flex-col sm:flex-row flex-wrap gap-2 pt-2 border-t border-border">
          {event.relatedContactId && (
            <>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={isBusy}
                onClick={() => {
                  void runAction(() =>
                    onRestrictContact(
                      event.relatedContactId!,
                      event.relatedContactName || "User",
                      event.childId || undefined
                    )
                  );
                }}
                className="rounded-xl border-amber-200 text-amber-800 hover:bg-amber-50 text-xs font-semibold h-9"
              >
                <Ban className="w-3.5 h-3.5 mr-1.5" />
                Restrict Contact
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={isBusy}
                onClick={() => {
                  void runAction(() =>
                    onBlockContact(
                      event.relatedContactId!,
                      event.relatedContactName || "User",
                      event.childId || undefined
                    )
                  );
                }}
                className="rounded-xl border-rose-200 text-rose-700 hover:bg-rose-50 text-xs font-semibold h-9"
              >
                <UserX className="w-3.5 h-3.5 mr-1.5" />
                Block
              </Button>
            </>
          )}

          {event.status === "open" ? (
            <Button
              type="button"
              size="sm"
              disabled={isBusy}
              onClick={() => {
                void runAction(() =>
                  onMarkReviewed(event.id, { reviewDecision, resolutionNotes: resolutionNotes.trim() })
                );
              }}
              className="rounded-xl bg-primary hover:bg-primary/90 text-white font-semibold text-xs h-9 px-4"
            >
              <CheckCircle className="w-3.5 h-3.5 mr-1.5" />
              Mark as Reviewed
            </Button>
          ) : (
            <Button
              type="button"
              size="sm"
              disabled={isBusy}
              onClick={() => {
                void runAction(() =>
                  onResolveEvent(event.id, { reviewDecision, resolutionNotes: resolutionNotes.trim() })
                );
              }}
              className="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs h-9 px-4"
            >
              <FileCheck className="w-3.5 h-3.5 mr-1.5" />
              Resolve Event
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

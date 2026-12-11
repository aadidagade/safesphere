import { useState, useEffect } from "react";
import {
  ShieldAlert,
  Lock,
  Clock,
  CheckCircle,
  AlertTriangle,
  Ban,
  UserX,
  FileCheck,
  TrendingUp,
  Layers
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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import { SafetyEvent } from "@/contexts/SocialStateContext";
import { summarizeSafetyEventWithPhp, SafetyEventSummaryResponseDto } from "@/services/api";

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
  const [summaryData, setSummaryData] = useState<SafetyEventSummaryResponseDto | null>(null);
  const [summaryLoading, setSummaryLoading] = useState<boolean>(false);
  const [summaryError, setSummaryError] = useState<string | null>(null);

  useEffect(() => {
    if (event) {
      setReviewDecision(
        event.reviewDecision && event.reviewDecision !== "none" ? event.reviewDecision : "acknowledged"
      );
      setResolutionNotes(event.reviewNotes || event.resolutionNotes || "");
      setSummaryData(null);
      setSummaryError(null);
    }
  }, [event?.id]);

  const handleGenerateSummary = async () => {
    if (!event || summaryLoading) return;
    setSummaryLoading(true);
    setSummaryError(null);
    try {
      const res = await summarizeSafetyEventWithPhp(event.id);
      setSummaryData(res);
    } catch (err: any) {
      setSummaryError(err?.message || "Unable to load event summary.");
    } finally {
      setSummaryLoading(false);
    }
  };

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
      <DialogContent className="sm:max-w-lg p-0 rounded-2xl bg-white border-border shadow-2xl max-h-[calc(100dvh-2rem)] flex flex-col overflow-hidden gap-0">
        <DialogHeader className="space-y-2 text-left px-5 sm:px-6 pt-5 pb-3.5 pr-12 border-b border-border shrink-0">
          <div className="flex flex-wrap items-center justify-between gap-2">
            {getSeverityBadge()}
            <div className="text-xs text-muted-foreground flex items-center gap-1.5 font-medium">
              <Clock className="w-3.5 h-3.5" />
              {event.timestamp}
            </div>
          </div>
          <DialogTitle className="text-lg sm:text-xl font-black text-foreground">
            {event.title}
          </DialogTitle>
          <DialogDescription className="text-xs text-muted-foreground">
            Category: <strong className="text-foreground">{event.category}</strong> · Status:{" "}
            <span className="capitalize font-semibold text-foreground">
              {(event.reviewWorkflowStatus || event.status).replace(/_/g, " ")}
            </span>
            {typeof event.confidenceScore === "number" && event.confidenceScore > 0 && (
              <>
                {" "}
                · Confidence:{" "}
                <span className="font-semibold text-foreground">
                  {Math.round(event.confidenceScore * 100)}%
                </span>
              </>
            )}
            {typeof event.incidentCount === "number" && event.incidentCount > 1 && (
              <> · Incidents: {event.incidentCount}</>
            )}
          </DialogDescription>
        </DialogHeader>

        <div className="flex-1 min-h-0 overflow-y-auto px-5 sm:px-6 py-4 space-y-4">

        {/* General Reason & Context */}
        <div className="p-3.5 bg-muted/30 rounded-xl border border-border text-sm text-foreground leading-relaxed space-y-2">
          <div>{event.detail}</div>
          {event.evidenceReferences && event.evidenceReferences.length > 0 && (
            <div className="flex flex-wrap gap-1.5 pt-1">
              <span className="text-[11px] font-semibold text-muted-foreground">Evidence Refs:</span>
              {event.evidenceReferences.map((ref, idx) => (
                <span key={idx} className="text-[10px] font-mono bg-white px-2 py-0.5 rounded border border-border">
                  {ref}
                </span>
              ))}
            </div>
          )}
        </div>

        {/* Evidence-Grounded Event Summary */}
        <div className="space-y-2">
          <div className="flex items-center justify-between gap-2">
            <label className="text-xs font-bold text-foreground uppercase tracking-wider">
              Guardian Safety Brief
            </label>
            <Button
              type="button"
              size="sm"
              variant="outline"
              disabled={summaryLoading}
              onClick={() => void handleGenerateSummary()}
              className="h-7 px-2.5 rounded-lg text-[11px] font-semibold"
            >
              {summaryLoading ? "Generating..." : summaryData ? "Refresh Summary" : "Generate Summary"}
            </Button>
          </div>
          {summaryError && (
            <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
              {summaryError}
            </div>
          )}
          {summaryData && (
            <div className="p-3 rounded-xl border border-indigo-200 bg-indigo-50/40 space-y-2 text-xs">
              <div className="font-semibold text-foreground">{summaryData.summary}</div>
              {summaryData.confirmedFacts.length > 0 && (
                <div>
                  <div className="text-[11px] font-bold text-indigo-900">Confirmed Facts:</div>
                  <ul className="list-disc pl-4 text-muted-foreground space-y-0.5">
                    {summaryData.confirmedFacts.map((f, i) => (
                      <li key={i}>{f}</li>
                    ))}
                  </ul>
                </div>
              )}
              {summaryData.possibleConcerns.length > 0 && (
                <div>
                  <div className="text-[11px] font-bold text-amber-900">Possible Concerns:</div>
                  <ul className="list-disc pl-4 text-muted-foreground space-y-0.5">
                    {summaryData.possibleConcerns.map((c, i) => (
                      <li key={i}>{c}</li>
                    ))}
                  </ul>
                </div>
              )}
              <div className="text-[10px] text-muted-foreground italic">{summaryData.aiDisclosure}</div>
            </div>
          )}
        </div>

        {/* Contextual Risk Timeline (Phase 6) */}
        {(() => {
          const allSignals = event.signals || [];
          let trajectory: string | null = null;
          let firstIndicator: string | null = null;
          let pattern: string | null = null;
          const otherSignals: string[] = [];

          for (const sig of allSignals) {
            const trimmed = sig.trim();
            if (/^Trajectory:/i.test(trimmed)) {
              trajectory = trimmed.replace(/^Trajectory:\s*/i, "");
            } else if (/^First indicator:/i.test(trimmed)) {
              firstIndicator = trimmed.replace(/^First indicator:\s*/i, "");
            } else if (/^Pattern:/i.test(trimmed)) {
              pattern = trimmed.replace(/^Pattern:\s*/i, "");
            } else {
              otherSignals.push(trimmed);
            }
          }

          const hasTimeline = !!(trajectory || firstIndicator || pattern || (event.incidentCount && event.incidentCount > 1));

          return (
            <>
              {hasTimeline && (
                <div className="space-y-2">
                  <label className="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                    <TrendingUp className="w-3.5 h-3.5 text-primary" />
                    Contextual Risk Timeline
                  </label>
                  <div className="p-3.5 bg-indigo-50/50 border border-indigo-200/70 rounded-xl grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs text-indigo-950">
                    {firstIndicator && (
                      <div className="bg-white/80 p-2.5 rounded-lg border border-indigo-100">
                        <div className="text-[10px] font-bold uppercase text-muted-foreground flex items-center gap-1">
                          <Clock className="w-3 h-3 text-primary" /> First Indicator
                        </div>
                        <div className="font-semibold mt-0.5">{firstIndicator}</div>
                      </div>
                    )}
                    {trajectory && (
                      <div className="bg-white/80 p-2.5 rounded-lg border border-indigo-100">
                        <div className="text-[10px] font-bold uppercase text-muted-foreground flex items-center gap-1">
                          <TrendingUp className="w-3 h-3 text-primary" /> Trajectory
                        </div>
                        <div className="font-semibold mt-0.5">{trajectory}</div>
                      </div>
                    )}
                    {pattern && (
                      <div className="bg-white/80 p-2.5 rounded-lg border border-indigo-100 sm:col-span-2">
                        <div className="text-[10px] font-bold uppercase text-muted-foreground flex items-center gap-1">
                          <Layers className="w-3 h-3 text-primary" /> Detected Pattern
                        </div>
                        <div className="font-semibold mt-0.5">{pattern}</div>
                      </div>
                    )}
                    {typeof event.incidentCount === "number" && event.incidentCount > 1 && (
                      <div className="bg-white/80 p-2.5 rounded-lg border border-indigo-100 sm:col-span-2 flex items-center justify-between">
                        <span className="text-[11px] font-semibold text-muted-foreground">Merged Incident Count</span>
                        <span className="font-bold text-amber-800">{event.incidentCount} related detections</span>
                      </div>
                    )}
                  </div>
                </div>
              )}

              {/* Detected Contextual Signals */}
              <div className="space-y-2">
                <label className="text-xs font-bold text-foreground uppercase tracking-wider flex items-center gap-1.5">
                  <AlertTriangle className="w-3.5 h-3.5 text-amber-500" />
                  Detected Contextual Signals
                </label>
                <div className="p-3 bg-amber-50/40 border border-amber-200/60 rounded-xl space-y-1.5 text-xs text-amber-950">
                  {otherSignals.length > 0 ? (
                    otherSignals.map((sig, idx) => (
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
            </>
          );
        })()}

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
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <label className="text-xs font-bold text-foreground uppercase tracking-wider">
              Review Decision
            </label>
            <Select value={reviewDecision} onValueChange={setReviewDecision}>
              <SelectTrigger size="sm" className="w-full sm:w-52 rounded-lg bg-white text-xs font-medium">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="acknowledged">Acknowledged</SelectItem>
                <SelectItem value="warning_issued">Guidance / Warning Issued</SelectItem>
                <SelectItem value="contact_restricted">Contact Restricted</SelectItem>
                <SelectItem value="user_blocked">User Blocked</SelectItem>
                <SelectItem value="content_removed">Content Flagged / Removed</SelectItem>
                <SelectItem value="dismissed">Dismissed (No Risk)</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <Textarea
            value={resolutionNotes}
            onChange={e => setResolutionNotes(e.target.value)}
            placeholder="Optional reviewer decision notes..."
            rows={2}
            className="resize-none rounded-xl border-border text-xs"
          />
        </div>
        </div>

        {/* Working Action Buttons */}
        <DialogFooter className="flex flex-col sm:flex-row flex-wrap gap-2 px-5 sm:px-6 py-3.5 border-t border-border bg-white shrink-0">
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

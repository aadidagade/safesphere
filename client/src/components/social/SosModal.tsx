import { useState, useEffect } from "react";
import {
  AlertOctagon,
  CheckCircle2,
  MapPin,
  PhoneCall,
  ShieldAlert,
  ArrowLeft,
  RefreshCw,
  XCircle,
  Clock
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogTitle
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { useSocialState } from "@/contexts/SocialStateContext";

interface SosModalProps {
  isOpen: boolean;
  onClose: () => void;
  onConfirmSOS: (
    locationShared: boolean,
    clientRequestId?: string
  ) => Promise<boolean | void> | boolean | void;
}

export function SosModal({ isOpen, onClose, onConfirmSOS }: SosModalProps) {
  const { guardianAccount, emergencyContacts, sosState, retrySOSDispatch, cancelSOS } = useSocialState();
  const [step, setStep] = useState<"confirm" | "status">("confirm");
  // Privacy default: explicit opt-in only, disabled by default
  const [locationEnabled, setLocationEnabled] = useState<boolean>(false);
  const [isSending, setIsSending] = useState<boolean>(false);
  const [isRetrying, setIsRetrying] = useState<boolean>(false);
  const [isCancelling, setIsCancelling] = useState<boolean>(false);
  const [sendError, setSendError] = useState<string | null>(null);
  const [clientRequestId, setClientRequestId] = useState<string>(
    () => `sosreq_${Date.now().toString(36)}`
  );

  useEffect(() => {
    if (isOpen) {
      if (sosState.active || sosState.status === "failed") {
        setStep("status");
      } else {
        setStep("confirm");
        setClientRequestId(`sosreq_${Date.now().toString(36)}`);
      }
      setSendError(null);
    }
  }, [isOpen, sosState.active, sosState.status]);

  const handleSendSOS = async () => {
    if (isSending) return;
    setSendError(null);
    setIsSending(true);
    try {
      const ok = await onConfirmSOS(locationEnabled, clientRequestId);
      if (ok === false) {
        setSendError("Unable to send SOS right now. Please try again.");
        return;
      }
      setStep("status");
    } catch (err: any) {
      setSendError(err?.message || "Unable to send SOS right now.");
    } finally {
      setIsSending(false);
    }
  };

  const handleRetry = async () => {
    if (!sosState.id || isRetrying) return;
    setIsRetrying(true);
    try {
      await retrySOSDispatch(sosState.id);
    } finally {
      setIsRetrying(false);
    }
  };

  const handleCancel = async () => {
    if (isCancelling) return;
    setIsCancelling(true);
    try {
      const ok = await cancelSOS();
      if (ok) {
        handleModalClose();
      }
    } finally {
      setIsCancelling(false);
    }
  };

  const handleModalClose = () => {
    setSendError(null);
    onClose();
  };

  const activeLogs = sosState.dispatchLogs || [];
  const hasFailedChannel = activeLogs.some(l => l.status === "failed");
  const currentStatus = (sosState.status || (sosState.active ? "dispatched" : "created")).toUpperCase();

  return (
    <Dialog open={isOpen} onOpenChange={handleModalClose}>
      <DialogContent className="sm:max-w-md p-6 rounded-2xl bg-white border-border shadow-2xl overflow-hidden max-h-[90vh] overflow-y-auto">
        {step === "confirm" ? (
          <div className="space-y-5">
            <div className="flex items-center gap-3">
              <div className="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center border border-rose-100">
                <AlertOctagon className="w-6 h-6 animate-pulse" />
              </div>
              <div>
                <span className="text-xs font-bold text-rose-600 tracking-wider uppercase">
                  Emergency Support
                </span>
                <DialogTitle className="text-xl font-extrabold text-foreground">
                  Emergency SOS
                </DialogTitle>
              </div>
            </div>

            <div className="bg-rose-50/70 border border-rose-200/70 rounded-xl p-3.5 space-y-2 text-rose-950">
              <h4 className="text-sm font-bold flex items-center gap-2 text-rose-700">
                <ShieldAlert className="w-4 h-4" />
                Confirm Emergency SOS Activation
              </h4>
              <p className="text-xs leading-relaxed text-rose-800">
                Sending an SOS logs an urgent safety event for your guardian account and queues alerts for emergency contacts enabled for SOS.
              </p>
            </div>

            <div className="space-y-3">
              <div className="flex items-center justify-between p-3 rounded-xl border border-border bg-muted/40">
                <div className="flex items-center gap-2.5">
                  <MapPin className="w-4 h-4 text-primary" />
                  <div>
                    <div className="text-sm font-semibold text-foreground">Optional location sharing</div>
                    <div className="text-xs text-muted-foreground">Off by default · Share only if needed for this SOS</div>
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => setLocationEnabled(!locationEnabled)}
                  className={`px-3 py-1 text-xs font-semibold rounded-full transition-colors ${
                    locationEnabled
                      ? "bg-emerald-100 text-emerald-800 border border-emerald-300"
                      : "bg-muted text-muted-foreground border border-border"
                  }`}
                >
                  {locationEnabled ? "Enabled" : "Disabled"}
                </button>
              </div>

              <div className="p-3 rounded-xl border border-border text-xs text-muted-foreground space-y-1">
                <div className="font-semibold text-foreground flex items-center gap-1.5">
                  <PhoneCall className="w-3.5 h-3.5 text-muted-foreground" />
                  SOS Notification Targets:
                </div>
                <div className="pl-5 space-y-0.5">
                  <div>• {guardianAccount.name ? `${guardianAccount.name} (Primary Guardian · In-App)` : "Primary Guardian · In-App"}</div>
                  {emergencyContacts.filter(c => c.notifyOnSos !== false).map(c => (
                    <div key={c.id}>
                      • {c.name} ({c.relation} · {c.preferredChannel.toUpperCase()} Simulated)
                    </div>
                  ))}
                </div>
              </div>
            </div>

            {sendError && (
              <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-medium">
                {sendError}
              </div>
            )}

            <div className="flex flex-row justify-end gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={handleModalClose}
                className="rounded-xl border-border hover:bg-muted font-medium px-4"
              >
                Cancel
              </Button>
              <Button
                type="button"
                disabled={isSending}
                onClick={() => void handleSendSOS()}
                className="rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold px-5 shadow-sm shadow-rose-200"
              >
                {isSending ? "Confirming SOS..." : "Confirm & Send SOS"}
              </Button>
            </div>
          </div>
        ) : (
          <div className="text-center py-2 space-y-4 animate-in fade-in duration-300">
            <div
              className={`w-14 h-14 rounded-full mx-auto flex items-center justify-center border-4 ${
                sosState.status === "acknowledged"
                  ? "bg-emerald-100 text-emerald-700 border-emerald-200"
                  : sosState.status === "failed"
                  ? "bg-amber-100 text-amber-700 border-amber-200"
                  : "bg-rose-100 text-rose-600 border-rose-200"
              }`}
            >
              <AlertOctagon className="w-7 h-7" />
            </div>

            <div>
              <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-muted text-foreground uppercase tracking-wider">
                Status: {currentStatus}
              </span>
              <h3 className="text-xl font-black text-foreground mt-2">
                {sosState.status === "acknowledged"
                  ? "Guardian Acknowledged SOS"
                  : sosState.status === "failed"
                  ? "SOS Logged · Delivery Failed"
                  : "Emergency SOS Active"}
              </h3>
              <p className="text-xs text-muted-foreground mt-1 max-w-xs mx-auto">
                {sosState.status === "acknowledged"
                  ? `${sosState.acknowledgedByName || "Your guardian"} acknowledged your alert.`
                  : "Track real backend delivery status per channel below. Development external SMS/Email/Push channels run via simulated adapters."}
              </p>
            </div>

            {/* Honest Backend Dispatch Logs */}
            <div className="p-3.5 rounded-xl border border-border bg-muted/20 space-y-2 text-left text-xs">
              <div className="flex items-center justify-between font-bold text-foreground pb-1 border-b border-border/60">
                <span>Dispatch Log ({activeLogs.length} attempts)</span>
                <span className="text-[11px] font-medium text-muted-foreground flex items-center gap-1">
                  <Clock className="w-3 h-3" />
                  {sosState.sentAt || "Recorded"}
                </span>
              </div>

              {activeLogs.length === 0 ? (
                <div className="text-muted-foreground py-1">Awaiting dispatch records...</div>
              ) : (
                activeLogs.map(log => (
                  <div key={log.id} className="flex items-center justify-between gap-2 py-0.5">
                    <div className="min-w-0">
                      <div className="font-semibold text-foreground truncate">
                        {log.recipientName} ({log.channel.toUpperCase()})
                      </div>
                      <div className="text-[10px] text-muted-foreground">
                        {log.isSimulated ? "Simulated mock adapter" : "SafeSphere live in-app DB"} · Attempt #{log.attemptNumber}
                      </div>
                    </div>
                    <span
                      className={`inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0 ${
                        log.status === "sent"
                          ? "bg-emerald-50 text-emerald-700 border border-emerald-200"
                          : log.status === "simulated"
                          ? "bg-indigo-50 text-primary border border-indigo-200"
                          : "bg-rose-50 text-rose-700 border border-rose-200"
                      }`}
                    >
                      {log.status === "failed" ? (
                        <XCircle className="w-3 h-3" />
                      ) : (
                        <CheckCircle2 className="w-3 h-3" />
                      )}
                      {log.status === "sent"
                        ? "Delivered (In-App)"
                        : log.status === "simulated"
                        ? "Simulated"
                        : "Failed"}
                    </span>
                  </div>
                ))
              )}

              <div className="pt-1.5 border-t border-border/60 flex items-center justify-between text-[11px]">
                <span className="text-muted-foreground">Emergency location sharing</span>
                <span className="font-semibold text-foreground">
                  {sosState.locationShared ? "Explicitly Shared" : "Off (Default Privacy)"}
                </span>
              </div>
            </div>

            <div className="flex flex-col sm:flex-row gap-2">
              {hasFailedChannel && sosState.id && (
                <Button
                  type="button"
                  variant="outline"
                  disabled={isRetrying}
                  onClick={() => void handleRetry()}
                  className="flex-1 rounded-xl border-amber-200 text-amber-800 hover:bg-amber-50 font-semibold text-xs h-9"
                >
                  <RefreshCw className="w-3.5 h-3.5 mr-1" />
                  {isRetrying ? "Retrying..." : "Retry Failed"}
                </Button>
              )}
              {sosState.active && (
                <Button
                  type="button"
                  variant="outline"
                  disabled={isCancelling}
                  onClick={() => void handleCancel()}
                  className="flex-1 rounded-xl border-rose-200 text-rose-700 hover:bg-rose-50 font-semibold text-xs h-9"
                >
                  {isCancelling ? "Cancelling..." : "Cancel SOS"}
                </Button>
              )}
              <Button
                type="button"
                onClick={handleModalClose}
                className="flex-1 rounded-xl bg-foreground hover:bg-foreground/90 text-white font-semibold text-xs h-9 flex items-center justify-center gap-1.5"
              >
                <ArrowLeft className="w-3.5 h-3.5" />
                Return
              </Button>
            </div>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

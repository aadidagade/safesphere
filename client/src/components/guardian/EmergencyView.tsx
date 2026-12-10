import { useState } from "react";
import {
  AlertOctagon,
  MapPin,
  Clock,
  Phone,
  ShieldCheck,
  CheckCircle2,
  RefreshCw,
  Check,
  XCircle
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState } from "@/contexts/SocialStateContext";
import { toast } from "sonner";

export function EmergencyView() {
  const {
    sosState,
    sosHistory,
    acknowledgeSOS,
    retrySOSDispatch,
    cancelSOS,
    triggerSOS,
    registeredChildren,
    guardianAccount,
    emergencyContacts,
    sectionStatus,
    retrySection
  } = useSocialState();
  const [isSosBusy, setIsSosBusy] = useState(false);

  const childName = sosState.childName || registeredChildren[0]?.name || "Child";
  const guardianName = guardianAccount.name || "Primary Guardian";
  const primaryPhone = guardianAccount.phone || emergencyContacts[0]?.phone || "Not configured";
  const dispatchLogs = sosState.dispatchLogs || [];
  const hasFailed = dispatchLogs.some(l => l.status === "failed");

  const handleAction = async (action: "trigger" | "acknowledge" | "retry" | "resolve") => {
    setIsSosBusy(true);
    try {
      if (action === "trigger") {
        await triggerSOS(false);
      } else if (action === "acknowledge") {
        await acknowledgeSOS(sosState.id);
      } else if (action === "retry" && sosState.id) {
        await retrySOSDispatch(sosState.id);
      } else {
        await cancelSOS();
      }
    } finally {
      setIsSosBusy(false);
    }
  };

  return (
    <div className="w-full max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.sos.loading || sectionStatus.emergencyContacts.loading}
        error={sectionStatus.sos.error || sectionStatus.emergencyContacts.error}
        loadingLabel="Loading emergency dispatch status..."
        onRetry={() => {
          void retrySection("sos");
          void retrySection("emergencyContacts");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <span className="text-xs font-bold text-rose-600 uppercase tracking-wider">
            Emergency Dispatch System
          </span>
          <h1 className="text-2xl font-black text-foreground mt-0.5">
            Emergency Contact Dashboard
          </h1>
          <p className="text-xs text-muted-foreground mt-1">
            Live status view for designated family responders, simulated dispatch logs, and active SOS alerts.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {sosState.active || sosState.status === "failed" ? (
            <>
              {sosState.active && sosState.status !== "acknowledged" && (
                <Button
                  disabled={isSosBusy}
                  onClick={() => void handleAction("acknowledge")}
                  className="rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs h-9 font-bold"
                >
                  <Check className="w-3.5 h-3.5 mr-1.5" />
                  Acknowledge
                </Button>
              )}
              {hasFailed && sosState.id && (
                <Button
                  disabled={isSosBusy}
                  variant="outline"
                  onClick={() => void handleAction("retry")}
                  className="rounded-xl border-amber-200 text-amber-800 hover:bg-amber-50 text-xs h-9"
                >
                  <RefreshCw className="w-3.5 h-3.5 mr-1.5" />
                  Retry
                </Button>
              )}
              <Button
                disabled={isSosBusy}
                onClick={() => void handleAction("resolve")}
                variant="outline"
                className="rounded-xl border-rose-200 text-rose-700 hover:bg-rose-50 text-xs h-9"
              >
                <CheckCircle2 className="w-3.5 h-3.5 mr-1.5" />
                {isSosBusy ? "Updating..." : "Mark Resolved"}
              </Button>
            </>
          ) : (
            <Button
              disabled={isSosBusy}
              onClick={() => void handleAction("trigger")}
              className="rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs h-9"
            >
              {isSosBusy ? "Sending..." : "Trigger SOS Alert"}
            </Button>
          )}
        </div>
      </div>

      {/* Main Alert Card */}
      {sosState.active || sosState.status === "failed" ? (
        <div className="bg-white border-2 border-rose-500 rounded-2xl p-6 shadow-xl space-y-6 animate-in fade-in">
          <div className="flex items-center gap-4">
            <div className="w-14 h-14 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center animate-pulse">
              <AlertOctagon className="w-8 h-8" />
            </div>
            <div>
              <span className="text-xs font-bold text-rose-600 uppercase tracking-widest">
                SOS STATUS: {(sosState.status || "DISPATCHED").toUpperCase()}
              </span>
              <h2 className="text-2xl font-black text-foreground">
                {childName} Triggered Emergency SOS
              </h2>
              <div className="text-xs text-muted-foreground flex flex-wrap items-center gap-3 mt-1">
                <span className="flex items-center gap-1">
                  <Clock className="w-3.5 h-3.5 text-primary" />
                  Triggered: {sosState.sentAt || "Just now"}
                </span>
                {sosState.acknowledgedAt && (
                  <span className="flex items-center gap-1 text-emerald-600 font-semibold">
                    <CheckCircle2 className="w-3.5 h-3.5" />
                    Acknowledged by {sosState.acknowledgedByName || guardianName}
                  </span>
                )}
              </div>
            </div>
          </div>

          {/* Details Grid */}
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div className="p-4 rounded-xl border border-border bg-muted/20 space-y-1">
              <div className="text-xs text-muted-foreground flex items-center gap-1.5">
                <MapPin className="w-4 h-4 text-primary" />
                Location Permission
              </div>
              <div className="text-sm font-bold text-foreground">
                {sosState.locationShared ? "Explicitly Shared" : "Off (Privacy Default)"}
              </div>
              <div className="text-[11px] text-muted-foreground">
                {sosState.locationShared ? "Permission granted by sender" : "No location collected"}
              </div>
            </div>

            <div className="p-4 rounded-xl border border-border bg-muted/20 space-y-1">
              <div className="text-xs text-muted-foreground flex items-center gap-1.5">
                <Phone className="w-4 h-4 text-emerald-600" />
                Emergency Hotline
              </div>
              <div className="text-sm font-bold text-foreground">{primaryPhone}</div>
              <div className="text-[11px] text-muted-foreground">Primary Guardian Line ({guardianName})</div>
            </div>

            <div className="p-4 rounded-xl border border-border bg-muted/20 space-y-1">
              <div className="text-xs text-muted-foreground flex items-center gap-1.5">
                <ShieldCheck className="w-4 h-4 text-indigo-600" />
                Dispatch Summary
              </div>
              <div className="text-sm font-bold text-foreground">{dispatchLogs.length} Logged</div>
              <div className="text-[11px] text-muted-foreground">
                {dispatchLogs.filter(l => l.isSimulated).length} simulated · {dispatchLogs.filter(l => !l.isSimulated && l.status === "sent").length} live in-app
              </div>
            </div>
          </div>

          {dispatchLogs.length > 0 && (
            <div className="p-4 rounded-xl border border-border bg-muted/10 space-y-2 text-xs">
              <div className="font-bold text-foreground">Channel Dispatch Records</div>
              {dispatchLogs.map(l => (
                <div key={l.id} className="flex items-center justify-between gap-2">
                  <span>
                    {l.recipientName} ({l.channel.toUpperCase()} · {l.isSimulated ? "Simulated" : "In-App"})
                  </span>
                  <span className="font-bold inline-flex items-center gap-1">
                    {l.status === "failed" ? (
                      <XCircle className="w-3.5 h-3.5 text-rose-600" />
                    ) : (
                      <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                    )}
                    {l.status}
                  </span>
                </div>
              ))}
            </div>
          )}

          <div className="flex flex-wrap items-center gap-3 pt-2">
            <Button
              variant="outline"
              onClick={() =>
                toast.info(
                  guardianAccount.phone
                    ? `Registered guardian contact line: ${guardianAccount.phone}`
                    : `No phone number saved on ${guardianName}'s account.`
                )
              }
              className="rounded-xl border-border hover:bg-muted font-semibold text-xs h-10 px-5"
            >
              <Phone className="w-4 h-4 mr-1.5" />
              Responder Phone Info
            </Button>
          </div>
        </div>
      ) : (
        <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-4 shadow-2xs">
          <div className="w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center border border-emerald-100">
            <ShieldCheck className="w-8 h-8" />
          </div>
          <div className="space-y-1">
            <h3 className="text-lg font-bold text-foreground">No Current Emergency Alerts</h3>
            <p className="text-xs text-muted-foreground max-w-sm mx-auto">
              Emergency monitoring is on standby. Persistent SOS records, acknowledgement state, and channel dispatch logs appear here when active.
            </p>
          </div>
          <Button
            disabled={isSosBusy}
            onClick={() => void handleAction("trigger")}
            className="rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs px-5 h-9"
          >
            {isSosBusy ? "Sending..." : "Trigger SOS Alert"}
          </Button>
        </div>
      )}

      {sosHistory.length > 0 && (
        <div className="bg-white border border-border rounded-2xl p-5 space-y-3">
          <h3 className="font-bold text-sm text-foreground">Recent SOS History ({sosHistory.length})</h3>
          <div className="space-y-2 text-xs">
            {sosHistory.slice(0, 5).map(h => (
              <div key={h.id} className="p-2.5 rounded-xl border border-border flex items-center justify-between">
                <span>
                  <strong>{h.childName}</strong> · {h.sentAt || h.triggeredAt}
                </span>
                <span className="uppercase font-bold px-2 py-0.5 rounded-full bg-muted">{h.status}</span>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Notice */}
      <div className="p-4 rounded-xl border border-border bg-muted/30 text-xs text-muted-foreground text-center">
        SOS alerts and responder lists persist via the SafeSphere database. External SMS/Email/Push adapters currently operate in simulated mode without paid telephony keys.
      </div>
    </div>
  );
}

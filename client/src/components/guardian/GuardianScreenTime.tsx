import { useEffect, useState } from "react";
import {
  Clock,
  CheckCircle2,
  FileText,
  MessageSquare,
  Sliders
} from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState } from "@/contexts/SocialStateContext";

export function GuardianScreenTime() {
  const {
    screenTimeData,
    registeredChildren,
    selectedGuardianChildId,
    loadScreenTimeForChild,
    sectionStatus,
    retrySection,
    saveScreenTimeSettings
  } = useSocialState();

  const [dailyLimit, setDailyLimit] = useState(4.0);
  const [curfewHour, setCurfewHour] = useState("21:00");
  const [isSaving, setIsSaving] = useState(false);

  useEffect(() => {
    if (screenTimeData) {
      setDailyLimit(screenTimeData.dailyLimitHours);
      setCurfewHour(screenTimeData.curfewTime);
    }
  }, [screenTimeData]);

  const formatMinutesLabel = (mins: number) => {
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    if (h === 0) return `${m}m`;
    return `${h}h ${m}m`;
  };

  const today = screenTimeData?.today ?? {
    totalMinutes: 0,
    studyMinutes: 0,
    messagingMinutes: 0,
    socialMinutes: 0
  };
  const limitMinutes = Math.round(dailyLimit * 60);
  const remainingMinutes = Math.max(0, limitMinutes - today.totalMinutes);
  const studyPercent =
    today.totalMinutes > 0 ? Math.round((today.studyMinutes / today.totalMinutes) * 100) : 0;
  const chatPercent =
    today.totalMinutes > 0 ? Math.max(0, 100 - studyPercent) : 0;
  const days = screenTimeData?.days ?? [];
  const hasUsageData = Boolean(screenTimeData?.hasUsageData && days.length > 0);
  const withinGoal = today.totalMinutes <= limitMinutes;

  const handleSaveBoundaries = async () => {
    setIsSaving(true);
    try {
      await saveScreenTimeSettings(dailyLimit, curfewHour, screenTimeData?.childId || selectedGuardianChildId || undefined);
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.screenTime.loading}
        error={sectionStatus.screenTime.error}
        loadingLabel="Loading screen-time records..."
        onRetry={() => {
          void retrySection("screenTime");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-foreground">Screen Time & Digital Balance</h2>
          <p className="text-xs text-muted-foreground mt-0.5">
            Monitor educational collaboration and enforce healthy evening downtime limits.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {registeredChildren.length > 1 && (
            <Select
              value={screenTimeData?.childId || selectedGuardianChildId || registeredChildren[0]?.id || ""}
              onValueChange={val => {
                void loadScreenTimeForChild(val || undefined);
              }}
            >
              <SelectTrigger
                aria-label="Select child for screen-time breakdown"
                className="rounded-xl bg-white text-xs font-semibold text-foreground min-w-[160px]"
              >
                <SelectValue placeholder="Select child" />
              </SelectTrigger>
              <SelectContent>
                {registeredChildren.map(c => (
                  <SelectItem key={c.id} value={c.id}>
                    {c.name} (@{c.username})
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          <span
            className={`text-xs font-semibold px-3 py-1.5 rounded-xl border flex items-center gap-1.5 ${
              withinGoal
                ? "bg-emerald-50 text-emerald-800 border-emerald-200"
                : "bg-amber-50 text-amber-800 border-amber-200"
            }`}
          >
            <CheckCircle2 className="w-3.5 h-3.5" />
            {withinGoal ? "Within Family Target" : "Daily Limit Exceeded"}
          </span>
        </div>
      </div>

      {/* Screen Time Metrics Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-1">
          <div className="text-xs text-muted-foreground flex items-center justify-between">
            <span>Today's Active Time</span>
            <Clock className="w-4 h-4 text-primary" />
          </div>
          <div className="text-2xl font-black text-foreground">
            {formatMinutesLabel(today.totalMinutes)}
          </div>
          <div className="text-[11px] text-muted-foreground">
            Goal: {dailyLimit}h ·{" "}
            <span className="text-emerald-600 font-bold">
              {formatMinutesLabel(remainingMinutes)} remaining
            </span>
          </div>
        </div>

        <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-1">
          <div className="text-xs text-muted-foreground flex items-center justify-between">
            <span>Homework & Study Focus</span>
            <FileText className="w-4 h-4 text-emerald-600" />
          </div>
          <div className="text-2xl font-black text-emerald-600">{studyPercent}%</div>
          <div className="text-[11px] text-muted-foreground">
            {formatMinutesLabel(today.studyMinutes)} in curriculum files & homework
          </div>
        </div>

        <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-1">
          <div className="text-xs text-muted-foreground flex items-center justify-between">
            <span>Peer Messaging</span>
            <MessageSquare className="w-4 h-4 text-primary" />
          </div>
          <div className="text-2xl font-black text-foreground">{chatPercent}%</div>
          <div className="text-[11px] text-muted-foreground">
            {formatMinutesLabel(today.messagingMinutes)} in approved schoolmate chats
          </div>
        </div>
      </div>

      {/* Weekly Visual Breakdown */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
        <h3 className="font-bold text-sm text-foreground">7-Day Usage History</h3>

        {!hasUsageData ? (
          <div className="py-10 px-4 text-center border border-dashed border-border rounded-xl bg-muted/20 space-y-2">
            <Clock className="w-8 h-8 text-muted-foreground/40 mx-auto" />
            <div className="text-sm font-bold text-foreground">No screen-time activity recorded yet</div>
            <p className="text-xs text-muted-foreground max-w-md mx-auto">
              Real daily summaries will appear here once study and messaging sessions are recorded for linked child accounts.
            </p>
          </div>
        ) : (
          <div className="space-y-3">
            {days.map(d => {
              const isOver = d.totalHours > dailyLimit;
              return (
                <div key={d.date || d.name} className="space-y-1">
                  <div className="flex items-center justify-between text-xs">
                    <span className="font-semibold text-foreground">{d.name}</span>
                    <div className="flex items-center gap-3">
                      <span className="text-muted-foreground">
                        Study: <strong className="text-foreground">{d.studyHours}h</strong> · Chat:{" "}
                        <strong className="text-foreground">{d.chatHours}h</strong>
                      </span>
                      <span className={`font-bold ${isOver ? "text-rose-600" : "text-foreground"}`}>
                        {d.totalHours}h
                      </span>
                    </div>
                  </div>

                  <div className="w-full bg-muted h-2.5 rounded-full overflow-hidden flex">
                    <div
                      style={{ width: `${Math.min(100, (d.studyHours / Math.max(dailyLimit, 0.5)) * 100)}%` }}
                      className="bg-emerald-500 h-full"
                      title="Study Time"
                    />
                    <div
                      style={{ width: `${Math.min(100, (d.chatHours / Math.max(dailyLimit, 0.5)) * 100)}%` }}
                      className="bg-primary h-full"
                      title="Messaging Time"
                    />
                  </div>
                </div>
              );
            })}
          </div>
        )}

        <div className="flex items-center gap-4 text-xs text-muted-foreground pt-2 border-t border-border">
          <span className="flex items-center gap-1.5">
            <span className="w-3 h-3 rounded-full bg-emerald-500" />
            Curriculum Study & File Collaboration
          </span>
          <span className="flex items-center gap-1.5">
            <span className="w-3 h-3 rounded-full bg-primary" />
            Approved Peer Messaging
          </span>
        </div>
      </div>

      {/* Boundary Controls */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Sliders className="w-4 h-4 text-primary" />
            <h3 className="font-bold text-sm text-foreground">Family Boundary Controls</h3>
          </div>
          <Button
            size="sm"
            disabled={isSaving}
            onClick={handleSaveBoundaries}
            className="rounded-xl text-xs bg-primary hover:bg-primary/90 text-white font-semibold h-8 px-4"
          >
            {isSaving ? "Saving..." : "Save Boundaries"}
          </Button>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div className="p-3.5 border border-border rounded-xl space-y-2">
            <div className="flex items-center justify-between text-xs font-semibold text-foreground">
              <span>Daily Total Limit</span>
              <span className="text-primary font-bold">{dailyLimit} Hours</span>
            </div>
            <input
              type="range"
              min="1"
              max="8"
              step="0.5"
              value={dailyLimit}
              onChange={e => setDailyLimit(parseFloat(e.target.value))}
              className="w-full accent-primary"
            />
            <div className="text-[11px] text-muted-foreground">
              SafeSphere will prompt gentle winding-down alerts 15 minutes before the limit is reached.
            </div>
          </div>

          <div className="p-3.5 border border-border rounded-xl space-y-2">
            <div className="flex items-center justify-between text-xs font-semibold text-foreground">
              <span>Evening Downtime Curfew</span>
              <span className="text-primary font-bold">{curfewHour}</span>
            </div>
            <input
              type="time"
              value={curfewHour}
              onChange={e => setCurfewHour(e.target.value)}
              className="w-full p-1.5 border border-border rounded-lg text-xs"
            />
            <div className="text-[11px] text-muted-foreground">
              Evening wind-down target recorded in guardian boundaries and daily screen-time reports.
            </div>
          </div>
        </div>

        <div className="text-[11px] text-muted-foreground bg-muted/30 px-3 py-2 rounded-xl border border-border/60">
          <strong>Measurement scope:</strong> {screenTimeData?.scopeNotice || "Measures observed activity inside the SafeSphere web application only; external device usage outside SafeSphere is not tracked."}
        </div>
      </div>
    </div>
  );
}

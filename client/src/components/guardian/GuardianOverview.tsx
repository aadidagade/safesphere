import { useState } from "react";
import {
  Clock,
  Users,
  ShieldAlert,
  AlertTriangle,
  ArrowRight,
  Lock,
  Eye,
  CheckCircle2,
  Calendar,
  Sparkles,
  UserPlus,
  GraduationCap,
  TrendingUp,
  ShieldCheck
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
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
import { SafetyEventDetailModal } from "./SafetyEventDetailModal";
import { RegisterChildModal } from "./RegisterChildModal";

interface GuardianOverviewProps {
  onNavigateTab: (tab: any) => void;
}

export function GuardianOverview({ onNavigateTab }: GuardianOverviewProps) {
  const {
    safetyEvents,
    friends,
    friendRequests,
    parentPendingRequests,
    sosState,
    guardianAccount,
    registeredChildren,
    screenTimeData,
    guardianOverview,
    selectedGuardianChildId,
    loadScreenTimeForChild,
    sectionStatus,
    retrySection,
    markEventReviewed,
    restrictContact,
    blockUser,
    resolveSafetyEvent
  } = useSocialState();

  const [selectedEventId, setSelectedEventId] = useState<string | null>(null);
  const [isRegisterChildOpen, setIsRegisterChildOpen] = useState(false);

  const selectedEvent = safetyEvents.find(e => e.id === selectedEventId) || null;
  const selectedOverviewChild = selectedGuardianChildId
    ? registeredChildren.find(c => c.id === selectedGuardianChildId)
    : undefined;
  const overviewHeading = selectedOverviewChild
    ? `${selectedOverviewChild.name}'s Weekly Overview`
    : registeredChildren.length === 1
    ? `${registeredChildren[0].name}'s Weekly Overview`
    : registeredChildren.length > 1
    ? "Family Weekly Overview"
    : "Child SafeSphere Overview";
  const overviewEvents = guardianOverview?.recentSafetyEvents?.length
    ? guardianOverview.recentSafetyEvents
    : safetyEvents;
  const highPriorityEvent = overviewEvents.find((e: any) => e.severity === "high") || overviewEvents[0];
  const recentReports = guardianOverview?.recentReportsRequiringReview ?? [];
  const accountAlerts = guardianOverview?.alerts ?? [];
  const totals = guardianOverview?.totals;
  const safetySummary = guardianOverview?.safetySummary;
  const activeScreenTime = guardianOverview?.screenTimeSummary || screenTimeData;

  const activeConcernsCount = safetyEvents.filter(e => e.status === "open").length;
  const highPriorityCount = safetyEvents.filter(e => e.severity === "high" && e.status !== "resolved").length;
  const unresolvedIncidentsCount = safetyEvents.filter(e => e.status !== "resolved").length;
  const reviewedIncidentsCount = safetyEvents.filter(e => e.status === "reviewed" || e.status === "resolved").length;

  const recentSafetyTrend = (() => {
    const now = Date.now();
    const dayMs = 24 * 60 * 60 * 1000;
    const buckets = Array.from({ length: 7 }, (_, idx) => {
      const dateObj = new Date(now - (6 - idx) * dayMs);
      return {
        label: dateObj.toLocaleDateString(undefined, { weekday: "short" }),
        dateKey: dateObj.toISOString().slice(0, 10),
        count: 0,
        highCount: 0
      };
    });
    for (const ev of safetyEvents) {
      const raw = ev.createdAt || ev.timestamp;
      if (!raw) continue;
      const ms = Date.parse(raw);
      if (Number.isNaN(ms)) continue;
      const key = new Date(ms).toISOString().slice(0, 10);
      const bucket = buckets.find(b => b.dateKey === key);
      if (bucket) {
        bucket.count += 1;
        if (ev.severity === "high") bucket.highCount += 1;
      }
    }
    return buckets;
  })();

  const todayMinutes = activeScreenTime?.today?.totalMinutes ?? 0;
  const dailyLimitHours = activeScreenTime?.dailyLimitHours ?? 4;
  const weeklyDays = activeScreenTime?.days ?? [];
  const hasUsageData = Boolean(activeScreenTime?.hasUsageData);

  const formatMinutesLabel = (mins: number) => {
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    if (h === 0) return `${m}m`;
    return `${h}h ${m}m`;
  };

  const formatCurfewLabel = (hhmm?: string) => {
    if (!hhmm || !hhmm.includes(":")) return "9:00 PM";
    const [hhStr, mmStr] = hhmm.split(":");
    const hh = Number(hhStr);
    if (Number.isNaN(hh)) return hhmm;
    const period = hh >= 12 ? "PM" : "AM";
    const h12 = hh % 12 === 0 ? 12 : hh % 12;
    return `${h12}:${mmStr} ${period}`;
  };

  const overviewError =
    sectionStatus.overview.error ||
    sectionStatus.children.error ||
    sectionStatus.screenTime.error ||
    sectionStatus.safetyEvents.error ||
    null;
  const overviewLoading =
    sectionStatus.overview.loading ||
    sectionStatus.children.loading ||
    sectionStatus.screenTime.loading ||
    sectionStatus.safetyEvents.loading;

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={overviewLoading}
        error={overviewError}
        loadingLabel="Loading guardian overview..."
        onRetry={() => {
          void retrySection("overview");
          void retrySection("children");
          void retrySection("screenTime");
          void retrySection("safetyEvents");
        }}
      />
      {/* Top Banner Notice */}
      <div className="bg-white border border-border rounded-2xl p-4 sm:p-5 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-xs font-bold text-primary uppercase tracking-wider whitespace-nowrap">
              Family Guardian Brief
            </span>
            <span className="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 whitespace-nowrap shrink-0">
              Live Monitoring
            </span>
          </div>
          <h2 className="text-xl font-black text-foreground mt-0.5">
            {overviewHeading}
          </h2>
          <p className="text-xs text-muted-foreground mt-0.5">
            Safe communication signals, screen time metrics, and circle status.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {registeredChildren.length > 1 && (
            <Select
              value={selectedGuardianChildId || "__all__"}
              onValueChange={val => {
                void loadScreenTimeForChild(val === "__all__" ? undefined : val);
              }}
            >
              <SelectTrigger
                size="sm"
                aria-label="Filter overview by child"
                className="rounded-xl bg-white text-xs font-semibold text-foreground min-w-[160px]"
              >
                <SelectValue placeholder="All Linked Children" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="__all__">All Linked Children</SelectItem>
                {registeredChildren.map(c => (
                  <SelectItem key={c.id} value={c.id}>
                    {c.name} (@{c.username})
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
          <div className="px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-100 text-xs font-semibold text-primary flex items-center gap-1.5">
            <Lock className="w-3.5 h-3.5" />
            <span>Private Chat Content Protected</span>
          </div>
        </div>
      </div>

      {/* Pending Parent Approvals Alert Banner */}
      {parentPendingRequests.length > 0 && (
        <div className="bg-gradient-to-r from-amber-500/10 via-amber-500/5 to-transparent border-2 border-amber-300 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm animate-in fade-in duration-300">
          <div className="flex items-start gap-3">
            <div className="p-2.5 rounded-xl bg-amber-500 text-white shrink-0 shadow-xs">
              <ShieldAlert className="w-5 h-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <h3 className="font-extrabold text-sm text-amber-950">
                  {parentPendingRequests.length} Connection Request{parentPendingRequests.length > 1 ? "s" : ""} Awaiting Your Approval
                </h3>
                <span className="text-[10px] font-bold bg-amber-200 text-amber-900 px-2 py-0.5 rounded-full">
                  Action Required
                </span>
              </div>
              <p className="text-xs text-amber-800/90 mt-0.5">
                New peer connection requests must be verified by you before {selectedOverviewChild?.name || (registeredChildren.length === 1 ? registeredChildren[0].name : "your child")} can become active friends.
              </p>
            </div>
          </div>

          <Button
            size="sm"
            onClick={() => onNavigateTab("connections")}
            className="rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs h-9 px-4 shrink-0 shadow-xs flex items-center gap-1.5 cursor-pointer"
          >
            <span>Review Requests</span>
            <ArrowRight className="w-3.5 h-3.5" />
          </Button>
        </div>
      )}

      {/* Family Sphere Wards / Registered Children */}
      <div className="bg-white border border-border rounded-2xl p-4 sm:p-5 shadow-2xs space-y-4">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-border/60">
          <div>
            <div className="flex items-center gap-2">
              <GraduationCap className="w-4 h-4 text-primary" />
              <h3 className="font-extrabold text-sm text-foreground">
                Family Sphere — Registered Children ({registeredChildren.length})
              </h3>
            </div>
            <p className="text-[11px] text-muted-foreground mt-0.5">
              Child accounts provisioned and linked to Family Sphere <span className="font-mono font-bold text-primary">{guardianAccount.familyCode}</span>.
            </p>
          </div>

          <Button
            size="sm"
            onClick={() => setIsRegisterChildOpen(true)}
            className="h-8 px-3 rounded-xl bg-primary text-white hover:bg-primary/95 text-xs font-bold flex items-center gap-1.5 shadow-2xs shrink-0 self-start sm:self-auto"
          >
            <UserPlus className="w-3.5 h-3.5" />
            <span>Register Child Account</span>
          </Button>
        </div>

        {registeredChildren.length === 0 ? (
          <div className="p-8 text-center border border-dashed border-border rounded-xl bg-white space-y-2">
            <GraduationCap className="w-8 h-8 text-muted-foreground/40 mx-auto" />
            <h4 className="font-bold text-sm text-foreground">No child accounts registered yet</h4>
            <p className="text-xs text-muted-foreground max-w-sm mx-auto">
              Create your child's account to link them to your Family Sphere and enable safe friendship and learning.
            </p>
            <Button
              size="sm"
              onClick={() => setIsRegisterChildOpen(true)}
              className="rounded-xl bg-primary text-white hover:bg-primary/90 text-xs font-bold mt-2"
            >
              <UserPlus className="w-3.5 h-3.5 mr-1.5" />
              Register Child Account
            </Button>
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
            {registeredChildren.map(child => (
              <div
                key={child.id}
                className="p-3.5 rounded-xl border border-border/80 bg-[#FAFAFA] flex items-center justify-between gap-3 hover:border-primary/30 transition-colors"
              >
                <div className="flex items-center gap-3 min-w-0">
                  <Avatar className="w-10 h-10 border border-border shrink-0">
                    <AvatarFallback className={`${child.avatarColor || "bg-indigo-600"} text-white font-bold text-xs`}>
                      {child.initials || child.name.slice(0, 2).toUpperCase()}
                    </AvatarFallback>
                  </Avatar>
                  <div className="min-w-0">
                    <div className="text-xs font-bold text-foreground truncate">{child.name}</div>
                    <div className="text-[11px] font-mono text-primary font-medium truncate">@{child.username}</div>
                    <div className="text-[10px] text-muted-foreground truncate">{child.school} · {child.grade}</div>
                  </div>
                </div>

                <div className="shrink-0 flex flex-col items-end gap-1">
                  <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                    Active
                  </span>
                  <span className="text-[9px] text-muted-foreground font-mono">
                    {child.familyCode}
                  </span>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* 4 Metric Quick Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {/* Screen Time */}
        <div
          onClick={() => onNavigateTab("screen_time")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all space-y-1"
        >
          <div className="flex items-center justify-between text-muted-foreground">
            <span className="text-xs font-medium">Today's Screen Time</span>
            <Clock className="w-4 h-4 text-primary" />
          </div>
          <div className="text-2xl font-black text-foreground">
            {hasUsageData ? formatMinutesLabel(todayMinutes) : "0m"}
          </div>
          <div
            className={`text-[11px] font-semibold flex items-center gap-1 ${
              !hasUsageData
                ? "text-muted-foreground"
                : todayMinutes <= dailyLimitHours * 60
                ? "text-emerald-600"
                : "text-amber-600"
            }`}
          >
            <CheckCircle2 className="w-3 h-3" />
            <span>
              {!hasUsageData
                ? "No usage logged yet"
                : todayMinutes <= dailyLimitHours * 60
                ? `Within ${dailyLimitHours}h goal`
                : `Above ${dailyLimitHours}h goal`}
            </span>
          </div>
        </div>

        {/* Connected Contacts */}
        <div
          onClick={() => onNavigateTab("connections")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all space-y-1"
        >
          <div className="flex items-center justify-between text-muted-foreground">
            <span className="text-xs font-medium">Approved Contacts</span>
            <Users className="w-4 h-4 text-emerald-600" />
          </div>
          <div className="text-2xl font-black text-foreground">
            {totals ? totals.activeConnectionsCount : friends.length}
          </div>
          <div className="text-[11px] text-muted-foreground">
            {totals ? totals.pendingFriendApprovalsCount : parentPendingRequests.length} awaiting guardian approval
          </div>
        </div>

        {/* Safety Events */}
        <div
          onClick={() => onNavigateTab("safety_events")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all space-y-1"
        >
          <div className="flex items-center justify-between text-muted-foreground">
            <span className="text-xs font-medium">Safety Signals & Reports</span>
            <ShieldAlert className="w-4 h-4 text-amber-500" />
          </div>
          <div className="text-2xl font-black text-foreground">
            {totals ? totals.openSafetyEventsCount : safetyEvents.length}
          </div>
          <div className="text-[11px] text-amber-600 font-semibold">
            {totals ? totals.reportsRequiringReviewCount : 0} reports requiring review
          </div>
        </div>

        {/* Emergency SOS Status */}
        <div
          onClick={() => onNavigateTab("emergency_contacts")}
          className={`border rounded-2xl p-4 shadow-2xs cursor-pointer transition-all space-y-1 ${
            sosState.active || (totals && totals.activeSosCount > 0)
              ? "bg-rose-50 border-rose-300 animate-pulse text-rose-950"
              : "bg-white border-border text-foreground hover:border-primary/40"
          }`}
        >
          <div className="flex items-center justify-between text-muted-foreground">
            <span className="text-xs font-medium">Emergency SOS</span>
            <AlertTriangle className={`w-4 h-4 ${sosState.active ? "text-rose-600" : "text-primary"}`} />
          </div>
          <div className={`text-2xl font-black ${sosState.active ? "text-rose-600" : "text-foreground"}`}>
            {sosState.active ? (sosState.status?.toUpperCase() || "ACTIVE") : "STANDBY"}
          </div>
          <div className={`text-[11px] font-semibold ${sosState.active ? "text-rose-700" : "text-emerald-600"}`}>
            {sosState.active ? "Priority dispatch active" : "All channels secured"}
          </div>
        </div>
      </div>

      {/* Real-Time Safety Overview Breakdown */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div
          onClick={() => onNavigateTab("safety_events")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all"
        >
          <div className="text-[11px] font-semibold text-muted-foreground">Active Concerns</div>
          <div className="text-2xl font-black text-foreground mt-1">{activeConcernsCount}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Open alerts awaiting review</div>
        </div>
        <div
          onClick={() => onNavigateTab("safety_events")}
          className={`border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-rose-300 transition-all ${
            highPriorityCount > 0 ? "bg-rose-50/40 border-rose-200" : "bg-white border-border"
          }`}
        >
          <div className="text-[11px] font-semibold text-rose-700">High-Priority Concerns</div>
          <div className="text-2xl font-black text-rose-700 mt-1">{highPriorityCount}</div>
          <div className="text-[11px] text-rose-700/80 mt-0.5">Unresolved high-severity</div>
        </div>
        <div
          onClick={() => onNavigateTab("safety_events")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all"
        >
          <div className="text-[11px] font-semibold text-muted-foreground">Unresolved Incidents</div>
          <div className="text-2xl font-black text-amber-700 mt-1">{unresolvedIncidentsCount}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Open or under review</div>
        </div>
        <div
          onClick={() => onNavigateTab("safety_events")}
          className="bg-white border border-border rounded-2xl p-4 shadow-2xs cursor-pointer hover:border-primary/40 transition-all"
        >
          <div className="text-[11px] font-semibold text-muted-foreground">Reviewed Incidents</div>
          <div className="text-2xl font-black text-emerald-700 mt-1">{reviewedIncidentsCount}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Reviewed or resolved</div>
        </div>
      </div>

      {/* Main Grid: Weekly Chart & Actionable Safety Signal */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* Weekly Activity Chart (Left Column) */}
        <div className="lg:col-span-7 bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
          <div className="flex items-center justify-between">
            <div>
              <h3 className="font-bold text-sm text-foreground">Weekly Screen & Collaboration Pattern</h3>
              <p className="text-xs text-muted-foreground">
                Time spent across approved study groups and homework exchange.
              </p>
            </div>
            <button
              onClick={() => onNavigateTab("screen_time")}
              className="text-xs font-semibold text-primary hover:underline flex items-center gap-1"
            >
              Details <ArrowRight className="w-3 h-3" />
            </button>
          </div>

          {/* Bar Chart Visualization */}
          {!hasUsageData || weeklyDays.length === 0 ? (
            <div className="py-10 px-4 text-center border border-dashed border-border rounded-xl bg-muted/20 space-y-2">
              <Clock className="w-8 h-8 text-muted-foreground/50 mx-auto" />
              <div className="text-sm font-bold text-foreground">No screen-time sessions recorded yet</div>
              <p className="text-xs text-muted-foreground max-w-sm mx-auto">
                Real 7-day collaboration and study usage charts will appear here once screen-time summaries are logged.
              </p>
            </div>
          ) : (
            <div className="pt-4 flex items-end justify-between gap-3 h-48 border-b border-border/80 pb-2">
              {weeklyDays.map((d, i) => {
                const maxScale = Math.max(dailyLimitHours, 5);
                const heightPercent = Math.min(100, (d.totalHours / maxScale) * 100);
                const isToday = i === weeklyDays.length - 1;
                return (
                  <div key={d.date || d.name} className="flex-1 flex flex-col items-center gap-1.5 h-full justify-end group">
                    <span className="text-[10px] font-bold text-muted-foreground group-hover:text-primary transition-colors">
                      {d.totalHours}h
                    </span>
                    <div className="w-full max-w-[28px] bg-muted rounded-t-lg overflow-hidden flex flex-col justify-end h-full">
                      <div
                        style={{ height: `${heightPercent}%` }}
                        className={`w-full rounded-t-lg transition-all ${
                          isToday ? "bg-primary" : "bg-primary/50 group-hover:bg-primary/80"
                        }`}
                      />
                    </div>
                    <span className={`text-xs font-semibold ${isToday ? "text-primary font-bold" : "text-muted-foreground"}`}>
                      {d.shortName}
                    </span>
                  </div>
                );
              })}
            </div>
          )}

          <div className="flex items-center justify-between text-xs text-muted-foreground pt-1">
            <span className="flex items-center gap-2">
              <span className="w-2.5 h-2.5 rounded-full bg-primary" />
              Today: {formatMinutesLabel(todayMinutes)} (Goal: {dailyLimitHours}h)
            </span>
            <span>Family Curfew: {formatCurfewLabel(activeScreenTime?.curfewTime)}</span>
          </div>
          <div className="text-[10px] text-muted-foreground/80">
            {activeScreenTime?.scopeNotice || "Measures observed in-app SafeSphere sessions only."}
          </div>
        </div>

        {/* Actionable Signal Card (Right Column) */}
        <div className="lg:col-span-5 bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
          <div className="flex items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <span
                className={`w-2 h-2 rounded-full ${
                  safetySummary?.overallSafetyStatus === "ATTENTION_NEEDED"
                    ? "bg-rose-500 animate-pulse"
                    : safetySummary?.overallSafetyStatus === "REVIEW_RECOMMENDED"
                    ? "bg-amber-500"
                    : "bg-emerald-500"
                }`}
              />
              <h3 className="font-bold text-sm text-foreground">Safety Intelligence & Trends</h3>
            </div>
            <button
              onClick={() => onNavigateTab("safety_events")}
              className="text-xs font-semibold text-primary hover:underline"
            >
              All Signals
            </button>
          </div>

          {safetySummary && (
            <div className="p-3 rounded-xl border border-border bg-muted/15 space-y-2.5 text-xs">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-[11px] font-semibold text-muted-foreground">Overall Status</span>
                <span
                  className={`text-[10px] font-bold px-2.5 py-0.5 rounded-full border ${
                    safetySummary.overallSafetyStatus === "ATTENTION_NEEDED"
                      ? "bg-rose-50 text-rose-700 border-rose-200"
                      : safetySummary.overallSafetyStatus === "REVIEW_RECOMMENDED"
                      ? "bg-amber-50 text-amber-700 border-amber-200"
                      : "bg-emerald-50 text-emerald-700 border-emerald-200"
                  }`}
                >
                  {safetySummary.overallSafetyStatus === "ATTENTION_NEEDED"
                    ? "Attention Needed"
                    : safetySummary.overallSafetyStatus === "REVIEW_RECOMMENDED"
                    ? "Review Recommended"
                    : "All Clear"}
                </span>
              </div>
              <div className="grid grid-cols-3 gap-2 text-center">
                <div className="p-2 rounded-lg bg-white border border-border/70">
                  <div className="font-black text-foreground">{Number(safetySummary.eventsRequiringReviewCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Needs Review</div>
                </div>
                <div className="p-2 rounded-lg bg-white border border-border/70">
                  <div className="font-black text-emerald-700">{Number(safetySummary.resolvedEventsCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Resolved</div>
                </div>
                <div className="p-2 rounded-lg bg-white border border-border/70">
                  <div className="font-black text-amber-700">{Number(safetySummary.connectionSafetyAlertsCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Conn. Alerts</div>
                </div>
              </div>
              {safetySummary.trendSummary && (
                <div className="text-[11px] text-muted-foreground flex items-center justify-between">
                  <span>7-Day Safety Trend: <strong className="text-foreground capitalize">{safetySummary.trendSummary.direction}</strong></span>
                  <span>{safetySummary.trendSummary.current7d} this wk · {safetySummary.trendSummary.previous7d} prev wk</span>
                </div>
              )}
              {safetyEvents.length > 0 ? (
                <div className="pt-1 space-y-1.5">
                  <div className="text-[10px] font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-1">
                    <TrendingUp className="w-3 h-3 text-primary" />
                    7-Day Event Activity
                  </div>
                  <div className="grid grid-cols-7 gap-1.5 items-end h-14 pt-1">
                    {recentSafetyTrend.map(day => {
                      const maxDay = Math.max(1, ...recentSafetyTrend.map(d => d.count));
                      const barPct = day.count > 0 ? Math.max(18, Math.round((day.count / maxDay) * 100)) : 8;
                      return (
                        <div key={day.dateKey} className="flex flex-col items-center gap-1 h-full justify-end" title={`${day.dateKey}: ${day.count} event(s)`}>
                          <div className="w-full max-w-[20px] bg-muted rounded-t flex flex-col justify-end h-9 overflow-hidden">
                            <div
                              style={{ height: `${barPct}%` }}
                              className={`w-full rounded-t ${
                                day.highCount > 0 ? "bg-rose-500" : day.count > 0 ? "bg-primary" : "bg-border"
                              }`}
                            />
                          </div>
                          <span className="text-[9px] font-semibold text-muted-foreground">{day.label}</span>
                        </div>
                      );
                    })}
                  </div>
                </div>
              ) : (
                <div className="text-[11px] text-muted-foreground flex items-center gap-1.5 pt-1">
                  <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                  <span>No safety incidents recorded yet. Trends appear when real events are logged.</span>
                </div>
              )}
              {Array.isArray(safetySummary.riskCategories) && safetySummary.riskCategories.length > 0 && (
                <div className="flex flex-wrap gap-1.5 pt-0.5">
                  {safetySummary.riskCategories.slice(0, 4).map((cat: any) => (
                    <span
                      key={cat.category}
                      className="text-[10px] font-medium px-2 py-0.5 rounded-full bg-white border border-border text-foreground"
                    >
                      {cat.category} ({cat.count})
                    </span>
                  ))}
                </div>
              )}
            </div>
          )}

          {highPriorityEvent ? (
            <div className="p-4 rounded-xl border border-rose-200 bg-rose-50/30 space-y-3">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <span className="text-[10px] font-bold uppercase tracking-wider text-rose-700 bg-rose-100 px-2 py-0.5 rounded-full">
                    {highPriorityEvent.severity} Priority
                  </span>
                  <h4 className="font-bold text-sm text-foreground mt-1.5">
                    {highPriorityEvent.title}
                  </h4>
                  <div className="text-[11px] text-muted-foreground">
                    {highPriorityEvent.timestamp} · Contact: {highPriorityEvent.relatedContactName || "Unknown"}
                  </div>
                </div>
              </div>

              <p className="text-xs text-muted-foreground leading-relaxed">
                {highPriorityEvent.detail}
              </p>

              {/* Signals Bullet Preview */}
              <div className="space-y-1 text-xs text-foreground bg-white/80 p-2.5 rounded-lg border border-rose-100">
                <div className="text-[11px] font-bold text-muted-foreground uppercase">Detected Signals:</div>
                {highPriorityEvent.signals.slice(0, 2).map((s: string, idx: number) => (
                  <div key={idx} className="flex items-center gap-1.5 text-xs text-rose-950">
                    <span className="text-rose-500 font-bold">•</span>
                    <span className="truncate">{s}</span>
                  </div>
                ))}
              </div>

              {/* Privacy Footnote */}
              <div className="text-[11px] text-indigo-900 flex items-center gap-1.5 font-semibold">
                <Lock className="w-3.5 h-3.5 text-primary" />
                <span>Conversation content is protected and private</span>
              </div>

              {/* Working Buttons */}
              <div className="flex items-center gap-2 pt-1">
                <Button
                  size="sm"
                  onClick={() => setSelectedEventId(highPriorityEvent.id)}
                  className="flex-1 rounded-xl bg-primary hover:bg-primary/90 text-white font-semibold text-xs h-8"
                >
                  <Eye className="w-3.5 h-3.5 mr-1" />
                  Review Event
                </Button>
                {highPriorityEvent.relatedContactId && (
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      restrictContact(highPriorityEvent.relatedContactId!, highPriorityEvent.relatedContactName || "Contact");
                    }}
                    className="flex-1 rounded-xl border-border text-foreground hover:bg-muted font-semibold text-xs h-8"
                  >
                    Restrict Contact
                  </Button>
                )}
              </div>
            </div>
          ) : (
            <div className="text-center py-10 text-xs text-muted-foreground">
              No open high-priority safety concerns.
            </div>
          )}

          {/* Account Alerts & Open Reports Summary */}
          {recentReports.length > 0 && (
            <div className="p-3 bg-amber-50/60 border border-amber-200 rounded-xl space-y-1.5 text-xs">
              <div className="flex items-center justify-between font-bold text-amber-950">
                <span>Reports Requiring Review ({recentReports.length})</span>
                <button
                  type="button"
                  onClick={() => onNavigateTab("safety_events")}
                  className="text-primary font-semibold hover:underline text-[11px]"
                >
                  Open Queue
                </button>
              </div>
              {recentReports.slice(0, 2).map((rep: any) => (
                <div key={rep.id} className="text-[11px] text-amber-900 flex items-center justify-between gap-2">
                  <span className="truncate">
                    • {rep.category} ({rep.targetType})
                  </span>
                  <span className="capitalize font-semibold shrink-0">{rep.status.replace(/_/g, " ")}</span>
                </div>
              ))}
            </div>
          )}

          {accountAlerts.length > 0 && (
            <div className="space-y-1.5">
              {accountAlerts.slice(0, 2).map(al => (
                <button
                  key={al.id}
                  type="button"
                  onClick={() => onNavigateTab(al.targetTab as any)}
                  className="w-full text-left p-2.5 rounded-xl border border-border bg-muted/30 hover:bg-muted/60 transition-colors text-xs flex items-center justify-between gap-2"
                >
                  <div className="min-w-0">
                    <div className="font-bold text-foreground truncate">{al.title}</div>
                    <div className="text-[11px] text-muted-foreground truncate">{al.message}</div>
                  </div>
                  <ArrowRight className="w-3.5 h-3.5 text-muted-foreground shrink-0" />
                </button>
              ))}
            </div>
          )}

          {/* Quick Circle Status */}
          <div className="p-3 bg-muted/40 rounded-xl text-xs text-muted-foreground flex flex-wrap items-center justify-between gap-2">
            <span className="flex items-center gap-1.5 min-w-0">
              <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
              <span>SafeSphere Verified Circle roster synchronized</span>
            </span>
            <span className="font-semibold text-foreground whitespace-nowrap shrink-0">Active Circle</span>
          </div>
        </div>
      </div>

      {/* Safety Event Detail Modal */}
      <SafetyEventDetailModal
        event={selectedEvent}
        isOpen={!!selectedEvent}
        onClose={() => setSelectedEventId(null)}
        onMarkReviewed={markEventReviewed}
        onRestrictContact={restrictContact}
        onBlockContact={blockUser}
        onResolveEvent={resolveSafetyEvent}
      />

      {/* Register Child Modal */}
      <RegisterChildModal
        isOpen={isRegisterChildOpen}
        onClose={() => setIsRegisterChildOpen(false)}
      />
    </div>
  );
}

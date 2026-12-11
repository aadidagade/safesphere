import { useEffect, useMemo, useState } from "react";
import {
  ShieldAlert,
  AlertTriangle,
  Info,
  CheckCircle,
  Filter,
  Eye,
  Lock,
  Ban,
  UserX,
  Search,
  Clock,
  TrendingUp,
  Layers
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, SafetyEvent } from "@/contexts/SocialStateContext";
import { fetchSafetyAnalysisStatusWithPhp, SafetyAnalysisStatusDto } from "@/services/api";
import { SafetyEventDetailModal } from "./SafetyEventDetailModal";

export function GuardianSafetyEvents() {
  const {
    safetyEvents,
    reports,
    sectionStatus,
    retrySection,
    markEventReviewed,
    restrictContact,
    blockUser,
    resolveSafetyEvent
  } = useSocialState();

  const [activeFilter, setActiveFilter] = useState<"all" | "high" | "medium" | "low">("all");
  const [categoryFilter, setCategoryFilter] = useState<string>("all");
  const [statusFilter, setStatusFilter] = useState<"all" | "open" | "reviewed" | "resolved">("all");
  const [dateFilter, setDateFilter] = useState<"all" | "24h" | "7d" | "30d">("all");
  const [sortBy, setSortBy] = useState<"newest" | "oldest" | "severity_desc">("newest");
  const [search, setSearch] = useState("");
  const [selectedEventId, setSelectedEventId] = useState<string | null>(null);
  const [analysisStatus, setAnalysisStatus] = useState<SafetyAnalysisStatusDto | null>(null);

  useEffect(() => {
    let active = true;
    void fetchSafetyAnalysisStatusWithPhp()
      .then(res => {
        if (active) setAnalysisStatus(res);
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, []);

  const selectedEvent = safetyEvents.find(e => e.id === selectedEventId) || null;

  const categories = useMemo(() => {
    const set = new Set<string>();
    safetyEvents.forEach(e => {
      if (e.category) set.add(e.category);
    });
    return Array.from(set).sort();
  }, [safetyEvents]);

  const parseTimelineSignals = (signals: string[]) => {
    let trajectory: string | null = null;
    let firstIndicator: string | null = null;
    let pattern: string | null = null;
    const otherSignals: string[] = [];

    for (const sig of signals) {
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
    return { trajectory, firstIndicator, pattern, otherSignals };
  };

  const getEventTimeMs = (event: SafetyEvent) => {
    const raw = event.createdAt || event.timestamp;
    if (!raw) return 0;
    const parsed = Date.parse(raw);
    return Number.isNaN(parsed) ? 0 : parsed;
  };

  const severityRank = (sev: SafetyEvent["severity"]) => {
    if (sev === "high") return 3;
    if (sev === "medium") return 2;
    return 1;
  };

  const filteredEvents = useMemo(() => {
    const now = Date.now();
    const cutoffMs =
      dateFilter === "24h"
        ? now - 24 * 60 * 60 * 1000
        : dateFilter === "7d"
        ? now - 7 * 24 * 60 * 60 * 1000
        : dateFilter === "30d"
        ? now - 30 * 24 * 60 * 60 * 1000
        : 0;

    return safetyEvents
      .filter(e => {
        const matchesSeverity = activeFilter === "all" || e.severity === activeFilter;
        const matchesCategory = categoryFilter === "all" || e.category === categoryFilter;
        const matchesStatus = statusFilter === "all" || e.status === statusFilter;
        const eventMs = getEventTimeMs(e);
        const matchesDate = dateFilter === "all" || (eventMs > 0 && eventMs >= cutoffMs);
        const q = search.trim().toLowerCase();
        const matchesSearch =
          !q ||
          e.title.toLowerCase().includes(q) ||
          e.category.toLowerCase().includes(q) ||
          e.detail.toLowerCase().includes(q) ||
          (e.childName || "").toLowerCase().includes(q);
        return matchesSeverity && matchesCategory && matchesStatus && matchesDate && matchesSearch;
      })
      .sort((a, b) => {
        if (sortBy === "severity_desc") {
          const diff = severityRank(b.severity) - severityRank(a.severity);
          if (diff !== 0) return diff;
          return getEventTimeMs(b) - getEventTimeMs(a);
        }
        if (sortBy === "oldest") {
          return getEventTimeMs(a) - getEventTimeMs(b);
        }
        return getEventTimeMs(b) - getEventTimeMs(a);
      });
  }, [safetyEvents, activeFilter, categoryFilter, statusFilter, dateFilter, sortBy, search]);

  const getSeverityPill = (severity: SafetyEvent["severity"]) => {
    switch (severity) {
      case "high":
        return (
          <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200">
            <AlertTriangle className="w-3 h-3" />
            HIGH · Requires Review
          </span>
        );
      case "medium":
        return (
          <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">
            <ShieldAlert className="w-3 h-3" />
            MEDIUM · Attention
          </span>
        );
      case "low":
        return (
          <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
            <Info className="w-3 h-3" />
            LOW · Informational
          </span>
        );
    }
  };

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.safetyEvents.loading}
        error={sectionStatus.safetyEvents.error}
        loadingLabel="Loading safety events..."
        onRetry={() => {
          void retrySection("safetyEvents");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-foreground">Safety Events Queue</h2>
          <p className="text-xs text-muted-foreground mt-0.5">
            Contextual safety alerts categorized into three severity levels. Raw message text is never accessed.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          {analysisStatus && (
            <div
              className={`px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5 ${
                analysisStatus.mode === "mock"
                  ? "bg-amber-50 border-amber-200 text-amber-800"
                  : analysisStatus.mode === "provider"
                  ? "bg-emerald-50 border-emerald-200 text-emerald-800"
                  : "bg-slate-100 border-slate-200 text-slate-700"
              }`}
              title={analysisStatus.disclaimer}
            >
              <Info className="w-3.5 h-3.5" />
              <span>AI Analysis: {analysisStatus.statusLabel}</span>
            </div>
          )}
          <div className="px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-100 text-xs font-semibold text-primary flex items-center gap-1.5">
            <Lock className="w-3.5 h-3.5" />
            <span>Privacy-Protected Signal Vault</span>
          </div>
        </div>
      </div>

      {analysisStatus && (
        <div className="rounded-xl border border-border/80 bg-muted/30 px-3.5 py-2.5 text-xs text-muted-foreground flex items-start gap-2">
          <Info className="w-4 h-4 text-primary shrink-0 mt-0.5" />
          <div>
            <span className="font-semibold text-foreground">{analysisStatus.statusLabel}:</span>{" "}
            {analysisStatus.disclaimer} Automated human review gating is active (no automatic account restrictions).
          </div>
        </div>
      )}

      {/* Filter Tabs & Search */}
      <div className="space-y-3">
        <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-1.5 w-full lg:w-auto">
            <Filter className="w-3.5 h-3.5 text-muted-foreground mr-0.5 shrink-0" />
            {[
              { id: "all", label: `All (${safetyEvents.length})` },
              {
                id: "high",
                label: `Requires Review (${safetyEvents.filter(e => e.severity === "high").length})`
              },
              {
                id: "medium",
                label: `Attention (${safetyEvents.filter(e => e.severity === "medium").length})`
              },
              {
                id: "low",
                label: `Informational (${safetyEvents.filter(e => e.severity === "low").length})`
              }
            ].map(f => (
              <button
                key={f.id}
                onClick={() => setActiveFilter(f.id as any)}
                className={`px-3 py-1.5 rounded-full text-xs font-bold transition-colors whitespace-nowrap ${
                  activeFilter === f.id
                    ? "bg-primary text-white"
                    : "bg-white border border-border text-muted-foreground hover:bg-muted"
                }`}
              >
                {f.label}
              </button>
            ))}
          </div>

          <div className="relative w-full sm:w-64">
            <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
            <Input
              placeholder="Search signals..."
              value={search}
              onChange={e => setSearch(e.target.value)}
              className="pl-8 h-9 text-xs rounded-full border-border bg-white"
            />
          </div>
        </div>

        {/* Category, Review Status, Date Range & Sort Controls */}
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <Select value={categoryFilter} onValueChange={setCategoryFilter}>
            <SelectTrigger size="sm" className="rounded-xl bg-white text-xs font-medium">
              <SelectValue placeholder="All Categories" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Categories</SelectItem>
              {categories.map(cat => (
                <SelectItem key={cat} value={cat}>
                  {cat}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Select value={statusFilter} onValueChange={val => setStatusFilter(val as any)}>
            <SelectTrigger size="sm" className="rounded-xl bg-white text-xs font-medium">
              <SelectValue placeholder="All Review States" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Review States</SelectItem>
              <SelectItem value="open">Open / Unreviewed</SelectItem>
              <SelectItem value="reviewed">Reviewed</SelectItem>
              <SelectItem value="resolved">Resolved</SelectItem>
            </SelectContent>
          </Select>

          <Select value={dateFilter} onValueChange={val => setDateFilter(val as any)}>
            <SelectTrigger size="sm" className="rounded-xl bg-white text-xs font-medium">
              <SelectValue placeholder="Any Time" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Any Time</SelectItem>
              <SelectItem value="24h">Last 24 Hours</SelectItem>
              <SelectItem value="7d">Last 7 Days</SelectItem>
              <SelectItem value="30d">Last 30 Days</SelectItem>
            </SelectContent>
          </Select>

          <Select value={sortBy} onValueChange={val => setSortBy(val as any)}>
            <SelectTrigger size="sm" className="rounded-xl bg-white text-xs font-medium">
              <SelectValue placeholder="Sort: Newest" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="newest">Sort: Most Recent</SelectItem>
              <SelectItem value="severity_desc">Sort: Highest Severity</SelectItem>
              <SelectItem value="oldest">Sort: Oldest First</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </div>

      {/* Events List */}
      <div className="space-y-3">
        {filteredEvents.length === 0 ? (
          <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2">
            <CheckCircle className="w-10 h-10 text-emerald-500/60 mx-auto" />
            <h3 className="font-bold text-sm text-foreground">No events in this category</h3>
            <p className="text-xs text-muted-foreground">
              All interactions under this severity criteria are currently clear.
            </p>
          </div>
        ) : (
          filteredEvents.map(event => {
            const timeline = parseTimelineSignals(event.signals || []);
            const hasTimeline = !!(timeline.trajectory || timeline.firstIndicator || timeline.pattern);

            return (
            <div
              key={event.id}
              className={`bg-white border rounded-2xl p-5 shadow-2xs transition-all space-y-3 hover:border-primary/40 ${
                event.severity === "high" ? "border-rose-200" : "border-border"
              }`}
            >
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  {getSeverityPill(event.severity)}
                  <span className="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200">
                    {event.category}
                  </span>
                  {event.childName && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-indigo-50/70 text-indigo-800 border border-indigo-100">
                      Child: {event.childName}
                    </span>
                  )}
                  <span className="text-xs text-muted-foreground">{event.timestamp}</span>
                  <span className="text-xs font-semibold px-2 py-0.5 rounded-md bg-muted text-foreground capitalize">
                    {event.status}
                  </span>
                  {typeof event.incidentCount === "number" && event.incidentCount > 1 && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                      {event.incidentCount} incidents
                    </span>
                  )}
                  {typeof event.confidenceScore === "number" && event.confidenceScore > 0 && (
                    <span className="text-[11px] font-medium px-2 py-0.5 rounded-full bg-muted/60 text-muted-foreground border border-border/80">
                      {Math.round(event.confidenceScore * 100)}% conf.
                    </span>
                  )}
                  {event.reportStatus && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-primary border border-indigo-200 capitalize">
                      Report: {event.reportStatus.replace(/_/g, " ")}
                    </span>
                  )}
                  {event.reviewDecision && event.reviewDecision !== "none" && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 capitalize">
                      Decision: {event.reviewDecision.replace(/_/g, " ")}
                    </span>
                  )}
                </div>

                <div className="flex items-center gap-1.5 self-end sm:self-auto">
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setSelectedEventId(event.id)}
                    className="rounded-xl text-xs h-8 px-3 border-border hover:bg-muted font-semibold"
                  >
                    <Eye className="w-3.5 h-3.5 mr-1" />
                    View Details
                  </Button>
                  {event.relatedContactId && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        void restrictContact(
                          event.relatedContactId!,
                          event.relatedContactName || "User",
                          event.childId || undefined
                        );
                      }}
                      className="rounded-xl text-xs h-8 px-3 border-amber-200 text-amber-800 hover:bg-amber-50 font-semibold"
                    >
                      <Ban className="w-3.5 h-3.5 mr-1" />
                      Restrict
                    </Button>
                  )}
                </div>
              </div>

              <div>
                <h3 className="text-base font-bold text-foreground">{event.title}</h3>
                <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
                  {event.detail}
                </p>
              </div>

              {/* Contextual Timeline Strip (Phase 6) */}
              {hasTimeline && (
                <div className="p-2.5 rounded-xl bg-indigo-50/40 border border-indigo-100/80 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[11px] text-indigo-950">
                  {timeline.trajectory && (
                    <span className="inline-flex items-center gap-1 font-semibold">
                      <TrendingUp className="w-3.5 h-3.5 text-primary shrink-0" />
                      Trajectory: <span className="font-bold">{timeline.trajectory}</span>
                    </span>
                  )}
                  {timeline.firstIndicator && (
                    <span className="inline-flex items-center gap-1">
                      <Clock className="w-3.5 h-3.5 text-primary shrink-0" />
                      First indicator: <span className="font-medium">{timeline.firstIndicator}</span>
                    </span>
                  )}
                  {timeline.pattern && (
                    <span className="inline-flex items-center gap-1">
                      <Layers className="w-3.5 h-3.5 text-primary shrink-0" />
                      Pattern: <span className="font-medium">{timeline.pattern}</span>
                    </span>
                  )}
                </div>
              )}

              {/* Signals Preview Chips */}
              {timeline.otherSignals.length > 0 && (
                <div className="flex flex-wrap gap-2 pt-1">
                  {timeline.otherSignals.map((sig, i) => (
                    <span
                      key={i}
                      className="inline-flex items-center gap-1 text-[11px] font-medium bg-muted/60 text-foreground px-2.5 py-1 rounded-lg border border-border/80"
                    >
                      <span className="text-primary font-bold">•</span>
                      {sig}
                    </span>
                  ))}
                </div>
              )}

              <div className="pt-2 border-t border-border/60 flex items-center justify-between text-xs text-muted-foreground">
                <span className="flex items-center gap-1 text-indigo-950 font-medium">
                  <Lock className="w-3.5 h-3.5 text-primary" />
                  Conversation content: 🔒 Private
                </span>
                <span>Contact: <strong>{event.relatedContactName || "Unverified Contact"}</strong></span>
              </div>
            </div>
            );
          })
        )}
      </div>

      {/* Submitted Safety Reports Summary */}
      {reports.length > 0 && (
        <div className="bg-white border border-border rounded-2xl p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h3 className="font-bold text-sm text-foreground">Safety Reports Log ({reports.length})</h3>
            <span className="text-[11px] text-muted-foreground">
              Reporter identities are privacy-protected
            </span>
          </div>
          <div className="space-y-2">
            {reports.slice(0, 10).map(rep => (
              <div
                key={rep.id}
                className="p-3 rounded-xl border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
              >
                <div className="space-y-0.5 min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-bold text-foreground">{rep.category}</span>
                    <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-muted text-muted-foreground">
                      {rep.targetType === "message_reference" ? "message" : rep.targetType}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                      · Source: {rep.reporterLabel || "Protected SafeSphere member"}
                    </span>
                  </div>
                  {rep.resolutionNotes && (
                    <div className="text-[11px] text-emerald-700">Decision note: {rep.resolutionNotes}</div>
                  )}
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <span className="text-[10px] font-bold capitalize px-2.5 py-0.5 rounded-full bg-indigo-50 text-primary border border-indigo-200">
                    {rep.status.replace(/_/g, " ")}
                  </span>
                  {rep.reviewDecision && rep.reviewDecision !== "none" && (
                    <span className="text-[10px] font-semibold capitalize px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                      {rep.reviewDecision.replace(/_/g, " ")}
                    </span>
                  )}
                  {rep.safetyEventId && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => setSelectedEventId(rep.safetyEventId!)}
                      className="h-7 px-2.5 rounded-lg text-[11px]"
                    >
                      Review
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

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
    </div>
  );
}

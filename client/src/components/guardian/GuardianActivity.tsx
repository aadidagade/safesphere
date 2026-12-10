import {
  ShieldCheck,
  ShieldAlert,
  Lock,
  Calendar,
  CheckCircle2
} from "lucide-react";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState } from "@/contexts/SocialStateContext";

export function GuardianActivity() {
  const {
    safetyEvents,
    registeredChildren,
    guardianActivity,
    sectionStatus,
    retrySection
  } = useSocialState();

  const childName = registeredChildren[0]?.name || "Student";
  const overviews = guardianActivity?.childOverviews ?? [];
  const aggregates = guardianActivity?.childAggregates ?? [];

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.activity.loading || sectionStatus.safetyEvents.loading}
        error={sectionStatus.activity.error || sectionStatus.safetyEvents.error}
        loadingLabel="Loading guardian activity summary..."
        onRetry={() => {
          void retrySection("activity");
          void retrySection("safetyEvents");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-foreground">Safe Activity Timeline</h2>
          <p className="text-xs text-muted-foreground mt-0.5">
            Verified records of approved academic interactions, safety signals, and device boundaries for {childName}.
          </p>
        </div>

        <div className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-100 text-xs font-semibold text-primary">
          <Lock className="w-3.5 h-3.5" />
          <span>Private Message Contents Excluded</span>
        </div>
      </div>

      {/* Privacy-Preserving Child Summary Strip */}
      {overviews.length > 0 && (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {overviews.map(child => (
            <div
              key={child.childId}
              className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3"
            >
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="font-bold text-sm text-foreground">{child.childName}</h3>
                  <p className="text-[11px] text-muted-foreground">@{child.childUsername}</p>
                </div>
                <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                  {child.presenceStatus || "Active"}
                </span>
              </div>
              <div className="grid grid-cols-4 gap-2 text-center text-xs">
                <div className="p-2 rounded-xl bg-muted/30">
                  <div className="font-black text-foreground">{Number(child.activeFriendsCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Friends</div>
                </div>
                <div className="p-2 rounded-xl bg-muted/30">
                  <div className="font-black text-foreground">{Number(child.pendingGuardianRequestsCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Pending</div>
                </div>
                <div className="p-2 rounded-xl bg-muted/30">
                  <div className="font-black text-amber-600">{Number(child.activeSafetyEventsCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Signals</div>
                </div>
                <div className="p-2 rounded-xl bg-muted/30">
                  <div className="font-black text-rose-600">{Number(child.activeSosCount ?? 0)}</div>
                  <div className="text-[10px] text-muted-foreground">Active SOS</div>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* High-Level Aggregated Metrics (7-Day Privacy-Preserving Counts) */}
      {aggregates.length > 0 && (
        <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <h3 className="font-bold text-sm text-foreground">7-Day High-Level Activity Totals</h3>
              <p className="text-[11px] text-muted-foreground">
                Aggregated counts across posts, connections, messaging volume, shared files, and safety events (no message transcripts).
              </p>
            </div>
            <span className="text-[11px] font-semibold text-primary bg-indigo-50 px-2.5 py-1 rounded-full border border-indigo-100 self-start">
              Timezone: {aggregates[0]?.timezone || "UTC"}
            </span>
          </div>

          <div className="space-y-3">
            {aggregates.map((agg: any) => (
              <div key={agg.childId} className="p-3.5 rounded-xl border border-border bg-muted/10 space-y-2.5">
                <div className="flex items-center justify-between text-xs font-bold text-foreground">
                  <span>{agg.childName}</span>
                  <span className="text-[11px] font-normal text-muted-foreground">Summary date: {agg.summaryDate}</span>
                </div>
                <div className="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center text-xs">
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-foreground">{Number(agg.postsCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">Posts</div>
                  </div>
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-foreground">{Number(agg.newConnectionsCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">New Friends</div>
                  </div>
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-foreground">{Number(agg.friendRequestsCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">Requests</div>
                  </div>
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-primary">{Number(agg.messagesCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">Msg Count</div>
                  </div>
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-foreground">{Number(agg.filesSharedCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">Files Shared</div>
                  </div>
                  <div className="p-2 rounded-lg bg-white border border-border/60">
                    <div className="font-black text-amber-600">{Number(agg.safetyAlertsCount ?? 0)}</div>
                    <div className="text-[10px] text-muted-foreground">Safety Events</div>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Activity Timeline List */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs">
        {safetyEvents.length === 0 ? (
          <div className="py-12 text-center space-y-3">
            <div className="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center">
              <ShieldCheck className="w-6 h-6" />
            </div>
            <div className="space-y-1">
              <h3 className="font-bold text-sm text-foreground">No safety incidents or activity logged</h3>
              <p className="text-xs text-muted-foreground max-w-md mx-auto">
                When your registered children connect with approved peers, exchange study files, or trigger safety actions, high-level privacy-preserving audit logs will appear here.
              </p>
            </div>
          </div>
        ) : (
          <div className="divide-y divide-border/60">
            {safetyEvents.map(item => (
              <div key={item.id} className="py-4 first:pt-0 last:pb-0 flex items-start gap-3.5">
                <div
                  className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 mt-0.5 ${
                    item.severity === "high"
                      ? "text-rose-600 bg-rose-50"
                      : item.severity === "medium"
                      ? "text-amber-600 bg-amber-50"
                      : "text-emerald-600 bg-emerald-50"
                  }`}
                >
                  <ShieldAlert className="w-5 h-5" />
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                    <div className="flex items-center gap-2">
                      <h3 className="font-bold text-sm text-foreground">{item.title}</h3>
                      <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-muted text-muted-foreground">
                        {item.category}
                      </span>
                    </div>
                    <span className="text-xs text-muted-foreground flex items-center gap-1">
                      <Calendar className="w-3 h-3" />
                      {item.timestamp}
                    </span>
                  </div>
                  <p className="text-xs text-muted-foreground mt-1 leading-relaxed">
                    {item.detail}
                  </p>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Privacy Notice Banner */}
      <div className="p-4 rounded-xl bg-muted/40 border border-border flex items-center justify-between text-xs text-muted-foreground">
        <span className="flex items-center gap-2">
          <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          All logged events represent metadata and status tokens only.
        </span>
        <span className="font-semibold text-foreground hidden sm:inline">
          Audit Retention: 30 Days
        </span>
      </div>
    </div>
  );
}

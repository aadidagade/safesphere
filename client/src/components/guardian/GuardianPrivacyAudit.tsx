import { useCallback, useEffect, useState } from "react";
import {
  ShieldCheck,
  Lock,
  CheckCircle2,
  XCircle,
  AlertCircle,
  RefreshCw,
  Eye,
  FileLock2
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
import {
  fetchGuardianAuditLogsWithPhp,
  GuardianAuditResponseDto
} from "@/services/api";

export function GuardianPrivacyAudit() {
  const [actionCategory, setActionCategory] = useState<
    "all" | "safety" | "access_denied" | "child_management" | "sos" | "account"
  >("all");
  const [statusFilter, setStatusFilter] = useState<"all" | "success" | "denied" | "error">("all");
  const [dateRange, setDateRange] = useState<"all" | "24h" | "7d" | "30d">("all");
  const [data, setData] = useState<GuardianAuditResponseDto | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  const loadAudit = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      let dateFrom = "";
      if (dateRange !== "all") {
        const days = dateRange === "24h" ? 1 : dateRange === "7d" ? 7 : 30;
        const d = new Date(Date.now() - days * 86400 * 1000);
        dateFrom = d.toISOString().slice(0, 10);
      }
      const res = await fetchGuardianAuditLogsWithPhp({
        actionCategory,
        status: statusFilter,
        dateFrom: dateFrom || undefined,
        limit: 60
      });
      setData(res);
    } catch (err: any) {
      setError(err?.message || "Failed to load privacy audit logs.");
    } finally {
      setLoading(false);
    }
  }, [actionCategory, statusFilter, dateRange]);

  useEffect(() => {
    void loadAudit();
  }, [loadAudit]);

  const logs = data?.logs ?? [];
  const summary = data?.summary;
  const transparency = data?.transparency;

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={loading}
        error={error}
        loadingLabel="Loading family privacy & audit logs..."
        onRetry={() => void loadAudit()}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl sm:text-2xl font-black text-foreground tracking-tight flex items-center gap-2">
            <ShieldCheck className="w-6 h-6 text-primary" />
            Privacy Audit & Transparency
          </h1>
          <p className="text-xs sm:text-sm text-muted-foreground mt-0.5">
            Inspect logged family safety access, blocked cross-family attempts, and active privacy protections.
          </p>
        </div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={loading}
          onClick={() => void loadAudit()}
          className="h-9 px-3 rounded-xl font-semibold self-start sm:self-auto"
        >
          <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${loading ? "animate-spin" : ""}`} />
          Refresh
        </Button>
      </div>

      {/* KPI Summary Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div className="bg-white rounded-2xl border border-border p-4 shadow-xs">
          <div className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
            Logged Events
          </div>
          <div className="text-2xl font-black text-foreground mt-1">{summary?.totalLogs ?? 0}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Actual `audit_logs` records</div>
        </div>
        <div className="bg-white rounded-2xl border border-border p-4 shadow-xs">
          <div className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
            Safety Views
          </div>
          <div className="text-2xl font-black text-indigo-700 mt-1">{summary?.safetyAccessCount ?? 0}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Guardian event inspections</div>
        </div>
        <div className="bg-white rounded-2xl border border-border p-4 shadow-xs">
          <div className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
            Review Actions
          </div>
          <div className="text-2xl font-black text-emerald-700 mt-1">{summary?.reviewActionsCount ?? 0}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Human guardian decisions</div>
        </div>
        <div className="bg-white rounded-2xl border border-border p-4 shadow-xs">
          <div className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
            Blocked Access
          </div>
          <div className="text-2xl font-black text-rose-700 mt-1">{summary?.deniedCount ?? 0}</div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Denied requests (HTTP 403)</div>
        </div>
      </div>

      {/* Transparency Guarantees: Verified vs Configured */}
      {transparency && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <div className="bg-indigo-50/60 border border-indigo-200 rounded-2xl p-4 space-y-2">
            <div className="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-indigo-950">
              <Lock className="w-4 h-4 text-primary" />
              Verified System Protections
            </div>
            <ul className="space-y-1.5 text-xs text-indigo-950/90">
              {transparency.verifiedProtections.map((item, idx) => (
                <li key={idx} className="flex items-start gap-2">
                  <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5" />
                  <span>{item}</span>
                </li>
              ))}
            </ul>
          </div>

          <div className="bg-white border border-border rounded-2xl p-4 space-y-2">
            <div className="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-foreground">
              <FileLock2 className="w-4 h-4 text-amber-600" />
              Configured Retention & Analysis Policies
            </div>
            <div className="grid grid-cols-2 gap-2 text-xs">
              <div className="p-2.5 rounded-xl bg-muted/40 border border-border">
                <div className="text-[10px] font-semibold text-muted-foreground uppercase">Context Window</div>
                <div className="font-bold text-foreground mt-0.5">
                  Max {transparency.configuredPolicies.analysisContextWindowLimit} messages
                </div>
              </div>
              <div className="p-2.5 rounded-xl bg-muted/40 border border-border">
                <div className="text-[10px] font-semibold text-muted-foreground uppercase">Context Expiration</div>
                <div className="font-bold text-foreground mt-0.5">
                  {transparency.configuredPolicies.analysisExpirationHours} hours
                </div>
              </div>
              <div className="p-2.5 rounded-xl bg-muted/40 border border-border">
                <div className="text-[10px] font-semibold text-muted-foreground uppercase">Assistant Retention</div>
                <div className="font-bold text-foreground mt-0.5">
                  {transparency.configuredPolicies.safetyAssistantRetentionDays} days
                </div>
              </div>
              <div className="p-2.5 rounded-xl bg-muted/40 border border-border">
                <div className="text-[10px] font-semibold text-muted-foreground uppercase">Human Review</div>
                <div className="font-bold text-emerald-700 mt-0.5">
                  {transparency.configuredPolicies.humanReviewRequired ? "Always Required" : "Optional"}
                </div>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-border p-4 shadow-xs flex flex-wrap items-center gap-3">
        <div className="text-xs font-bold text-muted-foreground flex items-center gap-1.5 mr-1">
          <Eye className="w-3.5 h-3.5" />
          Filter Logs:
        </div>
        <Select value={actionCategory} onValueChange={(v: any) => setActionCategory(v)}>
          <SelectTrigger className="w-[180px] h-9 rounded-xl text-xs">
            <SelectValue placeholder="Action Category" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All Actions</SelectItem>
            <SelectItem value="safety">Safety & Reports</SelectItem>
            <SelectItem value="access_denied">Access Denied</SelectItem>
            <SelectItem value="child_management">Child & Connections</SelectItem>
            <SelectItem value="sos">Emergency SOS</SelectItem>
            <SelectItem value="account">Account & Settings</SelectItem>
          </SelectContent>
        </Select>

        <Select value={statusFilter} onValueChange={(v: any) => setStatusFilter(v)}>
          <SelectTrigger className="w-[140px] h-9 rounded-xl text-xs">
            <SelectValue placeholder="Outcome" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All Outcomes</SelectItem>
            <SelectItem value="success">Success</SelectItem>
            <SelectItem value="denied">Denied (403)</SelectItem>
            <SelectItem value="error">Error</SelectItem>
          </SelectContent>
        </Select>

        <Select value={dateRange} onValueChange={(v: any) => setDateRange(v)}>
          <SelectTrigger className="w-[140px] h-9 rounded-xl text-xs">
            <SelectValue placeholder="Date Range" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">All Time</SelectItem>
            <SelectItem value="24h">Last 24 Hours</SelectItem>
            <SelectItem value="7d">Last 7 Days</SelectItem>
            <SelectItem value="30d">Last 30 Days</SelectItem>
          </SelectContent>
        </Select>
      </div>

      {/* Audit Log List */}
      <div className="bg-white rounded-2xl border border-border shadow-xs overflow-hidden">
        {logs.length === 0 && !loading ? (
          <div className="p-10 text-center space-y-1.5">
            <ShieldCheck className="w-9 h-9 text-muted-foreground/40 mx-auto" />
            <div className="text-sm font-bold text-foreground">No audit records match these filters</div>
            <div className="text-xs text-muted-foreground">
              Family safety views, review decisions, and blocked access attempts are recorded here automatically.
            </div>
          </div>
        ) : (
          <div className="divide-y divide-border">
            {logs.map((log) => (
              <div
                key={log.id}
                className="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 hover:bg-muted/20 transition-colors"
              >
                <div className="space-y-1 min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    {log.status === "denied" ? (
                      <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200">
                        <XCircle className="w-3 h-3" />
                        DENIED
                      </span>
                    ) : log.status === "error" ? (
                      <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">
                        <AlertCircle className="w-3 h-3" />
                        ERROR
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <CheckCircle2 className="w-3 h-3" />
                        SUCCESS
                      </span>
                    )}
                    <span className="text-sm font-bold text-foreground">{log.actionLabel}</span>
                    <span className="text-[11px] font-mono text-muted-foreground bg-muted px-1.5 py-0.5 rounded">
                      {log.action}
                    </span>
                  </div>
                  <div className="text-xs text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span>
                      Actor: <strong className="text-foreground">{log.actorLabel}</strong> ({log.actorRole})
                    </span>
                    <span>
                      Resource: <strong className="text-foreground">{log.resourceType}</strong>
                      {log.resourceId ? ` (${log.resourceId})` : ""}
                    </span>
                    {log.summary && <span>Details: {log.summary}</span>}
                  </div>
                </div>
                <div className="text-[11px] text-muted-foreground font-medium shrink-0">
                  {new Date(log.createdAt.replace(" ", "T") + "Z").toLocaleString()}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

import { useState, useEffect } from "react";
import {
  Bell,
  Lock,
  Shield,
  Smartphone,
  CheckCircle2,
  UserPlus,
  GraduationCap,
  Globe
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
import { RegisterChildModal } from "./RegisterChildModal";

const TIMEZONE_OPTIONS = [
  "UTC",
  "Asia/Kolkata",
  "America/New_York",
  "America/Los_Angeles",
  "Europe/London",
  "Europe/Berlin",
  "Asia/Singapore",
  "Australia/Sydney"
];

export function GuardianSettings() {
  const {
    guardianAccount,
    registeredChildren,
    guardianPreferences,
    updateChildFriendPolicy,
    saveGuardianSettings,
    sectionStatus,
    retrySection
  } = useSocialState();

  const [smsAlerts, setSmsAlerts] = useState(true);
  const [highPriorityPush, setHighPriorityPush] = useState(true);
  const [emailDigest, setEmailDigest] = useState(true);
  const [weeklyDigest, setWeeklyDigest] = useState(true);
  const [timezone, setTimezone] = useState("UTC");
  const [requireNewChildApproval, setRequireNewChildApproval] = useState(true);
  const [isSavingPrefs, setIsSavingPrefs] = useState(false);

  const [isRegisterChildOpen, setIsRegisterChildOpen] = useState(false);
  const [updatingChildId, setUpdatingChildId] = useState<string | null>(null);

  useEffect(() => {
    if (guardianPreferences) {
      setSmsAlerts(guardianPreferences.smsAlertsEnabled);
      setHighPriorityPush(guardianPreferences.pushAlertsEnabled);
      setEmailDigest(guardianPreferences.emailDigestEnabled);
      setWeeklyDigest(guardianPreferences.weeklyActivityDigest);
      setTimezone(guardianPreferences.timezone || "UTC");
      setRequireNewChildApproval(guardianPreferences.requireApprovalForNewChildren);
    }
  }, [guardianPreferences]);

  const handleTogglePolicy = async (childId: string, nextValue: boolean) => {
    setUpdatingChildId(childId);
    try {
      await updateChildFriendPolicy(childId, nextValue);
    } finally {
      setUpdatingChildId(null);
    }
  };

  const handleSavePreferences = async () => {
    if (isSavingPrefs) return;
    setIsSavingPrefs(true);
    try {
      await saveGuardianSettings({
        smsAlertsEnabled: smsAlerts,
        pushAlertsEnabled: highPriorityPush,
        emailDigestEnabled: emailDigest,
        weeklyActivityDigest: weeklyDigest,
        timezone,
        requireApprovalForNewChildren: requireNewChildApproval
      });
    } finally {
      setIsSavingPrefs(false);
    }
  };

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.children.loading || sectionStatus.settings.loading}
        error={sectionStatus.children.error || sectionStatus.settings.error}
        loadingLabel="Loading family settings..."
        onRetry={() => {
          void retrySection("children");
          void retrySection("settings");
        }}
      />

      {/* Header */}
      <div>
        <h2 className="text-2xl font-black text-foreground">Family Safety Preferences</h2>
        <p className="text-xs text-muted-foreground mt-0.5">
          Manage persistent alert thresholds, timezone localization, and child friend approval policies.
        </p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Notification Alert Rules */}
        <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
          <div className="flex items-center gap-2">
            <Bell className="w-5 h-5 text-primary" />
            <h3 className="font-bold text-sm text-foreground">Escalation Notifications</h3>
          </div>

          <div className="space-y-3">
            <div className="flex items-center justify-between gap-3 p-3 rounded-xl border border-border">
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-foreground">Immediate SMS Dispatch</div>
                <div className="text-[11px] text-muted-foreground">
                  Send urgent SMS (simulated adapter in dev) for High-Severity signals & SOS
                </div>
              </div>
              <button
                type="button"
                aria-label="Toggle Immediate SMS Dispatch"
                onClick={() => setSmsAlerts(!smsAlerts)}
                className={`w-11 h-6 shrink-0 flex items-center rounded-full p-1 transition-colors ${
                  smsAlerts ? "bg-primary" : "bg-muted"
                }`}
              >
                <div
                  className={`bg-white w-4 h-4 rounded-full shadow-md transform transition-transform ${
                    smsAlerts ? "translate-x-5" : "translate-x-0"
                  }`}
                />
              </button>
            </div>

            <div className="flex items-center justify-between gap-3 p-3 rounded-xl border border-border">
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-foreground">Attention Signal Push Alerts</div>
                <div className="text-[11px] text-muted-foreground">
                  Notify app for Medium-Severity events requiring review
                </div>
              </div>
              <button
                type="button"
                aria-label="Toggle Push Alerts"
                onClick={() => setHighPriorityPush(!highPriorityPush)}
                className={`w-11 h-6 shrink-0 flex items-center rounded-full p-1 transition-colors ${
                  highPriorityPush ? "bg-primary" : "bg-muted"
                }`}
              >
                <div
                  className={`bg-white w-4 h-4 rounded-full shadow-md transform transition-transform ${
                    highPriorityPush ? "translate-x-5" : "translate-x-0"
                  }`}
                />
              </button>
            </div>

            <div className="flex items-center justify-between gap-3 p-3 rounded-xl border border-border">
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-foreground">Weekly Activity Digest</div>
                <div className="text-[11px] text-muted-foreground">
                  Include aggregated non-private weekly summaries in guardian view
                </div>
              </div>
              <button
                type="button"
                aria-label="Toggle Weekly Digest"
                onClick={() => setWeeklyDigest(!weeklyDigest)}
                className={`w-11 h-6 shrink-0 flex items-center rounded-full p-1 transition-colors ${
                  weeklyDigest ? "bg-primary" : "bg-muted"
                }`}
              >
                <div
                  className={`bg-white w-4 h-4 rounded-full shadow-md transform transition-transform ${
                    weeklyDigest ? "translate-x-5" : "translate-x-0"
                  }`}
                />
              </button>
            </div>
          </div>
        </div>

        {/* Security & Localization */}
        <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
          <div className="flex items-center gap-2">
            <Shield className="w-5 h-5 text-emerald-600" />
            <h3 className="font-bold text-sm text-foreground">Safety Defaults & Localization</h3>
          </div>

          <div className="space-y-3">
            <div className="flex items-center justify-between gap-3 p-3 rounded-xl border border-border">
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-foreground">Default Policy for New Children</div>
                <div className="text-[11px] text-muted-foreground">
                  Require guardian consent after a child accepts a friend request
                </div>
              </div>
              <button
                type="button"
                aria-label="Toggle Default Child Approval Policy"
                onClick={() => setRequireNewChildApproval(!requireNewChildApproval)}
                className={`w-11 h-6 shrink-0 flex items-center rounded-full p-1 transition-colors ${
                  requireNewChildApproval ? "bg-primary" : "bg-muted"
                }`}
              >
                <div
                  className={`bg-white w-4 h-4 rounded-full shadow-md transform transition-transform ${
                    requireNewChildApproval ? "translate-x-5" : "translate-x-0"
                  }`}
                />
              </button>
            </div>

            <div className="flex flex-col xl:flex-row xl:items-center justify-between p-3 rounded-xl border border-border gap-3">
              <div className="flex items-start xl:items-center gap-2 min-w-0 flex-1">
                <Globe className="w-4 h-4 text-primary shrink-0 mt-0.5 xl:mt-0" />
                <div className="min-w-0 flex-1">
                  <div className="text-xs font-bold text-foreground">Dashboard Timezone</div>
                  <div className="text-[11px] text-muted-foreground">
                    Aligns daily screen-time & activity windows
                  </div>
                </div>
              </div>
              <Select value={timezone} onValueChange={setTimezone}>
                <SelectTrigger
                  size="sm"
                  aria-label="Dashboard Timezone"
                  className="rounded-lg bg-white text-xs font-medium text-foreground shrink-0 w-full xl:w-[175px]"
                >
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {!TIMEZONE_OPTIONS.includes(timezone) && (
                    <SelectItem value={timezone}>{timezone}</SelectItem>
                  )}
                  {TIMEZONE_OPTIONS.map(tz => (
                    <SelectItem key={tz} value={tz}>
                      {tz}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="flex items-center justify-between gap-3 p-3 rounded-xl border border-border">
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-foreground">Linked Guardian Account</div>
                <div className="text-[11px] text-muted-foreground truncate">
                  Authenticated Session · {guardianAccount.name || "Authorized"}
                </div>
              </div>
              <span className="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200 flex items-center gap-1 shrink-0 whitespace-nowrap">
                <CheckCircle2 className="w-3.5 h-3.5" />
                Verified
              </span>
            </div>
          </div>
        </div>
      </div>

      {/* Family Circle & Registered Child Accounts */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-border">
          <div>
            <div className="flex items-center gap-2">
              <GraduationCap className="w-5 h-5 text-primary" />
              <h3 className="font-bold text-sm text-foreground">
                Family Sphere & Linked Child Accounts ({registeredChildren.length})
              </h3>
            </div>
            <p className="text-xs text-muted-foreground mt-0.5">
              Provision child login accounts linked to your Family Sphere code <span className="font-mono font-bold text-primary">{guardianAccount.familyCode}</span>.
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

        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
          {registeredChildren.map(child => {
            const requiresApproval = child.requireGuardianFriendApproval ?? true;
            return (
              <div
                key={child.id}
                className="p-3 rounded-xl border border-border bg-[#FAFAFA] flex flex-col justify-between gap-2.5"
              >
                <div className="flex items-center justify-between gap-3">
                  <div className="flex items-center gap-2.5 min-w-0">
                    <Avatar className="w-9 h-9 border border-border shrink-0">
                      <AvatarFallback className={`${child.avatarColor || "bg-indigo-600"} text-white font-bold text-xs`}>
                        {child.initials || child.name.slice(0, 2).toUpperCase()}
                      </AvatarFallback>
                    </Avatar>
                    <div className="min-w-0">
                      <div className="text-xs font-bold text-foreground truncate">{child.name}</div>
                      <div className="text-[11px] font-mono text-primary truncate">@{child.username}</div>
                      <div className="text-[10px] text-muted-foreground truncate">{child.school} · {child.grade}</div>
                    </div>
                  </div>
                  <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                    Active
                  </span>
                </div>

                <div className="pt-2 border-t border-border/60 flex items-center justify-between gap-2">
                  <span className="text-[11px] font-medium text-muted-foreground">
                    Friend Approval
                  </span>
                  <button
                    type="button"
                    disabled={updatingChildId === child.id}
                    onClick={() => void handleTogglePolicy(child.id, !requiresApproval)}
                    className={`text-[10px] font-bold px-2.5 py-1 rounded-full border transition-colors ${
                      requiresApproval
                        ? "bg-indigo-50 text-primary border-indigo-200 hover:bg-indigo-100"
                        : "bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100"
                    }`}
                  >
                    {updatingChildId === child.id
                      ? "Saving..."
                      : requiresApproval
                      ? "Required"
                      : "Direct Accept"}
                  </button>
                </div>
              </div>
            );
          })}
        </div>
      </div>

      {/* Privacy Charter Card */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-3">
        <div className="flex items-center gap-2">
          <Lock className="w-4 h-4 text-primary" />
          <h3 className="font-bold text-sm text-foreground">SafeSphere Privacy Commitment</h3>
        </div>
        <p className="text-xs text-muted-foreground leading-relaxed">
          SafeSphere maintains strict architectural separation between safety signals and personal conversation content. Young people retain personal communication agency, while guardians receive contextual threats without turning normal peer interactions into invasive surveillance.
        </p>
        <div className="flex justify-end pt-1">
          <Button
            size="sm"
            disabled={isSavingPrefs}
            onClick={() => void handleSavePreferences()}
            className="rounded-xl text-xs bg-primary hover:bg-primary/90 text-white font-semibold h-9 px-5"
          >
            {isSavingPrefs ? "Saving..." : "Save Preferences"}
          </Button>
        </div>
      </div>

      {/* Register Child Modal */}
      <RegisterChildModal
        isOpen={isRegisterChildOpen}
        onClose={() => setIsRegisterChildOpen(false)}
      />
    </div>
  );
}

import { useState } from "react";
import {
  LayoutDashboard,
  Activity,
  Users,
  ShieldAlert,
  Clock,
  Phone,
  Settings,
  Sparkles,
  Lock,
  LogOut,
  KeyRound,
  UserPlus,
  Bell,
  Menu,
  X,
  ShieldCheck
} from "lucide-react";
import { toast } from "sonner";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { useSocialState, GuardianTab } from "@/contexts/SocialStateContext";
import { GuardianOverview } from "./GuardianOverview";
import { GuardianActivity } from "./GuardianActivity";
import { GuardianConnections } from "./GuardianConnections";
import { GuardianSafetyEvents } from "./GuardianSafetyEvents";
import { GuardianScreenTime } from "./GuardianScreenTime";
import { GuardianEmergencyContacts } from "./GuardianEmergencyContacts";
import { GuardianPrivacyAudit } from "./GuardianPrivacyAudit";
import { GuardianSettings } from "./GuardianSettings";
import { RegisterChildModal } from "./RegisterChildModal";
import { NotificationsDialog } from "../social/NotificationsDialog";

export function GuardianShell() {
  const {
    role,
    setRole,
    guardianTab,
    setGuardianTab,
    safetyEvents,
    unreadNotificationsCount,
    guardianAccount,
    logout
  } = useSocialState();

  const [isRegisterChildOpen, setIsRegisterChildOpen] = useState(false);
  const [notificationsOpen, setNotificationsOpen] = useState(false);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  const openEventsCount = safetyEvents.filter(e => e.status === "open").length;

  const navItems: { id: GuardianTab; label: string; shortLabel: string; icon: any; badge?: number }[] = [
    { id: "overview", label: "Overview", shortLabel: "Overview", icon: LayoutDashboard },
    { id: "activity", label: "Activity", shortLabel: "Activity", icon: Activity },
    { id: "connections", label: "Connections", shortLabel: "Connect", icon: Users },
    { id: "safety_events", label: "Safety Events", shortLabel: "Safety", icon: ShieldAlert, badge: openEventsCount },
    { id: "screen_time", label: "Screen Time", shortLabel: "Screen", icon: Clock },
    { id: "emergency_contacts", label: "Emergency Contacts", shortLabel: "SOS", icon: Phone },
    { id: "privacy_audit", label: "Privacy & Audit", shortLabel: "Audit", icon: ShieldCheck },
    { id: "settings", label: "Settings", shortLabel: "Settings", icon: Settings }
  ];

  const primaryMobileTabs: GuardianTab[] = ["overview", "connections", "safety_events", "screen_time"];
  const secondaryMobileTabs: GuardianTab[] = ["activity", "emergency_contacts", "privacy_audit", "settings"];

  const renderActiveView = () => {
    switch (guardianTab) {
      case "overview":
        return <GuardianOverview onNavigateTab={setGuardianTab} />;
      case "activity":
        return <GuardianActivity />;
      case "connections":
        return <GuardianConnections />;
      case "safety_events":
        return <GuardianSafetyEvents />;
      case "screen_time":
        return <GuardianScreenTime />;
      case "emergency_contacts":
        return <GuardianEmergencyContacts />;
      case "privacy_audit":
        return <GuardianPrivacyAudit />;
      case "settings":
        return <GuardianSettings />;
      default:
        return <GuardianOverview onNavigateTab={setGuardianTab} />;
    }
  };

  return (
    <div className="min-h-screen bg-[#FAFAFA] text-[#111111] flex flex-col antialiased">
      {/* Guardian Header */}
      <header className="sticky top-0 z-40 bg-white/95 backdrop-blur-md border-b border-[#EAEAEA] h-16 flex items-center justify-between gap-2 px-3 sm:px-6 lg:px-8">
        <div className="flex items-center gap-2 sm:gap-3 min-w-0">
          <button
            type="button"
            onClick={() => setGuardianTab("overview")}
            className="flex items-center gap-2 shrink-0 focus:outline-hidden"
          >
            <div className="w-9 h-9 rounded-xl gradient-brand text-white flex items-center justify-center shadow-xs shrink-0">
              <Sparkles className="w-5 h-5 fill-white/20" />
            </div>
            <span className="font-extrabold text-lg tracking-tight text-[#111111] whitespace-nowrap">
              Safe<span className="text-primary font-black">Sphere</span>
            </span>
          </button>

          <span className="hidden sm:inline-flex text-[10px] font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-primary border border-indigo-100 whitespace-nowrap shrink-0">
            Guardian
          </span>
        </div>

        {/* Guardian Actions & Profile */}
        <div className="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
          {/* Family Code Pill */}
          <div className="hidden lg:flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-indigo-50 border border-indigo-100 text-primary text-xs font-bold whitespace-nowrap shrink-0">
            <KeyRound className="w-3.5 h-3.5 shrink-0" />
            <span>Code:</span>
            <span className="font-mono bg-white px-1.5 py-0.5 rounded text-[11px] border border-indigo-200">
              {guardianAccount.familyCode}
            </span>
          </div>

          {/* Register Child Action Button */}
          <Button
            size="sm"
            onClick={() => setIsRegisterChildOpen(true)}
            className="h-8 sm:h-9 px-2.5 sm:px-3 rounded-xl bg-primary text-white hover:bg-primary/95 text-[11px] sm:text-xs font-bold flex items-center gap-1.5 shadow-2xs whitespace-nowrap shrink-0"
          >
            <UserPlus className="w-3.5 h-3.5 shrink-0" />
            <span className="sm:hidden">Add Child</span>
            <span className="hidden sm:inline">Register Child</span>
          </Button>

          <button
            type="button"
            onClick={() => setNotificationsOpen(true)}
            className="relative p-2 rounded-full hover:bg-muted text-muted-foreground hover:text-foreground transition-colors shrink-0"
            title="Notifications"
            aria-label="Notifications"
          >
            <Bell className="w-4 h-4" />
            {unreadNotificationsCount > 0 && (
              <span className="absolute top-0.5 right-0.5 min-w-[16px] h-4 px-1 rounded-full bg-primary text-white text-[10px] font-bold flex items-center justify-center">
                {unreadNotificationsCount > 99 ? "99+" : unreadNotificationsCount}
              </span>
            )}
          </button>

          <div className="flex items-center gap-2 pl-1 sm:pl-2 sm:border-l sm:border-border/80 shrink-0">
            <Avatar className="hidden sm:flex w-8 h-8 border border-border shrink-0">
              <AvatarFallback className="bg-emerald-600 text-white font-bold text-xs">
                {guardianAccount.name.split(" ").map(n => n[0]).join("") || "G"}
              </AvatarFallback>
            </Avatar>
            <div className="hidden xl:block text-left leading-tight whitespace-nowrap">
              <div className="text-xs font-bold text-foreground">{guardianAccount.name}</div>
            </div>

            {/* Sign Out Button */}
            <button
              onClick={() => {
                logout();
                toast.info("Signed out of Guardian Portal.");
              }}
              className="p-2 rounded-full hover:bg-muted text-muted-foreground hover:text-foreground transition-colors shrink-0"
              title="Sign Out / Switch User"
              aria-label="Sign Out"
            >
              <LogOut className="w-4 h-4" />
            </button>
          </div>
        </div>
      </header>

      {/* Main Container with Sidebar */}
      <div className="flex-1 flex max-w-7xl w-full mx-auto">
        {/* Desktop Sidebar Rail */}
        <aside className="hidden md:flex shrink-0 flex-col w-64 p-4 border-r border-[#EAEAEA] bg-white sticky top-16 h-[calc(100vh-4rem)] justify-between overflow-y-auto">
          <div className="space-y-4">
            <div className="px-3 pt-1 flex items-center justify-between gap-2">
              <div className="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">
                Family Safety Brief
              </div>
              {guardianAccount.familyCode && (
                <span className="lg:hidden font-mono text-[10px] font-bold px-1.5 py-0.5 rounded bg-indigo-50 text-primary border border-indigo-100">
                  {guardianAccount.familyCode}
                </span>
              )}
            </div>

            {/* Navigation tabs */}
            <nav className="space-y-1">
              {navItems.map(item => {
                const Icon = item.icon;
                const isActive = guardianTab === item.id;
                return (
                  <button
                    key={item.id}
                    onClick={() => setGuardianTab(item.id)}
                    className={`w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-all ${
                      isActive
                        ? "bg-accent/70 text-accent-foreground font-bold"
                        : "text-muted-foreground hover:text-foreground hover:bg-muted/60"
                    }`}
                  >
                    <div className="flex items-center gap-3 min-w-0">
                      <Icon className={`w-4 h-4 shrink-0 ${isActive ? "text-primary" : "text-muted-foreground"}`} />
                      <span className="truncate">{item.label}</span>
                    </div>
                    {item.badge !== undefined && item.badge > 0 && (
                      <span className="px-2 py-0.5 rounded-full bg-amber-500 text-white text-[10px] font-bold shrink-0">
                        {item.badge}
                      </span>
                    )}
                  </button>
                );
              })}
            </nav>
          </div>

          {/* Privacy Footnote & Sign Out */}
          <div className="space-y-2 pt-4">
            <div className="p-3 bg-muted/30 border border-border/80 rounded-xl space-y-1">
              <div className="flex items-center gap-1.5 text-xs font-bold text-foreground">
                <Lock className="w-3.5 h-3.5 text-primary shrink-0" />
                <span>Privacy-First Design</span>
              </div>
              <p className="text-[11px] text-muted-foreground leading-relaxed">
                SafeSphere provides contextual signals without exposing child conversation transcripts.
              </p>
            </div>

            <button
              onClick={() => {
                logout();
                toast.info("Signed out of Guardian Portal.");
              }}
              className="w-full flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition-colors"
            >
              <LogOut className="w-4 h-4 text-rose-600 shrink-0" />
              <span>Sign Out of Portal</span>
            </button>
          </div>
        </aside>

        {/* Content Bay */}
        <main className="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 pb-24 md:pb-8">
          {renderActiveView()}
        </main>
      </div>

      {/* Mobile Guardian Bottom Bar */}
      <nav className="md:hidden fixed bottom-0 left-0 right-0 z-40 bg-white/95 backdrop-blur-md border-t border-[#EAEAEA] h-16 flex items-center justify-around px-1 shadow-lg">
        {navItems
          .filter(item => primaryMobileTabs.includes(item.id))
          .map(item => {
            const Icon = item.icon;
            const isActive = guardianTab === item.id && !mobileMenuOpen;
            return (
              <button
                key={item.id}
                onClick={() => {
                  setGuardianTab(item.id);
                  setMobileMenuOpen(false);
                }}
                className={`relative flex flex-col items-center justify-center flex-1 h-full gap-1 transition-colors ${
                  isActive ? "text-primary font-bold" : "text-muted-foreground"
                }`}
              >
                <Icon className="w-5 h-5" />
                <span className="text-[10px] whitespace-nowrap">{item.shortLabel}</span>
                {item.badge !== undefined && item.badge > 0 && (
                  <span className="absolute top-2 right-1/4 w-2 h-2 rounded-full bg-amber-500" />
                )}
              </button>
            );
          })}

        <button
          type="button"
          onClick={() => setMobileMenuOpen(prev => !prev)}
          className={`flex flex-col items-center justify-center flex-1 h-full gap-1 transition-colors ${
            mobileMenuOpen || secondaryMobileTabs.includes(guardianTab)
              ? "text-primary font-bold"
              : "text-muted-foreground"
          }`}
        >
          <Menu className="w-5 h-5" />
          <span className="text-[10px] whitespace-nowrap">More</span>
        </button>
      </nav>

      {/* Mobile Guardian Drawer for All Sections + Family Code + Sign Out */}
      {mobileMenuOpen && (
        <div
          className="md:hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-end"
          onClick={() => setMobileMenuOpen(false)}
        >
          <div
            className="w-full bg-white rounded-t-3xl border-t border-border p-5 pb-7 space-y-4 shadow-2xl animate-in slide-in-from-bottom-4"
            onClick={e => e.stopPropagation()}
          >
            <div className="flex items-center justify-between pb-2 border-b border-border">
              <div>
                <div className="text-sm font-bold text-foreground">{guardianAccount.name}</div>
                <div className="text-[11px] text-muted-foreground flex items-center gap-1.5 mt-0.5">
                  <span>Family Code:</span>
                  <span className="font-mono font-bold text-primary bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-100">
                    {guardianAccount.familyCode}
                  </span>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setMobileMenuOpen(false)}
                className="p-2 rounded-full hover:bg-muted text-muted-foreground"
                aria-label="Close menu"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="grid grid-cols-2 gap-2">
              {navItems.map(item => {
                const Icon = item.icon;
                const isActive = guardianTab === item.id;
                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => {
                      setGuardianTab(item.id);
                      setMobileMenuOpen(false);
                    }}
                    className={`p-3 rounded-2xl border text-left flex items-center justify-between gap-1.5 text-[11px] leading-tight font-bold ${
                      isActive ? "bg-accent border-primary/30 text-primary" : "bg-muted/20 border-border text-foreground"
                    }`}
                  >
                    <span className="flex items-center gap-2 min-w-0">
                      <Icon className="w-4 h-4 shrink-0 text-primary" />
                      <span>{item.label}</span>
                    </span>
                    {item.badge !== undefined && item.badge > 0 && (
                      <span className="px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-[10px] shrink-0">
                        {item.badge}
                      </span>
                    )}
                  </button>
                );
              })}
            </div>

            <button
              type="button"
              onClick={() => {
                setMobileMenuOpen(false);
                logout();
                toast.info("Signed out of Guardian Portal.");
              }}
              className="w-full py-2.5 rounded-xl border border-rose-200 bg-rose-50/40 text-rose-600 text-xs font-bold flex items-center justify-center gap-2"
            >
              <LogOut className="w-4 h-4" />
              <span>Sign Out of Portal</span>
            </button>
          </div>
        </div>
      )}

      {/* Register Child Modal */}
      <RegisterChildModal
        isOpen={isRegisterChildOpen}
        onClose={() => setIsRegisterChildOpen(false)}
      />

      {/* Guardian Notifications Dialog */}
      <NotificationsDialog
        isOpen={notificationsOpen}
        onClose={() => setNotificationsOpen(false)}
      />
    </div>
  );
}

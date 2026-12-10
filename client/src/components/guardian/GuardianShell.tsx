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
  ArrowLeftRight,
  LogOut,
  KeyRound,
  UserPlus,
  Bell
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

  const openEventsCount = safetyEvents.filter(e => e.status === "open").length;

  const navItems: { id: GuardianTab; label: string; icon: any; badge?: number }[] = [
    { id: "overview", label: "Overview", icon: LayoutDashboard },
    { id: "activity", label: "Activity", icon: Activity },
    { id: "connections", label: "Connections", icon: Users },
    { id: "safety_events", label: "Safety Events", icon: ShieldAlert, badge: openEventsCount },
    { id: "screen_time", label: "Screen Time", icon: Clock },
    { id: "emergency_contacts", label: "Emergency Contacts", icon: Phone },
    { id: "settings", label: "Settings", icon: Settings }
  ];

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
      case "settings":
        return <GuardianSettings />;
      default:
        return <GuardianOverview onNavigateTab={setGuardianTab} />;
    }
  };

  return (
    <div className="min-h-screen bg-[#FAFAFA] text-[#111111] flex flex-col antialiased">
      {/* Guardian Header */}
      <header className="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-[#EAEAEA] h-16 flex items-center justify-between px-4 sm:px-8">
        <div className="flex items-center gap-3">
          <div className="flex items-center gap-2.5">
            <div className="w-9 h-9 rounded-xl gradient-brand text-white flex items-center justify-center shadow-xs">
              <Sparkles className="w-5 h-5 fill-white/20" />
            </div>
            <div>
              <span className="font-extrabold text-lg tracking-tight text-[#111111]">
                Safe<span className="text-primary font-black">Sphere</span>
              </span>
              <span className="ml-2 text-[10px] font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-primary border border-indigo-100">
                Guardian Portal
              </span>
            </div>
          </div>

          {/* Guardian Active Status Badge (Strict Guardian Isolation - No Child Page Access) */}
          <div className="hidden sm:flex items-center gap-2 ml-4 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold shadow-2xs">
            <span className="w-2 h-2 rounded-full bg-emerald-600" />
            <span>Guardian Portal</span>
            <span className="text-muted-foreground font-normal">· Private Access Control Active</span>
          </div>
        </div>

        {/* Guardian Profile Indicator & Family Code */}
        <div className="flex items-center gap-3">
          {/* Family Code Pill */}
          <div className="hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-100 text-primary text-xs font-bold">
            <KeyRound className="w-3.5 h-3.5" />
            <span>Family Code:</span>
            <span className="font-mono bg-white px-1.5 py-0.5 rounded text-[11px] border border-indigo-200">
              {guardianAccount.familyCode}
            </span>
          </div>

          {/* Register Child Action Button */}
          <Button
            size="sm"
            onClick={() => setIsRegisterChildOpen(true)}
            className="h-8 px-3 rounded-xl bg-primary text-white hover:bg-primary/95 text-xs font-bold flex items-center gap-1.5 shadow-2xs"
          >
            <UserPlus className="w-3.5 h-3.5" />
            <span>Register Child</span>
          </Button>

          <div className="hidden md:flex items-center gap-1.5 text-xs text-muted-foreground bg-muted/40 px-3 py-1.5 rounded-xl border border-border">
            <Lock className="w-3.5 h-3.5 text-emerald-600" />
            <span>Privacy-First Access Control</span>
          </div>

          <button
            type="button"
            onClick={() => setNotificationsOpen(true)}
            className="relative p-2 rounded-full hover:bg-muted text-muted-foreground hover:text-foreground transition-colors"
            title="Notifications"
          >
            <Bell className="w-4 h-4" />
            {unreadNotificationsCount > 0 && (
              <span className="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 rounded-full bg-primary text-white text-[10px] font-bold flex items-center justify-center">
                {unreadNotificationsCount > 99 ? "99+" : unreadNotificationsCount}
              </span>
            )}
          </button>

          <div className="flex items-center gap-2 pl-2 border-l border-border/80">
            <Avatar className="w-9 h-9 border border-border">
              <AvatarFallback className="bg-emerald-600 text-white font-bold text-xs">
                {guardianAccount.name.split(" ").map(n => n[0]).join("") || "G"}
              </AvatarFallback>
            </Avatar>
            <div className="hidden sm:block text-left leading-tight">
              <div className="text-xs font-bold text-foreground">{guardianAccount.name}</div>
              <div className="text-[10px] text-muted-foreground">Guardian Portal</div>
            </div>

            {/* Sign Out Button */}
            <button
              onClick={() => {
                logout();
                toast.info("Signed out of Guardian Portal.");
              }}
              className="p-2 rounded-full hover:bg-muted text-muted-foreground hover:text-foreground transition-colors ml-1"
              title="Sign Out / Switch User"
            >
              <LogOut className="w-4 h-4" />
            </button>
          </div>
        </div>
      </header>

      {/* Main Container with Sidebar */}
      <div className="flex-1 flex max-w-7xl w-full mx-auto">
        {/* Desktop Sidebar Rail */}
        <aside className="hidden md:flex flex-col w-64 p-4 border-r border-[#EAEAEA] bg-white sticky top-16 h-[calc(100vh-4rem)] justify-between">
          <div className="space-y-6">
            <div className="px-3 pt-1">
              <div className="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">
                Family Safety Brief
              </div>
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
                    <div className="flex items-center gap-3">
                      <Icon className={`w-4 h-4 ${isActive ? "text-primary" : "text-muted-foreground"}`} />
                      <span>{item.label}</span>
                    </div>
                    {item.badge !== undefined && item.badge > 0 && (
                      <span className="px-2 py-0.5 rounded-full bg-amber-500 text-white text-[10px] font-bold">
                        {item.badge}
                      </span>
                    )}
                  </button>
                );
              })}
            </nav>
          </div>

          {/* Privacy Footnote & Sign Out */}
          <div className="space-y-2">
            <div className="p-3 bg-muted/30 border border-border/80 rounded-xl space-y-1">
              <div className="flex items-center gap-1.5 text-xs font-bold text-foreground">
                <Lock className="w-3.5 h-3.5 text-primary" />
                Privacy-First Design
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
              <LogOut className="w-4 h-4 text-rose-600" />
              <span>Sign Out of Portal</span>
            </button>
          </div>
        </aside>

        {/* Content Bay */}
        <main className="flex-1 min-w-0 p-4 sm:p-8 pb-20 md:pb-8">
          {renderActiveView()}
        </main>
      </div>

      {/* Mobile Guardian Bottom Bar */}
      <nav className="md:hidden fixed bottom-0 left-0 right-0 z-40 bg-white/95 backdrop-blur-md border-t border-[#EAEAEA] h-16 flex items-center justify-around px-2 shadow-lg">
        {navItems.slice(0, 5).map(item => {
          const Icon = item.icon;
          const isActive = guardianTab === item.id;
          return (
            <button
              key={item.id}
              onClick={() => setGuardianTab(item.id)}
              className={`flex flex-col items-center justify-center w-14 h-full gap-1 transition-colors ${
                isActive ? "text-primary font-bold" : "text-muted-foreground"
              }`}
            >
              <Icon className="w-5 h-5" />
              <span className="text-[10px] truncate max-w-[50px]">{item.label}</span>
            </button>
          );
        })}
      </nav>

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

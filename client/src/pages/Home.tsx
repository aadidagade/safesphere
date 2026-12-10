import { useEffect } from "react";
import { useLocation } from "wouter";
import { ShieldAlert } from "lucide-react";
import { toast } from "sonner";
import { AppShell } from "@/components/layout/AppShell";
import { ChildHomeFeed } from "@/components/social/ChildHomeFeed";
import { FriendsView } from "@/components/social/FriendsView";
import { MessagesView } from "@/components/social/MessagesView";
import { FilesView } from "@/components/social/FilesView";
import { ProfileView } from "@/components/social/ProfileView";
import { GuardianShell } from "@/components/guardian/GuardianShell";
import { EmergencyView } from "@/components/guardian/EmergencyView";
import { AuthPage } from "@/components/auth/AuthPage";
import { Button } from "@/components/ui/button";
import { useSocialState } from "@/contexts/SocialStateContext";

export default function Home() {
  const {
    role,
    activeTab,
    setActiveTab,
    setActiveChatId,
    isAuthenticated,
    isSessionChecking,
    loggedInRole,
    openCreatePost,
    unauthorizedNotice,
    setUnauthorizedNotice
  } = useSocialState();
  const [location, setLocation] = useLocation();

  useEffect(() => {
    if (!isAuthenticated) {
      return;
    }

    if (loggedInRole === "guardian") {
      if (["/friends", "/messages", "/files", "/profile"].includes(location)) {
        const msg = "Access Restricted: Guardian accounts cannot navigate to child social routes.";
        setUnauthorizedNotice(msg);
        toast.error(msg);
        setLocation("/guardian");
      }
      return;
    }

    if (loggedInRole === "child") {
      if (location === "/guardian") {
        const msg = "Access Restricted: Child accounts cannot access the Guardian Portal.";
        setUnauthorizedNotice(msg);
        toast.error(msg);
        setLocation("/");
        setActiveTab("home");
        return;
      }
      if (location === "/friends") setActiveTab("friends");
      else if (location === "/messages") setActiveTab("messages");
      else if (location === "/files") setActiveTab("files");
      else if (location === "/profile") setActiveTab("profile");
    }
  }, [isAuthenticated, loggedInRole, location, setActiveTab, setLocation, setUnauthorizedNotice]);

  if (isSessionChecking) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#FAFAFA]">
        <div className="text-center space-y-2">
          <div className="w-8 h-8 border-2 border-primary border-t-transparent rounded-full animate-spin mx-auto" />
          <p className="text-xs font-medium text-muted-foreground">Verifying SafeSphere session...</p>
        </div>
      </div>
    );
  }

  if (!isAuthenticated) {
    return <AuthPage />;
  }

  const unauthorizedBanner = unauthorizedNotice ? (
    <div className="max-w-7xl mx-auto px-4 sm:px-8 pt-4">
      <div className="p-3 rounded-2xl border border-amber-300 bg-amber-50 text-amber-950 flex items-center justify-between gap-3 text-xs">
        <div className="flex items-center gap-2 font-semibold">
          <ShieldAlert className="w-4 h-4 text-amber-600 shrink-0" />
          <span>{unauthorizedNotice}</span>
        </div>
        <Button variant="ghost" size="sm" onClick={() => setUnauthorizedNotice(null)} className="h-7 px-2 text-xs">
          Dismiss
        </Button>
      </div>
    </div>
  ) : null;

  // Strict Role-Based Access Control: Guardian can NEVER access child views
  if (loggedInRole === "guardian") {
    return (
      <>
        {unauthorizedBanner}
        <GuardianShell />
      </>
    );
  }

  const handleOpenChat = (chatId: string) => {
    setActiveChatId(chatId);
    setActiveTab("messages");
  };

  // Student accounts can view emergency SOS or their normal social space
  if (role === "emergency") {
    return (
      <AppShell>
        {unauthorizedBanner}
        <EmergencyView />
      </AppShell>
    );
  }

  const renderContent = () => {
    switch (activeTab) {
      case "home":
        return (
          <ChildHomeFeed
            onOpenCreatePost={openCreatePost}
            onNavigateToChats={chatId => {
              if (chatId) setActiveChatId(chatId);
              setActiveTab("messages");
            }}
            onNavigateToFiles={() => setActiveTab("files")}
            onNavigateToProfile={() => setActiveTab("profile")}
          />
        );
      case "friends":
        return <FriendsView onOpenChat={handleOpenChat} />;
      case "messages":
        return <MessagesView onBackToFeed={() => setActiveTab("home")} />;
      case "files":
        return <FilesView />;
      case "profile":
        return <ProfileView onOpenChatWithUser={handleOpenChat} />;
      default:
        return (
          <ChildHomeFeed
            onOpenCreatePost={openCreatePost}
            onNavigateToChats={() => setActiveTab("messages")}
            onNavigateToFiles={() => setActiveTab("files")}
            onNavigateToProfile={() => setActiveTab("profile")}
          />
        );
    }
  };

  return (
    <AppShell>
      {unauthorizedBanner}
      {renderContent()}
    </AppShell>
  );
}

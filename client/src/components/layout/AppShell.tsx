import { useState } from "react";
import { toast } from "sonner";
import {
  Home,
  Compass,
  MessageSquare,
  User,
  PlusCircle,
  Bell,
  Search,
  FolderOpen,
  Settings,
  ShieldCheck,
  Sparkles,
  Users,
  LogOut
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { useSocialState } from "@/contexts/SocialStateContext";
import { NotificationsDialog } from "../social/NotificationsDialog";
import { CreatePostModal } from "../social/CreatePostModal";

interface AppShellProps {
  children: React.ReactNode;
}

export function AppShell({ children }: AppShellProps) {
  const {
    role,
    setRole,
    activeTab,
    setActiveTab,
    currentUser,
    unreadNotificationsCount,
    chats,
    createPost,
    isCreatePostOpen,
    openCreatePost,
    closeCreatePost,
    logout
  } = useSocialState();

  const [notificationsOpen, setNotificationsOpen] = useState(false);

  const unreadMessagesCount = chats.reduce((acc, c) => acc + c.unreadCount, 0);

  const navItems = [
    { id: "home", label: "Home", icon: Home },
    { id: "friends", label: "Discover & Friends", icon: Compass },
    { id: "messages", label: "Messages", icon: MessageSquare, badge: unreadMessagesCount },
    { id: "files", label: "Creations & Files", icon: FolderOpen },
    { id: "profile", label: "Profile", icon: User }
  ];

  return (
    <div className="min-h-screen bg-[#FAFAFA] text-[#111111] flex flex-col antialiased">
      {/* Top Header Bar */}
      <header className="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-[#EAEAEA] h-16 flex items-center justify-between px-4 sm:px-8">
        <div className="flex items-center gap-3">
          {/* Brand Logo */}
          <button
            onClick={() => setActiveTab("home")}
            className="flex items-center gap-2.5 focus:outline-hidden"
          >
            <div className="w-9 h-9 rounded-xl gradient-brand text-white flex items-center justify-center shadow-xs">
              <Sparkles className="w-5 h-5 fill-white/20" />
            </div>
            <span className="font-extrabold text-lg tracking-tight text-[#111111]">
              Safe<span className="text-primary font-black">Sphere</span>
            </span>
          </button>

          {/* Verified Child Account Status Pill */}
          <div className="hidden sm:flex items-center gap-2 ml-4 px-3 py-1 rounded-full bg-indigo-50 border border-indigo-100 text-[11px] font-bold text-primary shadow-2xs">
            <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
            <span>Child Account</span>
            <span className="text-muted-foreground font-normal">
              · SafeSphere Circle{currentUser.grade ? ` (${currentUser.grade})` : ""}
            </span>
          </div>
        </div>

        {/* Header Right Actions */}
        <div className="flex items-center gap-2 sm:gap-4">
          {/* Notifications Button */}
          <button
            onClick={() => setNotificationsOpen(true)}
            className="relative p-2 rounded-full hover:bg-muted text-foreground transition-colors"
            title="Notifications"
            aria-label="Notifications"
          >
            <Bell className="w-5 h-5" />
            {unreadNotificationsCount > 0 && (
              <span className="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-rose-500 animate-pulse" />
            )}
          </button>

          {/* User Profile Avatar Pill */}
          <button
            onClick={() => setActiveTab("profile")}
            className="flex items-center gap-2 pl-1 pr-2.5 py-1 rounded-full hover:bg-muted transition-colors border border-transparent hover:border-border"
          >
            <Avatar className="w-8 h-8 border border-border">
              <AvatarFallback className={`${currentUser.avatarColor} text-white font-bold text-xs`}>
                {currentUser.initials}
              </AvatarFallback>
            </Avatar>
            <span className="text-xs font-bold text-foreground hidden sm:inline">
              {currentUser.name.split(" ")[0]}
            </span>
          </button>

          {/* Sign Out Button */}
          <button
            onClick={() => {
              logout();
              toast.info("Signed out of SafeSphere.");
            }}
            className="p-2 rounded-full hover:bg-muted text-muted-foreground hover:text-foreground transition-colors"
            title="Sign Out / Switch Account"
          >
            <LogOut className="w-4 h-4" />
          </button>
        </div>
      </header>

      {/* Main Body with Desktop Sidebar Rail */}
      <div className="flex-1 flex max-w-7xl w-full mx-auto">
        {/* Desktop Sidebar Rail */}
        <aside className="hidden md:flex flex-col w-64 p-4 border-r border-[#EAEAEA] bg-white sticky top-16 h-[calc(100vh-4rem)] justify-between">
          <div className="space-y-6">
            {/* Nav Links */}
            <nav className="space-y-1">
              {navItems.map(item => {
                const Icon = item.icon;
                const isActive = activeTab === item.id && role === "child";
                return (
                  <button
                    key={item.id}
                    onClick={() => {
                      setRole("child");
                      setActiveTab(item.id);
                    }}
                    className={`w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-semibold transition-all ${
                      isActive
                        ? "bg-accent/70 text-accent-foreground font-bold"
                        : "text-muted-foreground hover:text-foreground hover:bg-muted/60"
                    }`}
                  >
                    <div className="flex items-center gap-3">
                      <Icon className={`w-5 h-5 ${isActive ? "text-primary" : "text-muted-foreground"}`} />
                      <span>{item.label}</span>
                    </div>
                    {item.badge !== undefined && item.badge > 0 && (
                      <span className="px-2 py-0.5 rounded-full bg-primary text-white text-[11px] font-bold">
                        {item.badge}
                      </span>
                    )}
                  </button>
                );
              })}

              <button
                onClick={() => setNotificationsOpen(true)}
                className="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-semibold text-muted-foreground hover:text-foreground hover:bg-muted/60 transition-all"
              >
                <div className="flex items-center gap-3">
                  <Bell className="w-5 h-5 text-muted-foreground" />
                  <span>Notifications</span>
                </div>
                {unreadNotificationsCount > 0 && (
                  <span className="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[11px] font-bold">
                    {unreadNotificationsCount}
                  </span>
                )}
              </button>
            </nav>

            {/* Create Post Button */}
            <Button
              onClick={openCreatePost}
              className="w-full rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-sm h-11 shadow-xs flex items-center justify-center gap-2"
              title="Create post or share with friends"
            >
              <PlusCircle className="w-4 h-4" />
              Create Post
            </Button>
          </div>

          {/* Bottom Settings & Status */}
          <div className="pt-4 border-t border-border space-y-3">
            {/* Subtle Protected Account status */}
            <div className="flex items-center gap-2 p-2.5 rounded-xl bg-muted/40 border border-border/80">
              <ShieldCheck className="w-4 h-4 text-emerald-600 shrink-0" />
              <div className="min-w-0">
                <div className="text-xs font-bold text-foreground">Protected Circle</div>
                <div className="text-[10px] text-muted-foreground truncate">Safe family & friends circle</div>
              </div>
            </div>

            {/* Settings link */}
            <button
              onClick={() => toast.info("Privacy & Security controls are active. Verified and protected.")}
              className="w-full flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-semibold text-muted-foreground hover:text-foreground hover:bg-muted/60"
            >
              <Settings className="w-4 h-4 text-muted-foreground" />
              <span>Settings & Privacy</span>
            </button>

            {/* Sign Out link */}
            <button
              onClick={() => {
                logout();
                toast.info("Signed out of SafeSphere.");
              }}
              className="w-full flex items-center gap-3 px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition-colors"
            >
              <LogOut className="w-4 h-4 text-rose-600" />
              <span>Sign Out</span>
            </button>
          </div>
        </aside>

        {/* Stage Content */}
        <main className="flex-1 min-w-0 pb-20 md:pb-6">
          {children}
        </main>
      </div>

      {/* Mobile Bottom Navigation Bar (Home, Discover, Create, Messages, Profile) */}
      <nav className="md:hidden fixed bottom-0 left-0 right-0 z-40 bg-white/95 backdrop-blur-md border-t border-[#EAEAEA] h-16 flex items-center justify-around px-2 shadow-lg">
        <button
          onClick={() => {
            setRole("child");
            setActiveTab("home");
          }}
          className={`flex flex-col items-center justify-center w-14 h-full gap-1 transition-colors ${
            activeTab === "home" && role === "child" ? "text-primary font-bold" : "text-muted-foreground"
          }`}
        >
          <Home className="w-5 h-5" />
          <span className="text-[10px]">Home</span>
        </button>

        <button
          onClick={() => {
            setRole("child");
            setActiveTab("friends");
          }}
          className={`flex flex-col items-center justify-center w-14 h-full gap-1 transition-colors ${
            activeTab === "friends" && role === "child" ? "text-primary font-bold" : "text-muted-foreground"
          }`}
        >
          <Compass className="w-5 h-5" />
          <span className="text-[10px]">Discover</span>
        </button>

        {/* Center Create Button */}
        <button
          onClick={openCreatePost}
          className="flex items-center justify-center w-11 h-11 rounded-full gradient-brand text-white shadow-md transform -translate-y-2 active:scale-95 transition-transform"
          title="Create post or share homework"
        >
          <PlusCircle className="w-6 h-6" />
        </button>

        <button
          onClick={() => {
            setRole("child");
            setActiveTab("messages");
          }}
          className={`relative flex flex-col items-center justify-center w-14 h-full gap-1 transition-colors ${
            activeTab === "messages" && role === "child" ? "text-primary font-bold" : "text-muted-foreground"
          }`}
        >
          <MessageSquare className="w-5 h-5" />
          <span className="text-[10px]">Messages</span>
          {unreadMessagesCount > 0 && (
            <span className="absolute top-2 right-3 w-2 h-2 rounded-full bg-primary" />
          )}
        </button>

        <button
          onClick={() => {
            setRole("child");
            setActiveTab("profile");
          }}
          className={`flex flex-col items-center justify-center w-14 h-full gap-1 transition-colors ${
            activeTab === "profile" && role === "child" ? "text-primary font-bold" : "text-muted-foreground"
          }`}
        >
          <User className="w-5 h-5" />
          <span className="text-[10px]">Profile</span>
        </button>
      </nav>

      {/* Notifications Sheet / Dialog */}
      <NotificationsDialog
        isOpen={notificationsOpen}
        onClose={() => setNotificationsOpen(false)}
      />

      {/* Create Post Modal */}
      <CreatePostModal
        isOpen={isCreatePostOpen}
        onClose={closeCreatePost}
        onSubmitPost={(content, attachment, asClassmate) => {
          createPost(content, attachment, asClassmate);
        }}
      />
    </div>
  );
}

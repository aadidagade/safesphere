import { useEffect, useState } from "react";
import {
  Bell,
  Heart,
  MessageSquare,
  UserPlus,
  FileText,
  ShieldCheck,
  CheckCheck,
  Check,
  Archive,
  Trash2
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, SocialNotification } from "@/contexts/SocialStateContext";

interface NotificationsDialogProps {
  isOpen: boolean;
  onClose: () => void;
}

export function NotificationsDialog({ isOpen, onClose }: NotificationsDialogProps) {
  const {
    role,
    setGuardianTab,
    notifications,
    unreadNotificationsCount,
    loadNotifications,
    markNotificationsRead,
    archiveNotification,
    deleteNotification,
    sectionStatus,
    retrySection
  } = useSocialState();
  const [filter, setFilter] = useState<"all" | "social" | "safety" | "archived">("all");
  const [isMarking, setIsMarking] = useState(false);

  useEffect(() => {
    if (!isOpen) return;
    if (filter === "archived") {
      void loadNotifications("archived");
    } else {
      void loadNotifications("active");
    }
  }, [isOpen, filter, loadNotifications]);

  const handleMarkAllRead = async () => {
    setIsMarking(true);
    try {
      await markNotificationsRead();
    } finally {
      setIsMarking(false);
    }
  };

  const getIcon = (type: SocialNotification["type"]) => {
    switch (type) {
      case "like":
        return <Heart className="w-4 h-4 text-rose-500 fill-rose-500" />;
      case "message":
        return <MessageSquare className="w-4 h-4 text-indigo-500" />;
      case "request":
        return <UserPlus className="w-4 h-4 text-emerald-500" />;
      case "file":
        return <FileText className="w-4 h-4 text-amber-500" />;
      case "safety":
        return <ShieldCheck className="w-4 h-4 text-teal-600" />;
      default:
        return <Bell className="w-4 h-4 text-muted-foreground" />;
    }
  };

  const filteredNotifications = notifications.filter(n => {
    if (filter === "archived") return Boolean(n.archived);
    if (n.archived) return false;
    if (filter === "social") return n.type === "like" || n.type === "message" || n.type === "request" || n.type === "file";
    if (filter === "safety") return n.type === "safety";
    return true;
  });

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent className="sm:max-w-md p-6 rounded-2xl bg-white border-border shadow-xl">
        <DialogHeader className="pb-3 border-b border-border pr-8 text-left">
          <DialogTitle className="text-lg font-bold text-foreground flex items-center gap-2 flex-wrap">
            <Bell className="w-5 h-5 text-primary shrink-0" />
            <span>Notifications</span>
            {unreadNotificationsCount > 0 && (
              <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-primary/10 text-primary">
                {unreadNotificationsCount} unread
              </span>
            )}
          </DialogTitle>
        </DialogHeader>

        <AsyncStatusBanner
          loading={sectionStatus.notifications.loading}
          error={sectionStatus.notifications.error}
          loadingLabel="Loading notifications..."
          onRetry={() => {
            void retrySection("notifications");
          }}
        />

        {/* Filter Pills & Mark All Read */}
        <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
          <div className="flex flex-wrap gap-1.5">
            {(
              [
                { id: "all", label: "All" },
                { id: "social", label: "Social" },
                { id: "safety", label: "Safety & Alerts" },
                { id: "archived", label: "Archived" }
              ] as const
            ).map(pill => (
              <button
                key={pill.id}
                onClick={() => setFilter(pill.id)}
                className={`px-3 py-1 rounded-full text-xs font-semibold transition-colors ${
                  filter === pill.id ? "bg-primary text-white" : "bg-muted text-muted-foreground hover:bg-muted/80"
                }`}
              >
                {pill.label}
              </button>
            ))}
          </div>

          {filter !== "archived" && (
            <Button
              variant="ghost"
              size="sm"
              disabled={isMarking || unreadNotificationsCount === 0}
              onClick={() => void handleMarkAllRead()}
              className="text-xs text-primary hover:text-primary/90 hover:bg-accent flex items-center gap-1 font-semibold h-7 px-2 shrink-0"
            >
              <CheckCheck className="w-3.5 h-3.5" />
              {isMarking ? "Updating..." : "Mark all read"}
            </Button>
          )}
        </div>

        {/* Notification List */}
        <div className="space-y-2 mt-3 max-h-80 overflow-y-auto pr-1">
          {filteredNotifications.length === 0 ? (
            <div className="text-center py-8 text-sm text-muted-foreground">
              {filter === "archived" ? "No archived notifications." : "No notifications in this category."}
            </div>
          ) : (
            filteredNotifications.map(item => {
              const isGuardianSafetyAlert = role === "guardian" && item.type === "safety";
              const handleOpenAlert = () => {
                if (!item.read && !item.archived) {
                  void markNotificationsRead(item.id);
                }
                if (isGuardianSafetyAlert) {
                  setGuardianTab("safety_events");
                  onClose();
                }
              };

              return (
              <div
                key={item.id}
                className={`p-3 rounded-xl border flex items-start gap-3 transition-colors ${
                  item.read ? "border-border bg-white" : "border-indigo-100 bg-indigo-50/40"
                }`}
              >
                <div className="w-8 h-8 rounded-full bg-white border border-border flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                  {getIcon(item.type)}
                </div>
                <div
                  onClick={isGuardianSafetyAlert ? handleOpenAlert : undefined}
                  className={`flex-1 min-w-0 ${isGuardianSafetyAlert ? "cursor-pointer group" : ""}`}
                >
                  <div className="flex flex-wrap items-center gap-1.5">
                    <span className={`text-sm ${item.read ? "text-foreground font-normal" : "text-foreground font-semibold"} ${isGuardianSafetyAlert ? "group-hover:text-primary transition-colors" : ""}`}>
                      {item.title}
                    </span>
                    {item.type === "safety" && (
                      <span className="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                        Safety Alert
                      </span>
                    )}
                  </div>
                  {item.body && (
                    <div className="text-xs text-muted-foreground mt-0.5 line-clamp-2">{item.body}</div>
                  )}
                  <div className="text-[11px] text-muted-foreground mt-1 flex items-center gap-2">
                    <span>{item.time}</span>
                    {isGuardianSafetyAlert && (
                      <span className="text-primary font-semibold group-hover:underline">Open Safety Queue →</span>
                    )}
                  </div>
                </div>
                <div className="flex items-center gap-1 shrink-0">
                  {!item.read && !item.archived && (
                    <button
                      type="button"
                      onClick={() => void markNotificationsRead(item.id)}
                      className="p-1 rounded-md text-primary hover:bg-primary/10 transition-colors"
                      title="Mark as read"
                    >
                      <Check className="w-3.5 h-3.5" />
                    </button>
                  )}
                  {!item.archived && (
                    <button
                      type="button"
                      onClick={() => void archiveNotification(item.id)}
                      className="p-1 rounded-md text-muted-foreground hover:text-foreground hover:bg-muted transition-colors"
                      title="Archive notification"
                    >
                      <Archive className="w-3.5 h-3.5" />
                    </button>
                  )}
                  <button
                    type="button"
                    onClick={() => void deleteNotification(item.id)}
                    className="p-1 rounded-md text-muted-foreground hover:text-rose-600 hover:bg-rose-50 transition-colors"
                    title="Delete notification"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
              );
            })
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

import { useState, useEffect } from "react";
import {
  Users,
  Search,
  Check,
  X,
  MessageSquare,
  ShieldCheck,
  MoreVertical,
  Flag,
  Ban,
  UserPlus,
  Compass,
  Clock,
  Send,
  UserCheck,
  UserMinus,
  ShieldAlert,
  XCircle
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger
} from "@/components/ui/dropdown-menu";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter
} from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState } from "@/contexts/SocialStateContext";
import { ReportUserModal } from "./ReportUserModal";
import { fetchClassmatesWithPhp } from "@/services/api";

// Ensure Tailwind v4 generates CSS for all DB-stored avatar_color classes
const AVATAR_COLOR_SAFELIST = [
  "bg-indigo-600",
  "bg-blue-600",
  "bg-purple-600",
  "bg-teal-600",
  "bg-emerald-600",
  "bg-violet-600",
  "bg-fuchsia-600",
  "bg-rose-600",
  "bg-amber-600",
  "bg-cyan-600",
];
void AVATAR_COLOR_SAFELIST;

interface FriendsViewProps {
  onOpenChat: (chatId: string) => void;
}

interface ClassmateItem {
  id: string;
  name: string;
  username: string;
  initials: string;
  avatarColor: string;
  school: string;
  grade?: string;
  verified?: boolean;
  status?: string;
  mutual?: number;
}

export function FriendsView({ onOpenChat }: FriendsViewProps) {
  const {
    currentUser,
    friends,
    friendRequests,
    awaitingGuardianRequests,
    outgoingRequests,
    declinedRequests,
    sentRequestIds,
    blockedUsers,
    reports,
    sendFriendRequest,
    acceptFriendRequest,
    declineFriendRequest,
    cancelOutgoingRequest,
    removeFriend,
    startChatWithUser,
    blockUser,
    unblockUser,
    reportUser,
    sectionStatus,
    retrySection
  } = useSocialState();

  const [searchQuery, setSearchQuery] = useState("");
  const [activeTab, setActiveTab] = useState<"friends" | "requests" | "discover" | "safety">("friends");

  // Classmates directory from backend
  const [classmates, setClassmates] = useState<ClassmateItem[]>([]);
  const [isLoadingClassmates, setIsLoadingClassmates] = useState(false);
  const [classmatesError, setClassmatesError] = useState<string | null>(null);

  // Send request note modal
  const [noteModalOpen, setNoteModalOpen] = useState(false);
  const [targetClassmate, setTargetClassmate] = useState<ClassmateItem | null>(null);
  const [requestNote, setRequestNote] = useState("");
  const [isSendingRequest, setIsSendingRequest] = useState(false);

  // Report Modal
  const [reportModalOpen, setReportModalOpen] = useState(false);
  const [reportingTarget, setReportingTarget] = useState<{ id: string; name: string }>({ id: "", name: "" });

  useEffect(() => {
    const fetchClassmates = async () => {
      setIsLoadingClassmates(true);
      setClassmatesError(null);
      try {
        const data = await fetchClassmatesWithPhp();
        if (Array.isArray(data.classmates)) {
          setClassmates(data.classmates);
        }
      } catch (err: any) {
        setClassmates([]);
        setClassmatesError(err?.message || "Failed to load classmates directory.");
      } finally {
        setIsLoadingClassmates(false);
      }
    };

    void fetchClassmates();
  }, [currentUser?.id]);

  const filteredFriends = friends.filter(
    f =>
      f.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
      f.username.toLowerCase().includes(searchQuery.toLowerCase())
  );

  const filteredClassmates = classmates.filter(
    c =>
      c.username !== currentUser.username &&
      (c.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
        c.username.toLowerCase().includes(searchQuery.toLowerCase()) ||
        (c.grade && c.grade.toLowerCase().includes(searchQuery.toLowerCase())))
  );

  const totalOpenRequestBadge = friendRequests.length + awaitingGuardianRequests.length;
  const hasAnyRequestItems =
    friendRequests.length > 0 ||
    awaitingGuardianRequests.length > 0 ||
    outgoingRequests.length > 0 ||
    declinedRequests.length > 0;

  const handleOpenSendNoteModal = (cm: ClassmateItem) => {
    setTargetClassmate(cm);
    setRequestNote(`Hi ${cm.name.split(" ")[0]}! Let's connect on SafeSphere!`);
    setNoteModalOpen(true);
  };

  const handleConfirmSendRequest = async () => {
    if (!targetClassmate || isSendingRequest) return;
    setIsSendingRequest(true);
    try {
      const ok = await sendFriendRequest(targetClassmate, requestNote.trim());
      if (ok) {
        setNoteModalOpen(false);
        setTargetClassmate(null);
      }
    } finally {
      setIsSendingRequest(false);
    }
  };

  const handleOpenReport = (userId: string, userName: string) => {
    setReportingTarget({ id: userId, name: userName });
    setReportModalOpen(true);
  };

  const isFriend = (username: string) => friends.some(f => f.username === username);
  const findOutgoingFor = (id: string, username: string) =>
    outgoingRequests.find(
      o => o.receiverId === id || o.receiverUsername === username || o.username === username
    );
  const findIncomingFor = (id: string, username: string) =>
    friendRequests.find(r => r.senderId === id || r.username === username);
  const isPending = (id: string, username: string) =>
    sentRequestIds.includes(id) || sentRequestIds.includes(username) || Boolean(findOutgoingFor(id, username));

  return (
    <div className="w-full max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.friends.loading}
        error={sectionStatus.friends.error}
        loadingLabel="Loading friends & requests..."
        onRetry={() => {
          void retrySection("friends");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-foreground">Friends & Circle</h1>
          <p className="text-sm text-muted-foreground mt-0.5">
            Connect with verified friends, manage requests, and chat safely.
          </p>
        </div>

        {/* Search */}
        <div className="relative w-full sm:w-72">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Search friends and circle..."
            value={searchQuery}
            onChange={e => setSearchQuery(e.target.value)}
            className="pl-9 h-10 rounded-full border-border bg-white text-sm"
          />
        </div>
      </div>

      {/* Tabs */}
      <div className="grid grid-cols-2 sm:flex sm:flex-wrap gap-2 sm:gap-0 sm:border-b sm:border-border">
        <button
          onClick={() => setActiveTab("friends")}
          className={`px-3 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "friends"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Users className="w-4 h-4 shrink-0" />
          <span>Friends ({friends.length})</span>
        </button>

        <button
          onClick={() => setActiveTab("requests")}
          className={`px-3 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "requests"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <UserPlus className="w-4 h-4 shrink-0" />
          <span>Requests</span>
          {totalOpenRequestBadge > 0 && (
            <span className="w-5 h-5 rounded-full bg-primary text-white text-[10px] flex items-center justify-center font-bold">
              {totalOpenRequestBadge}
            </span>
          )}
        </button>

        <button
          onClick={() => setActiveTab("discover")}
          className={`px-3 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "discover"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Compass className="w-4 h-4 shrink-0" />
          <span>Discover</span>
        </button>

        <button
          onClick={() => setActiveTab("safety")}
          className={`px-3 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "safety"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Ban className="w-4 h-4 shrink-0" />
          <span>Blocked & Reports ({blockedUsers.length + reports.length})</span>
        </button>
      </div>

      {/* 1. All Friends Section */}
      {activeTab === "friends" && (
        filteredFriends.length === 0 ? (
          <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-3 shadow-2xs">
            <Users className="w-12 h-12 text-muted-foreground/30 mx-auto" />
            <h3 className="font-bold text-base text-foreground">No friends added yet</h3>
            <p className="text-xs text-muted-foreground max-w-sm mx-auto">
              {searchQuery
                ? "No classmates match your search."
                : "You haven't connected with classmates yet. Explore the directory to send friend requests!"}
            </p>
            <Button
              onClick={() => setActiveTab("discover")}
              className="rounded-full bg-primary hover:bg-primary/90 text-white font-bold text-xs px-5 h-9"
            >
              <Compass className="w-3.5 h-3.5 mr-1.5" />
              Find Classmates
            </Button>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {filteredFriends.map(friend => (
              <div
                key={friend.id}
                className="bg-white border border-border rounded-2xl p-4 shadow-2xs flex items-center justify-between gap-3 hover:border-primary/30 transition-all"
              >
                <div className="flex items-center gap-3 min-w-0">
                  <div className="relative">
                    <Avatar className="w-12 h-12 border border-border">
                      <AvatarFallback className={`${friend.avatarColor} text-white font-bold text-sm`}>
                        {friend.initials}
                      </AvatarFallback>
                    </Avatar>
                    {friend.status?.includes("Active now") && (
                      <span className="absolute bottom-0 right-0 w-3.5 h-3.5 rounded-full bg-emerald-500 border-2 border-white" />
                    )}
                  </div>

                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                      <span className="truncate">{friend.name}</span>
                      {friend.verified && (
                        <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                      )}
                    </div>
                    <div className="text-xs text-muted-foreground truncate">
                      @{friend.username} · {friend.school}
                    </div>
                    <div className="text-[11px] text-emerald-600 font-medium">
                      {friend.status}
                    </div>
                  </div>
                </div>

                <div className="flex items-center gap-1.5 shrink-0">
                  <Button
                    size="sm"
                    onClick={() => onOpenChat(startChatWithUser(friend))}
                    className="rounded-xl h-8 text-xs bg-accent text-accent-foreground hover:bg-accent/80 font-bold gap-1.5 px-3"
                  >
                    <MessageSquare className="w-3.5 h-3.5" />
                    Chat
                  </Button>

                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        variant="ghost"
                        size="icon"
                        className="h-8 w-8 rounded-lg hover:bg-muted text-muted-foreground"
                        title="Friend actions"
                      >
                        <MoreVertical className="w-4 h-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-44 rounded-xl">
                      <DropdownMenuItem
                        onClick={() => {
                          void removeFriend(friend.id, friend.name);
                        }}
                        className="text-xs text-foreground flex items-center gap-2 cursor-pointer"
                      >
                        <UserMinus className="w-3.5 h-3.5" />
                        Remove Friend
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        onClick={() => handleOpenReport(friend.id, friend.name)}
                        className="text-xs text-amber-600 flex items-center gap-2 cursor-pointer"
                      >
                        <Flag className="w-3.5 h-3.5" />
                        Report
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        onClick={() => {
                          void blockUser(friend.id, friend.name);
                        }}
                        className="text-xs text-rose-600 flex items-center gap-2 cursor-pointer"
                      >
                        <Ban className="w-3.5 h-3.5" />
                        Block
                      </DropdownMenuItem>
                    </DropdownMenuContent>
                  </DropdownMenu>
                </div>
              </div>
            ))}
          </div>
        )
      )}

      {/* 2. Friend Requests Section */}
      {activeTab === "requests" && (
        <div className="space-y-6">
          {!hasAnyRequestItems ? (
            <div className="text-center py-16 bg-white border border-border rounded-2xl p-6 shadow-2xs space-y-3">
              <Users className="w-12 h-12 text-muted-foreground/30 mx-auto" />
              <h3 className="text-base font-bold text-foreground">No friend requests</h3>
              <p className="text-xs text-muted-foreground max-w-sm mx-auto">
                Incoming requests, outgoing requests, and requests awaiting guardian approval will appear here.
              </p>
              <Button
                onClick={() => setActiveTab("discover")}
                className="rounded-full bg-primary hover:bg-primary/90 text-white font-bold text-xs px-5 h-9"
              >
                <Compass className="w-3.5 h-3.5 mr-1.5" />
                Find Classmates
              </Button>
            </div>
          ) : (
            <>
              {/* A. Incoming Requests (Child decides first) */}
              <section className="space-y-3">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3">
                  <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                    <UserPlus className="w-4 h-4 text-primary shrink-0" />
                    <span>Incoming Requests ({friendRequests.length})</span>
                  </h2>
                  <span className="text-[11px] text-muted-foreground">Choose whether to accept or decline</span>
                </div>

                {friendRequests.length === 0 ? (
                  <div className="bg-white border border-dashed border-border rounded-2xl p-6 text-center text-xs text-muted-foreground">
                    No incoming requests waiting on your decision.
                  </div>
                ) : (
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {friendRequests.map(req => (
                      <div
                        key={req.id}
                        className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3"
                      >
                        <div className="flex items-start gap-3">
                          <Avatar className="w-12 h-12 border border-border">
                            <AvatarFallback className={`${req.avatarColor} text-white font-bold text-sm`}>
                              {req.initials}
                            </AvatarFallback>
                          </Avatar>
                          <div className="flex-1 min-w-0">
                            <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                              <span className="truncate">{req.name}</span>
                              {req.verified && (
                                <span className="inline-flex items-center gap-0.5 text-xs font-semibold text-emerald-600 bg-emerald-50 px-1.5 py-0.2 rounded-full shrink-0">
                                  <ShieldCheck className="w-3 h-3" />
                                  <span className="text-[10px]">Verified</span>
                                </span>
                              )}
                            </div>
                            <div className="text-xs text-muted-foreground truncate">
                              @{req.username} · {req.school}
                            </div>
                          </div>
                        </div>

                        {req.note && (
                          <div className="text-xs text-foreground/80 italic bg-muted/40 p-2.5 rounded-xl border border-border/60">
                            "{req.note}"
                          </div>
                        )}

                        <div className="flex items-center justify-between gap-2 p-2 bg-indigo-50/70 border border-indigo-200/70 rounded-xl">
                          <div className="flex items-center gap-1.5 text-[11px] font-semibold text-indigo-900">
                            <ShieldCheck className="w-3.5 h-3.5 text-primary shrink-0" />
                            <span>
                              {req.requiresGuardianApproval
                                ? "Accept sends to guardian for final approval"
                                : "Accept connects you immediately"}
                            </span>
                          </div>
                        </div>

                        <div className="flex items-center gap-2 pt-1">
                          <Button
                            onClick={() => {
                              void acceptFriendRequest(req.id);
                            }}
                            className="flex-1 h-9 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer"
                          >
                            <Check className="w-4 h-4" />
                            Accept
                          </Button>
                          <Button
                            variant="outline"
                            onClick={() => {
                              void declineFriendRequest(req.id);
                            }}
                            className="flex-1 h-9 rounded-xl border-border hover:bg-muted text-foreground font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer"
                          >
                            <X className="w-4 h-4" />
                            Decline
                          </Button>

                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <Button
                                variant="ghost"
                                size="icon"
                                className="h-9 w-9 rounded-xl border border-border hover:bg-muted text-muted-foreground"
                              >
                                <MoreVertical className="w-4 h-4" />
                              </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-44 rounded-xl">
                              <DropdownMenuItem
                                onClick={() => handleOpenReport(req.senderId || req.id, req.name)}
                                className="text-xs text-amber-600 flex items-center gap-2 cursor-pointer"
                              >
                                <Flag className="w-3.5 h-3.5" />
                                Report account
                              </DropdownMenuItem>
                              <DropdownMenuItem
                                onClick={() => {
                                  void blockUser(req.senderId || req.id, req.name);
                                }}
                                className="text-xs text-rose-600 flex items-center gap-2 cursor-pointer"
                              >
                                <Ban className="w-3.5 h-3.5" />
                                Block account
                              </DropdownMenuItem>
                            </DropdownMenuContent>
                          </DropdownMenu>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </section>

              {/* B. Awaiting Guardian Approval */}
              {awaitingGuardianRequests.length > 0 && (
                <section className="space-y-3">
                  <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3">
                    <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                      <ShieldAlert className="w-4 h-4 text-amber-500 shrink-0" />
                      <span>Awaiting Guardian Approval ({awaitingGuardianRequests.length})</span>
                    </h2>
                    <span className="text-[11px] text-amber-700 font-semibold">You accepted · Waiting for guardian</span>
                  </div>

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {awaitingGuardianRequests.map(req => (
                      <div
                        key={req.id}
                        className="bg-white border border-amber-200 rounded-2xl p-4 shadow-2xs space-y-3"
                      >
                        <div className="flex items-center justify-between gap-3">
                          <div className="flex items-center gap-3 min-w-0">
                            <Avatar className="w-11 h-11 border border-border">
                              <AvatarFallback className={`${req.avatarColor} text-white font-bold text-xs`}>
                                {req.initials}
                              </AvatarFallback>
                            </Avatar>
                            <div className="min-w-0">
                              <div className="font-bold text-sm text-foreground truncate">{req.name}</div>
                              <div className="text-xs text-muted-foreground truncate">@{req.username} · {req.school}</div>
                            </div>
                          </div>
                          <span className="text-[10px] font-bold px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 shrink-0">
                            Pending Guardian
                          </span>
                        </div>
                        <div className="flex items-center justify-between gap-2 text-[11px] text-muted-foreground pt-1 border-t border-border/60">
                          <span>Guardian review needed before messaging opens.</span>
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={() => {
                              void declineFriendRequest(req.id);
                            }}
                            className="h-7 rounded-lg text-[11px] px-2.5"
                          >
                            Withdraw Accept
                          </Button>
                        </div>
                      </div>
                    ))}
                  </div>
                </section>
              )}

              {/* C. Outgoing Requests */}
              <section className="space-y-3">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3">
                  <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                    <Send className="w-4 h-4 text-primary shrink-0" />
                    <span>Outgoing Requests ({outgoingRequests.length})</span>
                  </h2>
                  <span className="text-[11px] text-muted-foreground">Requests you sent</span>
                </div>

                {outgoingRequests.length === 0 ? (
                  <div className="bg-white border border-dashed border-border rounded-2xl p-6 text-center text-xs text-muted-foreground">
                    No outgoing pending friend requests.
                  </div>
                ) : (
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {outgoingRequests.map(req => {
                      const isAwaitingGuardian = req.status === "accepted_pending_guardian" || req.status === "pending_parent";
                      return (
                        <div
                          key={req.id}
                          className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3"
                        >
                          <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="flex items-center gap-3 min-w-0 flex-1">
                              <Avatar className="w-11 h-11 border border-border shrink-0">
                                <AvatarFallback className={`bg-indigo-600 ${req.avatarColor || ""} text-white font-bold text-xs`}>
                                  {req.initials || "SS"}
                                </AvatarFallback>
                              </Avatar>
                              <div className="min-w-0">
                                <div className="font-bold text-sm text-foreground truncate">{req.name}</div>
                                <div className="text-xs text-muted-foreground truncate">
                                  @{req.username} · {req.school}
                                </div>
                              </div>
                            </div>
                            <span
                              className={`text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0 ${
                                isAwaitingGuardian
                                  ? "bg-amber-50 text-amber-800 border-amber-200"
                                  : "bg-indigo-50 text-indigo-800 border-indigo-200"
                              }`}
                            >
                              {isAwaitingGuardian ? "Peer Accepted · Guardian Pending" : "Awaiting Peer Reply"}
                            </span>
                          </div>

                          {req.note && (
                            <div className="text-xs text-muted-foreground italic bg-muted/30 p-2 rounded-xl border border-border/60">
                              "{req.note}"
                            </div>
                          )}

                          <div className="flex justify-end pt-1 border-t border-border/60">
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => {
                                void cancelOutgoingRequest(req.id);
                              }}
                              className="h-8 rounded-xl text-xs border-rose-200 text-rose-700 hover:bg-rose-50 font-semibold"
                            >
                              Cancel Request
                            </Button>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </section>

              {/* D. Declined / Rejected History */}
              {declinedRequests.length > 0 && (
                <section className="space-y-3">
                  <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                    <XCircle className="w-4 h-4 text-muted-foreground" />
                    Declined & Rejected ({declinedRequests.length})
                  </h2>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                    {declinedRequests.map(item => (
                      <div
                        key={item.id}
                        className="bg-white border border-border rounded-2xl p-3.5 flex items-center justify-between gap-3"
                      >
                        <div className="flex items-center gap-2.5 min-w-0">
                          <Avatar className="w-9 h-9 border border-border shrink-0">
                            <AvatarFallback className={`${item.avatarColor} text-white font-bold text-xs`}>
                              {item.initials}
                            </AvatarFallback>
                          </Avatar>
                          <div className="min-w-0">
                            <div className="text-xs font-bold text-foreground truncate">{item.name}</div>
                            <div className="text-[11px] text-muted-foreground truncate">
                              @{item.username} · {item.direction === "incoming" ? "Incoming" : "Outgoing"}
                            </div>
                          </div>
                        </div>
                        <span className="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 shrink-0">
                          {item.status === "rejected_by_parent" ? "Rejected by Guardian" : "Declined"}
                        </span>
                      </div>
                    ))}
                  </div>
                </section>
              )}
            </>
          )}
        </div>
      )}

      {/* 3. Discover Friends Section (Directory) */}
      {activeTab === "discover" && (
        <div className="space-y-4">
          {isLoadingClassmates ? (
            <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2 shadow-2xs">
              <div className="w-7 h-7 border-2 border-primary border-t-transparent rounded-full animate-spin mx-auto" />
              <p className="text-xs text-muted-foreground">Loading verified peers...</p>
            </div>
          ) : classmatesError ? (
            <div className="bg-white border border-rose-200 rounded-2xl p-8 text-center space-y-2 shadow-2xs">
              <h3 className="font-bold text-sm text-rose-700">Unable to load peers</h3>
              <p className="text-xs text-muted-foreground">{classmatesError}</p>
            </div>
          ) : filteredClassmates.length === 0 ? (
            <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2 shadow-2xs">
              <Compass className="w-10 h-10 text-muted-foreground/30 mx-auto" />
              <h3 className="font-bold text-sm text-foreground">No classmates found</h3>
              <p className="text-xs text-muted-foreground">
                {searchQuery ? "Try a different name or username." : "No other child accounts are registered yet."}
              </p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {filteredClassmates.map(cm => {
                const alreadyFriend = isFriend(cm.username);
                const outgoingMatch = findOutgoingFor(cm.id, cm.username);
                const incomingMatch = findIncomingFor(cm.id, cm.username);
                const alreadyRequested = isPending(cm.id, cm.username);

                return (
                  <div
                    key={cm.id}
                    className="bg-white border border-border rounded-2xl p-4 shadow-2xs flex flex-wrap items-center justify-between gap-3 hover:border-primary/30 transition-all"
                  >
                    <div className="flex items-center gap-3 min-w-[160px] flex-1">
                      <Avatar className="w-12 h-12 border border-border shrink-0">
                        <AvatarFallback className={`bg-indigo-600 ${cm.avatarColor || ""} text-white font-bold text-sm`}>
                          {cm.initials || "SS"}
                        </AvatarFallback>
                      </Avatar>

                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                          <span className="truncate">{cm.name}</span>
                          {cm.verified && (
                            <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                          )}
                        </div>
                        <div className="text-xs text-muted-foreground truncate">
                          @{cm.username} · {cm.grade || "SafeSphere Member"}
                        </div>
                        <div className="text-[11px] text-primary/80 font-medium">
                          {cm.school || "SafeSphere Circle"}
                        </div>
                      </div>
                    </div>

                    <div className="shrink-0">
                      {alreadyFriend ? (
                        <div className="flex items-center gap-1.5">
                          <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">
                            <UserCheck className="w-3.5 h-3.5" />
                            Friends
                          </span>
                          <Button
                            size="sm"
                            onClick={() => onOpenChat(startChatWithUser(cm))}
                            className="h-8 rounded-xl text-xs bg-accent text-accent-foreground font-bold px-2.5"
                          >
                            <MessageSquare className="w-3.5 h-3.5" />
                          </Button>
                        </div>
                      ) : incomingMatch ? (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => setActiveTab("requests")}
                          className="h-8 rounded-xl text-xs font-bold border-primary text-primary hover:bg-primary/5"
                        >
                          Respond to Request
                        </Button>
                      ) : alreadyRequested ? (
                        <div className="flex items-center gap-1.5">
                          <span className="inline-flex items-center gap-1 text-xs font-bold text-muted-foreground bg-muted/60 px-2.5 py-1.5 rounded-xl border border-border">
                            <Clock className="w-3.5 h-3.5 text-amber-500" />
                            Requested
                          </span>
                          {outgoingMatch && (
                            <Button
                              size="sm"
                              variant="ghost"
                              onClick={() => {
                                void cancelOutgoingRequest(outgoingMatch.id);
                              }}
                              className="h-8 px-2 text-xs text-rose-600 hover:bg-rose-50"
                              title="Cancel Request"
                            >
                              <X className="w-3.5 h-3.5" />
                            </Button>
                          )}
                        </div>
                      ) : (
                        <Button
                          size="sm"
                          onClick={() => handleOpenSendNoteModal(cm)}
                          className="h-8 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs px-3.5 flex items-center gap-1 shadow-2xs cursor-pointer"
                        >
                          <UserPlus className="w-3.5 h-3.5" />
                          Add Friend
                        </Button>
                      )}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      )}

      {/* 4. Blocked Accounts & Submitted Reports */}
      {activeTab === "safety" && (
        <div className="space-y-6">
          <section className="space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3">
              <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                <Ban className="w-4 h-4 text-rose-600 shrink-0" />
                <span>Blocked Accounts ({blockedUsers.length})</span>
              </h2>
              <span className="text-[11px] text-muted-foreground">
                Blocked peers cannot message, friend-request, or view your profile
              </span>
            </div>

            {blockedUsers.length === 0 ? (
              <div className="bg-white border border-dashed border-border rounded-2xl p-6 text-center text-xs text-muted-foreground">
                You have not blocked any users.
              </div>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {blockedUsers.map(b => (
                  <div
                    key={b.blockId || b.id}
                    className="bg-white border border-border rounded-2xl p-4 shadow-2xs flex items-center justify-between gap-3"
                  >
                    <div className="flex items-center gap-3 min-w-0">
                      <Avatar className="w-10 h-10 border border-border shrink-0">
                        <AvatarFallback className={`${b.avatarColor || "bg-slate-600"} text-white font-bold text-xs`}>
                          {b.initials || "US"}
                        </AvatarFallback>
                      </Avatar>
                      <div className="min-w-0">
                        <div className="font-bold text-sm text-foreground truncate">{b.name}</div>
                        <div className="text-xs text-muted-foreground truncate">
                          @{b.username} · {b.school || "SafeSphere Circle"}
                        </div>
                      </div>
                    </div>
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        void unblockUser(b.id, b.name, b.childId);
                      }}
                      className="rounded-xl text-xs h-8 px-3 border-border hover:bg-muted font-semibold shrink-0"
                    >
                      Unblock
                    </Button>
                  </div>
                ))}
              </div>
            )}
          </section>

          <section className="space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-3">
              <h2 className="text-sm font-extrabold text-foreground flex items-center gap-2">
                <Flag className="w-4 h-4 text-amber-600 shrink-0" />
                <span>My Submitted Safety Reports ({reports.length})</span>
              </h2>
              <span className="text-[11px] text-muted-foreground">
                Track guardian review progress
              </span>
            </div>

            {reports.length === 0 ? (
              <div className="bg-white border border-dashed border-border rounded-2xl p-6 text-center text-xs text-muted-foreground">
                You have not submitted any safety reports.
              </div>
            ) : (
              <div className="space-y-2.5">
                {reports.map(rep => (
                  <div
                    key={rep.id}
                    className="bg-white border border-border rounded-2xl p-4 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                  >
                    <div className="space-y-1 min-w-0">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-bold text-sm text-foreground">{rep.category}</span>
                        <span className="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-muted text-muted-foreground">
                          {rep.targetType === "message_reference" ? "message" : rep.targetType}
                        </span>
                        {rep.reportedUserName && (
                          <span className="text-xs text-muted-foreground">
                            · Regarding <strong>{rep.reportedUserName}</strong>
                          </span>
                        )}
                      </div>
                      {rep.notes && (
                        <p className="text-xs text-muted-foreground line-clamp-2">{rep.notes}</p>
                      )}
                      {rep.resolutionNotes && (
                        <p className="text-[11px] text-emerald-700 font-medium">
                          Reviewer note: {rep.resolutionNotes}
                        </p>
                      )}
                    </div>

                    <div className="flex items-center gap-2 shrink-0">
                      <span className="text-[11px] font-bold capitalize px-2.5 py-1 rounded-full bg-indigo-50 text-primary border border-indigo-200">
                        {rep.status.replace(/_/g, " ")}
                      </span>
                      {rep.reviewDecision && rep.reviewDecision !== "none" && (
                        <span className="text-[11px] font-semibold capitalize px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                          {rep.reviewDecision.replace(/_/g, " ")}
                        </span>
                      )}
                    </div>
                  </div>
                ))}
              </div>
            )}
          </section>
        </div>
      )}

      {/* Send Friend Request Modal with Personal Note */}
      <Dialog open={noteModalOpen} onOpenChange={setNoteModalOpen}>
        <DialogContent className="sm:max-w-md p-6 rounded-3xl bg-white border-border shadow-2xl">
          <DialogHeader>
            <DialogTitle className="text-lg font-bold text-foreground flex items-center gap-2">
              <UserPlus className="w-5 h-5 text-primary" />
              Send Friend Request
            </DialogTitle>
          </DialogHeader>

          {targetClassmate && (
            <div className="space-y-4 pt-1">
              <div className="flex items-center gap-3 p-3 rounded-2xl bg-muted/30 border border-border/80">
                <Avatar className="w-11 h-11 border border-border shrink-0">
                  <AvatarFallback className={`${targetClassmate.avatarColor} text-white font-bold text-xs`}>
                    {targetClassmate.initials}
                  </AvatarFallback>
                </Avatar>
                <div>
                  <div className="font-bold text-sm text-foreground flex items-center gap-1">
                    {targetClassmate.name}
                    <ShieldCheck className="w-3.5 h-3.5 text-emerald-600" />
                  </div>
                  <div className="text-xs text-muted-foreground">
                    @{targetClassmate.username} · {targetClassmate.school} ({targetClassmate.grade})
                  </div>
                </div>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                  Introduction Note
                </label>
                <Textarea
                  value={requestNote}
                  onChange={e => setRequestNote(e.target.value)}
                  rows={3}
                  maxLength={150}
                  placeholder="Say hi or mention study subjects you're working on..."
                  className="rounded-2xl border-border focus-visible:ring-primary text-xs"
                />
                <div className="text-[10px] text-muted-foreground text-right pr-1">
                  {requestNote.length}/150
                </div>
              </div>

              <DialogFooter className="flex flex-row justify-end gap-2 pt-2 border-t border-border">
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => setNoteModalOpen(false)}
                  className="rounded-xl border-border hover:bg-muted text-xs h-9"
                >
                  Cancel
                </Button>
                <Button
                  type="button"
                  disabled={isSendingRequest}
                  onClick={() => void handleConfirmSendRequest()}
                  className="rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs h-9 px-4 gap-1.5"
                >
                  <Send className="w-3.5 h-3.5" />
                  {isSendingRequest ? "Sending..." : "Send Request"}
                </Button>
              </DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Report Modal */}
      <ReportUserModal
        isOpen={reportModalOpen}
        onClose={() => setReportModalOpen(false)}
        targetUserId={reportingTarget.id}
        targetUserName={reportingTarget.name}
        onSubmitReport={(userId, userName, reason, notes, options) =>
          reportUser(userId, userName, reason, notes, options)
        }
      />
    </div>
  );
}

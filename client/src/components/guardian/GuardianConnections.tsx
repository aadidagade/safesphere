import { useState } from "react";
import { toast } from "sonner";
import {
  Users,
  ShieldCheck,
  Ban,
  CheckCircle,
  Search,
  Lock,
  RotateCcw,
  UserCheck,
  Eye,
  Check,
  X,
  Clock,
  Sparkles,
  ShieldAlert
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, FriendRequest, User } from "@/contexts/SocialStateContext";
import { ChildProfileModal } from "./ChildProfileModal";

export function GuardianConnections() {
  const {
    friends,
    friendRequests,
    parentPendingRequests,
    declinedRequests,
    approveRequestByParent,
    rejectRequestByParent,
    restrictedContacts,
    restrictionsList,
    blockedUsers,
    restrictContact,
    unrestrictContact,
    removeFriend,
    blockUser,
    unblockUser,
    registeredChildren,
    sectionStatus,
    retrySection
  } = useSocialState();

  const childName = registeredChildren[0]?.name || "Child";

  const [search, setSearch] = useState("");
  // Default to parent_approval tab if there are pending parent approvals
  const [activeTab, setActiveTab] = useState<"parent_approval" | "approved" | "child_pending">(() => {
    return parentPendingRequests.length > 0 ? "parent_approval" : "approved";
  });

  // Modal inspection state
  const [inspectChild, setInspectChild] = useState<any | null>(null);
  const [inspectRequestId, setInspectRequestId] = useState<string | undefined>(undefined);
  const [isModalOpen, setIsModalOpen] = useState(false);

  const openProfileModal = (child: any, requestId?: string) => {
    setInspectChild(child);
    setInspectRequestId(requestId);
    setIsModalOpen(true);
  };

  const filteredFriends = friends.filter(
    f =>
      f.name.toLowerCase().includes(search.toLowerCase()) ||
      f.username.toLowerCase().includes(search.toLowerCase())
  );

  const filteredParentRequests = parentPendingRequests.filter(
    r =>
      r.name.toLowerCase().includes(search.toLowerCase()) ||
      r.username.toLowerCase().includes(search.toLowerCase())
  );

  const filteredChildRequests = friendRequests.filter(
    r =>
      r.name.toLowerCase().includes(search.toLowerCase()) ||
      r.username.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.friends.loading || sectionStatus.children.loading}
        error={sectionStatus.friends.error || sectionStatus.children.error}
        loadingLabel="Loading family connections..."
        onRetry={() => {
          void retrySection("friends");
          void retrySection("children");
        }}
      />

      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div className="min-w-0">
          <div className="flex items-center gap-2">
            <h2 className="text-2xl font-black text-foreground">Connections & Safety Review</h2>
            {parentPendingRequests.length > 0 && (
              <span className="inline-flex items-center gap-1 text-[11px] font-extrabold bg-amber-500 text-white px-2 py-0.5 rounded-full shadow-xs animate-pulse">
                {parentPendingRequests.length} Needs Review
              </span>
            )}
          </div>
          <p className="text-xs text-muted-foreground mt-0.5">
            Child-first safety oversight: {childName} responds to friend requests first; accepted requests requiring guardian policy consent appear in your approval queue.
          </p>
        </div>

        <div className="relative w-full lg:w-64 shrink-0">
          <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Search connections..."
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="pl-8 h-9 text-xs rounded-full border-border bg-white"
          />
        </div>
      </div>

      {/* Tabs */}
      <div className="grid grid-cols-1 sm:flex sm:flex-wrap gap-1.5 sm:gap-0 sm:border-b sm:border-border">
        <button
          onClick={() => setActiveTab("parent_approval")}
          className={`px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-between sm:justify-start gap-2 whitespace-nowrap ${
            activeTab === "parent_approval"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <span className="flex items-center gap-2">
            <ShieldAlert className="w-4 h-4 text-amber-500 shrink-0" />
            <span>Parent Approvals ({parentPendingRequests.length})</span>
          </span>
          {parentPendingRequests.length > 0 && (
            <span className="w-2 h-2 rounded-full bg-amber-500 shrink-0" />
          )}
        </button>

        <button
          onClick={() => setActiveTab("approved")}
          className={`px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-between sm:justify-start gap-2 whitespace-nowrap ${
            activeTab === "approved"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <span className="flex items-center gap-2">
            <Users className="w-4 h-4 shrink-0" />
            <span>Approved Contacts ({friends.length})</span>
          </span>
        </button>

        <button
          onClick={() => setActiveTab("child_pending")}
          className={`px-3.5 sm:px-4 py-2.5 text-xs sm:text-sm font-bold rounded-xl sm:rounded-none sm:border-b-2 transition-colors flex items-center justify-between sm:justify-start gap-2 whitespace-nowrap ${
            activeTab === "child_pending"
              ? "bg-accent/70 sm:bg-transparent border border-primary/20 sm:border-0 sm:border-b-2 sm:border-primary text-primary"
              : "bg-white sm:bg-transparent border border-border sm:border-0 sm:border-b-2 sm:border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <span className="flex items-center gap-2">
            <UserCheck className="w-4 h-4 text-indigo-500 shrink-0" />
            <span>Waiting on Child ({friendRequests.length})</span>
          </span>
        </button>
      </div>

      {/* 1. Parent Approval Queue Tab */}
      {activeTab === "parent_approval" && (
        <div className="space-y-4">
          {filteredParentRequests.length === 0 ? (
            <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-3 shadow-2xs">
              <CheckCircle className="w-10 h-10 text-emerald-500/80 mx-auto" />
              <h3 className="font-bold text-sm text-foreground">All child-accepted requests reviewed!</h3>
              <p className="text-xs text-muted-foreground max-w-md mx-auto">
                No child-accepted friend requests are awaiting guardian approval right now. Once {childName} accepts a request under guardian-required policy, it appears here before activating.
              </p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {filteredParentRequests.map(req => (
                <div
                  key={req.id}
                  className="bg-white border-2 border-amber-200/80 rounded-2xl p-4 shadow-sm space-y-3 relative overflow-hidden"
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
                          <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded-full border border-emerald-200 shrink-0">
                            <ShieldCheck className="w-3 h-3" />
                            Verified Child
                          </span>
                        )}
                      </div>
                      <div className="text-xs text-muted-foreground truncate">
                        @{req.username} · {req.school}
                      </div>
                      <div className="text-[11px] text-amber-700 font-semibold mt-0.5 flex items-center gap-1">
                        <Clock className="w-3 h-3 text-amber-600" />
                        Accepted by {req.childName || childName} · Awaiting your approval
                      </div>
                    </div>
                  </div>

                  {req.note && (
                    <div className="p-2.5 bg-amber-50/60 rounded-xl text-xs text-amber-950 border border-amber-200/50 italic">
                      "{req.note}"
                    </div>
                  )}

                  <div className="p-2.5 bg-muted/40 rounded-xl text-[11px] text-muted-foreground space-y-1">
                    <div>• <strong>Status:</strong> {req.childName || childName} chose to accept this connection</div>
                    <div>• <strong>Next step:</strong> Approving activates the friendship and enables messaging</div>
                  </div>

                  {/* Actions */}
                  <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border/60">
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => openProfileModal(req, req.id)}
                      className="rounded-xl text-xs h-8 px-3 border-border hover:bg-muted font-bold text-foreground gap-1.5 cursor-pointer"
                    >
                      <Eye className="w-3.5 h-3.5 text-primary" />
                      Inspect Profile
                    </Button>

                    <div className="flex items-center gap-1.5">
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          void rejectRequestByParent(req.id);
                        }}
                        className="rounded-xl text-xs h-8 px-2.5 border-rose-200 text-rose-700 hover:bg-rose-50 font-semibold cursor-pointer"
                        title="Reject request"
                      >
                        <X className="w-3.5 h-3.5 mr-1" />
                        Reject
                      </Button>

                      <Button
                        size="sm"
                        onClick={() => {
                          void approveRequestByParent(req.id);
                        }}
                        className="rounded-xl text-xs h-8 px-3.5 bg-primary hover:bg-primary/90 text-white font-bold shadow-2xs gap-1.5 cursor-pointer"
                      >
                        <Check className="w-3.5 h-3.5" />
                        Approve & Activate
                      </Button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* 2. Approved Contacts Tab */}
      {activeTab === "approved" && (
        filteredFriends.length === 0 ? (
          <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2 col-span-full">
            <Users className="w-10 h-10 text-muted-foreground/40 mx-auto" />
            <h3 className="font-bold text-sm text-foreground">No approved contacts</h3>
            <p className="text-xs text-muted-foreground">
              {search ? "No connections match your search." : `${childName} has not connected with any friends yet.`}
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {filteredFriends.map(friend => {
              const friendChildId = (friend as any).forChildId as string | undefined;
              const isRestricted = friendChildId
                ? restrictionsList.some(
                    rc => rc.contact_id === friend.id && (!rc.child_id || rc.child_id === friendChildId)
                  )
                : restrictedContacts.includes(friend.id) ||
                  restrictedContacts.includes(friend.username);
              return (
                <div
                  key={`${friendChildId || "child"}-${friend.id}`}
                  className={`bg-white border rounded-2xl p-4 shadow-2xs space-y-3 transition-all ${
                    isRestricted ? "border-amber-300 bg-amber-50/10" : "border-border"
                  }`}
                >
                  <div className="flex items-start gap-3">
                    <Avatar className="w-12 h-12 border border-border">
                      <AvatarFallback className={`${friend.avatarColor} text-white font-bold text-sm`}>
                        {friend.initials}
                      </AvatarFallback>
                    </Avatar>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                        <span className="truncate">{friend.name}</span>
                        {friend.verified && (
                          <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded-full">
                            <ShieldCheck className="w-3 h-3" />
                            Circle Verified
                          </span>
                        )}
                      </div>
                      <div className="text-xs text-muted-foreground truncate">
                        @{friend.username} · {friend.school}
                      </div>
                      <div className="text-[11px] text-muted-foreground mt-0.5">
                        {friend.mutual ?? 0} mutual friends · {friend.status || "Active now"}
                      </div>
                    </div>
                  </div>

                  {isRestricted && (
                    <div className="p-2.5 bg-amber-50 rounded-xl text-xs text-amber-900 border border-amber-200/60 flex items-center gap-2">
                      <Ban className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                      <span>Direct messaging temporarily restricted by guardian policy.</span>
                    </div>
                  )}

                  <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border/60">
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => openProfileModal(friend)}
                      className="rounded-xl text-xs h-8 px-2.5 text-primary hover:bg-primary/10 font-bold gap-1 cursor-pointer"
                    >
                      <Eye className="w-3.5 h-3.5" />
                      View Profile
                    </Button>

                    <div className="flex flex-wrap items-center gap-1.5">
                      {isRestricted ? (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            void unrestrictContact(friend.id, friendChildId);
                          }}
                          className="rounded-xl text-xs h-8 px-3 border-border hover:bg-muted font-semibold text-foreground gap-1"
                        >
                          <RotateCcw className="w-3 h-3" />
                          Lift Restriction
                        </Button>
                      ) : (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            void restrictContact(friend.id, friend.name, friendChildId);
                          }}
                          className="rounded-xl text-xs h-8 px-3 border-amber-200 text-amber-800 hover:bg-amber-50 font-semibold gap-1"
                        >
                          <Ban className="w-3.5 h-3.5" />
                          Restrict
                        </Button>
                      )}

                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          void removeFriend(friend.id, friend.name, friendChildId);
                        }}
                        className="rounded-xl text-xs h-8 px-2.5 border-border text-foreground hover:bg-muted"
                        title="Remove friend"
                      >
                        Remove
                      </Button>

                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          void blockUser(friend.id, friend.name, friendChildId);
                        }}
                        className="rounded-xl text-xs h-8 px-2.5 border-rose-200 text-rose-700 hover:bg-rose-50"
                        title="Block permanently"
                      >
                        Block
                      </Button>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )
      )}

      {activeTab === "approved" && blockedUsers.length > 0 && (
        <div className="bg-white border border-border rounded-2xl p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h3 className="font-bold text-sm text-foreground">Blocked Contacts ({blockedUsers.length})</h3>
            <span className="text-[11px] text-muted-foreground">
              Blocked accounts cannot message, connect, or view child profiles
            </span>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {blockedUsers.map(blk => (
              <div
                key={blk.blockId || `${blk.childId}-${blk.id}`}
                className="p-3 rounded-xl border border-rose-200/80 bg-rose-50/20 flex items-center justify-between gap-3"
              >
                <div className="min-w-0">
                  <div className="text-xs font-bold text-foreground truncate">
                    {blk.name} <span className="text-muted-foreground font-normal">(@{blk.username})</span>
                  </div>
                  <div className="text-[11px] text-muted-foreground truncate">
                    Blocked on {blk.childName || "child"}'s account
                  </div>
                </div>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    void unblockUser(blk.id, blk.name, blk.childId);
                  }}
                  className="rounded-xl text-xs h-8 px-3 border-border bg-white hover:bg-muted font-semibold shrink-0"
                >
                  Unblock
                </Button>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* 3. Awaiting Child Tab + Declined Decisions */}
      {activeTab === "child_pending" && (
        <div className="space-y-6">
          {filteredChildRequests.length === 0 ? (
            <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2">
              <CheckCircle className="w-10 h-10 text-emerald-500/60 mx-auto" />
              <h3 className="font-bold text-sm text-foreground">No requests waiting on {childName}</h3>
              <p className="text-xs text-muted-foreground">
                Incoming peer requests waiting on your child's initial Accept/Decline choice appear here.
              </p>
            </div>
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {filteredChildRequests.map(req => (
                <div key={req.id} className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3">
                  <div className="flex items-start gap-3">
                    <Avatar className="w-12 h-12 border border-border">
                      <AvatarFallback className={`${req.avatarColor} text-white font-bold text-sm`}>
                        {req.initials}
                      </AvatarFallback>
                    </Avatar>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                        <span>{req.name}</span>
                        {req.verified && (
                          <span className="text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded-full border border-emerald-200">
                            Verified Child
                          </span>
                        )}
                      </div>
                      <div className="text-xs text-muted-foreground">@{req.username} · {req.school}</div>
                      <div className="text-[11px] text-muted-foreground mt-0.5">
                        For {req.childName || childName}
                      </div>
                    </div>
                  </div>

                  <div className="p-2.5 bg-indigo-50/60 rounded-xl text-xs text-indigo-950 border border-indigo-200/60 space-y-1">
                    <div className="font-bold flex items-center gap-1 text-primary">
                      <Clock className="w-3.5 h-3.5 text-primary" />
                      Child decides first
                    </div>
                    <div>
                      Waiting for {req.childName || childName} to accept or decline before any guardian approval step begins.
                    </div>
                  </div>

                  <div className="flex justify-end gap-2 pt-1 border-t border-border/60">
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => openProfileModal(req)}
                      className="rounded-xl text-xs h-8 px-3 font-semibold gap-1"
                    >
                      <Eye className="w-3.5 h-3.5 text-primary" />
                      View Profile
                    </Button>
                  </div>
                </div>
              ))}
            </div>
          )}

          {declinedRequests.length > 0 && (
            <div className="bg-white border border-border rounded-2xl p-5 space-y-3">
              <h3 className="font-bold text-sm text-foreground">Recorded Declined / Rejected Requests</h3>
              <div className="space-y-2">
                {declinedRequests.map(item => (
                  <div
                    key={item.id}
                    className="p-3 rounded-xl border border-border flex items-center justify-between gap-3 text-xs"
                  >
                    <div>
                      <span className="font-bold text-foreground">{item.name}</span>{" "}
                      <span className="text-muted-foreground">(@{item.username} · for {item.childName || childName})</span>
                    </div>
                    <span className="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200">
                      {item.status === "rejected_by_parent" ? "Rejected by Guardian" : "Declined by Child"}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {/* Child Profile Modal */}
      <ChildProfileModal
        isOpen={isModalOpen}
        onClose={() => setIsModalOpen(false)}
        targetChild={inspectChild}
        pendingRequestId={inspectRequestId}
        onApprove={approveRequestByParent}
        onReject={rejectRequestByParent}
      />
    </div>
  );
}

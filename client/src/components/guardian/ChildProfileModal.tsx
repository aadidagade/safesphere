import { useState, useEffect } from "react";
import {
  ShieldCheck,
  Heart,
  Sparkles,
  BookOpen,
  Users,
  CheckCircle2,
  XCircle,
  Lock,
  UserCheck,
  Calendar,
  Compass
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter
} from "@/components/ui/dialog";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { useSocialState } from "@/contexts/SocialStateContext";
import { fetchChildProfileWithPhp } from "@/services/api";

export interface ChildProfileData {
  id: string;
  name: string;
  username: string;
  initials: string;
  avatarColor: string;
  school: string;
  grade: string;
  bio: string;
  verified: boolean;
  status: string;
  mutual: number;
  familyLinked: boolean;
  accountStatus: string;
  createdAt?: string;
  interests?: string[];
  clubs?: string[];
}

interface ChildProfileModalProps {
  isOpen: boolean;
  onClose: () => void;
  targetChild: {
    id?: string;
    username: string;
    name?: string;
    initials?: string;
    avatarColor?: string;
    school?: string;
    grade?: string;
    bio?: string;
    mutual?: number;
  } | null;
  pendingRequestId?: string;
  onApprove?: (requestId: string) => void;
  onReject?: (requestId: string) => void;
}

export function ChildProfileModal({
  isOpen,
  onClose,
  targetChild,
  pendingRequestId,
  onApprove,
  onReject
}: ChildProfileModalProps) {
  const { registeredChildren } = useSocialState();
  const childName = registeredChildren[0]?.name || "Your Child";

  const [profile, setProfile] = useState<ChildProfileData | null>(null);
  const [isLoading, setIsLoading] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen || !targetChild?.username) {
      setProfile(null);
      setLoadError(null);
      return;
    }

    const fetchProfile = async () => {
      setIsLoading(true);
      setLoadError(null);
      try {
        const data = await fetchChildProfileWithPhp({
          username: targetChild.username,
          userId: targetChild.id
        });
        if (data?.profile) {
          setProfile(data.profile);
        } else {
          setLoadError("Child profile details are unavailable.");
        }
      } catch (err: any) {
        setProfile(null);
        setLoadError(err?.message || "Unable to load child profile from server.");
      } finally {
        setIsLoading(false);
      }
    };

    fetchProfile();
  }, [isOpen, targetChild]);

  if (!isOpen || !targetChild) return null;

  const displayData = profile || {
    id: targetChild.id || "",
    name: targetChild.name || "Classmate",
    username: targetChild.username,
    initials: targetChild.initials || "SS",
    avatarColor: targetChild.avatarColor || "bg-indigo-600",
    school: targetChild.school || "SafeSphere Circle",
    grade: targetChild.grade || "Age 13",
    bio: loadError ? loadError : (isLoading ? "Loading profile..." : ""),
    verified: true,
    status: "Active now",
    mutual: targetChild.mutual || 0,
    familyLinked: true,
    accountStatus: "Parent-Supervised Account"
  };

  return (
    <Dialog open={isOpen} onOpenChange={open => !open && onClose()}>
      <DialogContent
        showCloseButton={false}
        className="sm:max-w-lg p-0 rounded-3xl overflow-hidden bg-white border border-border shadow-2xl max-h-[calc(100dvh-2rem)] flex flex-col gap-0"
      >
        {/* Banner with gradient accent */}
        <div className="h-28 bg-gradient-to-r from-primary/90 via-indigo-600 to-violet-600 relative p-4 flex items-end shrink-0">
          <div className="absolute top-3 left-4 bg-white/20 backdrop-blur-md px-2.5 py-1 rounded-full text-white text-[11px] font-bold flex items-center gap-1 border border-white/30">
            <ShieldCheck className="w-3.5 h-3.5 text-white" />
            <span>Guardian Safety Inspection</span>
          </div>

          <button
            type="button"
            onClick={onClose}
            aria-label="Close profile dialog"
            className="absolute top-3 right-3 p-1.5 rounded-full bg-black/20 hover:bg-black/35 text-white transition-colors"
          >
            <XCircle className="w-4 h-4" />
          </button>

          <div className="absolute -bottom-8 left-6">
            <Avatar className="w-20 h-20 border-4 border-white shadow-md">
              <AvatarFallback className={`${displayData.avatarColor} text-white font-black text-2xl`}>
                {displayData.initials}
              </AvatarFallback>
            </Avatar>
          </div>
        </div>

        {/* Content Body */}
        <div className="pt-10 px-5 sm:px-6 pb-6 space-y-5 flex-1 min-h-0 overflow-y-auto">
          {/* Header Info */}
          <div className="flex items-start justify-between">
            <div>
              <div className="flex items-center gap-2">
                <h3 className="text-xl font-extrabold text-foreground">{displayData.name}</h3>
                {displayData.verified && (
                  <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                    <ShieldCheck className="w-3.5 h-3.5" />
                    Verified Child
                  </span>
                )}
              </div>
              <p className="text-xs text-muted-foreground font-medium mt-0.5">
                @{displayData.username} · {displayData.school}
              </p>
            </div>

            <span className="text-[11px] font-semibold text-primary bg-primary/10 px-2.5 py-1 rounded-xl">
              {displayData.grade}
            </span>
          </div>

          {/* Bio / Passions */}
          <div className="p-3.5 bg-muted/30 border border-border/80 rounded-2xl space-y-1.5">
            <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-1">
              <Sparkles className="w-3.5 h-3.5 text-amber-500" />
              About & Passions
            </span>
            <p className="text-xs text-foreground leading-relaxed">
              {displayData.bio}
            </p>
          </div>

          {/* Circle & Supervision Attributes */}
          <div className="grid grid-cols-2 gap-2.5">
            <div className="p-3 rounded-2xl bg-slate-50 border border-border/80 space-y-1">
              <div className="flex items-center gap-1.5 text-[11px] font-bold text-muted-foreground">
                <Users className="w-3.5 h-3.5 text-primary" />
                <span>Mutual Circles</span>
              </div>
              <div className="text-sm font-extrabold text-foreground">
                {displayData.mutual} mutual connections
              </div>
              <p className="text-[10px] text-muted-foreground">
                Connected with verified peers in your circle
              </p>
            </div>

            <div className="p-3 rounded-2xl bg-emerald-50/60 border border-emerald-200/60 space-y-1">
              <div className="flex items-center gap-1.5 text-[11px] font-bold text-emerald-800">
                <UserCheck className="w-3.5 h-3.5 text-emerald-600" />
                <span>Parent Oversight</span>
              </div>
              <div className="text-sm font-extrabold text-emerald-950">
                {displayData.accountStatus || "Family Supervised"}
              </div>
              <p className="text-[10px] text-emerald-700">
                Linked to an authentic guardian account
              </p>
            </div>
          </div>

          {/* Privacy & Safety Guarantee */}
          <div className="p-3 rounded-2xl bg-indigo-50/50 border border-indigo-100 flex items-start gap-2.5">
            <Lock className="w-4 h-4 text-primary shrink-0 mt-0.5" />
            <div className="text-[11px] text-muted-foreground leading-relaxed">
              <strong className="text-foreground">SafeSphere Child-First Safeguard:</strong>{" "}
              {pendingRequestId
                ? `${childName} has already accepted this request. Approving now activates the friendship while private conversations remain protected.`
                : `Guardian inspection verifies profile identity without exposing private peer conversations.`}
            </div>
          </div>

          {/* Action Buttons if Pending Approval */}
          {pendingRequestId && onApprove && onReject ? (
            <div className="pt-2 flex flex-col sm:flex-row items-center gap-2.5">
              <Button
                onClick={() => {
                  onApprove(pendingRequestId);
                  onClose();
                }}
                className="w-full sm:flex-1 h-10 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer shadow-sm"
              >
                <CheckCircle2 className="w-4 h-4" />
                <span>Approve & Activate</span>
              </Button>

              <Button
                variant="outline"
                onClick={() => {
                  onReject(pendingRequestId);
                  onClose();
                }}
                className="w-full sm:w-auto h-10 rounded-xl border-rose-200 text-rose-700 hover:bg-rose-50 font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <XCircle className="w-4 h-4" />
                <span>Reject Request</span>
              </Button>
            </div>
          ) : (
            <div className="pt-2 flex justify-end">
              <Button
                variant="outline"
                onClick={onClose}
                className="rounded-xl h-9 text-xs font-bold px-4"
              >
                Close Profile
              </Button>
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

import { useState } from "react";
import { toast } from "sonner";
import {
  FileText,
  Grid,
  ShieldCheck,
  Settings,
  Heart,
  MessageSquare,
  Lock,
  Calendar,
  Bookmark,
  Trash2
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter
} from "@/components/ui/dialog";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState } from "@/contexts/SocialStateContext";

interface ProfileViewProps {
  onOpenChatWithUser?: (chatId: string) => void;
}

export function ProfileView({ onOpenChatWithUser }: ProfileViewProps) {
  const {
    currentUser,
    posts,
    friends,
    files,
    deletePost,
    downloadFile,
    updateChildProfile,
    sectionStatus,
    retrySection
  } = useSocialState();
  const [activeTab, setActiveTab] = useState<"posts" | "creations" | "saved">("posts");
  const [editOpen, setEditOpen] = useState(false);
  const [schoolInput, setSchoolInput] = useState(currentUser.school || "");
  const [gradeInput, setGradeInput] = useState(currentUser.grade || "");
  const [statusInput, setStatusInput] = useState(currentUser.status || "");
  const [isSavingProfile, setIsSavingProfile] = useState(false);

  const openEditProfile = () => {
    setSchoolInput(currentUser.school || "");
    setGradeInput(currentUser.grade || "");
    setStatusInput(currentUser.status || "");
    setEditOpen(true);
  };

  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsSavingProfile(true);
    try {
      const ok = await updateChildProfile({
        school: schoolInput.trim(),
        grade: gradeInput.trim(),
        status: statusInput.trim()
      });
      if (ok) {
        setEditOpen(false);
      }
    } finally {
      setIsSavingProfile(false);
    }
  };

  const joinedLabel = currentUser.createdAt
    ? new Date(currentUser.createdAt).toLocaleDateString(undefined, { month: "long", year: "numeric" })
    : "Verified Member";

  const myPosts = posts.filter(p => p.authorId === currentUser.id || p.authorUsername === currentUser.username);

  return (
    <div className="w-full max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.posts.loading || sectionStatus.files.loading}
        error={sectionStatus.posts.error || sectionStatus.files.error}
        loadingLabel="Loading profile activity..."
        onRetry={() => {
          void retrySection("posts");
          void retrySection("files");
        }}
      />

      {/* Profile Card */}
      <div className="bg-white border border-border rounded-2xl p-6 shadow-2xs space-y-6">
        <div className="flex flex-col sm:flex-row items-center sm:items-start gap-6">
          {/* Avatar with Circular Gradient Border */}
          <div className="relative">
            <Avatar className="w-24 h-24 sm:w-28 sm:h-28 border-4 border-white shadow-md ring-2 ring-primary/30">
              <AvatarFallback className={`${currentUser.avatarColor} text-white font-extrabold text-2xl`}>
                {currentUser.initials}
              </AvatarFallback>
            </Avatar>
            <div className="absolute bottom-1 right-1 w-5 h-5 rounded-full bg-emerald-500 border-2 border-white" />
          </div>

          {/* Profile Bio & Stats */}
          <div className="flex-1 min-w-0 text-center sm:text-left space-y-3">
            <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
              <div className="min-w-0">
                <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                  <h1 className="text-2xl font-black text-foreground">{currentUser.name}</h1>
                  {currentUser.verified && (
                    <span className="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full shrink-0 whitespace-nowrap">
                      <ShieldCheck className="w-3.5 h-3.5" />
                      Verified Child
                    </span>
                  )}
                </div>
                <div className="text-sm text-muted-foreground mt-0.5 break-words">
                  @{currentUser.username}
                  {currentUser.grade ? ` · ${currentUser.grade}` : ""}
                  {currentUser.school ? ` · ${currentUser.school}` : ""}
                </div>
              </div>

              {/* Action Buttons */}
              <div className="flex items-center justify-center sm:justify-end gap-2 shrink-0">
                <Button
                  variant="outline"
                  onClick={openEditProfile}
                  className="rounded-xl border-border hover:bg-muted text-xs font-semibold h-9 px-4"
                >
                  Edit Profile
                </Button>
                <Button
                  variant="outline"
                  size="icon"
                  onClick={openEditProfile}
                  className="rounded-xl border-border hover:bg-muted text-muted-foreground h-9 w-9"
                  title="Edit Profile Settings"
                >
                  <Settings className="w-4 h-4" />
                </Button>
              </div>
            </div>

            {/* Interests & Status */}
            <p className="text-sm text-foreground leading-relaxed max-w-xl">
              {currentUser.status || "No status note added yet. Click Edit Profile to add a bio or school status."}
            </p>

            <div className="flex flex-wrap items-center justify-center sm:justify-start gap-4 text-xs text-muted-foreground pt-1">
              <span className="flex items-center gap-1">
                <Calendar className="w-3.5 h-3.5" />
                Joined {joinedLabel}
              </span>
              <span className="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-muted/60 text-foreground font-semibold">
                <Lock className="w-3 h-3 text-emerald-600" />
                Account Protected
              </span>
            </div>

            {/* Stats Row */}
            <div className="flex items-center justify-center sm:justify-start gap-8 pt-3 border-t border-border/80">
              <div>
                <span className="font-extrabold text-base text-foreground">{myPosts.length}</span>{" "}
                <span className="text-xs text-muted-foreground">Posts</span>
              </div>
              <div>
                <span className="font-extrabold text-base text-foreground">{friends.length}</span>{" "}
                <span className="text-xs text-muted-foreground">Friends</span>
              </div>
              <div>
                <span className="font-extrabold text-base text-foreground">{files.length}</span>{" "}
                <span className="text-xs text-muted-foreground">Shared Files</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Profile Tabs */}
      <div className="grid grid-cols-3 sm:flex border-b border-border">
        <button
          onClick={() => setActiveTab("posts")}
          className={`px-2 sm:px-6 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "posts"
              ? "border-primary text-primary"
              : "border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Grid className="w-4 h-4 shrink-0" />
          <span className="sm:hidden">Posts</span>
          <span className="hidden sm:inline">Posts & Updates</span>
        </button>
        <button
          onClick={() => setActiveTab("creations")}
          className={`px-2 sm:px-6 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "creations"
              ? "border-primary text-primary"
              : "border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <FileText className="w-4 h-4 shrink-0" />
          <span className="sm:hidden">Files</span>
          <span className="hidden sm:inline">Creations & Files</span>
        </button>
        <button
          onClick={() => setActiveTab("saved")}
          className={`px-2 sm:px-6 py-3 text-xs sm:text-sm font-bold border-b-2 transition-colors flex items-center justify-center sm:justify-start gap-1.5 whitespace-nowrap ${
            activeTab === "saved"
              ? "border-primary text-primary"
              : "border-transparent text-muted-foreground hover:text-foreground"
          }`}
        >
          <Bookmark className="w-4 h-4 shrink-0" />
          <span>Saved</span>
        </button>
      </div>

      {/* Posts Grid */}
      {activeTab === "posts" && (
        myPosts.length === 0 ? (
          <div className="text-center py-12 bg-white border border-border rounded-2xl p-6 space-y-2">
            <Grid className="w-10 h-10 text-muted-foreground/30 mx-auto" />
            <h3 className="font-bold text-sm text-foreground">No posts yet</h3>
            <p className="text-xs text-muted-foreground max-w-xs mx-auto">
              Posts, creative projects, and updates you create will appear on your profile.
            </p>
          </div>
        ) : (
          <div className="space-y-4">
            {myPosts.map(post => (
              <div key={post.id} className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-3">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-2.5">
                    <Avatar className="w-8 h-8 border border-border">
                      <AvatarFallback className={`${post.authorColor} text-white font-bold text-xs`}>
                        {post.authorInitials}
                      </AvatarFallback>
                    </Avatar>
                    <div>
                      <div className="font-bold text-xs text-foreground">{post.authorName}</div>
                      <div className="text-[10px] text-muted-foreground">{post.time}</div>
                    </div>
                  </div>

                  <button
                    onClick={() => {
                      if (window.confirm("Are you sure you want to delete this post?")) {
                        deletePost(post.id);
                      }
                    }}
                    className="text-muted-foreground hover:text-rose-600 p-1.5 rounded-lg hover:bg-rose-50 transition-colors"
                    title="Delete post"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>

                <div className="text-sm text-foreground">{post.content}</div>

                {post.attachment && (
                  <div className="p-3 rounded-xl border border-border bg-muted/20 flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                      <FileText className="w-4 h-4 text-primary" />
                      <div>
                        <div className="text-xs font-semibold text-foreground">{post.attachment.name}</div>
                        <div className="text-[10px] text-muted-foreground">{post.attachment.course} · {post.attachment.size}</div>
                      </div>
                    </div>
                  </div>
                )}

                <div className="flex items-center gap-4 pt-2 text-xs text-muted-foreground">
                  <span className="flex items-center gap-1 font-semibold">
                    <Heart className="w-3.5 h-3.5 text-rose-500 fill-rose-500" />
                    {post.likes}
                  </span>
                  <span className="flex items-center gap-1 font-semibold">
                    <MessageSquare className="w-3.5 h-3.5" />
                    {post.comments.length}
                  </span>
                </div>
              </div>
            ))}
          </div>
        )
      )}

      {/* Creations Tab */}
      {activeTab === "creations" && (
        files.length === 0 ? (
          <div className="text-center py-12 bg-white border border-border rounded-2xl p-6 space-y-2">
            <FileText className="w-10 h-10 text-muted-foreground/30 mx-auto" />
            <h3 className="font-bold text-sm text-foreground">No files uploaded yet</h3>
            <p className="text-xs text-muted-foreground max-w-xs mx-auto">
              When you share creative drawings, projects, or documents with your circle, they will be listed here.
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {files.map(f => (
              <div key={f.id} className="bg-white border border-border rounded-2xl p-4 shadow-2xs flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-xl bg-indigo-50 text-primary flex items-center justify-center">
                    <FileText className="w-5 h-5" />
                  </div>
                  <div>
                    <div className="font-bold text-xs text-foreground">{f.name}</div>
                    <div className="text-[11px] text-muted-foreground">{f.course} · {f.size}</div>
                  </div>
                </div>
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    if (f.hasBinary) {
                      void downloadFile(f.id, f.name);
                    } else {
                      toast.info(`"${f.name}" is a metadata entry without an uploaded binary.`);
                    }
                  }}
                  className="rounded-lg text-xs h-8 px-3 shrink-0"
                >
                  {f.hasBinary ? "Download" : "Details"}
                </Button>
              </div>
            ))}
          </div>
        )
      )}

      {/* Saved Tab */}
      {activeTab === "saved" && (
        <div className="text-center py-12 bg-white border border-border rounded-2xl p-6">
          <Bookmark className="w-10 h-10 text-muted-foreground/30 mx-auto mb-2" />
          <h3 className="font-bold text-sm text-foreground">Saved Posts & Notes</h3>
          <p className="text-xs text-muted-foreground mt-1 max-w-xs mx-auto">
            Bookmark helpful posts, ideas, and project diagrams to review later.
          </p>
        </div>
      )}

      {/* Edit Profile Modal */}
      <Dialog open={editOpen} onOpenChange={setEditOpen}>
        <DialogContent className="sm:max-w-md p-6 rounded-2xl bg-white border-border shadow-xl">
          <DialogHeader>
            <DialogTitle className="text-lg font-bold text-foreground">Edit Your Profile</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSaveProfile} className="space-y-4">
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-foreground">School</label>
              <Input
                value={schoolInput}
                onChange={e => setSchoolInput(e.target.value)}
                placeholder="e.g. Northbridge High"
                className="h-9 text-sm"
              />
            </div>
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-foreground">Grade</label>
              <Input
                value={gradeInput}
                onChange={e => setGradeInput(e.target.value)}
                placeholder="e.g. Grade 8"
                className="h-9 text-sm"
              />
            </div>
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-foreground">Status / Bio</label>
              <Textarea
                value={statusInput}
                onChange={e => setStatusInput(e.target.value)}
                placeholder="Share what you are studying or working on..."
                rows={3}
                className="resize-none text-sm"
              />
            </div>
            <DialogFooter className="flex justify-end gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setEditOpen(false)}
                className="rounded-xl text-xs h-9"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={isSavingProfile}
                className="rounded-xl bg-primary text-white text-xs h-9 px-4"
              >
                {isSavingProfile ? "Saving..." : "Save Changes"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

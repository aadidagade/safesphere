import { useState } from "react";
import { toast } from "sonner";
import {
  Heart,
  MessageCircle,
  Share2,
  Bookmark,
  FileText,
  Download,
  Eye,
  Check,
  X,
  MoreHorizontal,
  ShieldCheck,
  Send,
  Plus,
  Sparkles,
  Trash2,
  Flag,
  UserPlus
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, Post } from "@/contexts/SocialStateContext";
import { ReportUserModal } from "./ReportUserModal";
import { CreateStoryModal } from "./CreateStoryModal";
import { StoryViewerModal } from "./StoryViewerModal";

interface ChildHomeFeedProps {
  onOpenCreatePost: () => void;
  onNavigateToChats: (chatId?: string) => void;
  onNavigateToFiles: () => void;
  onNavigateToProfile: () => void;
}

export function ChildHomeFeed({
  onOpenCreatePost,
  onNavigateToChats,
  onNavigateToFiles,
  onNavigateToProfile
}: ChildHomeFeedProps) {
  const {
    currentUser,
    setActiveTab,
    stories,
    posts,
    friends,
    friendRequests,
    acceptFriendRequest,
    declineFriendRequest,
    blockUser,
    reportUser,
    likePost,
    addComment,
    deletePost,
    openCreatePost,
    files,
    downloadFile,
    sectionStatus,
    retrySection
  } = useSocialState();

  const triggerCreatePost = onOpenCreatePost || openCreatePost;

  // Stories modal & viewer state
  const [createStoryOpen, setCreateStoryOpen] = useState(false);
  const [viewerOpen, setViewerOpen] = useState(false);
  const [viewingStoryId, setViewingStoryId] = useState<string | undefined>(undefined);

  const myStory = stories.find(s => s.isSelf || s.userId === currentUser.id);

  // Filter stories strictly to verified connected friends only
  const friendIds = new Set([
    ...friends.map(f => f.id),
    ...friends.map(f => f.username)
  ]);

  const classmateStories = stories.filter(s => {
    if (s.isSelf || s.userId === currentUser.id) return false;
    return friendIds.has(s.userId) || (s.userUsername && friendIds.has(s.userUsername));
  });

  const myHasItems = !!(myStory && myStory.items && myStory.items.length > 0);

  const [commentInputs, setCommentInputs] = useState<Record<string, string>>({});
  const [expandedComments, setExpandedComments] = useState<Record<string, boolean>>({});

  // Report modal state
  const [reportModalOpen, setReportModalOpen] = useState(false);
  const [reportingTarget, setReportingTarget] = useState<{
    id: string;
    name: string;
    targetType?: "user" | "post" | "comment" | "story" | "message_reference";
    targetId?: string;
    targetLabel?: string;
  }>({ id: "", name: "" });

  const handleCommentSubmit = (postId: string) => {
    const text = commentInputs[postId];
    if (!text?.trim()) return;
    addComment(postId, text);
    setCommentInputs(prev => ({ ...prev, [postId]: "" }));
    setExpandedComments(prev => ({ ...prev, [postId]: true }));
  };

  const handleOpenReportFromRequest = (
    userId: string,
    userName: string,
    targetType: "user" | "post" = "user",
    targetId?: string,
    targetLabel?: string
  ) => {
    setReportingTarget({ id: userId, name: userName, targetType, targetId, targetLabel });
    setReportModalOpen(true);
  };

  return (
    <div className="w-full max-w-6xl mx-auto px-3 sm:px-6 py-4 sm:py-6">
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
        {/* Main Feed Column (Left / Center) */}
        <div className="lg:col-span-8 space-y-6">
          <AsyncStatusBanner
            loading={sectionStatus.posts.loading || sectionStatus.stories.loading}
            error={sectionStatus.posts.error || sectionStatus.stories.error}
            loadingLabel="Loading your class circle..."
            onRetry={() => {
              void retrySection("posts");
              void retrySection("stories");
            }}
          />

          {/* Stories / Daily Study Status Bar */}
          <div className="bg-white border border-border rounded-2xl p-3.5 sm:p-4 shadow-2xs overflow-hidden">
            <div className="flex items-center gap-4 overflow-x-auto pb-1 scrollbar-none">
              {/* 1. Current User's Story ("Your Story") */}
              <div className="flex flex-col items-center gap-1.5 shrink-0">
                <button
                  type="button"
                  onClick={() => {
                    if (myHasItems) {
                      setViewingStoryId(myStory!.id);
                      setViewerOpen(true);
                    } else {
                      setCreateStoryOpen(true);
                    }
                  }}
                  className="flex flex-col items-center gap-1.5 group focus:outline-hidden"
                  title={myHasItems ? "View your story" : "Share a story with friends"}
                >
                  <div
                    className={`relative p-0.5 rounded-full transition-transform group-hover:scale-105 ${
                      myHasItems
                        ? myStory?.hasUnviewed
                          ? "story-ring-active"
                          : "story-ring-viewed"
                        : "border-2 border-dashed border-primary/50"
                    }`}
                  >
                    <Avatar className="w-14 h-14 border-2 border-white ring-1 ring-border/50">
                      <AvatarFallback className={`${currentUser.avatarColor || "bg-indigo-600"} text-white font-bold text-sm`}>
                        {currentUser.initials || "ME"}
                      </AvatarFallback>
                    </Avatar>

                    <div
                      onClick={e => {
                        if (myHasItems) {
                          e.stopPropagation();
                          setCreateStoryOpen(true);
                        }
                      }}
                      className="absolute bottom-0 right-0 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center border-2 border-white shadow-xs hover:scale-110 transition-transform"
                      title="Add story slide"
                    >
                      <Plus className="w-3.5 h-3.5 stroke-[3]" />
                    </div>
                  </div>

                  <span className="text-xs font-semibold text-foreground truncate max-w-[70px]">
                    {myHasItems ? "Your Story" : "Add Story"}
                  </span>
                </button>
              </div>

              {/* 2. Classmates' Stories */}
              {classmateStories.map(story => (
                <button
                  key={story.id}
                  type="button"
                  onClick={() => {
                    setViewingStoryId(story.id);
                    setViewerOpen(true);
                  }}
                  className="flex flex-col items-center gap-1.5 shrink-0 group focus:outline-hidden"
                  title={`View ${story.userName}'s story`}
                >
                  <div
                    className={`relative p-0.5 rounded-full transition-transform group-hover:scale-105 ${
                      story.hasUnviewed ? "story-ring-active" : "story-ring-viewed"
                    }`}
                  >
                    <Avatar className="w-14 h-14 border-2 border-white ring-1 ring-border/50">
                      <AvatarFallback className={`${story.avatarColor} text-white font-bold text-sm`}>
                        {story.userInitials}
                      </AvatarFallback>
                    </Avatar>
                  </div>
                  <span className="text-xs font-medium text-foreground truncate max-w-[70px]">
                    {story.userName.split(" ")[0]}
                  </span>
                </button>
              ))}

              {/* 3. Helpful Prompt if no classmate stories */}
              {classmateStories.length === 0 && (
                <div className="flex flex-1 min-w-0 items-center justify-between gap-3 pl-3 py-1 pr-1 border-l border-border/80 my-auto text-left">
                  <div className="hidden sm:block min-w-0">
                    <div className="text-xs font-bold text-foreground flex items-center gap-1">
                      <Sparkles className="w-3.5 h-3.5 text-primary shrink-0" />
                      <span>Friends' Stories</span>
                    </div>
                    <div className="text-[11px] text-muted-foreground leading-snug max-w-xs">
                      Share daily updates, hobbies, drawings, or thoughts with your safe circle.
                    </div>
                  </div>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setCreateStoryOpen(true)}
                    className="h-8 rounded-full text-xs border-primary/30 text-primary hover:bg-primary/10 font-bold px-3 shrink-0"
                  >
                    <Plus className="w-3.5 h-3.5 mr-1" />
                    Share Update
                  </Button>
                </div>
              )}
            </div>
          </div>

          {/* Create Post Prompt Card */}
          <div className="bg-white border border-border rounded-2xl p-3.5 sm:p-4 shadow-2xs flex items-center gap-2.5 sm:gap-3">
            <Avatar className="w-9 h-9 sm:w-10 sm:h-10 border border-border shrink-0">
              <AvatarFallback className={`${currentUser.avatarColor} text-white font-bold text-xs`}>
                {currentUser.initials}
              </AvatarFallback>
            </Avatar>
            <button
              onClick={triggerCreatePost}
              className="flex-1 min-w-0 text-left px-3.5 sm:px-4 py-2.5 bg-muted/60 hover:bg-muted rounded-2xl sm:rounded-full text-xs sm:text-sm text-muted-foreground transition-colors cursor-pointer leading-snug"
            >
              <span className="sm:hidden">Share an update or project...</span>
              <span className="hidden sm:inline">Share an update, drawing, or hobby project with your circle...</span>
            </button>
            <Button
              onClick={triggerCreatePost}
              className="rounded-full bg-primary hover:bg-primary/90 text-white font-medium text-xs px-3.5 sm:px-4 h-9 shrink-0 cursor-pointer"
            >
              Create
            </Button>
          </div>

          {/* Social Feed Posts Stream */}
          <div className="space-y-6">
            {posts.length === 0 ? (
              <div className="bg-white border border-border rounded-2xl p-10 text-center space-y-3 shadow-2xs">
                <div className="w-12 h-12 rounded-full bg-indigo-50 text-primary mx-auto flex items-center justify-center">
                  <FileText className="w-6 h-6" />
                </div>
                <div className="space-y-1">
                  <h3 className="font-bold text-sm text-foreground">No posts yet</h3>
                  <p className="text-xs text-muted-foreground max-w-sm mx-auto">
                    Your feed is quiet right now. Be the first to share an update, creative drawing, or project!
                  </p>
                </div>
                <Button
                  onClick={triggerCreatePost}
                  className="rounded-full bg-primary hover:bg-primary/90 text-white font-medium text-xs px-4 h-9 cursor-pointer"
                >
                  Create First Post
                </Button>
              </div>
            ) : (
              posts.map((post: Post) => {
                const isCommentsOpen = !!expandedComments[post.id];
                return (
                <article
                  key={post.id}
                  className="social-card overflow-hidden transition-all duration-200"
                >
                  {/* Post Header */}
                  <div className="p-4 sm:p-5 flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <Avatar className="w-10 h-10 border border-border">
                        <AvatarFallback className={`${post.authorColor} text-white font-bold text-xs`}>
                          {post.authorInitials}
                        </AvatarFallback>
                      </Avatar>
                      <div>
                        <div className="flex items-center gap-1.5 font-bold text-sm text-foreground">
                          <span>{post.authorName}</span>
                          {post.verified && (
                            <span className="inline-flex items-center gap-0.5 text-xs font-semibold text-emerald-600 bg-emerald-50 px-1.5 py-0.2 rounded-full">
                              <ShieldCheck className="w-3 h-3" />
                              <span className="text-[10px]">Verified</span>
                            </span>
                          )}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          @{post.authorUsername} · {post.time}
                        </div>
                      </div>
                    </div>

                    {post.authorId === currentUser.id || post.authorUsername === currentUser.username ? (
                      <button
                        onClick={() => {
                          if (window.confirm("Are you sure you want to delete this post?")) {
                            deletePost(post.id);
                          }
                        }}
                        className="text-muted-foreground hover:text-rose-600 p-1.5 rounded-lg hover:bg-rose-50 transition-colors"
                        title="Delete your post"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    ) : (
                      <button
                        onClick={() =>
                          handleOpenReportFromRequest(post.authorId, post.authorName, "post", post.id, "Feed post")
                        }
                        className="text-muted-foreground hover:text-foreground p-1.5 rounded-lg hover:bg-muted/80 transition-colors"
                        title="Report post"
                      >
                        <Flag className="w-4 h-4" />
                      </button>
                    )}
                  </div>

                  {/* Post Text */}
                  <div className="px-4 sm:px-5 pb-3 text-sm text-foreground leading-relaxed">
                    {post.content}
                  </div>

                  {/* Attachment Preview (if any) */}
                  {post.attachment && (
                    <div className="px-4 sm:px-5 pb-3 space-y-2.5">
                      {post.attachment.type === "image" && post.attachment.hasBinary && post.attachment.fileId && (
                        <div className="rounded-xl overflow-hidden border border-border/80 bg-muted/20">
                          <img
                            src={`${post.attachment.downloadUrl || `/api/download_file.php?id=${encodeURIComponent(post.attachment.fileId)}`}&inline=1`}
                            alt={post.attachment.name}
                            className="w-full max-h-96 object-contain bg-slate-50"
                            loading="lazy"
                          />
                        </div>
                      )}
                      <div className="border border-border/80 rounded-xl p-3.5 bg-gradient-to-r from-muted/30 to-muted/10 flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3 min-w-0">
                          <div className="w-11 h-11 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0">
                            <FileText className="w-5 h-5" />
                          </div>
                          <div className="min-w-0">
                            <div className="font-semibold text-sm text-foreground truncate">
                              {post.attachment.name}
                            </div>
                            <div className="text-xs text-muted-foreground">
                              {post.attachment.course} · {post.attachment.size}
                            </div>
                          </div>
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={onNavigateToFiles}
                            className="rounded-lg h-8 px-2.5 text-xs gap-1 border-border bg-white hover:bg-muted"
                          >
                            <Eye className="w-3.5 h-3.5" />
                            Preview
                          </Button>
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              if (post.attachment?.fileId && post.attachment?.hasBinary) {
                                void downloadFile(post.attachment.fileId, post.attachment.name);
                              } else {
                                toast.info(`"${post.attachment?.name}" is a metadata sample without an uploaded file binary.`);
                              }
                            }}
                            className="rounded-lg h-8 px-2.5 text-xs gap-1 border-border bg-white hover:bg-muted"
                          >
                            <Download className="w-3.5 h-3.5" />
                          </Button>
                        </div>
                      </div>
                    </div>
                  )}

                  {/* Action Bar (Like, Comment, Share) */}
                  <div className="px-4 sm:px-5 py-2.5 border-t border-border flex items-center justify-between text-muted-foreground text-xs font-semibold">
                    <div className="flex items-center gap-4">
                      <button
                        onClick={() => likePost(post.id)}
                        className={`flex items-center gap-1.5 py-1 px-2 rounded-lg transition-colors ${
                          post.isLiked ? "text-rose-500 bg-rose-50" : "hover:text-foreground hover:bg-muted"
                        }`}
                      >
                        <Heart className={`w-4 h-4 ${post.isLiked ? "fill-rose-500" : ""}`} />
                        <span>{post.likes}</span>
                      </button>

                      <button
                        onClick={() =>
                          setExpandedComments(prev => ({ ...prev, [post.id]: !isCommentsOpen }))
                        }
                        className="flex items-center gap-1.5 py-1 px-2 rounded-lg hover:text-foreground hover:bg-muted transition-colors"
                      >
                        <MessageCircle className="w-4 h-4" />
                        <span>{post.comments.length}</span>
                      </button>

                      <button
                        onClick={() => {
                          void navigator.clipboard?.writeText(window.location.href);
                          toast.success("Post link copied to clipboard");
                        }}
                        className="flex items-center gap-1.5 py-1 px-2 rounded-lg hover:text-foreground hover:bg-muted transition-colors"
                      >
                        <Share2 className="w-4 h-4" />
                      </button>
                    </div>

                    <button
                      onClick={() => toast.success("Post saved to your bookmarks")}
                      className="p-1.5 rounded-lg hover:text-foreground hover:bg-muted transition-colors"
                    >
                      <Bookmark className="w-4 h-4" />
                    </button>
                  </div>

                  {/* Comments Section */}
                  {isCommentsOpen && (
                    <div className="px-4 sm:px-5 py-3 border-t border-border/60 bg-muted/20 space-y-3">
                      {post.comments.length > 0 && (
                        <div className="space-y-2">
                          {post.comments.map(c => (
                            <div key={c.id} className="flex items-start gap-2.5 text-xs">
                              <Avatar className="w-6 h-6 border border-border mt-0.5">
                                <AvatarFallback className="bg-primary/20 text-primary font-bold text-[10px]">
                                  {c.authorInitials}
                                </AvatarFallback>
                              </Avatar>
                              <div className="flex-1 bg-white p-2.5 rounded-xl border border-border/80">
                                <div className="flex items-center justify-between font-semibold text-foreground">
                                  <span>{c.author}</span>
                                  <span className="text-[10px] text-muted-foreground font-normal">{c.time}</span>
                                </div>
                                <div className="text-foreground mt-0.5">{c.text}</div>
                              </div>
                            </div>
                          ))}
                        </div>
                      )}

                      {/* Comment Input */}
                      <div className="flex items-center gap-2 pt-1">
                        <Input
                          placeholder="Write a comment..."
                          value={commentInputs[post.id] || ""}
                          onChange={e =>
                            setCommentInputs(prev => ({ ...prev, [post.id]: e.target.value }))
                          }
                          onKeyDown={e => {
                            if (e.key === "Enter") handleCommentSubmit(post.id);
                          }}
                          className="h-8 rounded-full text-xs bg-white border-border"
                        />
                        <Button
                          size="sm"
                          onClick={() => handleCommentSubmit(post.id)}
                          className="h-8 w-8 rounded-full p-0 bg-primary hover:bg-primary/90 text-white shrink-0"
                        >
                          <Send className="w-3.5 h-3.5" />
                        </Button>
                      </div>
                    </div>
                  )}
                </article>
              );
            })
          )}
        </div>
        </div>

        {/* Right Sidebar Column (Desktop Only) */}
        <aside className="hidden lg:block lg:col-span-4 space-y-6 sticky top-20">
          {/* User Profile Mini Card */}
          <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs">
            <div className="flex items-center gap-3">
              <Avatar className="w-12 h-12 border-2 border-primary/20">
                <AvatarFallback className={`${currentUser.avatarColor} text-white font-bold`}>
                  {currentUser.initials}
                </AvatarFallback>
              </Avatar>
              <div className="min-w-0 flex-1">
                <div className="font-bold text-sm text-foreground truncate">
                  {currentUser.name}
                </div>
                <div className="text-xs text-muted-foreground">
                  @{currentUser.username} · {currentUser.grade}
                </div>
              </div>
              <button
                onClick={onNavigateToProfile}
                className="text-xs font-semibold text-primary hover:underline"
              >
                View
              </button>
            </div>
          </div>

          {/* Friend Requests Queue with Child Agency */}
          <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3">
            <div className="flex items-center justify-between">
              <h3 className="font-bold text-sm text-foreground">Friend Requests</h3>
              <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">
                {friendRequests.length} pending
              </span>
            </div>

            {friendRequests.length === 0 ? (
              <div className="py-2 text-center space-y-2">
                <p className="text-xs text-muted-foreground">
                  No pending requests. Your circle is up to date!
                </p>
                <button
                  type="button"
                  onClick={() => setActiveTab("friends")}
                  className="text-xs font-bold text-primary hover:underline flex items-center justify-center gap-1 mx-auto cursor-pointer"
                >
                  <UserPlus className="w-3.5 h-3.5" />
                  Find Friends
                </button>
              </div>
            ) : (
              <div className="space-y-3">
                {friendRequests.map(req => (
                  <div
                    key={req.id}
                    className="p-3 rounded-xl border border-border/80 bg-muted/10 space-y-2.5"
                  >
                    <div className="flex items-start gap-2.5">
                      <Avatar className="w-9 h-9 border border-border shrink-0">
                        <AvatarFallback className={`${req.avatarColor} text-white font-bold text-xs`}>
                          {req.initials}
                        </AvatarFallback>
                      </Avatar>
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1 text-xs font-bold text-foreground truncate">
                          <span>{req.name}</span>
                          {req.verified && (
                            <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                          )}
                        </div>
                        <div className="text-[11px] text-muted-foreground truncate">
                          {req.school}
                        </div>
                        <div className="text-[10px] text-primary/80 font-medium">
                          {req.mutual} mutual friends
                        </div>
                      </div>
                    </div>

                    {/* Agency Buttons: Accept / Decline / More */}
                    <div className="flex items-center gap-1.5 pt-1">
                      <Button
                        size="sm"
                        onClick={() => acceptFriendRequest(req.id)}
                        className="flex-1 h-7 rounded-lg text-xs bg-primary hover:bg-primary/90 text-white font-medium"
                      >
                        <Check className="w-3 h-3 mr-1" />
                        Accept
                      </Button>
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => declineFriendRequest(req.id)}
                        className="flex-1 h-7 rounded-lg text-xs border-border hover:bg-muted text-foreground font-medium"
                      >
                        <X className="w-3 h-3 mr-1" />
                        Decline
                      </Button>
                      <button
                        onClick={() => handleOpenReportFromRequest((req as any).senderId || req.id, req.name)}
                        className="p-1.5 rounded-lg border border-border hover:bg-muted text-muted-foreground"
                        title="More options (Block/Report)"
                      >
                        <MoreHorizontal className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* Quick Files Shortcut */}
          <div className="bg-white border border-border rounded-2xl p-4 shadow-2xs space-y-3">
            <div className="flex items-center justify-between">
              <h3 className="font-bold text-sm text-foreground">Recent Creations & Files</h3>
              <button
                onClick={onNavigateToFiles}
                className="text-xs font-semibold text-primary hover:underline"
              >
                See all
              </button>
            </div>

            <div className="space-y-2">
              {files.length === 0 ? (
                <p className="text-xs text-muted-foreground py-2 text-center">
                  No shared files or creations yet.
                </p>
              ) : (
                files.slice(0, 3).map(file => (
                  <div
                    key={file.id}
                    onClick={onNavigateToFiles}
                    className="flex items-center gap-2.5 p-2 rounded-xl hover:bg-muted/60 cursor-pointer transition-colors"
                  >
                    <div className="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                      <FileText className="w-4 h-4" />
                    </div>
                    <div className="min-w-0 flex-1">
                      <div className="text-xs font-semibold text-foreground truncate">
                        {file.name}
                      </div>
                      <div className="text-[10px] text-muted-foreground truncate">
                        {file.uploader} · {file.size}
                      </div>
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>

          {/* Subtle Privacy & Verification Footnote (Non-intrusive) */}
          <div className="p-3 rounded-xl bg-muted/40 border border-border text-[11px] text-muted-foreground flex items-center gap-2">
            <ShieldCheck className="w-4 h-4 text-emerald-600 shrink-0" />
            <span>Private child communication circle · Verified safe circle</span>
          </div>
        </aside>
      </div>

      {/* Report Modal */}
      <ReportUserModal
        isOpen={reportModalOpen}
        onClose={() => setReportModalOpen(false)}
        targetUserId={reportingTarget.id}
        targetUserName={reportingTarget.name}
        targetType={reportingTarget.targetType}
        targetId={reportingTarget.targetId}
        targetLabel={reportingTarget.targetLabel}
        onSubmitReport={(userId, userName, reason, notes, options) =>
          reportUser(userId, userName, reason, notes, options)
        }
      />

      {/* Create Story Modal */}
      <CreateStoryModal
        isOpen={createStoryOpen}
        onClose={() => setCreateStoryOpen(false)}
      />

      {/* Story Viewer Modal */}
      <StoryViewerModal
        isOpen={viewerOpen}
        onClose={() => setViewerOpen(false)}
        initialStoryId={viewingStoryId}
        onOpenCreateStory={() => setCreateStoryOpen(true)}
      />
    </div>
  );
}

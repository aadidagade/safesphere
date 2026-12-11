import { useState, useEffect, useRef } from "react";
import {
  X,
  ChevronLeft,
  ChevronRight,
  Heart,
  Send,
  Trash2,
  Plus,
  ShieldCheck,
  Pause,
  Play,
  Sparkles,
  Smile,
  Flag
} from "lucide-react";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useSocialState, Story, StoryItem } from "@/contexts/SocialStateContext";
import { ReportUserModal } from "./ReportUserModal";

interface StoryViewerModalProps {
  isOpen: boolean;
  onClose: () => void;
  initialStoryId?: string;
  onOpenCreateStory?: () => void;
}

const STORY_DURATION_MS = 5000;
const TICK_INTERVAL_MS = 40;
const EMOJI_REACTIONS = ["❤️", "👏", "🔥", "💯", "📚", "🙌"];

export function StoryViewerModal({
  isOpen,
  onClose,
  initialStoryId,
  onOpenCreateStory
}: StoryViewerModalProps) {
  const {
    stories,
    viewStory,
    likeStoryItem,
    deleteStoryItem,
    replyToStory,
    reportUser
  } = useSocialState();

  const [activeStoryIndex, setActiveStoryIndex] = useState(0);
  const [activeItemIndex, setActiveItemIndex] = useState(0);
  const [progress, setProgress] = useState(0);
  const [isPaused, setIsPaused] = useState(false);
  const [replyInput, setReplyInput] = useState("");
  const [floatingReaction, setFloatingReaction] = useState<string | null>(null);
  const [reportStoryOpen, setReportStoryOpen] = useState(false);

  // Initialize active story based on initialStoryId
  useEffect(() => {
    if (isOpen && initialStoryId && stories.length > 0) {
      const idx = stories.findIndex(s => s.id === initialStoryId);
      if (idx >= 0) {
        setActiveStoryIndex(idx);
        setActiveItemIndex(0);
        setProgress(0);
      }
    }
  }, [isOpen, initialStoryId, stories]);

  const currentStory: Story | undefined = stories[activeStoryIndex];
  const currentItem: StoryItem | undefined = currentStory?.items?.[activeItemIndex];

  // Mark current story as viewed when displayed
  useEffect(() => {
    if (isOpen && currentStory && currentStory.hasUnviewed) {
      viewStory(currentStory.id);
    }
  }, [isOpen, activeStoryIndex, currentStory]);

  // Handle advancing to next slide/story
  const handleNext = () => {
    if (!currentStory) return;

    if (activeItemIndex < currentStory.items.length - 1) {
      setActiveItemIndex(prev => prev + 1);
      setProgress(0);
    } else if (activeStoryIndex < stories.length - 1) {
      setActiveStoryIndex(prev => prev + 1);
      setActiveItemIndex(0);
      setProgress(0);
    } else {
      // Reached the end of all stories
      onClose();
    }
  };

  // Handle going to previous slide/story
  const handlePrev = () => {
    if (!currentStory) return;

    if (activeItemIndex > 0) {
      setActiveItemIndex(prev => prev - 1);
      setProgress(0);
    } else if (activeStoryIndex > 0) {
      const prevStory = stories[activeStoryIndex - 1];
      setActiveStoryIndex(prev => prev - 1);
      setActiveItemIndex(Math.max(0, (prevStory?.items?.length || 1) - 1));
      setProgress(0);
    }
  };

  // 5-second slide timer with tick
  useEffect(() => {
    if (!isOpen || isPaused || reportStoryOpen || !currentItem) return;

    const interval = setInterval(() => {
      setProgress(prev => {
        if (prev >= 100) return prev;
        return Math.min(100, prev + (TICK_INTERVAL_MS / STORY_DURATION_MS) * 100);
      });
    }, TICK_INTERVAL_MS);

    return () => clearInterval(interval);
  }, [isOpen, isPaused, reportStoryOpen, activeStoryIndex, activeItemIndex, currentItem, stories]);

  // Advance slide cleanly in commit phase instead of inside setProgress updater
  useEffect(() => {
    if (!isOpen || progress < 100) return;
    handleNext();
  }, [isOpen, progress]);

  // Keyboard navigation
  useEffect(() => {
    if (!isOpen) return;

    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        onClose();
      } else if (e.key === "ArrowRight" || e.key === " ") {
        handleNext();
      } else if (e.key === "ArrowLeft") {
        handlePrev();
      }
    };

    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [isOpen, activeStoryIndex, activeItemIndex, stories]);

  if (!isOpen || !currentStory || !currentItem) return null;

  const handleSendReply = (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    if (!replyInput.trim()) return;
    replyToStory(currentStory.id, replyInput.trim());
    setReplyInput("");
  };

  const handleQuickReaction = (emoji: string) => {
    setFloatingReaction(emoji);
    setTimeout(() => setFloatingReaction(null), 1200);
    replyToStory(currentStory.id, emoji);
  };

  const handleDeleteCurrent = () => {
    if (confirm("Delete this story slide?")) {
      deleteStoryItem(currentStory.id, currentItem.id);
      if (currentStory.items.length <= 1) {
        if (stories.length <= 1) {
          onClose();
        } else {
          handleNext();
        }
      } else {
        setActiveItemIndex(Math.max(0, activeItemIndex - 1));
        setProgress(0);
      }
    }
  };

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Story viewer"
      className="fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-2 sm:p-4 animate-in fade-in duration-200 select-none"
    >
      {/* Background click to close */}
      <div className="absolute inset-0" onClick={onClose} />

      {/* Floating Reaction Animation */}
      {floatingReaction && (
        <div className="absolute z-50 pointer-events-none animate-bounce text-6xl drop-shadow-2xl">
          {floatingReaction}
        </div>
      )}

      {/* Desktop Previous Button */}
      {activeStoryIndex > 0 || activeItemIndex > 0 ? (
        <button
          onClick={e => {
            e.stopPropagation();
            handlePrev();
          }}
          className="hidden md:flex absolute left-8 top-1/2 -translate-y-1/2 w-12 h-12 rounded-full bg-white/10 hover:bg-white/25 text-white items-center justify-center transition-all z-20 backdrop-blur-sm shadow-xl"
          title="Previous (Left arrow)"
        >
          <ChevronLeft className="w-6 h-6" />
        </button>
      ) : null}

      {/* Desktop Next Button */}
      {activeStoryIndex < stories.length - 1 || activeItemIndex < currentStory.items.length - 1 ? (
        <button
          onClick={e => {
            e.stopPropagation();
            handleNext();
          }}
          className="hidden md:flex absolute right-8 top-1/2 -translate-y-1/2 w-12 h-12 rounded-full bg-white/10 hover:bg-white/25 text-white items-center justify-center transition-all z-20 backdrop-blur-sm shadow-xl"
          title="Next (Right arrow)"
        >
          <ChevronRight className="w-6 h-6" />
        </button>
      ) : null}

      {/* Close button in top-right corner */}
      <button
        onClick={onClose}
        className="absolute top-4 right-4 z-30 p-2.5 rounded-full bg-black/40 hover:bg-black/60 text-white backdrop-blur-md transition-all shadow-lg"
        title="Close story (Esc)"
      >
        <X className="w-5 h-5" />
      </button>

      {/* Main Story Phone Container */}
      <div
        className="relative z-10 w-full max-w-[390px] h-[92vh] max-h-[720px] rounded-3xl overflow-hidden shadow-2xl flex flex-col justify-between"
        onMouseDown={() => setIsPaused(true)}
        onMouseUp={() => setIsPaused(false)}
        onTouchStart={() => setIsPaused(true)}
        onTouchEnd={() => setIsPaused(false)}
      >
        {/* Story Background Fill */}
        {currentItem.type === "photo" ? (
          <div className="absolute inset-0 bg-black">
            <img
              src={currentItem.content}
              alt="Story"
              className="w-full h-full object-cover"
            />
            <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-black/60" />
          </div>
        ) : (
          <div
            className={`absolute inset-0 bg-gradient-to-tr ${currentItem.backgroundGradient}`}
          />
        )}

        {/* Tap areas for mobile / quick click */}
        <div
          className="absolute inset-y-0 left-0 w-1/4 z-10 cursor-pointer"
          onClick={e => {
            e.stopPropagation();
            handlePrev();
          }}
        />
        <div
          className="absolute inset-y-0 right-0 w-1/4 z-10 cursor-pointer"
          onClick={e => {
            e.stopPropagation();
            handleNext();
          }}
        />

        {/* Top Overlay: Progress Bars + Header */}
        <div className="relative z-20 p-4 space-y-3 bg-gradient-to-b from-black/60 to-transparent">
          {/* Segmented Progress Bars */}
          <div className="flex items-center gap-1.5 w-full">
            {currentStory.items.map((it, idx) => {
              let fillPercent = 0;
              if (idx < activeItemIndex) fillPercent = 100;
              else if (idx === activeItemIndex) fillPercent = progress;
              else fillPercent = 0;

              return (
                <div
                  key={it.id || idx}
                  className="flex-1 h-1 bg-white/30 rounded-full overflow-hidden"
                >
                  <div
                    style={{ width: `${fillPercent}%` }}
                    className="h-full bg-white rounded-full transition-all duration-75"
                  />
                </div>
              );
            })}
          </div>

          {/* User Info & Controls Header */}
          <div className="flex items-center justify-between text-white">
            <div className="flex items-center gap-2.5 min-w-0">
              <Avatar className="w-10 h-10 border-2 border-white/80 ring-1 ring-black/20 shadow-md">
                <AvatarFallback className={`${currentStory.avatarColor} text-white font-bold text-sm`}>
                  {currentStory.userInitials}
                </AvatarFallback>
              </Avatar>

              <div className="min-w-0">
                <div className="flex items-center gap-1.5 font-bold text-sm truncate">
                  <span>{currentStory.userName}</span>
                  {currentStory.isSelf && (
                    <span className="text-[10px] font-bold px-1.5 py-0.2 bg-white/20 rounded-md">
                      You
                    </span>
                  )}
                  <ShieldCheck className="w-3.5 h-3.5 text-emerald-400 shrink-0" />
                </div>
                <div className="text-[11px] text-white/80 flex items-center gap-2">
                  <span>{currentItem.timeAgo || "Just now"}</span>
                  {currentStory.school && (
                    <span>· {currentStory.school}</span>
                  )}
                </div>
              </div>
            </div>

            {/* Header Right Actions */}
            <div className="flex items-center gap-1.5">
              {isPaused && (
                <span className="p-1.5 rounded-full bg-black/40 text-white/90 text-[10px] flex items-center gap-1 backdrop-blur-xs">
                  <Pause className="w-3 h-3" />
                  Paused
                </span>
              )}

              {currentStory.isSelf ? (
                <button
                  type="button"
                  onClick={e => {
                    e.stopPropagation();
                    handleDeleteCurrent();
                  }}
                  className="p-1.5 rounded-full bg-black/30 hover:bg-rose-600/80 text-white transition-colors"
                  title="Delete this slide"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              ) : (
                <button
                  type="button"
                  onClick={e => {
                    e.stopPropagation();
                    setIsPaused(true);
                    setReportStoryOpen(true);
                  }}
                  className="p-1.5 rounded-full bg-black/30 hover:bg-amber-600/90 text-white transition-colors"
                  title="Report this story"
                >
                  <Flag className="w-4 h-4" />
                </button>
              )}
            </div>
          </div>
        </div>

        {/* Center Content Slide */}
        <div className="relative z-20 flex-1 flex flex-col justify-center items-center text-center p-6 text-white overflow-hidden pointer-events-none">
          {currentItem.tag && (
            <span className="inline-block px-3 py-1 rounded-full bg-black/25 backdrop-blur-md text-xs font-bold text-white mb-4 shadow-sm border border-white/20">
              {currentItem.tag}
            </span>
          )}

          {currentItem.type === "text" ? (
            <div className="max-w-[320px] space-y-3">
              <p className="text-2xl sm:text-3xl font-black leading-snug drop-shadow-lg break-words">
                {currentItem.content}
              </p>
            </div>
          ) : (
            currentItem.caption && (
              <div className="mt-auto w-full p-3.5 bg-black/60 backdrop-blur-md rounded-2xl border border-white/10 text-xs font-semibold text-white/95 leading-relaxed text-left drop-shadow-md">
                {currentItem.caption}
              </div>
            )
          )}
        </div>

        {/* Bottom Interaction Bar */}
        <div className="relative z-20 p-4 bg-gradient-to-t from-black/80 via-black/40 to-transparent space-y-3">
          {currentStory.isSelf ? (
            /* Controls for Your Own Story */
            <div className="flex items-center justify-between gap-2 text-white">
              <div className="text-xs text-white/80 font-medium">
                Active in Circle · {currentItem.likes || 0} ❤️
              </div>
              <Button
                type="button"
                size="sm"
                onClick={e => {
                  e.stopPropagation();
                  onClose();
                  onOpenCreateStory?.();
                }}
                className="rounded-full bg-white text-foreground hover:bg-white/90 text-xs font-bold h-8 px-3.5 gap-1 shadow-md"
              >
                <Plus className="w-3.5 h-3.5 stroke-[3]" />
                Add Slide
              </Button>
            </div>
          ) : (
            /* Interaction Bar for Classmates' Stories */
            <div className="space-y-2">
              {/* Quick Emojis */}
              <div className="flex items-center justify-between px-1">
                {EMOJI_REACTIONS.map(emoji => (
                  <button
                    key={emoji}
                    type="button"
                    onClick={e => {
                      e.stopPropagation();
                      handleQuickReaction(emoji);
                    }}
                    className="text-xl hover:scale-130 transition-transform active:scale-95"
                    title={`Send ${emoji} to ${currentStory.userName}`}
                  >
                    {emoji}
                  </button>
                ))}

                {/* Like Button */}
                <button
                  type="button"
                  onClick={e => {
                    e.stopPropagation();
                    likeStoryItem(currentStory.id, currentItem.id);
                  }}
                  className={`flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold backdrop-blur-md transition-all ${
                    currentItem.isLiked
                      ? "bg-rose-500 text-white"
                      : "bg-white/20 text-white hover:bg-white/30"
                  }`}
                >
                  <Heart
                    className={`w-3.5 h-3.5 ${
                      currentItem.isLiked ? "fill-white text-white" : "text-white"
                    }`}
                  />
                  <span>{currentItem.likes || 0}</span>
                </button>
              </div>

              {/* Reply Input Form */}
              <form
                onSubmit={handleSendReply}
                className="flex items-center gap-2"
                onClick={e => e.stopPropagation()}
              >
                <Input
                  placeholder={`Reply to ${currentStory.userName.split(" ")[0]}...`}
                  value={replyInput}
                  onChange={e => setReplyInput(e.target.value)}
                  onFocus={() => setIsPaused(true)}
                  onBlur={() => setIsPaused(false)}
                  className="h-10 rounded-full bg-white/20 hover:bg-white/25 focus:bg-white text-white focus:text-foreground placeholder:text-white/70 border-white/20 text-xs px-4"
                />
                <Button
                  type="submit"
                  disabled={!replyInput.trim()}
                  size="icon"
                  className="h-10 w-10 rounded-full bg-primary hover:bg-primary/90 text-white shrink-0 shadow-md"
                >
                  <Send className="w-4 h-4" />
                </Button>
              </form>
            </div>
          )}
        </div>
      </div>

      <ReportUserModal
        isOpen={reportStoryOpen}
        onClose={() => {
          setReportStoryOpen(false);
          setIsPaused(false);
        }}
        targetUserId={currentStory.userId}
        targetUserName={currentStory.userName}
        targetType="story"
        targetId={currentItem.id}
        targetLabel="Story slide"
        onSubmitReport={(userId, userName, reason, notes, options) =>
          reportUser(userId, userName, reason, notes, options)
        }
      />
    </div>
  );
}

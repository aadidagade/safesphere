import { useState, useRef } from "react";
import { Image, FileText, Upload, Sparkles, X, UserCheck, Paperclip } from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { FileAttachment, useSocialState } from "@/contexts/SocialStateContext";

interface CreatePostModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSubmitPost: (
    content: string,
    attachment?: FileAttachment,
    asClassmate?: { name: string; username: string; initials: string; avatarColor: string }
  ) => void;
}

const TOPIC_TAGS = [
  "🎨 Art & Creativity",
  "🚀 Science & Nature",
  "📖 Books & Stories",
  "⚽ Sports & Hobbies",
  "🤖 Coding & Tech",
  "📐 Math & Logic",
  "✨ Daily Wonder",
  "💡 Ask a Question"
];

const PRESET_ATTACHMENTS: { title: string; file: FileAttachment }[] = [
  {
    title: "Geometry Proofs Notes",
    file: {
      name: "Geometry Circle Theorems.pdf",
      size: "1.4 MB",
      type: "pdf",
      course: "Math · Class 8"
    }
  },
  {
    title: "Physics Circuit Diagram",
    file: {
      name: "Ohm's Law Circuit Diagram.png",
      size: "2.3 MB",
      type: "image",
      course: "Physics Lab"
    }
  },
  {
    title: "Macbeth Act III Notes",
    file: {
      name: "Macbeth Themes & Analysis.docx",
      size: "820 KB",
      type: "doc",
      course: "English Literature"
    }
  }
];

const CLASSMATE_PRESETS = [
  { name: "Maya Sharma", username: "maya_s", initials: "MS", avatarColor: "bg-fuchsia-600" },
  { name: "Aarav Patel", username: "aarav_p", initials: "AP", avatarColor: "bg-emerald-600" },
  { name: "Sara Khan", username: "sara_k", initials: "SK", avatarColor: "bg-amber-600" }
];

export function CreatePostModal({ isOpen, onClose, onSubmitPost }: CreatePostModalProps) {
  const { currentUser } = useSocialState();
  const [content, setContent] = useState("");
  const [selectedTag, setSelectedTag] = useState<string | null>(null);
  const [selectedAttachment, setSelectedAttachment] = useState<FileAttachment | undefined>(undefined);
  const [postAsClassmate, setPostAsClassmate] = useState(false);
  const [selectedClassmate, setSelectedClassmate] = useState(CLASSMATE_PRESETS[0]);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const fileInputRef = useRef<HTMLInputElement>(null);

  const handleRealFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    // Determine type
    let type: "pdf" | "image" | "doc" | "ppt" = "doc";
    const ext = file.name.split(".").pop()?.toLowerCase();
    if (ext === "pdf") type = "pdf";
    else if (["png", "jpg", "jpeg", "webp", "gif"].includes(ext || "")) type = "image";
    else if (["ppt", "pptx"].includes(ext || "")) type = "ppt";

    // Format human-readable size
    let formattedSize = "1.0 MB";
    if (file.size < 1024 * 1024) {
      formattedSize = Math.max(1, Math.round(file.size / 1024)) + " KB";
    } else {
      formattedSize = (file.size / (1024 * 1024)).toFixed(1) + " MB";
    }

    setSelectedAttachment({
      name: file.name,
      size: formattedSize,
      type,
      course: selectedTag || "Class 8 Study Material",
      mimeType: file.type || undefined,
      localFile: file
    });

    // Reset input
    e.target.value = "";
  };

  const handlePost = (e: React.FormEvent) => {
    e.preventDefault();
    if (!content.trim() && !selectedAttachment) return;

    setIsSubmitting(true);
    try {
      const finalContent = selectedTag && !content.includes(selectedTag)
        ? `[${selectedTag}] ${content.trim()}`
        : content.trim();

      onSubmitPost(
        finalContent,
        selectedAttachment,
        postAsClassmate ? selectedClassmate : undefined
      );

      // Reset form
      setContent("");
      setSelectedTag(null);
      setSelectedAttachment(undefined);
      setPostAsClassmate(false);
      onClose();
    } finally {
      setIsSubmitting(false);
    }
  };

  const authorDisplay = postAsClassmate ? selectedClassmate : currentUser;

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent className="sm:max-w-lg p-6 rounded-3xl bg-white border-border shadow-2xl max-h-[90vh] overflow-y-auto">
        <DialogHeader className="text-left">
          <DialogTitle className="text-xl font-extrabold text-foreground flex items-center justify-between">
            <span className="flex items-center gap-2">
              <Sparkles className="w-5 h-5 text-primary" />
              Create Post or Share Creation
            </span>
          </DialogTitle>
        </DialogHeader>

        {/* Hidden native file input */}
        <input
          type="file"
          ref={fileInputRef}
          onChange={handleRealFileUpload}
          accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.txt,.md,.doc,.docx,.ppt,.pptx"
          className="hidden"
        />

        <form onSubmit={handlePost} className="space-y-4 pt-1">
          {/* Active Author Banner */}
          <div className="flex items-center justify-between p-2.5 rounded-2xl bg-muted/40 border border-border/80">
            <div className="flex items-center gap-2.5">
              <div
                className={`w-8 h-8 rounded-full ${authorDisplay.avatarColor || "bg-indigo-600"} text-white font-bold text-xs flex items-center justify-center`}
              >
                {authorDisplay.initials || "ME"}
              </div>
              <div>
                <div className="text-xs font-bold text-foreground">
                  {authorDisplay.name || "Child"}
                  {postAsClassmate && (
                    <span className="ml-1.5 text-[10px] bg-primary/10 text-primary px-1.5 py-0.5 rounded-md font-medium">
                      Simulated Friend
                    </span>
                  )}
                </div>
                <div className="text-[10px] text-muted-foreground">
                  Posting to SafeSphere Circle · Visible to verified friends
                </div>
              </div>
            </div>
          </div>

          {/* Topic Tags */}
          <div className="space-y-1.5">
            <label className="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">
              Topic Tag
            </label>
            <div className="flex flex-wrap gap-1.5">
              {TOPIC_TAGS.map(tag => (
                <button
                  key={tag}
                  type="button"
                  onClick={() => setSelectedTag(selectedTag === tag ? null : tag)}
                  className={`text-xs px-2.5 py-1 rounded-full border transition-all ${
                    selectedTag === tag
                      ? "bg-primary text-white border-primary font-bold shadow-2xs"
                      : "bg-muted/30 text-muted-foreground border-border hover:bg-muted/70 hover:text-foreground"
                  }`}
                >
                  {tag}
                </button>
              ))}
            </div>
          </div>

          {/* Content Textarea */}
          <div className="space-y-1 relative">
            <Textarea
              placeholder="What are you working on or creating today? Share a drawing, hobby, book, question, or thought..."
              value={content}
              onChange={e => setContent(e.target.value)}
              rows={4}
              maxLength={500}
              className="resize-none rounded-2xl border-border focus-visible:ring-primary text-sm p-3.5"
            />
            <div className="text-[10px] text-muted-foreground text-right pr-2">
              {content.length}/500
            </div>
          </div>

          {/* Active Attachment Pill (if chosen) */}
          {selectedAttachment && (
            <div className="flex items-center justify-between p-3 rounded-2xl border border-primary/40 bg-primary/5 shadow-2xs">
              <div className="flex items-center gap-2.5 min-w-0">
                <div className="w-9 h-9 rounded-xl bg-primary text-white flex items-center justify-center font-bold text-xs uppercase shrink-0">
                  {selectedAttachment.type}
                </div>
                <div className="min-w-0">
                  <div className="text-xs font-bold text-foreground truncate">
                    {selectedAttachment.name}
                  </div>
                  <div className="text-[10px] text-muted-foreground">
                    {selectedAttachment.course} · {selectedAttachment.size}
                  </div>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setSelectedAttachment(undefined)}
                className="p-1 rounded-lg text-muted-foreground hover:text-rose-600 hover:bg-rose-50 transition-colors"
                title="Remove attachment"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
          )}

          {/* Attach Study Material Options */}
          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <label className="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">
                Attach File or Creation
              </label>
              <button
                type="button"
                onClick={() => fileInputRef.current?.click()}
                className="text-xs font-bold text-primary hover:underline flex items-center gap-1"
              >
                <Upload className="w-3.5 h-3.5" />
                Upload from computer
              </button>
            </div>

            {/* Quick Templates */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
              {PRESET_ATTACHMENTS.map(item => (
                <button
                  key={item.title}
                  type="button"
                  onClick={() => setSelectedAttachment(item.file)}
                  className={`p-2 rounded-xl border text-left transition-all flex items-center gap-2 ${
                    selectedAttachment?.name === item.file.name
                      ? "border-primary bg-primary/10 shadow-2xs"
                      : "border-border/80 bg-muted/20 hover:bg-muted/50"
                  }`}
                >
                  <div className="w-7 h-7 rounded-lg bg-white border border-border/80 flex items-center justify-center text-primary shrink-0">
                    {item.file.type === "pdf" ? (
                      <FileText className="w-3.5 h-3.5 text-rose-500" />
                    ) : item.file.type === "image" ? (
                      <Image className="w-3.5 h-3.5 text-blue-500" />
                    ) : (
                      <Paperclip className="w-3.5 h-3.5 text-indigo-500" />
                    )}
                  </div>
                  <div className="min-w-0 flex-1">
                    <div className="text-[11px] font-bold text-foreground truncate">
                      {item.title}
                    </div>
                    <div className="text-[9px] text-muted-foreground truncate">
                      {item.file.type.toUpperCase()} · {item.file.size}
                    </div>
                  </div>
                </button>
              ))}
            </div>
          </div>

          {/* Multi-User Testing Option: Post as Classmate */}
          <div className="p-3 rounded-2xl bg-muted/40 border border-border/80 space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-xs font-bold text-foreground flex items-center gap-1.5">
                <UserCheck className="w-3.5 h-3.5 text-primary" />
                Simulate Friend Post
              </span>
              <input
                type="checkbox"
                id="postAsClassmate"
                checked={postAsClassmate}
                onChange={e => setPostAsClassmate(e.target.checked)}
                className="w-4 h-4 rounded-md text-primary accent-primary cursor-pointer"
              />
            </div>
            {postAsClassmate && (
              <div className="grid grid-cols-3 gap-1.5 pt-1">
                {CLASSMATE_PRESETS.map(cm => (
                  <button
                    key={cm.username}
                    type="button"
                    onClick={() => setSelectedClassmate(cm)}
                    className={`p-1.5 rounded-xl border text-center transition-all ${
                      selectedClassmate.username === cm.username
                        ? "border-primary bg-white shadow-2xs font-bold text-primary"
                        : "border-border bg-white/50 text-muted-foreground text-xs"
                    }`}
                  >
                    <div className="text-xs font-semibold truncate">{cm.name}</div>
                    <div className="text-[10px] opacity-70">@{cm.username}</div>
                  </button>
                ))}
              </div>
            )}
          </div>

          <DialogFooter className="flex flex-row justify-end gap-2 pt-3 border-t border-border">
            <Button
              type="button"
              variant="outline"
              onClick={onClose}
              disabled={isSubmitting}
              className="rounded-xl border-border hover:bg-muted px-4"
            >
              Cancel
            </Button>
            <Button
              type="submit"
              disabled={(!content.trim() && !selectedAttachment) || isSubmitting}
              className="rounded-xl bg-primary hover:bg-primary/90 text-white font-bold px-5"
            >
              <Sparkles className="w-4 h-4 mr-1.5" />
              {isSubmitting ? "Posting..." : "Post to Circle"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

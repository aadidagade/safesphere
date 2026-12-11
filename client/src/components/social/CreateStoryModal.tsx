import { useState, useRef } from "react";
import {
  Sparkles,
  Image as ImageIcon,
  Type,
  Upload,
  Check,
  X,
  BookOpen,
  Atom,
  Binary,
  Compass,
  ShieldCheck
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { Input } from "@/components/ui/input";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { useSocialState } from "@/contexts/SocialStateContext";

interface CreateStoryModalProps {
  isOpen: boolean;
  onClose: () => void;
}

const GRADIENTS = [
  {
    id: "purple-indigo",
    label: "Purple Dusk",
    class: "from-indigo-600 via-purple-600 to-pink-500",
    previewBg: "linear-gradient(135deg, #4f46e5 0%, #9333ea 50%, #ec4899 100%)"
  },
  {
    id: "sunset-amber",
    label: "Sunset Glow",
    class: "from-rose-500 via-amber-500 to-yellow-400",
    previewBg: "linear-gradient(135deg, #f43f5e 0%, #f59e0b 50%, #facc15 100%)"
  },
  {
    id: "emerald-teal",
    label: "Emerald Mint",
    class: "from-emerald-600 via-teal-600 to-cyan-500",
    previewBg: "linear-gradient(135deg, #059669 0%, #0d9488 50%, #06b6d4 100%)"
  },
  {
    id: "neon-fuchsia",
    label: "Neon Vibe",
    class: "from-fuchsia-600 via-pink-600 to-rose-500",
    previewBg: "linear-gradient(135deg, #c026d3 0%, #db2777 50%, #f43f5e 100%)"
  },
  {
    id: "ocean-blue",
    label: "Deep Ocean",
    class: "from-blue-600 via-indigo-700 to-violet-800",
    previewBg: "linear-gradient(135deg, #2563eb 0%, #4338ca 50%, #5b21b6 100%)"
  },
  {
    id: "midnight-dark",
    label: "Midnight Space",
    class: "from-slate-900 via-purple-950 to-indigo-950",
    previewBg: "linear-gradient(135deg, #0f172a 0%, #3b0764 50%, #1e1b4b 100%)"
  }
];

const TAGS = [
  "🎨 Creative Art",
  "🚀 Science Wonder",
  "📖 Reading & Story",
  "⚽ Sports & Fun",
  "🤖 Coding & Tech",
  "🎯 Daily Goal",
  "✨ Thought"
];

// Academic diagram presets (educational safe images)
const PRESET_DIAGRAMS = [
  {
    title: "Geometry Proofs",
    url: "https://images.unsplash.com/photo-1635070041078-e363dbe005cb?auto=format&fit=crop&w=800&q=80",
    caption: "Working on circle theorems & coordinate geometry formulas 📐",
    tag: "📐 Math Notes"
  },
  {
    title: "Physics Circuit",
    url: "https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=800&q=80",
    caption: "Completed the robotics exhibition sensor circuit wiring! ⚡",
    tag: "🔬 Science Project"
  },
  {
    title: "Astronomy Notes",
    url: "https://images.unsplash.com/photo-1451187580459-43490279c0fa?auto=format&fit=crop&w=800&q=80",
    caption: "Solar system revision summary for science quiz tomorrow 🪐",
    tag: "📚 Study Revision"
  },
  {
    title: "Literature Reading",
    url: "https://images.unsplash.com/photo-1456513080510-7bf3a84b82f8?auto=format&fit=crop&w=800&q=80",
    caption: "Summarizing Macbeth Act III scene 2 character motives 📖",
    tag: "📝 Homework Help"
  }
];

export function CreateStoryModal({ isOpen, onClose }: CreateStoryModalProps) {
  const { currentUser, addStory } = useSocialState();
  const fileInputRef = useRef<HTMLInputElement>(null);

  const [mode, setMode] = useState<"text" | "photo">("text");
  const [textContent, setTextContent] = useState("");
  const [selectedGradient, setSelectedGradient] = useState(GRADIENTS[0]);
  const [selectedTag, setSelectedTag] = useState(TAGS[0]);
  const [photoUrl, setPhotoUrl] = useState<string>("");
  const [caption, setCaption] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleImageFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (file.size > 5 * 1024 * 1024) {
      alert("Please choose an image under 5MB.");
      return;
    }

    const reader = new FileReader();
    reader.onload = evt => {
      if (typeof evt.target?.result === "string") {
        setPhotoUrl(evt.target.result);
      }
    };
    reader.readAsDataURL(file);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (mode === "text" && !textContent.trim()) return;
    if (mode === "photo" && !photoUrl.trim()) return;

    setIsSubmitting(true);

    try {
      addStory({
        type: mode,
        content: mode === "text" ? textContent.trim() : photoUrl,
        caption: mode === "photo" ? caption.trim() : undefined,
        backgroundGradient: selectedGradient.class,
        tag: selectedTag
      });

      // Reset form
      setTextContent("");
      setPhotoUrl("");
      setCaption("");
      onClose();
    } finally {
      setIsSubmitting(false);
    }
  };

  const authorDisplay = currentUser;

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent className="sm:max-w-2xl max-h-[calc(100dvh-2rem)] p-0 rounded-3xl bg-white border-border shadow-2xl flex flex-col overflow-hidden gap-0">
        <DialogHeader className="text-left px-5 sm:px-6 pt-5 pb-3.5 pr-12 border-b border-border shrink-0 space-y-3">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div className="flex items-center gap-2.5">
              <div className="w-8 h-8 rounded-xl bg-gradient-to-tr from-indigo-500 to-pink-500 text-white flex items-center justify-center shadow-xs shrink-0">
                <Sparkles className="w-4 h-4 fill-white/20" />
              </div>
              <div>
                <DialogTitle className="text-lg font-black text-foreground">
                  Share a Daily Story
                </DialogTitle>
                <DialogDescription className="text-xs text-muted-foreground">
                  Visible to your verified safe circle for 24 hours.
                </DialogDescription>
              </div>
            </div>

            {/* Mode Toggle */}
            <div className="grid grid-cols-2 sm:flex items-center gap-1 p-1 bg-muted/60 rounded-xl border border-border self-start sm:self-auto w-full sm:w-auto">
              <button
                type="button"
                onClick={() => setMode("text")}
                className={`flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold whitespace-nowrap transition-all ${
                  mode === "text"
                    ? "bg-white text-primary shadow-xs"
                    : "text-muted-foreground hover:text-foreground"
                }`}
              >
                <Type className="w-3.5 h-3.5 shrink-0" />
                <span>Text Note</span>
              </button>
              <button
                type="button"
                onClick={() => setMode("photo")}
                className={`flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold whitespace-nowrap transition-all ${
                  mode === "photo"
                    ? "bg-white text-primary shadow-xs"
                    : "text-muted-foreground hover:text-foreground"
                }`}
              >
                <ImageIcon className="w-3.5 h-3.5 shrink-0" />
                <span>Photo / Diagram</span>
              </button>
            </div>
          </div>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="flex flex-col flex-1 min-h-0">
          <div className="flex-1 min-h-0 overflow-y-auto px-5 sm:px-6 py-4 space-y-5">
          <div className="grid grid-cols-1 md:grid-cols-12 gap-5 items-start">
            {/* Left Column: Form Controls */}
            <div className="md:col-span-7 space-y-4">
              {/* Subject Tag Selector */}
              <div className="space-y-1.5">
                <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                  Select Topic Tag
                </label>
                <div className="flex flex-wrap gap-1.5">
                  {TAGS.map(tag => (
                    <button
                      key={tag}
                      type="button"
                      onClick={() => setSelectedTag(tag)}
                      className={`text-xs px-2.5 py-1 rounded-full font-medium transition-all ${
                        selectedTag === tag
                          ? "bg-primary text-white shadow-2xs font-bold"
                          : "bg-muted/60 text-muted-foreground hover:bg-muted"
                      }`}
                    >
                      {tag}
                    </button>
                  ))}
                </div>
              </div>

              {/* Text Mode Controls */}
              {mode === "text" && (
                <div className="space-y-3">
                  <div className="space-y-1.5">
                    <div className="flex items-center justify-between">
                      <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                        Story Message
                      </label>
                      <span className="text-[11px] text-muted-foreground font-mono">
                        {textContent.length}/220
                      </span>
                    </div>
                    <Textarea
                      placeholder="Share a fun update, hobby progress, drawing, or thought for your friends... ✨"
                      value={textContent}
                      onChange={e => setTextContent(e.target.value.slice(0, 220))}
                      rows={4}
                      className="resize-none rounded-2xl border-border text-sm p-3 focus-visible:ring-primary"
                    />
                  </div>

                  {/* Gradient Themes */}
                  <div className="space-y-1.5">
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                      Background Theme
                    </label>
                    <div className="grid grid-cols-6 gap-2">
                      {GRADIENTS.map(grad => (
                        <button
                          key={grad.id}
                          type="button"
                          onClick={() => setSelectedGradient(grad)}
                          style={{ background: grad.previewBg }}
                          className={`h-9 rounded-xl transition-transform hover:scale-105 flex items-center justify-center shadow-2xs ${
                            selectedGradient.id === grad.id
                              ? "ring-2 ring-primary ring-offset-2 scale-105"
                              : "opacity-80 hover:opacity-100"
                          }`}
                          title={grad.label}
                        >
                          {selectedGradient.id === grad.id && (
                            <Check className="w-4 h-4 text-white drop-shadow-sm stroke-[3]" />
                          )}
                        </button>
                      ))}
                    </div>
                  </div>
                </div>
              )}

              {/* Photo Mode Controls */}
              {mode === "photo" && (
                <div className="space-y-3">
                  {/* File Upload Trigger */}
                  <input
                    ref={fileInputRef}
                    type="file"
                    accept="image/*"
                    onChange={handleImageFileChange}
                    className="hidden"
                  />

                  <div
                    onClick={() => fileInputRef.current?.click()}
                    className="border-2 border-dashed border-border rounded-2xl p-4 text-center cursor-pointer hover:border-primary/50 hover:bg-muted/20 transition-all space-y-1.5"
                  >
                    <div className="w-10 h-10 rounded-xl bg-primary/10 text-primary mx-auto flex items-center justify-center">
                      <Upload className="w-5 h-5" />
                    </div>
                    <div className="text-xs font-bold text-foreground">
                      Click to upload image or photo
                    </div>
                    <div className="text-[11px] text-muted-foreground">
                      Supports JPG, PNG, WebP up to 5MB
                    </div>
                  </div>

                  {/* Academic Presets */}
                  <div className="space-y-1.5">
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                      Or Choose Study Diagram Preset
                    </label>
                    <div className="grid grid-cols-2 gap-2">
                      {PRESET_DIAGRAMS.map(preset => (
                        <button
                          key={preset.title}
                          type="button"
                          onClick={() => {
                            setPhotoUrl(preset.url);
                            setCaption(preset.caption);
                            setSelectedTag(preset.tag);
                          }}
                          className={`p-2 rounded-xl border text-left flex items-center gap-2 transition-all ${
                            photoUrl === preset.url
                              ? "border-primary bg-primary/5 shadow-2xs"
                              : "border-border hover:bg-muted/40"
                          }`}
                        >
                          <img
                            src={preset.url}
                            alt={preset.title}
                            className="w-8 h-8 rounded-lg object-cover"
                          />
                          <div className="min-w-0 flex-1">
                            <div className="text-xs font-bold text-foreground truncate">
                              {preset.title}
                            </div>
                            <div className="text-[10px] text-muted-foreground truncate">
                              {preset.tag}
                            </div>
                          </div>
                        </button>
                      ))}
                    </div>
                  </div>

                  {/* Optional Caption */}
                  <div className="space-y-1">
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                      Caption (Optional)
                    </label>
                    <Input
                      placeholder="Add a caption or notes for your friends..."
                      value={caption}
                      onChange={e => setCaption(e.target.value)}
                      className="h-9 text-xs rounded-xl"
                    />
                  </div>
                </div>
              )}
            </div>

            {/* Right Column: Live Card Preview */}
            <div className="md:col-span-5 flex flex-col items-center">
              <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider self-start mb-2">
                Live Story Preview
              </label>

              {/* Story Phone Card Preview */}
              <div
                className={`w-full max-w-[240px] aspect-[9/15] rounded-3xl p-4 flex flex-col justify-between shadow-xl text-white relative overflow-hidden transition-all bg-gradient-to-tr ${
                  selectedGradient.class
                }`}
              >
                {/* Background Image if photo mode */}
                {mode === "photo" && photoUrl && (
                  <>
                    <img
                      src={photoUrl}
                      alt="Story preview"
                      className="absolute inset-0 w-full h-full object-cover"
                    />
                    <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-black/40" />
                  </>
                )}

                {/* Progress bar fake */}
                <div className="relative z-10 w-full h-1 bg-white/30 rounded-full overflow-hidden">
                  <div className="h-full bg-white rounded-full w-2/3" />
                </div>

                {/* Top User Info */}
                <div className="relative z-10 flex items-center gap-2 pt-2">
                  <Avatar className="w-8 h-8 border border-white/50 ring-1 ring-white/30">
                    <AvatarFallback className={`${authorDisplay.avatarColor} text-white font-bold text-xs`}>
                      {authorDisplay.initials || "ST"}
                    </AvatarFallback>
                  </Avatar>
                  <div className="min-w-0 flex-1">
                    <div className="text-xs font-bold truncate flex items-center gap-1">
                      <span>{authorDisplay.name || "Child"}</span>
                      <ShieldCheck className="w-3 h-3 text-emerald-400 shrink-0" />
                    </div>
                    <div className="text-[10px] text-white/80">Just now</div>
                  </div>
                </div>

                {/* Content Center */}
                <div className="relative z-10 my-auto text-center px-1">
                  <span className="inline-block px-2.5 py-0.5 rounded-full bg-white/20 backdrop-blur-md text-[10px] font-bold text-white mb-2 shadow-2xs border border-white/20">
                    {selectedTag}
                  </span>

                  {mode === "text" ? (
                    <p className="text-sm font-extrabold leading-snug drop-shadow-md break-words">
                      {textContent.trim() || "Your study thought or question will appear here ✨"}
                    </p>
                  ) : (
                    caption && (
                      <p className="text-xs font-bold bg-black/40 backdrop-blur-xs p-2 rounded-xl text-white mt-auto">
                        {caption}
                      </p>
                    )
                  )}
                </div>

                {/* Footer preview note */}
                <div className="relative z-10 pt-2 border-t border-white/20 flex items-center justify-between text-[10px] text-white/80">
                  <span>SafeSphere Circle</span>
                  <span>❤️ 0</span>
                </div>
              </div>
            </div>
          </div>
          </div>

          <DialogFooter className="flex flex-col sm:flex-row items-center justify-between gap-2.5 px-5 sm:px-6 py-3.5 border-t border-border bg-white shrink-0">
            <div className="text-[11px] text-muted-foreground flex items-center gap-1.5 self-start sm:self-auto">
              <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
              <span>SafeSphere Protected · No external contact</span>
            </div>

            <div className="flex items-center gap-2 w-full sm:w-auto">
              <Button
                type="button"
                variant="outline"
                onClick={onClose}
                className="flex-1 sm:flex-none rounded-xl text-xs h-9 px-4 border-border"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={isSubmitting || (mode === "text" && !textContent.trim()) || (mode === "photo" && !photoUrl)}
                className="flex-1 sm:flex-none rounded-xl text-xs h-9 px-5 bg-gradient-to-r from-indigo-600 to-pink-600 hover:from-indigo-700 hover:to-pink-700 text-white font-bold shadow-xs gap-1.5"
              >
                <Sparkles className="w-3.5 h-3.5" />
                <span>Share Story</span>
              </Button>
            </div>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

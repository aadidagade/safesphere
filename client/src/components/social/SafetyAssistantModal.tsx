import { useEffect, useState } from "react";
import {
  Bot,
  Send,
  RotateCcw,
  ShieldAlert,
  Flag,
  AlertTriangle,
  Sparkles,
  Info,
  X
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogDescription
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  fetchSafetyAssistantWithPhp,
  sendSafetyAssistantMessageWithPhp,
  resetSafetyAssistantWithPhp,
  SafetyAssistantStateDto
} from "@/services/api";

interface SafetyAssistantModalProps {
  isOpen: boolean;
  onClose: () => void;
  onOpenSos: () => void;
  onOpenReport?: () => void;
}

interface LocalTurn {
  id: string;
  role: "child" | "assistant";
  content: string;
  highRisk?: boolean;
}

export function SafetyAssistantModal({
  isOpen,
  onClose,
  onOpenSos,
  onOpenReport
}: SafetyAssistantModalProps) {
  const [state, setState] = useState<SafetyAssistantStateDto | null>(null);
  const [turns, setTurns] = useState<LocalTurn[]>([]);
  const [input, setInput] = useState("");
  const [isLoading, setIsLoading] = useState(false);
  const [isSending, setIsSending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    let active = true;
    setIsLoading(true);
    setError(null);
    void fetchSafetyAssistantWithPhp()
      .then(res => {
        if (!active) return;
        setState(res);
        setTurns(
          (res.messages || []).map(m => ({
            id: m.id,
            role: m.role,
            content: m.content,
            highRisk: Boolean(m.riskFlag)
          }))
        );
      })
      .catch((err: any) => {
        if (active) setError(err?.message || "Unable to load Safety Assistant.");
      })
      .finally(() => {
        if (active) setIsLoading(false);
      });
    return () => {
      active = false;
    };
  }, [isOpen]);

  const handleAsk = async (questionText?: string) => {
    const text = (questionText ?? input).trim();
    if (!text || isSending) return;
    setError(null);
    setIsSending(true);
    if (!questionText) setInput("");

    const tempId = `local_${Date.now()}`;
    setTurns(prev => [...prev, { id: tempId, role: "child", content: text }]);

    try {
      const res = await sendSafetyAssistantMessageWithPhp(text);
      setTurns(prev => [
        ...prev,
        {
          id: `ast_${Date.now()}`,
          role: "assistant",
          content: res.reply,
          highRisk: res.highRisk
        }
      ]);
    } catch (err: any) {
      setError(err?.message || "Could not get a response. Please try again.");
    } finally {
      setIsSending(false);
    }
  };

  const handleReset = async () => {
    if (isSending) return;
    setError(null);
    try {
      const fresh = await resetSafetyAssistantWithPhp();
      setState(fresh);
      setTurns([]);
    } catch (err: any) {
      setError(err?.message || "Could not reset conversation.");
    }
  };

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent
        showCloseButton={false}
        className="sm:max-w-lg p-0 rounded-3xl bg-white border-border shadow-2xl overflow-hidden max-h-[90dvh] flex flex-col gap-0"
      >
        <div className="bg-gradient-to-r from-indigo-900 via-indigo-800 to-primary p-5 text-white shrink-0 relative">
          <button
            type="button"
            onClick={onClose}
            aria-label="Close safety assistant"
            className="absolute top-4 right-4 p-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white transition-colors"
          >
            <X className="w-4 h-4" />
          </button>
          <div className="flex items-center gap-3 pr-8">
            <div className="w-10 h-10 rounded-2xl bg-white/10 border border-white/20 flex items-center justify-center shrink-0">
              <Bot className="w-5 h-5 text-amber-300" />
            </div>
            <div>
              <span className="text-[10px] font-extrabold uppercase tracking-widest text-amber-300 flex items-center gap-1">
                <Sparkles className="w-3 h-3" /> SafeSphere Guide
              </span>
              <DialogTitle className="text-lg font-black text-white">
                AI Safety Assistant
              </DialogTitle>
            </div>
          </div>
          <DialogDescription className="text-indigo-100 text-[11px] mt-2 leading-relaxed">
            {state?.disclaimer ||
              "Automated online-safety guide — not a human, therapist, or emergency service."}
          </DialogDescription>
        </div>

        <div className="flex-1 min-h-0 overflow-y-auto p-4 sm:p-5 space-y-3 bg-muted/15">
          {state && !state.assistantEnabled && (
            <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2">
              <Info className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
              <div>
                <div className="font-bold">{state.statusLabel}</div>
                <div className="text-[11px] mt-0.5">
                  AI responses are disabled pending safety review. You can still ask a safety question for built-in support shortcuts or use SOS &amp; Report below.
                </div>
              </div>
            </div>
          )}

          {isLoading ? (
            <div className="text-xs text-muted-foreground text-center py-6">Loading Safety Assistant...</div>
          ) : turns.length === 0 ? (
            <div className="space-y-2.5">
              <div className="text-xs font-bold text-foreground">Suggested Safety Questions</div>
              <div className="flex flex-wrap gap-2">
                {(state?.suggestedQuestions || []).map((q, idx) => (
                  <button
                    key={idx}
                    type="button"
                    onClick={() => void handleAsk(q)}
                    className="text-left text-xs px-3 py-2 rounded-xl bg-white border border-border hover:border-primary/50 hover:bg-indigo-50/40 text-foreground transition-colors"
                  >
                    {q}
                  </button>
                ))}
              </div>
            </div>
          ) : (
            <div className="space-y-2.5">
              {turns.map(t => (
                <div
                  key={t.id}
                  className={`flex ${t.role === "child" ? "justify-end" : "justify-start"}`}
                >
                  <div
                    className={`max-w-[85%] rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-wrap ${
                      t.role === "child"
                        ? "bg-primary text-white rounded-br-xs"
                        : t.highRisk
                        ? "bg-rose-50 border border-rose-200 text-rose-950 rounded-bl-xs"
                        : "bg-white border border-border text-foreground rounded-bl-xs shadow-2xs"
                    }`}
                  >
                    {t.content}
                  </div>
                </div>
              ))}
            </div>
          )}

          {error && (
            <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
              {error}
            </div>
          )}
        </div>

        {/* Safety Shortcuts + Composer */}
        <div className="p-3.5 border-t border-border bg-white space-y-2.5 shrink-0">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex flex-wrap items-center gap-1.5">
              <Button
                type="button"
                size="sm"
                onClick={() => {
                  onClose();
                  onOpenSos();
                }}
                className="h-7 px-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold"
              >
                <AlertTriangle className="w-3 h-3 mr-1" />
                Emergency SOS
              </Button>
              {onOpenReport && (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    onClose();
                    onOpenReport();
                  }}
                  className="h-7 px-2.5 rounded-lg border-amber-300 text-amber-900 text-[11px] font-semibold"
                >
                  <Flag className="w-3 h-3 mr-1" />
                  Report
                </Button>
              )}
            </div>
            <button
              type="button"
              onClick={() => void handleReset()}
              className="text-[11px] font-semibold text-muted-foreground hover:text-foreground inline-flex items-center gap-1"
            >
              <RotateCcw className="w-3 h-3" />
              Reset Chat
            </button>
          </div>

          <div className="flex items-center gap-2">
            <Input
              value={input}
              onChange={e => setInput(e.target.value)}
              onKeyDown={e => {
                if (e.key === "Enter") void handleAsk();
              }}
              maxLength={1000}
              placeholder="Ask an online safety question..."
              className="h-9 rounded-full text-xs"
            />
            <Button
              type="button"
              size="icon"
              disabled={!input.trim() || isSending}
              onClick={() => void handleAsk()}
              className="w-9 h-9 rounded-full bg-primary text-white shrink-0"
              aria-label="Send safety question"
            >
              <Send className="w-4 h-4" />
            </Button>
          </div>

          <div className="text-[10px] text-muted-foreground flex items-center gap-1">
            <ShieldAlert className="w-3 h-3 text-primary shrink-0" />
            <span>{state?.retentionPolicy || "Not used for AI model training."}</span>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

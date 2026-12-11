import { useState } from "react";
import {
  ShieldAlert,
  AlertTriangle,
  Flag,
  Ban,
  Phone,
  HelpCircle,
  Lock,
  HeartHandshake,
  CheckCircle2,
  ChevronRight,
  Sparkles,
  X
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { useSocialState } from "@/contexts/SocialStateContext";
import { toast } from "sonner";
import { SafetyAssistantModal } from "./SafetyAssistantModal";

interface ChildSafetyHubModalProps {
  isOpen: boolean;
  onClose: () => void;
  partnerName?: string;
  partnerId?: string;
  onTriggerSos: () => void;
  onOpenReport?: () => void;
  onBlockUser?: () => void;
}

export function ChildSafetyHubModal({
  isOpen,
  onClose,
  partnerName,
  partnerId,
  onTriggerSos,
  onOpenReport,
  onBlockUser
}: ChildSafetyHubModalProps) {
  const { emergencyContacts } = useSocialState();
  const [activeTab, setActiveTab] = useState<"actions" | "helplines" | "tips">("actions");
  const [assistantOpen, setAssistantOpen] = useState(false);

  const primaryContact = emergencyContacts.find(c => c.isPrimary) || emergencyContacts[0];
  const hasPartnerContext = Boolean(partnerId && partnerName);

  return (
    <Dialog open={isOpen} onOpenChange={onClose}>
      <DialogContent
        showCloseButton={false}
        className="sm:max-w-lg p-0 rounded-3xl bg-white border-border shadow-2xl overflow-hidden max-h-[90dvh] flex flex-col gap-0"
      >
        {/* Header Banner */}
        <div className="bg-gradient-to-r from-indigo-900 via-indigo-800 to-primary p-5 sm:p-6 text-white shrink-0 relative">
          <button
            type="button"
            onClick={onClose}
            aria-label="Close safety hub"
            className="absolute top-4 right-4 p-1.5 rounded-full bg-white/15 hover:bg-white/25 text-white transition-colors"
          >
            <X className="w-4 h-4" />
          </button>

          <div className="flex items-center justify-between pr-8">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-white/10 backdrop-blur-md border border-white/20 flex items-center justify-center text-white shadow-inner shrink-0">
                <ShieldAlert className="w-5 h-5 sm:w-6 sm:h-6 text-amber-300" />
              </div>
              <div>
                <span className="text-[11px] font-extrabold uppercase tracking-widest text-amber-300 flex items-center gap-1">
                  <Sparkles className="w-3 h-3 inline" /> SafeSphere Student Shield
                </span>
                <DialogTitle className="text-lg sm:text-xl font-black text-white tracking-tight">
                  Safety & Support Hub
                </DialogTitle>
              </div>
            </div>
          </div>
          <DialogDescription className="text-indigo-100 text-xs mt-2 leading-relaxed">
            {hasPartnerContext ? (
              <>
                Everything you need to stay safe, get help, or handle uncomfortable situations in your chat with{" "}
                <strong>{partnerName}</strong>.
              </>
            ) : (
              "Quick emergency SOS, trusted guardian helplines, and safety tools whenever you need help."
            )}
          </DialogDescription>

          {/* Quick Hub Navigation Pills */}
          <div className="grid grid-cols-3 gap-1.5 p-1 bg-black/20 backdrop-blur-md rounded-xl mt-4 border border-white/10">
            <button
              onClick={() => setActiveTab("actions")}
              className={`py-1.5 text-xs font-bold rounded-lg transition-all ${
                activeTab === "actions"
                  ? "bg-white text-indigo-950 shadow-xs"
                  : "text-white/80 hover:text-white"
              }`}
            >
              Safety Actions
            </button>
            <button
              onClick={() => setActiveTab("helplines")}
              className={`py-1.5 text-xs font-bold rounded-lg transition-all ${
                activeTab === "helplines"
                  ? "bg-white text-indigo-950 shadow-xs"
                  : "text-white/80 hover:text-white"
              }`}
            >
              Helplines & Calls
            </button>
            <button
              onClick={() => setActiveTab("tips")}
              className={`py-1.5 text-xs font-bold rounded-lg transition-all ${
                activeTab === "tips"
                  ? "bg-white text-indigo-950 shadow-xs"
                  : "text-white/80 hover:text-white"
              }`}
            >
              Safety Tips
            </button>
          </div>
        </div>

        {/* Modal Scrollable Body */}
        <div className="p-6 space-y-4 overflow-y-auto flex-1">
          {/* TAB 1: SAFETY ACTIONS */}
          {activeTab === "actions" && (
            <div className="space-y-3">
              {/* Emergency SOS Feature */}
              <div className="p-4 rounded-2xl bg-rose-50 border-2 border-rose-200/80 hover:border-rose-300 transition-colors shadow-2xs">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-start gap-3">
                    <div className="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0 shadow-xs mt-0.5">
                      <AlertTriangle className="w-5 h-5 animate-pulse" />
                    </div>
                    <div>
                      <div className="text-sm font-extrabold text-rose-950 flex items-center gap-1.5">
                        <span>Emergency SOS Alert</span>
                        <span className="text-[10px] bg-rose-600 text-white px-2 py-0.5 rounded-full font-bold">
                          Urgent
                        </span>
                      </div>
                      <p className="text-xs text-rose-800/90 mt-1 leading-relaxed">
                        In danger or need immediate help? Alerts your primary guardian ({primaryContact?.name || "registered guardian"}) & emergency contacts.
                      </p>
                    </div>
                  </div>
                </div>

                <div className="mt-3.5 pt-3 border-t border-rose-200/60 flex flex-wrap items-center justify-between gap-2">
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() => setAssistantOpen(true)}
                    className="h-9 px-3 rounded-xl border-indigo-200 bg-white hover:bg-indigo-50 text-primary text-xs font-bold flex items-center gap-1.5"
                  >
                    <HelpCircle className="w-3.5 h-3.5" />
                    <span>Ask Safety Assistant</span>
                  </Button>
                  <Button
                    onClick={() => {
                      onClose();
                      onTriggerSos();
                    }}
                    className="h-9 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs flex items-center gap-2"
                  >
                    <AlertTriangle className="w-3.5 h-3.5" />
                    <span>Launch Emergency SOS</span>
                  </Button>
                </div>
              </div>

              {/* Report User Feature */}
              {hasPartnerContext && onOpenReport && (
                <div className="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 hover:border-amber-300 transition-colors">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                      <div className="w-9 h-9 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0 mt-0.5">
                        <Flag className="w-4 h-4" />
                      </div>
                      <div>
                        <div className="text-sm font-bold text-amber-950">
                          Report {partnerName}
                        </div>
                        <p className="text-xs text-amber-800/90 mt-0.5 leading-relaxed">
                          Report bullying, inappropriate messages, harassment, or uncomfortable questions. Confidential review by your safety circle.
                        </p>
                      </div>
                    </div>
                  </div>

                  <div className="mt-3 pt-2.5 border-t border-amber-200/60 flex items-center justify-end">
                    <Button
                      variant="outline"
                      onClick={() => {
                        onClose();
                        onOpenReport();
                      }}
                      className="h-8 px-3 rounded-lg border-amber-300 bg-white hover:bg-amber-100 text-amber-900 text-xs font-bold flex items-center gap-1.5"
                    >
                      <Flag className="w-3.5 h-3.5 text-amber-600" />
                      <span>Submit Report</span>
                    </Button>
                  </div>
                </div>
              )}

              {/* Block User Feature */}
              {hasPartnerContext && onBlockUser && (
                <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200 hover:border-slate-300 transition-colors">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                      <div className="w-9 h-9 rounded-xl bg-slate-700 text-white flex items-center justify-center shrink-0 mt-0.5">
                        <Ban className="w-4 h-4" />
                      </div>
                      <div>
                        <div className="text-sm font-bold text-slate-900">
                          Block & Pause Contact
                        </div>
                        <p className="text-xs text-slate-600 mt-0.5 leading-relaxed">
                          Immediately stops {partnerName} from messaging you or seeing your online status. You can unblock anytime.
                        </p>
                      </div>
                    </div>
                  </div>

                  <div className="mt-3 pt-2.5 border-t border-slate-200/60 flex items-center justify-end">
                    <Button
                      variant="outline"
                      onClick={() => {
                        onClose();
                        onBlockUser();
                      }}
                      className="h-8 px-3 rounded-lg border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-bold flex items-center gap-1.5"
                    >
                      <Ban className="w-3.5 h-3.5 text-slate-600" />
                      <span>Block {partnerName}</span>
                    </Button>
                  </div>
                </div>
              )}
            </div>
          )}

          {/* TAB 2: HELPLINES & DIRECT CONTACTS */}
          {activeTab === "helplines" && (
            <div className="space-y-3">
              <div className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                Trusted Adult & Emergency Helpline Contacts
              </div>

              {emergencyContacts.length === 0 ? (
                <div className="p-3.5 rounded-xl border border-dashed border-border text-xs text-muted-foreground">
                  No extra emergency contacts added yet. Your guardian account will be notified directly on SOS.
                </div>
              ) : emergencyContacts.map(contact => (
                <div
                  key={contact.id}
                  className="p-3.5 rounded-xl border border-border bg-white hover:bg-accent/40 transition-colors flex items-center justify-between"
                >
                  <div className="flex items-center gap-3">
                    <div className={`w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs ${
                      contact.isPrimary ? "bg-indigo-600 text-white" : "bg-muted text-foreground"
                    }`}>
                      {contact.name.split(" ").map(n => n[0]).join("")}
                    </div>
                    <div>
                      <div className="text-xs font-bold text-foreground flex items-center gap-1.5">
                        {contact.name}
                        {contact.isPrimary && (
                          <span className="text-[10px] bg-indigo-50 text-primary px-1.5 py-0.2 rounded font-bold">
                            Primary Guardian
                          </span>
                        )}
                      </div>
                      <div className="text-[11px] text-muted-foreground">{contact.relation} · {contact.phone}</div>
                    </div>
                  </div>

                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      navigator.clipboard?.writeText(contact.phone);
                      toast.success(`Copied phone number for ${contact.name}: ${contact.phone}`);
                    }}
                    className="h-8 text-xs font-bold rounded-lg shrink-0 gap-1.5"
                  >
                    <Phone className="w-3 h-3 text-emerald-600" />
                    <span>Call / Copy</span>
                  </Button>
                </div>
              ))}

              {/* National Free Helpline */}
              <div className="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/70 flex items-center justify-between">
                <div className="flex items-center gap-3">
                  <div className="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-xs">
                    1098
                  </div>
                  <div>
                    <div className="text-xs font-bold text-emerald-950">
                      National Child Helpline (Free 24/7)
                    </div>
                    <div className="text-[11px] text-emerald-800">Toll-free emergency phone service for minors</div>
                  </div>
                </div>

                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    navigator.clipboard?.writeText("1098");
                    toast.success("Copied Helpline: 1098");
                  }}
                  className="h-8 text-xs font-bold rounded-lg border-emerald-300 bg-white text-emerald-900 shrink-0 gap-1.5"
                >
                  <Phone className="w-3 h-3 text-emerald-600" />
                  <span>Call 1098</span>
                </Button>
              </div>
            </div>
          )}

          {/* TAB 3: SAFETY TIPS */}
          {activeTab === "tips" && (
            <div className="space-y-3">
              <div className="p-3 rounded-xl bg-indigo-50/80 border border-indigo-100 flex items-start gap-2.5">
                <HeartHandshake className="w-4 h-4 text-primary shrink-0 mt-0.5" />
                <div className="text-xs text-indigo-950 leading-relaxed">
                  <strong>You are always protected:</strong> You will never get in trouble for asking for help, reporting suspicious behavior, or speaking up when something doesn't feel right.
                </div>
              </div>

              <div className="space-y-2 text-xs">
                <div className="p-3 rounded-xl border border-border bg-white space-y-1">
                  <div className="font-bold text-foreground flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                    Keep Personal Info Private
                  </div>
                  <p className="text-muted-foreground text-[11px] leading-relaxed">
                    Never share passwords, security codes, home addresses, phone numbers, or daily routines in chat.
                  </p>
                </div>

                <div className="p-3 rounded-xl border border-border bg-white space-y-1">
                  <div className="font-bold text-foreground flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                    Watch for Uncomfortable Secrets
                  </div>
                  <p className="text-muted-foreground text-[11px] leading-relaxed">
                    If someone asks you to keep secrets from your parents, take photos, or meet alone, tell an adult immediately.
                  </p>
                </div>

                <div className="p-3 rounded-xl border border-border bg-white space-y-1">
                  <div className="font-bold text-foreground flex items-center gap-1.5">
                    <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                    Confidential Peer Messaging
                  </div>
                  <p className="text-muted-foreground text-[11px] leading-relaxed">
                    Your friendly homework chats are private between you and your classmates. Parents only receive safety alerts when an SOS is sent or risk is flagged.
                  </p>
                </div>
              </div>
            </div>
          )}
        </div>

        {/* Modal Footer */}
        <div className="p-4 bg-muted/30 border-t border-border flex items-center justify-between text-xs text-muted-foreground shrink-0">
          <div className="flex items-center gap-1.5">
            <Lock className="w-3.5 h-3.5 text-emerald-600" />
            <span>Protected SafeSphere Circle · Private Access Control</span>
          </div>
          <Button
            variant="ghost"
            onClick={onClose}
            className="h-8 text-xs font-bold rounded-lg text-foreground hover:bg-muted"
          >
            Close
          </Button>
        </div>
      </DialogContent>

      <SafetyAssistantModal
        isOpen={assistantOpen}
        onClose={() => setAssistantOpen(false)}
        onOpenSos={() => {
          setAssistantOpen(false);
          onClose();
          onTriggerSos();
        }}
        onOpenReport={
          onOpenReport
            ? () => {
                setAssistantOpen(false);
                onClose();
                onOpenReport();
              }
            : undefined
        }
      />
    </Dialog>
  );
}

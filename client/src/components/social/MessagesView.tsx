import { useState, useRef, useEffect } from "react";
import { toast } from "sonner";
import {
  Send,
  Plus,
  Smile,
  Mic,
  ShieldCheck,
  MoreVertical,
  ArrowLeft,
  FileText,
  Image as ImageIcon,
  Paperclip,
  Check,
  CheckCheck,
  Download,
  ShieldAlert,
  MessageSquare,
  UserPlus,
  Search,
  Upload,
  Users,
  Ban,
  Clock,
  RefreshCw,
  AlertCircle,
  Flag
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
  DialogTitle
} from "@/components/ui/dialog";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, FileAttachment } from "@/contexts/SocialStateContext";
import { ChatSafetyMenu } from "./ChatSafetyMenu";
import { ReportUserModal } from "./ReportUserModal";
import { SosModal } from "./SosModal";
import { ChildSafetyHubModal } from "./ChildSafetyHubModal";

interface MessagesViewProps {
  onBackToFeed?: () => void;
}

export function MessagesView({ onBackToFeed }: MessagesViewProps) {
  const {
    currentUser,
    chats,
    activeChatId,
    setActiveChatId,
    startChatWithUser,
    friends,
    restrictedContacts,
    sendMessage,
    downloadFile,
    loadConversationHistory,
    markChatAsRead,
    blockUser,
    reportUser,
    triggerSOS,
    sectionStatus,
    retrySection
  } = useSocialState();

  const [messageInput, setMessageInput] = useState("");
  const [isSending, setIsSending] = useState(false);
  const [sendError, setSendError] = useState<string | null>(null);
  const [mobileConversationOpen, setMobileConversationOpen] = useState(false);
  const [showEmojiPicker, setShowEmojiPicker] = useState(false);
  const [isPartnerTyping, setIsPartnerTyping] = useState(false);

  // New Chat Modal state
  const [newChatModalOpen, setNewChatModalOpen] = useState(false);
  const [newChatSearch, setNewChatSearch] = useState("");

  // Safety & SOS Modals
  const [safetyHubOpen, setSafetyHubOpen] = useState(false);
  const [reportModalOpen, setReportModalOpen] = useState(false);
  const [reportTarget, setReportTarget] = useState<{
    targetType: "user" | "message_reference";
    targetId?: string;
    targetLabel?: string;
  }>({ targetType: "user" });
  const [sosModalOpen, setSosModalOpen] = useState(false);
  const [safetyTipVisible, setSafetyTipVisible] = useState(false);

  const messagesEndRef = useRef<HTMLDivElement>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);

  const activeChat = chats.find(c => c.id === activeChatId) || chats[0];
  const isPartnerRestricted = activeChat
    ? (Boolean(activeChat.isRestricted) || restrictedContacts.includes(activeChat.partnerId) || restrictedContacts.includes(activeChat.partnerUsername))
    : false;

  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: "smooth" });
  }, [activeChat?.messages.length, isPartnerTyping]);

  // Automatically clear unread count when the active conversation is open
  useEffect(() => {
    if (!activeChat?.id || isPartnerRestricted) return;
    if (activeChat.unreadCount > 0) {
      void markChatAsRead(activeChat.id);
    }
  }, [activeChat?.id, activeChat?.unreadCount, isPartnerRestricted, markChatAsRead]);

  useEffect(() => {
    setSendError(null);
  }, [activeChat?.id]);

  // Poll the currently open conversation every 1.5s (and immediately on tab focus) so new messages appear live
  useEffect(() => {
    if (!activeChat?.id || isPartnerRestricted) return;
    const chatId = activeChat.id;
    const pollActive = () => {
      if (typeof document !== "undefined" && document.visibilityState === "hidden") return;
      void loadConversationHistory(chatId, { silent: true });
    };
    pollActive();
    const timer = setInterval(pollActive, 1500);
    window.addEventListener("focus", pollActive);
    document.addEventListener("visibilitychange", pollActive);
    return () => {
      clearInterval(timer);
      window.removeEventListener("focus", pollActive);
      document.removeEventListener("visibilitychange", pollActive);
    };
  }, [activeChat?.id, isPartnerRestricted, loadConversationHistory]);

  const handleSendMessage = async (attachment?: FileAttachment) => {
    const trimmed = messageInput.trim();
    if (!activeChat || isSending || (!trimmed && !attachment)) return;
    setSendError(null);
    setIsSending(true);
    try {
      const res = await sendMessage(activeChat.id, trimmed, attachment);
      if (res.ok) {
        if (!attachment || trimmed !== "") {
          setMessageInput("");
        }
      } else {
        setSendError(res.error || "Message could not be sent.");
      }
    } finally {
      setIsSending(false);
    }
  };

  const handleRealFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    let type: "pdf" | "image" | "doc" | "ppt" = "doc";
    const ext = file.name.split(".").pop()?.toLowerCase();
    if (ext === "pdf") type = "pdf";
    else if (["png", "jpg", "jpeg", "webp"].includes(ext || "")) type = "image";
    else if (["ppt", "pptx"].includes(ext || "")) type = "ppt";

    let formattedSize = "1.0 MB";
    if (file.size < 1024 * 1024) {
      formattedSize = Math.max(1, Math.round(file.size / 1024)) + " KB";
    } else {
      formattedSize = (file.size / (1024 * 1024)).toFixed(1) + " MB";
    }

    void handleSendMessage({
      name: file.name,
      size: formattedSize,
      type,
      course: "Shared File",
      mimeType: file.type || undefined,
      localFile: file
    });

    e.target.value = "";
  };

  const handleSendSampleAttachment = (type: "pdf" | "image" | "doc") => {
    if (type === "pdf") {
      handleSendMessage({
        name: "Creative Story & Notes.pdf",
        size: "2.4 MB",
        type: "pdf",
        course: "Creative Writing · SafeSphere"
      });
    } else if (type === "image") {
      handleSendMessage({
        name: "Art & Science Drawing.png",
        size: "3.8 MB",
        type: "image",
        course: "Arts & Projects"
      });
    } else {
      handleSendMessage({
        name: "Game & Project Ideas.docx",
        size: "1.1 MB",
        type: "doc",
        course: "Ideas & Hobbies"
      });
    }
  };

  const handleInsertEmoji = (emoji: string) => {
    setMessageInput(prev => prev + emoji);
    setShowEmojiPicker(false);
  };

  // Use only accepted friends or registered classmates for starting a chat
  const directoryClassmates = friends
    .filter(f => f.username !== currentUser.username)
    .filter(
      c =>
        c.name.toLowerCase().includes(newChatSearch.toLowerCase()) ||
        c.username.toLowerCase().includes(newChatSearch.toLowerCase())
    );

  const EMOJI_LIST = ["😂", "😭", "👍", "🙌", "🔥", "✨", "📚", "💯", "👋", "🎉"];

  return (
    <div className="w-full max-w-5xl mx-auto px-2 sm:px-6 py-2 sm:py-4 flex flex-col h-[calc(100dvh-9rem)] md:h-[calc(100dvh-5.5rem)] min-h-[420px]">
      {/* Hidden real file input */}
      <input
        type="file"
        ref={fileInputRef}
        onChange={handleRealFileUpload}
        accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.txt,.md,.doc,.docx,.ppt,.pptx"
        className="hidden"
      />

      {(sectionStatus.chats.loading || sectionStatus.chats.error) && (
        <div className="mb-2 shrink-0">
          <AsyncStatusBanner
            loading={sectionStatus.chats.loading}
            error={sectionStatus.chats.error}
            loadingLabel="Loading conversations..."
            onRetry={() => {
              void retrySection("chats");
            }}
          />
        </div>
      )}

      <div className="bg-white border border-border rounded-2xl shadow-2xs flex-1 min-h-0 flex overflow-hidden">
        {/* Left Side: Conversation List */}
        <aside
          className={`w-full md:w-64 lg:w-72 xl:w-80 shrink-0 min-h-0 border-r border-border flex flex-col ${
            mobileConversationOpen ? "hidden md:flex" : "flex"
          }`}
        >
          {/* Header */}
          <div className="p-4 border-b border-border flex items-center justify-between">
            <div>
              <h2 className="text-lg font-bold text-foreground">Messages</h2>
              <span className="text-[11px] font-semibold text-muted-foreground">
                {chats.length} conversations
              </span>
            </div>
            <Button
              size="sm"
              onClick={() => setNewChatModalOpen(true)}
              className="h-8 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-xs gap-1 px-3 shadow-2xs cursor-pointer"
              title="Start conversation with a friend"
            >
              <UserPlus className="w-3.5 h-3.5" />
              <span>New Chat</span>
            </Button>
          </div>

          {/* Conversations */}
          <div className="flex-1 overflow-y-auto divide-y divide-border/60">
            {chats.length === 0 ? (
              <div className="p-6 text-center text-xs text-muted-foreground space-y-3">
                <p className="font-semibold text-foreground">No conversations yet</p>
                <p>Connect with friends or start a new chat from your circle.</p>
                <Button
                  size="sm"
                  onClick={() => setNewChatModalOpen(true)}
                  className="rounded-full bg-primary hover:bg-primary/90 text-white text-xs font-bold px-4 h-8"
                >
                  <UserPlus className="w-3.5 h-3.5 mr-1" />
                  Start First Chat
                </Button>
              </div>
            ) : (
              chats.map(chat => {
                const lastMsg = chat.messages[chat.messages.length - 1];
                const isSelected = activeChat && chat.id === activeChat.id;
                return (
                  <button
                    key={chat.id}
                    onClick={() => {
                      setActiveChatId(chat.id);
                      setMobileConversationOpen(true);
                    }}
                    className={`w-full p-3.5 flex items-start gap-3 text-left transition-colors cursor-pointer ${
                      isSelected ? "bg-accent/40 border-l-4 border-primary" : "hover:bg-muted/40"
                    }`}
                  >
                    <div className="relative">
                      <Avatar className="w-11 h-11 border border-border">
                        <AvatarFallback className={`${chat.partnerColor} text-white font-bold text-xs`}>
                          {chat.partnerInitials}
                        </AvatarFallback>
                      </Avatar>
                      {chat.partnerStatus.includes("Active now") && (
                        <span className="absolute bottom-0 right-0 w-3 h-3 rounded-full bg-emerald-500 border-2 border-white" />
                      )}
                    </div>

                    <div className="flex-1 min-w-0">
                      <div className="flex items-center justify-between">
                        <span className="font-bold text-sm text-foreground truncate flex items-center gap-1">
                          {chat.partnerName}
                          {chat.verified && (
                            <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                          )}
                        </span>
                        {lastMsg && (
                          <span className="text-[11px] text-muted-foreground shrink-0">
                            {lastMsg.time}
                          </span>
                        )}
                      </div>

                      <div className="text-xs text-muted-foreground truncate mt-0.5">
                        {chat.isRestricted || restrictedContacts.includes(chat.partnerId) ? (
                          <span className="text-amber-700 font-medium">Messages paused</span>
                        ) : lastMsg ? (
                          <span>
                            {lastMsg.isYou ? "You: " : ""}
                            {lastMsg.text || (lastMsg.attachment ? `📎 ${lastMsg.attachment.name}` : "")}
                          </span>
                        ) : (
                          "No messages yet"
                        )}
                      </div>
                    </div>

                    {chat.unreadCount > 0 && (
                      <span className="w-4 h-4 rounded-full bg-primary text-white text-[10px] font-bold flex items-center justify-center shrink-0">
                        {chat.unreadCount}
                      </span>
                    )}
                  </button>
                );
              })
            )}
          </div>
        </aside>

        {/* Right Side: Active Chat Window */}
        <section
          className={`flex-1 min-w-0 min-h-0 flex flex-col bg-white ${
            !mobileConversationOpen ? "hidden md:flex" : "flex"
          }`}
        >
          {!activeChat ? (
            <div className="flex-1 flex flex-col items-center justify-center p-8 text-center space-y-3">
              <div className="w-14 h-14 rounded-2xl bg-indigo-50 text-primary flex items-center justify-center">
                <MessageSquare className="w-7 h-7" />
              </div>
              <div className="space-y-1">
                <h3 className="text-base font-bold text-foreground">No conversation selected</h3>
                <p className="text-xs text-muted-foreground max-w-xs">
                  Choose a friend from the list on the left or start a new chat!
                </p>
                <Button
                  size="sm"
                  onClick={() => setNewChatModalOpen(true)}
                  className="rounded-full bg-primary text-white text-xs font-bold px-4 h-8 mt-2"
                >
                  <UserPlus className="w-3.5 h-3.5 mr-1" />
                  New Chat
                </Button>
              </div>
            </div>
          ) : (
            <>
              {/* Chat Header */}
              <div className="px-3 sm:px-4 py-3 border-b border-border flex items-center justify-between gap-2 bg-white z-10 min-w-0">
                <div className="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                  {/* Back to chat list button on mobile */}
                  <button
                    onClick={() => setMobileConversationOpen(false)}
                    className="md:hidden p-1.5 rounded-lg hover:bg-muted text-muted-foreground shrink-0"
                    aria-label="Back to conversations"
                  >
                    <ArrowLeft className="w-5 h-5" />
                  </button>

                  <div className="relative shrink-0">
                    <Avatar className="w-9 h-9 sm:w-10 sm:h-10 border border-border">
                      <AvatarFallback className={`${activeChat.partnerColor} text-white font-bold text-xs`}>
                        {activeChat.partnerInitials}
                      </AvatarFallback>
                    </Avatar>
                    {activeChat.partnerStatus.includes("Active now") && (
                      <span className="absolute bottom-0 right-0 w-2.5 h-2.5 rounded-full bg-emerald-500 border-2 border-white" />
                    )}
                  </div>

                  <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-1.5 font-bold text-sm text-foreground min-w-0">
                      <span className="truncate">{activeChat.partnerName}</span>
                      {activeChat.verified && (
                        <span className="hidden lg:inline-flex items-center gap-0.5 text-[10px] font-semibold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded-full whitespace-nowrap shrink-0">
                          <ShieldCheck className="w-3 h-3" />
                          Verified Friend
                        </span>
                      )}
                    </div>
                    <div className="text-xs text-muted-foreground flex items-center gap-1 truncate">
                      {isPartnerTyping ? (
                        <span className="text-primary font-bold animate-pulse flex items-center gap-1">
                          <span className="w-1.5 h-1.5 rounded-full bg-primary" />
                          typing...
                        </span>
                      ) : (
                        <span className="truncate">{activeChat.partnerStatus}</span>
                      )}
                    </div>
                  </div>
                </div>

                {/* Contextual Safety Menu & Safety Hub Triggers */}
                <div className="flex items-center gap-1.5 shrink-0">
                  <button
                    onClick={() => setSafetyHubOpen(true)}
                    className="flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-primary border border-indigo-200/90 transition-all shadow-2xs font-bold text-xs group cursor-pointer"
                    title="Child Safety Tools & Emergency SOS"
                  >
                    <ShieldAlert className="w-4 h-4 text-primary group-hover:scale-110 transition-transform" />
                    <span className="hidden sm:inline">Safety</span>
                  </button>

                  <ChatSafetyMenu
                    partnerName={activeChat.partnerName}
                    onOpenReport={() => {
                      setReportTarget({ targetType: "user", targetId: activeChat.partnerId });
                      setReportModalOpen(true);
                    }}
                    onBlockUser={() => {
                      void blockUser(activeChat.partnerId, activeChat.partnerName).then(ok => {
                        if (ok) {
                          setMobileConversationOpen(false);
                        }
                      });
                    }}
                    onOpenHelp={() => setSafetyTipVisible(true)}
                    onOpenSos={() => setSosModalOpen(true)}
                    onOpenSafetyHub={() => setSafetyHubOpen(true)}
                  >
                    <button
                      className="p-2 rounded-xl text-muted-foreground hover:text-foreground hover:bg-muted transition-colors cursor-pointer"
                      title="More Conversation Options"
                    >
                      <MoreVertical className="w-5 h-5" />
                    </button>
                  </ChatSafetyMenu>
                </div>
              </div>

              {/* Safety Tip Toast / Banner */}
              {safetyTipVisible && (
                <div className="p-3 bg-indigo-50 border-b border-indigo-100 flex items-center justify-between text-xs text-indigo-900 animate-in fade-in">
                  <div className="flex items-center gap-2">
                    <ShieldAlert className="w-4 h-4 text-primary shrink-0" />
                    <span>
                      <strong>Safety tip:</strong> Never share passwords, home addresses, or private photos. If anyone makes you feel uncomfortable, report or block them anytime.
                    </span>
                  </div>
                  <button
                    onClick={() => setSafetyTipVisible(false)}
                    className="font-bold text-indigo-700 hover:underline px-2 cursor-pointer"
                  >
                    Got it
                  </button>
                </div>
              )}

              {/* Chat Messages Stream */}
              <div className="flex-1 p-4 sm:p-5 overflow-y-auto space-y-4 bg-muted/10">
                <div className="text-center">
                  <span className="text-[11px] font-medium text-muted-foreground/80 bg-white border border-border px-3 py-1 rounded-full shadow-2xs">
                    SafeSphere Protected Circle · Private Chat
                  </span>
                </div>

                {activeChat.hasMore && !isPartnerRestricted && (
                  <div className="text-center">
                    <Button
                      size="sm"
                      variant="outline"
                      disabled={activeChat.isLoadingMore}
                      onClick={() => {
                        void loadConversationHistory(activeChat.id, {
                          beforeId: activeChat.nextBeforeId || undefined
                        });
                      }}
                      className="rounded-full text-xs h-7 px-3 bg-white"
                    >
                      {activeChat.isLoadingMore ? "Loading earlier..." : "Load earlier messages"}
                    </Button>
                  </div>
                )}

                {activeChat.historyError && (
                  <div className="p-3 rounded-xl border border-rose-200 bg-rose-50 text-xs text-rose-800 flex items-center justify-between gap-2">
                    <span className="flex items-center gap-1.5">
                      <AlertCircle className="w-4 h-4 shrink-0" />
                      {activeChat.historyError}
                    </span>
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => void loadConversationHistory(activeChat.id)}
                      className="h-7 px-2.5 text-xs bg-white border-rose-200"
                    >
                      <RefreshCw className="w-3 h-3 mr-1" />
                      Retry
                    </Button>
                  </div>
                )}

                {activeChat.isLoadingHistory ? (
                  <div className="py-8 text-center text-xs text-muted-foreground">
                    Loading conversation history...
                  </div>
                ) : activeChat.messages.length === 0 ? (
                  <div className="py-10 text-center space-y-1.5">
                    <p className="text-xs font-semibold text-foreground">
                      {isPartnerRestricted
                        ? "Messages paused under guardian policy"
                        : `Start chatting with ${activeChat.partnerName}`}
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                      {isPartnerRestricted
                        ? "Direct messaging is currently unavailable for this contact."
                        : "Messages are restricted strictly to your verified friendship circle."}
                    </p>
                  </div>
                ) : null}

                {activeChat.messages.map(msg => (
                  <div
                    key={msg.id}
                    className={`group flex items-end gap-2.5 ${msg.isYou ? "justify-end" : "justify-start"}`}
                  >
                    {!msg.isYou && (
                      <Avatar className="w-7 h-7 border border-border shrink-0 mb-1">
                        <AvatarFallback className={`${activeChat.partnerColor} text-white font-bold text-[10px]`}>
                          {activeChat.partnerInitials}
                        </AvatarFallback>
                      </Avatar>
                    )}

                    <div className={`max-w-[78%] sm:max-w-md space-y-1.5 ${msg.isYou ? "items-end" : "items-start"}`}>
                      <div className="flex items-center gap-1.5">
                        {/* Bubble */}
                        <div
                          className={`p-3.5 rounded-2xl text-sm leading-relaxed ${
                            msg.isYou
                              ? "bg-primary text-white rounded-br-xs shadow-xs"
                              : "bg-white text-foreground border border-border rounded-bl-xs shadow-2xs"
                          }`}
                        >
                          {msg.text && <div>{msg.text}</div>}

                          {/* File Attachment Bubble */}
                          {msg.attachment && (
                            <div
                              className={`mt-2 p-2.5 rounded-xl border flex items-center justify-between gap-3 ${
                                msg.isYou
                                  ? "bg-white/10 border-white/20 text-white"
                                  : "bg-muted/40 border-border text-foreground"
                              }`}
                            >
                              <div className="flex items-center gap-2.5 min-w-0">
                                <FileText className={`w-5 h-5 ${msg.isYou ? "text-white" : "text-primary"}`} />
                                <div className="min-w-0">
                                  <div className="font-semibold text-xs truncate">{msg.attachment.name}</div>
                                  <div className={`text-[10px] ${msg.isYou ? "text-white/80" : "text-muted-foreground"}`}>
                                    {msg.attachment.course} · {msg.attachment.size}
                                  </div>
                                </div>
                              </div>

                              <button
                                onClick={() => {
                                  if (msg.attachment?.fileId && msg.attachment?.hasBinary) {
                                    void downloadFile(msg.attachment.fileId, msg.attachment.name);
                                  } else {
                                    toast.info(`"${msg.attachment?.name}" is a sample attachment without a stored file binary.`);
                                  }
                                }}
                                className={`p-1.5 rounded-lg cursor-pointer ${
                                  msg.isYou ? "hover:bg-white/20 text-white" : "hover:bg-muted text-foreground"
                                }`}
                                title="Download attachment"
                              >
                                <Download className="w-3.5 h-3.5" />
                              </button>
                            </div>
                          )}
                        </div>

                        {!msg.isYou && !msg.id.startsWith("tmp_") && (
                          <button
                            type="button"
                            onClick={() => {
                              setReportTarget({
                                targetType: "message_reference",
                                targetId: msg.id,
                                targetLabel: `Message sent at ${msg.time}`
                              });
                              setReportModalOpen(true);
                            }}
                            className="opacity-0 group-hover:opacity-100 focus:opacity-100 p-1.5 rounded-lg text-muted-foreground hover:text-amber-600 hover:bg-amber-50 transition-all shrink-0 cursor-pointer"
                            title="Report this message"
                          >
                            <Flag className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>

                      {/* Timestamp & Delivery/Read Status */}
                      <div
                        className={`flex items-center gap-1 text-[10px] text-muted-foreground ${
                          msg.isYou ? "justify-end pr-1" : "justify-start pl-1"
                        }`}
                      >
                        <span>{msg.time}</span>
                        {msg.isYou && (
                          <span className="inline-flex items-center gap-0.5" title={msg.status || "sent"}>
                            {msg.status === "sending" ? (
                              <>
                                <Clock className="w-3 h-3 text-muted-foreground inline" />
                                <span>Sending</span>
                              </>
                            ) : msg.status === "read" ? (
                              <CheckCheck className="w-3 h-3 text-primary inline" />
                            ) : msg.status === "delivered" ? (
                              <CheckCheck className="w-3 h-3 text-muted-foreground inline" />
                            ) : (
                              <Check className="w-3 h-3 text-muted-foreground inline" />
                            )}
                          </span>
                        )}
                      </div>
                    </div>
                  </div>
                ))}

                {/* Partner Typing Bubble */}
                {isPartnerTyping && (
                  <div className="flex items-end gap-2.5 justify-start">
                    <Avatar className="w-7 h-7 border border-border shrink-0 mb-1">
                      <AvatarFallback className={`${activeChat.partnerColor} text-white font-bold text-[10px]`}>
                        {activeChat.partnerInitials}
                      </AvatarFallback>
                    </Avatar>
                    <div className="p-3 bg-white border border-border rounded-2xl rounded-bl-xs shadow-2xs flex items-center gap-1.5">
                      <span className="w-2 h-2 rounded-full bg-primary/60 animate-bounce" />
                      <span className="w-2 h-2 rounded-full bg-primary/60 animate-bounce [animation-delay:0.2s]" />
                      <span className="w-2 h-2 rounded-full bg-primary/60 animate-bounce [animation-delay:0.4s]" />
                    </div>
                  </div>
                )}

                <div ref={messagesEndRef} />
              </div>

              {/* Emoji Tray Popup */}
              {showEmojiPicker && (
                <div className="px-4 py-2 border-t border-border bg-white flex gap-2 overflow-x-auto">
                  {EMOJI_LIST.map(emoji => (
                    <button
                      key={emoji}
                      onClick={() => handleInsertEmoji(emoji)}
                      className="text-lg hover:scale-125 transition-transform p-1 rounded-md cursor-pointer"
                    >
                      {emoji}
                    </button>
                  ))}
                </div>
              )}

              {sendError && !isPartnerRestricted && (
                <div className="px-4 py-2 border-t border-rose-200 bg-rose-50 text-xs text-rose-800 flex items-center justify-between gap-2">
                  <span>{sendError}</span>
                  <button
                    type="button"
                    onClick={() => setSendError(null)}
                    className="font-bold underline text-[11px]"
                  >
                    Dismiss
                  </button>
                </div>
              )}

              {/* Chat Input Bar */}
              {isPartnerRestricted ? (
                <div className="p-4 border-t border-amber-200 bg-amber-50/90 text-amber-950 flex items-center justify-center gap-2.5 text-xs font-semibold">
                  <Ban className="w-4 h-4 text-amber-600 shrink-0" />
                  <span>Direct messaging with {activeChat.partnerName} is paused under family guardian policy.</span>
                </div>
              ) : (
                <div className="p-2.5 sm:p-3 border-t border-border bg-white flex items-center gap-1.5 sm:gap-2 min-w-0">
                  {/* Attachment Dropdown */}
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        variant="ghost"
                        size="icon"
                        className="w-9 h-9 rounded-full text-muted-foreground hover:text-foreground hover:bg-muted shrink-0 cursor-pointer"
                        title="Share file or photo"
                      >
                        <Plus className="w-5 h-5" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" className="w-52 rounded-2xl shadow-xl p-1.5">
                      <DropdownMenuItem
                        onClick={() => fileInputRef.current?.click()}
                        className="flex items-center gap-2 text-xs py-2 cursor-pointer rounded-xl font-semibold text-primary"
                      >
                        <Upload className="w-4 h-4 text-primary" />
                        <span>Upload from Device</span>
                      </DropdownMenuItem>

                      <div className="h-px bg-border my-1" />

                      <DropdownMenuItem
                        onClick={() => handleSendSampleAttachment("pdf")}
                        className="flex items-center gap-2 text-xs py-2 cursor-pointer rounded-xl"
                      >
                        <FileText className="w-4 h-4 text-rose-500" />
                        <span>Mathematics Homework</span>
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        onClick={() => handleSendSampleAttachment("image")}
                        className="flex items-center gap-2 text-xs py-2 cursor-pointer rounded-xl"
                      >
                        <ImageIcon className="w-4 h-4 text-blue-500" />
                        <span>Physics Diagram</span>
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        onClick={() => handleSendSampleAttachment("doc")}
                        className="flex items-center gap-2 text-xs py-2 cursor-pointer rounded-xl"
                      >
                        <Paperclip className="w-4 h-4 text-indigo-500" />
                        <span>Project Notes</span>
                      </DropdownMenuItem>
                    </DropdownMenuContent>
                  </DropdownMenu>

                  {/* Input field */}
                  <div className="flex-1 min-w-0 relative flex items-center">
                    <Input
                      placeholder={`Message ${activeChat.partnerName}...`}
                      value={messageInput}
                      onChange={e => setMessageInput(e.target.value)}
                      onKeyDown={e => {
                        if (e.key === "Enter") handleSendMessage();
                      }}
                      className="w-full min-w-0 h-10 rounded-full border-border bg-muted/40 pr-10 pl-3.5 text-sm focus-visible:ring-primary"
                    />
                    <button
                      type="button"
                      onClick={() => setShowEmojiPicker(!showEmojiPicker)}
                      className="absolute right-3 text-muted-foreground hover:text-foreground cursor-pointer shrink-0"
                      title="Insert emoji"
                      aria-label="Insert emoji"
                    >
                      <Smile className="w-4 h-4" />
                    </button>
                  </div>

                  {/* Voice note simulation icon */}
                  <Button
                    variant="ghost"
                    size="icon"
                    onClick={() => toast.info("Voice note recording is simulated in this educational prototype.")}
                    className="w-9 h-9 rounded-full text-muted-foreground hover:text-foreground hover:bg-muted shrink-0 cursor-pointer"
                    title="Record voice note"
                  >
                    <Mic className="w-4 h-4" />
                  </Button>

                  {/* Send Button */}
                  <Button
                    size="icon"
                    onClick={() => void handleSendMessage()}
                    disabled={!messageInput.trim() || isSending}
                    className="w-9 h-9 rounded-full bg-primary hover:bg-primary/90 text-white shrink-0 shadow-xs cursor-pointer"
                    title={isSending ? "Sending..." : "Send message"}
                  >
                    <Send className="w-4 h-4" />
                  </Button>
                </div>
              )}
            </>
          )}
        </section>
      </div>

      {/* Start New Chat Modal */}
      <Dialog open={newChatModalOpen} onOpenChange={setNewChatModalOpen}>
        <DialogContent className="sm:max-w-md p-6 rounded-3xl bg-white border-border shadow-2xl">
          <DialogHeader>
            <DialogTitle className="text-lg font-bold text-foreground flex items-center gap-2">
              <UserPlus className="w-5 h-5 text-primary" />
              Start a Chat
            </DialogTitle>
          </DialogHeader>

          <div className="space-y-4 pt-2">
            <div className="relative">
              <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
              <Input
                placeholder="Search friends by name or username..."
                value={newChatSearch}
                onChange={e => setNewChatSearch(e.target.value)}
                className="pl-9 h-10 rounded-full border-border text-xs"
              />
            </div>

            <div className="max-h-60 overflow-y-auto space-y-2 divide-y divide-border/60">
              {directoryClassmates.length === 0 ? (
                <div className="text-center py-6 text-xs text-muted-foreground">
                  No friends found matching "{newChatSearch}".
                </div>
              ) : (
                directoryClassmates.map(cm => (
                  <button
                    key={cm.username}
                    type="button"
                    data-testid={`start-chat-${cm.username}`}
                    onClick={() => {
                      startChatWithUser(cm);
                      setMobileConversationOpen(true);
                      setNewChatModalOpen(false);
                      setNewChatSearch("");
                      toast.success(`Chat opened with ${cm.name}`);
                    }}
                    className="w-full pt-2 flex items-center justify-between p-2 rounded-xl hover:bg-muted/50 transition-colors cursor-pointer text-left"
                  >
                    <div className="flex items-center gap-2.5 min-w-0">
                      <Avatar className="w-10 h-10 border border-border shrink-0">
                        <AvatarFallback className={`${cm.avatarColor} text-white font-bold text-xs`}>
                          {cm.initials}
                        </AvatarFallback>
                      </Avatar>
                      <div className="min-w-0">
                        <div className="font-bold text-xs text-foreground flex items-center gap-1 truncate">
                          {cm.name}
                          <ShieldCheck className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                        </div>
                        <div className="text-[11px] text-muted-foreground truncate">
                          @{cm.username} · {cm.school || "SafeSphere Circle"}
                        </div>
                      </div>
                    </div>

                    <div
                      className="rounded-xl text-xs h-8 px-3 border border-border font-bold text-primary flex items-center justify-center bg-white"
                    >
                      <MessageSquare className="w-3.5 h-3.5 mr-1" />
                      Chat
                    </div>
                  </button>
                ))
              )}
            </div>
          </div>
        </DialogContent>
      </Dialog>

      {/* Child Safety Hub Modal */}
      <ChildSafetyHubModal
        isOpen={safetyHubOpen}
        onClose={() => setSafetyHubOpen(false)}
        partnerName={activeChat?.partnerName || "Friend"}
        partnerId={activeChat?.partnerId || ""}
        onTriggerSos={() => setSosModalOpen(true)}
        onOpenReport={() => {
          setReportTarget({ targetType: "user", targetId: activeChat?.partnerId });
          setReportModalOpen(true);
        }}
        onBlockUser={() => {
          if (activeChat) {
            void blockUser(activeChat.partnerId, activeChat.partnerName).then(ok => {
              if (ok) {
                setMobileConversationOpen(false);
              }
            });
          }
        }}
      />

      {/* Report Modal */}
      <ReportUserModal
        isOpen={reportModalOpen}
        onClose={() => setReportModalOpen(false)}
        targetUserId={activeChat?.partnerId || ""}
        targetUserName={activeChat?.partnerName || "Friend"}
        targetType={reportTarget.targetType}
        targetId={reportTarget.targetId}
        targetLabel={reportTarget.targetLabel}
        onSubmitReport={(userId, userName, reason, notes, options) =>
          reportUser(userId, userName, reason, notes, options)
        }
      />

      {/* 2-Step SOS Modal */}
      <SosModal
        isOpen={sosModalOpen}
        onClose={() => setSosModalOpen(false)}
        onConfirmSOS={(locationShared, clientRequestId) => triggerSOS(locationShared, clientRequestId)}
      />
    </div>
  );
}

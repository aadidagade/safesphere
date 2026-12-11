import React, { createContext, useContext, useState, useEffect, useCallback, useRef } from "react";
import { toast } from "sonner";
import {
  loginWithPhp,
  logoutWithPhp,
  fetchCurrentSessionWithPhp,
  registerGuardianWithPhp,
  registerChildWithPhp,
  fetchChildrenWithPhp,
  updateProfileWithPhp,
  fetchStoriesWithPhp,
  createStoryWithPhp,
  likeStoryWithPhp,
  deleteStoryWithPhp,
  fetchFriendRequestsWithPhp,
  fetchFriendsWithPhp,
  sendFriendRequestWithPhp,
  acceptFriendRequestWithPhp,
  declineFriendRequestWithPhp,
  cancelFriendRequestWithPhp,
  removeFriendWithPhp,
  updateChildFriendPolicyWithPhp,
  approveFriendRequestParentWithPhp,
  rejectFriendRequestParentWithPhp,
  fetchPostsWithPhp,
  createPostWithPhp,
  likePostWithPhp,
  addCommentWithPhp,
  deletePostWithPhp,
  fetchChatsWithPhp,
  fetchMessagesWithPhp,
  markMessagesReadWithPhp,
  sendMessageWithPhp,
  fetchFilesWithPhp,
  createFileWithPhp,
  uploadFileWithPhp,
  deleteFileWithPhp,
  downloadFileWithPhp,
  fetchNotificationsWithPhp,
  markNotificationsReadWithPhp,
  deleteNotificationWithPhp,
  fetchRestrictedContactsWithPhp,
  restrictContactWithPhp,
  unrestrictContactWithPhp,
  blockUserWithPhp,
  unblockUserWithPhp,
  fetchBlockedUsersWithPhp,
  submitReportWithPhp,
  fetchReportsWithPhp,
  updateReportStatusWithPhp,
  fetchSafetyEventsWithPhp,
  createSafetyEventWithPhp,
  updateSafetyEventWithPhp,
  fetchEmergencyContactsWithPhp,
  addEmergencyContactWithPhp,
  updateEmergencyContactWithPhp,
  deleteEmergencyContactWithPhp,
  fetchSosStatusWithPhp,
  fetchSosHistoryWithPhp,
  triggerSosWithPhp,
  acknowledgeSosWithPhp,
  retrySosDispatchWithPhp,
  resolveSosWithPhp,
  fetchScreenTimeWithPhp,
  saveScreenTimeSettingsWithPhp,
  sendScreenTimeSessionWithPhp,
  fetchGuardianOverviewWithPhp,
  fetchGuardianActivityWithPhp,
  fetchGuardianSettingsWithPhp,
  saveGuardianSettingsWithPhp,
  ScreenTimeResponseDto,
  GuardianOverviewResponseDto,
  GuardianPreferencesDto,
  setInMemoryAuthToken,
  setOnUnauthorizedHandler
} from "@/services/api";

export interface AsyncSectionState {
  loading: boolean;
  error: string | null;
}

export type ResourceSection =
  | "children"
  | "posts"
  | "stories"
  | "friends"
  | "chats"
  | "files"
  | "notifications"
  | "safetyEvents"
  | "emergencyContacts"
  | "screenTime"
  | "activity"
  | "overview"
  | "settings"
  | "sos";

export interface User {
  id: string;
  name: string;
  username: string;
  initials: string;
  avatarColor: string;
  school: string;
  grade: string;
  verified: boolean;
  status?: string;
  mutual?: number;
  isRestricted?: boolean;
  createdAt?: string | null;
}

export interface StoryItem {
  id: string;
  type: "text" | "photo";
  content: string;
  caption?: string;
  backgroundGradient: string;
  tag?: string;
  createdAt: string;
  timeAgo: string;
  likes: number;
  isLiked?: boolean;
}

export interface Story {
  id: string;
  userId: string;
  userName: string;
  userUsername?: string;
  userInitials: string;
  avatarColor: string;
  school?: string;
  grade?: string;
  hasUnviewed: boolean;
  isSelf?: boolean;
  items: StoryItem[];
}

export interface Comment {
  id: string;
  author: string;
  authorInitials: string;
  text: string;
  time: string;
}

export interface FileAttachment {
  fileId?: string | null;
  name: string;
  size: string;
  type: "pdf" | "ppt" | "image" | "doc";
  course: string;
  mimeType?: string | null;
  hasBinary?: boolean;
  scanStatus?: string;
  downloadUrl?: string | null;
  localFile?: File;
}

export interface SharedFileItem {
  id: string;
  ownerId?: string;
  isOwner?: boolean;
  name: string;
  size: string;
  sizeBytes?: number;
  mimeType?: string | null;
  type: string;
  uploader: string;
  time: string;
  course: string;
  visibility?: string;
  sourceContext?: string;
  hasBinary?: boolean;
  scanStatus?: string;
  scanConfigured?: boolean;
  downloadUrl?: string | null;
}

export interface Post {
  id: string;
  authorId: string;
  authorName: string;
  authorUsername: string;
  authorInitials: string;
  authorColor: string;
  verified: boolean;
  time: string;
  content: string;
  attachment?: FileAttachment;
  likes: number;
  isLiked: boolean;
  comments: Comment[];
}

export interface Message {
  id: string;
  clientMessageId?: string | null;
  author: string;
  text: string;
  time: string;
  createdAt?: string | null;
  isYou: boolean;
  status?: "sending" | "sent" | "delivered" | "read";
  attachment?: FileAttachment;
}

export interface ChatThread {
  id: string;
  partnerId: string;
  partnerName: string;
  partnerUsername: string;
  partnerInitials: string;
  partnerColor: string;
  partnerStatus: string;
  verified: boolean;
  isRestricted?: boolean;
  unreadCount: number;
  lastMessage?: Message | null;
  lastActivityAt?: string;
  hasMore?: boolean;
  nextBeforeId?: string | null;
  isLoadingHistory?: boolean;
  isLoadingMore?: boolean;
  historyError?: string | null;
  messages: Message[];
}

export interface FriendRequest {
  id: string;
  senderId?: string;
  receiverId?: string;
  receiverName?: string;
  receiverUsername?: string;
  childId?: string;
  childName?: string;
  name: string;
  username: string;
  initials: string;
  avatarColor: string;
  school: string;
  verified: boolean;
  note: string;
  mutual: number;
  parentApproved?: boolean;
  requiresGuardianApproval?: boolean;
  direction?: "incoming" | "outgoing";
  status?: string;
  bio?: string;
  grade?: string;
  age?: number | string;
  childRespondedAt?: string | null;
  guardianRespondedAt?: string | null;
  createdAt?: string;
}

export interface SocialNotification {
  id: string;
  type: "like" | "message" | "request" | "file" | "safety";
  rawType?: string;
  title: string;
  body?: string | null;
  referenceType?: string | null;
  referenceId?: string | null;
  time: string;
  read: boolean;
  archived?: boolean;
}

export interface SafetyEvent {
  id: string;
  type: "report" | "sos" | "contextual_risk" | "info";
  title: string;
  category: string;
  detail: string;
  timestamp: string;
  severity: "low" | "medium" | "high";
  status: "open" | "reviewed" | "resolved";
  signals: string[];
  recommendedAction: string;
  relatedContactId?: string;
  relatedContactName?: string;
  isRestricted?: boolean;
  childId?: string | null;
  childName?: string | null;
  createdAt?: string | null;
  reviewedBy?: string | null;
  reviewedAt?: string | null;
  resolvedAt?: string | null;
  sourceType?: string | null;
  sourceId?: string | null;
  reportStatus?: string | null;
  reviewDecision?: string | null;
  resolutionNotes?: string | null;
  riskBand?: string | null;
  confidenceScore?: number;
  evidenceReferences?: string[];
  reviewWorkflowStatus?: string | null;
  incidentCount?: number;
  modelVersion?: string | null;
  analysisVersion?: string | null;
  reviewNotes?: string | null;
  resolution?: string | null;
}

export interface BlockedUserEntry {
  blockId: string;
  childId: string;
  childName?: string;
  id: string;
  name: string;
  username: string;
  initials: string;
  avatarColor: string;
  school?: string;
  initiatedByRole?: string;
  reason?: string;
  createdAt?: string;
}

export interface SafetyReportItem {
  id: string;
  targetType: "user" | "post" | "comment" | "story" | "message_reference";
  targetId?: string | null;
  reportedUserId?: string | null;
  reportedUserName?: string | null;
  category: string;
  description?: string | null;
  notes?: string | null;
  evidence?: Record<string, any> | null;
  severity: "low" | "medium" | "high";
  status: "submitted" | "under_review" | "action_taken" | "dismissed";
  reviewDecision: string;
  resolutionNotes?: string | null;
  safetyEventId?: string | null;
  reviewedAt?: string | null;
  createdAt?: string | null;
  reporterScope?: "linked_child" | "protected_member";
  reporterLabel?: string;
}

export interface RestrictedContactEntry {
  child_id?: string | null;
  contact_id: string;
  contact_name?: string;
  reason?: string;
}

export interface SosDispatchLog {
  id: string;
  sosRequestId: string;
  recipientType: "guardian" | "emergency_contact";
  recipientId?: string | null;
  recipientName: string;
  recipientDestination?: string | null;
  channel: "in_app" | "sms" | "email" | "push";
  provider: string;
  isSimulated: boolean;
  status: "queued" | "sent" | "simulated" | "failed";
  attemptNumber: number;
  providerMessageId?: string | null;
  errorCode?: string | null;
  errorMessage?: string | null;
  dispatchedAt?: string | null;
}

export interface SosRequestRecord {
  id: string;
  childId: string;
  childName?: string;
  status: string;
  active: boolean;
  locationShared: boolean;
  locationSummary?: string | null;
  safetyEventId?: string | null;
  dispatchAttempts?: number;
  sentAt?: string;
  triggeredAt?: string | null;
  acknowledgedAt?: string | null;
  acknowledgedByName?: string | null;
  resolvedAt?: string | null;
  resolvedByName?: string | null;
  dispatchLogs: SosDispatchLog[];
  deliverySummary?: {
    sentCount: number;
    simulatedCount: number;
    failedCount: number;
    totalAttempts: number;
  };
}

export interface EmergencyContact {
  id: string;
  childId?: string | null;
  name: string;
  relation: string;
  phone: string;
  email?: string | null;
  priorityOrder: number;
  notifyOnSos: boolean;
  preferredChannel: "in_app" | "sms" | "email" | "push";
  isPrimary: boolean;
  status: "verified" | "pending";
  verificationStatus?: "unverified" | "verified" | "invalid";
}

export interface GuardianAccount {
  id: string;
  name: string;
  email: string;
  phone: string;
  familyCode: string;
  linkedChildren: string[];
}

export interface RegisteredChild {
  id: string;
  name: string;
  username: string;
  email?: string;
  school: string;
  grade: string;
  familyCode: string;
  avatarColor?: string;
  initials?: string;
  verified?: boolean;
  requireGuardianFriendApproval?: boolean;
  status?: string;
  createdAt?: string;
}

export type GuardianTab =
  | "overview"
  | "activity"
  | "connections"
  | "safety_events"
  | "screen_time"
  | "emergency_contacts"
  | "privacy_audit"
  | "settings";

interface SocialStateContextType {
  role: "child" | "guardian" | "emergency";
  loggedInRole: "child" | "guardian";
  setRole: (role: "child" | "guardian" | "emergency") => void;
  activeTab: string;
  setActiveTab: (tab: string) => void;
  guardianTab: GuardianTab;
  setGuardianTab: (tab: GuardianTab) => void;
  currentUser: User;
  setCurrentUser: React.Dispatch<React.SetStateAction<User>>;
  stories: Story[];
  posts: Post[];
  friends: User[];
  friendRequests: FriendRequest[];
  parentPendingRequests: FriendRequest[];
  awaitingGuardianRequests: FriendRequest[];
  outgoingRequests: FriendRequest[];
  declinedRequests: FriendRequest[];
  sentRequestIds: string[];
  chats: ChatThread[];
  activeChatId: string;
  setActiveChatId: (id: string) => void;
  startChatWithUser: (user: {
    id: string;
    name: string;
    username: string;
    initials: string;
    avatarColor: string;
    school?: string;
  }) => string;
  files: SharedFileItem[];
  notifications: SocialNotification[];
  unreadNotificationsCount: number;
  safetyEvents: SafetyEvent[];
  reports: SafetyReportItem[];
  blockedUsers: BlockedUserEntry[];
  sosState: {
    id?: string;
    active: boolean;
    status?: string;
    sentAt?: string;
    locationShared: boolean;
    childName?: string;
    acknowledgedAt?: string | null;
    acknowledgedByName?: string | null;
    dispatchAttempts?: number;
    dispatchLogs?: SosDispatchLog[];
    deliverySummary?: {
      sentCount: number;
      simulatedCount: number;
      failedCount: number;
      totalAttempts: number;
    };
  };
  sosHistory: SosRequestRecord[];
  restrictedContacts: string[];
  restrictionsList: RestrictedContactEntry[];
  emergencyContacts: EmergencyContact[];
  screenTimeData: ScreenTimeResponseDto | null;
  guardianOverview: GuardianOverviewResponseDto | null;
  guardianActivity: { childOverviews: any[]; childAggregates?: any[]; summaries: any[]; privacyNotice?: string } | null;
  guardianPreferences: GuardianPreferencesDto | null;
  selectedGuardianChildId: string | null;
  setSelectedGuardianChildId: (childId: string | null) => void;
  sectionStatus: Record<ResourceSection, AsyncSectionState>;
  retrySection: (section: ResourceSection) => Promise<void>;
  
  // Auth state & actions
  isAuthenticated: boolean;
  isSessionChecking: boolean;
  sessionNotice: string | null;
  clearSessionNotice: () => void;
  unauthorizedNotice: string | null;
  setUnauthorizedNotice: (notice: string | null) => void;
  setIsAuthenticated: (auth: boolean) => void;
  guardianAccount: GuardianAccount;
  registeredChildren: RegisteredChild[];
  login: (role: "child" | "guardian", usernameOrEmail?: string, password?: string) => Promise<{ success: boolean; error?: string }>;
  logout: () => Promise<void>;
  registerGuardian: (data: { name: string; email: string; phone: string; password?: string }) => Promise<{ success: boolean; familyCode: string; error?: string }>;
  registerChildForGuardian: (data: {
    name: string;
    username: string;
    password: string;
    school?: string;
    grade?: string;
    email?: string;
  }) => Promise<{ success: boolean; error?: string; child?: RegisteredChild }>;
  refreshRegisteredChildren: () => Promise<void>;
  updateChildProfile: (data: { school: string; grade: string; status: string }) => Promise<boolean>;
  
  // Actions
  sendFriendRequest: (
    target: { id: string; name: string; username: string; initials: string; avatarColor: string; school?: string },
    note?: string
  ) => Promise<boolean>;
  acceptFriendRequest: (id: string) => Promise<boolean>;
  declineFriendRequest: (id: string) => Promise<boolean>;
  cancelOutgoingRequest: (requestId: string) => Promise<boolean>;
  removeFriend: (friendId: string, name: string, childId?: string) => Promise<boolean>;
  approveRequestByParent: (requestId: string) => Promise<boolean>;
  rejectRequestByParent: (requestId: string) => Promise<boolean>;
  updateChildFriendPolicy: (childId: string, requireApproval: boolean) => Promise<boolean>;
  blockUser: (userId: string, name: string, childId?: string) => Promise<boolean>;
  unblockUser: (userId: string, name: string, childId?: string) => Promise<boolean>;
  reportUser: (
    userId: string,
    name: string,
    reason: string,
    notes: string,
    options?: {
      targetType?: "user" | "post" | "comment" | "story" | "message_reference";
      targetId?: string;
    }
  ) => Promise<{ ok: boolean; reportId?: string; status?: string; error?: string }>;
  updateReportStatus: (data: {
    reportId: string;
    status: "under_review" | "action_taken" | "dismissed";
    reviewDecision?:
      | "none"
      | "acknowledged"
      | "warning_issued"
      | "contact_restricted"
      | "user_blocked"
      | "content_removed"
      | "dismissed";
    resolutionNotes?: string;
  }) => Promise<boolean>;
  sendMessage: (
    chatId: string,
    text: string,
    attachment?: FileAttachment
  ) => Promise<{ ok: boolean; error?: string }>;
  loadConversationHistory: (chatId: string, opts?: { beforeId?: string; limit?: number; silent?: boolean }) => Promise<void>;
  markChatAsRead: (chatId: string) => Promise<void>;
  triggerSOS: (locationShared?: boolean, clientRequestId?: string) => Promise<boolean>;
  acknowledgeSOS: (sosId?: string) => Promise<boolean>;
  retrySOSDispatch: (sosId: string) => Promise<boolean>;
  cancelSOS: () => Promise<boolean>;
  addEmergencyContact: (data: {
    name: string;
    relation: string;
    phone: string;
    email?: string;
    childId?: string;
    priorityOrder?: number;
    notifyOnSos?: boolean;
    preferredChannel?: "in_app" | "sms" | "email" | "push";
  }) => Promise<boolean>;
  updateEmergencyContact: (data: {
    id: string;
    name?: string;
    relation?: string;
    phone?: string;
    email?: string;
    childId?: string;
    priorityOrder?: number;
    notifyOnSos?: boolean;
    preferredChannel?: "in_app" | "sms" | "email" | "push";
    verify?: boolean;
  }) => Promise<boolean>;
  deleteEmergencyContact: (id: string) => Promise<boolean>;
  saveScreenTimeSettings: (dailyLimitHours: number, curfewTime: string, childId?: string) => Promise<boolean>;
  loadScreenTimeForChild: (childId?: string) => Promise<void>;
  saveGuardianSettings: (data: {
    smsAlertsEnabled?: boolean;
    pushAlertsEnabled?: boolean;
    emailDigestEnabled?: boolean;
    sosInstantAlert?: boolean;
    weeklyActivityDigest?: boolean;
    defaultDailyLimitHours?: number;
    defaultCurfewTime?: string;
    timezone?: string;
    requireApprovalForNewChildren?: boolean;
  }) => Promise<boolean>;
  shareFile: (data: {
    file?: File;
    name: string;
    size: string;
    type: "pdf" | "ppt" | "image" | "doc" | "other";
    course: string;
    visibility?: "private" | "shared_friends" | "circle";
  }) => Promise<boolean>;
  downloadFile: (fileId: string, filename: string) => Promise<void>;
  deleteFile: (fileId: string) => Promise<boolean>;
  likePost: (postId: string) => void;
  addComment: (postId: string, text: string) => void;
  createPost: (
    content: string,
    attachment?: FileAttachment,
    asClassmate?: { name: string; username: string; initials: string; avatarColor: string }
  ) => void;
  deletePost: (postId: string) => void;
  isCreatePostOpen: boolean;
  setIsCreatePostOpen: (open: boolean) => void;
  openCreatePost: () => void;
  closeCreatePost: () => void;
  loadNotifications: (filter?: "active" | "unread" | "archived" | "all") => Promise<void>;
  markNotificationsRead: (notificationId?: string) => Promise<void>;
  archiveNotification: (notificationId: string) => Promise<void>;
  deleteNotification: (notificationId: string) => Promise<void>;
  
  // Story Actions
  addStory: (data: {
    content: string;
    type?: "text" | "photo";
    caption?: string;
    backgroundGradient?: string;
    tag?: string;
    asClassmate?: { name: string; username: string; initials: string; avatarColor: string };
  }) => void;
  viewStory: (storyId: string) => void;
  likeStoryItem: (storyId: string, itemId: string) => void;
  deleteStoryItem: (storyId: string, itemId: string) => void;
  replyToStory: (storyId: string, message: string) => void;
  
  // Guardian Actions
  markEventReviewed: (eventId: string, options?: { reviewDecision?: string; resolutionNotes?: string }) => Promise<boolean>;
  restrictContact: (contactId: string, contactName: string, childId?: string, reason?: string) => Promise<boolean>;
  unrestrictContact: (contactId: string, childId?: string) => Promise<boolean>;
  resolveSafetyEvent: (eventId: string, options?: { reviewDecision?: string; resolutionNotes?: string }) => Promise<boolean>;
}

const SocialStateContext = createContext<SocialStateContextType | undefined>(undefined);

export function SocialStateProvider({ children }: { children: React.ReactNode }) {
  const [loggedInRole, setLoggedInRole] = useState<"child" | "guardian">("child");
  const [role, setRoleState] = useState<"child" | "guardian" | "emergency">("child");

  const setRole = (newRole: "child" | "guardian" | "emergency") => {
    if (loggedInRole === "child" && newRole === "guardian") {
      toast.error("Access Restricted: Child accounts cannot access the Guardian Portal. Please sign out and log in as a guardian.");
      return;
    }
    if (loggedInRole === "guardian" && newRole === "child") {
      toast.error("Access Restricted: Guardian accounts cannot access the Child Social Network. Please sign out and log in as a child.");
      return;
    }
    setRoleState(newRole);
  };

  const [activeTab, setActiveTab] = useState<string>("home");
  const [guardianTab, setGuardianTab] = useState<GuardianTab>("overview");
  
  const INITIAL_SECTION_STATUS: Record<ResourceSection, AsyncSectionState> = {
    children: { loading: false, error: null },
    posts: { loading: false, error: null },
    stories: { loading: false, error: null },
    friends: { loading: false, error: null },
    chats: { loading: false, error: null },
    files: { loading: false, error: null },
    notifications: { loading: false, error: null },
    safetyEvents: { loading: false, error: null },
    emergencyContacts: { loading: false, error: null },
    screenTime: { loading: false, error: null },
    activity: { loading: false, error: null },
    overview: { loading: false, error: null },
    settings: { loading: false, error: null },
    sos: { loading: false, error: null }
  };

  // Auth state validated strictly against server session on mount
  const [isAuthenticated, setIsAuthenticated] = useState<boolean>(false);
  const isAuthenticatedRef = useRef<boolean>(false);
  useEffect(() => {
    isAuthenticatedRef.current = isAuthenticated;
  }, [isAuthenticated]);

  const [isSessionChecking, setIsSessionChecking] = useState<boolean>(true);
  const [sessionNotice, setSessionNotice] = useState<string | null>(null);
  const clearSessionNotice = useCallback(() => setSessionNotice(null), []);
  const [unauthorizedNotice, setUnauthorizedNotice] = useState<string | null>(null);

  const [sectionStatus, setSectionStatus] = useState<Record<ResourceSection, AsyncSectionState>>(INITIAL_SECTION_STATUS);
  const setSectionState = useCallback((section: ResourceSection, loading: boolean, error: string | null = null) => {
    setSectionStatus(prev => ({
      ...prev,
      [section]: { loading, error }
    }));
  }, []);

  const [guardianAccount, setGuardianAccount] = useState<GuardianAccount>({
    id: "",
    name: "",
    email: "",
    phone: "",
    familyCode: "",
    linkedChildren: []
  });

  const [registeredChildren, setRegisteredChildren] = useState<RegisteredChild[]>([]);

  const refreshRegisteredChildren = useCallback(async () => {
    if (!isAuthenticated || loggedInRole !== "guardian") return;
    setSectionState("children", true, null);
    try {
      const res = await fetchChildrenWithPhp();
      if (res && Array.isArray(res.children)) {
        setRegisteredChildren(res.children.map(c => ({
          id: c.id,
          name: c.name,
          username: c.username,
          email: c.email,
          school: c.school || "SafeSphere Circle",
          grade: c.grade || "Age 13",
          familyCode: c.familyCode || guardianAccount.familyCode,
          avatarColor: c.avatarColor,
          initials: c.initials,
          verified: c.verified,
          requireGuardianFriendApproval: c.requireGuardianFriendApproval ?? true,
          status: c.status,
          createdAt: c.createdAt || undefined
        })));
      }
      setSectionState("children", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        const msg = err?.message || "Failed to load linked children.";
        setSectionState("children", false, msg);
        toast.error(msg);
      } else {
        setSectionState("children", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, guardianAccount.familyCode, setSectionState]);

  useEffect(() => {
    if (isAuthenticated && loggedInRole === "guardian") {
      void refreshRegisteredChildren();
    }
  }, [isAuthenticated, loggedInRole, guardianAccount.id, refreshRegisteredChildren]);

  const [currentUser, setCurrentUser] = useState<User>({
    id: "",
    name: "",
    username: "",
    initials: "SS",
    avatarColor: "bg-indigo-600",
    school: "SafeSphere Circle",
    grade: "Age 13",
    verified: true,
    status: "Active now",
    createdAt: null
  });

  const [stories, setStories] = useState<Story[]>([]);

  const loadStories = useCallback(async () => {
    if (!isAuthenticated || loggedInRole !== "child" || !currentUser.id) return;
    setSectionState("stories", true, null);
    try {
      const data = await fetchStoriesWithPhp();
      setStories(Array.isArray(data.stories) ? data.stories : []);
      setSectionState("stories", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("stories", false, err?.message || "Failed to load stories.");
      } else {
        setSectionState("stories", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, currentUser?.id, setSectionState]);

  useEffect(() => {
    if (isAuthenticated && loggedInRole === "child" && currentUser.id) {
      void loadStories();
    }
  }, [isAuthenticated, loggedInRole, currentUser.id, loadStories]);

  const [friends, setFriends] = useState<User[]>([]);
  const [friendRequests, setFriendRequests] = useState<FriendRequest[]>([]);
  const [parentPendingRequests, setParentPendingRequests] = useState<FriendRequest[]>([]);
  const [awaitingGuardianRequests, setAwaitingGuardianRequests] = useState<FriendRequest[]>([]);
  const [outgoingRequests, setOutgoingRequests] = useState<FriendRequest[]>([]);
  const [declinedRequests, setDeclinedRequests] = useState<FriendRequest[]>([]);
  const [sentRequestIds, setSentRequestIds] = useState<string[]>([]);

  const loadFriendsAndRequests = useCallback(async () => {
    if (!isAuthenticated) return;
    const isGuardian = loggedInRole === "guardian";
    if (isGuardian && registeredChildren.length === 0) {
      setFriendRequests([]);
      setParentPendingRequests([]);
      setAwaitingGuardianRequests([]);
      setOutgoingRequests([]);
      setDeclinedRequests([]);
      setSentRequestIds([]);
      setFriends([]);
      setSectionState("friends", false, null);
      return;
    }

    setSectionState("friends", true, null);
    try {
      const [reqData, fData] = await Promise.all([
        fetchFriendRequestsWithPhp(),
        fetchFriendsWithPhp()
      ]);
      const sentList = Array.isArray(reqData.sent) ? reqData.sent : [];
      setFriendRequests(Array.isArray(reqData.childPending) ? reqData.childPending : []);
      setParentPendingRequests(Array.isArray(reqData.parentPending) ? reqData.parentPending : []);
      setAwaitingGuardianRequests(Array.isArray(reqData.awaitingGuardian) ? reqData.awaitingGuardian : []);
      setOutgoingRequests(sentList);
      setDeclinedRequests(Array.isArray(reqData.declined) ? reqData.declined : []);
      setSentRequestIds(
        Array.from(
          new Set(
            sentList
              .flatMap((s: any) => [s.receiverId, s.receiverUsername])
              .filter(Boolean)
          )
        )
      );
      setFriends(Array.isArray(fData.friends) ? fData.friends : []);
      setSectionState("friends", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("friends", false, err?.message || "Failed to load friends and connection requests.");
      } else {
        setSectionState("friends", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, registeredChildren, setSectionState]);

  useEffect(() => {
    if (isAuthenticated) {
      void loadFriendsAndRequests();
    }
  }, [isAuthenticated, loadFriendsAndRequests]);

  const [isCreatePostOpen, setIsCreatePostOpen] = useState(false);
  const openCreatePost = () => setIsCreatePostOpen(true);
  const closeCreatePost = () => setIsCreatePostOpen(false);

  const [posts, setPosts] = useState<Post[]>([]);

  const loadPosts = useCallback(async () => {
    if (!isAuthenticated || loggedInRole !== "child" || !currentUser.id) return;
    setSectionState("posts", true, null);
    try {
      const data = await fetchPostsWithPhp();
      setPosts(Array.isArray(data.posts) ? data.posts : []);
      setSectionState("posts", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("posts", false, err?.message || "Failed to fetch feed posts.");
      } else {
        setSectionState("posts", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, currentUser?.id, setSectionState]);

  useEffect(() => {
    if (isAuthenticated && loggedInRole === "child" && currentUser.id) {
      void loadPosts();
    }
  }, [isAuthenticated, loggedInRole, currentUser.id, loadPosts]);

  const [chats, setChats] = useState<ChatThread[]>([]);
  const markingReadRef = useRef<Record<string, boolean>>({});
  const isLoggingOutRef = useRef<boolean>(false);

  const loadChats = useCallback(async (backgroundPoll = false) => {
    if (isLoggingOutRef.current || !isAuthenticated || loggedInRole !== "child" || !currentUser?.id) return;
    if (backgroundPoll && typeof document !== "undefined" && document.visibilityState === "hidden") {
      return;
    }
    if (!backgroundPoll) {
      setSectionState("chats", true, null);
    }
    try {
      const data = await fetchChatsWithPhp(30);
      const serverChats: ChatThread[] = Array.isArray(data.chats) ? data.chats : [];
      setChats(prev => {
        const prevById = new Map(prev.map(c => [c.id, c]));
        const prevByPartnerId = new Map(prev.map(c => [c.partnerId, c]));
        const merged = serverChats.map(sc => {
          const existing = prevById.get(sc.id) || prevByPartnerId.get(sc.partnerId);
          if (!existing) return sc;
          if (existing.id !== sc.id) {
            setActiveChatId(curr => (curr === existing.id ? sc.id : curr));
          }

          // Merge any already-loaded older history messages + any still-sending drafts safely
          const serverIds = new Set(sc.messages.map(m => m.id));
          const preservedEarlier = existing.messages.filter(
            m => !serverIds.has(m.id) && m.status !== "sending"
          );
          const pendingSending = existing.messages.filter(m => m.status === "sending");
          const combinedMessages =
            preservedEarlier.length > 0 || pendingSending.length > 0
              ? [...preservedEarlier, ...sc.messages, ...pendingSending]
              : sc.messages;

          return {
            ...sc,
            hasMore: existing.messages.length > sc.messages.length ? existing.hasMore : sc.hasMore,
            nextBeforeId:
              existing.messages.length > sc.messages.length ? existing.nextBeforeId : sc.nextBeforeId,
            historyError: existing.historyError ?? null,
            isLoadingHistory: existing.isLoadingHistory ?? false,
            isLoadingMore: existing.isLoadingMore ?? false,
            messages: combinedMessages
          };
        });

        // Preserve any freshly started empty draft threads that have not sent a first message yet
        const serverPartnerIds = new Set(serverChats.map(c => c.partnerId));
        for (const existing of prev) {
          if (!serverPartnerIds.has(existing.partnerId) && existing.messages.length === 0) {
            merged.push(existing);
          }
        }
        return merged;
      });
      setSectionState("chats", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("chats", false, err?.message || "Failed to fetch conversations.");
      } else {
        setSectionState("chats", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, currentUser?.id, setSectionState]);

  const loadConversationHistory = useCallback(
    async (chatId: string, opts?: { beforeId?: string; limit?: number; silent?: boolean }) => {
      if (isLoggingOutRef.current || !isAuthenticated || loggedInRole !== "child" || !chatId) return;
      const targetChat = chats.find(c => c.id === chatId);
      const isLoadMore = Boolean(opts?.beforeId);
      const isSilent = Boolean(opts?.silent);

      if (!isSilent) {
        setChats(prev =>
          prev.map(c =>
            c.id === chatId
              ? {
                  ...c,
                  isLoadingHistory: !isLoadMore,
                  isLoadingMore: isLoadMore,
                  historyError: null
                }
              : c
          )
        );
      }

      try {
        const res = await fetchMessagesWithPhp({
          chatId,
          partnerId: targetChat?.partnerId,
          beforeId: opts?.beforeId,
          limit: opts?.limit ?? 30
        });
        const fetchedMsgs: Message[] = Array.isArray(res.messages) ? res.messages : [];
        const resolvedId = res.chatId || chatId;
        if (resolvedId !== chatId) {
          setActiveChatId(curr => (curr === chatId ? resolvedId : curr));
        }
        setChats(prev =>
          prev.map(c => {
            if (c.id !== chatId && c.id !== resolvedId) return c;
            if (isLoadMore) {
              const existingIds = new Set(c.messages.map(m => m.id));
              const olderOnly = fetchedMsgs.filter(m => !existingIds.has(m.id));
              return {
                ...c,
                messages: [...olderOnly, ...c.messages],
                hasMore: Boolean(res.hasMore),
                nextBeforeId: res.nextBeforeId ?? null,
                isLoadingHistory: false,
                isLoadingMore: false,
                historyError: null
              };
            }
            const fetchedIds = new Set(fetchedMsgs.map(m => m.id));
            const preservedOlder = c.messages.filter(m => !fetchedIds.has(m.id) && m.status !== "sending");
            const pendingSending = c.messages.filter(m => m.status === "sending");
            const mergedMsgs =
              preservedOlder.length > 0 || pendingSending.length > 0
                ? [...preservedOlder, ...fetchedMsgs, ...pendingSending]
                : fetchedMsgs;
            return {
              ...c,
              id: resolvedId,
              messages: mergedMsgs,
              hasMore: c.messages.length > fetchedMsgs.length ? c.hasMore : Boolean(res.hasMore),
              nextBeforeId: c.messages.length > fetchedMsgs.length ? c.nextBeforeId : (res.nextBeforeId ?? null),
              unreadCount: res.unreadCount ?? c.unreadCount,
              isLoadingHistory: false,
              isLoadingMore: false,
              historyError: null
            };
          })
        );
      } catch (err: any) {
        if (err?.status === 401) return;
        const msg = err?.message || "Failed to load conversation history.";
        setChats(prev =>
          prev.map(c =>
            c.id === chatId
              ? {
                  ...c,
                  isLoadingHistory: false,
                  isLoadingMore: false,
                  historyError: msg
                }
              : c
          )
        );
      }
    },
    [isAuthenticated, loggedInRole, chats]
  );

  const markChatAsRead = useCallback(
    async (chatId: string) => {
      if (!isAuthenticated || loggedInRole !== "child" || !chatId) return;
      const targetChat = chats.find(c => c.id === chatId);
      if (!targetChat || targetChat.unreadCount === 0 || targetChat.isRestricted) return;
      if (markingReadRef.current[chatId]) return;

      markingReadRef.current[chatId] = true;
      try {
        await markMessagesReadWithPhp({
          chatId: targetChat.id,
          partnerId: targetChat.partnerId
        });
        setChats(prev =>
          prev.map(c =>
            c.id === chatId
              ? {
                  ...c,
                  unreadCount: 0,
                  messages: c.messages.map(m => (!m.isYou ? { ...m, status: "read" } : m))
                }
              : c
          )
        );
      } catch (err: any) {
        if (err?.status !== 401) {
          console.error("Failed to mark messages read:", err);
        }
      } finally {
        markingReadRef.current[chatId] = false;
      }
    },
    [isAuthenticated, loggedInRole, chats]
  );

  useEffect(() => {
    if (!isAuthenticated || loggedInRole !== "child" || !currentUser?.id) return;
    void loadChats(false);
    const interval = setInterval(() => {
      void loadChats(true);
    }, 2500);
    const handleWakeup = () => {
      if (typeof document !== "undefined" && document.visibilityState === "visible") {
        void loadChats(true);
      }
    };
    window.addEventListener("focus", handleWakeup);
    document.addEventListener("visibilitychange", handleWakeup);
    return () => {
      clearInterval(interval);
      window.removeEventListener("focus", handleWakeup);
      document.removeEventListener("visibilitychange", handleWakeup);
    };
  }, [isAuthenticated, loggedInRole, currentUser?.id, loadChats]);

  const [activeChatId, setActiveChatId] = useState<string>("");

  const [files, setFiles] = useState<SharedFileItem[]>([]);

  const loadFiles = useCallback(async () => {
    if (!isAuthenticated || loggedInRole !== "child" || !currentUser.id) return;
    setSectionState("files", true, null);
    try {
      const data = await fetchFilesWithPhp();
      setFiles(Array.isArray(data.files) ? data.files : []);
      setSectionState("files", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("files", false, err?.message || "Failed to load shared files.");
      } else {
        setSectionState("files", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, currentUser?.id, setSectionState]);

  useEffect(() => {
    if (isAuthenticated && loggedInRole === "child" && currentUser.id) {
      void loadFiles();
    }
  }, [isAuthenticated, loggedInRole, currentUser.id, loadFiles]);

  const [notifications, setNotifications] = useState<SocialNotification[]>([]);
  const [unreadNotificationsCount, setUnreadNotificationsCount] = useState<number>(0);

  const loadNotifications = useCallback(async (filter: "active" | "unread" | "archived" | "all" = "active") => {
    if (!isAuthenticated) return;
    setSectionState("notifications", true, null);
    try {
      const data = await fetchNotificationsWithPhp(filter);
      const list = Array.isArray(data.notifications) ? data.notifications : [];
      setNotifications(list);
      setUnreadNotificationsCount(
        typeof data.unreadCount === "number"
          ? data.unreadCount
          : list.filter((n: SocialNotification) => !n.read && !n.archived).length
      );
      setSectionState("notifications", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("notifications", false, err?.message || "Failed to fetch notifications.");
      } else {
        setSectionState("notifications", false, null);
      }
    }
  }, [isAuthenticated, setSectionState]);

  useEffect(() => {
    if (isAuthenticated) {
      void loadNotifications();
    }
  }, [isAuthenticated, currentUser?.id, guardianAccount?.id, loadNotifications]);

  const [restrictedContacts, setRestrictedContacts] = useState<string[]>([]);
  const [restrictionsList, setRestrictionsList] = useState<RestrictedContactEntry[]>([]);
  const [blockedUsers, setBlockedUsers] = useState<BlockedUserEntry[]>([]);
  const [reports, setReports] = useState<SafetyReportItem[]>([]);
  const [emergencyContacts, setEmergencyContacts] = useState<EmergencyContact[]>([]);
  const [safetyEvents, setSafetyEvents] = useState<SafetyEvent[]>([]);
  const [screenTimeData, setScreenTimeData] = useState<ScreenTimeResponseDto | null>(null);
  const [guardianOverview, setGuardianOverview] = useState<GuardianOverviewResponseDto | null>(null);
  const [guardianActivity, setGuardianActivity] = useState<{
    childOverviews: any[];
    childAggregates?: any[];
    summaries: any[];
    privacyNotice?: string;
  } | null>(null);
  const [guardianPreferences, setGuardianPreferences] = useState<GuardianPreferencesDto | null>(null);
  const [selectedGuardianChildId, setSelectedGuardianChildId] = useState<string | null>(null);
  const [sosState, setSosState] = useState<{
    id?: string;
    active: boolean;
    status?: string;
    sentAt?: string;
    locationShared: boolean;
    childName?: string;
    acknowledgedAt?: string | null;
    acknowledgedByName?: string | null;
    dispatchAttempts?: number;
    dispatchLogs?: SosDispatchLog[];
    deliverySummary?: {
      sentCount: number;
      simulatedCount: number;
      failedCount: number;
      totalAttempts: number;
    };
  }>({
    active: false,
    locationShared: false
  });
  const [sosHistory, setSosHistory] = useState<SosRequestRecord[]>([]);

  const loadSafetyAndRestrictions = useCallback(async () => {
    if (!isAuthenticated) return;
    setSectionState("safetyEvents", true, null);
    try {
      const [rData, bData, repData] = await Promise.all([
        fetchRestrictedContactsWithPhp(),
        fetchBlockedUsersWithPhp(),
        fetchReportsWithPhp()
      ]);
      setRestrictedContacts(Array.isArray(rData.restrictedIds) ? rData.restrictedIds : []);
      setRestrictionsList(Array.isArray(rData.restrictions) ? rData.restrictions : []);
      setBlockedUsers(Array.isArray(bData.blockedUsers) ? bData.blockedUsers : []);
      setReports(Array.isArray(repData.reports) ? repData.reports : []);

      if (loggedInRole === "guardian") {
        const sData = await fetchSafetyEventsWithPhp();
        setSafetyEvents(Array.isArray(sData.events) ? sData.events : []);
      } else {
        setSafetyEvents([]);
      }
      setSectionState("safetyEvents", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("safetyEvents", false, err?.message || "Failed to load safety events and restrictions.");
      } else {
        setSectionState("safetyEvents", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, setSectionState]);

  useEffect(() => {
    if (isAuthenticated) {
      void loadSafetyAndRestrictions();
    }
  }, [isAuthenticated, loggedInRole, currentUser?.id, guardianAccount?.id, registeredChildren, loadSafetyAndRestrictions]);

  const mapEmergencyContactDto = (c: any): EmergencyContact => ({
    id: c.id,
    childId: c.childId ?? null,
    name: c.name,
    relation: c.relation,
    phone: c.phone,
    email: c.email ?? null,
    priorityOrder: Number(c.priorityOrder ?? 1),
    notifyOnSos: c.notifyOnSos !== undefined ? Boolean(c.notifyOnSos) : true,
    preferredChannel: c.preferredChannel || "sms",
    isPrimary: Boolean(c.isPrimary),
    status: c.verified ? "verified" : "pending",
    verificationStatus: c.verificationStatus || (c.verified ? "verified" : "unverified")
  });

  const loadEmergencyContacts = useCallback(async () => {
    if (!isAuthenticated) return;
    setSectionState("emergencyContacts", true, null);
    try {
      const res = await fetchEmergencyContactsWithPhp();
      setEmergencyContacts(
        Array.isArray(res.contacts) ? res.contacts.map(mapEmergencyContactDto) : []
      );
      setSectionState("emergencyContacts", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("emergencyContacts", false, err?.message || "Failed to load emergency contacts.");
      } else {
        setSectionState("emergencyContacts", false, null);
      }
    }
  }, [isAuthenticated, setSectionState]);

  const loadSosStatus = useCallback(async () => {
    if (!isAuthenticated) return;
    setSectionState("sos", true, null);
    try {
      const res = await fetchSosStatusWithPhp();
      if (res?.sos) {
        setSosState({
          id: res.sos.id,
          active: Boolean(res.active),
          status: res.sos.status,
          sentAt: res.sos.sentAt,
          locationShared: Boolean(res.sos.locationShared),
          childName: res.sos.childName,
          acknowledgedAt: res.sos.acknowledgedAt ?? null,
          acknowledgedByName: res.sos.acknowledgedByName ?? null,
          dispatchAttempts: Number(res.sos.dispatchAttempts ?? 0),
          dispatchLogs: Array.isArray(res.sos.dispatchLogs) ? res.sos.dispatchLogs : [],
          deliverySummary: res.sos.deliverySummary
        });
      } else {
        setSosState({ active: false, locationShared: false });
      }
      if (loggedInRole === "guardian") {
        const hRes = await fetchSosHistoryWithPhp();
        setSosHistory(Array.isArray(hRes.history) ? hRes.history : []);
      } else {
        setSosHistory([]);
      }
      setSectionState("sos", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("sos", false, err?.message || "Failed to load SOS alert status.");
      } else {
        setSectionState("sos", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, setSectionState]);

  useEffect(() => {
    if (isAuthenticated) {
      void loadEmergencyContacts();
      void loadSosStatus();
    }
  }, [isAuthenticated, currentUser?.id, guardianAccount?.id, loadEmergencyContacts, loadSosStatus]);

  const loadScreenTime = useCallback(async (childId?: string) => {
    if (!isAuthenticated || loggedInRole !== "guardian") return;
    setSectionState("screenTime", true, null);
    try {
      const targetId = childId ?? selectedGuardianChildId ?? undefined;
      const data = await fetchScreenTimeWithPhp(targetId);
      setScreenTimeData(data);
      setSectionState("screenTime", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("screenTime", false, err?.message || "Failed to fetch screen-time metrics.");
      } else {
        setSectionState("screenTime", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, selectedGuardianChildId, setSectionState]);

  const loadGuardianOverview = useCallback(async (childId?: string) => {
    if (!isAuthenticated || loggedInRole !== "guardian") return;
    setSectionState("overview", true, null);
    try {
      const targetId = childId ?? selectedGuardianChildId ?? undefined;
      const data = await fetchGuardianOverviewWithPhp(targetId);
      setGuardianOverview(data);
      setSectionState("overview", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("overview", false, err?.message || "Failed to load guardian overview.");
      } else {
        setSectionState("overview", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, selectedGuardianChildId, setSectionState]);

  const loadGuardianActivity = useCallback(async (childId?: string) => {
    if (!isAuthenticated || loggedInRole !== "guardian") return;
    setSectionState("activity", true, null);
    try {
      const targetId = childId ?? selectedGuardianChildId ?? undefined;
      const data = await fetchGuardianActivityWithPhp(targetId, "weekly");
      setGuardianActivity({
        childOverviews: Array.isArray(data.childOverviews) ? data.childOverviews : [],
        childAggregates: Array.isArray(data.childAggregates) ? data.childAggregates : [],
        summaries: Array.isArray(data.summaries) ? data.summaries : [],
        privacyNotice: data.privacyNotice
      });
      setSectionState("activity", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("activity", false, err?.message || "Failed to fetch guardian activity summaries.");
      } else {
        setSectionState("activity", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, selectedGuardianChildId, setSectionState]);

  const loadGuardianSettings = useCallback(async () => {
    if (!isAuthenticated || loggedInRole !== "guardian") return;
    setSectionState("settings", true, null);
    try {
      const data = await fetchGuardianSettingsWithPhp();
      setGuardianPreferences(data.preferences || null);
      setSectionState("settings", false, null);
    } catch (err: any) {
      if (err?.status !== 401) {
        setSectionState("settings", false, err?.message || "Failed to load guardian settings.");
      } else {
        setSectionState("settings", false, null);
      }
    }
  }, [isAuthenticated, loggedInRole, setSectionState]);

  useEffect(() => {
    if (isAuthenticated && loggedInRole === "guardian") {
      void loadScreenTime();
      void loadGuardianActivity();
      void loadGuardianOverview();
      void loadGuardianSettings();
    }
  }, [
    isAuthenticated,
    loggedInRole,
    guardianAccount?.id,
    registeredChildren,
    selectedGuardianChildId,
    loadScreenTime,
    loadGuardianActivity,
    loadGuardianOverview,
    loadGuardianSettings
  ]);

  const activeScreenTimeEndRef = useRef<(() => Promise<void>) | null>(null);

  // Observed in-app child screen-time session tracker (only tracks active time inside SafeSphere)
  useEffect(() => {
    if (!isAuthenticated || loggedInRole !== "child" || !currentUser?.id) return;

    const category: "study" | "social_feed" | "messaging" | "files" | "other" =
      activeTab === "messages"
        ? "messaging"
        : activeTab === "files"
        ? "files"
        : activeTab === "home" || activeTab === "feed" || activeTab === "profile"
        ? "social_feed"
        : "study";

    const browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone || "UTC";
    const clientSessionKey = `st_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 7)}`;
    const startedMs = Date.now();
    const getElapsedSeconds = () => Math.max(1, Math.round((Date.now() - startedMs) / 1000));
    let sessionId: string | undefined;
    let ended = false;

    void sendScreenTimeSessionWithPhp({
      action: "start",
      clientSessionKey,
      activityCategory: category,
      timezone: browserTz
    })
      .then(res => {
        if (!ended && res?.session?.id) {
          sessionId = res.session.id;
        }
      })
      .catch(() => {});

    const hbTimer = setInterval(() => {
      if (
        ended ||
        isLoggingOutRef.current ||
        typeof document === "undefined" ||
        document.visibilityState !== "visible"
      ) {
        return;
      }
      if (sessionId) {
        void sendScreenTimeSessionWithPhp({
          action: "heartbeat",
          sessionId,
          activityCategory: category,
          elapsedSeconds: getElapsedSeconds(),
          timezone: browserTz
        }).catch(() => {});
      }
    }, 30000);

    const endSession = async () => {
      if (ended || !sessionId) return;
      ended = true;
      if (activeScreenTimeEndRef.current === endSession) {
        activeScreenTimeEndRef.current = null;
      }
      try {
        await sendScreenTimeSessionWithPhp({
          action: "end",
          sessionId,
          activityCategory: category,
          elapsedSeconds: getElapsedSeconds(),
          timezone: browserTz
        });
      } catch {
        // Ignore network/unload close errors
      }
    };

    activeScreenTimeEndRef.current = endSession;
    const onPageHide = () => {
      void endSession();
    };
    window.addEventListener("pagehide", onPageHide);
    return () => {
      clearInterval(hbTimer);
      window.removeEventListener("pagehide", onPageHide);
      void endSession();
    };
  }, [isAuthenticated, loggedInRole, currentUser?.id, activeTab]);

  const retrySection = useCallback(async (section: ResourceSection) => {
    switch (section) {
      case "children":
        await refreshRegisteredChildren();
        break;
      case "posts":
        await loadPosts();
        break;
      case "stories":
        await loadStories();
        break;
      case "friends":
        await loadFriendsAndRequests();
        break;
      case "chats":
        await loadChats(false);
        break;
      case "files":
        await loadFiles();
        break;
      case "notifications":
        await loadNotifications();
        break;
      case "safetyEvents":
        await loadSafetyAndRestrictions();
        break;
      case "emergencyContacts":
        await loadEmergencyContacts();
        break;
      case "screenTime":
        await loadScreenTime();
        break;
      case "activity":
        await loadGuardianActivity();
        break;
      case "overview":
        await loadGuardianOverview();
        break;
      case "settings":
        await loadGuardianSettings();
        break;
      case "sos":
        await loadSosStatus();
        break;
    }
  }, [
    refreshRegisteredChildren,
    loadPosts,
    loadStories,
    loadFriendsAndRequests,
    loadChats,
    loadFiles,
    loadNotifications,
    loadSafetyAndRestrictions,
    loadEmergencyContacts,
    loadScreenTime,
    loadGuardianActivity,
    loadGuardianOverview,
    loadGuardianSettings,
    loadSosStatus
  ]);

  const clearClientSessionState = useCallback(() => {
    setInMemoryAuthToken(null);
    setIsAuthenticated(false);
    setLoggedInRole("child");
    setRoleState("child");
    setCurrentUser({
      id: "",
      name: "",
      username: "",
      initials: "SS",
      avatarColor: "bg-indigo-600",
      school: "SafeSphere Circle",
      grade: "Age 13",
      verified: true,
      status: "Active now",
      createdAt: null
    });
    setGuardianAccount({
      id: "",
      name: "",
      email: "",
      phone: "",
      familyCode: "",
      linkedChildren: []
    });
    setRegisteredChildren([]);
    setStories([]);
    setPosts([]);
    setFriends([]);
    setFriendRequests([]);
    setParentPendingRequests([]);
    setAwaitingGuardianRequests([]);
    setOutgoingRequests([]);
    setDeclinedRequests([]);
    setSentRequestIds([]);
    setChats([]);
    setFiles([]);
    setNotifications([]);
    setUnreadNotificationsCount(0);
    setRestrictedContacts([]);
    setRestrictionsList([]);
    setBlockedUsers([]);
    setReports([]);
    setEmergencyContacts([]);
    setSafetyEvents([]);
    setScreenTimeData(null);
    setGuardianOverview(null);
    setGuardianActivity(null);
    setGuardianPreferences(null);
    setSelectedGuardianChildId(null);
    setUnauthorizedNotice(null);
    setSosState({ active: false, locationShared: false });
    setSosHistory([]);
    setSectionStatus(INITIAL_SECTION_STATUS);
    try {
      const legacyKeys = [
        "safesphere_auth",
        "safesphere_user_role",
        "safesphere_token",
        "safesphere_current_user",
        "safesphere_guardian_account",
        "safesphere_registered_children",
        "safesphere_stories",
        "safesphere_friends",
        "safesphere_friend_requests",
        "safesphere_parent_pending_requests",
        "safesphere_sent_requests",
        "safesphere_posts",
        "safesphere_chats",
        "safesphere_files",
        "safesphere_restricted_contacts",
        "safesphere_safety_events"
      ];
      for (const k of legacyKeys) {
        localStorage.removeItem(k);
      }
    } catch {}
  }, []);

  // Validate active HTTP-only cookie session against server on mount and handle 401 expiry/revocation
  useEffect(() => {
    setOnUnauthorizedHandler(err => {
      const wasSignedIn = isAuthenticatedRef.current;
      clearClientSessionState();
      if (wasSignedIn) {
        const notice =
          err?.code === "TOKEN_EXPIRED"
            ? "Your SafeSphere session expired. Please sign in again."
            : "Your session has ended or was revoked. Please sign in again.";
        setSessionNotice(notice);
        toast.error(notice);
      }
    });

    let active = true;
    const bootstrapSession = async () => {
      try {
        try {
          localStorage.removeItem("safesphere_token");
        } catch {}

        const res = await fetchCurrentSessionWithPhp();
        if (!active || !res?.user) return;

        const u = res.user;
        setLoggedInRole(u.role);
        setRoleState(u.role);
        if (u.role === "child") {
          setCurrentUser({
            id: u.id,
            name: u.name,
            username: u.username,
            initials: u.initials || "ST",
            avatarColor: u.avatarColor || "bg-indigo-600",
            school: u.school || "SafeSphere Circle",
            grade: u.grade || "Age 13",
            verified: u.verified ?? true,
            status: u.status || "Active now",
            createdAt: u.createdAt ?? null
          });
        } else {
          setGuardianAccount({
            id: u.id,
            name: u.name,
            email: u.email || "",
            phone: u.phone || "",
            familyCode: u.familyCode || "",
            linkedChildren: []
          });
        }
        setSessionNotice(null);
        setIsAuthenticated(true);
      } catch (err: any) {
        if (active) {
          clearClientSessionState();
          if (err?.code === "TOKEN_EXPIRED") {
            setSessionNotice("Your previous session expired. Please sign in again.");
          }
        }
      } finally {
        if (active) {
          setIsSessionChecking(false);
        }
      }
    };

    void bootstrapSession();
    return () => {
      active = false;
      setOnUnauthorizedHandler(null);
    };
  }, [clearClientSessionState]);

  const sendFriendRequest = async (
    target: { id: string; name: string; username: string; initials: string; avatarColor: string; school?: string },
    note?: string
  ): Promise<boolean> => {
    const friendNote = note || "Hi! Let's connect on SafeSphere!";

    // Check if sensitive personal info is in note
    const sensitiveRegex = /where do you live|home address|phone number|call me at|meet me alone|\b\d{10}\b/i;
    if (sensitiveRegex.test(friendNote)) {
      const detail = `A personal boundary or contact disclosure pattern was detected in friend request note to ${target.name}.`;
      setSafetyEvents(prev => [
        {
          id: "ev-" + Date.now(),
          type: "contextual_risk",
          title: "Sensitive Privacy Inquiry in Friend Request Flagged",
          category: "Personal Information Inquiries",
          detail,
          timestamp: "Just now",
          severity: "medium",
          status: "open",
          signals: ["Keyword pattern matching privacy inquiry threshold"],
          recommendedAction: "Review personal boundary safety with your child."
        },
        ...prev
      ]);
      toast.warning("SafeSphere Advisory: Keep friend request notes friendly and safe.");

      createSafetyEventWithPhp({
        childId: currentUser.id,
        type: "contextual_risk",
        title: "Sensitive Privacy Inquiry in Friend Request Flagged",
        category: "Personal Information Inquiries",
        detail,
        severity: "medium",
        status: "open",
        signals: ["Keyword pattern matching privacy inquiry threshold"],
        recommendedAction: "Review personal boundary safety with your child.",
        relatedContactId: target.id,
        relatedContactName: target.name
      }).catch(err => console.error("Failed to record friend-request safety event:", err));
    }

    setSentRequestIds(prev => Array.from(new Set([...prev, target.id, target.username])));

    try {
      const res = await sendFriendRequestWithPhp({
        receiverId: target.id,
        receiverUsername: target.username,
        note: friendNote
      });
      if (res?.request) {
        setOutgoingRequests(prev => [res.request, ...prev.filter(r => r.id !== res.request.id)]);
      }
      toast.success(`Friend request sent to ${target.name}!`);
      void loadFriendsAndRequests();
      return true;
    } catch (err: any) {
      setSentRequestIds(prev => prev.filter(item => item !== target.id && item !== target.username));
      toast.error(err?.message || `Failed to send friend request to ${target.name}.`);
      return false;
    }
  };

  const acceptFriendRequest = async (id: string): Promise<boolean> => {
    const req = friendRequests.find(r => r.id === id);
    if (!req) return false;

    setFriendRequests(prev => prev.filter(r => r.id !== id));

    try {
      const res = await acceptFriendRequestWithPhp(id);
      if (res?.requiresGuardianApproval || res?.status === "accepted_pending_guardian") {
        const updatedReq: FriendRequest = {
          ...(res.request || req),
          status: "accepted_pending_guardian",
          parentApproved: false,
          requiresGuardianApproval: true
        };
        setAwaitingGuardianRequests(prev => [
          updatedReq,
          ...prev.filter(r => r.id !== id)
        ]);
        toast.info(`Accepted! ${req.name}'s request is now awaiting guardian approval.`);
        void loadFriendsAndRequests();
        return true;
      }

      const friendData = res?.friend;
      const friendId = friendData?.id || req.senderId || req.id;
      const newFriend: User = {
        id: friendId,
        name: friendData?.name || req.name,
        username: friendData?.username || req.username,
        initials: friendData?.initials || req.initials,
        avatarColor: friendData?.avatarColor || req.avatarColor,
        school: friendData?.school || req.school,
        grade: friendData?.grade || "Age 13",
        verified: friendData?.verified ?? req.verified,
        status: friendData?.status || "Active now",
        mutual: req.mutual
      };
      setFriends(prev => [newFriend, ...prev.filter(f => f.username !== newFriend.username && f.id !== newFriend.id)]);

      if (currentUser.username && newFriend.username) {
        const chatId = "chat-" + [currentUser.username, newFriend.username].sort().join("-");
        setChats(prev => {
          if (prev.some(c => c.id === chatId || c.partnerId === newFriend.id || c.partnerUsername === newFriend.username)) {
            return prev;
          }
          return [
            {
              id: chatId,
              partnerId: newFriend.id,
              partnerName: newFriend.name,
              partnerUsername: newFriend.username,
              partnerInitials: newFriend.initials,
              partnerColor: newFriend.avatarColor,
              partnerStatus: newFriend.status || "Active now",
              verified: newFriend.verified,
              unreadCount: 0,
              messages: []
            },
            ...prev
          ];
        });
      }

      toast.success(`You are now friends with ${newFriend.name}!`);
      void loadFriendsAndRequests();
      void loadNotifications();
      return true;
    } catch (err: any) {
      setFriendRequests(prev => (prev.some(r => r.id === id) ? prev : [req, ...prev]));
      toast.error(err?.message || `Failed to accept friend request from ${req.name}.`);
      return false;
    }
  };

  const declineFriendRequest = async (id: string): Promise<boolean> => {
    const req =
      friendRequests.find(r => r.id === id) ||
      awaitingGuardianRequests.find(r => r.id === id);
    setFriendRequests(prev => prev.filter(r => r.id !== id));
    setAwaitingGuardianRequests(prev => prev.filter(r => r.id !== id));

    try {
      await declineFriendRequestWithPhp(id);
      if (req) {
        setDeclinedRequests(prev => [{ ...req, status: "declined", direction: "incoming" }, ...prev.filter(d => d.id !== id)]);
      }
      toast.info(req ? `Declined request from ${req.name}.` : "Friend request declined.");
      void loadFriendsAndRequests();
      return true;
    } catch (err: any) {
      if (req) {
        if (req.status === "accepted_pending_guardian") {
          setAwaitingGuardianRequests(prev => (prev.some(r => r.id === id) ? prev : [req, ...prev]));
        } else {
          setFriendRequests(prev => (prev.some(r => r.id === id) ? prev : [req, ...prev]));
        }
      }
      toast.error(err?.message || "Failed to decline friend request.");
      return false;
    }
  };

  const cancelOutgoingRequest = async (requestId: string): Promise<boolean> => {
    const prevOutgoing = outgoingRequests;
    const targetReq = outgoingRequests.find(r => r.id === requestId);
    setOutgoingRequests(prev => prev.filter(r => r.id !== requestId));
    if (targetReq) {
      setSentRequestIds(prev =>
        prev.filter(item => item !== targetReq.receiverId && item !== targetReq.receiverUsername && item !== targetReq.username)
      );
    }

    try {
      await cancelFriendRequestWithPhp(requestId);
      toast.info("Outgoing friend request cancelled.");
      void loadFriendsAndRequests();
      return true;
    } catch (err: any) {
      setOutgoingRequests(prevOutgoing);
      if (targetReq) {
        setSentRequestIds(prev =>
          Array.from(new Set([...prev, ...(targetReq.receiverId ? [targetReq.receiverId] : []), ...(targetReq.receiverUsername ? [targetReq.receiverUsername] : [])]))
        );
      }
      toast.error(err?.message || "Failed to cancel friend request.");
      return false;
    }
  };

  const removeFriend = async (friendId: string, name: string, childId?: string): Promise<boolean> => {
    const prevFriends = friends;
    const prevChats = chats;

    const targetChildId =
      childId ||
      (loggedInRole === "guardian"
        ? (friends.find(f => f.id === friendId) as any)?.forChildId || registeredChildren[0]?.id
        : undefined);

    setFriends(prev => prev.filter(f => f.id !== friendId));
    setChats(prev => prev.filter(c => c.partnerId !== friendId));

    try {
      await removeFriendWithPhp({ friendId, childId: targetChildId });
      toast.info(`Removed ${name} from friends.`);
      void loadFriendsAndRequests();
      return true;
    } catch (err: any) {
      setFriends(prevFriends);
      setChats(prevChats);
      toast.error(err?.message || `Failed to remove ${name}.`);
      return false;
    }
  };

  const approveRequestByParent = async (requestId: string): Promise<boolean> => {
    const req = parentPendingRequests.find(r => r.id === requestId);
    if (!req) return false;

    setParentPendingRequests(prev => prev.filter(r => r.id !== requestId));

    try {
      const res = await approveFriendRequestParentWithPhp(requestId);
      const friendData = res?.friend;
      if (friendData) {
        const newFriend: User = {
          id: friendData.id || req.senderId || req.id,
          name: friendData.name || req.name,
          username: friendData.username || req.username,
          initials: friendData.initials || req.initials,
          avatarColor: friendData.avatarColor || req.avatarColor,
          school: friendData.school || req.school,
          grade: friendData.grade || "Age 13",
          verified: friendData.verified ?? req.verified,
          status: friendData.status || "Active now",
          mutual: req.mutual
        };
        setFriends(prev => [newFriend, ...prev.filter(f => f.id !== newFriend.id)]);
      }
      toast.success(`Approved! ${req.name} and ${req.childName || "your child"} are now friends.`);
      void Promise.all([loadFriendsAndRequests(), loadGuardianActivity(), loadGuardianOverview()]);
      return true;
    } catch (err: any) {
      setParentPendingRequests(prev => (prev.some(r => r.id === requestId) ? prev : [req, ...prev]));
      toast.error(err?.message || `Failed to approve request from ${req.name}.`);
      return false;
    }
  };

  const rejectRequestByParent = async (requestId: string): Promise<boolean> => {
    const req = parentPendingRequests.find(r => r.id === requestId);
    setParentPendingRequests(prev => prev.filter(r => r.id !== requestId));

    try {
      await rejectFriendRequestParentWithPhp(requestId);
      if (req) {
        setDeclinedRequests(prev => [{ ...req, status: "rejected_by_parent", direction: "incoming" }, ...prev.filter(d => d.id !== requestId)]);
      }
      toast.info(req ? `Rejected connection request from ${req.name}.` : "Connection request rejected.");
      void Promise.all([loadFriendsAndRequests(), loadGuardianActivity(), loadGuardianOverview()]);
      return true;
    } catch (err: any) {
      if (req) {
        setParentPendingRequests(prev => (prev.some(r => r.id === requestId) ? prev : [req, ...prev]));
      }
      toast.error(err?.message || "Failed to reject connection request.");
      return false;
    }
  };

  const updateChildFriendPolicy = async (childId: string, requireApproval: boolean): Promise<boolean> => {
    const prevChildren = registeredChildren;
    setRegisteredChildren(prev =>
      prev.map(c => (c.id === childId ? { ...c, requireGuardianFriendApproval: requireApproval } : c))
    );
    try {
      const res = await updateChildFriendPolicyWithPhp({
        childId,
        requireGuardianFriendApproval: requireApproval
      });
      toast.success(
        res.requireGuardianFriendApproval
          ? "Guardian approval is now required after child accepts a request."
          : "Child can now activate accepted friend requests directly."
      );
      void loadGuardianOverview();
      return true;
    } catch (err: any) {
      setRegisteredChildren(prevChildren);
      toast.error(err?.message || "Failed to update friend approval policy.");
      return false;
    }
  };

  const blockUser = async (userId: string, name: string, childId?: string): Promise<boolean> => {
    const targetChildId =
      loggedInRole === "guardian"
        ? childId ||
          (friends.find(f => f.id === userId) as any)?.forChildId ||
          registeredChildren.find(c => c.id !== userId)?.id ||
          registeredChildren[0]?.id
        : undefined;

    try {
      await blockUserWithPhp({ blockedUserId: userId, childId: targetChildId });

      setFriends(prev =>
        prev.filter(f => {
          if (f.id !== userId) return true;
          if (targetChildId && (f as any).forChildId) {
            return (f as any).forChildId !== targetChildId;
          }
          return false;
        })
      );
      setFriendRequests(prev => prev.filter(r => r.id !== userId && r.senderId !== userId && r.receiverId !== userId));
      setAwaitingGuardianRequests(prev => prev.filter(r => r.senderId !== userId && r.receiverId !== userId));
      setOutgoingRequests(prev => prev.filter(r => r.receiverId !== userId && r.senderId !== userId));
      setSentRequestIds(prev => prev.filter(item => item !== userId));
      setChats(prev => prev.filter(c => c.partnerId !== userId));

      toast.success(`${name} has been blocked.`);
      if (loggedInRole === "guardian") {
        void Promise.all([loadFriendsAndRequests(), loadSafetyAndRestrictions()]);
      } else {
        void Promise.all([
          loadFriendsAndRequests(),
          loadChats(false),
          loadPosts(),
          loadStories(),
          loadFiles(),
          loadSafetyAndRestrictions()
        ]);
      }
      return true;
    } catch (err: any) {
      toast.error(err?.message || `Failed to block ${name}.`);
      return false;
    }
  };

  const unblockUser = async (userId: string, name: string, childId?: string): Promise<boolean> => {
    const targetChildId =
      loggedInRole === "guardian"
        ? childId ||
          blockedUsers.find(b => b.id === userId)?.childId ||
          registeredChildren[0]?.id
        : undefined;

    try {
      await unblockUserWithPhp({ blockedUserId: userId, childId: targetChildId });
      setBlockedUsers(prev =>
        prev.filter(b => !(b.id === userId && (!targetChildId || b.childId === targetChildId)))
      );
      toast.success(`${name} has been unblocked.`);
      if (loggedInRole === "guardian") {
        void Promise.all([loadFriendsAndRequests(), loadSafetyAndRestrictions()]);
      } else {
        void Promise.all([
          loadFriendsAndRequests(),
          loadPosts(),
          loadStories(),
          loadFiles(),
          loadSafetyAndRestrictions()
        ]);
      }
      return true;
    } catch (err: any) {
      toast.error(err?.message || `Failed to unblock ${name}.`);
      return false;
    }
  };

  const reportUser = async (
    userId: string,
    name: string,
    reason: string,
    notes: string,
    options?: {
      targetType?: "user" | "post" | "comment" | "story" | "message_reference";
      targetId?: string;
    }
  ): Promise<{ ok: boolean; reportId?: string; status?: string; error?: string }> => {
    try {
      const res = await submitReportWithPhp({
        reportedUserId: userId || undefined,
        reportedUserName: name,
        targetType: options?.targetType || "user",
        targetId: options?.targetId || userId || undefined,
        category: reason,
        notes
      });
      toast.success("Safety report submitted confidentially for review.");
      void loadSafetyAndRestrictions();
      return {
        ok: true,
        reportId: res.reportId,
        status: res.status || "submitted"
      };
    } catch (err: any) {
      const msg = err?.message || "Failed to submit report. Please try again.";
      toast.error(msg);
      return { ok: false, error: msg };
    }
  };

  const updateReportStatus = async (data: {
    reportId: string;
    status: "under_review" | "action_taken" | "dismissed";
    reviewDecision?:
      | "none"
      | "acknowledged"
      | "warning_issued"
      | "contact_restricted"
      | "user_blocked"
      | "content_removed"
      | "dismissed";
    resolutionNotes?: string;
  }): Promise<boolean> => {
    try {
      const res = await updateReportStatusWithPhp(data);
      if (res.report) {
        setReports(prev => prev.map(r => (r.id === data.reportId ? res.report : r)));
      }
      toast.success("Report review updated.");
      void Promise.all([loadSafetyAndRestrictions(), loadGuardianOverview(), loadGuardianActivity()]);
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to update report review.");
      return false;
    }
  };

  const startChatWithUser = (user: {
    id: string;
    name: string;
    username: string;
    initials: string;
    avatarColor: string;
    school?: string;
  }) => {
    const existing = chats.find(
      c => c.partnerId === user.id || c.partnerUsername === user.username
    );
    if (existing) {
      setActiveChatId(existing.id);
      return existing.id;
    }

    const myIdent = currentUser.username || currentUser.id || "me";
    const peerIdent = user.username || user.id;
    const chatId = "chat-" + [myIdent, peerIdent].sort().join("-");
    const newChat: ChatThread = {
      id: chatId,
      partnerId: user.id,
      partnerName: user.name,
      partnerUsername: user.username,
      partnerInitials: user.initials,
      partnerColor: user.avatarColor,
      partnerStatus: "Active now",
      verified: true,
      unreadCount: 0,
      messages: []
    };

    setChats(prev => [newChat, ...prev]);
    setActiveChatId(chatId);
    return chatId;
  };

  const sendMessage = async (
    chatId: string,
    text: string,
    attachment?: FileAttachment
  ): Promise<{ ok: boolean; error?: string }> => {
    const activeChat = chats.find(c => c.id === chatId);
    if (!activeChat?.partnerId) {
      const msg = "Select a valid friend conversation before sending a message.";
      toast.error(msg);
      return { ok: false, error: msg };
    }
    const partnerId = activeChat.partnerId;
    const clientMessageId =
      "cmsg_" + Date.now() + "_" + Math.random().toString(36).slice(2, 8);
    const tempMsgId = clientMessageId;

    const pendingMsg: Message = {
      id: tempMsgId,
      clientMessageId,
      author: currentUser.name || "Student",
      text,
      time: new Date().toLocaleTimeString([], { hour: "numeric", minute: "2-digit" }),
      isYou: true,
      status: "sending",
      attachment
    };

    setChats(prev =>
      prev.map(chat =>
        chat.id === chatId
          ? { ...chat, messages: [...chat.messages, pendingMsg] }
          : chat
      )
    );

    const tempFileId = attachment ? "f-" + Date.now() : "";
    if (attachment) {
      const newFile = {
        id: tempFileId,
        name: attachment.name,
        size: attachment.size,
        type: attachment.type,
        uploader: currentUser.name || "You",
        time: "Just now",
        course: attachment.course
      };
      setFiles(prev => [newFile, ...prev]);
    }

    // Contextual risk signal detector for student safety
    const sensitiveRegex = /where do you live|home address|phone number|call me at|don't tell your parents|keep this secret|meet me alone|\b\d{10}\b/i;
    const isSensitive = sensitiveRegex.test(text);

    try {
      let outboundAttachment: any = attachment
        ? {
            fileId: attachment.fileId,
            name: attachment.name,
            size: attachment.size,
            type: attachment.type,
            course: attachment.course
          }
        : undefined;

      if (attachment?.localFile) {
        const fd = new FormData();
        fd.append("file", attachment.localFile);
        fd.append("course", attachment.course || "Shared File");
        fd.append("visibility", "shared_friends");
        fd.append("sourceContext", "chat");
        fd.append("recipientId", partnerId);
        const upRes = await uploadFileWithPhp(fd);
        if (upRes?.file) {
          outboundAttachment = {
            fileId: upRes.file.id,
            name: upRes.file.name,
            size: upRes.file.size,
            type: upRes.file.type,
            course: upRes.file.course,
            mimeType: upRes.file.mimeType,
            hasBinary: upRes.file.hasBinary,
            scanStatus: upRes.file.scanStatus,
            downloadUrl: upRes.file.downloadUrl
          };
        }
      }

      const res = await sendMessageWithPhp({
        receiverId: partnerId,
        text,
        attachment: outboundAttachment,
        clientMessageId
      });

      const authoritativeMsg: Message = res?.message
        ? {
            id: res.message.id || res.msgId,
            clientMessageId: res.message.clientMessageId || clientMessageId,
            author: res.message.author || currentUser.name || "Student",
            text: res.message.text ?? text,
            time: res.message.time || pendingMsg.time,
            createdAt: res.message.createdAt ?? null,
            isYou: true,
            status: res.message.status || "sent",
            attachment: res.message.attachment ?? attachment
          }
        : {
            ...pendingMsg,
            id: res?.msgId || tempMsgId,
            status: "sent"
          };

      setChats(prev =>
        prev.map(chat => {
          if (chat.id !== chatId) return chat;
          return {
            ...chat,
            id: res?.chatId || chat.id,
            lastMessage: authoritativeMsg,
            messages: chat.messages.map(m => (m.id === tempMsgId ? authoritativeMsg : m))
          };
        })
      );
      if (res?.chatId && activeChatId === chatId) {
        setActiveChatId(res.chatId);
      }

      if (attachment) {
        void loadFiles();
      }
      if (isSensitive && currentUser.id) {
        toast.warning("SafeSphere Advisory: Keep chat friendly, positive, and safe for everyone.");
        createSafetyEventWithPhp({
          childId: currentUser.id,
          type: "contextual_risk",
          title: "Sensitive Privacy Inquiry in Chat Flagged",
          category: "Personal Information Inquiries",
          detail:
            "A sensitive inquiry pattern was detected in conversation context. Flagged for guardian high-level safety brief without revealing raw conversation.",
          severity: "high",
          status: "open",
          signals: [
            "Keyword pattern matching privacy inquiry threshold",
            "Sensitive boundary detection alert"
          ],
          recommendedAction: "Speak to your child about maintaining personal boundary privacy online.",
          relatedContactId: partnerId,
          relatedContactName: activeChat.partnerName
        }).catch(err => console.error("Failed to record chat safety event:", err));
      }

      return { ok: true };
    } catch (err: any) {
      // Never leave a rejected message appearing sent in the chat timeline
      setChats(prev =>
        prev.map(chat =>
          chat.id === chatId
            ? { ...chat, messages: chat.messages.filter(m => m.id !== tempMsgId) }
            : chat
        )
      );
      if (tempFileId) {
        setFiles(prev => prev.filter(f => f.id !== tempFileId));
      }
      const errMsg = err?.message || "Message could not be sent.";
      toast.error(errMsg);
      return { ok: false, error: errMsg };
    }
  };

  const triggerSOS = async (locationShared = false, clientRequestId?: string): Promise<boolean> => {
    const childName = currentUser.name || registeredChildren[0]?.name || "Student";
    try {
      const res = await triggerSosWithPhp({
        locationShared,
        clientRequestId,
        childId: loggedInRole === "guardian" ? registeredChildren[0]?.id : undefined
      });
      const sosDto = res.sos;
      setSosState({
        id: res.sosId,
        active: Boolean(res.active),
        status: res.status || sosDto?.status || "dispatched",
        sentAt: res.sentAt || sosDto?.sentAt || new Date().toLocaleTimeString([], { hour: "numeric", minute: "2-digit" }),
        locationShared: res.locationShared ?? locationShared,
        childName: sosDto?.childName || childName,
        acknowledgedAt: sosDto?.acknowledgedAt ?? null,
        acknowledgedByName: sosDto?.acknowledgedByName ?? null,
        dispatchAttempts: Number(sosDto?.dispatchAttempts ?? 1),
        dispatchLogs: Array.isArray(sosDto?.dispatchLogs) ? sosDto.dispatchLogs : [],
        deliverySummary: sosDto?.deliverySummary
      });
      if (loggedInRole === "guardian") {
        void loadSafetyAndRestrictions();
        void loadSosStatus();
      }
      void loadNotifications();
      if (res.status === "failed") {
        toast.error("SOS alert logged, but notification delivery failed. Retry recommended.");
      } else {
        toast.success("Emergency SOS logged and dispatch queue processed.");
      }
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to send Emergency SOS alert.");
      return false;
    }
  };

  const acknowledgeSOS = async (sosId?: string): Promise<boolean> => {
    const targetId = sosId || sosState.id;
    try {
      const res = await acknowledgeSosWithPhp({
        sosId: targetId,
        childId: loggedInRole === "guardian" ? registeredChildren[0]?.id : undefined
      });
      if (res?.sos) {
        setSosState({
          id: res.sos.id,
          active: Boolean(res.sos.active),
          status: res.sos.status,
          sentAt: res.sos.sentAt,
          locationShared: Boolean(res.sos.locationShared),
          childName: res.sos.childName,
          acknowledgedAt: res.sos.acknowledgedAt ?? null,
          acknowledgedByName: res.sos.acknowledgedByName ?? null,
          dispatchAttempts: Number(res.sos.dispatchAttempts ?? 1),
          dispatchLogs: Array.isArray(res.sos.dispatchLogs) ? res.sos.dispatchLogs : [],
          deliverySummary: res.sos.deliverySummary
        });
      }
      toast.success("SOS alert acknowledged. Child has been notified.");
      void Promise.all([loadSafetyAndRestrictions(), loadSosStatus(), loadGuardianOverview()]);
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to acknowledge Emergency SOS.");
      return false;
    }
  };

  const retrySOSDispatch = async (sosId: string): Promise<boolean> => {
    try {
      const res = await retrySosDispatchWithPhp({ sosId });
      if (res?.sos) {
        setSosState({
          id: res.sos.id,
          active: Boolean(res.sos.active),
          status: res.sos.status,
          sentAt: res.sos.sentAt,
          locationShared: Boolean(res.sos.locationShared),
          childName: res.sos.childName,
          acknowledgedAt: res.sos.acknowledgedAt ?? null,
          acknowledgedByName: res.sos.acknowledgedByName ?? null,
          dispatchAttempts: Number(res.sos.dispatchAttempts ?? 1),
          dispatchLogs: Array.isArray(res.sos.dispatchLogs) ? res.sos.dispatchLogs : [],
          deliverySummary: res.sos.deliverySummary
        });
      }
      toast.success("SOS dispatch retry completed.");
      void loadSosStatus();
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to retry SOS dispatch.");
      return false;
    }
  };

  const cancelSOS = async (): Promise<boolean> => {
    const prevSos = sosState;
    try {
      await resolveSosWithPhp({
        sosId: prevSos.id,
        childId: loggedInRole === "guardian" ? registeredChildren[0]?.id : undefined
      });
      setSosState({ active: false, locationShared: false });
      toast.success(loggedInRole === "guardian" ? "Emergency SOS marked resolved." : "Emergency SOS cancelled.");
      if (loggedInRole === "guardian") {
        void Promise.all([loadSafetyAndRestrictions(), loadSosStatus(), loadGuardianOverview()]);
      }
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to update Emergency SOS.");
      return false;
    }
  };

  const likePost = (postId: string) => {
    const previousPost = posts.find(p => p.id === postId);
    setPosts(prev =>
      prev.map(post => {
        if (post.id === postId) {
          const targetLiked = !post.isLiked;
          return {
            ...post,
            isLiked: targetLiked,
            likes: targetLiked ? post.likes + 1 : Math.max(0, post.likes - 1)
          };
        }
        return post;
      })
    );

    void likePostWithPhp(postId)
      .then(res => {
        if (typeof res?.likes === "number" && typeof res?.isLiked === "boolean") {
          setPosts(prev =>
            prev.map(p => (p.id === postId ? { ...p, isLiked: res.isLiked, likes: res.likes } : p))
          );
        }
      })
      .catch((err: any) => {
        if (previousPost) {
          setPosts(prev => prev.map(p => (p.id === postId ? previousPost : p)));
        }
        toast.error(err?.message || "Failed to update post like.");
      });
  };

  const addComment = (postId: string, text: string) => {
    const trimmed = text.trim();
    if (!trimmed) return;
    const authorName = currentUser.name || "Student";
    const authorInitials = currentUser.initials || "ST";
    const tempId = "c-temp-" + Date.now();

    const tempComment: Comment = {
      id: tempId,
      author: authorName,
      authorInitials,
      text: trimmed,
      time: "Just now"
    };

    setPosts(prev =>
      prev.map(post =>
        post.id === postId ? { ...post, comments: [...post.comments, tempComment] } : post
      )
    );

    void addCommentWithPhp(postId, trimmed)
      .then(res => {
        const saved = res?.comment;
        if (saved?.id) {
          setPosts(prev =>
            prev.map(post =>
              post.id === postId
                ? {
                    ...post,
                    comments: post.comments.map(c =>
                      c.id === tempId
                        ? {
                            id: saved.id,
                            author: saved.author || authorName,
                            authorInitials: saved.authorInitials || authorInitials,
                            text: saved.text || trimmed,
                            time: saved.time || "Just now"
                          }
                        : c
                    )
                  }
                : post
            )
          );
        }
        toast.success("Comment added!");
      })
      .catch((err: any) => {
        setPosts(prev =>
          prev.map(post =>
            post.id === postId
              ? { ...post, comments: post.comments.filter(c => c.id !== tempId) }
              : post
          )
        );
        toast.error(err?.message || "Failed to add comment.");
      });
  };

  const createPost = (
    content: string,
    attachment?: FileAttachment,
    _asClassmate?: { name: string; username: string; initials: string; avatarColor: string }
  ) => {
    const tempPostId = "post-temp-" + Date.now();
    const optimisticPost: Post = {
      id: tempPostId,
      authorId: currentUser.id,
      authorName: currentUser.name || "Student",
      authorUsername: currentUser.username || "student",
      authorInitials: currentUser.initials || "ST",
      authorColor: currentUser.avatarColor || "bg-indigo-600",
      verified: true,
      time: "Just now",
      content,
      attachment,
      likes: 0,
      isLiked: false,
      comments: []
    };

    setPosts(prev => [optimisticPost, ...prev]);

    const tempFileId = attachment ? "f-" + Date.now() : "";
    if (attachment) {
      const newFile = {
        id: tempFileId,
        name: attachment.name,
        size: attachment.size,
        type: attachment.type,
        uploader: currentUser.name || "You",
        time: "Just now",
        course: attachment.course
      };
      setFiles(prev => [newFile, ...prev]);
    }

    const sensitiveRegex = /where do you live|home address|phone number|call me at|don't tell your parents|keep this secret|meet me alone|\b\d{10}\b/i;
    const isSensitive = sensitiveRegex.test(content);

    void (async () => {
      let outboundAttachment: any = attachment
        ? {
            fileId: attachment.fileId,
            name: attachment.name,
            size: attachment.size,
            type: attachment.type,
            course: attachment.course
          }
        : undefined;

      if (attachment?.localFile) {
        const fd = new FormData();
        fd.append("file", attachment.localFile);
        fd.append("course", attachment.course || "General Study");
        fd.append("visibility", "circle");
        fd.append("sourceContext", "post");
        const upRes = await uploadFileWithPhp(fd);
        if (upRes?.file) {
          outboundAttachment = {
            fileId: upRes.file.id,
            name: upRes.file.name,
            size: upRes.file.size,
            type: upRes.file.type,
            course: upRes.file.course
          };
        }
      }

      return createPostWithPhp({ content, attachment: outboundAttachment });
    })()
      .then(res => {
        const created = res?.post;
        if (created?.id) {
          setPosts(prev => prev.map(p => (p.id === tempPostId ? created : p)));
        }
        if (attachment) {
          void loadFiles();
        }
        if (isSensitive) {
          const detail =
            "A sensitive inquiry or personal boundary breach pattern was detected in post content. Flagged for guardian high-level safety brief without exposing raw post content to untrusted channels.";
          setSafetyEvents(prev => [
            {
              id: "ev-" + Date.now(),
              type: "contextual_risk",
              title: "Sensitive Privacy Inquiry in Post Flagged",
              category: "Personal Information Inquiries",
              detail,
              timestamp: "Just now",
              severity: "high",
              status: "open",
              signals: [
                "Keyword pattern matching privacy inquiry threshold in public post",
                "Sensitive boundary detection alert"
              ],
              recommendedAction: "Speak to your child about privacy safety when sharing posts publicly."
            },
            ...prev
          ]);
          toast.warning("SafeSphere Advisory: Avoid sharing private personal details publicly.");
          if (currentUser.id) {
            createSafetyEventWithPhp({
              childId: currentUser.id,
              type: "contextual_risk",
              title: "Sensitive Privacy Inquiry in Post Flagged",
              category: "Personal Information Inquiries",
              detail,
              severity: "high",
              status: "open",
              signals: [
                "Keyword pattern matching privacy inquiry threshold in public post",
                "Sensitive boundary detection alert"
              ],
              recommendedAction: "Speak to your child about privacy safety when sharing posts publicly."
            }).catch(err => console.error("Failed to record post safety event:", err));
          }
        } else {
          toast.success("Post published to your class circle!");
        }
      })
      .catch((err: any) => {
        setPosts(prev => prev.filter(p => p.id !== tempPostId));
        if (tempFileId) {
          setFiles(prev => prev.filter(f => f.id !== tempFileId));
        }
        toast.error(err?.message || "Failed to publish post.");
      });
  };

  const deletePost = (postId: string) => {
    const previous = posts.find(p => p.id === postId);
    setPosts(prev => prev.filter(post => post.id !== postId));

    void deletePostWithPhp(postId)
      .then(() => {
        toast.success("Post removed from circle");
      })
      .catch((err: any) => {
        if (previous) {
          setPosts(prev => [previous, ...prev]);
        }
        toast.error(err?.message || "Failed to delete post.");
      });
  };

  const markNotificationsRead = async (notificationId?: string) => {
    const prevNotifications = notifications;
    const prevUnread = unreadNotificationsCount;
    if (notificationId) {
      setNotifications(prev => prev.map(n => (n.id === notificationId ? { ...n, read: true } : n)));
      const targetWasUnread = prevNotifications.some(n => n.id === notificationId && !n.read);
      if (targetWasUnread) {
        setUnreadNotificationsCount(c => Math.max(0, c - 1));
      }
    } else {
      setNotifications(prev => prev.map(n => ({ ...n, read: true })));
      setUnreadNotificationsCount(0);
    }
    try {
      const res = await markNotificationsReadWithPhp(notificationId);
      if (typeof res?.unreadCount === "number") {
        setUnreadNotificationsCount(res.unreadCount);
      }
    } catch (err: any) {
      setNotifications(prevNotifications);
      setUnreadNotificationsCount(prevUnread);
      toast.error(err?.message || "Failed to mark notifications as read.");
    }
  };

  const archiveNotification = async (notificationId: string) => {
    const prevNotifications = notifications;
    const prevUnread = unreadNotificationsCount;
    setNotifications(prev => prev.filter(n => n.id !== notificationId));
    try {
      const res = await deleteNotificationWithPhp(notificationId, "archive");
      if (typeof res?.unreadCount === "number") {
        setUnreadNotificationsCount(res.unreadCount);
      }
      toast.info("Notification archived.");
    } catch (err: any) {
      setNotifications(prevNotifications);
      setUnreadNotificationsCount(prevUnread);
      toast.error(err?.message || "Failed to archive notification.");
    }
  };

  const deleteNotification = async (notificationId: string) => {
    const prevNotifications = notifications;
    const prevUnread = unreadNotificationsCount;
    setNotifications(prev => prev.filter(n => n.id !== notificationId));
    try {
      const res = await deleteNotificationWithPhp(notificationId, "delete");
      if (typeof res?.unreadCount === "number") {
        setUnreadNotificationsCount(res.unreadCount);
      }
      toast.info("Notification deleted.");
    } catch (err: any) {
      setNotifications(prevNotifications);
      setUnreadNotificationsCount(prevUnread);
      toast.error(err?.message || "Failed to delete notification.");
    }
  };

  const addEmergencyContact = async (data: {
    name: string;
    relation: string;
    phone: string;
    email?: string;
    childId?: string;
    priorityOrder?: number;
    notifyOnSos?: boolean;
    preferredChannel?: "in_app" | "sms" | "email" | "push";
  }): Promise<boolean> => {
    try {
      await addEmergencyContactWithPhp(data);
      await loadEmergencyContacts();
      toast.success(`Emergency contact ${data.name} added.`);
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to add emergency contact.");
      return false;
    }
  };

  const updateEmergencyContact = async (data: {
    id: string;
    name?: string;
    relation?: string;
    phone?: string;
    email?: string;
    childId?: string;
    priorityOrder?: number;
    notifyOnSos?: boolean;
    preferredChannel?: "in_app" | "sms" | "email" | "push";
    verify?: boolean;
  }): Promise<boolean> => {
    try {
      await updateEmergencyContactWithPhp(data);
      await loadEmergencyContacts();
      toast.success("Emergency contact updated.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to update emergency contact.");
      return false;
    }
  };

  const deleteEmergencyContact = async (id: string): Promise<boolean> => {
    try {
      await deleteEmergencyContactWithPhp(id);
      setEmergencyContacts(list => list.filter(c => c.id !== id));
      toast.success("Emergency contact removed.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to remove emergency contact.");
      return false;
    }
  };

  const loadScreenTimeForChild = async (childId?: string): Promise<void> => {
    setSelectedGuardianChildId(childId || null);
    await Promise.all([loadScreenTime(childId), loadGuardianOverview(childId), loadGuardianActivity(childId)]);
  };

  const saveScreenTimeSettings = async (
    dailyLimitHours: number,
    curfewTime: string,
    childId?: string
  ): Promise<boolean> => {
    const targetChild = childId ?? selectedGuardianChildId ?? screenTimeData?.childId ?? registeredChildren[0]?.id;
    try {
      await saveScreenTimeSettingsWithPhp({
        dailyLimitHours,
        curfewTime,
        childId: targetChild
      });
      await Promise.all([loadScreenTime(targetChild), loadGuardianOverview(targetChild), loadGuardianSettings()]);
      toast.success("Family screen-time boundaries saved.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to save screen-time boundaries.");
      return false;
    }
  };

  const saveGuardianSettings = async (data: {
    smsAlertsEnabled?: boolean;
    pushAlertsEnabled?: boolean;
    emailDigestEnabled?: boolean;
    sosInstantAlert?: boolean;
    weeklyActivityDigest?: boolean;
    defaultDailyLimitHours?: number;
    defaultCurfewTime?: string;
    timezone?: string;
    requireApprovalForNewChildren?: boolean;
  }): Promise<boolean> => {
    try {
      const res = await saveGuardianSettingsWithPhp(data);
      if (res?.preferences) {
        setGuardianPreferences(res.preferences);
      }
      await Promise.all([loadGuardianOverview(), loadScreenTime(), loadGuardianActivity()]);
      toast.success("Guardian preferences saved.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to save guardian preferences.");
      return false;
    }
  };

  const shareFile = async (data: {
    file?: File;
    name: string;
    size: string;
    type: "pdf" | "ppt" | "image" | "doc" | "other";
    course: string;
    visibility?: "private" | "shared_friends" | "circle";
  }): Promise<boolean> => {
    try {
      if (data.file) {
        const fd = new FormData();
        fd.append("file", data.file);
        fd.append("course", data.course || "General Study");
        fd.append("visibility", data.visibility || "circle");
        fd.append("sourceContext", "vault");
        const res = await uploadFileWithPhp(fd);
        if (res?.file) {
          setFiles(prev => [res.file, ...prev]);
        }
        toast.success(`Uploaded ${data.file.name} securely to SafeSphere.`);
        return true;
      }

      const res = await createFileWithPhp({
        name: data.name,
        size: data.size,
        type: data.type,
        course: data.course,
        visibility: data.visibility || "circle"
      });
      if (res?.file) {
        setFiles(prev => [res.file, ...prev]);
      }
      toast.success(`Shared ${data.name} reference with your SafeSphere circle.`);
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to share file.");
      return false;
    }
  };

  const downloadFile = async (fileId: string, filename: string): Promise<void> => {
    try {
      await downloadFileWithPhp(fileId, filename);
      toast.success(`Downloaded ${filename}`);
    } catch (err: any) {
      toast.error(err?.message || `Unable to download ${filename}.`);
    }
  };

  const deleteFile = async (fileId: string): Promise<boolean> => {
    try {
      await deleteFileWithPhp(fileId);
      setFiles(prev => prev.filter(f => f.id !== fileId));
      void loadPosts();
      toast.success("File removed from private storage.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to delete file.");
      return false;
    }
  };

  const updateChildProfile = async (data: { school: string; grade: string; status: string }): Promise<boolean> => {
    try {
      const res = await updateProfileWithPhp(data);
      if (res?.user) {
        setCurrentUser(prev => ({
          ...prev,
          school: res.user.school || data.school,
          grade: res.user.grade || data.grade,
          status: res.user.status || data.status
        }));
      }
      toast.success("Profile updated cleanly.");
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to update profile.");
      return false;
    }
  };

  // Story actions
  const addStory = (data: {
    content: string;
    type?: "text" | "photo";
    caption?: string;
    backgroundGradient?: string;
    tag?: string;
    asClassmate?: { name: string; username: string; initials: string; avatarColor: string };
  }) => {
    const authorName = currentUser.name || "Student";
    const authorUsername = currentUser.username || "student";
    const authorInitials = currentUser.initials || authorName.slice(0, 2).toUpperCase();
    const authorColor = currentUser.avatarColor || "bg-indigo-600";
    const authorId = currentUser.id || "me";
    const tempItemId = "item-temp-" + Date.now() + "-" + Math.random().toString(36).slice(2, 6);

    const newItem: StoryItem = {
      id: tempItemId,
      type: data.type || "text",
      content: data.content,
      caption: data.caption,
      backgroundGradient: data.backgroundGradient || "from-indigo-600 via-purple-600 to-pink-500",
      tag: data.tag || "📚 Study",
      createdAt: new Date().toISOString(),
      timeAgo: "Just now",
      likes: 0,
      isLiked: false
    };

    const sensitiveRegex = /where do you live|home address|don't tell your parents|keep this secret|meet me alone/i;
    const isSensitive = sensitiveRegex.test(data.content || "") || (data.caption ? sensitiveRegex.test(data.caption) : false);

    setStories(prev => {
      const existingIdx = prev.findIndex(s => s.isSelf || s.userId === authorId);
      if (existingIdx >= 0) {
        const updated = [...prev];
        const existing = updated[existingIdx];
        updated[existingIdx] = {
          ...existing,
          userName: authorName,
          userUsername: authorUsername,
          userInitials: authorInitials,
          avatarColor: authorColor,
          hasUnviewed: true,
          items: [...existing.items, newItem]
        };
        return updated;
      } else {
        const newStory: Story = {
          id: "story-" + Date.now() + "-" + Math.random().toString(36).slice(2, 6),
          userId: authorId,
          userName: authorName,
          userUsername: authorUsername,
          userInitials: authorInitials,
          avatarColor: authorColor,
          school: currentUser.school || "Northbridge School",
          grade: currentUser.grade || "Class 8",
          hasUnviewed: true,
          isSelf: true,
          items: [newItem]
        };
        return [newStory, ...prev.filter(s => !s.isSelf)];
      }
    });

    void createStoryWithPhp({
      type: newItem.type,
      content: newItem.content,
      caption: newItem.caption,
      backgroundGradient: newItem.backgroundGradient,
      tag: newItem.tag
    })
      .then(res => {
        if (res?.storyId) {
          setStories(prev =>
            prev.map(s => ({
              ...s,
              items: s.items.map(it => (it.id === tempItemId ? { ...it, id: res.storyId } : it))
            }))
          );
        }
        if (isSensitive) {
          const detail =
            "A sensitive inquiry pattern was detected in a student story. Flagged for guardian review without exposing personal content.";
          setSafetyEvents(prev => [
            {
              id: "ev-" + Date.now(),
              type: "contextual_risk",
              title: "Sensitive Privacy Inquiry in Story Flagged",
              category: "Personal Information Inquiries",
              detail,
              timestamp: "Just now",
              severity: "high",
              status: "open",
              signals: [
                "Keyword pattern matching privacy inquiry threshold in story content",
                "Sensitive boundary detection alert"
              ],
              recommendedAction: "Speak to your child about maintaining personal boundary privacy online."
            },
            ...prev
          ]);
          if (currentUser.id) {
            createSafetyEventWithPhp({
              childId: currentUser.id,
              type: "contextual_risk",
              title: "Sensitive Privacy Inquiry in Story Flagged",
              category: "Personal Information Inquiries",
              detail,
              severity: "high",
              status: "open",
              signals: [
                "Keyword pattern matching privacy inquiry threshold in story content",
                "Sensitive boundary detection alert"
              ],
              recommendedAction: "Speak to your child about maintaining personal boundary privacy online."
            }).catch(err => console.error("Failed to record story safety event:", err));
          }
        }
        toast.success("Story posted to your school circle!");
      })
      .catch((err: any) => {
        setStories(prev =>
          prev
            .map(s => ({
              ...s,
              items: s.items.filter(it => it.id !== tempItemId)
            }))
            .filter(s => s.items.length > 0)
        );
        toast.error(err?.message || "Failed to publish story.");
      });
  };

  const viewStory = (storyId: string) => {
    setStories(prev =>
      prev.map(s => {
        if (s.id === storyId) {
          return { ...s, hasUnviewed: false };
        }
        return s;
      })
    );
  };

  const likeStoryItem = (storyId: string, itemId: string) => {
    const previousStory = stories.find(s => s.id === storyId);
    setStories(prev =>
      prev.map(s => {
        if (s.id === storyId) {
          return {
            ...s,
            items: s.items.map(it => {
              if (it.id === itemId) {
                const nextLiked = !it.isLiked;
                return {
                  ...it,
                  isLiked: nextLiked,
                  likes: nextLiked ? it.likes + 1 : Math.max(0, it.likes - 1)
                };
              }
              return it;
            })
          };
        }
        return s;
      })
    );

    void likeStoryWithPhp(itemId)
      .then(res => {
        if (typeof res?.likes === "number" && typeof res?.isLiked === "boolean") {
          setStories(prev =>
            prev.map(s =>
              s.id === storyId
                ? {
                    ...s,
                    items: s.items.map(it =>
                      it.id === itemId ? { ...it, isLiked: res.isLiked, likes: res.likes } : it
                    )
                  }
                : s
            )
          );
        }
      })
      .catch((err: any) => {
        if (previousStory) {
          setStories(prev => prev.map(s => (s.id === storyId ? previousStory : s)));
        }
        toast.error(err?.message || "Failed to update story reaction.");
      });
  };

  const deleteStoryItem = (storyId: string, itemId: string) => {
    const previousStories = stories;
    setStories(prev => {
      const target = prev.find(s => s.id === storyId);
      if (!target) return prev;
      const remainingItems = target.items.filter(it => it.id !== itemId);
      if (remainingItems.length === 0) {
        return prev.filter(s => s.id !== storyId);
      }
      return prev.map(s => {
        if (s.id === storyId) {
          return { ...s, items: remainingItems };
        }
        return s;
      });
    });

    void deleteStoryWithPhp(itemId)
      .then(() => {
        toast.info("Story slide removed.");
      })
      .catch((err: any) => {
        setStories(previousStories);
        toast.error(err?.message || "Failed to remove story slide.");
      });
  };

  const replyToStory = (storyId: string, message: string) => {
    const targetStory = stories.find(s => s.id === storyId);
    if (!targetStory) return;

    const replyText = `[Replied to story]: "${message}"`;
    const chatId = startChatWithUser({
      id: targetStory.userId,
      name: targetStory.userName,
      username: targetStory.userUsername || targetStory.userName.toLowerCase().replace(/\s+/g, "_"),
      initials: targetStory.userInitials,
      avatarColor: targetStory.avatarColor,
      school: targetStory.school
    });
    void sendMessage(chatId, replyText).then(res => {
      if (res.ok) {
        toast.success(`Reply sent to ${targetStory.userName}!`);
      }
    });
  };

  // Guardian actions
  const markEventReviewed = async (
    eventId: string,
    options?: { reviewDecision?: string; resolutionNotes?: string }
  ): Promise<boolean> => {
    try {
      await updateSafetyEventWithPhp(eventId, "reviewed", options);
      setSafetyEvents(prev =>
        prev.map(e => (e.id === eventId ? { ...e, status: "reviewed" } : e))
      );
      toast.success("Safety event marked as reviewed.");
      void loadSafetyAndRestrictions();
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to mark safety event as reviewed.");
      return false;
    }
  };

  const resolveSafetyEvent = async (
    eventId: string,
    options?: { reviewDecision?: string; resolutionNotes?: string }
  ): Promise<boolean> => {
    try {
      await updateSafetyEventWithPhp(eventId, "resolved", options);
      setSafetyEvents(prev =>
        prev.map(e => (e.id === eventId ? { ...e, status: "resolved" } : e))
      );
      toast.success("Safety event resolved.");
      void loadSafetyAndRestrictions();
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to resolve safety event.");
      return false;
    }
  };

  const restrictContact = async (
    contactId: string,
    contactName: string,
    childId?: string,
    reason?: string
  ): Promise<boolean> => {
    const friendMatch = friends.find(
      f => (f.id === contactId || f.username === contactId) && (f as any).forChildId && (f as any).forChildId !== contactId
    ) as (User & { forChildId?: string }) | undefined;
    const targetChildId =
      childId ||
      friendMatch?.forChildId ||
      registeredChildren.find(c => c.id !== contactId)?.id ||
      registeredChildren[0]?.id;

    if (!targetChildId) {
      toast.error("No linked child account selected to apply restriction.");
      return false;
    }

    try {
      const res = await restrictContactWithPhp({
        contactId,
        contactName,
        childId: targetChildId,
        reason
      });

      setRestrictedContacts(prev => (prev.includes(contactId) ? prev : [...prev, contactId]));
      setRestrictionsList(prev => {
        const exists = prev.some(r => r.contact_id === contactId && r.child_id === (res.childId || targetChildId));
        return exists
          ? prev
          : [
              ...prev,
              {
                child_id: res.childId || targetChildId,
                contact_id: contactId,
                contact_name: res.contactName || contactName,
                reason
              }
            ];
      });
      setFriends(prev =>
        prev.map(f =>
          (f.id === contactId || f.name === contactName) && (!(f as any).forChildId || (f as any).forChildId === (res.childId || targetChildId))
            ? { ...f, isRestricted: true }
            : f
        )
      );
      if (res.event) {
        setSafetyEvents(prev => [res.event, ...prev]);
      }

      toast.success(`Communication restricted for ${contactName}.`);
      void Promise.all([loadSafetyAndRestrictions(), loadGuardianOverview(), loadGuardianActivity()]);
      return true;
    } catch (err: any) {
      toast.error(err?.message || `Failed to restrict ${contactName}.`);
      return false;
    }
  };

  const unrestrictContact = async (contactId: string, childId?: string): Promise<boolean> => {
    const friendMatch = friends.find(
      f => (f.id === contactId || f.username === contactId) && (f as any).forChildId && (f as any).forChildId !== contactId
    ) as (User & { forChildId?: string }) | undefined;
    const targetChildId =
      childId ||
      friendMatch?.forChildId ||
      restrictionsList.find(r => r.contact_id === contactId)?.child_id ||
      registeredChildren.find(c => c.id !== contactId)?.id;

    try {
      await unrestrictContactWithPhp(contactId, targetChildId || undefined);
      setRestrictionsList(prev =>
        prev.filter(r => !(r.contact_id === contactId && (!targetChildId || r.child_id === targetChildId)))
      );
      setFriends(prev =>
        prev.map(f =>
          f.id === contactId && (!targetChildId || !(f as any).forChildId || (f as any).forChildId === targetChildId)
            ? { ...f, isRestricted: false }
            : f
        )
      );
      toast.success("Contact restriction lifted.");
      void Promise.all([loadSafetyAndRestrictions(), loadGuardianOverview(), loadGuardianActivity()]);
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Failed to lift contact restriction.");
      return false;
    }
  };

  const login = async (loginRole: "child" | "guardian", usernameOrEmail?: string, password?: string) => {
    const ident = (usernameOrEmail || "").trim();
    if (!ident) {
      return { success: false, error: "Please enter your username or email." };
    }
    if (!password) {
      return { success: false, error: "Please enter your password." };
    }

    try {
      const response = await loginWithPhp(loginRole, ident, password);
      if (response && response.user) {
        clearClientSessionState();
        setSessionNotice(null);
        if (response.token) {
          setInMemoryAuthToken(response.token);
        }
        setLoggedInRole(loginRole);
        setRoleState(loginRole);
        if (loginRole === "child") {
          setActiveTab("home");
          setCurrentUser({
            id: response.user.id,
            name: response.user.name,
            username: response.user.username || ident,
            initials: response.user.initials || "SS",
            avatarColor: response.user.avatarColor || "bg-indigo-600",
            school: response.user.school || "Northbridge School",
            grade: response.user.grade || "Class 8",
            verified: response.user.verified ?? true,
            status: response.user.status || "Active now",
            createdAt: response.user.createdAt ?? null
          });
        } else {
          setGuardianTab("overview");
          setGuardianAccount({
            id: response.user.id,
            name: response.user.name,
            email: response.user.email || ident,
            phone: response.user.phone || "",
            familyCode: response.user.familyCode || "",
            linkedChildren: []
          });
        }
        setIsAuthenticated(true);
        return { success: true };
      }
    } catch (err: any) {
      return { success: false, error: err?.message || "Failed to sign in. Please check your credentials." };
    }

    return { success: false, error: "Invalid credentials or account not found." };
  };

  const logout = async () => {
    isLoggingOutRef.current = true;
    try {
      await activeScreenTimeEndRef.current?.();
      await logoutWithPhp();
    } catch (err) {
      console.error("Failed to revoke session cleanly:", err);
    } finally {
      clearClientSessionState();
      setSessionNotice(null);
      isLoggingOutRef.current = false;
      if (typeof window !== "undefined" && window.location.pathname !== "/") {
        window.history.replaceState(null, "", "/");
      }
    }
  };

  const registerGuardian = async (data: { name: string; email: string; phone: string; password?: string }) => {
    if (!data.password || data.password.length < 8) {
      return { success: false, familyCode: "", error: "Password must be at least 8 characters long." };
    }

    try {
      const response = await registerGuardianWithPhp({
        name: data.name,
        email: data.email,
        phone: data.phone,
        password: data.password
      });

      if (response && response.user) {
        clearClientSessionState();
        setSessionNotice(null);
        if (response.token) {
          setInMemoryAuthToken(response.token);
        }
        const code = response.familyCode || response.user.familyCode || "";
        const newGuardian: GuardianAccount = {
          id: response.user.id,
          name: response.user.name,
          email: response.user.email || data.email,
          phone: response.user.phone || data.phone,
          familyCode: code,
          linkedChildren: []
        };
        setGuardianAccount(newGuardian);
        setLoggedInRole("guardian");
        setRoleState("guardian");
        setGuardianTab("overview");
        setIsAuthenticated(true);
        return { success: true, familyCode: code };
      }
    } catch (err: any) {
      return { success: false, familyCode: "", error: err?.message || "Failed to register guardian in database." };
    }

    return { success: false, familyCode: "", error: "Registration failed. Please check your network and database." };
  };

  const registerChildForGuardian = async (data: {
    name: string;
    username: string;
    password: string;
    school?: string;
    grade?: string;
    email?: string;
  }): Promise<{ success: boolean; error?: string; child?: RegisteredChild }> => {
    try {
      const res = await registerChildWithPhp({
        name: data.name,
        username: data.username,
        password: data.password,
        school: data.school || "Northbridge School",
        grade: data.grade || "Class 8",
        email: data.email
      });

      if (res && res.child) {
        const newChild: RegisteredChild = {
          id: res.child.id,
          name: res.child.name,
          username: res.child.username || data.username,
          email: res.child.email,
          school: res.child.school || "Northbridge School",
          grade: res.child.grade || "Class 8",
          familyCode: res.child.familyCode || guardianAccount.familyCode,
          avatarColor: res.child.avatarColor || "bg-indigo-600",
          initials: res.child.initials || "ST",
          verified: res.child.verified ?? true,
          requireGuardianFriendApproval: res.child.requireGuardianFriendApproval ?? true,
          status: res.child.status || "Active now"
        };

        setRegisteredChildren(prev => {
          const filtered = prev.filter(c => c.username !== newChild.username && c.id !== newChild.id);
          return [newChild, ...filtered];
        });

        setGuardianAccount(prev => ({
          ...prev,
          linkedChildren: prev.linkedChildren.includes(newChild.id)
            ? prev.linkedChildren
            : [...prev.linkedChildren, newChild.id]
        }));

        void loadGuardianActivity();
        return { success: true, child: newChild };
      }
    } catch (err: any) {
      return { success: false, error: err?.message || "Failed to register child account in database." };
    }

    return { success: false, error: "Failed to register child account in database." };
  };

  return (
    <SocialStateContext.Provider
      value={{
        role,
        loggedInRole,
        setRole,
        activeTab,
        setActiveTab,
        guardianTab,
        setGuardianTab,
        currentUser,
        setCurrentUser,
        stories,
        posts,
        friends,
        friendRequests,
        parentPendingRequests,
        awaitingGuardianRequests,
        outgoingRequests,
        declinedRequests,
        sentRequestIds,
        chats,
        activeChatId,
        setActiveChatId,
        startChatWithUser,
        files,
        notifications,
        unreadNotificationsCount,
        safetyEvents,
        reports,
        blockedUsers,
        sosState,
        sosHistory,
        restrictedContacts,
        restrictionsList,
        emergencyContacts,
        screenTimeData,
        guardianOverview,
        guardianActivity,
        guardianPreferences,
        selectedGuardianChildId,
        setSelectedGuardianChildId,
        sectionStatus,
        retrySection,
        isAuthenticated,
        isSessionChecking,
        sessionNotice,
        clearSessionNotice,
        unauthorizedNotice,
        setUnauthorizedNotice,
        setIsAuthenticated,
        guardianAccount,
        registeredChildren,
        login,
        logout,
        registerGuardian,
        registerChildForGuardian,
        refreshRegisteredChildren,
        updateChildProfile,
        sendFriendRequest,
        acceptFriendRequest,
        declineFriendRequest,
        cancelOutgoingRequest,
        removeFriend,
        approveRequestByParent,
        rejectRequestByParent,
        updateChildFriendPolicy,
        blockUser,
        unblockUser,
        reportUser,
        updateReportStatus,
        sendMessage,
        loadConversationHistory,
        markChatAsRead,
        triggerSOS,
        acknowledgeSOS,
        retrySOSDispatch,
        cancelSOS,
        addEmergencyContact,
        updateEmergencyContact,
        deleteEmergencyContact,
        saveScreenTimeSettings,
        loadScreenTimeForChild,
        saveGuardianSettings,
        shareFile,
        downloadFile,
        deleteFile,
        likePost,
        addComment,
        createPost,
        deletePost,
        isCreatePostOpen,
        setIsCreatePostOpen,
        openCreatePost,
        closeCreatePost,
        loadNotifications,
        markNotificationsRead,
        archiveNotification,
        deleteNotification,
        addStory,
        viewStory,
        likeStoryItem,
        deleteStoryItem,
        replyToStory,
        markEventReviewed,
        restrictContact,
        unrestrictContact,
        resolveSafetyEvent
      }}
    >
      {children}
    </SocialStateContext.Provider>
  );
}

export function useSocialState() {
  const context = useContext(SocialStateContext);
  if (!context) {
    throw new Error("useSocialState must be used within a SocialStateProvider");
  }
  return context;
}

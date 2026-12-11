// client/src/services/api.ts - Centralized, configurable REST API client for SafeSphere PHP backend

const DEFAULT_REQUEST_TIMEOUT_MS = 15000;

let inMemoryBearerToken: string | null = null;
let onUnauthorizedCallback: ((error: ApiError) => void) | null = null;

/**
 * Single configurable backend base URL driven by VITE_API_BASE_URL (defaults to "/api",
 * which proxies first-party in Vite dev mode or reverse-proxy deployments so HTTP-only cookies stay first-party).
 */
export function getApiBaseUrl(): string {
  const configured =
    typeof import.meta !== "undefined" && import.meta.env
      ? (import.meta.env.VITE_API_BASE_URL as string | undefined)
      : undefined;
  const normalized = (configured || "/api").trim().replace(/\/+$/, "");
  return normalized || "/api";
}

/**
 * Security trade-off note:
 * - Browser sessions use HTTP-only, SameSite=Lax cookies (`safesphere_session`) set by the server
 *   so session secrets cannot be exfiltrated via `localStorage` or `document.cookie` from JS/XSS.
 * - An optional in-memory bearer token is retained in volatile JS memory only (never persisted to storage)
 *   for environments where cookies cannot cross origins; reloading clears volatile memory cleanly and
 *   restores state via the HTTP-only cookie through `/api/me.php`.
 */
export function setInMemoryAuthToken(token: string | null): void {
  inMemoryBearerToken = token;
}

export function setOnUnauthorizedHandler(handler: ((error: ApiError) => void) | null): void {
  onUnauthorizedCallback = handler;
}

export class ApiError extends Error {
  status: number;
  code: string;

  constructor(message: string, status = 500, code = "API_ERROR") {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
  }
}

export interface ApiEnvelope<T = any> {
  success: boolean;
  message?: string;
  error?: string;
  code?: string;
  data?: T;
}

export async function apiRequest<T = any>(
  endpoint: string,
  options: RequestInit = {},
  config: { notifyOnUnauthorized?: boolean; timeoutMs?: number } = {}
): Promise<T> {
  const baseUrl = getApiBaseUrl();
  const cleanEndpoint = endpoint.replace(/^\/+/, "");
  const url = `${baseUrl}/${cleanEndpoint}`;
  const notifyOnUnauthorized = config.notifyOnUnauthorized ?? true;
  const timeoutMs = config.timeoutMs ?? DEFAULT_REQUEST_TIMEOUT_MS;

  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), timeoutMs);

  try {
    const headers: Record<string, string> = {
      Accept: "application/json",
      ...((options.headers as Record<string, string>) || {})
    };

    if (options.body && !(options.body instanceof FormData) && !headers["Content-Type"]) {
      headers["Content-Type"] = "application/json";
    }
    if (inMemoryBearerToken && !headers["Authorization"]) {
      headers["Authorization"] = `Bearer ${inMemoryBearerToken}`;
    }

    const response = await fetch(url, {
      ...options,
      credentials: "include",
      signal: options.signal ?? controller.signal,
      headers
    });

    const contentType = response.headers.get("content-type") || "";
    if (!contentType.includes("application/json")) {
      throw new ApiError(
        "Unexpected server response format. Verify the SafeSphere PHP backend is running.",
        response.status || 502,
        "INVALID_RESPONSE"
      );
    }

    let json: ApiEnvelope<T>;
    try {
      json = (await response.json()) as ApiEnvelope<T>;
    } catch {
      throw new ApiError("Malformed JSON returned by server.", response.status || 502, "INVALID_JSON_RESPONSE");
    }

    if (!response.ok || json.success === false) {
      const message = json.message || json.error || `Request failed with status ${response.status}.`;
      const code = json.code || `HTTP_${response.status}`;
      const apiErr = new ApiError(message, response.status, code);

      if (response.status === 401 && notifyOnUnauthorized) {
        inMemoryBearerToken = null;
        onUnauthorizedCallback?.(apiErr);
      }

      throw apiErr;
    }

    return (json.data !== undefined ? json.data : json) as T;
  } catch (err: any) {
    if (err instanceof ApiError) {
      throw err;
    }
    if (err?.name === "AbortError") {
      throw new ApiError("Request timed out while contacting SafeSphere backend.", 408, "TIMEOUT_ERROR");
    }
    throw new ApiError(
      "Unable to reach SafeSphere backend server. Check your connection and server status.",
      0,
      "NETWORK_ERROR"
    );
  } finally {
    clearTimeout(timeoutId);
  }
}

export interface AuthUserDto {
  id: string;
  role: "child" | "guardian";
  name: string;
  username: string;
  email?: string;
  phone?: string;
  school?: string;
  grade?: string;
  familyCode?: string;
  guardianId?: string | null;
  avatarColor?: string;
  initials?: string;
  verified?: boolean;
  requireGuardianFriendApproval?: boolean;
  status?: string;
  createdAt?: string | null;
}

export interface AuthSessionResponse {
  token?: string;
  expiresAt: string;
  authMode?: string;
  user: AuthUserDto;
  familyCode?: string;
}

export async function loginWithPhp(
  role: "child" | "guardian",
  identifier: string,
  password: string
): Promise<AuthSessionResponse> {
  const data = await apiRequest<AuthSessionResponse>(
    "login.php",
    {
      method: "POST",
      body: JSON.stringify({ role, identifier, password })
    },
    { notifyOnUnauthorized: false }
  );
  if (data.token) {
    setInMemoryAuthToken(data.token);
  }
  return data;
}

export async function logoutWithPhp(): Promise<void> {
  try {
    await apiRequest("logout.php", { method: "POST" }, { notifyOnUnauthorized: false });
  } finally {
    setInMemoryAuthToken(null);
  }
}

export async function fetchCurrentSessionWithPhp(): Promise<{
  user: AuthUserDto;
  session: { id: string; expiresAt: string };
}> {
  return await apiRequest("me.php", { method: "GET" }, { notifyOnUnauthorized: false });
}

export async function registerGuardianWithPhp(data: {
  name: string;
  email: string;
  phone: string;
  password: string;
}): Promise<AuthSessionResponse> {
  const res = await apiRequest<AuthSessionResponse>(
    "register_guardian.php",
    {
      method: "POST",
      body: JSON.stringify(data)
    },
    { notifyOnUnauthorized: false }
  );
  if (res.token) {
    setInMemoryAuthToken(res.token);
  }
  return res;
}

export async function registerChildWithPhp(data: {
  name: string;
  username: string;
  password: string;
  school?: string;
  grade?: string;
  email?: string;
}): Promise<{ child: AuthUserDto }> {
  return await apiRequest("register_child.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchChildrenWithPhp(childId?: string): Promise<{ children: AuthUserDto[] }> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_children.php${qs}`, { method: "GET" });
}

export async function validateFamilyCodeWithPhp(code: string): Promise<{ valid: boolean; guardianName?: string }> {
  return await apiRequest(
    "validate_code.php",
    {
      method: "POST",
      body: JSON.stringify({ code })
    },
    { notifyOnUnauthorized: false }
  );
}

export async function updateProfileWithPhp(data: {
  school?: string;
  grade?: string;
  status?: string;
}): Promise<{ user: AuthUserDto }> {
  return await apiRequest("update_profile.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function checkBackendHealth(): Promise<{ healthy: boolean; status?: string }> {
  try {
    const data = await apiRequest<{ status: string }>(
      "health.php",
      { method: "GET" },
      { notifyOnUnauthorized: false }
    );
    return { healthy: data.status === "healthy", status: data.status };
  } catch {
    return { healthy: false };
  }
}

export async function fetchClassmatesWithPhp(): Promise<{ classmates: any[] }> {
  return await apiRequest("get_classmates.php", { method: "GET" });
}

export async function fetchChildProfileWithPhp(params: { username?: string; userId?: string }): Promise<{ profile: any }> {
  const qs = new URLSearchParams();
  if (params.username) qs.append("username", params.username);
  if (params.userId) qs.append("user_id", params.userId);
  return await apiRequest(`get_child_profile.php?${qs.toString()}`, { method: "GET" });
}

export async function fetchFriendsWithPhp(childId?: string): Promise<{ friends: any[] }> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_friends.php${qs}`, { method: "GET" });
}

export async function fetchFriendRequestsWithPhp(childId?: string): Promise<{
  incoming: any[];
  childPending: any[];
  parentPending: any[];
  awaitingGuardian: any[];
  sent: any[];
  declined: any[];
}> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_friend_requests.php${qs}`, { method: "GET" });
}

export async function sendFriendRequestWithPhp(data: {
  receiverId: string;
  receiverUsername?: string;
  note?: string;
}): Promise<{ request: any }> {
  return await apiRequest("send_friend_request.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function approveFriendRequestParentWithPhp(requestId: string): Promise<{
  requestId: string;
  status: string;
  parentApproved: boolean;
  childId?: string;
  friend?: any;
  request: any;
}> {
  return await apiRequest("approve_friend_request_parent.php", {
    method: "POST",
    body: JSON.stringify({ requestId })
  });
}

export async function rejectFriendRequestParentWithPhp(requestId: string): Promise<{ requestId: string; status: string }> {
  return await apiRequest("reject_friend_request_parent.php", {
    method: "POST",
    body: JSON.stringify({ requestId })
  });
}

export async function acceptFriendRequestWithPhp(requestId: string): Promise<{
  requestId: string;
  status: string;
  requiresGuardianApproval: boolean;
  parentApproved: boolean;
  friend?: any;
  request?: any;
}> {
  return await apiRequest("accept_friend_request.php", {
    method: "POST",
    body: JSON.stringify({ requestId })
  });
}

export async function declineFriendRequestWithPhp(requestId: string): Promise<{ requestId: string; status: string }> {
  return await apiRequest("decline_friend_request.php", {
    method: "POST",
    body: JSON.stringify({ requestId })
  });
}

export async function cancelFriendRequestWithPhp(requestId: string): Promise<{ requestId: string; status: string }> {
  return await apiRequest("cancel_friend_request.php", {
    method: "POST",
    body: JSON.stringify({ requestId })
  });
}

export async function removeFriendWithPhp(data: {
  friendId: string;
  childId?: string;
}): Promise<{ removedFriendId: string; childId: string }> {
  return await apiRequest("remove_friend.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function updateChildFriendPolicyWithPhp(data: {
  childId: string;
  requireGuardianFriendApproval: boolean;
}): Promise<{ childId: string; requireGuardianFriendApproval: boolean }> {
  return await apiRequest("update_child_friend_policy.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchPostsWithPhp(): Promise<{ posts: any[] }> {
  return await apiRequest("get_posts.php", { method: "GET" });
}

export async function createPostWithPhp(data: { content: string; attachment?: any }): Promise<{ post: any }> {
  return await apiRequest("create_post.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function likePostWithPhp(postId: string): Promise<{ isLiked: boolean; likes: number }> {
  return await apiRequest("like_post.php", {
    method: "POST",
    body: JSON.stringify({ postId })
  });
}

export async function addCommentWithPhp(postId: string, text: string): Promise<{ comment: any }> {
  return await apiRequest("add_comment.php", {
    method: "POST",
    body: JSON.stringify({ postId, text })
  });
}

export async function deletePostWithPhp(postId: string): Promise<{ postId: string }> {
  return await apiRequest("delete_post.php", {
    method: "POST",
    body: JSON.stringify({ postId })
  });
}

export async function fetchStoriesWithPhp(): Promise<{ stories: any[] }> {
  return await apiRequest("get_stories.php", { method: "GET" });
}

export async function createStoryWithPhp(data: {
  type: "text" | "photo";
  content: string;
  caption?: string;
  backgroundGradient?: string;
  tag?: string;
}): Promise<{ storyId: string }> {
  return await apiRequest("create_story.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function likeStoryWithPhp(storyId: string): Promise<{ isLiked: boolean; likes: number }> {
  return await apiRequest("like_story.php", {
    method: "POST",
    body: JSON.stringify({ storyId })
  });
}

export async function deleteStoryWithPhp(storyId: string): Promise<{ storyId: string }> {
  return await apiRequest("delete_story.php", {
    method: "POST",
    body: JSON.stringify({ storyId })
  });
}

export async function fetchChatsWithPhp(limit = 30): Promise<{ chats: any[] }> {
  return await apiRequest(`get_chats.php?limit=${encodeURIComponent(String(limit))}`, { method: "GET" });
}

export async function fetchMessagesWithPhp(params: {
  chatId?: string;
  partnerId?: string;
  limit?: number;
  beforeId?: string;
}): Promise<{
  chatId: string;
  partner: any;
  messages: any[];
  hasMore: boolean;
  nextBeforeId: string | null;
  unreadCount: number;
}> {
  const qs = new URLSearchParams();
  if (params.chatId) qs.set("chat_id", params.chatId);
  if (params.partnerId) qs.set("partner_id", params.partnerId);
  if (params.limit) qs.set("limit", String(params.limit));
  if (params.beforeId) qs.set("before_id", params.beforeId);
  return await apiRequest(`get_messages.php?${qs.toString()}`, { method: "GET" });
}

export async function markMessagesReadWithPhp(data: {
  chatId?: string;
  partnerId?: string;
}): Promise<{ chatId: string; markedReadCount: number; unreadCount: number }> {
  return await apiRequest("mark_messages_read.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function sendMessageWithPhp(data: {
  receiverId: string;
  text: string;
  attachment?: any;
  clientMessageId?: string;
}): Promise<{ msgId: string; chatId: string; duplicate?: boolean; message?: any }> {
  return await apiRequest("send_message.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchFilesWithPhp(): Promise<{ files: any[] }> {
  return await apiRequest("get_files.php", { method: "GET" });
}

export async function createFileWithPhp(data: {
  name: string;
  size?: string;
  type?: "pdf" | "ppt" | "image" | "doc" | "other";
  course?: string;
  visibility?: "private" | "shared_friends" | "circle";
}): Promise<{ file: any }> {
  return await apiRequest("create_file.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function uploadFileWithPhp(formData: FormData): Promise<{ file: any }> {
  return await apiRequest(
    "upload_file.php",
    {
      method: "POST",
      body: formData
    },
    { timeoutMs: 30000 }
  );
}

export async function deleteFileWithPhp(fileId: string): Promise<{ fileId: string; deleted: boolean }> {
  return await apiRequest("delete_file.php", {
    method: "POST",
    body: JSON.stringify({ fileId })
  });
}

export async function downloadFileWithPhp(fileId: string, fallbackName: string): Promise<void> {
  const baseUrl = getApiBaseUrl();
  const headers: Record<string, string> = {};
  if (inMemoryBearerToken) {
    headers["Authorization"] = `Bearer ${inMemoryBearerToken}`;
  }
  const response = await fetch(`${baseUrl}/download_file.php?id=${encodeURIComponent(fileId)}`, {
    method: "GET",
    credentials: "include",
    headers
  });

  if (!response.ok) {
    let message = `Download failed (${response.status}).`;
    let code = `HTTP_${response.status}`;
    const ct = response.headers.get("content-type") || "";
    if (ct.includes("application/json")) {
      try {
        const errJson = await response.json();
        message = errJson?.message || errJson?.error || message;
        code = errJson?.code || code;
      } catch {
        // fallback message
      }
    }
    const err = new ApiError(message, response.status, code);
    if (response.status === 401) {
      inMemoryBearerToken = null;
      onUnauthorizedCallback?.(err);
    }
    throw err;
  }

  const blob = await response.blob();
  const objUrl = URL.createObjectURL(blob);
  try {
    const link = document.createElement("a");
    link.href = objUrl;
    link.download = fallbackName || "safesphere-file";
    link.style.display = "none";
    document.body.appendChild(link);
    link.click();
    link.remove();
  } finally {
    setTimeout(() => URL.revokeObjectURL(objUrl), 2000);
  }
}

export async function fetchNotificationsWithPhp(
  filter: "active" | "unread" | "archived" | "all" = "active"
): Promise<{ notifications: any[]; unreadCount?: number; filter?: string }> {
  return await apiRequest(`get_notifications.php?filter=${encodeURIComponent(filter)}`, { method: "GET" });
}

export async function fetchUnreadNotificationsCountWithPhp(): Promise<{ unreadCount: number }> {
  return await apiRequest("get_unread_notifications_count.php", { method: "GET" });
}

export async function markNotificationsReadWithPhp(
  notificationId?: string
): Promise<{ updatedCount: number; unreadCount?: number }> {
  return await apiRequest("mark_notifications_read.php", {
    method: "POST",
    body: JSON.stringify(notificationId ? { notificationId } : {})
  });
}

export async function deleteNotificationWithPhp(
  notificationId: string,
  mode: "delete" | "archive" | "unarchive" = "delete"
): Promise<{ notificationId: string; mode: string; unreadCount: number }> {
  return await apiRequest("delete_notification.php", {
    method: "POST",
    body: JSON.stringify({ notificationId, mode })
  });
}

export async function fetchRestrictedContactsWithPhp(childId?: string): Promise<{
  restrictedIds: string[];
  restrictions: any[];
}> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_restricted_contacts.php${qs}`, { method: "GET" });
}

export async function restrictContactWithPhp(data: {
  contactId: string;
  contactName: string;
  childId?: string;
  reason?: string;
}): Promise<{
  restrictionId?: string;
  childId: string;
  contactId: string;
  contactName?: string;
  status?: string;
  event?: any;
}> {
  return await apiRequest("restrict_contact.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function unrestrictContactWithPhp(
  contactId: string,
  childId?: string
): Promise<{ contactId: string; childId?: string | null; removedCount?: number; status?: string }> {
  return await apiRequest("unrestrict_contact.php", {
    method: "POST",
    body: JSON.stringify({ contactId, childId })
  });
}

export async function blockUserWithPhp(data: {
  blockedUserId: string;
  childId?: string;
  reason?: string;
}): Promise<{ blockId: string; blockedUserId: string; childId: string; eventId: string; status?: string }> {
  return await apiRequest("block_user.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function unblockUserWithPhp(data: {
  blockedUserId: string;
  childId?: string;
}): Promise<{ blockId: string; blockedUserId: string; childId: string; status: string }> {
  return await apiRequest("unblock_user.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchBlockedUsersWithPhp(childId?: string): Promise<{
  blockedUsers: any[];
  blockedIds: string[];
}> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_blocked_users.php${qs}`, { method: "GET" });
}

export async function submitReportWithPhp(data: {
  reportedUserId?: string;
  reportedUserName?: string;
  targetType?: "user" | "post" | "comment" | "story" | "message_reference";
  targetId?: string;
  category: string;
  notes?: string;
  childId?: string;
}): Promise<{
  reportId: string;
  eventId: string;
  targetType?: string;
  targetId?: string | null;
  severity: "low" | "medium" | "high";
  status?: string;
  reviewDecision?: string;
}> {
  return await apiRequest("submit_report.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchReportsWithPhp(params?: {
  status?: string;
  severity?: string;
  childId?: string;
}): Promise<{ reports: any[] }> {
  const qs = new URLSearchParams();
  if (params?.status) qs.set("status", params.status);
  if (params?.severity) qs.set("severity", params.severity);
  if (params?.childId) qs.set("child_id", params.childId);
  const query = qs.toString();
  return await apiRequest(`get_reports.php${query ? `?${query}` : ""}`, { method: "GET" });
}

export async function fetchReportStatusWithPhp(reportId: string): Promise<{ report: any }> {
  return await apiRequest(`get_report_status.php?report_id=${encodeURIComponent(reportId)}`, { method: "GET" });
}

export async function updateReportStatusWithPhp(data: {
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
}): Promise<{ reportId: string; status: string; reviewDecision: string; report: any }> {
  return await apiRequest("update_report_status.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchSafetyEventsWithPhp(childId?: string): Promise<{ events: any[] }> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_safety_events.php${qs}`, { method: "GET" });
}

export interface SafetyAnalysisStatusDto {
  enabled: boolean;
  mode: "disabled" | "mock" | "provider";
  provider: string;
  statusLabel: string;
  requiresHumanReview: boolean;
  autoEnforcement: boolean;
  disclaimer: string;
  futureRiskCategories?: { key: string; label: string }[];
  queueSummary?: Record<string, number>;
}

export interface SafetyEventSummaryResponseDto {
  eventId: string;
  aiGenerated: boolean;
  mode: "disabled" | "mock" | "provider";
  summary: string;
  confirmedFacts: string[];
  possibleConcerns: string[];
  referencedEventId: string;
  groundedEvidenceRefs: string[];
  aiDisclosure: string;
}

export async function summarizeSafetyEventWithPhp(
  eventId: string
): Promise<SafetyEventSummaryResponseDto> {
  return await apiRequest("summarize_safety_event.php", {
    method: "POST",
    body: JSON.stringify({ eventId })
  });
}

export interface GuardianAuditLogDto {
  id: string;
  actorUserId: string | null;
  actorRole: string;
  actorLabel: string;
  action: string;
  actionLabel: string;
  resourceType: string;
  resourceId: string | null;
  targetUserId: string | null;
  status: "success" | "denied" | "error";
  summary: string;
  createdAt: string;
}

export interface GuardianAuditResponseDto {
  logs: GuardianAuditLogDto[];
  summary: {
    totalLogs: number;
    deniedCount: number;
    safetyAccessCount: number;
    reviewActionsCount: number;
  };
  transparency: {
    loggedActionsNote: string;
    verifiedProtections: string[];
    configuredPolicies: {
      safetyAssistantRetentionDays: number;
      analysisContextWindowLimit: number;
      analysisExpirationHours: number;
      humanReviewRequired: boolean;
    };
  };
}

export async function fetchGuardianAuditLogsWithPhp(params?: {
  actionCategory?: "all" | "safety" | "access_denied" | "child_management" | "sos" | "account";
  status?: "all" | "success" | "denied" | "error";
  dateFrom?: string;
  dateTo?: string;
  limit?: number;
}): Promise<GuardianAuditResponseDto> {
  const qs = new URLSearchParams();
  if (params?.actionCategory) qs.set("actionCategory", params.actionCategory);
  if (params?.status) qs.set("status", params.status);
  if (params?.dateFrom) qs.set("dateFrom", params.dateFrom);
  if (params?.dateTo) qs.set("dateTo", params.dateTo);
  if (params?.limit) qs.set("limit", String(params.limit));
  const query = qs.toString();
  return await apiRequest(`get_guardian_audit_logs.php${query ? `?${query}` : ""}`, {
    method: "GET"
  });
}

export interface SafetyAssistantStateDto {
  assistantEnabled: boolean;
  statusLabel: string;
  disclaimer: string;
  retentionPolicy: string;
  sessionId: string | null;
  messages: Array<{
    id: string;
    role: "child" | "assistant";
    content: string;
    riskFlag?: string | null;
    createdAt?: string;
  }>;
  suggestedQuestions: string[];
  resources: Array<{ id: string; label: string; action: string }>;
}

export interface SafetyAssistantReplyDto {
  assistantEnabled: boolean;
  aiGenerated: boolean;
  riskFlag?: string | null;
  highRisk: boolean;
  reply: string;
  recommendedShortcuts: string[];
  emergencyServicesContacted: boolean;
  disclaimer: string;
}

export async function fetchSafetyAssistantWithPhp(): Promise<SafetyAssistantStateDto> {
  return await apiRequest("safety_assistant.php", { method: "GET" });
}

export async function sendSafetyAssistantMessageWithPhp(
  message: string
): Promise<SafetyAssistantReplyDto> {
  return await apiRequest("safety_assistant.php", {
    method: "POST",
    body: JSON.stringify({ action: "ask", message })
  });
}

export async function resetSafetyAssistantWithPhp(): Promise<SafetyAssistantStateDto> {
  return await apiRequest("safety_assistant.php", {
    method: "POST",
    body: JSON.stringify({ action: "reset" })
  });
}

export async function fetchSafetyAnalysisStatusWithPhp(): Promise<SafetyAnalysisStatusDto> {
  return await apiRequest("get_safety_analysis_status.php", { method: "GET" });
}

export async function createSafetyEventWithPhp(data: {
  childId?: string;
  type: string;
  title: string;
  category: string;
  detail: string;
  severity: "low" | "medium" | "high";
  status?: "open" | "reviewed" | "resolved";
  signals?: string[];
  recommendedAction?: string;
  relatedContactId?: string;
  relatedContactName?: string;
}): Promise<{ eventId: string; childId: string }> {
  return await apiRequest("create_safety_event.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function updateSafetyEventWithPhp(
  id: string,
  status: "open" | "reviewed" | "resolved",
  options?: { reviewDecision?: string; resolutionNotes?: string; reviewWorkflowStatus?: string; resolution?: string }
): Promise<{ eventId: string; status: string; reviewWorkflowStatus?: string; reportStatus?: string | null }> {
  return await apiRequest("update_safety_event.php", {
    method: "POST",
    body: JSON.stringify({ id, status, ...(options || {}) })
  });
}

export async function fetchEmergencyContactsWithPhp(childId?: string): Promise<{ contacts: any[] }> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_emergency_contacts.php${qs}`, { method: "GET" });
}

export async function addEmergencyContactWithPhp(data: {
  name: string;
  relation: string;
  phone: string;
  email?: string;
  childId?: string;
  priorityOrder?: number;
  notifyOnSos?: boolean;
  preferredChannel?: "in_app" | "sms" | "email" | "push";
}): Promise<{ contact: any }> {
  return await apiRequest("add_emergency_contact.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function updateEmergencyContactWithPhp(data: {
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
  verified?: boolean;
}): Promise<{ contact: any }> {
  return await apiRequest("update_emergency_contact.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function deleteEmergencyContactWithPhp(id: string): Promise<{ id: string }> {
  return await apiRequest("delete_emergency_contact.php", {
    method: "POST",
    body: JSON.stringify({ id })
  });
}

export async function fetchSosStatusWithPhp(childId?: string): Promise<{ active: boolean; sos: any | null }> {
  const qs = childId ? `?child_id=${encodeURIComponent(childId)}` : "";
  return await apiRequest(`get_sos_status.php${qs}`, { method: "GET" });
}

export async function fetchSosHistoryWithPhp(params?: {
  childId?: string;
  status?: string;
}): Promise<{ history: any[] }> {
  const qs = new URLSearchParams();
  if (params?.childId) qs.set("child_id", params.childId);
  if (params?.status) qs.set("status", params.status);
  const query = qs.toString();
  return await apiRequest(`get_sos_history.php${query ? `?${query}` : ""}`, { method: "GET" });
}

export async function triggerSosWithPhp(data: {
  locationShared?: boolean;
  locationSummary?: string;
  note?: string;
  childId?: string;
  clientRequestId?: string;
  simulateDeliveryFailure?: boolean;
} = {}): Promise<{
  active: boolean;
  duplicate?: boolean;
  sosId: string;
  safetyEventId: string;
  sentAt: string;
  locationShared: boolean;
  childId: string;
  status: string;
  sos?: any;
}> {
  return await apiRequest("trigger_sos.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function acknowledgeSosWithPhp(data: {
  sosId?: string;
  childId?: string;
} = {}): Promise<{ sosId: string; status: string; acknowledgedAt?: string; sos?: any }> {
  return await apiRequest("acknowledge_sos.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function retrySosDispatchWithPhp(data: {
  sosId: string;
  simulateDeliveryFailure?: boolean;
}): Promise<{ sosId: string; status: string; retrySummary: any; sos?: any }> {
  return await apiRequest("retry_sos_dispatch.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function resolveSosWithPhp(data: {
  sosId?: string;
  childId?: string;
  status?: "resolved" | "false_alarm";
} = {}): Promise<{ active: boolean; status?: string; resolvedCount: number }> {
  return await apiRequest("resolve_sos.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export interface ScreenTimeDayDto {
  date: string;
  name: string;
  shortName: string;
  totalHours: number;
  studyHours: number;
  chatHours: number;
  socialHours?: number;
  totalMinutes: number;
  studyMinutes: number;
  messagingMinutes: number;
  socialMinutes: number;
  limitExceeded?: boolean;
}

export interface ScreenTimeResponseDto {
  childId: string | null;
  timezone?: string;
  todayDate?: string;
  dailyLimitHours: number;
  dailyLimitMinutes?: number;
  curfewTime: string;
  hasUsageData: boolean;
  limitExceededToday?: boolean;
  today: {
    totalMinutes: number;
    studyMinutes: number;
    messagingMinutes: number;
    socialMinutes: number;
  };
  days: ScreenTimeDayDto[];
  activeSession?: {
    id: string;
    activityCategory: string;
    startedAt: string;
    lastHeartbeatAt?: string;
    durationSeconds: number;
  } | null;
  scopeNotice?: string;
}

export interface GuardianPreferencesDto {
  guardianId: string;
  smsAlertsEnabled: boolean;
  pushAlertsEnabled: boolean;
  emailDigestEnabled: boolean;
  sosInstantAlert: boolean;
  weeklyActivityDigest: boolean;
  defaultDailyLimitHours: number;
  defaultDailyLimitMinutes?: number;
  defaultCurfewTime: string;
  timezone: string;
  requireApprovalForNewChildren: boolean;
  persisted?: boolean;
  updatedAt?: string | null;
}

export interface GuardianOverviewResponseDto {
  timezone: string;
  selectedChildId: string | null;
  childProfiles: any[];
  totals: {
    activeConnectionsCount: number;
    pendingFriendApprovalsCount: number;
    openSafetyEventsCount: number;
    reportsRequiringReviewCount: number;
    activeSosCount: number;
  };
  recentSafetyEvents: any[];
  recentReportsRequiringReview: any[];
  screenTimeSummary: ScreenTimeResponseDto;
  sosStatus: { active: boolean; sos: any | null };
  alerts: Array<{
    id: string;
    level: "critical" | "warning" | "info";
    title: string;
    message: string;
    targetTab: string;
  }>;
  safetySummary?: {
    overallSafetyStatus: "ALL_CLEAR" | "REVIEW_RECOMMENDED" | "ATTENTION_NEEDED";
    eventsRequiringReviewCount: number;
    resolvedEventsCount: number;
    connectionSafetyAlertsCount: number;
    riskCategories: Array<{ category: string; count: number; openCount: number }>;
    trendSummary: { current7d: number; previous7d: number; direction: "up" | "down" | "stable" };
  };
}

export async function fetchScreenTimeWithPhp(
  childId?: string,
  timezone?: string
): Promise<ScreenTimeResponseDto> {
  const qs = new URLSearchParams();
  if (childId) qs.set("child_id", childId);
  if (timezone) qs.set("timezone", timezone);
  const query = qs.toString();
  return await apiRequest(`get_screen_time.php${query ? `?${query}` : ""}`, { method: "GET" });
}

export async function saveScreenTimeSettingsWithPhp(data: {
  dailyLimitHours: number;
  curfewTime: string;
  childId?: string;
  timezone?: string;
}): Promise<{
  dailyLimitHours: number;
  dailyLimitMinutes: number;
  curfewTime: string;
  timezone?: string;
  childIds: string[];
}> {
  return await apiRequest("save_screen_time_settings.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function sendScreenTimeSessionWithPhp(data: {
  action: "start" | "heartbeat" | "end";
  sessionId?: string;
  clientSessionKey?: string;
  activityCategory?: "study" | "social_feed" | "messaging" | "files" | "other";
  elapsedSeconds?: number;
  timezone?: string;
}): Promise<{ duplicate?: boolean; session: any; todaySummary: any }> {
  return await apiRequest("screen_time_session.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

export async function fetchGuardianOverviewWithPhp(
  childId?: string,
  timezone?: string
): Promise<GuardianOverviewResponseDto> {
  const qs = new URLSearchParams();
  if (childId) qs.set("child_id", childId);
  if (timezone) qs.set("timezone", timezone);
  const query = qs.toString();
  return await apiRequest(`get_guardian_overview.php${query ? `?${query}` : ""}`, { method: "GET" });
}

export async function fetchGuardianActivityWithPhp(
  childId?: string,
  period: "daily" | "weekly" = "weekly",
  timezone?: string
): Promise<{
  timezone?: string;
  period?: string;
  childOverviews: any[];
  childAggregates?: any[];
  summaries: any[];
  privacyNotice?: string;
}> {
  const qs = new URLSearchParams();
  if (childId) qs.set("child_id", childId);
  qs.set("period", period);
  if (timezone) qs.set("timezone", timezone);
  return await apiRequest(`get_guardian_activity.php?${qs.toString()}`, { method: "GET" });
}

export async function fetchGuardianSettingsWithPhp(): Promise<{
  preferences: GuardianPreferencesDto;
  childrenPolicies: any[];
}> {
  return await apiRequest("get_guardian_settings.php", { method: "GET" });
}

export async function saveGuardianSettingsWithPhp(data: {
  smsAlertsEnabled?: boolean;
  pushAlertsEnabled?: boolean;
  emailDigestEnabled?: boolean;
  sosInstantAlert?: boolean;
  weeklyActivityDigest?: boolean;
  defaultDailyLimitHours?: number;
  defaultCurfewTime?: string;
  timezone?: string;
  requireApprovalForNewChildren?: boolean;
}): Promise<{ preferences: GuardianPreferencesDto }> {
  return await apiRequest("save_guardian_settings.php", {
    method: "POST",
    body: JSON.stringify(data)
  });
}

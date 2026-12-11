import { useState, type FormEvent } from "react";
import {
  AlertOctagon,
  Phone,
  ShieldCheck,
  CheckCircle2,
  MapPin,
  Clock,
  Plus,
  RefreshCw,
  Trash2,
  X,
  Pencil,
  Check,
  XCircle
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { useSocialState, EmergencyContact } from "@/contexts/SocialStateContext";
import { toast } from "sonner";

export function GuardianEmergencyContacts() {
  const {
    emergencyContacts,
    sosState,
    sosHistory,
    triggerSOS,
    acknowledgeSOS,
    retrySOSDispatch,
    cancelSOS,
    addEmergencyContact,
    updateEmergencyContact,
    deleteEmergencyContact,
    guardianAccount,
    registeredChildren,
    sectionStatus,
    retrySection
  } = useSocialState();

  const [isSosBusy, setIsSosBusy] = useState(false);
  const [showAddForm, setShowAddForm] = useState(false);
  const [contactName, setContactName] = useState("");
  const [contactRelation, setContactRelation] = useState("");
  const [contactPhone, setContactPhone] = useState("");
  const [contactEmail, setContactEmail] = useState("");
  const [contactChannel, setContactChannel] = useState<"sms" | "email" | "push" | "in_app">("sms");
  const [contactPriority, setContactPriority] = useState<number>(1);
  const [contactNotifyOnSos, setContactNotifyOnSos] = useState<boolean>(true);
  const [isSubmittingContact, setIsSubmittingContact] = useState(false);

  // Edit contact state
  const [editingId, setEditingId] = useState<string | null>(null);
  const [editName, setEditName] = useState("");
  const [editRelation, setEditRelation] = useState("");
  const [editPhone, setEditPhone] = useState("");
  const [editEmail, setEditEmail] = useState("");
  const [editPriority, setEditPriority] = useState<number>(1);
  const [editChannel, setEditChannel] = useState<"sms" | "email" | "push" | "in_app">("sms");
  const [editNotifyOnSos, setEditNotifyOnSos] = useState<boolean>(true);
  const [isSavingEdit, setIsSavingEdit] = useState(false);

  const [deletingId, setDeletingId] = useState<string | null>(null);

  const childName = sosState.childName || registeredChildren[0]?.name || "Child";
  const guardianName = guardianAccount.name || "Primary Guardian";

  const handleToggleSOS = async (action: "trigger" | "acknowledge" | "resolve" | "retry") => {
    setIsSosBusy(true);
    try {
      if (action === "trigger") {
        await triggerSOS(false);
      } else if (action === "acknowledge") {
        await acknowledgeSOS(sosState.id);
      } else if (action === "retry" && sosState.id) {
        await retrySOSDispatch(sosState.id);
      } else {
        await cancelSOS();
      }
    } finally {
      setIsSosBusy(false);
    }
  };

  const handleAddContact = async (e: FormEvent) => {
    e.preventDefault();
    if (!contactName.trim() || !contactRelation.trim() || !contactPhone.trim()) {
      toast.error("Name, relationship, and phone number are required.");
      return;
    }

    setIsSubmittingContact(true);
    try {
      const ok = await addEmergencyContact({
        name: contactName.trim(),
        relation: contactRelation.trim(),
        phone: contactPhone.trim(),
        email: contactEmail.trim() || undefined,
        childId: registeredChildren[0]?.id,
        priorityOrder: contactPriority,
        notifyOnSos: contactNotifyOnSos,
        preferredChannel: contactChannel
      });
      if (ok) {
        setContactName("");
        setContactRelation("");
        setContactPhone("");
        setContactEmail("");
        setContactChannel("sms");
        setContactPriority(emergencyContacts.length + 2);
        setContactNotifyOnSos(true);
        setShowAddForm(false);
      }
    } finally {
      setIsSubmittingContact(false);
    }
  };

  const startEditContact = (c: EmergencyContact) => {
    setEditingId(c.id);
    setEditName(c.name);
    setEditRelation(c.relation);
    setEditPhone(c.phone);
    setEditEmail(c.email || "");
    setEditPriority(c.priorityOrder || 1);
    setEditChannel(c.preferredChannel || "sms");
    setEditNotifyOnSos(c.notifyOnSos !== false);
  };

  const handleSaveEdit = async (e: FormEvent) => {
    e.preventDefault();
    if (!editingId || isSavingEdit) return;
    setIsSavingEdit(true);
    try {
      const ok = await updateEmergencyContact({
        id: editingId,
        name: editName.trim(),
        relation: editRelation.trim(),
        phone: editPhone.trim(),
        email: editEmail.trim(),
        priorityOrder: editPriority,
        preferredChannel: editChannel,
        notifyOnSos: editNotifyOnSos,
        verify: true
      });
      if (ok) {
        setEditingId(null);
      }
    } finally {
      setIsSavingEdit(false);
    }
  };

  const handleDeleteContact = async (id: string) => {
    setDeletingId(id);
    try {
      await deleteEmergencyContact(id);
    } finally {
      setDeletingId(null);
    }
  };

  const dispatchLogs = sosState.dispatchLogs || [];
  const hasFailedDispatches = dispatchLogs.some(l => l.status === "failed");

  return (
    <div className="space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.emergencyContacts.loading || sectionStatus.sos.loading}
        error={sectionStatus.emergencyContacts.error || sectionStatus.sos.error}
        loadingLabel="Loading emergency contacts & SOS status..."
        onRetry={() => {
          void retrySection("emergencyContacts");
          void retrySection("sos");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-black text-foreground">Emergency Contacts & SOS Protocol</h2>
          <p className="text-xs text-muted-foreground mt-0.5">
            Manage prioritized responder channels, review active SOS dispatches, and audit SOS history.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {sosState.active || sosState.status === "failed" ? (
            <>
              {sosState.active && sosState.status !== "acknowledged" && (
                <Button
                  disabled={isSosBusy}
                  onClick={() => void handleToggleSOS("acknowledge")}
                  className="rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs h-9 font-bold"
                >
                  <Check className="w-3.5 h-3.5 mr-1.5" />
                  Acknowledge SOS
                </Button>
              )}
              {hasFailedDispatches && sosState.id && (
                <Button
                  disabled={isSosBusy}
                  variant="outline"
                  onClick={() => void handleToggleSOS("retry")}
                  className="rounded-xl border-amber-200 text-amber-800 hover:bg-amber-50 text-xs h-9 font-semibold"
                >
                  <RefreshCw className="w-3.5 h-3.5 mr-1.5" />
                  Retry Dispatch
                </Button>
              )}
              <Button
                disabled={isSosBusy}
                onClick={() => void handleToggleSOS("resolve")}
                variant="outline"
                className="rounded-xl border-rose-200 text-rose-700 hover:bg-rose-50 text-xs h-9 font-bold"
              >
                <CheckCircle2 className="w-3.5 h-3.5 mr-1.5" />
                {isSosBusy ? "Updating..." : "Mark Resolved"}
              </Button>
            </>
          ) : (
            <Button
              disabled={isSosBusy}
              onClick={() => void handleToggleSOS("trigger")}
              className="rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs h-9"
            >
              {isSosBusy ? "Sending..." : "Trigger SOS Alert"}
            </Button>
          )}
        </div>
      </div>

      {/* Active / Failed SOS Alert Banner */}
      {sosState.active || sosState.status === "failed" ? (
        <div
          className={`border-2 rounded-2xl p-6 shadow-xl space-y-5 animate-in fade-in ${
            sosState.status === "acknowledged"
              ? "bg-amber-50/60 border-amber-400"
              : "bg-rose-50/80 border-rose-500"
          }`}
        >
          <div className="flex items-start gap-4">
            <div className="w-12 h-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0 animate-pulse border border-rose-200">
              <AlertOctagon className="w-7 h-7" />
            </div>
            <div className="flex-1">
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-xs font-black text-rose-600 uppercase tracking-widest">
                  SOS STATUS: {(sosState.status || "DISPATCHED").toUpperCase()}
                </span>
                {sosState.acknowledgedAt && (
                  <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                    Acknowledged by {sosState.acknowledgedByName || guardianName}
                  </span>
                )}
              </div>
              <h3 className="text-xl font-black text-rose-950 mt-0.5">
                Emergency SOS Broadcast from {childName}
              </h3>
              <div className="flex flex-wrap items-center gap-4 text-xs text-rose-800 mt-1">
                <span className="flex items-center gap-1 font-semibold">
                  <Clock className="w-3.5 h-3.5" />
                  Time: {sosState.sentAt || "Just now"}
                </span>
                <span className="flex items-center gap-1 font-semibold">
                  <MapPin className="w-3.5 h-3.5" />
                  Location: {sosState.locationShared ? "Explicitly shared by sender" : "Not shared (privacy default)"}
                </span>
                <span className="text-xs font-semibold">
                  Attempts: {sosState.dispatchAttempts || 1}
                </span>
              </div>
            </div>
          </div>

          {/* Honest Per-Channel Dispatch Checklist */}
          <div className="p-4 bg-white/95 border border-rose-200 rounded-xl space-y-2.5 text-xs text-foreground">
            <div className="font-bold text-foreground">Delivery Channel Log</div>
            {dispatchLogs.length === 0 ? (
              <div className="text-muted-foreground">No dispatch attempts recorded yet.</div>
            ) : (
              dispatchLogs.map(log => (
                <div key={log.id} className="flex items-center justify-between gap-2 font-medium">
                  <span className="flex items-center gap-2 min-w-0">
                    {log.status === "failed" ? (
                      <XCircle className="w-4 h-4 text-rose-600 shrink-0" />
                    ) : (
                      <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                    )}
                    <span className="truncate">
                      {log.recipientName} · {log.channel.toUpperCase()} ({log.isSimulated ? "Simulated Mock" : "In-App DB"})
                    </span>
                  </span>
                  <span
                    className={`font-bold shrink-0 ${
                      log.status === "sent"
                        ? "text-emerald-700"
                        : log.status === "simulated"
                        ? "text-primary"
                        : "text-rose-700"
                    }`}
                  >
                    {log.status === "sent"
                      ? "Delivered (In-App)"
                      : log.status === "simulated"
                      ? "Simulated Dispatch"
                      : `Failed (${log.errorCode || "ERROR"})`}
                  </span>
                </div>
              ))
            )}
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <Button
              onClick={() => toast.info(`Registered phone line: ${guardianAccount.phone || "Not set"}`)}
              className="rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs h-9 px-4 flex items-center gap-1.5"
            >
              <Phone className="w-3.5 h-3.5" />
              {guardianAccount.phone ? `Primary Phone: ${guardianAccount.phone}` : `Contact ${childName}`}
            </Button>
          </div>
        </div>
      ) : (
        <div className="bg-white border border-border rounded-2xl p-4 sm:p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex items-start sm:items-center gap-3 min-w-0">
            <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
              <ShieldCheck className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <div className="text-sm font-bold text-foreground">Emergency Hotline Standby</div>
              <div className="text-xs text-muted-foreground">
                No active distress signals. Child's device is in normal communication mode.
              </div>
            </div>
          </div>
          <span className="text-xs font-bold text-emerald-700 bg-emerald-50 px-3 py-1 rounded-full border border-emerald-200 whitespace-nowrap shrink-0 self-start sm:self-auto">
            Armed & Ready
          </span>
        </div>
      )}

      {/* Configured Emergency Contacts List */}
      <div className="bg-white border border-border rounded-2xl p-5 shadow-2xs space-y-4">
        <div className="flex items-center justify-between">
          <h3 className="font-bold text-sm text-foreground">Designated Emergency Responders</h3>
          <Button
            size="sm"
            onClick={() => {
              setContactPriority(emergencyContacts.length + 1);
              setShowAddForm(prev => !prev);
            }}
            className="rounded-xl text-xs bg-primary hover:bg-primary/90 text-white font-semibold h-8 px-3 gap-1"
          >
            {showAddForm ? <X className="w-3.5 h-3.5" /> : <Plus className="w-3.5 h-3.5" />}
            {showAddForm ? "Close" : "Add Contact"}
          </Button>
        </div>

        {showAddForm && (
          <form onSubmit={handleAddContact} className="p-4 border border-border rounded-xl bg-muted/20 space-y-3">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <Input
                value={contactName}
                onChange={e => setContactName(e.target.value)}
                placeholder="Full Name (e.g. Rohan Dagade)"
                className="h-9 text-xs bg-white"
                required
              />
              <Input
                value={contactRelation}
                onChange={e => setContactRelation(e.target.value)}
                placeholder="Relationship (e.g. Uncle, Neighbor)"
                className="h-9 text-xs bg-white"
                required
              />
              <Input
                value={contactPhone}
                onChange={e => setContactPhone(e.target.value)}
                placeholder="Phone Number (e.g. +91 98765 00000)"
                className="h-9 text-xs bg-white"
                required
              />
              <Input
                type="email"
                value={contactEmail}
                onChange={e => setContactEmail(e.target.value)}
                placeholder="Email (optional)"
                className="h-9 text-xs bg-white"
              />
              <div className="flex items-center gap-2">
                <label className="text-xs font-semibold text-muted-foreground whitespace-nowrap">Priority</label>
                <Input
                  type="number"
                  min={1}
                  max={20}
                  value={contactPriority}
                  onChange={e => setContactPriority(Math.max(1, Number(e.target.value) || 1))}
                  className="h-9 text-xs bg-white w-20"
                />
                <Select
                  value={contactChannel}
                  onValueChange={val => setContactChannel(val as any)}
                >
                  <SelectTrigger className="flex-1 h-9 rounded-md bg-white text-xs">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="sms">SMS (Simulated)</SelectItem>
                    <SelectItem value="email">Email (Simulated)</SelectItem>
                    <SelectItem value="push">Push (Simulated)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <label className="flex items-center gap-2 text-xs font-semibold text-foreground px-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={contactNotifyOnSos}
                  onChange={e => setContactNotifyOnSos(e.target.checked)}
                />
                <span>Send alert when SOS is triggered</span>
              </label>
            </div>
            <div className="flex justify-end gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setShowAddForm(false)}
                className="rounded-xl text-xs h-8"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                size="sm"
                disabled={isSubmittingContact}
                className="rounded-xl text-xs h-8 bg-primary text-white"
              >
                {isSubmittingContact ? "Saving..." : "Save Contact"}
              </Button>
            </div>
          </form>
        )}

        <div className="space-y-3">
          {emergencyContacts.length === 0 ? (
            <div className="p-8 text-center border border-dashed border-border rounded-xl bg-white space-y-2">
              <Phone className="w-8 h-8 text-muted-foreground/40 mx-auto" />
              <h4 className="font-bold text-sm text-foreground">No additional emergency responders added</h4>
              <p className="text-xs text-muted-foreground max-w-sm mx-auto">
                {guardianName} is registered as the default primary responder. Add trusted family members or wellness responders above.
              </p>
            </div>
          ) : (
            emergencyContacts.map(c => (
              <div key={c.id} className="p-3.5 border border-border rounded-xl space-y-3">
                {editingId === c.id ? (
                  <form onSubmit={handleSaveEdit} className="space-y-3">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                      <Input value={editName} onChange={e => setEditName(e.target.value)} className="h-8 text-xs" required />
                      <Input value={editRelation} onChange={e => setEditRelation(e.target.value)} className="h-8 text-xs" required />
                      <Input value={editPhone} onChange={e => setEditPhone(e.target.value)} className="h-8 text-xs" required />
                      <Input type="email" value={editEmail} onChange={e => setEditEmail(e.target.value)} placeholder="Email" className="h-8 text-xs" />
                      <div className="flex items-center gap-2">
                        <label className="text-[11px] font-semibold text-muted-foreground">Priority</label>
                        <Input
                          type="number"
                          min={1}
                          max={20}
                          value={editPriority}
                          onChange={e => setEditPriority(Math.max(1, Number(e.target.value) || 1))}
                          className="h-8 text-xs w-16"
                        />
                        <Select
                          value={editChannel}
                          onValueChange={val => setEditChannel(val as any)}
                        >
                          <SelectTrigger size="sm" className="flex-1 rounded-md bg-white text-xs">
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            <SelectItem value="sms">SMS (Sim)</SelectItem>
                            <SelectItem value="email">Email (Sim)</SelectItem>
                            <SelectItem value="push">Push (Sim)</SelectItem>
                          </SelectContent>
                        </Select>
                      </div>
                      <label className="flex items-center gap-2 text-xs font-semibold text-foreground cursor-pointer">
                        <input
                          type="checkbox"
                          checked={editNotifyOnSos}
                          onChange={e => setEditNotifyOnSos(e.target.checked)}
                        />
                        <span>Notify on SOS</span>
                      </label>
                    </div>
                    <div className="flex justify-end gap-2">
                      <Button type="button" size="sm" variant="outline" onClick={() => setEditingId(null)} className="h-7 text-xs">
                        Cancel
                      </Button>
                      <Button type="submit" size="sm" disabled={isSavingEdit} className="h-7 text-xs bg-primary text-white">
                        {isSavingEdit ? "Saving..." : "Save & Verify"}
                      </Button>
                    </div>
                  </form>
                ) : (
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3 min-w-0">
                      <div className="w-10 h-10 rounded-xl bg-muted/60 text-foreground flex items-center justify-center font-bold text-xs shrink-0">
                        #{c.priorityOrder || 1}
                      </div>
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="font-bold text-sm text-foreground truncate">{c.name}</span>
                          {c.isPrimary && (
                            <span className="text-[10px] font-bold px-2 py-0.2 rounded-full bg-primary/10 text-primary">
                              Primary
                            </span>
                          )}
                          <span
                            className={`text-[10px] font-semibold px-2 py-0.2 rounded-full ${
                              c.notifyOnSos
                                ? "bg-emerald-50 text-emerald-700 border border-emerald-200"
                                : "bg-muted text-muted-foreground"
                            }`}
                          >
                            {c.notifyOnSos ? `SOS: ${c.preferredChannel.toUpperCase()}` : "SOS Alerts Off"}
                          </span>
                        </div>
                        <div className="text-xs text-muted-foreground truncate">
                          {c.relation} · {c.phone}{c.email ? ` · ${c.email}` : ""}
                        </div>
                      </div>
                    </div>

                    <div className="flex items-center gap-2 shrink-0">
                      <span className="text-[11px] font-semibold text-emerald-600 hidden sm:flex items-center gap-1">
                        <CheckCircle2 className="w-3.5 h-3.5" />
                        {c.verificationStatus === "verified" ? "Verified" : "Active"}
                      </span>
                      <Button
                        variant="outline"
                        size="sm"
                        onClick={() => startEditContact(c)}
                        className="rounded-xl text-xs h-8 px-2.5 border-border text-foreground hover:bg-muted"
                        title="Edit Emergency Contact"
                      >
                        <Pencil className="w-3.5 h-3.5" />
                      </Button>
                      <Button
                        variant="outline"
                        size="sm"
                        disabled={deletingId === c.id}
                        onClick={() => void handleDeleteContact(c.id)}
                        className="rounded-xl text-xs h-8 px-2.5 border-rose-200 text-rose-600 hover:bg-rose-50"
                        title="Remove Emergency Contact"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </Button>
                    </div>
                  </div>
                )}
              </div>
            ))
          )}
        </div>
      </div>

      {/* SOS Request History */}
      <div className="bg-white border border-border rounded-2xl p-4 sm:p-5 shadow-2xs space-y-3">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
          <h3 className="font-bold text-sm text-foreground">SOS Request History ({sosHistory.length})</h3>
          <span className="text-[11px] text-muted-foreground">Persistent audit trail for linked children</span>
        </div>
        {sosHistory.length === 0 ? (
          <p className="text-xs text-muted-foreground py-2">No SOS requests have been triggered yet.</p>
        ) : (
          <div className="space-y-2">
            {sosHistory.slice(0, 10).map(item => (
              <div
                key={item.id}
                className="p-3 rounded-xl border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
              >
                <div className="space-y-0.5">
                  <div className="flex flex-wrap items-center gap-2 font-bold text-foreground">
                    <span>{item.childName || "Child"}</span>
                    <span className="text-[10px] uppercase px-2 py-0.5 rounded-full bg-muted text-foreground">
                      {item.status}
                    </span>
                    <span className="text-[11px] font-normal text-muted-foreground">
                      · Triggered: {item.sentAt || item.triggeredAt}
                    </span>
                  </div>
                  <div className="text-[11px] text-muted-foreground">
                    {item.deliverySummary
                      ? `In-App: ${item.deliverySummary.sentCount} · Simulated: ${item.deliverySummary.simulatedCount} · Failed: ${item.deliverySummary.failedCount}`
                      : `Attempts: ${item.dispatchAttempts || 0}`}
                    {item.acknowledgedAt ? ` · Ack: ${item.acknowledgedAt}` : ""}
                    {item.resolvedAt ? ` · Resolved: ${item.resolvedAt}` : ""}
                  </div>
                </div>
                {item.active && item.status !== "acknowledged" && (
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => void acknowledgeSOS(item.id)}
                    className="h-7 px-2.5 text-[11px] rounded-lg border-amber-200 text-amber-800 hover:bg-amber-50 shrink-0"
                  >
                    Acknowledge
                  </Button>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

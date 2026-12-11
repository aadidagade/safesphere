import React, { useState } from "react";
import {
  UserPlus,
  Shield,
  KeyRound,
  GraduationCap,
  Copy,
  CheckCircle2,
  Lock,
  Eye,
  EyeOff,
  Sparkles,
  Info
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { toast } from "sonner";
import { useSocialState, RegisteredChild } from "@/contexts/SocialStateContext";

interface RegisterChildModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export function RegisterChildModal({ isOpen, onClose }: RegisterChildModalProps) {
  const { guardianAccount, registerChildForGuardian } = useSocialState();

  const [fullName, setFullName] = useState("");
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [school, setSchool] = useState("");
  const [grade, setGrade] = useState("");
  const [email, setEmail] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [isLoading, setIsLoading] = useState(false);
  const [createdChild, setCreatedChild] = useState<RegisteredChild | null>(null);
  const [rawPassword, setRawPassword] = useState("");
  const [copied, setCopied] = useState(false);

  const resetForm = () => {
    setFullName("");
    setUsername("");
    setPassword("");
    setSchool("");
    setGrade("");
    setEmail("");
    setShowPassword(false);
    setIsLoading(false);
    setCreatedChild(null);
    setRawPassword("");
    setCopied(false);
  };

  const handleClose = () => {
    resetForm();
    onClose();
  };

  const handleNameChange = (val: string) => {
    setFullName(val);
    // Suggest child username automatically if empty or unmodified
    if (!username || username === fullName.toLowerCase().replace(/[^a-z0-9]/g, "_").slice(0, 15)) {
      const suggested = val.toLowerCase().trim().replace(/[^a-z0-9]/g, "_");
      setUsername(suggested);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!fullName.trim()) {
      toast.error("Please enter your child's full name.");
      return;
    }

    const cleanUsername = username.trim().toLowerCase().replace(/[^a-z0-9_]/g, "");
    if (cleanUsername.length < 3) {
      toast.error("Username must be at least 3 characters (letters, numbers, underscores).");
      return;
    }

    if (!password || password.length < 6) {
      toast.error("Please provide an initial password of at least 6 characters.");
      return;
    }

    setIsLoading(true);

    try {
      const res = await registerChildForGuardian({
        name: fullName.trim(),
        username: cleanUsername,
        password,
        school: school.trim() || "SafeSphere Circle",
        grade: grade.trim() || "Youth Member",
        email: email.trim() || `${cleanUsername}@safesphere.me`
      });

      setIsLoading(false);

      if (res.success && res.child) {
        setCreatedChild(res.child);
        setRawPassword(password);
        toast.success(`Your child's account is created! Username: @${res.child.username}`);
      } else {
        toast.error(res.error || "Failed to register child account.");
      }
    } catch (err: any) {
      setIsLoading(false);
      toast.error(err.message || "Failed to connect to backend database.");
    }
  };

  const handleCopyCredentials = () => {
    if (!createdChild) return;
    const text = `SafeSphere Login Credentials:\nUsername: ${createdChild.username}\nPassword: ${rawPassword}\nCommunity/School: ${createdChild.school}\nFamily Sphere: ${createdChild.familyCode}`;
    navigator.clipboard.writeText(text);
    setCopied(true);
    toast.success("Credentials copied to clipboard!");
    setTimeout(() => setCopied(false), 3000);
  };

  return (
    <Dialog open={isOpen} onOpenChange={open => (!open ? handleClose() : null)}>
      <DialogContent className="sm:max-w-[500px] p-0 max-h-[calc(100dvh-2rem)] flex flex-col overflow-hidden bg-white border border-[#EAEAEA] rounded-3xl shadow-2xl gap-0">
        {/* Header */}
        <div className="bg-gradient-to-br from-indigo-50/80 via-white to-purple-50/30 p-5 sm:p-6 pr-12 border-b border-[#EAEAEA] shrink-0">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center shadow-sm shrink-0">
              <UserPlus className="w-5 h-5" />
            </div>
            <div>
              <DialogTitle className="text-lg font-black text-[#111111] tracking-tight">
                {createdChild ? "Child Account Created" : "Register Child Account"}
              </DialogTitle>
              <DialogDescription className="text-xs text-[#737373] mt-0.5">
                {createdChild
                  ? "Hand these login credentials to your child to sign in"
                  : "Provision a protected child account linked to your Family Sphere"}
              </DialogDescription>
            </div>
          </div>
        </div>

        {/* Body Content */}
        <div className="p-5 sm:p-6 flex-1 min-h-0 overflow-y-auto">
          {createdChild ? (
            /* Success Credentials View */
            <div className="space-y-5">
              <div className="flex items-start gap-3 p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900">
                <CheckCircle2 className="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                <div className="text-xs leading-relaxed">
                  <div className="font-bold text-sm text-emerald-950">
                    Your child's account is created!
                  </div>
                  <div className="text-emerald-800 mt-0.5">
                    Here are the login credentials to access SafeSphere:
                  </div>
                </div>
              </div>

              {/* Credentials Card */}
              <div className="p-4 rounded-2xl bg-[#FAFAFA] border border-[#EAEAEA] space-y-3 font-mono text-xs">
                <div className="flex items-center justify-between pb-2 border-b border-[#EAEAEA] font-sans">
                  <span className="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">
                    Child Login Details
                  </span>
                  <span className="px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-700 text-[10px] font-bold">
                    Role: Child
                  </span>
                </div>

                <div className="grid grid-cols-3 gap-2 py-1">
                  <span className="text-muted-foreground font-sans">Full Name:</span>
                  <span className="col-span-2 font-bold text-[#111111]">{createdChild.name}</span>
                </div>

                <div className="grid grid-cols-3 gap-2 py-1">
                  <span className="text-muted-foreground font-sans">Username:</span>
                  <span className="col-span-2 font-bold text-primary">@{createdChild.username}</span>
                </div>

                <div className="grid grid-cols-3 gap-2 py-1">
                  <span className="text-muted-foreground font-sans">Password:</span>
                  <span className="col-span-2 font-bold text-[#111111] bg-white px-2 py-1 rounded border border-[#EAEAEA] inline-block">
                    {rawPassword}
                  </span>
                </div>

                <div className="grid grid-cols-3 gap-2 py-1">
                  <span className="text-muted-foreground font-sans">Circle & Community:</span>
                  <span className="col-span-2 font-sans text-xs text-[#111111]">
                    {createdChild.school} {createdChild.grade ? `· ${createdChild.grade}` : ""}
                  </span>
                </div>

                <div className="grid grid-cols-3 gap-2 py-1">
                  <span className="text-muted-foreground font-sans">Linked Code:</span>
                  <span className="col-span-2 font-bold text-indigo-700">{createdChild.familyCode}</span>
                </div>
              </div>

              {/* Instructions Callout */}
              <div className="p-3 rounded-xl bg-indigo-50/70 border border-indigo-100 text-[11px] text-indigo-950 flex items-start gap-2">
                <Info className="w-4 h-4 text-primary shrink-0 mt-0.5" />
                <span>
                  Your child should navigate to the <strong>Child Login</strong> screen and sign in using the username <code className="font-bold text-primary">@{createdChild.username}</code> and the password above.
                </span>
              </div>

              {/* Actions */}
              <div className="flex items-center gap-3 pt-2">
                <Button
                  onClick={handleCopyCredentials}
                  className="flex-1 h-11 rounded-xl bg-white border border-[#EAEAEA] text-[#111111] hover:bg-neutral-50 font-bold text-xs flex items-center justify-center gap-2"
                >
                  {copied ? <CheckCircle2 className="w-4 h-4 text-emerald-600" /> : <Copy className="w-4 h-4" />}
                  <span>{copied ? "Copied to Clipboard!" : "Copy Credentials"}</span>
                </Button>

                <Button
                  onClick={handleClose}
                  className="flex-1 h-11 rounded-xl bg-primary text-white hover:bg-primary/95 font-bold text-xs"
                >
                  Done
                </Button>
              </div>
            </div>
          ) : (
            /* Registration Form View */
            <form onSubmit={handleSubmit} className="space-y-4">
              {/* Family Sphere Indicator */}
              <div className="flex items-center justify-between p-3 rounded-2xl bg-indigo-50/80 border border-indigo-100 text-xs">
                <div className="flex items-center gap-2">
                  <Shield className="w-4 h-4 text-primary" />
                  <span className="font-semibold text-primary">Family Sphere:</span>
                </div>
                <div className="font-mono font-bold text-indigo-900 bg-white px-2.5 py-0.5 rounded-lg border border-indigo-200">
                  {guardianAccount.familyCode || "SAFE-8492"}
                </div>
              </div>

              {/* Full Name */}
              <div className="space-y-1.5">
                <Label htmlFor="childFullName" className="text-xs font-bold text-[#111111]">
                  Child's Full Name *
                </Label>
                <Input
                  id="childFullName"
                  type="text"
                  required
                  value={fullName}
                  onChange={e => handleNameChange(e.target.value)}
                  placeholder="Enter child's full name"
                  className="h-10 text-xs rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                />
              </div>

              {/* Child Username & Email */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="space-y-1.5">
                  <Label htmlFor="childUsername" className="text-xs font-bold text-[#111111]">
                    Child Username *
                  </Label>
                  <div className="relative">
                    <span className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground text-xs font-mono">
                      @
                    </span>
                    <Input
                      id="childUsername"
                      type="text"
                      required
                      value={username}
                      onChange={e => setUsername(e.target.value)}
                      placeholder="e.g. maya_s"
                      className="pl-7 h-10 text-xs font-mono rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                    />
                  </div>
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="childEmail" className="text-xs font-bold text-[#111111]">
                    Email (Optional)
                  </Label>
                  <Input
                    id="childEmail"
                    type="email"
                    value={email}
                    onChange={e => setEmail(e.target.value)}
                    placeholder="child@example.com"
                    className="h-10 text-xs rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                  />
                </div>
              </div>

              {/* School/Community and Age/Grade */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="space-y-1.5">
                  <Label htmlFor="childSchool" className="text-xs font-bold text-[#111111]">
                    School or Community (Optional)
                  </Label>
                  <div className="relative">
                    <GraduationCap className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
                    <Input
                      id="childSchool"
                      type="text"
                      value={school}
                      onChange={e => setSchool(e.target.value)}
                      placeholder="e.g. Art Club or School"
                      className="pl-9 h-9 sm:h-10 text-xs rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                    />
                  </div>
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="childGrade" className="text-xs font-bold text-[#111111]">
                    Age or Grade (Optional)
                  </Label>
                  <Input
                    id="childGrade"
                    type="text"
                    value={grade}
                    onChange={e => setGrade(e.target.value)}
                    placeholder="e.g. Age 13 or Grade 8"
                    className="h-10 text-xs rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                  />
                </div>
              </div>

              {/* Password */}
              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <Label htmlFor="childPassword" className="text-xs font-bold text-[#111111]">
                    Initial Password *
                  </Label>
                  <span className="text-[10px] text-muted-foreground">Min 6 characters</span>
                </div>
                <div className="relative">
                  <KeyRound className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    id="childPassword"
                    type={showPassword ? "text" : "password"}
                    required
                    value={password}
                    onChange={e => setPassword(e.target.value)}
                    placeholder="Create student password"
                    className="pl-9 pr-10 h-10 text-xs rounded-xl border-[#EAEAEA] bg-[#FAFAFA] focus:bg-white"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                  >
                    {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                  </button>
                </div>
              </div>

              {/* Privacy Notice */}
              <div className="p-3 rounded-2xl bg-[#FAFAFA] border border-[#EAEAEA] text-[11px] text-muted-foreground leading-relaxed flex items-start gap-2">
                <Lock className="w-3.5 h-3.5 text-primary shrink-0 mt-0.5" />
                <span>
                  <strong>Privacy-First Design:</strong> SafeSphere protects student autonomy. You will receive safety signals, risk escalations, and screen time metrics, while private peer chat contents remain separated from the guardian dashboard.
                </span>
              </div>

              {/* Buttons */}
              <div className="bg-white pt-3 pb-1 border-t border-[#EAEAEA] flex items-center gap-3">
                <Button
                  type="button"
                  variant="outline"
                  onClick={handleClose}
                  className="flex-1 h-11 rounded-xl border-[#EAEAEA] text-xs font-bold"
                >
                  Cancel
                </Button>
                <Button
                  type="submit"
                  disabled={isLoading}
                  className="flex-1 h-11 rounded-xl bg-primary text-white hover:bg-primary/95 text-xs font-bold flex items-center justify-center gap-2 shadow-xs"
                >
                  {isLoading ? (
                    <div className="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin" />
                  ) : (
                    <>
                      <Sparkles className="w-4 h-4" />
                      <span>Create Account</span>
                    </>
                  )}
                </Button>
              </div>
            </form>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}

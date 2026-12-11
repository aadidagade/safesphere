import { useState } from "react";
import { User, Shield, Lock, ArrowRight, AlertCircle } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useSocialState } from "@/contexts/SocialStateContext";
import { toast } from "sonner";

interface LoginFormProps {
  onSwitchToSignUp: () => void;
}

export function LoginForm({ onSwitchToSignUp }: LoginFormProps) {
  const { login, sessionNotice, clearSessionNotice } = useSocialState();
  const [selectedRole, setSelectedRole] = useState<"child" | "guardian">("child");
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [formError, setFormError] = useState<string | null>(null);
  const [isLoading, setIsLoading] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormError(null);
    clearSessionNotice();
    setIsLoading(true);

    try {
      const res = await login(selectedRole, identifier, password);
      setIsLoading(false);
      if (res.success) {
        toast.success(
          selectedRole === "child"
            ? "Welcome back to your SafeSphere workspace!"
            : "Welcome to SafeSphere Guardian Safety Portal!"
        );
      } else {
        const msg = res.error || "Authentication failed. Please check your credentials.";
        setFormError(msg);
        toast.error(msg);
      }
    } catch (err: any) {
      setIsLoading(false);
      const msg = err?.message || "Failed to sign in.";
      setFormError(msg);
      toast.error(msg);
    }
  };

  return (
    <div className="space-y-6">
      {(sessionNotice || formError) && (
        <div className="p-3 rounded-xl border border-rose-200 bg-rose-50/80 text-rose-900 flex items-start gap-2 text-xs font-medium">
          <AlertCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <span>{formError || sessionNotice}</span>
        </div>
      )}

      {/* Role Selector Tabs */}
      <div className="space-y-2">
        <Label className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
          Choose Account Type
        </Label>
        <div className="grid grid-cols-2 gap-2 p-1 bg-muted/60 rounded-xl border border-border">
          <button
            type="button"
            onClick={() => {
              setSelectedRole("child");
              setIdentifier("");
              setFormError(null);
            }}
            className={`flex items-center justify-center gap-1.5 py-2.5 px-2 sm:px-3 rounded-lg text-[11px] sm:text-xs font-bold whitespace-nowrap transition-all ${
              selectedRole === "child"
                ? "bg-white text-primary shadow-xs"
                : "text-muted-foreground hover:text-foreground"
            }`}
          >
            <User className="w-3.5 h-3.5 shrink-0" />
            <span>Child / Youth</span>
          </button>

          <button
            type="button"
            onClick={() => {
              setSelectedRole("guardian");
              setIdentifier("");
              setFormError(null);
            }}
            className={`flex items-center justify-center gap-1.5 py-2.5 px-2 sm:px-3 rounded-lg text-[11px] sm:text-xs font-bold whitespace-nowrap transition-all ${
              selectedRole === "guardian"
                ? "bg-white text-primary shadow-xs"
                : "text-muted-foreground hover:text-foreground"
            }`}
          >
            <Shield className="w-3.5 h-3.5 shrink-0" />
            <span>Parent / Guardian</span>
          </button>
        </div>
      </div>

      {/* Login Form */}
      <form onSubmit={handleSubmit} className="space-y-4">
        <div className="space-y-1.5">
          <Label htmlFor="login-identifier" className="text-xs font-bold text-foreground">
            {selectedRole === "child" ? "Child Username or Email" : "Guardian Username or Email"}
          </Label>
          <Input
            id="login-identifier"
            type="text"
            required
            value={identifier}
            onChange={e => setIdentifier(e.target.value)}
            placeholder={selectedRole === "child" ? "Enter username (e.g. aadi)" : "Enter username or email (e.g. parent1)"}
            className="h-10 text-sm rounded-xl bg-white border-border"
          />
        </div>

        <div className="space-y-1.5">
          <div className="flex items-center justify-between">
            <Label htmlFor="login-password" className="text-xs font-bold text-foreground">
              Password
            </Label>
            <button
              type="button"
              onClick={() =>
                toast.info(
                  selectedRole === "child"
                    ? "Ask your linked parent or guardian to reset your password."
                    : "Contact your SafeSphere family administrator for password recovery."
                )
              }
              className="text-[11px] font-semibold text-primary hover:underline"
            >
              Forgot password?
            </button>
          </div>
          <Input
            id="login-password"
            type="password"
            required
            value={password}
            onChange={e => setPassword(e.target.value)}
            placeholder="Enter your password"
            className="h-10 text-sm rounded-xl bg-white border-border"
          />
        </div>

        <Button
          type="submit"
          disabled={isLoading}
          className="w-full h-11 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-sm shadow-xs flex items-center justify-center gap-2 mt-2"
        >
          {isLoading ? (
            <span>Signing in...</span>
          ) : (
            <>
              <span>Sign In as {selectedRole === "child" ? "Child" : "Guardian"}</span>
              <ArrowRight className="w-4 h-4" />
            </>
          )}
        </Button>
      </form>

      {/* Switch to Sign Up (Guardian only) */}
      <div className="text-center pt-2 space-y-1">
        <p className="text-xs text-muted-foreground">
          Parent or guardian?{" "}
          <button
            type="button"
            onClick={onSwitchToSignUp}
            className="font-bold text-primary hover:underline ml-1"
          >
            Register Guardian Account
          </button>
        </p>
        <p className="text-[11px] text-muted-foreground">
          Children log in with credentials linked to their family sphere.
        </p>
      </div>

      {/* Privacy Footnote */}
      <div className="flex items-center justify-center gap-1.5 text-[11px] text-muted-foreground bg-muted/30 p-2.5 rounded-xl border border-border/80">
        <Lock className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
        <span>SafeSphere protects child identity with verified family linkages.</span>
      </div>
    </div>
  );
}

import { useState } from "react";
import {
  Shield,
  KeyRound,
  Mail,
  Phone,
  ArrowRight,
  Info,
  CheckCircle2,
  Lock,
  Sparkles
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useSocialState } from "@/contexts/SocialStateContext";
import { toast } from "sonner";

interface SignUpFormProps {
  onSwitchToSignIn: () => void;
}

export function SignUpForm({ onSwitchToSignIn }: SignUpFormProps) {
  const { registerGuardian } = useSocialState();

  // Guardian registration fields
  const [guardianName, setGuardianName] = useState("");
  const [guardianEmail, setGuardianEmail] = useState("");
  const [guardianPhone, setGuardianPhone] = useState("");
  const [guardianPassword, setGuardianPassword] = useState("");
  const [formError, setFormError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleSubmitGuardian = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormError(null);

    if (!guardianName.trim() || !guardianEmail.trim() || !guardianPassword.trim()) {
      const msg = "Please complete all required guardian fields.";
      setFormError(msg);
      toast.error(msg);
      return;
    }

    setIsSubmitting(true);
    try {
      const res = await registerGuardian({
        name: guardianName,
        email: guardianEmail,
        phone: guardianPhone || "+91 98765 00000",
        password: guardianPassword
      });
      setIsSubmitting(false);
      if (res.success) {
        toast.success(
          `Guardian account registered! Your Family Code is ${res.familyCode}.`
        );
      } else {
        const msg = res.error || "Failed to register guardian.";
        setFormError(msg);
        toast.error(msg);
      }
    } catch (err: any) {
      setIsSubmitting(false);
      const msg = err?.message || "Registration error occurred.";
      setFormError(msg);
      toast.error(msg);
    }
  };

  return (
    <div className="space-y-5">
      {formError && (
        <div className="p-3 rounded-xl border border-rose-200 bg-rose-50/80 text-rose-900 text-xs font-medium">
          {formError}
        </div>
      )}
      {/* Student Policy Notice */}
      <div className="p-3.5 rounded-2xl bg-indigo-50/70 border border-indigo-100 flex items-start gap-2.5">
        <Shield className="w-4 h-4 text-primary shrink-0 mt-0.5" />
        <div className="text-xs text-indigo-950 leading-relaxed">
          <strong>Guardian Onboarding:</strong> SafeSphere protects minors by requiring all accounts to originate through a verified parent or guardian. Students do not self-register; they receive login access linked to your guardian sphere.
        </div>
      </div>

      {/* GUARDIAN REGISTRATION FORM */}
      <form onSubmit={handleSubmitGuardian} className="space-y-4">
        <div className="space-y-1.5">
          <Label htmlFor="guardian-name" className="text-xs font-bold text-foreground">
            Guardian Full Name
          </Label>
          <Input
            id="guardian-name"
            type="text"
            required
            value={guardianName}
            onChange={e => setGuardianName(e.target.value)}
            placeholder="Enter full name"
            className="h-10 text-sm rounded-xl bg-white border-border"
          />
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div className="space-y-1.5">
            <Label htmlFor="guardian-email" className="text-xs font-bold text-foreground">
              Email Address
            </Label>
            <Input
              id="guardian-email"
              type="email"
              required
              value={guardianEmail}
              onChange={e => setGuardianEmail(e.target.value)}
              placeholder="e.g. name@example.com"
              className="h-10 text-sm rounded-xl bg-white border-border"
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="guardian-phone" className="text-xs font-bold text-foreground">
              Mobile Phone (for SOS alerts)
            </Label>
            <Input
              id="guardian-phone"
              type="tel"
              value={guardianPhone}
              onChange={e => setGuardianPhone(e.target.value)}
              placeholder="+91 98765 43210"
              className="h-10 text-sm rounded-xl bg-white border-border"
            />
          </div>
        </div>

        <div className="space-y-1.5">
          <Label htmlFor="guardian-pass" className="text-xs font-bold text-foreground">
            Create Password
          </Label>
          <Input
            id="guardian-pass"
            type="password"
            required
            minLength={8}
            value={guardianPassword}
            onChange={e => setGuardianPassword(e.target.value)}
            placeholder="Minimum 8 characters"
            className="h-10 text-sm rounded-xl bg-white border-border"
          />
        </div>

        {/* Guardian Benefits Checklist */}
        <div className="p-3.5 rounded-2xl bg-muted/40 border border-border/80 space-y-2">
          <div className="text-xs font-bold text-foreground flex items-center gap-1.5">
            <KeyRound className="w-3.5 h-3.5 text-primary" />
            <span>Family Code & Safety Engine</span>
          </div>
          <ul className="text-[11px] text-muted-foreground space-y-1 list-disc pl-4">
            <li>You will receive a unique 6-character <strong>Family Code</strong> to connect your child.</li>
            <li>Real-time emergency SOS and contextual safety alerts sent to your phone.</li>
            <li>Strict access control keeps student peer chats private between classmates.</li>
          </ul>
        </div>

        <Button
          type="submit"
          disabled={isSubmitting}
          className="w-full h-11 rounded-xl bg-primary hover:bg-primary/90 text-white font-bold text-sm shadow-xs flex items-center justify-center gap-2 mt-2"
        >
          {isSubmitting ? (
            <span>Creating Guardian Account...</span>
          ) : (
            <>
              <span>Create Guardian Account & Generate Code</span>
              <ArrowRight className="w-4 h-4" />
            </>
          )}
        </Button>
      </form>

      {/* Switch to Sign In */}
      <div className="text-center pt-2">
        <p className="text-xs text-muted-foreground">
          Already registered or logging in as a student?{" "}
          <button
            type="button"
            onClick={onSwitchToSignIn}
            className="font-bold text-primary hover:underline ml-1"
          >
            Sign In here
          </button>
        </p>
      </div>
    </div>
  );
}

import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { useState } from "react";
import { toast } from "sonner";
import { ExternalLink } from "lucide-react";
import { AuthShell } from "@/components/AuthShell";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useStore } from "@/lib/store";
import { openPolicyExternal } from "@/lib/policies";

export const Route = createFileRoute("/register")({ component: RegisterPage });

function RegisterPage() {
  const register = useStore((s) => s.register);
  const navigate = useNavigate();
  const [f, setF] = useState({
    firstName: "",
    lastName: "",
    nickname: "",
    sex: "male" as "male" | "female",
    dob: "",
    email: "",
    mobile: "",
    address: "",
    password: "",
  });
  const [registerJunior, setRegisterJunior] = useState(false);
  const [junior, setJunior] = useState({
    firstName: "",
    lastName: "",
    dob: "",
    sex: "male" as "male" | "female",
  });
  const [agreedToPrivacy, setAgreedToPrivacy] = useState(false);
  const update = (k: keyof typeof f, v: string) => setF((p) => ({ ...p, [k]: v }));
  const updateJunior = (k: keyof typeof junior, v: string) =>
    setJunior((p) => ({ ...p, [k]: v }));

  const onSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (document.activeElement instanceof HTMLElement) {
      document.activeElement.blur();
    }
    if (registerJunior) {
      if (!junior.firstName.trim() || !junior.lastName.trim() || !junior.dob) {
        toast.error("Please complete all required junior personal information fields.");
        return;
      }
    }
    if (!agreedToPrivacy) {
      toast.error("Please agree to the Club Privacy Policy to continue.");
      return;
    }
    try {
      await register({
        ...f,
        agreedToPrivacy: true,
        privacy_policy_accepted: true,
        ...(registerJunior
          ? {
              registerJunior: true,
              junior: {
                firstName: junior.firstName.trim(),
                lastName: junior.lastName.trim(),
                dob: junior.dob,
                sex: junior.sex,
              },
            }
          : {}),
      });
      toast.success("Registration submitted. Awaiting admin approval.");
      navigate({ to: "/login" });
    } catch (error: any) {
      toast.error(error.message || "Failed to submit registration.");
    }
  };

  return (
    <AuthShell
      title="Create account"
      subtitle="Submit your details — an admin will approve you shortly."
      footer={
        <>
          Already have an account?{" "}
          <Link
            to="/login"
            className="text-[var(--primary)] font-medium hover:underline transition-all"
          >
            Sign in
          </Link>
        </>
      }
    >
      <form onSubmit={onSubmit} className="space-y-4">
        <div className="grid grid-cols-2 gap-3">
          <div className="space-y-1.5">
            <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
              First name
            </Label>
            <Input
              required
              value={f.firstName}
              onChange={(e) => update("firstName", e.target.value)}
              className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
            />
          </div>
          <div className="space-y-1.5">
            <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
              Last name
            </Label>
            <Input
              required
              value={f.lastName}
              onChange={(e) => update("lastName", e.target.value)}
              className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
            />
          </div>
        </div>
        <div className="space-y-1.5">
          <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
            Nickname
          </Label>
          <Input
            value={f.nickname}
            onChange={(e) => update("nickname", e.target.value)}
            className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
            placeholder="Optional"
          />
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div className="space-y-1.5">
            <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
              Sex
            </Label>
            <Select value={f.sex} onValueChange={(v) => update("sex", v as any)}>
              <SelectTrigger className="bg-[#131916] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                <SelectValue />
              </SelectTrigger>
              <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                <SelectItem value="male">Male</SelectItem>
                <SelectItem value="female">Female</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-1.5">
            <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
              Date of birth
            </Label>
            <Input
              required
              type="date"
              value={f.dob}
              onChange={(e) => update("dob", e.target.value)}
              className="bg-[#131916] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] text-[#F1F0EE] rounded-lg"
            />
          </div>
        </div>
        <div className="space-y-1.5">
          <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
            Email
          </Label>
          <Input
            required
            type="email"
            name="email"
            autoComplete="email"
            value={f.email}
            onChange={(e) => update("email", e.target.value)}
            className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
          />
        </div>
        <div className="space-y-1.5">
          <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
            Mobile
          </Label>
          <Input
            required
            value={f.mobile}
            onChange={(e) => update("mobile", e.target.value)}
            className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
          />
        </div>
        <div className="space-y-1.5">
          <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
            Address
          </Label>
          <Textarea
            required
            value={f.address}
            onChange={(e) => update("address", e.target.value)}
            className="bg-[var(--input-bg)] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] text-[var(--input-text)] min-h-[60px] rounded-lg"
          />
        </div>
        <div className="space-y-1.5">
          <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
            Password
          </Label>
          <Input
            required
            type="password"
            name="password"
            autoComplete="new-password"
            value={f.password}
            onChange={(e) => update("password", e.target.value)}
            className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
          />
        </div>

        <div className="space-y-3 pt-1">
          <div className="flex items-start gap-2.5">
            <Checkbox
              id="register-junior"
              checked={registerJunior}
              onCheckedChange={(v) => setRegisterJunior(v === true)}
              className="mt-0.5 border-[rgba(255,255,255,0.25)] data-[state=checked]:bg-[var(--primary)] data-[state=checked]:border-[var(--primary)]"
            />
            <label
              htmlFor="register-junior"
              className="text-sm leading-snug text-[#C4D4CF] cursor-pointer select-none"
            >
              Register a junior (kid) as well?{" "}
              <span className="text-xs text-[#8A8A98]">(Optional, max 1)</span>
            </label>
          </div>

          {registerJunior && (
            <div className="rounded-lg border border-border/80 bg-muted/20 p-4 space-y-3">
              <div className="text-[10px] font-semibold tracking-[0.1em] text-[var(--primary)] uppercase">
                Junior Personal Information
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div className="space-y-1.5">
                  <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                    First name
                  </Label>
                  <Input
                    required={registerJunior}
                    value={junior.firstName}
                    onChange={(e) => updateJunior("firstName", e.target.value)}
                    className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
                  />
                </div>
                <div className="space-y-1.5">
                  <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                    Last name
                  </Label>
                  <Input
                    required={registerJunior}
                    value={junior.lastName}
                    onChange={(e) => updateJunior("lastName", e.target.value)}
                    className="border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] rounded-lg"
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div className="space-y-1.5">
                  <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                    Date of birth
                  </Label>
                  <Input
                    required={registerJunior}
                    type="date"
                    value={junior.dob}
                    onChange={(e) => updateJunior("dob", e.target.value)}
                    className="bg-[#131916] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] focus:ring-1 focus:ring-[#10B981] text-[#F1F0EE] rounded-lg"
                  />
                </div>
                <div className="space-y-1.5">
                  <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                    Sex
                  </Label>
                  <Select value={junior.sex} onValueChange={(v) => updateJunior("sex", v)}>
                    <SelectTrigger className="bg-[#131916] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                      <SelectItem value="male">Male</SelectItem>
                      <SelectItem value="female">Female</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
              </div>
            </div>
          )}
        </div>

        <div className="flex items-start gap-2.5 pt-0.5">
          <Checkbox
            id="agree-privacy"
            checked={agreedToPrivacy}
            onCheckedChange={(v) => setAgreedToPrivacy(v === true)}
            className="mt-0.5 border-[rgba(255,255,255,0.25)] data-[state=checked]:bg-[var(--primary)] data-[state=checked]:border-[var(--primary)]"
            aria-required
          />
          <label
            htmlFor="agree-privacy"
            className="text-sm leading-snug text-[#C4D4CF] cursor-pointer select-none"
          >
            I agree to the Club{" "}
            <button
              type="button"
              onClick={async (e) => {
                e.preventDefault();
                e.stopPropagation();
                await openPolicyExternal("privacy_policy");
              }}
              className="text-[var(--primary)] font-medium hover:underline underline-offset-2 cursor-pointer inline-flex items-center gap-1"
            >
              <span>Privacy Policy</span>
              <ExternalLink className="size-3 inline opacity-70" />
            </button>
            .
          </label>
        </div>

        <Button
          type="submit"
          disabled={!agreedToPrivacy}
          className="w-full btn-premium-solid h-10 font-semibold cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
        >
          Submit registration
        </Button>
      </form>
    </AuthShell>
  );
}

import { useState } from "react";
import { Sparkles, ShieldCheck, Lock, Users, School, ArrowRight, HeartHandshake } from "lucide-react";
import { LoginForm } from "./LoginForm";
import { SignUpForm } from "./SignUpForm";

export function AuthPage() {
  const [activeAuthTab, setActiveAuthTab] = useState<"signin" | "signup">("signin");

  return (
    <div className="min-h-screen bg-[#FAFAFA] text-[#111111] flex flex-col antialiased selection:bg-primary/20">
      {/* Top Navbar */}
      <header className="h-16 border-b border-[#EAEAEA] bg-white/90 backdrop-blur-md sticky top-0 z-30 px-4 sm:px-8 flex items-center justify-between">
        <div className="flex items-center gap-2.5">
          <div className="w-9 h-9 rounded-xl gradient-brand text-white flex items-center justify-center shadow-xs">
            <Sparkles className="w-5 h-5 fill-white/20" />
          </div>
          <span className="font-extrabold text-xl tracking-tight text-[#111111]">
            Safe<span className="text-primary font-black">Sphere</span>
          </span>
          <span className="hidden sm:inline-block ml-2 text-[11px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-primary border border-indigo-100">
            For Every Child
          </span>
        </div>

        {/* Security & Privacy Badge */}
        <div className="flex items-center gap-2">
          <div className="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
            <ShieldCheck className="w-3.5 h-3.5 text-emerald-600" />
            <span className="hidden sm:inline">Privacy-First Access Control</span>
            <span className="sm:hidden">Protected</span>
          </div>
        </div>
      </header>

      {/* Main Hero & Auth Container */}
      <main className="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 py-6 lg:py-10 flex flex-col-reverse lg:flex-row items-center justify-center gap-8 lg:gap-12">
        {/* Left Column: Brand Hero & Value Proposition */}
        <div className="flex-1 w-full max-w-xl space-y-5 text-left">
          <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-indigo-50 border border-indigo-100 text-primary text-xs font-bold">
            <ShieldCheck className="w-4 h-4 text-primary shrink-0" />
            <span>Child Safety By Design · Privacy-First Architecture</span>
          </div>

          <h1 className="text-2xl sm:text-4xl lg:text-[2.75rem] font-extrabold tracking-tight text-foreground leading-[1.15]">
            A vibrant social world for every child,{" "}
            <span className="text-primary">anchored in safety.</span>
          </h1>

          <p className="text-muted-foreground text-sm sm:text-base leading-relaxed">
            SafeSphere is built for every child—whether exploring art, coding, reading, sports, science hobbies, or school projects. Children enjoy full social freedom with verified friends and family circles, while parents stay reassured through linked accounts and contextual wellness safeguards.
          </p>

          {/* Key Value Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            <div className="p-3.5 rounded-2xl bg-white border border-border shadow-2xs space-y-1.5">
              <div className="w-7 h-7 rounded-lg bg-indigo-50 text-primary flex items-center justify-center">
                <Users className="w-4 h-4" />
              </div>
              <div className="text-xs font-bold text-foreground">Verified Friends Circles</div>
              <p className="text-[11px] text-muted-foreground leading-normal">
                Parent-approved, verified circles keep every child's social space safe from strangers.
              </p>
            </div>

            <div className="p-3.5 rounded-2xl bg-white border border-border shadow-2xs space-y-1.5">
              <div className="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center">
                <HeartHandshake className="w-4 h-4" />
              </div>
              <div className="text-xs font-bold text-foreground">Guardian Managed Circles</div>
              <p className="text-[11px] text-muted-foreground leading-normal">
                Guardians create and link family accounts. Children log in securely with guardian-provided credentials.
              </p>
            </div>

            <div className="p-3.5 rounded-2xl bg-white border border-border shadow-2xs space-y-1.5">
              <div className="w-7 h-7 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center">
                <Lock className="w-4 h-4" />
              </div>
              <div className="text-xs font-bold text-foreground">Private Peer Chats</div>
              <p className="text-[11px] text-muted-foreground leading-normal">
                Parents get safety indicators and alerts without invading children's private conversations.
              </p>
            </div>

            <div className="p-3.5 rounded-2xl bg-white border border-border shadow-2xs space-y-1.5">
              <div className="w-7 h-7 rounded-lg bg-purple-50 text-purple-700 flex items-center justify-center">
                <Sparkles className="w-4 h-4" />
              </div>
              <div className="text-xs font-bold text-foreground">True Child Agency</div>
              <p className="text-[11px] text-muted-foreground leading-normal">
                Children freely connect, create, express ideas, or block and report peers with authentic dignity.
              </p>
            </div>
          </div>
        </div>

        {/* Right Column: Auth Card (First on mobile) */}
        <div className="w-full max-w-md shrink-0">
          <div className="bg-white rounded-3xl border border-border shadow-lg p-5 sm:p-7 space-y-5">
            {/* Full-width Tab Switcher */}
            <div className="grid grid-cols-2 p-1 bg-muted/60 rounded-xl border border-border">
              <button
                type="button"
                onClick={() => setActiveAuthTab("signin")}
                className={`py-2 px-3 rounded-lg text-xs font-bold transition-all whitespace-nowrap ${
                  activeAuthTab === "signin"
                    ? "bg-white text-primary shadow-xs"
                    : "text-muted-foreground hover:text-foreground"
                }`}
              >
                Sign In
              </button>
              <button
                type="button"
                onClick={() => setActiveAuthTab("signup")}
                className={`py-2 px-3 rounded-lg text-xs font-bold transition-all whitespace-nowrap ${
                  activeAuthTab === "signup"
                    ? "bg-white text-primary shadow-xs"
                    : "text-muted-foreground hover:text-foreground"
                }`}
              >
                Register Guardian
              </button>
            </div>

            <div className="border-b border-border pb-3.5">
              <h2 className="text-lg font-black text-foreground">
                {activeAuthTab === "signin" ? "Welcome Back" : "Guardian Sign Up"}
              </h2>
              <p className="text-xs text-muted-foreground mt-0.5">
                {activeAuthTab === "signin"
                  ? "Log in to your child or guardian account"
                  : "Register parent/guardian to set up a family circle"}
              </p>
            </div>

            {/* Active Form */}
            {activeAuthTab === "signin" ? (
              <LoginForm onSwitchToSignUp={() => setActiveAuthTab("signup")} />
            ) : (
              <SignUpForm onSwitchToSignIn={() => setActiveAuthTab("signin")} />
            )}
          </div>
        </div>
      </main>

      {/* Global Footer */}
      <footer className="border-t border-[#EAEAEA] bg-white py-6 px-4 text-center text-xs text-muted-foreground">
        <div className="max-w-6xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <span className="font-extrabold text-foreground">SafeSphere</span>
            <span>· Safe Social Network for K-12 Students</span>
          </div>
          <div className="flex items-center gap-4 text-[11px] font-semibold">
            <button onClick={() => {}} className="hover:underline">Safety Charter</button>
            <button onClick={() => {}} className="hover:underline">Parental Consent Policy</button>
            <button onClick={() => {}} className="hover:underline">Student Privacy</button>
          </div>
        </div>
      </footer>
    </div>
  );
}

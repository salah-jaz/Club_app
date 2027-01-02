import { createFileRoute, Outlet, Navigate, useRouterState } from "@tanstack/react-router";
import {
  canModule,
  firstAllowedAdminPath,
  memberHasPlayScheduleAccess,
  moduleForPath,
} from "@/lib/permissions";
import { AppSidebar } from "@/components/AppSidebar";
import { MobileBottomNav } from "@/components/MobileBottomNav";
import { ImpersonationBanner } from "@/components/ImpersonationBanner";
import { applyCustomTheme } from "@/lib/utils";
import { SidebarInset, SidebarProvider, SidebarTrigger } from "@/components/ui/sidebar";
import { useCurrentUser, useStore } from "@/lib/store";
import { Separator } from "@/components/ui/separator";
import { useState, useEffect, useRef } from "react";
import { Sun, Moon } from "lucide-react";
import { motion, AnimatePresence } from "framer-motion";
import { MotionWrapper } from "@/components/MotionWrapper";
import { formatClockTime } from "@/lib/timezones";

export const Route = createFileRoute("/_authenticated")({
  ssr: false,
  component: Layout,
});

function Layout() {
  const userId = useStore((s) => s.currentUserId);
  const user = useCurrentUser();
  const members = useStore((s) => s.members);
  const timezone = useStore((s) => s.timezone);

  const { pathname, isNavigating } = useRouterState({
    select: (r) => ({
      pathname: r.location.pathname,
      isNavigating:
        r.status === "pending" ||
        r.isLoading ||
        r.isTransitioning ||
        (!!r.resolvedLocation && r.location.pathname !== r.resolvedLocation.pathname),
    }),
  });
  const moduleKey = pathname.split("/").filter(Boolean)[0] || "dashboard";

  const [timeStr, setTimeStr] = useState("");
  useEffect(() => {
    const updateTime = () => setTimeStr(formatClockTime(new Date(), timezone));
    updateTime();
    const interval = setInterval(updateTime, 1000);
    return () => clearInterval(interval);
  }, [timezone]);

  const syncCurrentUser = useStore((s) => s.syncCurrentUser);
  const syncData = useStore((s) => s.syncData);
  const appName = useStore((s) => s.appName);
  const isExitingImpersonation = useStore((s) => s.isExitingImpersonation);
  const [loading, setLoading] = useState(true);
  const [isModuleSyncing, setIsModuleSyncing] = useState(false);
  const skipNextModuleSync = useRef(true);

  useEffect(() => {
    if (useStore.getState().isExitingImpersonation) return;
    async function init() {
      if (userId) {
        let u = useStore.getState().currentUser;
        if (!u) {
          u = await syncCurrentUser();
        }
        if (u) {
          await syncData();
        }
      }
      setLoading(false);
    }
    init();
  }, [userId, syncCurrentUser, syncData]);

  // Soft-refresh shared data when switching modules (Members → Schedules, etc.)
  useEffect(() => {
    if (loading || !userId || useStore.getState().isExitingImpersonation) return;
    if (skipNextModuleSync.current) {
      skipNextModuleSync.current = false;
      return;
    }
    let isMounted = true;
    setIsModuleSyncing(true);
    syncData().finally(() => {
      if (isMounted) {
        setIsModuleSyncing(false);
      }
    });
    return () => {
      isMounted = false;
    };
  }, [moduleKey, loading, userId, syncData]);

  // Periodic background sync to keep auto-published schedules & rotations updated automatically
  useEffect(() => {
    if (loading || !userId) return;
    const interval = setInterval(() => {
      syncData();
    }, 30000);
    return () => clearInterval(interval);
  }, [loading, userId, syncData]);

  // Move focus to main on route change (WCAG SPA pattern)
  useEffect(() => {
    if (loading) return;
    const main = document.getElementById("main-content");
    main?.focus({ preventScroll: true });
  }, [pathname, loading]);

  // Theme state
  const [theme, setTheme] = useState<"dark" | "light">("dark");

  const updateActiveThemeClass = (colorTheme: string, isLight: boolean) => {
    document.documentElement.classList.forEach((cls) => {
      if (cls.startsWith("theme-")) {
        document.documentElement.classList.remove(cls);
      }
    });
    if (colorTheme === "custom") {
      document.documentElement.classList.add("theme-custom");
      const hex = localStorage.getItem("clubapp-custom-hex") || "#10B981";
      const secHex = localStorage.getItem("clubapp-custom-sec-hex") || "#2DD4BF";
      applyCustomTheme(hex, secHex, isLight);
    } else {
      const root = document.documentElement;
      root.style.removeProperty("--primary");
      root.style.removeProperty("--ring");
      root.style.removeProperty("--sidebar-primary");
      root.style.removeProperty("--sidebar-ring");
      root.style.removeProperty("--violet");
      root.style.removeProperty("--input-border-focus");
      root.style.removeProperty("--accent-foreground");
      root.style.removeProperty("--success-text");
      root.style.removeProperty("--success-color");
      root.style.removeProperty("--border-accent");
      root.style.removeProperty("--violet-dim");
      root.style.removeProperty("--bg-glass");
      root.style.removeProperty("--gold");
      root.style.removeProperty("--gold-dim");
      root.style.removeProperty("--success-bg");
      root.style.removeProperty("--success-border");

      document.documentElement.classList.add(`theme-${colorTheme}`);
    }
  };

  useEffect(() => {
    const isLight = document.documentElement.classList.contains("light");
    setTheme(isLight ? "light" : "dark");
    const colorTheme = localStorage.getItem("clubapp-color-theme") || "sapphire";
    updateActiveThemeClass(colorTheme, isLight);
  }, []);

  useEffect(() => {
    const handleThemeChange = () => {
      const isLight = document.documentElement.classList.contains("light");
      setTheme(isLight ? "light" : "dark");
      const colorTheme = localStorage.getItem("clubapp-color-theme") || "sapphire";
      updateActiveThemeClass(colorTheme, isLight);
    };
    window.addEventListener("clubapp-theme-changed", handleThemeChange);
    return () => window.removeEventListener("clubapp-theme-changed", handleThemeChange);
  }, []);

  const toggleTheme = () => {
    const nextLight = theme === "dark";
    if (nextLight) {
      document.documentElement.classList.add("light");
      localStorage.setItem("clubapp-theme", "light");
      document.documentElement.style.colorScheme = "light";
      setTheme("light");
    } else {
      document.documentElement.classList.remove("light");
      localStorage.setItem("clubapp-theme", "dark");
      document.documentElement.style.colorScheme = "dark";
      setTheme("dark");
    }
    const colorTheme = localStorage.getItem("clubapp-color-theme") || "sapphire";
    updateActiveThemeClass(colorTheme, nextLight);
  };

  if (!userId) return <Navigate to="/login" />;
  if (loading) {
    return (
      <div className="min-h-dvh min-h-screen bg-[#090D0A] flex flex-col items-center justify-center gap-6">
        {/* Pulse ring */}
        <div className="relative flex items-center justify-center">
          <div
            className="pulse-ring absolute rounded-full border-2 border-[#10B981]/30"
            style={{ width: 72, height: 72 }}
          />
          <div
            className="pulse-ring absolute rounded-full border border-[#10B981]/15"
            style={{ width: 96, height: 96, animationDelay: "0.5s" }}
          />
          {/* Spinner */}
          <div className="animate-spin size-8 rounded-full border-2 border-[#10B981] border-t-transparent" />
        </div>
        <div className="flex flex-col items-center gap-1">
          <div className="text-[#E8F0EE] font-medium text-sm">{appName}</div>
          <div className="text-[#8A8A98] font-light text-xs tracking-widest uppercase">
            Syncing club records...
          </div>
        </div>
      </div>
    );
  }
  if (!user) return <Navigate to="/login" />;

  if (user.role === "admin") {
    const adminModule = moduleForPath(pathname);
    if (adminModule && !canModule(adminModule)) {
      return <Navigate to={firstAllowedAdminPath()} />;
    }
  }

  const leagueGroups = useStore.getState().leagueGroups;
  if (user.role === "member" && pathname.startsWith("/fixtures")) {
    if (!leagueGroups || leagueGroups.length === 0) {
      return <Navigate to="/dashboard" />;
    }
  }
  if (
    user.role === "member" &&
    (pathname.startsWith("/events") || pathname.startsWith("/invitations")) &&
    !memberHasPlayScheduleAccess(user, members)
  ) {
    return <Navigate to="/dashboard" />;
  }

  // Breadcrumb screen name resolution
  const pathPart = pathname.split("/").filter(Boolean)[0] || "dashboard";
  const routeNames: Record<string, string> = {
    events: "Play Schedules",
    invitations: "Play Schedules",
    schedules: "Play Schedules",
    training: "Training",
    "league-groups": "Groups",
    fixtures: "Fixtures",
    "admin-management": "Club Admin",
    "email-templates": "Email Templates",
    reports: "Overall Report",
    backups: "Database Backups",
  };
  const screenName = routeNames[pathPart] || pathPart.charAt(0).toUpperCase() + pathPart.slice(1);

  const isPageLoading = isNavigating || isModuleSyncing;

  return (
    <>
      {isExitingImpersonation && (
        <div
          className="fixed inset-0 z-[100] bg-background flex flex-col items-center justify-center gap-6"
          role="status"
          aria-live="polite"
        >
          <div className="relative flex items-center justify-center">
            <div
              className="pulse-ring absolute rounded-full border-2 border-primary/30"
              style={{ width: 72, height: 72 }}
            />
            <div
              className="pulse-ring absolute rounded-full border border-primary/15"
              style={{ width: 96, height: 96, animationDelay: "0.5s" }}
            />
            <div className="animate-spin size-8 rounded-full border-2 border-primary border-t-transparent" />
          </div>
          <div className="flex flex-col items-center gap-1">
            <div className="text-foreground font-medium text-sm">{appName}</div>
            <div className="text-muted-foreground font-light text-xs tracking-widest uppercase">
              Returning to Admin account...
            </div>
          </div>
        </div>
      )}
      <SidebarProvider>
      <div className="min-h-dvh min-h-screen flex w-full bg-background text-foreground">
        <AppSidebar />
        <SidebarInset className="bg-background relative overflow-hidden flex-1">
          {/* Route-level top progress bar — slim 2px bar at absolute top */}
          <AnimatePresence>
            {(loading || isPageLoading) && (
              <div className="absolute top-0 left-0 right-0 h-[2px] overflow-hidden z-50">
                <div className="progress-bar-indeterminate" />
              </div>
            )}
          </AnimatePresence>

          <div className="sticky top-0 z-20 flex flex-col w-full">
            <ImpersonationBanner />
            <header className="h-14 sm:h-12 flex items-center justify-between px-3 sm:px-6 border-b border-border bg-background gap-2">
              <div className="flex items-center gap-2 sm:gap-3 min-w-0">
                <SidebarTrigger className="hidden md:flex text-muted-foreground hover:text-foreground cursor-pointer transition-colors shrink-0 size-9 sm:size-7" />
                <Separator orientation="vertical" className="h-4 bg-border hidden sm:block" />
                <div className="breadcrumbs text-[13px] font-normal text-muted-foreground/60 flex items-center gap-2 min-w-0 truncate">
                  <span className="hidden sm:inline">{appName}</span>
                  <span className="breadcrumbs-separator opacity-40 hidden sm:inline">/</span>
                  <span className="breadcrumbs-current text-muted-foreground truncate">
                    {screenName}
                  </span>
                </div>
              </div>

              <div className="flex items-center gap-3 sm:gap-5 shrink-0">
                {/* Theme Toggle — animated rotation on hover */}
                <motion.button
                  onClick={toggleTheme}
                  whileHover={{ rotate: 20, scale: 1.1 }}
                  whileTap={{ scale: 0.88 }}
                  className="flex items-center justify-center size-9 sm:size-8 rounded-lg bg-card border border-border text-muted-foreground hover:text-foreground hover:bg-accent hover:border-border/80 cursor-pointer transition-colors"
                  title={theme === "dark" ? "Switch to light theme" : "Switch to dark theme"}
                  aria-label={theme === "dark" ? "Switch to light theme" : "Switch to dark theme"}
                >
                  <AnimatePresence mode="wait" initial={false}>
                    <motion.span
                      key={theme}
                      initial={{ opacity: 0, rotate: -30 }}
                      animate={{ opacity: 1, rotate: 0 }}
                      exit={{ opacity: 0, rotate: 30 }}
                      transition={{ duration: 0.15 }}
                    >
                      {theme === "dark" ? <Sun className="size-4" /> : <Moon className="size-4" />}
                    </motion.span>
                  </AnimatePresence>
                </motion.button>

                {/* Live clock — hidden on small screens to reduce chrome crowding */}
                <div
                  className="clock font-mono text-[13px] text-muted-foreground/60 tracking-tight hidden md:block"
                  aria-hidden="true"
                >
                  {timeStr}
                </div>
              </div>
            </header>
          </div>

          <main
            id="main-content"
            tabIndex={-1}
            className="flex-1 w-full min-w-0 px-3 py-4 sm:px-6 sm:py-6 lg:px-8 pb-[calc(6rem+env(safe-area-inset-bottom,0px))] md:pb-6 outline-none"
          >
            {/* Always keep Outlet mounted. Replacing it while the router is
                pending prevents lazy route modules from resolving and leaves
                the page stuck on "Preparing page content". */}
            <MotionWrapper key={pathname}>
              <Outlet />
            </MotionWrapper>
          </main>
        </SidebarInset>

        {/* Fixed Mobile Bottom Navigation for Member Portal & mobile users */}
        <MobileBottomNav />
      </div>
    </SidebarProvider>
    </>
  );
}

import { useStore } from "./store";
import type { Member, User } from "./types";

const CRUD_ACTIONS = ["view", "create", "edit", "delete"] as const;

export const ADMIN_MODULE_BY_PATH: Record<string, string> = {
  dashboard: "dashboard",
  members: "members",
  credits: "credits",
  schedules: "schedules",
  trainings: "trainings",
  "league-groups": "league_groups",
  fixtures: "fixtures",
  transactions: "transactions",
  approvals: "approvals",
  settings: "settings",
  "email-templates": "email_templates",
  reports: "reports",
  "admin-management": "admin_management",
  backups: "backups",
};

const ADMIN_HOME_ORDER = [
  "/dashboard",
  "/members",
  "/credits",
  "/schedules",
  "/league-groups",
  "/fixtures",
  "/trainings",
  "/transactions",
  "/approvals",
  "/email-templates",
  "/reports",
  "/settings",
  "/backups",
  "/admin-management",
] as const;

function currentAdminUser() {
  const user = useStore.getState().currentUser;
  if (!user || user.role !== "admin") return null;
  return user;
}

export function can(permission: string): boolean {
  const user = currentAdminUser();
  if (!user) return false;
  if (user.isSuperAdmin) return true;
  return user.permissions?.includes(permission) ?? false;
}

export function canAny(...permissions: string[]): boolean {
  return permissions.some(can);
}

export function canModule(module: string): boolean {
  const user = currentAdminUser();
  if (!user) return false;
  if (user.isSuperAdmin) return true;
  const perms = user.permissions ?? [];
  if (module === "backups") {
    return (
      CRUD_ACTIONS.some((action) => perms.includes(`settings.${action}`)) ||
      perms.some((p) => p.startsWith("settings.")) ||
      CRUD_ACTIONS.some((action) => perms.includes(`backups.${action}`)) ||
      perms.some((p) => p.startsWith("backups."))
    );
  }
  if (module === "reports") {
    return (
      CRUD_ACTIONS.some((action) => perms.includes(`transactions.${action}`)) ||
      perms.some((p) => p.startsWith("transactions.")) ||
      CRUD_ACTIONS.some((action) => perms.includes(`reports.${action}`)) ||
      perms.some((p) => p.startsWith("reports."))
    );
  }
  return (
    CRUD_ACTIONS.some((action) => perms.includes(`${module}.${action}`)) ||
    perms.some((p) => p.startsWith(`${module}.`))
  );
}

export function useCan(permission: string): boolean {
  const user = useStore((s) => s.currentUser);
  if (!user || user.role !== "admin") return false;
  if (user.isSuperAdmin) return true;
  return user.permissions?.includes(permission) ?? false;
}

export function useCanAny(...permissions: string[]): boolean {
  const user = useStore((s) => s.currentUser);
  if (!user || user.role !== "admin") return false;
  if (user.isSuperAdmin) return true;
  return permissions.some((p) => user.permissions?.includes(p) ?? false);
}

export function useCanModule(module: string): boolean {
  const user = useStore((s) => s.currentUser);
  if (!user || user.role !== "admin") return false;
  if (user.isSuperAdmin) return true;
  const perms = user.permissions ?? [];
  if (module === "backups") {
    return (
      CRUD_ACTIONS.some((action) => perms.includes(`settings.${action}`)) ||
      perms.some((p) => p.startsWith("settings.")) ||
      CRUD_ACTIONS.some((action) => perms.includes(`backups.${action}`)) ||
      perms.some((p) => p.startsWith("backups."))
    );
  }
  if (module === "reports") {
    return (
      CRUD_ACTIONS.some((action) => perms.includes(`transactions.${action}`)) ||
      perms.some((p) => p.startsWith("transactions.")) ||
      CRUD_ACTIONS.some((action) => perms.includes(`reports.${action}`)) ||
      perms.some((p) => p.startsWith("reports."))
    );
  }
  return (
    CRUD_ACTIONS.some((action) => perms.includes(`${module}.${action}`)) ||
    perms.some((p) => p.startsWith(`${module}.`))
  );
}

/**
 * Play Schedules are only visible in member login when Club membership is enabled
 * (on the adult account holder or a play-eligible junior in the family).
 */
export function memberHasPlayScheduleAccess(
  user: Pick<User, "id" | "role"> | null | undefined,
  members: Member[],
): boolean {
  if (!user || user.role !== "member") return false;
  const myAdultIds = new Set(
    members.filter((m) => m.userId === user.id && m.memberType === "adult").map((m) => m.id),
  );
  const familyMembers = members.filter(
    (m) => m.userId === user.id || (m.parentMemberId && myAdultIds.has(m.parentMemberId)),
  );
  return familyMembers.some((m) =>
    m.memberType === "junior" ? Boolean(m.membership && m.playEligible) : Boolean(m.membership),
  );
}

export function useMemberPlayScheduleAccess(): boolean {
  const user = useStore((s) => s.currentUser);
  const members = useStore((s) => s.members);
  return memberHasPlayScheduleAccess(user, members);
}

export function moduleForPath(pathname: string): string | null {
  const seg = pathname.split("/").filter(Boolean)[0] ?? "";
  return ADMIN_MODULE_BY_PATH[seg] ?? null;
}

export function firstAllowedAdminPath(): string {
  for (const path of ADMIN_HOME_ORDER) {
    const mod = moduleForPath(path);
    if (mod && canModule(mod)) return path;
  }
  return "/profile";
}

export function permissionActionLabel(action: string): string {
  if (action === "create") return "Add";
  return action
    .replace(/league[_\s]groups/gi, "groups")
    .replace(/league/gi, "group")
    .replace(/_/g, " ");
}

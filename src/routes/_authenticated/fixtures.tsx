import { useCan } from "@/lib/permissions";
import { createFileRoute, Link, Outlet, useMatches } from "@tanstack/react-router";
import { useCurrentUser, useStore } from "@/lib/store";
import { Navigate } from "@tanstack/react-router";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { PageHeader } from "@/components/PageHeader";
import { StatusBadge } from "@/components/StatusBadge";
import { SearchFilterBar, useSearchFilters } from "@/components/SearchFilterBar";
import { fmtDateTime, formatToDateTimeLocal } from "@/lib/format";
import {
  Plus,
  Swords,
  Calendar,
  CalendarPlus,
  Eye,
  Pencil,
  Trash2,
  LayoutGrid,
  List,
  Shield,
  Clock,
  CheckCircle2,
  Timer,
  Trophy,
  XCircle,
  MapPin,
  Loader2,
  Send,
} from "lucide-react";
import { api } from "@/lib/api";
import { Badge } from "@/components/ui/badge";
import { Checkbox } from "@/components/ui/checkbox";
import { toast } from "sonner";
import { useMemo, useState } from "react";
import { useResponsiveViewMode } from "@/hooks/use-responsive-view-mode";
import type { Fixture } from "@/lib/types";
import { cn } from "@/lib/utils";
import { motion } from "framer-motion";
import { EmptyIllustration } from "@/components/EmptyIllustration";
import { staggerContainer, staggerItem } from "@/components/MotionWrapper";
import { AnimatedCounter } from "@/components/AnimatedCounter";

function normalizeStatus(s?: string): string {
  if (!s) return "Created";
  if (s === "Opened" || s.toLowerCase() === "opened") return "Created";
  if (s === "In Progress" || s.toLowerCase() === "in progress" || s.toLowerCase() === "in_progress") return "Scheduled";
  if (s === "Closed" || s.toLowerCase() === "closed") return "Completed";
  return s;
}

type ProposalState = "accepted" | "pending" | "not-sent";

function getProposalState(fixture: Fixture): ProposalState {
  if (fixture.proposalLocked || fixture.proposal_locked) return "accepted";
  if (fixture.proposalSent || fixture.proposal_sent) return "pending";
  return "not-sent";
}
import {
  ReportDialog,
  ReportTriggerButton,
  runReportExport,
  useReportDialog,
} from "@/components/ReportDialog";
import {
  FIXTURE_REPORT_STATUS,
  exportFixturesReport,
  filterFixturesForReport,
} from "@/lib/module-reports";
import { ConfirmDeleteDialog, type ConfirmDeleteRequest } from "@/components/ConfirmDeleteDialog";

export const Route = createFileRoute("/_authenticated/fixtures")({ component: FixturesLayout });

function FixturesLayout() {
  const user = useCurrentUser()!;
  const activeRole = useStore((s) => s.activeRole) || user?.role;
  const leagueGroups = useStore((s) => s.leagueGroups);
  const matches = useMatches();
  const isIndex = matches[matches.length - 1].routeId === Route.id;

  // Member access rule: Hide & deny if member has 0 groups
  const isMember = activeRole === "member";
  if (isMember && leagueGroups.length === 0) {
    return <Navigate to="/dashboard" />;
  }

  return (
    <div className="admin-module-fit min-w-0 w-full max-w-full">
      {isIndex ? <FixturesList /> : <Outlet />}
    </div>
  );
}

function startOfDay(d: Date) {
  return new Date(d.getFullYear(), d.getMonth(), d.getDate());
}

function endOfDay(d: Date) {
  return new Date(d.getFullYear(), d.getMonth(), d.getDate(), 23, 59, 59, 999);
}

function startOfWeek(d: Date) {
  const day = d.getDay();
  const diff = day === 0 ? -6 : 1 - day;
  const start = new Date(d);
  start.setDate(d.getDate() + diff);
  return startOfDay(start);
}

function endOfWeek(d: Date) {
  const start = startOfWeek(d);
  const end = new Date(start);
  end.setDate(start.getDate() + 6);
  return endOfDay(end);
}

function matchesDateFilter(dateStr: string, filter: string) {
  if (filter === "all") return true;
  if (!dateStr) return false;
  const localStr = formatToDateTimeLocal(dateStr);
  if (!localStr) return false;
  const date = new Date(localStr);
  const nowLocalStr = formatToDateTimeLocal(new Date().toISOString());
  const now = new Date(nowLocalStr);
  const todayStart = startOfDay(now);
  const todayEnd = endOfDay(now);

  if (filter === "upcoming") return date >= todayStart;
  if (filter === "past") return date < todayStart;
  if (filter === "today") return date >= todayStart && date <= todayEnd;
  if (filter === "this-week") {
    return date >= startOfWeek(now) && date <= endOfWeek(now);
  }
  if (filter === "this-month") {
    return date.getMonth() === now.getMonth() && date.getFullYear() === now.getFullYear();
  }
  return true;
}

const STAT_ACCENTS = [
  { border: "var(--primary)", iconBg: "var(--violet-dim)", iconColor: "var(--primary)" },
  { border: "#10B981", iconBg: "rgba(16,185,129,0.12)", iconColor: "#10B981" },
  { border: "#F59E0B", iconBg: "rgba(245,158,11,0.12)", iconColor: "#F59E0B" },
  { border: "#6B7280", iconBg: "rgba(107,114,128,0.12)", iconColor: "#9CA3AF" },
];

function FixtureStatCard({
  label,
  value,
  hint,
  icon: Icon,
  index,
}: {
  label: string;
  value: number;
  hint?: string;
  icon: any;
  index: number;
}) {
  const accent = STAT_ACCENTS[index % STAT_ACCENTS.length];
  return (
    <motion.div variants={staggerItem} className="h-full">
      <Card
        className="signature-card-top h-full bg-[#131916] border-[rgba(255,255,255,0.06)]"
        style={{ borderTopColor: accent.border, borderTopWidth: 1, borderImage: "none" }}
      >
        <CardContent className="p-4 sm:p-5">
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <p className="text-[11px] font-semibold tracking-wider text-[#8FA89F] uppercase">
                {label}
              </p>
              <p className="type-stat-value mt-1.5 text-2xl sm:text-3xl text-[#F1F0EE] font-bold">
                <AnimatedCounter value={value} />
              </p>
              {hint && <p className="text-[11px] text-[#6B7F78] mt-1">{hint}</p>}
            </div>
            <div
              className="size-9 sm:size-10 rounded-lg grid place-items-center shrink-0"
              style={{ background: accent.iconBg }}
            >
              <Icon className="size-4 sm:size-5" style={{ color: accent.iconColor }} />
            </div>
          </div>
        </CardContent>
      </Card>
    </motion.div>
  );
}

function FixturesList() {
  const s = useStore();
  const user = useCurrentUser()!;
  const activeRole = useStore((st) => st.activeRole) || user?.role;
  const isAdmin = activeRole === "admin";
  // Temporarily hide bulk select + delete UI for production (set true for testing)
  const SHOW_FIXTURE_BULK_DELETE_UI = false;
  const hasDeleteFixturePerm = useCan("fixtures.delete");
  const canDeleteFixture = SHOW_FIXTURE_BULK_DELETE_UI && isAdmin && hasDeleteFixturePerm;
  const hasScheduleCreatePerm = useCan("schedules.create");
  const canCreatePlaySchedule = isAdmin && hasScheduleCreatePerm;

  const { viewMode, setViewMode, isMobile } = useResponsiveViewMode(
    "clubapp-view-mode-fixtures",
    "list",
  );
  const [deleteRequest, setDeleteRequest] = useState<ConfirmDeleteRequest | null>(null);
  const [selectedIds, setSelectedIds] = useState<string[]>([]);
  const [creatingScheduleId, setCreatingScheduleId] = useState<string | null>(null);
  const report = useReportDialog();

  const memberGroupIds = useMemo(
    () => new Set(s.leagueGroups.map((g) => g.id)),
    [s.leagueGroups],
  );

  const memberGroupTypes = useMemo(() => {
    const types = new Set<string>();
    s.leagueGroups.forEach((g) => {
      if (g.groupType) types.add(String(g.groupType).toLowerCase().trim());
    });
    return types;
  }, [s.leagueGroups]);

  // Members see fixtures matching the group types (Adult / Junior / both for families) of their groups
  const accessibleFixtures = useMemo(() => {
    if (isAdmin) return s.fixtures;
    if (memberGroupTypes.size === 0) return [];
    return s.fixtures.filter((f) => {
      const grp = s.leagueGroups.find((g) => g.id === f.leagueGroupId);
      const groupType = String(f.leagueGroupType || grp?.groupType || "")
        .toLowerCase()
        .trim();
      return groupType ? memberGroupTypes.has(groupType) : false;
    });
  }, [isAdmin, s.fixtures, s.leagueGroups, memberGroupTypes]);

  const hasPlaySchedule = (fixture: Fixture) =>
    Boolean(
      fixture.playScheduleId ||
        fixture.play_schedule_id ||
        fixture.hasPlaySchedule ||
        fixture.has_play_schedule,
    );

  const canEditFixture = (fixture: Fixture) => {
    if (isAdmin) return true;
    const gid = fixture.leagueGroupId || (fixture as any).league_group_id;
    return Boolean(gid && memberGroupIds.has(gid));
  };

  const { search, filters, sortBy, setSearch, setFilter, clearFilters, setSortBy } =
    useSearchFilters(
      {
        status: "all",
        proposal: "all",
        group: "all",
        matchType: "all",
        venueType: "all",
        date: "all",
      },
      "date-asc",
    );

  const groupOptions = useMemo(() => {
    const map = new Map<string, string>();
    s.leagueGroups.forEach((g) => {
      if (g.id && g.name) map.set(g.id, g.name);
    });
    accessibleFixtures.forEach((f) => {
      const gid = f.leagueGroupId || (f as any).league_group_id;
      const gname = f.leagueGroupName || (f as any).leagueGroup?.name;
      if (gid && gname && !map.has(gid)) {
        map.set(gid, gname);
      }
    });
    const list = Array.from(map.entries()).map(([value, label]) => ({ value, label }));
    list.sort((a, b) => a.label.localeCompare(b.label));
    return [
      { value: "all", label: "All groups" },
      ...list,
    ];
  }, [s.leagueGroups, accessibleFixtures]);

  const matchTypeOptions = useMemo(
    () => [
      { value: "all", label: "All match types" },
      ...s.matchTypes.map((t) => ({ value: t, label: t })),
    ],
    [s.matchTypes],
  );

  const venueTypeOptions = useMemo(
    () => [
      { value: "all", label: "All venue types" },
      ...s.venueTypes.map((v) => ({ value: v, label: v })),
    ],
    [s.venueTypes],
  );

  const sortOptions = [
    { value: "date-asc", label: "Next scheduled" },
    { value: "date-desc", label: "Latest first" },
    { value: "name-asc", label: "Name A–Z" },
    { value: "name-desc", label: "Name Z–A" },
    { value: "status-asc", label: "Status" },
  ];

  const processed = useMemo(() => {
    let list = accessibleFixtures.filter((f) => {
      const q = search.toLowerCase().trim();
      if (q) {
        const groupName =
          s.leagueGroups.find((g) => g.id === f.leagueGroupId)?.name || f.leagueGroupName || "";
        const haystack = `${f.name} ${f.oppositionClub} ${f.teamName} ${groupName} ${f.matchType} ${f.venueType}`.toLowerCase();
        if (!haystack.includes(q)) return false;
      }

      if (filters.status !== "all" && normalizeStatus(f.status) !== filters.status) return false;
      if (filters.proposal !== "all") {
        const pState = getProposalState(f);
        if (filters.proposal === "sent") {
          if (pState !== "pending" && pState !== "accepted") return false;
        } else if (pState !== filters.proposal) {
          return false;
        }
      }
      if (filters.group !== "all" && f.leagueGroupId !== filters.group) return false;
      if (filters.matchType !== "all" && f.matchType !== filters.matchType) return false;
      if (filters.venueType !== "all" && f.venueType !== filters.venueType) return false;
      if (!matchesDateFilter(f.date, filters.date)) return false;

      return true;
    });

    list = [...list].sort((a, b) => {
      switch (sortBy) {
        case "date-desc": {
          const da = formatToDateTimeLocal(a.date);
          const db = formatToDateTimeLocal(b.date);
          if (!da && !db) return 0;
          if (!da) return 1;
          if (!db) return -1;
          return db.localeCompare(da);
        }
        case "name-asc":
          return a.name.localeCompare(b.name);
        case "name-desc":
          return b.name.localeCompare(a.name);
        case "status-asc":
          return normalizeStatus(a.status).localeCompare(normalizeStatus(b.status));
        case "date-asc":
        default: {
          const da = formatToDateTimeLocal(a.date);
          const db = formatToDateTimeLocal(b.date);
          if (!da && !db) return 0;
          if (!da) return 1;
          if (!db) return -1;
          return da.localeCompare(db);
        }
      }
    });

    return list;
  }, [accessibleFixtures, search, filters, sortBy, s.leagueGroups]);

  // Statistics calculation
  const totalFixtures = accessibleFixtures.length;
  const createdCount = accessibleFixtures.filter((f) => normalizeStatus(f.status) === "Created").length;
  const scheduledCount = accessibleFixtures.filter((f) => normalizeStatus(f.status) === "Scheduled").length;
  const confirmedCount = accessibleFixtures.filter((f) => normalizeStatus(f.status) === "Confirmed").length;
  const completedCount = accessibleFixtures.filter((f) => normalizeStatus(f.status) === "Completed").length;

  const accessibleIdSet = useMemo(
    () => new Set(accessibleFixtures.map((f) => f.id)),
    [accessibleFixtures],
  );
  const validSelectedIds = useMemo(
    () => selectedIds.filter((id) => accessibleIdSet.has(id)),
    [selectedIds, accessibleIdSet],
  );
  const selectedSet = useMemo(() => new Set(validSelectedIds), [validSelectedIds]);
  const allVisibleSelected =
    processed.length > 0 && processed.every((f) => selectedSet.has(f.id));
  const someVisibleSelected = processed.some((f) => selectedSet.has(f.id));

  const toggleSelect = (id: string, checked: boolean) => {
    setSelectedIds((prev) =>
      checked ? (prev.includes(id) ? prev : [...prev, id]) : prev.filter((x) => x !== id),
    );
  };

  const toggleSelectAllVisible = (checked: boolean) => {
    const visibleIds = processed.map((f) => f.id);
    setSelectedIds((prev) => {
      if (checked) {
        return [...new Set([...prev, ...visibleIds])];
      }
      const drop = new Set(visibleIds);
      return prev.filter((id) => !drop.has(id));
    });
  };

  const requestDeleteFixture = (fixture: Fixture) => {
    if (!isAdmin) {
      toast.error("Members are not permitted to delete fixtures.");
      return;
    }
    setDeleteRequest({
      title: "Delete fixture",
      entityName: fixture.name,
      warning: "This fixture record will be permanently deleted.",
      onConfirm: async () => {
        try {
          await s.deleteFixture(fixture.id);
          setSelectedIds((prev) => prev.filter((id) => id !== fixture.id));
          toast.success("Fixture deleted successfully");
        } catch (error: unknown) {
          toast.error(error instanceof Error ? error.message : "Failed to delete fixture.");
          throw error;
        }
      },
    });
  };

  const requestBulkDeleteFixtures = () => {
    if (!canDeleteFixture) {
      toast.error("You are not permitted to delete fixtures.");
      return;
    }
    if (validSelectedIds.length === 0) {
      toast.error("Select at least one fixture to delete.");
      return;
    }
    const countToDelete = validSelectedIds.length;
    setDeleteRequest({
      title: "Delete selected fixtures",
      entityName: `${countToDelete} selected fixture${countToDelete === 1 ? "" : "s"}`,
      warning: "All selected fixture records will be permanently deleted.",
      confirmLabel: `Delete ${countToDelete}`,
      onConfirm: async () => {
        try {
          const deletedCount = await s.bulkDeleteFixtures(validSelectedIds);
          setSelectedIds([]);
          toast.success(
            `Deleted ${deletedCount} fixture${deletedCount === 1 ? "" : "s"} successfully`,
          );
        } catch (error: unknown) {
          toast.error(error instanceof Error ? error.message : "Failed to delete fixtures.");
          throw error;
        }
      },
    });
  };

  const handleCreatePlaySchedule = async (fixture: Fixture) => {
    if (!canCreatePlaySchedule || creatingScheduleId !== null || hasPlaySchedule(fixture)) return;
    setCreatingScheduleId(fixture.id);
    try {
      const res = await api.post<{
        message?: string;
        name?: string;
        id?: string;
        playScheduleId?: string;
      }>(`/fixtures/${fixture.id}/create-play-schedule`);
      const createdId = res?.playScheduleId || res?.id || null;
      if (createdId) {
        useStore.setState((state) => ({
          fixtures: state.fixtures.map((item) =>
            item.id === fixture.id
              ? {
                  ...item,
                  playScheduleId: createdId,
                  play_schedule_id: createdId,
                  hasPlaySchedule: true,
                  has_play_schedule: true,
                }
              : item,
          ),
        }));
      }
      await s.syncData();
      toast.success(
        res?.message || `Play schedule "${res?.name || fixture.name}" created successfully.`,
      );
    } catch (error: unknown) {
      const msg = error instanceof Error ? error.message : "Failed to create play schedule.";
      if (msg.toLowerCase().includes("already been created")) {
        await s.syncData();
      }
      toast.error(msg);
    } finally {
      setCreatingScheduleId(null);
    }
  };

  const reportPreviewCount = useMemo(
    () => filterFixturesForReport(accessibleFixtures, report.values).length,
    [accessibleFixtures, report.values],
  );

  const openFixturesReport = () => {
    report.openWith({
      status: filters.status !== "all" ? filters.status : "all",
      category: filters.group !== "all" ? filters.group : "all",
      type: filters.matchType !== "all" ? filters.matchType : "all",
      memberId: "all",
    });
  };

  const exportFixtures = (format: "csv" | "pdf") =>
    runReportExport({
      count: reportPreviewCount,
      format,
      setExporting: report.setExporting,
      setOpen: report.setOpen,
      exportFn: (fmt) =>
        exportFixturesReport(
          accessibleFixtures,
          s.leagueGroups,
          report.values,
          fmt,
          s.appName,
          matchTypeOptions,
          groupOptions,
        ),
    });

  return (
    <div className="space-y-6">
      <ConfirmDeleteDialog
        request={deleteRequest}
        onOpenChange={(open) => !open && setDeleteRequest(null)}
      />

      <PageHeader
        title="Fixtures"
        description="Organise matches, track opposition clubs, and monitor match statuses."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <Button
              asChild
              variant="outline"
              className="btn-premium-outline h-[38px] px-4 hover:cursor-pointer"
            >
              <Link to="/fixtures/teams">
                <Shield className="size-4" /> Team
              </Link>
            </Button>
            <ReportTriggerButton onClick={openFixturesReport} />
            <Button asChild className="btn-premium-solid h-[38px] px-4 hover:cursor-pointer">
              <Link to="/fixtures/new">
                <Plus className="size-4" /> New fixture
              </Link>
            </Button>
          </div>
        }
      />

      {/* Useful Statistics Cards */}
      <motion.div
        variants={staggerContainer}
        initial="initial"
        animate="animate"
        className="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4"
      >
        <FixtureStatCard
          label="Total Fixtures"
          value={totalFixtures}
          hint="All scheduled matches"
          icon={Swords}
          index={0}
        />
        <FixtureStatCard
          label="Created"
          value={createdCount}
          hint="Open for participation"
          icon={CheckCircle2}
          index={1}
        />
        <FixtureStatCard
          label="Scheduled"
          value={scheduledCount}
          hint="Live or ongoing"
          icon={Timer}
          index={2}
        />
        <FixtureStatCard
          label="Confirmed"
          value={confirmedCount}
          hint="Line-ups confirmed"
          icon={CheckCircle2}
          index={3}
        />
        <FixtureStatCard
          label="Completed"
          value={completedCount}
          hint="Completed or concluded"
          icon={Clock}
          index={4}
        />
      </motion.div>

      {/* Search & Filter Bar */}
      <SearchFilterBar
        searchPlaceholder="Search fixtures by name, opposition, team, or group..."
        searchValue={search}
        onSearchChange={setSearch}
        filters={[
          {
            key: "status",
            label: "Status",
            options: [
              { value: "all", label: "All statuses" },
              { value: "Created", label: "Created" },
              { value: "Accepted", label: "Accepted" },
              { value: "Scheduled", label: "Scheduled" },
              { value: "Confirmed", label: "Confirmed" },
              { value: "Completed", label: "Completed" },
            ],
          },
          {
            key: "proposal",
            label: "Proposal",
            options: [
              { value: "all", label: "All proposals" },
              { value: "sent", label: "Sent (All)" },
              { value: "pending", label: "Awaiting reply" },
              { value: "accepted", label: "Accepted / replied" },
              { value: "not-sent", label: "Not sent" },
            ],
          },
          {
            key: "date",
            label: "When",
            options: [
              { value: "all", label: "Any time" },
              { value: "upcoming", label: "Upcoming" },
              { value: "past", label: "Past" },
              { value: "today", label: "Today" },
              { value: "this-week", label: "This week" },
              { value: "this-month", label: "This month" },
            ],
          },
          {
            key: "group",
            label: "Group",
            options: groupOptions,
          },
          {
            key: "matchType",
            label: "Match Type",
            options: matchTypeOptions,
          },
          {
            key: "venueType",
            label: "Venue Type",
            options: venueTypeOptions,
          },
        ]}
        activeFilters={filters}
        onFilterChange={setFilter}
        onClearAll={clearFilters}
        sortOptions={sortOptions}
        currentSort={sortBy}
        onSortChange={setSortBy}
      />

      <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-[#8FA89F] -mt-2">
        <div className="flex flex-wrap items-center gap-3">
          {canDeleteFixture && processed.length > 0 && (
            <label className="inline-flex items-center gap-2 cursor-pointer select-none text-xs font-medium text-[#EEF2F0]">
              <Checkbox
                checked={
                  allVisibleSelected ? true : someVisibleSelected ? "indeterminate" : false
                }
                onCheckedChange={(checked) => toggleSelectAllVisible(checked === true)}
                aria-label="Select all visible fixtures"
              />
              <span>Select all ({processed.length})</span>
            </label>
          )}
          <div>
            Showing <span className="text-[#EEF2F0] font-semibold">{processed.length}</span>
            {processed.length !== accessibleFixtures.length && (
              <> of {accessibleFixtures.length} fixtures</>
            )}
          </div>
          {canDeleteFixture && validSelectedIds.length > 0 && (
            <div className="inline-flex items-center gap-2">
              <span className="text-xs text-[#FBBF24] font-semibold">
                {validSelectedIds.length} selected
              </span>
              <Button
                variant="ghost"
                size="sm"
                className="h-7 px-2 text-xs text-[#8FA89F] hover:text-white hover:bg-white/5"
                onClick={() => setSelectedIds([])}
              >
                Clear
              </Button>
              <Button
                variant="destructive"
                size="sm"
                className="h-7 px-2.5 text-xs gap-1.5"
                onClick={requestBulkDeleteFixtures}
              >
                <Trash2 className="size-3.5" />
                Delete selected ({validSelectedIds.length})
              </Button>
            </div>
          )}
        </div>
        {!isMobile && (
          <div className="flex items-center gap-1 border border-[rgba(255,255,255,0.06)] rounded-lg p-0.5 bg-[#0C0F0E]">
            <Button
              variant="ghost"
              size="icon"
              className={cn(
                "size-8 rounded-md hover:bg-white/5",
                viewMode === "list" && "bg-white/10 text-white",
              )}
              onClick={() => setViewMode("list")}
              title="List view"
            >
              <List className="size-4" />
            </Button>
            <Button
              variant="ghost"
              size="icon"
              className={cn(
                "size-8 rounded-md hover:bg-white/5",
                viewMode === "grid" && "bg-white/10 text-white",
              )}
              onClick={() => setViewMode("grid")}
              title="Grid view"
            >
              <LayoutGrid className="size-4" />
            </Button>
          </div>
        )}
      </div>

      {processed.length === 0 ? (
        <Card className="bg-[#131916] border-[rgba(255,255,255,0.06)] p-8">
          <EmptyIllustration
            icon="calendar"
            title="No fixtures found"
            description={
              accessibleFixtures.length === 0
                ? "There are currently no fixtures scheduled. Click 'New fixture' to create one."
                : "No fixtures match your current search and filter settings."
            }
            ctaLabel="New fixture"
            ctaTo="/fixtures/new"
          />
        </Card>
      ) : viewMode === "grid" ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {processed.map((fixture) => {
            const group = s.leagueGroups.find((g) => g.id === fixture.leagueGroupId);
            const groupName = group?.name || fixture.leagueGroupName || "Unassigned Group";
            return (
              <Card
                key={fixture.id}
                className={cn(
                  "bg-[#131916] border-[rgba(255,255,255,0.06)] hover:border-[rgba(255,255,255,0.14)] transition-all flex flex-col justify-between",
                  canDeleteFixture && selectedSet.has(fixture.id) && "border-[#EF4444]/50",
                )}
              >
                <CardContent className="p-5 space-y-4">
                  <div className="flex items-start justify-between gap-2">
                    <div className="flex items-start gap-2.5 min-w-0">
                      {canDeleteFixture && (
                        <Checkbox
                          checked={selectedSet.has(fixture.id)}
                          onCheckedChange={(checked) => toggleSelect(fixture.id, checked === true)}
                          aria-label={`Select fixture ${fixture.name}`}
                          className="mt-1 shrink-0"
                        />
                      )}
                      <div className="min-w-0">
                      <h3 className="font-semibold text-[15px] text-[#F1F0EE] truncate">
                        {fixture.name}
                      </h3>
                      <p className="text-[12px] text-[#8FA89F] mt-0.5 flex items-center gap-1.5">
                        <Calendar className="size-3.5 shrink-0 text-[#10B981]" />
                        {fixture.date
                          ? fmtDateTime(fixture.date)
                          : (fixture.proposedDates?.length || fixture.proposed_dates?.length || 0) > 0
                            ? `Pending reply (${fixture.proposedDates?.length || fixture.proposed_dates?.length} proposed)`
                            : "Date pending"}
                      </p>
                      {(() => {
                        const pState = getProposalState(fixture);
                        if (pState === "accepted") {
                          return (
                            <span className="inline-flex items-center gap-1 mt-1.5 text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#10B981]/15 text-[#10B981] border border-[#10B981]/30">
                              <CheckCircle2 className="size-3" /> Proposal Replied
                            </span>
                          );
                        }
                        if (pState === "pending") {
                          return (
                            <span className="inline-flex items-center gap-1 mt-1.5 text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#F59E0B]/15 text-[#F59E0B] border border-[#F59E0B]/30">
                              <Send className="size-3" /> Proposal Sent · Pending
                            </span>
                          );
                        }
                        return (
                          <span className="inline-flex items-center gap-1 mt-1.5 text-[10px] font-medium px-2 py-0.5 rounded-full bg-white/5 text-[#8FA89F] border border-[rgba(255,255,255,0.1)]">
                            Proposal Not Sent
                          </span>
                        );
                      })()}
                      </div>
                    </div>
                    <div className="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                      {fixture.result === "Win" && (
                        <Badge
                          variant="outline"
                          className="bg-[#10B981]/15 text-[#10B981] border-[#10B981]/30 font-semibold text-xs px-2.5 py-0.5 gap-1 capitalize shadow-sm"
                        >
                          <Trophy className="size-3" /> Win
                        </Badge>
                      )}
                      {fixture.result === "Loss" && (
                        <Badge
                          variant="outline"
                          className="bg-[#EF4444]/15 text-[#EF4444] border-[#EF4444]/30 font-semibold text-xs px-2.5 py-0.5 gap-1 capitalize shadow-sm"
                        >
                          <XCircle className="size-3" /> Loss
                        </Badge>
                      )}
                      <StatusBadge status={fixture.status} />
                    </div>
                  </div>

                  <div className="grid grid-cols-2 gap-2 text-[12px] pt-1 border-t border-white/[0.04]">
                    <div>
                      <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                        Group
                      </span>
                      <span className="text-[#F1F0EE] truncate block font-medium">
                        {groupName}
                      </span>
                    </div>
                    <div>
                      <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                        Match & Venue
                      </span>
                      <span className="text-[#F1F0EE] truncate block font-medium">
                        {fixture.matchType} · {fixture.venueType}
                        {fixture.clubLocation && ` (${fixture.clubLocation})`}
                      </span>
                    </div>
                    <div>
                      <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                        Team
                      </span>
                      <span className="text-[#F1F0EE] truncate block font-medium">
                        {fixture.teamName}
                      </span>
                    </div>
                    <div>
                      <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                        Opposition
                      </span>
                      <span className="text-[#F1F0EE] truncate block font-medium">
                        {fixture.oppositionClub}
                      </span>
                    </div>
                  </div>

                  <div className="flex items-center justify-between pt-2 border-t border-white/[0.04]">
                    <span className="text-[11px] px-2 py-0.5 rounded bg-white/5 text-[#8FA89F] font-mono">
                      Grade: {fixture.grade}
                    </span>
                    <div className="flex items-center gap-1">
                      {canCreatePlaySchedule && (
                        <Button
                          variant="ghost"
                          size="icon"
                          className="size-8 text-[#10B981] hover:text-[#10B981] hover:bg-[#10B981]/10 disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent"
                          onClick={() => handleCreatePlaySchedule(fixture)}
                          disabled={creatingScheduleId === fixture.id || hasPlaySchedule(fixture)}
                          title={
                            hasPlaySchedule(fixture)
                              ? "PlaySchedule already created"
                              : "Create PlaySchedule"
                          }
                          aria-label={
                            hasPlaySchedule(fixture)
                              ? "PlaySchedule already created"
                              : "Create PlaySchedule"
                          }
                        >
                          {creatingScheduleId === fixture.id ? (
                            <Loader2 className="size-3.5 animate-spin" />
                          ) : (
                            <CalendarPlus className="size-3.5" />
                          )}
                        </Button>
                      )}
                      <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="h-8 px-2.5 text-[#8FA89F] hover:text-white hover:bg-white/5"
                      >
                        <Link to="/fixtures/$id" params={{ id: fixture.id }}>
                          <Eye className="size-3.5 mr-1" /> View
                        </Link>
                      </Button>
                      {canEditFixture(fixture) && (
                        <Button
                          asChild
                          variant="ghost"
                          size="sm"
                          className="h-8 px-2.5 text-[#8FA89F] hover:text-white hover:bg-white/5"
                        >
                          <Link to="/fixtures/$id/edit" params={{ id: fixture.id }}>
                            <Pencil className="size-3.5 mr-1" /> Edit
                          </Link>
                        </Button>
                      )}
                      {isAdmin && (
                        <Button
                          variant="ghost"
                          size="icon"
                          className="size-8 text-[#EF4444] hover:bg-[#EF4444]/10"
                          onClick={() => requestDeleteFixture(fixture)}
                          title="Delete fixture"
                        >
                          <Trash2 className="size-3.5" />
                        </Button>
                      )}
                    </div>
                  </div>
                </CardContent>
              </Card>
            );
          })}
        </div>
      ) : (
        <Card className="bg-[#131916] border-[rgba(255,255,255,0.06)] overflow-hidden">
          {/* Desktop aligned table */}
          <div className="hidden lg:block overflow-x-auto">
            <table className="w-full border-collapse">
              <thead>
                <tr className="border-b border-[rgba(255,255,255,0.06)] bg-white/[0.02] text-left text-[11px] font-semibold uppercase tracking-wider text-[#8FA89F]">
                  <th className="py-3 pl-5 pr-4 font-semibold">Fixture</th>
                  <th className="py-3 px-4 font-semibold whitespace-nowrap">Schedule</th>
                  <th className="py-3 px-4 font-semibold whitespace-nowrap">Group</th>
                  <th className="py-3 px-4 font-semibold whitespace-nowrap">Status</th>
                  <th className="py-3 px-4 font-semibold whitespace-nowrap">Proposal</th>
                  <th className="py-3 pl-4 pr-5 font-semibold text-right whitespace-nowrap">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[rgba(255,255,255,0.06)]">
                {processed.map((fixture) => {
                  const group = s.leagueGroups.find((g) => g.id === fixture.leagueGroupId);
                  const groupName = group?.name || fixture.leagueGroupName || "Unassigned";
                  const pState = getProposalState(fixture);
                  const proposedCount =
                    fixture.proposedDates?.length || fixture.proposed_dates?.length || 0;
                  const matchup = `${fixture.teamName} vs ${fixture.oppositionClub}`;
                  const showMatchupSub =
                    matchup.trim().toLowerCase() !== fixture.name.trim().toLowerCase();

                  return (
                    <tr
                      key={fixture.id}
                      className={cn(
                        "hover:bg-white/[0.02] transition-colors align-middle",
                        canDeleteFixture && selectedSet.has(fixture.id) && "bg-[#EF4444]/[0.05]",
                      )}
                    >
                      <td className="py-3.5 pl-5 pr-4 max-w-[340px]">
                        <div className="flex items-start gap-3 min-w-0">
                          {canDeleteFixture && (
                            <Checkbox
                              checked={selectedSet.has(fixture.id)}
                              onCheckedChange={(checked) =>
                                toggleSelect(fixture.id, checked === true)
                              }
                              aria-label={`Select fixture ${fixture.name}`}
                              className="mt-1 shrink-0"
                            />
                          )}
                          <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                              <Link
                                to="/fixtures/$id"
                                params={{ id: fixture.id }}
                                className="font-semibold text-[14px] text-[#F1F0EE] hover:text-[#10B981] transition-colors truncate"
                              >
                                {fixture.name}
                              </Link>
                              {fixture.grade && (
                                <span className="text-[10px] px-1.5 py-0.5 rounded bg-white/5 border border-[rgba(255,255,255,0.06)] text-[#8FA89F] font-medium shrink-0">
                                  {fixture.grade}
                                </span>
                              )}
                            </div>
                            <div className="flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-[12px] text-[#8FA89F]">
                              {showMatchupSub && <span className="truncate">{matchup}</span>}
                              <span className="truncate">
                                {fixture.matchType} · {fixture.venueType}
                              </span>
                              {fixture.clubLocation && (
                                <span className="inline-flex items-center gap-1 truncate max-w-[260px]">
                                  <MapPin className="size-3 shrink-0 text-[#34D399]" />
                                  <span className="truncate">{fixture.clubLocation}</span>
                                </span>
                              )}
                            </div>
                          </div>
                        </div>
                      </td>

                      <td className="py-3.5 px-4 text-[12.5px] whitespace-nowrap">
                        {fixture.date ? (
                          <span className="inline-flex items-center gap-1.5 text-[#EEF2F0] font-medium">
                            <Calendar className="size-3.5 shrink-0 text-[#10B981]" />
                            <span>{fmtDateTime(fixture.date)}</span>
                          </span>
                        ) : proposedCount > 0 ? (
                          <span className="inline-flex items-center gap-1.5 text-[#F59E0B] font-medium">
                            <Clock className="size-3.5 shrink-0" />
                            <span>{proposedCount} dates proposed</span>
                          </span>
                        ) : (
                          <span className="text-[#8FA89F]">Date pending</span>
                        )}
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap">
                        <span className="inline-flex items-center rounded-md bg-white/5 border border-[rgba(255,255,255,0.08)] px-2 py-0.5 text-[11px] font-medium text-[#EEF2F0]">
                          {groupName}
                        </span>
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap">
                        <div className="inline-flex items-center gap-1.5">
                          <StatusBadge status={fixture.status} />
                          {fixture.result === "Win" && (
                            <Badge
                              variant="outline"
                              className="bg-[#10B981]/15 text-[#10B981] border-[#10B981]/30 font-semibold text-[10px] px-2 py-0.5 gap-1"
                            >
                              <Trophy className="size-2.5" /> Win
                            </Badge>
                          )}
                          {fixture.result === "Loss" && (
                            <Badge
                              variant="outline"
                              className="bg-[#EF4444]/15 text-[#EF4444] border-[#EF4444]/30 font-semibold text-[10px] px-2 py-0.5 gap-1"
                            >
                              <XCircle className="size-2.5" /> Loss
                            </Badge>
                          )}
                        </div>
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap">
                        {pState === "accepted" ? (
                          <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-[#10B981]/15 text-[#10B981] border border-[#10B981]/30">
                            <CheckCircle2 className="size-3 shrink-0" /> Replied
                          </span>
                        ) : pState === "pending" ? (
                          <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-[#F59E0B]/15 text-[#F59E0B] border border-[#F59E0B]/30">
                            <Send className="size-3 shrink-0" /> Pending Reply
                          </span>
                        ) : (
                          <span className="inline-flex items-center gap-1.5 text-[11px] font-medium px-2.5 py-0.5 rounded-full bg-white/5 text-[#8FA89F] border border-[rgba(255,255,255,0.1)]">
                            Not Sent
                          </span>
                        )}
                      </td>

                      <td className="py-3.5 pl-4 pr-5 whitespace-nowrap text-right">
                        <div className="inline-flex items-center justify-end gap-1">
                          {canCreatePlaySchedule && (
                            <Button
                              variant="ghost"
                              size="icon"
                              className="size-8 text-[#10B981] hover:text-[#10B981] hover:bg-[#10B981]/10 disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent"
                              onClick={() => handleCreatePlaySchedule(fixture)}
                              disabled={
                                creatingScheduleId === fixture.id || hasPlaySchedule(fixture)
                              }
                              title={
                                hasPlaySchedule(fixture)
                                  ? "PlaySchedule already created"
                                  : "Create PlaySchedule"
                              }
                              aria-label={
                                hasPlaySchedule(fixture)
                                  ? "PlaySchedule already created"
                                  : "Create PlaySchedule"
                              }
                            >
                              {creatingScheduleId === fixture.id ? (
                                <Loader2 className="size-3.5 animate-spin" />
                              ) : (
                                <CalendarPlus className="size-3.5" />
                              )}
                            </Button>
                          )}
                          <Button
                            asChild
                            variant="ghost"
                            size="icon"
                            className="size-8 text-[#8FA89F] hover:text-white hover:bg-white/5"
                            title="View fixture"
                            aria-label="View fixture"
                          >
                            <Link to="/fixtures/$id" params={{ id: fixture.id }}>
                              <Eye className="size-3.5" />
                            </Link>
                          </Button>
                          {canEditFixture(fixture) && (
                            <Button
                              asChild
                              variant="ghost"
                              size="icon"
                              className="size-8 text-[#8FA89F] hover:text-white hover:bg-white/5"
                              title="Edit fixture"
                              aria-label="Edit fixture"
                            >
                              <Link to="/fixtures/$id/edit" params={{ id: fixture.id }}>
                                <Pencil className="size-3.5" />
                              </Link>
                            </Button>
                          )}
                          {isAdmin && (
                            <Button
                              variant="ghost"
                              size="icon"
                              className="size-8 text-[#EF4444] hover:bg-[#EF4444]/10"
                              onClick={() => requestDeleteFixture(fixture)}
                              title="Delete fixture"
                              aria-label="Delete fixture"
                            >
                              <Trash2 className="size-3.5" />
                            </Button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {/* Mobile / tablet stacked rows */}
          <div className="lg:hidden divide-y divide-[rgba(255,255,255,0.06)]">
            {processed.map((fixture) => {
              const group = s.leagueGroups.find((g) => g.id === fixture.leagueGroupId);
              const groupName = group?.name || fixture.leagueGroupName || "Unassigned";
              const pState = getProposalState(fixture);
              const proposedCount =
                fixture.proposedDates?.length || fixture.proposed_dates?.length || 0;
              const matchup = `${fixture.teamName} vs ${fixture.oppositionClub}`;
              const showMatchupSub =
                matchup.trim().toLowerCase() !== fixture.name.trim().toLowerCase();

              return (
                <div
                  key={fixture.id}
                  className={cn(
                    "p-4 space-y-2.5",
                    canDeleteFixture && selectedSet.has(fixture.id) && "bg-[#EF4444]/[0.05]",
                  )}
                >
                  <div className="flex items-start justify-between gap-2">
                    <div className="flex items-start gap-2.5 min-w-0">
                      {canDeleteFixture && (
                        <Checkbox
                          checked={selectedSet.has(fixture.id)}
                          onCheckedChange={(checked) => toggleSelect(fixture.id, checked === true)}
                          aria-label={`Select fixture ${fixture.name}`}
                          className="mt-1 shrink-0"
                        />
                      )}
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                          <Link
                            to="/fixtures/$id"
                            params={{ id: fixture.id }}
                            className="font-semibold text-[14px] text-[#F1F0EE] hover:text-[#10B981] truncate"
                          >
                            {fixture.name}
                          </Link>
                          {fixture.grade && (
                            <span className="text-[10px] px-1.5 py-0.5 rounded bg-white/5 border border-[rgba(255,255,255,0.06)] text-[#8FA89F] font-medium">
                              {fixture.grade}
                            </span>
                          )}
                        </div>
                        <p className="text-[12px] text-[#8FA89F] mt-0.5">
                          {showMatchupSub ? `${matchup} · ` : ""}
                          {fixture.matchType} · {fixture.venueType}
                        </p>
                      </div>
                    </div>
                    <StatusBadge status={fixture.status} />
                  </div>

                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[12px]">
                    {fixture.date ? (
                      <span className="inline-flex items-center gap-1.5 text-[#EEF2F0] font-medium">
                        <Calendar className="size-3.5 text-[#10B981]" />
                        {fmtDateTime(fixture.date)}
                      </span>
                    ) : proposedCount > 0 ? (
                      <span className="inline-flex items-center gap-1.5 text-[#F59E0B] font-medium">
                        <Clock className="size-3.5" />
                        {proposedCount} dates proposed
                      </span>
                    ) : (
                      <span className="text-[#8FA89F]">Date pending</span>
                    )}
                    <span className="inline-flex items-center rounded-md bg-white/5 border border-[rgba(255,255,255,0.08)] px-2 py-0.5 text-[11px] font-medium text-[#EEF2F0]">
                      {groupName}
                    </span>
                    {pState === "accepted" ? (
                      <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-[#10B981]/15 text-[#10B981] border border-[#10B981]/30">
                        <CheckCircle2 className="size-3" /> Replied
                      </span>
                    ) : pState === "pending" ? (
                      <span className="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-[#F59E0B]/15 text-[#F59E0B] border border-[#F59E0B]/30">
                        <Send className="size-3" /> Pending Reply
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-white/5 text-[#8FA89F] border border-[rgba(255,255,255,0.1)]">
                        Not Sent
                      </span>
                    )}
                  </div>

                  {fixture.clubLocation && (
                    <p className="inline-flex items-center gap-1 text-[12px] text-[#8FA89F]">
                      <MapPin className="size-3 shrink-0 text-[#34D399]" />
                      {fixture.clubLocation}
                    </p>
                  )}

                  <div className="flex items-center justify-end gap-1 pt-1">
                    {canCreatePlaySchedule && (
                      <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 text-[#10B981] hover:text-[#10B981] hover:bg-[#10B981]/10 disabled:opacity-40"
                        onClick={() => handleCreatePlaySchedule(fixture)}
                        disabled={creatingScheduleId === fixture.id || hasPlaySchedule(fixture)}
                        title={
                          hasPlaySchedule(fixture)
                            ? "PlaySchedule already created"
                            : "Create PlaySchedule"
                        }
                      >
                        {creatingScheduleId === fixture.id ? (
                          <Loader2 className="size-3.5 animate-spin" />
                        ) : (
                          <CalendarPlus className="size-3.5" />
                        )}
                      </Button>
                    )}
                    <Button
                      asChild
                      variant="ghost"
                      size="icon"
                      className="size-8 text-[#8FA89F] hover:text-white hover:bg-white/5"
                    >
                      <Link to="/fixtures/$id" params={{ id: fixture.id }}>
                        <Eye className="size-3.5" />
                      </Link>
                    </Button>
                    {canEditFixture(fixture) && (
                      <Button
                        asChild
                        variant="ghost"
                        size="icon"
                        className="size-8 text-[#8FA89F] hover:text-white hover:bg-white/5"
                      >
                        <Link to="/fixtures/$id/edit" params={{ id: fixture.id }}>
                          <Pencil className="size-3.5" />
                        </Link>
                      </Button>
                    )}
                    {isAdmin && (
                      <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 text-[#EF4444] hover:bg-[#EF4444]/10"
                        onClick={() => requestDeleteFixture(fixture)}
                        title="Delete fixture"
                      >
                        <Trash2 className="size-3.5" />
                      </Button>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </Card>
      )}

      {/* Report Export Dialog */}
      <ReportDialog
        open={report.open}
        onOpenChange={report.setOpen}
        values={report.values}
        onValuesChange={report.setValues}
        previewCount={reportPreviewCount}
        exporting={report.exporting}
        onExport={exportFixtures}
        config={{
          title: "Download Fixtures Report",
          description: "Export fixture matches, dates, groups, grades, and statuses.",
          entityLabel: "fixtures",
          showDateRange: true,
          showMember: false,
          statusOptions: FIXTURE_REPORT_STATUS,
          typeOptions: matchTypeOptions,
          typeLabel: "Match Type",
          categoryOptions: groupOptions,
          categoryLabel: "Group",
        }}
      />
    </div>
  );
}

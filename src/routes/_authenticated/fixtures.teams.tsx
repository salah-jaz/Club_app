import { createFileRoute } from "@tanstack/react-router";
import { useCallback, useEffect, useMemo, useState } from "react";
import { toast } from "sonner";
import {
  LayoutGrid,
  List,
  Loader2,
  Pencil,
  Plus,
  RotateCcw,
  Shield,
  Trash2,
  XCircle,
} from "lucide-react";
import { api } from "@/lib/api";
import { useCan } from "@/lib/permissions";
import { useCurrentUser, useStore } from "@/lib/store";
import { useResponsiveViewMode } from "@/hooks/use-responsive-view-mode";
import { cn } from "@/lib/utils";
import { PageHeader } from "@/components/PageHeader";
import { SearchFilterBar } from "@/components/SearchFilterBar";
import {
  AwayTeamCombobox,
  type AwayTeamItem,
} from "@/components/AwayTeamCombobox";
import {
  ConfirmActionDialog,
  type ConfirmActionRequest,
} from "@/components/ConfirmActionDialog";
import {
  ConfirmDeleteDialog,
  type ConfirmDeleteRequest,
} from "@/components/ConfirmDeleteDialog";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";

export const Route = createFileRoute("/_authenticated/fixtures/teams")({
  component: FixtureTeamsPage,
});

interface FixtureTeamConfig {
  id: string;
  year: string;
  grade: string;
  section: string;
  leagueGroupId: string;
  leagueGroupName?: string | null;
  leagueGroupType?: string | null;
  home: string;
  away: string;
  status?: "active" | "closed";
  isClosed?: boolean;
  createdAt?: string | null;
  updatedAt?: string | null;
}

function isTeamClosed(team: FixtureTeamConfig): boolean {
  return team.status === "closed" || Boolean(team.isClosed);
}

const DEFAULT_GRADES = [
  "A",
  "B",
  "C",
  "D",
  "Beginner",
  "Intermediate",
  "Advanced",
];

function buildYearOptions(currentValue?: string): string[] {
  const startYear = Math.min(2026, new Date().getFullYear());
  const years: string[] = [];
  for (let i = 0; i < 15; i++) {
    years.push(`${startYear + i}-${startYear + i + 1}`);
  }
  if (currentValue && !years.includes(currentValue)) {
    years.unshift(currentValue);
  }
  return years;
}

function parseAwayTeams(raw?: string | null): string[] {
  if (!raw) return [];
  return raw
    .split(",")
    .map((item) => item.trim())
    .filter(Boolean);
}

function FixtureTeamsPage() {
  const user = useCurrentUser()!;
  const activeRole = useStore((s) => s.activeRole) || user?.role;
  const isAdmin = activeRole === "admin";
  const canCreatePerm = useCan("fixtures.create");
  const canEditPerm = useCan("fixtures.edit");
  const canDeletePerm = useCan("fixtures.delete");
  const canCreate = !isAdmin || canCreatePerm;
  const canDeleteTeam = isAdmin && canDeletePerm;
  const canDeleteAway = isAdmin && (canCreatePerm || canEditPerm || canDeletePerm);

  const leagueGroups = useStore((s) => s.leagueGroups);
  const grades = useStore((s) => s.grades);
  const adultGrades = useStore((s) => s.adultGrades);
  const juniorGrades = useStore((s) => s.juniorGrades);

  const memberGroupIds = useMemo(
    () => new Set(leagueGroups.map((g) => g.id)),
    [leagueGroups],
  );

  const availableGroups = useMemo(() => {
    if (isAdmin) return leagueGroups;
    return leagueGroups.filter((g) => memberGroupIds.has(g.id));
  }, [isAdmin, leagueGroups, memberGroupIds]);

  const canEditAway = isAdmin ? canCreatePerm || canEditPerm : availableGroups.length > 0;

  const [teams, setTeams] = useState<FixtureTeamConfig[]>([]);
  const [loadingTeams, setLoadingTeams] = useState(true);
  const [searchTerm, setSearchTerm] = useState("");
  const [statusFilter, setStatusFilter] = useState<"active" | "closed" | "all">("active");
  const [sortBy, setSortBy] = useState("newest");
  const { viewMode, setViewMode, isMobile } = useResponsiveViewMode(
    "clubapp-view-mode-fixture-teams",
    "grid",
  );
  const [deleteRequest, setDeleteRequest] = useState<ConfirmDeleteRequest | null>(null);
  const [actionRequest, setActionRequest] = useState<ConfirmActionRequest | null>(null);

  // Add / Edit Config Dialog state
  const [configOpen, setConfigOpen] = useState(false);
  const [editingTeam, setEditingTeam] = useState<FixtureTeamConfig | null>(null);
  const [year, setYear] = useState("2026-2027");
  const [grade, setGrade] = useState("");
  const [section, setSection] = useState("");
  const [leagueGroupId, setLeagueGroupId] = useState("");
  const [home, setHome] = useState("");
  const [away, setAway] = useState("");
  const [awayError, setAwayError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  // Away team searchable options & quick-add dialog state
  const [awayTeams, setAwayTeams] = useState<AwayTeamItem[]>([]);
  const [awayTeamsLoading, setAwayTeamsLoading] = useState(false);
  const [deletingAwayId, setDeletingAwayId] = useState<number | null>(null);
  const [quickAddAwayOpen, setQuickAddAwayOpen] = useState(false);
  const [newAwayName, setNewAwayName] = useState("");
  const [newAwayError, setNewAwayError] = useState<string | null>(null);
  const [savingNewAway, setSavingNewAway] = useState(false);

  // Away team edit dialog state
  const [editingAwayItem, setEditingAwayItem] = useState<AwayTeamItem | null>(null);
  const [editAwayName, setEditAwayName] = useState("");
  const [editAwayError, setEditAwayError] = useState<string | null>(null);
  const [savingEditAway, setSavingEditAway] = useState(false);

  const yearOptions = useMemo(
    () => buildYearOptions(editingTeam?.year || year),
    [editingTeam?.year, year],
  );

  const availableGrades = useMemo(() => {
    let baseList = grades && grades.length > 0 ? grades : [];
    if (baseList.length === 0) {
      if ((adultGrades && adultGrades.length > 0) || (juniorGrades && juniorGrades.length > 0)) {
        baseList = [...(adultGrades || []), ...(juniorGrades || [])];
      } else {
        baseList = DEFAULT_GRADES;
      }
    }
    const currentVal = grade || editingTeam?.grade;
    if (currentVal && !baseList.includes(currentVal)) {
      return [currentVal, ...baseList];
    }
    return baseList;
  }, [grades, adultGrades, juniorGrades, grade, editingTeam?.grade]);

  const loadTeams = useCallback(async () => {
    setLoadingTeams(true);
    try {
      const list = await api.get<FixtureTeamConfig[]>("/fixture-teams");
      setTeams(Array.isArray(list) ? list : []);
    } catch (error: unknown) {
      toast.error(error instanceof Error ? error.message : "Failed to load team configs.");
    } finally {
      setLoadingTeams(false);
    }
  }, []);

  const loadAwayTeams = useCallback(async () => {
    setAwayTeamsLoading(true);
    try {
      const list = await api.get<AwayTeamItem[]>("/fixture-away-teams");
      setAwayTeams(Array.isArray(list) ? list : []);
    } catch {
      // Keep current list if fetch fails
    } finally {
      setAwayTeamsLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadTeams();
    void loadAwayTeams();
  }, [loadTeams, loadAwayTeams]);

  const canEditTeam = useCallback(
    (team: FixtureTeamConfig) => {
      if (isAdmin) return canEditPerm;
      return Boolean(team.leagueGroupId && memberGroupIds.has(team.leagueGroupId));
    },
    [isAdmin, canEditPerm, memberGroupIds],
  );

  const filteredTeams = useMemo(() => {
    let result = [...teams];

    if (statusFilter === "active") {
      result = result.filter((t) => !isTeamClosed(t));
    } else if (statusFilter === "closed") {
      result = result.filter((t) => isTeamClosed(t));
    }

    const term = searchTerm.trim().toLowerCase();
    if (term) {
      result = result.filter((t) => {
        const groupName =
          leagueGroups.find((g) => g.id === t.leagueGroupId)?.name || t.leagueGroupName || "";
        const haystack = `${t.year} ${t.grade} ${t.section} ${groupName} ${t.home} ${t.away}`.toLowerCase();
        return haystack.includes(term);
      });
    }

    return result.sort((a, b) => {
      if (sortBy === "year_desc") return b.year.localeCompare(a.year);
      if (sortBy === "year_asc") return a.year.localeCompare(b.year);
      if (sortBy === "home_asc") return a.home.localeCompare(b.home);
      if (sortBy === "away_asc") return a.away.localeCompare(b.away);
      if (sortBy === "grade_asc") return a.grade.localeCompare(b.grade);
      return (b.createdAt || "").localeCompare(a.createdAt || "");
    });
  }, [teams, statusFilter, searchTerm, sortBy, leagueGroups]);

  const openCreateDialog = () => {
    const defaultYears = buildYearOptions();
    setEditingTeam(null);
    setYear(defaultYears[0] || "2026-2027");
    setGrade(availableGrades[0] || "");
    setSection("");
    setLeagueGroupId(availableGroups[0]?.id || "");
    setHome("");
    setAway("");
    setAwayError(null);
    setConfigOpen(true);
    void loadAwayTeams();
  };

  const openEditDialog = (team: FixtureTeamConfig) => {
    setEditingTeam(team);
    setYear(team.year || "2026-2027");
    setGrade(team.grade || "");
    setSection(team.section || "");
    setLeagueGroupId(team.leagueGroupId || "");
    setHome(team.home || "");
    setAway(team.away || "");
    setAwayError(null);
    setConfigOpen(true);
    void loadAwayTeams();
  };

  const openQuickAddAwayDialog = () => {
    setNewAwayName("");
    setNewAwayError(null);
    setQuickAddAwayOpen(true);
  };

  const submitQuickAddAway = async (e: React.FormEvent) => {
    e.preventDefault();
    e.stopPropagation();

    const trimmed = newAwayName.trim();
    if (!trimmed) {
      setNewAwayError("Away team name is required.");
      return;
    }
    if (trimmed.length > 120) {
      setNewAwayError("Away team name must not exceed 120 characters.");
      return;
    }
    if (awayTeams.some((item) => item.name.toLowerCase() === trimmed.toLowerCase())) {
      setNewAwayError("Away team already exists.");
      return;
    }

    setSavingNewAway(true);
    setNewAwayError(null);
    try {
      const created = await api.post<AwayTeamItem>("/fixture-away-teams", {
        name: trimmed,
      });
      setAwayTeams((prev) =>
        [...prev, created].sort((a, b) =>
          a.name.localeCompare(b.name, undefined, { sensitivity: "base" }),
        ),
      );
      setAway((prev) => {
        const parts = prev
          .split(",")
          .map((s) => s.trim())
          .filter(Boolean);
        if (!parts.some((p) => p.toLowerCase() === created.name.toLowerCase())) {
          parts.push(created.name);
        }
        return parts.join(", ");
      });
      setAwayError(null);
      setQuickAddAwayOpen(false);
      setNewAwayName("");
      toast.success("Away team added");
    } catch (error: unknown) {
      setNewAwayError(error instanceof Error ? error.message : "Failed to add away team.");
    } finally {
      setSavingNewAway(false);
    }
  };

  const openEditAwayDialog = (item: AwayTeamItem) => {
    setEditingAwayItem(item);
    setEditAwayName(item.name);
    setEditAwayError(null);
  };

  const replaceAwayNameInCsv = (raw: string, oldName: string, nextName: string): string => {
    const oldLower = oldName.trim().toLowerCase();
    const parts = raw
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean);
    const updated: string[] = [];
    for (const part of parts) {
      const candidate = part.toLowerCase() === oldLower ? nextName : part;
      if (!updated.some((existing) => existing.toLowerCase() === candidate.toLowerCase())) {
        updated.push(candidate);
      }
    }
    return updated.join(", ");
  };

  const submitEditAway = async (e: React.FormEvent) => {
    e.preventDefault();
    e.stopPropagation();

    if (!editingAwayItem) return;

    const trimmed = editAwayName.trim();
    if (!trimmed) {
      setEditAwayError("Away team name is required.");
      return;
    }
    if (trimmed.length > 120) {
      setEditAwayError("Away team name must not exceed 120 characters.");
      return;
    }
    if (trimmed.includes(",")) {
      setEditAwayError("Away team name must not contain commas.");
      return;
    }
    if (
      awayTeams.some(
        (item) =>
          item.id !== editingAwayItem.id &&
          item.name.toLowerCase() === trimmed.toLowerCase(),
      )
    ) {
      setEditAwayError("Away team already exists.");
      return;
    }

    setSavingEditAway(true);
    setEditAwayError(null);
    const oldName = editingAwayItem.name;
    try {
      const updated = await api.patch<AwayTeamItem>(
        `/fixture-away-teams/${editingAwayItem.id}`,
        { name: trimmed },
      );
      setAwayTeams((prev) =>
        prev
          .map((item) => (item.id === updated.id ? { id: updated.id, name: updated.name } : item))
          .sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: "base" })),
      );
      setAway((prev) => replaceAwayNameInCsv(prev, oldName, updated.name));
      setTeams((prev) =>
        prev.map((team) => ({
          ...team,
          away: replaceAwayNameInCsv(team.away || "", oldName, updated.name),
        })),
      );
      setEditingAwayItem(null);
      setEditAwayName("");
      toast.success("Away team updated");
    } catch (error: unknown) {
      setEditAwayError(error instanceof Error ? error.message : "Failed to update away team.");
    } finally {
      setSavingEditAway(false);
    }
  };

  const handleDeleteAwayTeam = async (item: AwayTeamItem) => {
    setDeletingAwayId(item.id);
    try {
      await api.delete(`/fixture-away-teams/${item.id}`);
      setAwayTeams((prev) => prev.filter((x) => x.id !== item.id));
      setAway((prev) =>
        prev
          .split(",")
          .map((s) => s.trim())
          .filter((s) => s && s.toLowerCase() !== item.name.toLowerCase())
          .join(", "),
      );
      toast.success("Away team deleted");
    } catch (error: unknown) {
      toast.error(error instanceof Error ? error.message : "Failed to delete away team.");
    } finally {
      setDeletingAwayId(null);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!year.trim()) {
      toast.error("Please select a year.");
      return;
    }
    if (!grade.trim()) {
      toast.error("Please select a grade.");
      return;
    }
    if (!section.trim()) {
      toast.error("Please enter a section.");
      return;
    }
    if (!leagueGroupId) {
      toast.error("Please select a group.");
      return;
    }
    if (!home.trim()) {
      toast.error("Please enter the home team name.");
      return;
    }
    if (!away.trim()) {
      setAwayError("Away team is required.");
      toast.error("Please select or enter an away team.");
      return;
    }

    setSubmitting(true);
    try {
      const payload = {
        year: year.trim(),
        grade: grade.trim(),
        section: section.trim(),
        leagueGroupId,
        home: home.trim(),
        away: away.trim(),
      };

      if (editingTeam) {
        const updated = await api.patch<FixtureTeamConfig>(
          `/fixture-teams/${editingTeam.id}`,
          payload,
        );
        setTeams((prev) =>
          prev.map((item) => (item.id === editingTeam.id ? updated : item)),
        );
        toast.success("Team config updated successfully");
      } else {
        const created = await api.post<FixtureTeamConfig>("/fixture-teams", payload);
        setTeams((prev) => [created, ...prev]);
        toast.success("Team config added successfully");
      }

      setConfigOpen(false);
      setEditingTeam(null);
    } catch (error: unknown) {
      toast.error(error instanceof Error ? error.message : "Failed to save team config.");
    } finally {
      setSubmitting(false);
    }
  };

  const requestToggleTeamStatus = (team: FixtureTeamConfig) => {
    const currentlyClosed = isTeamClosed(team);
    const nextStatus = currentlyClosed ? "active" : "closed";
    setActionRequest({
      title: currentlyClosed ? "Reopen team config" : "Close team config",
      description: currentlyClosed ? (
        <p>
          Reopen <strong className="text-[#EEF2F0]">{team.home}</strong> ({team.year}) so it
          appears in active team configs and new fixtures?
        </p>
      ) : (
        <p>
          Close <strong className="text-[#EEF2F0]">{team.home}</strong> ({team.year})? Closed
          teams can be viewed anytime under the <strong className="text-[#EEF2F0]">Closed</strong>{" "}
          filter.
        </p>
      ),
      confirmLabel: currentlyClosed ? "Reopen" : "Close",
      destructive: !currentlyClosed,
      onConfirm: async () => {
        try {
          const updated = await api.patch<FixtureTeamConfig>(`/fixture-teams/${team.id}`, {
            status: nextStatus,
          });
          setTeams((prev) => prev.map((item) => (item.id === team.id ? updated : item)));
          toast.success(currentlyClosed ? "Team config reopened" : "Team config closed");
        } catch (error: unknown) {
          toast.error(
            error instanceof Error
              ? error.message
              : `Failed to ${currentlyClosed ? "reopen" : "close"} team config.`,
          );
          throw error;
        }
      },
    });
  };

  const requestDeleteTeam = (team: FixtureTeamConfig) => {
    if (!canDeleteTeam) {
      toast.error("You are not permitted to delete team configs.");
      return;
    }
    setDeleteRequest({
      title: "Delete team config",
      entityName: `${team.home} vs ${team.away}`,
      warning: "This team configuration will be permanently deleted.",
      onConfirm: async () => {
        try {
          await api.delete(`/fixture-teams/${team.id}`);
          setTeams((prev) => prev.filter((item) => item.id !== team.id));
          toast.success("Team config deleted");
        } catch (error: unknown) {
          toast.error(error instanceof Error ? error.message : "Failed to delete team config.");
          throw error;
        }
      },
    });
  };

  const resolveGroup = (team: FixtureTeamConfig) => {
    const group = leagueGroups.find((g) => g.id === team.leagueGroupId);
    return {
      name: group?.name || team.leagueGroupName || "Unassigned Group",
      type: group?.groupType || team.leagueGroupType || "Adult",
    };
  };

  return (
    <div className="space-y-6">
      <ConfirmDeleteDialog
        request={deleteRequest}
        onOpenChange={(open) => !open && setDeleteRequest(null)}
      />
      <ConfirmActionDialog
        request={actionRequest}
        onOpenChange={(open) => !open && setActionRequest(null)}
      />

      <PageHeader
        title="Teams"
        description="Configure year, grade, section, group, home, and away teams for fixtures."
        backTo="/fixtures"
        actions={
          canCreate && (
            <Button
              onClick={openCreateDialog}
              className="btn-premium-solid h-[38px] px-4 hover:cursor-pointer"
            >
              <Plus className="size-4 mr-1.5" /> Add Config
            </Button>
          )
        }
      />

      <SearchFilterBar
        searchPlaceholder="Search by year, grade, section, group, home, or away..."
        searchValue={searchTerm}
        onSearchChange={setSearchTerm}
        filters={[
          {
            key: "status",
            label: "Status",
            options: [
              { value: "active", label: "Active" },
              { value: "closed", label: "Closed" },
              { value: "all", label: "All" },
            ],
          },
        ]}
        activeFilters={{ status: statusFilter }}
        onFilterChange={(key, value) => {
          if (key === "status") {
            setStatusFilter(value === "closed" ? "closed" : value === "all" ? "all" : "active");
          }
        }}
        onClearAll={() => {
          setSearchTerm("");
          setStatusFilter("active");
        }}
        sortOptions={[
          { value: "newest", label: "Newest First" },
          { value: "year_desc", label: "Year (Latest)" },
          { value: "year_asc", label: "Year (Oldest)" },
          { value: "grade_asc", label: "Grade (A-Z)" },
          { value: "home_asc", label: "Home (A-Z)" },
          { value: "away_asc", label: "Away (A-Z)" },
        ]}
        currentSort={sortBy}
        onSortChange={setSortBy}
        actions={
          <div className="flex items-center gap-0.5 bg-[#0C0F0E] border border-[rgba(255,255,255,0.06)] p-0.5 rounded-lg shrink-0 h-8">
            <button
              type="button"
              onClick={() => setViewMode("grid")}
              className={cn(
                "px-2 h-full rounded-md transition-all cursor-pointer flex items-center",
                viewMode === "grid"
                  ? "bg-[#1A2120] text-[#2FD9A0]"
                  : "text-[#8FA89F] hover:text-[#EEF2F0]",
              )}
              title="Grid view"
            >
              <LayoutGrid className="size-3.5" />
            </button>
            <button
              type="button"
              onClick={() => setViewMode("list")}
              disabled={isMobile}
              className={cn(
                "px-2 h-full rounded-md transition-all flex items-center",
                viewMode === "list"
                  ? "bg-[#1A2120] text-[#2FD9A0]"
                  : "text-[#8FA89F] hover:text-[#EEF2F0]",
                isMobile ? "opacity-40 cursor-not-allowed" : "cursor-pointer",
              )}
              title={isMobile ? "List view available on larger screens" : "List view"}
            >
              <List className="size-3.5" />
            </button>
          </div>
        }
      />

      {loadingTeams ? (
        <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <Card className="border-[rgba(255,255,255,0.06)] bg-[#131916] sm:col-span-2 lg:col-span-3">
            <CardContent className="p-10 flex items-center justify-center gap-2 text-[#8A8A98] text-sm">
              <Loader2 className="size-4 animate-spin text-[#10B981]" />
              <span>Loading team configurations…</span>
            </CardContent>
          </Card>
        </div>
      ) : filteredTeams.length === 0 ? (
        <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <Card className="border-[rgba(255,255,255,0.06)] bg-[#131916] sm:col-span-2 lg:col-span-3">
            <CardContent className="p-10 text-center text-[#8A8A98]">
              <div className="flex flex-col items-center justify-center gap-3">
                <Shield className="size-12 text-[#4A4A5A]" />
                <h3 className="text-[14px] font-normal text-[#8A8A98]">
                  {searchTerm
                    ? "No matching team configs found."
                    : statusFilter === "closed"
                      ? "No closed team configs."
                      : "No team configs created yet."}
                </h3>
                <p className="text-[12px] font-light text-[#4A4A5A] max-w-[300px]">
                  {searchTerm
                    ? "Try adjusting your search terms."
                    : statusFilter === "closed"
                      ? "Closed team configurations will appear here."
                      : "Click 'Add Config' to configure a team entry for fixtures."}
                </p>
                {searchTerm && (
                  <Button
                    variant="outline"
                    onClick={() => setSearchTerm("")}
                    className="border-[rgba(255,255,255,0.08)] bg-[#0C0F0E] hover:bg-white/5 text-[#F1F0EE] h-9 text-xs rounded-lg mt-2 px-4 cursor-pointer"
                  >
                    Reset Search
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>
        </div>
      ) : viewMode === "grid" ? (
        <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          {filteredTeams.map((team) => {
            const grp = resolveGroup(team);
            const showEdit = canEditTeam(team);
            return (
              <Card
                key={team.id}
                className="bg-[#131916] border-[rgba(255,255,255,0.06)] hover:border-[rgba(255,255,255,0.10)] hover:bg-[#1A2120] transition-all duration-200"
              >
                <CardContent className="p-5 flex flex-col justify-between h-full">
                  <div>
                    <div className="flex justify-between items-start gap-2">
                      <div className="flex items-center gap-2 min-w-0">
                        <h3 className="font-semibold text-[15px] text-[#F1F0EE] truncate">
                          {team.home}
                        </h3>
                        <span
                          className={cn(
                            "shrink-0 text-[10px] px-1.5 py-0.5 rounded font-bold flex items-center justify-center min-w-[20px]",
                            grp.type === "Junior"
                              ? "bg-sky-500/20 text-sky-400"
                              : "bg-amber-500/20 text-amber-400",
                          )}
                          title={grp.type === "Junior" ? "Junior Group" : "Adult Group"}
                        >
                          {grp.type === "Junior" ? "J" : "A"}
                        </span>
                      </div>
                      <div className="flex items-center gap-1.5 shrink-0">
                        {isTeamClosed(team) && (
                          <span className="text-[10px] bg-white/5 text-[#8A8A98] border border-white/10 px-2 py-0.5 rounded-full font-semibold uppercase tracking-wider">
                            Closed
                          </span>
                        )}
                        <div className="text-[11px] bg-[#10B981]/10 text-[#10B981] px-2 py-0.5 rounded-full font-mono font-medium shrink-0">
                          {team.year}
                        </div>
                      </div>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-2.5 text-[12px] pt-3 border-t border-white/[0.04]">
                      <div>
                        <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                          Grade
                        </span>
                        <span className="text-[#EEF2F0] font-medium truncate block">
                          {team.grade}
                        </span>
                      </div>
                      <div>
                        <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                          Section
                        </span>
                        <span className="text-[#EEF2F0] font-medium truncate block">
                          {team.section}
                        </span>
                      </div>
                      <div className="col-span-2">
                        <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                          Group
                        </span>
                        <span className="text-[#EEF2F0] font-medium truncate block">
                          {grp.name} ({grp.type})
                        </span>
                      </div>
                      <div className="col-span-2">
                        <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                          Home
                        </span>
                        <span className="text-[#EEF2F0] font-medium break-words block">
                          {team.home}
                        </span>
                      </div>
                      <div className="col-span-2">
                        <span className="text-[10px] uppercase font-semibold text-[#6B7F78] tracking-wider block">
                          Away
                        </span>
                        {parseAwayTeams(team.away).length > 0 ? (
                          <div className="flex flex-col gap-0.5 mt-0.5">
                            {parseAwayTeams(team.away).map((awayTeam, idx) => (
                              <span
                                key={`${awayTeam}-${idx}`}
                                className="text-[#EEF2F0] font-medium break-words block"
                              >
                                {awayTeam}
                              </span>
                            ))}
                          </div>
                        ) : (
                          <span className="text-[#EEF2F0] font-medium block">—</span>
                        )}
                      </div>
                    </div>
                  </div>

                  {(showEdit || canDeleteTeam) && (
                    <div className="mt-6 flex flex-wrap gap-2 w-full pt-3 border-t border-white/[0.03]">
                      {showEdit && (
                        <Button
                          variant="outline"
                          className="flex-1 min-w-[78px] btn-premium-outline h-9 text-[12px] hover:cursor-pointer"
                          onClick={() => openEditDialog(team)}
                        >
                          <Pencil className="size-3.5 mr-1" /> Edit
                        </Button>
                      )}
                      {showEdit && (
                        <Button
                          variant="outline"
                          className={cn(
                            "flex-1 min-w-[78px] h-9 text-[12px] hover:cursor-pointer",
                            isTeamClosed(team)
                              ? "border-[#10B981]/30 text-[#10B981] hover:bg-[#10B981]/10 bg-transparent"
                              : "border-amber-500/30 text-amber-400 hover:bg-amber-500/10 bg-transparent",
                          )}
                          onClick={() => requestToggleTeamStatus(team)}
                        >
                          {isTeamClosed(team) ? (
                            <>
                              <RotateCcw className="size-3.5 mr-1" /> Reopen
                            </>
                          ) : (
                            <>
                              <XCircle className="size-3.5 mr-1" /> Close
                            </>
                          )}
                        </Button>
                      )}
                      {canDeleteTeam && (
                        <Button
                          variant="destructive"
                          className="flex-1 min-w-[78px] btn-premium-danger h-9 text-[12px] hover:cursor-pointer"
                          onClick={() => requestDeleteTeam(team)}
                        >
                          <Trash2 className="size-3.5 mr-1" /> Delete
                        </Button>
                      )}
                    </div>
                  )}
                </CardContent>
              </Card>
            );
          })}
        </div>
      ) : (
        <div className="bg-[#131916] border border-[rgba(255,255,255,0.06)] rounded-lg overflow-hidden">
          <Table>
            <TableHeader className="bg-[#0C0F0E]/60">
              <TableRow className="border-b border-[rgba(255,255,255,0.06)] hover:bg-transparent">
                <TableHead className="type-table-head h-11 px-5">Year</TableHead>
                <TableHead className="type-table-head h-11">Grade</TableHead>
                <TableHead className="type-table-head h-11">Section</TableHead>
                <TableHead className="type-table-head h-11">Group</TableHead>
                <TableHead className="type-table-head h-11">Home</TableHead>
                <TableHead className="type-table-head h-11">Away</TableHead>
                <TableHead className="type-table-head h-11 text-right px-5">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {filteredTeams.map((team) => {
                const grp = resolveGroup(team);
                const showEdit = canEditTeam(team);
                return (
                  <TableRow
                    key={team.id}
                    className="border-b border-[rgba(255,255,255,0.04)] hover:bg-white/[0.02] transition-colors"
                  >
                    <TableCell className="px-5 py-3.5 font-mono text-[13px] text-[#10B981]">
                      {team.year}
                    </TableCell>
                    <TableCell className="type-table-body">{team.grade}</TableCell>
                    <TableCell className="type-table-body">{team.section}</TableCell>
                    <TableCell className="type-table-body">
                      <div className="flex items-center gap-2">
                        <span>{grp.name}</span>
                        <span
                          className={cn(
                            "shrink-0 text-[10px] px-1.5 py-0.5 rounded font-bold flex items-center justify-center min-w-[20px]",
                            grp.type === "Junior"
                              ? "bg-sky-500/20 text-sky-400"
                              : "bg-amber-500/20 text-amber-400",
                          )}
                        >
                          {grp.type === "Junior" ? "J" : "A"}
                        </span>
                      </div>
                    </TableCell>
                    <TableCell className="font-bold text-[14px] text-[#EEF2F0]">
                      <div className="flex items-center gap-2">
                        <span>{team.home}</span>
                        {isTeamClosed(team) && (
                          <span className="text-[10px] bg-white/5 text-[#8A8A98] border border-white/10 px-2 py-0.5 rounded-full font-semibold uppercase tracking-wider shrink-0">
                            Closed
                          </span>
                        )}
                      </div>
                    </TableCell>
                    <TableCell className="type-table-body max-w-[260px]">
                      {parseAwayTeams(team.away).length > 0 ? (
                        <div className="flex flex-col gap-0.5">
                          {parseAwayTeams(team.away).map((awayTeam, idx) => (
                            <span
                              key={`${awayTeam}-${idx}`}
                              className="break-words block"
                            >
                              {awayTeam}
                            </span>
                          ))}
                        </div>
                      ) : (
                        "—"
                      )}
                    </TableCell>
                    <TableCell className="text-right px-5 py-3 space-x-2 whitespace-nowrap">
                      {showEdit && (
                        <Button
                          variant="outline"
                          size="sm"
                          className="btn-premium-outline h-8 text-xs hover:cursor-pointer"
                          onClick={() => openEditDialog(team)}
                        >
                          <Pencil className="size-3 mr-1" /> Edit
                        </Button>
                      )}
                      {showEdit && (
                        <Button
                          variant="outline"
                          size="sm"
                          className={cn(
                            "h-8 text-xs hover:cursor-pointer",
                            isTeamClosed(team)
                              ? "border-[#10B981]/30 text-[#10B981] hover:bg-[#10B981]/10 bg-transparent"
                              : "border-amber-500/30 text-amber-400 hover:bg-amber-500/10 bg-transparent",
                          )}
                          onClick={() => requestToggleTeamStatus(team)}
                        >
                          {isTeamClosed(team) ? (
                            <>
                              <RotateCcw className="size-3 mr-1" /> Reopen
                            </>
                          ) : (
                            <>
                              <XCircle className="size-3 mr-1" /> Close
                            </>
                          )}
                        </Button>
                      )}
                      {canDeleteTeam && (
                        <Button
                          variant="destructive"
                          size="sm"
                          className="btn-premium-danger h-8 text-xs hover:cursor-pointer"
                          onClick={() => requestDeleteTeam(team)}
                        >
                          <Trash2 className="size-3 mr-1" /> Delete
                        </Button>
                      )}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}

      {/* Add / Edit Config Dialog */}
      <Dialog open={configOpen} onOpenChange={setConfigOpen}>
        <DialogContent className="bg-[#131916] border-[rgba(255,255,255,0.10)] text-[#F1F0EE] sm:max-w-lg overflow-visible">
          <DialogHeader>
            <DialogTitle className="text-[#F1F0EE]">
              {editingTeam ? "Edit Config" : "Add Config"}
            </DialogTitle>
            <DialogDescription className="text-[#8A8A98]">
              Configure team details including year, grade, section, group, home, and away.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid sm:grid-cols-2 gap-4">
              <div className="space-y-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Year <span className="text-[#EF4444]">*</span>
                </Label>
                <Select value={year} onValueChange={setYear}>
                  <SelectTrigger className="bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]">
                    <SelectValue placeholder="Select Year" />
                  </SelectTrigger>
                  <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                    {yearOptions.map((y) => (
                      <SelectItem key={y} value={y}>
                        {y}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Grade <span className="text-[#EF4444]">*</span>
                </Label>
                <Select value={grade || undefined} onValueChange={setGrade}>
                  <SelectTrigger className="bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]">
                    <SelectValue placeholder="Select Grade" />
                  </SelectTrigger>
                  <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                    {availableGrades.map((g) => (
                      <SelectItem key={g} value={g}>
                        {g}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Section
                </Label>
                <Input
                  required
                  value={section}
                  onChange={(e) => setSection(e.target.value)}
                  placeholder="Enter section…"
                  className="bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]"
                />
              </div>

              <div className="space-y-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Group <span className="text-[#EF4444]">*</span>
                </Label>
                <Select value={leagueGroupId || undefined} onValueChange={setLeagueGroupId}>
                  <SelectTrigger className="bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]">
                    <SelectValue placeholder="Select Group" />
                  </SelectTrigger>
                  <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                    {availableGroups.map((g) => (
                      <SelectItem key={g.id} value={g.id}>
                        {g.name} ({g.groupType})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2 sm:col-span-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Home
                </Label>
                <Input
                  required
                  value={home}
                  onChange={(e) => setHome(e.target.value)}
                  placeholder="Enter home team name…"
                  className="bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]"
                />
              </div>

              <div className="space-y-2 sm:col-span-2">
                <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                  Away <span className="text-[#EF4444]">*</span>
                </Label>
                <div className="flex items-center gap-2">
                  <div className="flex-1 min-w-0">
                    <AwayTeamCombobox
                      items={awayTeams}
                      value={away}
                      onValueChange={(val) => {
                        setAway(val);
                        if (awayError) setAwayError(null);
                      }}
                      onEditItem={canEditAway ? openEditAwayDialog : undefined}
                      onDeleteItem={canDeleteAway ? handleDeleteAwayTeam : undefined}
                      deletingId={deletingAwayId}
                      loading={awayTeamsLoading}
                      error={Boolean(awayError)}
                    />
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    onClick={openQuickAddAwayDialog}
                    title="Quick add away team"
                    aria-label="Quick add away team"
                    className="h-[38px] w-[38px] shrink-0 bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] hover:bg-[#1A2120] text-[#F1F0EE] cursor-pointer"
                  >
                    <Plus className="size-4" />
                  </Button>
                </div>
                {awayError && (
                  <p className="text-xs text-[#EF4444] mt-1 font-medium">{awayError}</p>
                )}
              </div>
            </div>

            <DialogFooter className="gap-2 sm:gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                className="btn-premium-outline cursor-pointer"
                onClick={() => setConfigOpen(false)}
                disabled={submitting}
              >
                Cancel
              </Button>
              <Button
                type="submit"
                className="btn-premium-solid cursor-pointer"
                disabled={submitting}
              >
                {submitting ? "Saving…" : editingTeam ? "Save Config" : "Add Config"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Edit Away Team Dialog */}
      <Dialog
        open={Boolean(editingAwayItem)}
        onOpenChange={(open) => {
          if (!open) {
            setEditingAwayItem(null);
            setEditAwayError(null);
          }
        }}
      >
        <DialogContent className="bg-[#131916] border-[rgba(255,255,255,0.10)] text-[#F1F0EE] sm:max-w-sm">
          <DialogHeader>
            <DialogTitle className="text-[#F1F0EE]">Edit away team</DialogTitle>
            <DialogDescription className="text-[#8A8A98]">
              Rename this away team. Team configs and new fixtures will use the updated name.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={submitEditAway} className="space-y-4">
            <div className="space-y-2">
              <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                Away Team Name <span className="text-[#EF4444]">*</span>
              </Label>
              <Input
                type="text"
                autoFocus
                maxLength={120}
                value={editAwayName}
                onChange={(e) => {
                  setEditAwayName(e.target.value);
                  if (editAwayError) setEditAwayError(null);
                }}
                placeholder="e.g. Metro Warriors"
                className={cn(
                  "bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]",
                  editAwayError && "border-[#EF4444] focus-visible:ring-[#EF4444]",
                )}
              />
              {editAwayError && (
                <p className="text-xs text-[#EF4444] mt-1 font-medium">{editAwayError}</p>
              )}
            </div>
            <DialogFooter className="gap-2 sm:gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                className="btn-premium-outline cursor-pointer"
                onClick={() => {
                  setEditingAwayItem(null);
                  setEditAwayError(null);
                }}
                disabled={savingEditAway}
              >
                Cancel
              </Button>
              <Button
                type="submit"
                className="btn-premium-solid cursor-pointer"
                disabled={savingEditAway}
              >
                {savingEditAway ? "Saving…" : "Save changes"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Quick Add Away Team Dialog */}
      <Dialog open={quickAddAwayOpen} onOpenChange={setQuickAddAwayOpen}>
        <DialogContent className="bg-[#131916] border-[rgba(255,255,255,0.10)] text-[#F1F0EE] sm:max-w-sm">
          <DialogHeader>
            <DialogTitle className="text-[#F1F0EE]">Quick add away team</DialogTitle>
            <DialogDescription className="text-[#8A8A98]">
              Create a new away team for the dropdown.
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={submitQuickAddAway} className="space-y-4">
            <div className="space-y-2">
              <Label className="text-[11px] font-medium text-[#8A8A98] uppercase tracking-[0.08em]">
                Away Team Name <span className="text-[#EF4444]">*</span>
              </Label>
              <Input
                type="text"
                autoFocus
                maxLength={120}
                value={newAwayName}
                onChange={(e) => {
                  setNewAwayName(e.target.value);
                  if (newAwayError) setNewAwayError(null);
                }}
                placeholder="e.g. Metro Warriors"
                className={cn(
                  "bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px]",
                  newAwayError && "border-[#EF4444] focus-visible:ring-[#EF4444]",
                )}
              />
              {newAwayError && (
                <p className="text-xs text-[#EF4444] mt-1 font-medium">{newAwayError}</p>
              )}
            </div>
            <DialogFooter className="gap-2 sm:gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                className="btn-premium-outline cursor-pointer"
                onClick={() => setQuickAddAwayOpen(false)}
                disabled={savingNewAway}
              >
                Cancel
              </Button>
              <Button
                type="submit"
                className="btn-premium-solid cursor-pointer"
                disabled={savingNewAway}
              >
                {savingNewAway ? "Adding…" : "Add away team"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

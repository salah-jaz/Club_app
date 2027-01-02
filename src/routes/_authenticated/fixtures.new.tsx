import { createFileRoute, useNavigate } from "@tanstack/react-router";
import { toast } from "sonner";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { api } from "@/lib/api";
import { useCurrentUser, useStore } from "@/lib/store";
import { parseScheduleDateTime } from "@/lib/format";
import { PageHeader } from "@/components/PageHeader";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { DateTimePicker } from "@/components/ui/date-time-picker";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Mail, Loader2, Plus, X, Send, CalendarClock } from "lucide-react";
import { cn } from "@/lib/utils";
import type { FixtureStatus } from "@/lib/types";

interface FixtureTeamConfigItem {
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
}

function getConfigStartYear(yearStr?: string | null): string {
  if (!yearStr) return "";
  return yearStr.split("-")[0]?.trim() || "";
}

export const Route = createFileRoute("/_authenticated/fixtures/new")({
  component: NewFixturePage,
});

export function validateCaptainEmails(
  emails: string,
  fieldName: string,
): { valid: boolean; error?: string; normalized: string } {
  if (!emails || !emails.trim()) {
    return { valid: true, normalized: "" };
  }
  if (emails.includes(";")) {
    return {
      valid: false,
      error: `${fieldName} must use comma-separated email addresses only. Semicolons and other separators are not allowed.`,
      normalized: "",
    };
  }
  const parts = emails.split(",");
  const validList: string[] = [];
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  for (const part of parts) {
    const trimmed = part.trim();
    if (!trimmed) {
      return {
        valid: false,
        error: `${fieldName} contains empty email entries between commas.`,
        normalized: "",
      };
    }
    if (!emailRegex.test(trimmed)) {
      return {
        valid: false,
        error: `${fieldName} contains an invalid email address: "${trimmed}".`,
        normalized: "",
      };
    }
    validList.push(trimmed);
  }
  return { valid: true, normalized: validList.join(", ") };
}

function NewFixturePage() {
  const navigate = useNavigate();
  const user = useCurrentUser()!;
  const activeRole = useStore((s) => s.activeRole) || user?.role;
  const isAdmin = activeRole === "admin";
  const leagueGroups = useStore((s) => s.leagueGroups);
  const locations = useStore((s) => s.locations) || [];
  const matchTypes = useStore((s) => s.matchTypes);
  const venueTypes = useStore((s) => s.venueTypes);
  const proposalSlots = useStore((s) => s.proposalSlots);
  const grades = useStore((s) => s.grades);
  const adultGrades = useStore((s) => s.adultGrades);
  const juniorGrades = useStore((s) => s.juniorGrades);
  const createFixture = useStore((s) => s.createFixture);
  const updateFixture = useStore((s) => s.updateFixture);
  const sendFixtureMail = useStore((s) => s.sendFixtureMail);
  const sendFixtureProposal = useStore((s) => s.sendFixtureProposal);
  const emailTemplates = useStore((s) => s.emailTemplates);

  // If member has no groups, redirect away
  const memberGroupIds = useMemo(
    () => new Set(leagueGroups.map((g) => g.id)),
    [leagueGroups],
  );

  const availableGroups = useMemo(() => {
    if (isAdmin) return leagueGroups;
    return leagueGroups.filter((g) => memberGroupIds.has(g.id));
  }, [isAdmin, leagueGroups, memberGroupIds]);

  const availableMatchTypes = useMemo(() => {
    return matchTypes && matchTypes.length > 0
      ? matchTypes
      : ["Friendly", "League", "Tournament", "Practice"];
  }, [matchTypes]);

  const availableVenueTypes = useMemo(() => {
    return venueTypes && venueTypes.length > 0 ? venueTypes : ["Home", "Away"];
  }, [venueTypes]);

  const availableGrades = useMemo(() => {
    let baseList: string[] = [];
    if (grades && grades.length > 0) {
      baseList = grades;
    } else if (
      (adultGrades && adultGrades.length > 0) ||
      (juniorGrades && juniorGrades.length > 0)
    ) {
      baseList = [...(adultGrades || []), ...(juniorGrades || [])];
    } else {
      baseList = ["A", "B", "C", "D", "Beginner", "Intermediate", "Advanced"];
    }
    return baseList;
  }, [grades, adultGrades, juniorGrades]);

  const [teamConfigs, setTeamConfigs] = useState<FixtureTeamConfigItem[]>([]);
  const [homeDropdownOpen, setHomeDropdownOpen] = useState(false);
  const [matchedTeamConfig, setMatchedTeamConfig] = useState<FixtureTeamConfigItem | null>(null);
  const homeFieldRef = useRef<HTMLDivElement>(null);
  const lastAppliedConfigIdRef = useRef<string | null>(null);

  const currentYear = useMemo(() => String(new Date().getFullYear()), []);

  const currentYearTeamConfigs = useMemo(() => {
    return teamConfigs.filter(
      (c) =>
        getConfigStartYear(c.year) === currentYear &&
        c.status !== "closed" &&
        !c.isClosed,
    );
  }, [teamConfigs, currentYear]);

  useEffect(() => {
    let active = true;
    api
      .get<FixtureTeamConfigItem[]>("/fixture-teams")
      .then((list) => {
        if (active && Array.isArray(list)) {
          setTeamConfigs(list);
        }
      })
      .catch(() => {
        // Silent fail so existing fixture creation works unaffected
      });
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (!homeDropdownOpen) return;
    const onPointerDown = (e: PointerEvent) => {
      const target = e.target as Node | null;
      if (!target) return;
      if (homeFieldRef.current?.contains(target)) return;
      setHomeDropdownOpen(false);
    };
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        setHomeDropdownOpen(false);
      }
    };
    document.addEventListener("pointerdown", onPointerDown, true);
    document.addEventListener("keydown", onKeyDown, true);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown, true);
      document.removeEventListener("keydown", onKeyDown, true);
    };
  }, [homeDropdownOpen]);

  const [f, setF] = useState({
    name: "",
    date: "",
    leagueGroupId: availableGroups[0]?.id || "",
    matchType: availableMatchTypes[0] || "",
    venueType: availableVenueTypes[0] || "Home",
    oppositionClub: "",
    teamName: "",
    clubLocation: "",
    homeCaptainEmail: "",
    oppositionCaptainEmail: "",
    grade: availableGrades[0] || "",
    status: "Created" as FixtureStatus,
  });

  const [nameTouched, setNameTouched] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [sendingMail, setSendingMail] = useState(false);
  const [sendingProposal, setSendingProposal] = useState(false);
  const [emailSent, setEmailSent] = useState(false);
  const [proposalSent, setProposalSent] = useState(false);
  const [lastProposalTargetKey, setLastProposalTargetKey] = useState("");
  const [proposalDateInput, setProposalDateInput] = useState("");
  const [proposedDates, setProposedDates] = useState<string[]>([]);
  const createdFixtureIdRef = useRef<string | null>(null);
  const lastProposalFixtureRef = useRef<{
    id: string;
    key: string;
  } | null>(null);

  const set = useCallback((k: keyof typeof f, v: any) => {
    setF((p) => (p[k] === v ? p : { ...p, [k]: v }));
  }, []);

  const applyTeamConfig = useCallback(
    (config: FixtureTeamConfigItem, overwriteTeamName: boolean) => {
      const awayParts = (config.away || "")
        .split(",")
        .map((part) => part.trim())
        .filter(Boolean);
      const emailParts = awayParts.filter((part) => part.includes("@"));
      const clubParts = awayParts.filter((part) => !part.includes("@"));
      const uniqueClubParts: string[] = [];
      for (const part of clubParts) {
        if (!uniqueClubParts.some((existing) => existing.toLowerCase() === part.toLowerCase())) {
          uniqueClubParts.push(part);
        }
      }

      setF((prev) => ({
        ...prev,
        teamName: overwriteTeamName ? config.home : prev.teamName,
        leagueGroupId:
          config.leagueGroupId && availableGroups.some((g) => g.id === config.leagueGroupId)
            ? config.leagueGroupId
            : prev.leagueGroupId,
        grade: config.grade || prev.grade,
        oppositionCaptainEmail:
          emailParts.length > 0 ? emailParts.join(", ") : prev.oppositionCaptainEmail,
        oppositionClub:
          uniqueClubParts.length === 1
            ? uniqueClubParts[0]
            : uniqueClubParts.length > 1
              ? uniqueClubParts.some(
                  (c) => c.toLowerCase() === prev.oppositionClub.trim().toLowerCase(),
                )
                ? prev.oppositionClub
                : ""
              : prev.oppositionClub,
      }));
      setMatchedTeamConfig(config);
      lastAppliedConfigIdRef.current = config.id;
    },
    [availableGroups],
  );

  const matchedAwayOptions = useMemo(() => {
    if (!matchedTeamConfig?.away) return [];
    const parts = matchedTeamConfig.away
      .split(",")
      .map((part) => part.trim())
      .filter((part) => part && !part.includes("@"));
    const unique: string[] = [];
    for (const part of parts) {
      if (!unique.some((existing) => existing.toLowerCase() === part.toLowerCase())) {
        unique.push(part);
      }
    }
    return unique;
  }, [matchedTeamConfig]);

  const filteredHomeTeamConfigs = useMemo(() => {
    const q = f.teamName.trim().toLowerCase();
    if (!q) return currentYearTeamConfigs;
    return currentYearTeamConfigs.filter((c) => c.home.toLowerCase().includes(q));
  }, [currentYearTeamConfigs, f.teamName]);

  const handleHomeTeamChange = (val: string) => {
    set("teamName", val);
    setHomeDropdownOpen(true);

    const normalized = val.trim().toLowerCase();
    if (!normalized) {
      setMatchedTeamConfig(null);
      lastAppliedConfigIdRef.current = null;
      return;
    }

    const exactMatch = currentYearTeamConfigs.find(
      (c) => c.home.trim().toLowerCase() === normalized,
    );

    if (exactMatch) {
      if (lastAppliedConfigIdRef.current !== exactMatch.id) {
        applyTeamConfig(exactMatch, false);
      }
    } else if (matchedTeamConfig) {
      setMatchedTeamConfig(null);
      lastAppliedConfigIdRef.current = null;
    }
  };

  const gradeOptions = useMemo(() => {
    if (f.grade && !availableGrades.includes(f.grade)) {
      return [f.grade, ...availableGrades];
    }
    return availableGrades;
  }, [availableGrades, f.grade]);

  // Sync defaults if options load asynchronously
  useEffect(() => {
    if (!f.leagueGroupId && availableGroups.length > 0) {
      set("leagueGroupId", availableGroups[0].id);
    }
  }, [availableGroups, f.leagueGroupId, set]);

  useEffect(() => {
    if (!f.matchType && availableMatchTypes.length > 0) {
      set("matchType", availableMatchTypes[0]);
    }
  }, [availableMatchTypes, f.matchType, set]);

  useEffect(() => {
    if (!f.venueType && availableVenueTypes.length > 0) {
      set("venueType", availableVenueTypes[0]);
    }
  }, [availableVenueTypes, f.venueType, set]);

  useEffect(() => {
    if (!f.grade && availableGrades.length > 0) {
      set("grade", availableGrades[0]);
    }
  }, [availableGrades, f.grade, set]);

  const scheduleWhen = useMemo(() => parseScheduleDateTime(f.date), [f.date]);

  const autoFixtureName = useMemo(() => {
    const home = f.teamName.trim();
    const opp = f.oppositionClub.trim();
    if (home && opp) return `${home} vs ${opp}`;
    return "";
  }, [f.teamName, f.oppositionClub]);

  useEffect(() => {
    if (!nameTouched) {
      setF((p) => (p.name === autoFixtureName ? p : { ...p, name: autoFixtureName }));
    }
  }, [autoFixtureName, nameTouched]);

  const onDateChange = (value: string) => {
    setF((p) => ({
      ...p,
      date: value,
    }));
  };

  const allowedProposalDaysInfo = useMemo(() => {
    const dayMap: Record<string, number> = {
      Sunday: 0,
      Monday: 1,
      Tuesday: 2,
      Wednesday: 3,
      Thursday: 4,
      Friday: 5,
      Saturday: 6,
    };
    const orderedNames = [
      "Monday",
      "Tuesday",
      "Wednesday",
      "Thursday",
      "Friday",
      "Saturday",
      "Sunday",
    ];
    const seen = new Set<string>();
    for (const slot of proposalSlots || []) {
      if (slot?.day && slot.day in dayMap) {
        seen.add(slot.day);
      }
    }
    const labels = orderedNames.filter((d) => seen.has(d));
    const numbers = labels.map((d) => dayMap[d]);
    return { labels, numbers };
  }, [proposalSlots]);

  const getDefaultProposalTimeForDate = useCallback(
    (date: Date) => {
      const dayNames = [
        "Sunday",
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
      ];
      const targetDay = dayNames[date.getDay()];
      const matches = (proposalSlots || [])
        .filter((s) => s.day === targetDay && /^\d{2}:\d{2}$/.test(s.startTime))
        .sort((a, b) => a.startTime.localeCompare(b.startTime));
      if (matches.length === 0) return undefined;
      const [h, m] = matches[0].startTime.split(":").map(Number);
      return { hour: h, minute: m };
    },
    [proposalSlots],
  );

  const handleAddProposalDate = () => {
    if (!proposalDateInput) {
      toast.error("Please select a Proposal Date & Time before clicking Add.");
      return;
    }
    if (allowedProposalDaysInfo.numbers.length > 0) {
      const m = proposalDateInput.match(/^(\d{4})-(\d{2})-(\d{2})/);
      if (m) {
        const picked = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
        if (!allowedProposalDaysInfo.numbers.includes(picked.getDay())) {
          toast.error(
            `Only dates on ${allowedProposalDaysInfo.labels.join(", ")} are allowed based on Settings.`,
          );
          return;
        }
      }
    }
    const normalized = proposalDateInput.slice(0, 16);
    if (proposedDates.some((d) => d.slice(0, 16) === normalized)) {
      toast.error("This proposed date & time has already been added.");
      return;
    }
    setProposedDates((prev) =>
      [...prev, proposalDateInput].sort((a, b) => a.localeCompare(b)),
    );
    setProposalDateInput("");
  };

  const handleRemoveProposalDate = (target: string) => {
    setProposedDates((prev) => prev.filter((d) => d !== target));
  };

  const handleProposalSend = async () => {
    if (sendingProposal || sendingMail || submitting) return;

    const isProposalEnabled =
      emailTemplates?.fixture_proposal?.is_enabled !== false;
    if (!isProposalEnabled) {
      toast.error(
        "Fixture Proposal Notification is currently disabled. Enable it under Email Templates & Notifications to send proposals.",
      );
      return;
    }

    if (proposedDates.length === 0) {
      toast.error("Please add at least one Proposed Date & Time before sending a proposal.");
      return;
    }
    if (!f.leagueGroupId) {
      toast.error("Please select a group for the fixture.");
      return;
    }
    if (!f.matchType) {
      toast.error("Please select a match type.");
      return;
    }
    if (!f.venueType) {
      toast.error("Please select a venue type.");
      return;
    }
    if (!f.teamName.trim()) {
      toast.error("Please enter your team name before sending a proposal.");
      return;
    }
    if (!f.oppositionClub.trim()) {
      toast.error("Please enter the opposition club name before sending a proposal.");
      return;
    }
    if (!f.grade) {
      toast.error("Please select a grade.");
      return;
    }

    const oppCheck = validateCaptainEmails(
      f.oppositionCaptainEmail,
      "Opposition Club / Team Captain Email",
    );
    if (!oppCheck.valid) {
      toast.error(oppCheck.error);
      return;
    }
    if (!oppCheck.normalized) {
      toast.error(
        "Please enter at least one valid email address in Opposition Club / Team Captain Email before sending a proposal.",
      );
      return;
    }

    const homeCheck = validateCaptainEmails(f.homeCaptainEmail, "Home Captain Email");
    if (!homeCheck.valid) {
      toast.error(homeCheck.error);
      return;
    }

    const resolvedName =
      f.name.trim() || `${f.teamName.trim()} vs ${f.oppositionClub.trim()}`;
    const currentTargetKey = [
      f.teamName.trim().toLowerCase(),
      f.oppositionClub.trim().toLowerCase(),
      oppCheck.normalized.toLowerCase(),
    ].join("||");

    setSendingProposal(true);
    try {
      const sameAsPrevious =
        lastProposalFixtureRef.current?.key === currentTargetKey;
      let targetFixtureId = sameAsPrevious
        ? lastProposalFixtureRef.current!.id
        : null;
      const basePayload = {
        name: resolvedName,
        date: f.date || "",
        proposedDates,
        leagueGroupId: f.leagueGroupId,
        matchType: f.matchType,
        venueType: f.venueType,
        oppositionClub: f.oppositionClub.trim(),
        teamName: f.teamName.trim(),
        clubLocation: f.clubLocation ? f.clubLocation.trim() : null,
        homeCaptainEmail: homeCheck.normalized || null,
        oppositionCaptainEmail: oppCheck.normalized || null,
        grade: f.grade,
        status: f.status,
      };

      if (!targetFixtureId) {
        const created = await createFixture({
          ...basePayload,
          emailSent,
          email_sent: emailSent,
          emailSentAt: emailSent ? new Date().toISOString() : null,
          email_sent_at: emailSent ? new Date().toISOString() : null,
        });
        targetFixtureId = created.id;
        createdFixtureIdRef.current = created.id;
        lastProposalFixtureRef.current = {
          id: created.id,
          key: currentTargetKey,
        };
      } else {
        await updateFixture(targetFixtureId, basePayload);
      }

      const res = await sendFixtureProposal(targetFixtureId, {
        proposedDates,
        oppositionCaptainEmail: oppCheck.normalized,
        teamName: f.teamName.trim(),
        oppositionClub: f.oppositionClub.trim(),
        matchType: f.matchType,
        venueType: f.venueType,
        grade: f.grade,
        clubLocation: f.clubLocation ? f.clubLocation.trim() : null,
        status: f.status,
      });

      setProposalSent(true);
      setLastProposalTargetKey(currentTargetKey);
      toast.success(
        res?.message ||
          `Fixture created for ${f.oppositionClub.trim()} and proposal email sent.`,
      );
    } catch (error: any) {
      console.error("Fixture proposal email sending failed:", error);
      toast.error(
        error?.message ||
          error?.response?.data?.message ||
          "Failed to send fixture proposal email.",
      );
    } finally {
      setSendingProposal(false);
    }
  };

  const handleSendMail = async () => {
    if (sendingMail || submitting) return;

    const isFixtureNotificationEnabled =
      emailTemplates?.fixture_scheduled?.is_enabled !== false;
    if (!isFixtureNotificationEnabled) {
      toast.error(
        "Fixture Scheduled Notification is currently disabled. Enable it under Email Templates & Notifications to send emails.",
      );
      return;
    }

    if (!f.date) {
      toast.error("Please select a Date & Time before sending mail.");
      return;
    }
    if (!f.name.trim()) {
      toast.error("Please enter a fixture name before sending mail.");
      return;
    }
    if (!f.teamName.trim()) {
      toast.error("Please enter your team name before sending mail.");
      return;
    }
    if (!f.oppositionClub.trim()) {
      toast.error("Please enter the opposition club name before sending mail.");
      return;
    }

    const oppCheck = validateCaptainEmails(f.oppositionCaptainEmail, "Opposition Club / Team Captain Email");
    if (!oppCheck.valid) {
      toast.error(oppCheck.error);
      return;
    }
    if (!oppCheck.normalized) {
      toast.error("Please enter at least one valid email address in Opposition Club / Team Captain Email (To recipient) before sending.");
      return;
    }

    const homeCheck = validateCaptainEmails(f.homeCaptainEmail, "Home Captain Email");
    if (!homeCheck.valid) {
      toast.error(homeCheck.error);
      return;
    }

    setSendingMail(true);
    try {
      const res = await sendFixtureMail(undefined, {
        name: f.name.trim(),
        date: f.date,
        leagueGroupId: f.leagueGroupId,
        matchType: f.matchType,
        venueType: f.venueType,
        oppositionClub: f.oppositionClub.trim(),
        teamName: f.teamName.trim(),
        clubLocation: f.clubLocation?.trim() || null,
        homeCaptainEmail: homeCheck.normalized || null,
        oppositionCaptainEmail: oppCheck.normalized || null,
        grade: f.grade,
        status: f.status,
      });
      setEmailSent(true);
      toast.success(res?.message || "Fixture notification email sent successfully");
    } catch (error: any) {
      console.error("Fixture notification email sending failed:", error);
      const errMsg =
        error.message ||
        error.response?.data?.message ||
        "Failed to send fixture notification email.";
      toast.error(errMsg);
    } finally {
      setSendingMail(false);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!f.date && proposedDates.length === 0) {
      toast.error("Please select a Date & Time or add at least one Proposed Date & Time.");
      return;
    }
    const resolvedName =
      f.name.trim() ||
      (f.teamName.trim() && f.oppositionClub.trim()
        ? `${f.teamName.trim()} vs ${f.oppositionClub.trim()}`
        : "");
    if (!resolvedName) {
      toast.error("Please provide a fixture name (or enter Home Team and Opposition Club).");
      return;
    }
    if (!f.leagueGroupId) {
      toast.error("Please select a group for the fixture.");
      return;
    }
    if (!f.matchType) {
      toast.error("Please select a match type.");
      return;
    }
    if (!f.venueType) {
      toast.error("Please select a venue type.");
      return;
    }
    if (!f.oppositionClub.trim()) {
      toast.error("Please enter the opposition club name.");
      return;
    }
    if (!f.teamName.trim()) {
      toast.error("Please enter your team name.");
      return;
    }
    if (!f.grade) {
      toast.error("Please select a grade.");
      return;
    }

    const homeCheck = validateCaptainEmails(f.homeCaptainEmail, "Home Captain Email");
    if (!homeCheck.valid) {
      toast.error(homeCheck.error);
      return;
    }

    const oppCheck = validateCaptainEmails(f.oppositionCaptainEmail, "Opposition Club / Team Captain Email");
    if (!oppCheck.valid) {
      toast.error(oppCheck.error);
      return;
    }

    setSubmitting(true);
    try {
      const payload = {
        name: resolvedName,
        date: f.date || "",
        proposedDates,
        leagueGroupId: f.leagueGroupId,
        matchType: f.matchType,
        venueType: f.venueType,
        oppositionClub: f.oppositionClub.trim(),
        teamName: f.teamName.trim(),
        clubLocation: f.clubLocation ? f.clubLocation.trim() : null,
        homeCaptainEmail: homeCheck.normalized || null,
        oppositionCaptainEmail: oppCheck.normalized || null,
        grade: f.grade,
        status: f.status,
      };

      const currentTargetKey = [
        f.teamName.trim().toLowerCase(),
        f.oppositionClub.trim().toLowerCase(),
        (oppCheck.normalized || "").toLowerCase(),
      ].join("||");
      const matchesCreatedFixture =
        createdFixtureIdRef.current &&
        (!lastProposalFixtureRef.current ||
          lastProposalFixtureRef.current.key === currentTargetKey);

      if (matchesCreatedFixture && createdFixtureIdRef.current) {
        await updateFixture(createdFixtureIdRef.current, payload);
        toast.success("Fixture updated successfully");
      } else {
        await createFixture({
          ...payload,
          emailSent: emailSent,
          email_sent: emailSent,
          emailSentAt: emailSent ? new Date().toISOString() : null,
          email_sent_at: emailSent ? new Date().toISOString() : null,
        });
        toast.success("Fixture created successfully");
      }
      navigate({ to: "/fixtures" });
    } catch (error: any) {
      toast.error(error.message || "Failed to create fixture.");
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="New fixture"
        description="Schedule a match against an opposition club and set match configurations."
        backTo="/fixtures"
      />

      <form onSubmit={handleSubmit} className="space-y-6">
        <Card className="bg-[#131916] border-[rgba(255,255,255,0.06)] signature-card-top">
          <CardHeader className="pb-3 border-b border-white/[0.03]">
            <CardTitle className="text-[12px] font-medium tracking-[0.12em] text-[#34D399] uppercase">
              Schedule & Identification
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-4 grid sm:grid-cols-2 gap-4">
            <div className="space-y-1.5 sm:col-span-2">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Date & Time {proposedDates.length > 0 && <span className="text-[#10B981] normal-case">(Optional — filled automatically after proposal reply)</span>}
              </Label>
              <DateTimePicker
                value={f.date}
                onChange={onDateChange}
                placeholder="Select Date & Time..."
              />
              {scheduleWhen && (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1">
                  <div className="rounded-lg border border-[rgba(255,255,255,0.06)] bg-[#0C0F0E]/60 px-3 py-2">
                    <p className="text-[9px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                      Day
                    </p>
                    <p className="text-[13px] font-semibold text-[#F1F0EE] mt-0.5">
                      {scheduleWhen.day}
                    </p>
                  </div>
                  <div className="rounded-lg border border-[rgba(255,255,255,0.06)] bg-[#0C0F0E]/60 px-3 py-2">
                    <p className="text-[9px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                      Date
                    </p>
                    <p className="text-[13px] font-semibold text-[#F1F0EE] mt-0.5">
                      {scheduleWhen.date}
                    </p>
                  </div>
                  <div className="rounded-lg border border-[rgba(255,255,255,0.06)] bg-[#0C0F0E]/60 px-3 py-2">
                    <p className="text-[9px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                      Time
                    </p>
                    <p className="text-[13px] font-semibold text-[#F1F0EE] mt-0.5">
                      {scheduleWhen.time}
                    </p>
                  </div>
                </div>
              )}
            </div>

            <div className="space-y-2 sm:col-span-2">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Proposal Date &amp; Time
              </Label>
              <div className="flex flex-col sm:flex-row gap-2">
                <div className="flex-1 min-w-0">
                  <DateTimePicker
                    value={proposalDateInput}
                    onChange={setProposalDateInput}
                    placeholder="Select Proposal Date..."
                    hideTime
                    allowedDays={
                      allowedProposalDaysInfo.numbers.length > 0
                        ? allowedProposalDaysInfo.numbers
                        : undefined
                    }
                    getDefaultTimeForDate={getDefaultProposalTimeForDate}
                  />
                </div>
                <Button
                  type="button"
                  variant="outline"
                  onClick={handleAddProposalDate}
                  className="h-10 px-4 gap-1.5 border-[#10B981]/30 text-[#10B981] hover:bg-[#10B981]/10 cursor-pointer shrink-0"
                >
                  <Plus className="size-4" />
                  <span>Add</span>
                </Button>
              </div>
              {allowedProposalDaysInfo.labels.length > 0 && (
                <p className="text-[11px] text-[#8FA89F]">
                  Allowed days (from Settings):{" "}
                  <span className="text-[#34D399] font-medium">
                    {allowedProposalDaysInfo.labels.join(", ")}
                  </span>
                </p>
              )}
              {proposedDates.length > 0 && (
                <div className="rounded-lg border border-[rgba(255,255,255,0.06)] bg-[#0C0F0E]/60 p-3 space-y-2">
                  <p className="text-[10px] font-semibold tracking-[0.1em] text-[#34D399] uppercase flex items-center gap-1.5">
                    <CalendarClock className="size-3.5" />
                    Proposed Dates ({proposedDates.length})
                  </p>
                  <div className="flex flex-wrap gap-2">
                    {proposedDates.map((pd) => {
                      const parsed = parseScheduleDateTime(pd);
                      return (
                        <div
                          key={pd}
                          className="inline-flex items-center gap-2 rounded-lg border border-[#10B981]/25 bg-[#10B981]/10 px-3 py-1.5 text-xs text-[#F1F0EE]"
                        >
                          <span className="font-medium">
                            {parsed ? parsed.label : pd}
                          </span>
                          <button
                            type="button"
                            onClick={() => handleRemoveProposalDate(pd)}
                            className="text-[#8A8A98] hover:text-[#EF4444] transition-colors cursor-pointer"
                            title="Remove proposed date"
                          >
                            <X className="size-3.5" />
                          </button>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </div>

            <div className="space-y-1.5 sm:col-span-2">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Fixture Name
              </Label>
              <Input
                required
                value={f.name}
                onChange={(e) => {
                  const val = e.target.value;
                  if (!val.trim()) {
                    setNameTouched(false);
                    set("name", autoFixtureName);
                  } else {
                    setNameTouched(true);
                    set("name", val);
                  }
                }}
                placeholder="Home / Team Name vs Opposition Club / Team Name"
                className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg"
              />
              {!nameTouched && autoFixtureName && (
                <p className="text-[11px] text-[#8A8A98]">
                  Auto-filled as Home / Team Name vs Opposition Club / Team Name. Edit anytime.
                </p>
              )}
            </div>
          </CardContent>
        </Card>

        <Card className="bg-[#131916] border-[rgba(255,255,255,0.06)] signature-card-top">
          <CardHeader className="pb-3 border-b border-white/[0.03]">
            <CardTitle className="text-[12px] font-medium tracking-[0.12em] text-[#34D399] uppercase">
              Match & Team Details
            </CardTitle>
          </CardHeader>
          <CardContent className="pt-4 grid sm:grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Group
              </Label>
              <Select
                value={f.leagueGroupId}
                onValueChange={(val) => set("leagueGroupId", val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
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

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Match Type
              </Label>
              <Select
                value={f.matchType || undefined}
                onValueChange={(val) => set("matchType", val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                  <SelectValue placeholder="Select Match Type" />
                </SelectTrigger>
                <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                  {availableMatchTypes.map((mt) => (
                    <SelectItem key={mt} value={mt}>
                      {mt}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Venue Type
              </Label>
              <Select
                value={f.venueType || undefined}
                onValueChange={(val) => set("venueType", val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                  <SelectValue placeholder="Select Venue Type" />
                </SelectTrigger>
                <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                  {availableVenueTypes.map((vt) => (
                    <SelectItem key={vt} value={vt}>
                      {vt}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Grade
              </Label>
              <Select
                value={f.grade || undefined}
                onValueChange={(val) => set("grade", val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                  <SelectValue placeholder="Select Grade" />
                </SelectTrigger>
                <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                  {gradeOptions.map((grade) => (
                    <SelectItem key={grade} value={grade}>
                      {grade}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div className="space-y-1.5" ref={homeFieldRef}>
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Home / Team Name
              </Label>
              <div className="relative">
                <Input
                  required
                  value={f.teamName}
                  autoComplete="off"
                  onFocus={() => {
                    if (currentYearTeamConfigs.length > 0) {
                      setHomeDropdownOpen(true);
                    }
                  }}
                  onChange={(e) => handleHomeTeamChange(e.target.value)}
                  placeholder="e.g. Phoenix Eagles"
                  className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg"
                />
                {homeDropdownOpen && filteredHomeTeamConfigs.length > 0 && (
                  <div className="absolute left-0 right-0 top-full mt-1.5 z-50 rounded-md border border-[rgba(255,255,255,0.10)] bg-[#1A2120] text-[#F1F0EE] shadow-xl overflow-hidden">
                    <div className="max-h-56 overflow-y-auto p-1">
                      {filteredHomeTeamConfigs.map((cfg) => {
                        const grpName =
                          availableGroups.find((g) => g.id === cfg.leagueGroupId)?.name ||
                          cfg.leagueGroupName ||
                          "";
                        return (
                          <button
                            key={cfg.id}
                            type="button"
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() => {
                              applyTeamConfig(cfg, true);
                              setHomeDropdownOpen(false);
                            }}
                            className="w-full text-left px-2.5 py-2 rounded text-sm hover:bg-[rgba(255,255,255,0.06)] transition-colors cursor-pointer"
                          >
                            <div className="flex items-center justify-between gap-2">
                              <span className="font-medium text-[#F1F0EE] truncate">
                                {cfg.home}
                              </span>
                              <span className="text-[10px] font-mono px-1.5 py-0.5 rounded bg-[#10B981]/10 text-[#10B981] shrink-0">
                                {cfg.year}
                              </span>
                            </div>
                            <div className="text-[11px] text-[#8A8A98] truncate mt-0.5">
                              Grade: {cfg.grade}
                              {cfg.section ? ` · ${cfg.section}` : ""}
                              {grpName ? ` · ${grpName}` : ""}
                            </div>
                          </button>
                        );
                      })}
                    </div>
                  </div>
                )}
              </div>
              {matchedTeamConfig && (
                <p className="text-[11px] text-[#10B981]">
                  {matchedAwayOptions.length > 1
                    ? `Matched ${matchedTeamConfig.year} config (Section: ${matchedTeamConfig.section}) — Group & Grade auto-filled. Select one Away team.`
                    : `Matched ${matchedTeamConfig.year} config (Section: ${matchedTeamConfig.section}) — Group, Grade & Away details auto-filled.`}
                </p>
              )}
            </div>

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Opposition Club / Team Name
              </Label>
              {matchedAwayOptions.length > 1 ? (
                <>
                  <Select
                    value={f.oppositionClub || undefined}
                    onValueChange={(val) => set("oppositionClub", val)}
                  >
                    <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg">
                      <SelectValue placeholder="Select opposition club / team" />
                    </SelectTrigger>
                    <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                      {matchedAwayOptions.map((team) => (
                        <SelectItem key={team} value={team}>
                          {team}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <p className="text-[11px] text-[#6B7F78]">
                    Select one opposition team from the matched config.
                  </p>
                </>
              ) : (
                <Input
                  required
                  value={f.oppositionClub}
                  onChange={(e) => set("oppositionClub", e.target.value)}
                  placeholder="e.g. Metro Warriors"
                  className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg"
                />
              )}
            </div>

            {/* Club Location and Status side by side */}
            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Club Location
              </Label>
              <Select
                value={f.clubLocation || "none"}
                onValueChange={(val) => set("clubLocation", val === "none" ? "" : val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                  <SelectValue placeholder="Select Club Location (Optional)" />
                </SelectTrigger>
                <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                  <SelectItem value="none">No Location Selected</SelectItem>
                  {locations.map((loc) => (
                    <SelectItem key={loc} value={loc}>
                      {loc}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <p className="text-[11px] text-[#6B7F78]">
                Dynamically loaded from Settings → Club Locations.
              </p>
            </div>

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Status
              </Label>
              <Select
                value={f.status}
                onValueChange={(val: FixtureStatus) => set("status", val)}
              >
                <SelectTrigger className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] rounded-lg">
                  <SelectValue placeholder="Select Status" />
                </SelectTrigger>
                <SelectContent className="bg-[#1A2120] border-[rgba(255,255,255,0.10)] text-[#F1F0EE]">
                  <SelectItem value="Created">Created</SelectItem>
                  <SelectItem value="Accepted">Accepted</SelectItem>
                  <SelectItem value="Scheduled">Scheduled</SelectItem>
                  <SelectItem value="Confirmed">Confirmed</SelectItem>
                  <SelectItem value="Completed">Completed</SelectItem>
                </SelectContent>
              </Select>
            </div>

            {/* Captain Email Fields */}
            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Home / Team Captain Email
              </Label>
              <Input
                value={f.homeCaptainEmail}
                onChange={(e) => set("homeCaptainEmail", e.target.value)}
                placeholder="captain@example.com, manager@example.com"
                className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg"
              />
              <p className="text-[11px] text-[#6B7F78]">
                Multiple addresses supported. Separate with commas only.
              </p>
            </div>

            <div className="space-y-1.5">
              <Label className="text-[10px] font-medium tracking-[0.1em] text-[#8A8A98] uppercase">
                Opposition Club / Team Captain Email
              </Label>
              <Input
                value={f.oppositionCaptainEmail}
                onChange={(e) => set("oppositionCaptainEmail", e.target.value)}
                placeholder="opp.captain@example.com, club@example.com"
                className="bg-[#1A2120] border-[rgba(255,255,255,0.06)] focus:border-[#10B981] text-[#F1F0EE] rounded-lg"
              />
              <p className="text-[11px] text-[#6B7F78]">
                Multiple addresses supported. Separate with commas only.
              </p>
            </div>

            {/* Proposal Send & Send Mail Buttons */}
            <div className="sm:col-span-2 flex flex-wrap items-center justify-end gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={sendingProposal || sendingMail || submitting}
                onClick={handleProposalSend}
                className={cn(
                  "h-8 px-3 gap-1.5 text-xs font-semibold transition-colors",
                  sendingProposal
                    ? "border-white/10 bg-white/5 text-[#8FA89F] cursor-not-allowed opacity-80"
                    : "border-[#F59E0B]/40 text-[#F59E0B] hover:bg-[#F59E0B]/10 cursor-pointer"
                )}
                title="Send proposed fixture dates only to opposition captain email"
              >
                {sendingProposal ? (
                  <>
                    <Loader2 className="size-3.5 animate-spin" />
                    <span>Sending Proposal...</span>
                  </>
                ) : (
                  <>
                    <Send className="size-3.5" />
                    <span>
                      {proposalSent &&
                      lastProposalTargetKey ===
                        [
                          f.teamName.trim().toLowerCase(),
                          f.oppositionClub.trim().toLowerCase(),
                          f.oppositionCaptainEmail
                            .split(",")
                            .map((s) => s.trim())
                            .filter(Boolean)
                            .join(", ")
                            .toLowerCase(),
                        ].join("||")
                        ? "Resend Proposal"
                        : "Proposal Send"}
                    </span>
                  </>
                )}
              </Button>

              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={sendingMail || sendingProposal || submitting}
                onClick={handleSendMail}
                className={cn(
                  "h-8 px-3 gap-1.5 text-xs font-semibold transition-colors",
                  sendingMail
                    ? "border-white/10 bg-white/5 text-[#8FA89F] cursor-not-allowed opacity-80"
                    : "border-[#10B981]/30 text-[#10B981] hover:bg-[#10B981]/10 cursor-pointer"
                )}
                title="Send fixture details to captains"
              >
                {sendingMail ? (
                  <>
                    <Loader2 className="size-3.5 animate-spin" />
                    <span>Sending Mail...</span>
                  </>
                ) : (
                  <>
                    <Mail className="size-3.5" />
                    <span>Send Mail</span>
                  </>
                )}
              </Button>
            </div>
          </CardContent>
        </Card>

        <div className="flex items-center justify-end gap-3 pt-2">
          <Button
            type="button"
            variant="outline"
            className="border-white/10 hover:bg-white/5"
            onClick={() => navigate({ to: "/fixtures" })}
            disabled={submitting}
          >
            Cancel
          </Button>
          <Button
            type="submit"
            className="btn-premium-solid px-6"
            disabled={submitting}
          >
            {submitting ? "Creating..." : "Create Fixture"}
          </Button>
        </div>
      </form>
    </div>
  );
}

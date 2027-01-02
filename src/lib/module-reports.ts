import type {
  CreditRequest,
  Member,
  PlayInvitation,
  PlaySchedule,
  Training,
  TrainingDate,
  TrainingInvitation,
  User,
  Fixture,
  LeagueGroup,
} from "@/lib/types";
import type { ReportFilterValues } from "@/components/ReportDialog";
import {
  downloadReportCsv,
  downloadReportPdf,
  formatFilterSummary,
  formatReportDate,
  formatReportDateTime,
  inDateRange,
  type ReportColumn,
  type ReportRow,
} from "@/lib/report-export";
import { fmtMoney } from "@/lib/format";
import { useStore } from "@/lib/store";
function memberLabel(members: Member[], id?: string | null): string {
  if (!id) return "—";
  const m = members.find((x) => x.id === id);
  return m ? `${m.firstName} ${m.lastName}` : "—";
}

function optionLabel(
  options: Array<{ value: string; label: string }> | undefined,
  value: string,
): string {
  return options?.find((o) => o.value === value)?.label || value;
}

function summarize(
  values: ReportFilterValues,
  members: Member[],
  labels: {
    statusOptions?: Array<{ value: string; label: string }>;
    typeOptions?: Array<{ value: string; label: string }>;
    categoryOptions?: Array<{ value: string; label: string }>;
    statusLabel?: string;
    typeLabel?: string;
    categoryLabel?: string;
  } = {},
): string {
  return formatFilterSummary([
    {
      label: "Date",
      value:
        values.fromDate || values.toDate
          ? `${values.fromDate ? formatReportDate(values.fromDate) : "…"} – ${values.toDate ? formatReportDate(values.toDate) : "…"}`
          : "",
    },
    {
      label: "Member",
      value:
        values.memberId && values.memberId !== "all" ? memberLabel(members, values.memberId) : "",
      hideIf: ["all"],
    },
    {
      label: labels.statusLabel || "Status",
      value: optionLabel(labels.statusOptions, values.status),
      hideIf: ["all"],
    },
    {
      label: labels.typeLabel || "Type",
      value: optionLabel(labels.typeOptions, values.type),
      hideIf: ["all"],
    },
    {
      label: labels.categoryLabel || "Category",
      value: optionLabel(labels.categoryOptions, values.category),
      hideIf: ["all"],
    },
  ]);
}

function exportRows(
  title: string,
  filenamePrefix: string,
  columns: ReportColumn[],
  rows: ReportRow[],
  filterSummary: string,
  format: "csv" | "pdf",
  appName?: string,
) {
  const opts = {
    title,
    filenamePrefix,
    columns,
    rows,
    filterSummary,
    brand: { appName },
  };
  if (format === "csv") downloadReportCsv(opts);
  else downloadReportPdf(opts);
}

// ─── Members ───────────────────────────────────────────────────────────────

export const MEMBER_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "active", label: "Active" },
  { value: "disabled", label: "Disabled" },
  { value: "pending", label: "Pending" },
  { value: "rejected", label: "Rejected" },
];

export const MEMBER_REPORT_TYPE = [
  { value: "all", label: "All types" },
  { value: "adult", label: "Adult" },
  { value: "junior", label: "Junior" },
];

export const MEMBER_REPORT_CATEGORY = [
  { value: "all", label: "All categories" },
  { value: "membership", label: "Membership" },
  { value: "non-membership", label: "Non-membership" },
  { value: "league", label: "In group" },
  { value: "non-league", label: "Not in group" },
];

export function filterMembersForReport(
  members: Member[],
  users: User[],
  leagueMemberIds: Set<string>,
  filters: ReportFilterValues,
): Member[] {
  const userById = new Map(users.map((u) => [u.id, u]));
  return members.filter((m) => {
    if (filters.memberId && filters.memberId !== "all" && m.id !== filters.memberId) return false;
    if (filters.status !== "all" && m.status.toLowerCase() !== filters.status) return false;
    if (filters.type !== "all" && m.memberType.toLowerCase() !== filters.type) return false;
    if (filters.category === "membership" && !m.membership) return false;
    if (filters.category === "non-membership" && m.membership) return false;
    if (filters.category === "league" && !leagueMemberIds.has(m.id)) return false;
    if (filters.category === "non-league" && leagueMemberIds.has(m.id)) return false;
    const joined = m.userId ? userById.get(m.userId)?.createdAt : undefined;
    if (!inDateRange(joined, filters.fromDate, filters.toDate)) return false;
    return true;
  });
}

export function exportMembersReport(
  members: Member[],
  users: User[],
  leagueMemberIds: Set<string>,
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
) {
  const rows = filterMembersForReport(members, users, leagueMemberIds, filters).map((m) => {
    const user = users.find((u) => u.id === m.userId);
    return {
      name: `${m.firstName} ${m.lastName}`,
      email: m.email || "—",
      type: m.memberType,
      status: m.status,
      grade: m.grade || "—",
      biId: m.biMemberId || "—",
      membership: m.membership ? "Yes" : "No",
      league: leagueMemberIds.has(m.id) ? "Yes" : "No",
      balance: fmtMoney(m.credit || 0),
      joined: formatReportDate(user?.createdAt),
    };
  });
  exportRows(
    "Members Report",
    "members_report",
    [
      { key: "name", header: "Name", width: 36 },
      { key: "email", header: "Email", width: 42 },
      { key: "type", header: "Type", width: 18 },
      { key: "status", header: "Status", width: 20 },
      { key: "grade", header: "Grade", width: 16 },
      { key: "biId", header: "BI ID", width: 22 },
      { key: "membership", header: "Membership", width: 22 },
      { key: "league", header: "Group", width: 18 },
      { key: "balance", header: "Balance", width: 22, align: "right" },
      { key: "joined", header: "Joined", width: 24 },
    ],
    rows,
    summarize(filters, members, {
      statusOptions: MEMBER_REPORT_STATUS,
      typeOptions: MEMBER_REPORT_TYPE,
      categoryOptions: MEMBER_REPORT_CATEGORY,
      categoryLabel: "Category",
    }),
    format,
    appName,
  );
}

// ─── Play schedules ────────────────────────────────────────────────────────

export const SCHEDULE_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "open", label: "Open" },
  { value: "released", label: "Released" },
  { value: "rotated", label: "Rotated" },
  { value: "published", label: "Published" },
  { value: "closed", label: "Closed" },
  { value: "cancelled", label: "Cancelled" },
];

export const SCHEDULE_REPORT_TYPE = [
  { value: "all", label: "All types" },
  { value: "league", label: "Group match" },
  { value: "regular", label: "Regular play" },
];

export function filterSchedulesForReport(
  schedules: PlaySchedule[],
  invites: PlayInvitation[],
  filters: ReportFilterValues,
): PlaySchedule[] {
  return schedules.filter((sch) => {
    if (!inDateRange(sch.date, filters.fromDate, filters.toDate)) return false;
    if (filters.status !== "all" && sch.status !== filters.status) return false;
    if (filters.type === "league" && !sch.isLeagueMatch) return false;
    if (filters.type === "regular" && sch.isLeagueMatch) return false;
    if (filters.category !== "all" && sch.location !== filters.category) return false;
    if (filters.memberId && filters.memberId !== "all") {
      const linked = invites.some(
        (i) => i.scheduleId === sch.id && i.memberId === filters.memberId,
      );
      if (!linked) return false;
    }
    return true;
  });
}

function parseReportDateTimeMs(value: string | null | undefined): number {
  if (!value) return 0;
  const str = String(value).trim();
  const normalized = str.includes(" ") ? str.replace(" ", "T") : str;
  const time = new Date(normalized).getTime();
  if (!Number.isNaN(time)) return time;
  const fallback = new Date(str).getTime();
  return Number.isNaN(fallback) ? 0 : fallback;
}

export function exportSchedulesReport(
  schedules: PlaySchedule[],
  invites: PlayInvitation[],
  members: Member[],
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
  locationOptions?: Array<{ value: string; label: string }>,
) {
  const state = useStore.getState();
  const transactions = state.transactions;
  const leagueGroups = state.leagueGroups ?? [];
  const skipLeagueFeePositionNames = new Set(
    (state.playerPositionItems ?? []).filter((p) => p.skipLeagueFee).map((p) => p.name),
  );
  const memberSkipsLeagueFee = (sch: PlaySchedule, memberId: string): boolean => {
    if (
      !sch.isLeagueMatch ||
      !sch.leagueGroupIds?.length ||
      skipLeagueFeePositionNames.size === 0
    ) {
      return false;
    }
    for (const gid of sch.leagueGroupIds) {
      const group = leagueGroups.find((g) => g.id === gid);
      const pos = group?.memberPositions?.[memberId];
      if (pos && skipLeagueFeePositionNames.has(pos)) {
        return true;
      }
    }
    return false;
  };
  const filtered = filterSchedulesForReport(schedules, invites, filters);

  const sorted = [...filtered].sort((a, b) => {
    const diff = parseReportDateTimeMs(a.date) - parseReportDateTimeMs(b.date);
    if (diff !== 0) return diff;
    return (a.name || "").localeCompare(b.name || "") || (a.id || "").localeCompare(b.id || "");
  });

  const rows = sorted.map((sch) => {
    const acceptedInvites = invites.filter(
      (i) => i.scheduleId === sch.id && i.status === "accepted",
    );
    const acceptedCount = acceptedInvites.length;

    // Calculate Net Amount from UNIQUE accepted members
    const uniqueAcceptedMembers = new Set(acceptedInvites.map((i) => i.memberId));
    let netAmount = 0;

    for (const memberId of uniqueAcceptedMembers) {
      const member = members.find((m) => m.id === memberId);
      if (!member) continue;

      if (member.skipCreditConsumption) {
        continue;
      }

      const memberName = `${member.firstName} ${member.lastName}`;
      const descMatch = `Play session: ${sch.name} - ${memberName}`;
      const refundMatchEmDash = `Refund — cancelled play session: ${sch.name} - ${memberName}`;
      const refundMatchHyphen = `Refund - cancelled play session: ${sch.name} - ${memberName}`;

      const debits = transactions.filter((t) => t.type === "debit" && t.description === descMatch);
      const refunds = transactions.filter(
        (t) =>
          t.type === "refund" &&
          (t.description === refundMatchEmDash || t.description === refundMatchHyphen),
      );

      if (debits.length > 0) {
        const totalDebited = debits.reduce((sum, t) => sum + t.amount, 0);
        const totalRefunded = refunds.reduce((sum, t) => sum + t.amount, 0);
        netAmount += Math.max(0, totalDebited - totalRefunded);
      } else if (sch.status !== "cancelled" && !memberSkipsLeagueFee(sch, memberId)) {
        const baseFee = sch.sessionRate || 0;
        if (!member.applyDiscount) {
          netAmount += baseFee;
        } else {
          const type = member.memberType === "adult" ? "adult" : "junior";
          const percent =
            type === "adult" ? state.adultDiscountPercent : state.juniorDiscountPercent;
          const amount = type === "adult" ? state.adultDiscountAmount : state.juniorDiscountAmount;
          const mode = type === "adult" ? state.adultDiscountMode : state.juniorDiscountMode;

          let fee = baseFee;
          if (mode === "percent" && percent > 0) {
            fee = fee * (1 - Math.min(percent, 100) / 100);
          } else if (mode === "amount" && amount > 0) {
            fee = fee - amount;
          }
          netAmount += Math.max(0, fee);
        }
      }
    }

    return {
      name: sch.name,
      date: formatReportDateTime(sch.date),
      location: sch.location || "—",
      status: sch.status,
      type: sch.isLeagueMatch ? "Group" : "Regular",
      courts: sch.courts,
      players: `${acceptedCount}/${sch.players || 12}`,
      rate: fmtMoney(sch.sessionRate || 0),
      netAmount: fmtMoney(netAmount),
    };
  });
  exportRows(
    "Play Schedules Report",
    "play_schedules_report",
    [
      { key: "name", header: "Name", width: 40 },
      { key: "date", header: "Date", width: 40 },
      { key: "location", header: "Location", width: 32 },
      { key: "status", header: "Status", width: 22 },
      { key: "type", header: "Type", width: 20 },
      { key: "courts", header: "Courts", width: 16, align: "right" },
      { key: "players", header: "Players", width: 20, align: "right" },
      { key: "rate", header: "Session rate", width: 24, align: "right" },
      { key: "netAmount", header: "Net Amount", width: 24, align: "right" },
    ],
    rows,
    summarize(filters, members, {
      statusOptions: SCHEDULE_REPORT_STATUS,
      typeOptions: SCHEDULE_REPORT_TYPE,
      categoryOptions: locationOptions,
      categoryLabel: "Location",
    }),
    format,
    appName,
  );
}

// ─── Trainings ─────────────────────────────────────────────────────────────

export const TRAINING_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "created", label: "Draft" },
  { value: "open", label: "Open" },
  { value: "released", label: "Released" },
  { value: "closed", label: "Closed" },
  { value: "cancelled", label: "Cancelled" },
];

export const TRAINING_REPORT_TYPE = [
  { value: "all", label: "All types" },
  { value: "adult", label: "Adult" },
  { value: "junior", label: "Junior" },
];

export function filterTrainingsForReport(
  trainings: Training[],
  invites: TrainingInvitation[],
  filters: ReportFilterValues,
): Training[] {
  return trainings.filter((t) => {
    if (!inDateRange(t.startDate, filters.fromDate, filters.toDate)) return false;
    if (filters.status !== "all" && t.status !== filters.status) return false;
    if (filters.type !== "all" && (t.targetType || "adult") !== filters.type) return false;
    if (filters.category !== "all" && t.location !== filters.category) return false;
    if (filters.memberId && filters.memberId !== "all") {
      const linked = invites.some((i) => i.trainingId === t.id && i.memberId === filters.memberId);
      if (!linked) return false;
    }
    return true;
  });
}

export function exportTrainingsReport(
  trainings: Training[],
  invites: TrainingInvitation[],
  trainingDates: TrainingDate[],
  members: Member[],
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
  locationOptions?: Array<{ value: string; label: string }>,
) {
  const state = useStore.getState();
  const transactions = state.transactions;

  const filtered = filterTrainingsForReport(trainings, invites, filters);

  const compareTrainings = (a: Training, b: Training) => {
    const diff = parseReportDateTimeMs(a.startDate) - parseReportDateTimeMs(b.startDate);
    if (diff !== 0) return diff;
    const endDiff = parseReportDateTimeMs(a.endDate) - parseReportDateTimeMs(b.endDate);
    if (endDiff !== 0) return endDiff;
    return (a.name || "").localeCompare(b.name || "") || (a.id || "").localeCompare(b.id || "");
  };

  // Group sessions by training series (parentId || id) and month (matching Trainings list cards)
  const groupedMap = new Map<string, Training[]>();
  for (const t of filtered) {
    const d = new Date(t.startDate);
    const monthKey = Number.isNaN(d.getTime())
      ? "unknown"
      : `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
    const groupKey = `${t.parentId || t.id}::${monthKey}`;
    if (!groupedMap.has(groupKey)) groupedMap.set(groupKey, []);
    groupedMap.get(groupKey)!.push(t);
  }

  const orderedGroups = Array.from(groupedMap.values())
    .map((group) => [...group].sort(compareTrainings))
    .sort((ga, gb) => compareTrainings(ga[0], gb[0]));

  const rows = orderedGroups.flatMap((group) =>
    group.map((t, index) => {
      const isFirstInGroup = index === 0;
      const repWeeks = Math.max(1, Math.min(5, t.repeatWeeks || 3));
      const feePerWeek = (t.fees || 0) / repWeeks;

      const sessionAcceptedInvites = invites.filter(
        (i) => i.trainingId === t.id && i.status === "accepted",
      );
      const acceptedPlayerCount = new Set(sessionAcceptedInvites.map((i) => i.memberId)).size;

      let sessionRetained = 0;
      const memberInvitesMap = new Map<string, typeof invites>();
      for (const inv of sessionAcceptedInvites) {
        if (!memberInvitesMap.has(inv.memberId)) {
          memberInvitesMap.set(inv.memberId, []);
        }
        memberInvitesMap.get(inv.memberId)!.push(inv);
      }

      for (const [memberId, memberInvs] of memberInvitesMap.entries()) {
        const m = members.find((mb) => mb.id === memberId);
        if (!m || m.skipCreditConsumption) continue;

        let memberPaidForSession = 0;
        for (const inv of memberInvs) {
          if (inv.acceptedAmount !== undefined && inv.acceptedAmount !== null) {
            memberPaidForSession += inv.acceptedAmount;
          } else if (inv.acceptedPerSessionFee !== undefined && inv.acceptedPerSessionFee !== null) {
            memberPaidForSession += inv.acceptedPerSessionFee;
          } else if (inv.acceptedMonthlyFee && inv.acceptedRepeatWeeks) {
            memberPaidForSession += inv.acceptedMonthlyFee / inv.acceptedRepeatWeeks;
          } else {
            memberPaidForSession += feePerWeek;
          }
        }

        const memberName = `${m.firstName} ${m.lastName}`;
        const relevantRefunds = transactions.filter((txn) => {
          if (txn.type !== "refund") return false;
          if (!txn.description.includes(memberName)) return false;
          return Boolean(t.name) && txn.description.includes(t.name);
        });

        const memberRefundsForSession = relevantRefunds.reduce((sum, txn) => sum + txn.amount, 0);

        sessionRetained += Math.max(0, memberPaidForSession - memberRefundsForSession);
      }

      return {
        name: isFirstInGroup ? t.name : "",
        start: formatReportDateTime(t.startDate),
        end: formatReportDateTime(t.endDate),
        coach: isFirstInGroup ? t.coach || "—" : "",
        location: isFirstInGroup ? t.location || "—" : "",
        type: isFirstInGroup ? t.targetType || "adult" : "",
        status: isFirstInGroup ? t.status : "",
        slots: isFirstInGroup ? t.slots || 0 : "",
        fees: isFirstInGroup ? fmtMoney(t.fees || 0) : "",
        acceptedPlayerCount,
        feesPerWeek: fmtMoney(feePerWeek),
        netAmount: fmtMoney(sessionRetained),
      };
    }),
  );
  exportRows(
    "Trainings Report",
    "trainings_report",
    [
      { key: "name", header: "Program", width: 35 },
      { key: "fees", header: "Training Fees", width: 20, align: "right" },
      { key: "coach", header: "Coach", width: 25 },
      { key: "location", header: "Location", width: 30 },
      { key: "type", header: "Type", width: 15 },
      { key: "status", header: "Status", width: 17 },
      { key: "slots", header: "Total Capacity", width: 18, align: "right" },
      { key: "start", header: "Start", width: 30 },
      { key: "acceptedPlayerCount", header: "Accepted Player Count", width: 28, align: "right" },
      { key: "feesPerWeek", header: "Fees Per Week", width: 24, align: "right" },
      { key: "netAmount", header: "Net Amount", width: 24, align: "right" },
    ],
    rows,
    summarize(filters, members, {
      statusOptions: TRAINING_REPORT_STATUS,
      typeOptions: TRAINING_REPORT_TYPE,
      categoryOptions: locationOptions,
      categoryLabel: "Location",
    }),
    format,
    appName,
  );
}

// ─── Wallet (credit requests) ──────────────────────────────────────────────

export const WALLET_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "created", label: "Pending" },
  { value: "approved", label: "Approved" },
  { value: "rejected", label: "Rejected" },
];

export const WALLET_REPORT_TYPE = [
  { value: "all", label: "All types" },
  { value: "credit", label: "Credit" },
  { value: "debit", label: "Debit" },
  { value: "refund", label: "Refund" },
];

export const WALLET_REPORT_CATEGORY = [
  { value: "all", label: "All categories" },
  { value: "pending", label: "Awaiting approval" },
  { value: "completed", label: "Completed" },
  { value: "rejected", label: "Rejected" },
];

export function filterWalletForReport(
  requests: CreditRequest[],
  filters: ReportFilterValues,
): CreditRequest[] {
  return requests.filter((r) => {
    if (!inDateRange(r.date || r.createdAt, filters.fromDate, filters.toDate)) return false;
    if (filters.memberId && filters.memberId !== "all" && r.memberId !== filters.memberId) {
      return false;
    }
    if (filters.status !== "all" && r.status !== filters.status) return false;
    const entryType = r.type || "credit";
    if (filters.type !== "all" && entryType !== filters.type) return false;
    if (filters.category === "pending" && r.status !== "created") return false;
    if (filters.category === "completed" && r.status !== "approved") return false;
    if (filters.category === "rejected" && r.status !== "rejected") return false;
    return true;
  });
}

export function exportWalletReport(
  requests: CreditRequest[],
  members: Member[],
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
) {
  const filtered = filterWalletForReport(requests, filters);
  const rows = filtered.map((r) => ({
    date: formatReportDate(r.date || r.createdAt),
    member: memberLabel(members, r.memberId),
    type: r.type || "credit",
    status: r.status === "created" ? "pending" : r.status,
    amount: fmtMoney(r.amount),
    reason: r.reason || "—",
  }));
  exportRows(
    "Wallet Report",
    "wallet_report",
    [
      { key: "date", header: "Date", width: 28 },
      { key: "member", header: "Member", width: 40 },
      { key: "type", header: "Type", width: 20 },
      { key: "status", header: "Status", width: 22 },
      { key: "amount", header: "Amount", width: 24, align: "right" },
      { key: "reason", header: "Reason", width: 50 },
    ],
    rows,
    summarize(filters, members, {
      statusOptions: WALLET_REPORT_STATUS,
      typeOptions: WALLET_REPORT_TYPE,
      categoryOptions: WALLET_REPORT_CATEGORY,
    }),
    format,
    appName,
  );
}

// ─── Approvals ─────────────────────────────────────────────────────────────

export type ApprovalReportRow = {
  date: string;
  kind: "member" | "junior" | "credit";
  name: string;
  type: string;
  status: string;
  detail: string;
  amount: string;
  /** Linked member id when known (juniors / credit requests). */
  memberId?: string;
  /** Linked user id for member registration requests. */
  userId?: string;
};

export const APPROVAL_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "pending", label: "Pending" },
  { value: "approved", label: "Approved" },
  { value: "rejected", label: "Rejected" },
];

export const APPROVAL_REPORT_TYPE = [
  { value: "all", label: "All types" },
  { value: "member", label: "Member request" },
  { value: "junior", label: "Junior request" },
  { value: "credit", label: "Credit request" },
];

export const APPROVAL_REPORT_CATEGORY = [
  { value: "all", label: "All categories" },
  { value: "adult", label: "Adult" },
  { value: "junior", label: "Junior" },
  { value: "credit", label: "Credit" },
  { value: "debit", label: "Debit" },
  { value: "refund", label: "Refund" },
];

function mapUserStatus(status: User["status"]): "pending" | "approved" | "rejected" {
  if (status === "created") return "pending";
  if (status === "rejected") return "rejected";
  return "approved";
}

function mapMemberStatus(status: Member["status"]): "pending" | "approved" | "rejected" | "other" {
  if (status === "pending") return "pending";
  if (status === "rejected") return "rejected";
  if (status === "active") return "approved";
  return "other";
}

function mapCreditStatus(status: CreditRequest["status"]): "pending" | "approved" | "rejected" {
  if (status === "created") return "pending";
  if (status === "rejected") return "rejected";
  return "approved";
}

export function buildApprovalReportRows(
  users: User[],
  members: Member[],
  creditRequests: CreditRequest[],
): ApprovalReportRow[] {
  const rows: ApprovalReportRow[] = [];

  for (const u of users.filter((x) => x.role === "member")) {
    // Registration approvals are for portal accounts awaiting review
    rows.push({
      date: u.createdAt || "",
      kind: "member",
      name: `${u.firstName} ${u.lastName}`,
      type: u.role,
      status: mapUserStatus(u.status),
      detail: u.email || u.mobile || "—",
      amount: "—",
      userId: u.id,
      memberId: members.find((m) => m.userId === u.id && m.memberType === "adult")?.id,
    });
  }

  for (const m of members.filter((x) => x.memberType === "junior")) {
    const mapped = mapMemberStatus(m.status);
    if (mapped === "other") continue;
    const parent = m.parentMemberId ? memberLabel(members, m.parentMemberId) : "—";
    rows.push({
      date: "",
      kind: "junior",
      name: `${m.firstName} ${m.lastName}`,
      type: "junior",
      status: mapped,
      detail: `Parent: ${parent}`,
      amount: "—",
      memberId: m.id,
    });
  }

  for (const r of creditRequests.filter((c) => (c.type || "credit") === "credit")) {
    rows.push({
      date: r.createdAt || r.date || "",
      kind: "credit",
      name: memberLabel(members, r.memberId),
      type: r.type || "credit",
      status: mapCreditStatus(r.status),
      detail: r.reason || "Credit top-up",
      amount: fmtMoney(r.amount),
      memberId: r.memberId || undefined,
    });
  }

  return rows;
}

export function filterApprovalsForReport(
  rows: ApprovalReportRow[],
  filters: ReportFilterValues,
  members: Member[],
): ApprovalReportRow[] {
  const target =
    filters.memberId && filters.memberId !== "all"
      ? members.find((m) => m.id === filters.memberId)
      : undefined;

  return rows.filter((row) => {
    if (!inDateRange(row.date || undefined, filters.fromDate, filters.toDate)) return false;
    if (filters.status !== "all" && row.status !== filters.status) return false;
    if (filters.type !== "all" && row.kind !== filters.type) return false;
    if (filters.category !== "all") {
      if (filters.category === "adult" && row.kind !== "member") return false;
      if (filters.category === "junior" && row.kind !== "junior") return false;
      if (
        ["credit", "debit", "refund"].includes(filters.category) &&
        row.type !== filters.category
      ) {
        return false;
      }
    }
    if (target) {
      const matchesSelf = row.memberId === target.id;
      const matchesUser = Boolean(target.userId && row.userId === target.userId);
      const matchesParent =
        row.kind === "junior" &&
        members.some(
          (j) =>
            j.id === row.memberId && (j.parentMemberId === target.id || j.userId === target.userId),
        );
      if (!matchesSelf && !matchesUser && !matchesParent) return false;
    }
    return true;
  });
}

export function exportApprovalsReport(
  rows: ApprovalReportRow[],
  members: Member[],
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
) {
  const filtered = filterApprovalsForReport(rows, filters, members);
  const exportBody = filtered.map((r) => ({
    date: formatReportDate(r.date || undefined),
    kind:
      r.kind === "member"
        ? "Member request"
        : r.kind === "junior"
          ? "Junior request"
          : "Credit request",
    name: r.name,
    type: r.type,
    status: r.status,
    detail: r.detail,
    amount: r.amount,
  }));
  exportRows(
    "Approvals Report",
    "approvals_report",
    [
      { key: "date", header: "Date", width: 26 },
      { key: "kind", header: "Request", width: 32 },
      { key: "name", header: "Name", width: 36 },
      { key: "type", header: "Type", width: 18 },
      { key: "status", header: "Status", width: 20 },
      { key: "detail", header: "Detail", width: 44 },
      { key: "amount", header: "Amount", width: 22, align: "right" },
    ],
    exportBody,
    summarize(filters, members, {
      statusOptions: APPROVAL_REPORT_STATUS,
      typeOptions: APPROVAL_REPORT_TYPE,
      categoryOptions: APPROVAL_REPORT_CATEGORY,
    }),
    format,
    appName,
  );
}

// ─── Fixtures ──────────────────────────────────────────────────────────────

function normalizeFixtureStatus(status?: string): string {
  if (!status) return "Created";
  if (status === "Opened" || status.toLowerCase() === "opened") return "Created";
  if (status === "In Progress" || status.toLowerCase() === "in progress" || status.toLowerCase() === "in_progress") return "Scheduled";
  if (status === "Closed" || status.toLowerCase() === "closed") return "Completed";
  return status;
}

export const FIXTURE_REPORT_STATUS = [
  { value: "all", label: "All statuses" },
  { value: "Created", label: "Created" },
  { value: "Accepted", label: "Accepted" },
  { value: "Scheduled", label: "Scheduled" },
  { value: "Confirmed", label: "Confirmed" },
  { value: "Completed", label: "Completed" },
];

export function filterFixturesForReport(
  fixtures: Fixture[],
  filters: ReportFilterValues,
): Fixture[] {
  return fixtures.filter((f) => {
    if (!inDateRange(f.date, filters.fromDate, filters.toDate)) return false;
    if (filters.status !== "all" && normalizeFixtureStatus(f.status) !== filters.status) return false;
    if (filters.type !== "all" && f.matchType !== filters.type) return false;
    if (filters.category !== "all" && f.leagueGroupId !== filters.category) return false;
    return true;
  });
}

export function exportFixturesReport(
  fixtures: Fixture[],
  groups: LeagueGroup[],
  filters: ReportFilterValues,
  format: "csv" | "pdf",
  appName?: string,
  matchTypeOptions?: Array<{ value: string; label: string }>,
  groupOptions?: Array<{ value: string; label: string }>,
) {
  const filtered = filterFixturesForReport(fixtures, filters);

  const sorted = [...filtered].sort((a, b) => {
    const diff = parseReportDateTimeMs(a.date) - parseReportDateTimeMs(b.date);
    if (diff !== 0) return diff;
    return (a.name || "").localeCompare(b.name || "") || (a.id || "").localeCompare(b.id || "");
  });

  const rows = sorted.map((fix) => {
    const grp = groups.find((g) => g.id === fix.leagueGroupId);
    return {
      name: fix.name,
      date: formatReportDateTime(fix.date),
      group: fix.leagueGroupName || grp?.name || "—",
      matchType: fix.matchType,
      venueType: fix.venueType,
      clubLocation: fix.clubLocation || "—",
      oppositionClub: fix.oppositionClub,
      teamName: fix.teamName,
      grade: fix.grade,
      status: normalizeFixtureStatus(fix.status),
    };
  });

  exportRows(
    "Fixtures Report",
    "fixtures_report",
    [
      { key: "name", header: "Fixture Name", width: 36 },
      { key: "date", header: "Date & Time", width: 30 },
      { key: "group", header: "Group", width: 24 },
      { key: "matchType", header: "Match Type", width: 20 },
      { key: "venueType", header: "Venue Type", width: 18 },
      { key: "clubLocation", header: "Club Location", width: 22 },
      { key: "oppositionClub", header: "Opposition Club", width: 28 },
      { key: "teamName", header: "Team Name", width: 22 },
      { key: "grade", header: "Grade", width: 16 },
      { key: "status", header: "Status", width: 18 },
    ],
    rows,
    summarize(filters, [], {
      statusOptions: FIXTURE_REPORT_STATUS,
      typeOptions: matchTypeOptions,
      typeLabel: "Match Type",
      categoryOptions: groupOptions,
      categoryLabel: "Group",
    }),
    format,
    appName,
  );
}


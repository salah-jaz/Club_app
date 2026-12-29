import { createFileRoute, Navigate } from "@tanstack/react-router";
import { useCallback, useEffect, useState } from "react";
import { useCurrentUser, useStore } from "@/lib/store";
import { useCanModule } from "@/lib/permissions";
import { api, getBaseUrl } from "@/lib/api";
import { PageHeader } from "@/components/PageHeader";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import {
  BarChart3,
  Calendar,
  CalendarDays,
  Clock,
  FileSpreadsheet,
  FileText,
  GraduationCap,
  Receipt,
  RefreshCw,
  TrendingDown,
  TrendingUp,
  Wallet,
} from "lucide-react";
import { toast } from "sonner";
import {
  downloadMonthlyReportPdf,
  formatReportCurrency,
  type MonthlyReportData,
} from "@/lib/monthly-report-pdf";
import { cn } from "@/lib/utils";

export const Route = createFileRoute("/_authenticated/reports")({
  component: ReportsPage,
});

function currentYearMonth(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}`;
}

function formatMonthOption(ym: string): string {
  const match = ym.match(/^(\d{4})-(\d{2})$/);
  if (!match) return ym;
  const d = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, 1, 12, 0, 0));
  return d.toLocaleDateString("en-US", { month: "long", year: "numeric", timeZone: "UTC" });
}

function formatShortMonth(ym: string): string {
  const match = ym.match(/^(\d{4})-(\d{2})$/);
  if (!match) return ym;
  const d = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, 1, 12, 0, 0));
  return d.toLocaleDateString("en-US", { month: "short", year: "2-digit", timeZone: "UTC" });
}

function ReportStatusBadge({ status }: { status: string }) {
  const normalized = (status || "").toLowerCase();
  const styles =
    normalized === "closed" || normalized === "completed" || normalized === "finished"
      ? "bg-slate-500/10 text-slate-300 [.light_&]:text-slate-600 border-slate-500/20"
      : normalized === "released" || normalized === "published" || normalized === "open"
        ? "bg-emerald-500/10 text-emerald-300 [.light_&]:text-emerald-700 border-emerald-500/20"
        : normalized === "cancelled"
          ? "bg-rose-500/10 text-rose-300 [.light_&]:text-rose-700 border-rose-500/20"
          : "bg-amber-500/10 text-amber-300 [.light_&]:text-amber-700 border-amber-500/20";

  return (
    <span
      className={cn(
        "inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium capitalize leading-none whitespace-nowrap",
        styles,
      )}
    >
      {status || "—"}
    </span>
  );
}

export function ReportsPage() {
  const currentUser = useCurrentUser();
  const activeRole = useStore((s) => s.activeRole) || currentUser?.role;
  const appName = useStore((s) => s.appName);
  const appLogoText = useStore((s) => s.appLogoText);
  const appLogoBase64 = useStore((s) => s.appLogoBase64);
  const canReports = useCanModule("reports");

  const [selectedMonth, setSelectedMonth] = useState<string>(currentYearMonth);
  const [report, setReport] = useState<MonthlyReportData | null>(null);
  const [loading, setLoading] = useState<boolean>(false);
  const [downloadingExcel, setDownloadingExcel] = useState<boolean>(false);
  const [downloadingPdf, setDownloadingPdf] = useState<boolean>(false);

  const fetchReport = useCallback(async (month: string) => {
    setLoading(true);
    try {
      const data = await api.get<MonthlyReportData>(
        `/reports/monthly?month=${encodeURIComponent(month)}`,
      );
      setReport(data);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : "Failed to load overall report.";
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (activeRole === "admin" && canReports) {
      void fetchReport(selectedMonth);
    }
  }, [selectedMonth, activeRole, canReports, fetchReport]);

  if (!currentUser) return null;
  if (activeRole !== "admin" || !canReports) {
    return <Navigate to="/dashboard" />;
  }

  const symbol = report?.currencySymbol || "€";
  const currencyLabel = report?.currencyLabel || "Euro";
  const money = (value: number) => formatReportCurrency(value, symbol);
  const reportTitle =
    report?.reportName || `Overall Report for ${formatMonthOption(selectedMonth)}`;

  const handleDownloadExcel = async () => {
    setDownloadingExcel(true);
    try {
      const token = localStorage.getItem("clubapp_token");
      const url = `${getBaseUrl()}/reports/monthly/excel?month=${encodeURIComponent(selectedMonth)}`;
      const res = await fetch(url, {
        headers: {
          Authorization: `Bearer ${token}`,
        },
      });
      if (!res.ok) {
        let message = "Failed to download Excel report.";
        try {
          const json = await res.json();
          if (json?.message) message = json.message;
        } catch {
          // ignore non-JSON body
        }
        throw new Error(message);
      }
      const blob = await res.blob();
      const dlUrl = window.URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = dlUrl;
      a.download = `overall_report_${selectedMonth}.xlsx`;
      document.body.appendChild(a);
      a.click();
      window.URL.revokeObjectURL(dlUrl);
      document.body.removeChild(a);
      toast.success(`Excel report downloaded (${formatMonthOption(selectedMonth)})`);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : "Failed to download Excel report.";
      toast.error(msg);
    } finally {
      setDownloadingExcel(false);
    }
  };

  const handleDownloadPdf = async () => {
    setDownloadingPdf(true);
    try {
      const fresh = await api.get<MonthlyReportData>(
        `/reports/monthly?month=${encodeURIComponent(selectedMonth)}`,
      );
      setReport(fresh);
      await downloadMonthlyReportPdf(fresh, { appName, appLogoText, appLogoBase64 });
      toast.success(`PDF report downloaded (${fresh.monthFullLabel || fresh.monthLabel})`);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : "Failed to download PDF report.";
      toast.error(msg);
    } finally {
      setDownloadingPdf(false);
    }
  };

  const trainings = report?.trainings ?? [];
  const playSessions = report?.playSessions ?? [];
  const expenses = report?.expenses ?? [];
  const totals = report?.totals ?? {
    trainingTotal: 0,
    playSessionTotal: 0,
    totalIncome: 0,
    expenseTotal: 0,
    balance: 0,
  };
  const availableMonths = report?.availableMonths ?? [];
  const isProfit = totals.balance >= 0;

  return (
    <div className="space-y-5 min-w-0 w-full max-w-full">
      <PageHeader
        title="Overall Report"
        description="Dynamic monthly summary of trainings, play sessions, expenses, and net balance."
        actions={
          <div className="flex items-center gap-2 flex-wrap">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void fetchReport(selectedMonth)}
              disabled={loading}
              className="h-9 px-3 text-xs border-border bg-background hover:bg-muted text-foreground cursor-pointer"
            >
              <RefreshCw className={cn("size-3.5 mr-1.5", loading && "animate-spin")} />
              Refresh
            </Button>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void handleDownloadExcel()}
              disabled={downloadingExcel || loading}
              className="h-9 px-3.5 text-xs font-semibold border-emerald-500/40 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 [.light_&]:text-emerald-700 cursor-pointer"
            >
              <FileSpreadsheet className="size-3.5 mr-1.5" />
              {downloadingExcel ? "Exporting..." : "Download Excel"}
            </Button>
            <Button
              type="button"
              size="sm"
              onClick={() => void handleDownloadPdf()}
              disabled={downloadingPdf || loading}
              className="h-9 px-3.5 text-xs font-semibold bg-primary hover:bg-primary/90 text-primary-foreground cursor-pointer shadow-xs"
            >
              <FileText className="size-3.5 mr-1.5" />
              {downloadingPdf ? "Exporting..." : "Download PDF"}
            </Button>
          </div>
        }
      />

      {/* Month Picker Bar */}
      <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl">
        <CardContent className="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className="size-9 rounded-lg bg-primary/10 border border-primary/20 flex items-center justify-center text-primary shrink-0">
              <Calendar className="size-4.5" />
            </div>
            <div>
              <div className="text-sm font-semibold text-foreground">Select Report Month</div>
              <div className="text-xs text-muted-foreground">
                Figures update live from trainings, play schedules, and expenses on every refresh
                and download.
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2.5 flex-wrap">
            {availableMonths.length > 0 && (
              <Select
                value={availableMonths.includes(selectedMonth) ? selectedMonth : ""}
                onValueChange={(val) => {
                  if (val) setSelectedMonth(val);
                }}
              >
                <SelectTrigger
                  aria-label="Quick select month"
                  className="h-9 w-[170px] bg-background border-border text-xs cursor-pointer"
                >
                  <SelectValue placeholder="Active months" />
                </SelectTrigger>
                <SelectContent>
                  {availableMonths.map((ym) => (
                    <SelectItem key={ym} value={ym} className="text-xs cursor-pointer">
                      {formatMonthOption(ym)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
            <Input
              type="month"
              aria-label="Report month"
              value={selectedMonth}
              onChange={(e) => {
                if (e.target.value) setSelectedMonth(e.target.value);
              }}
              className="h-9 w-[160px] bg-background border-border text-xs cursor-pointer"
            />
          </div>
        </CardContent>
      </Card>

      {/* Summary KPI Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
        <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl p-4">
          <div className="flex items-center justify-between text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
            <span>Total 1 · Trainings</span>
            <GraduationCap className="size-3.5 text-orange-500" />
          </div>
          <div className="text-lg font-bold text-foreground mt-1.5 tabular-nums">
            {money(totals.trainingTotal)}
          </div>
          <div className="text-[11px] text-muted-foreground mt-0.5">
            {trainings.length} monthly training{trainings.length === 1 ? "" : "s"}
          </div>
        </Card>

        <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl p-4">
          <div className="flex items-center justify-between text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
            <span>Total 2 · Play</span>
            <CalendarDays className="size-3.5 text-sky-500" />
          </div>
          <div className="text-lg font-bold text-foreground mt-1.5 tabular-nums">
            {money(totals.playSessionTotal)}
          </div>
          <div className="text-[11px] text-muted-foreground mt-0.5">
            {playSessions.length} play session{playSessions.length === 1 ? "" : "s"}
          </div>
        </Card>

        <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl p-4">
          <div className="flex items-center justify-between text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
            <span>Income (1 + 2)</span>
            <Wallet className="size-3.5 text-indigo-500" />
          </div>
          <div className="text-lg font-bold text-foreground mt-1.5 tabular-nums">
            {money(totals.totalIncome)}
          </div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Trainings + Play Sessions</div>
        </Card>

        <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl p-4">
          <div className="flex items-center justify-between text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
            <span>Total Expense</span>
            <Receipt className="size-3.5 text-amber-500" />
          </div>
          <div className="text-lg font-bold text-foreground mt-1.5 tabular-nums">
            {money(totals.expenseTotal)}
          </div>
          <div className="text-[11px] text-muted-foreground mt-0.5">
            {expenses.length} expense item{expenses.length === 1 ? "" : "s"}
          </div>
        </Card>

        <Card
          className={cn(
            "border shadow-xs rounded-xl p-4",
            isProfit
              ? "bg-emerald-500/10 border-emerald-500/30"
              : "bg-rose-500/10 border-rose-500/30",
          )}
        >
          <div className="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wider">
            <span
              className={
                isProfit
                  ? "text-emerald-300 [.light_&]:text-emerald-700"
                  : "text-rose-300 [.light_&]:text-rose-700"
              }
            >
              Balance (Profit)
            </span>
            {isProfit ? (
              <TrendingUp className="size-3.5 text-emerald-400 [.light_&]:text-emerald-600" />
            ) : (
              <TrendingDown className="size-3.5 text-rose-400 [.light_&]:text-rose-600" />
            )}
          </div>
          <div
            className={cn(
              "text-lg font-bold mt-1.5 tabular-nums",
              isProfit
                ? "text-emerald-300 [.light_&]:text-emerald-700"
                : "text-rose-300 [.light_&]:text-rose-700",
            )}
          >
            {money(totals.balance)}
          </div>
          <div className="text-[11px] text-muted-foreground mt-0.5">Income − Expense</div>
        </Card>
      </div>

      {/* Neat Overall Report Preview */}
      <Card className="bg-card text-card-foreground border border-border shadow-xs rounded-xl overflow-hidden">
        {/* Clean Document Header */}
        <div className="px-5 py-4 border-b border-border bg-muted/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <div className="size-9 rounded-lg bg-primary/10 border border-primary/20 flex items-center justify-center text-primary shrink-0">
              <BarChart3 className="size-4.5" />
            </div>
            <div className="min-w-0">
              <div className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                Report Name
              </div>
              <h2 className="text-base font-bold text-foreground truncate">{reportTitle}</h2>
            </div>
          </div>

          <div className="flex items-center gap-2 flex-wrap">
            <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-3 py-1 text-xs font-semibold text-foreground">
              <Calendar className="size-3 text-muted-foreground" />
              {report?.shortMonthLabel || formatShortMonth(selectedMonth)}
            </span>
            <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-3 py-1 text-xs text-muted-foreground">
              <Clock className="size-3" />
              Created Date:{" "}
              <span className="font-medium text-foreground">{report?.createdDate || "—"}</span>
            </span>
          </div>
        </div>

        <CardContent className="p-4 sm:p-5">
          {loading && !report ? (
            <div className="py-16 flex flex-col items-center justify-center gap-2 text-muted-foreground text-xs">
              <RefreshCw className="size-5 animate-spin text-primary" />
              <span>Loading overall report...</span>
            </div>
          ) : (
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
              {/* LEFT COLUMN: Trainings + Play Sessions + Total (1 + 2) */}
              <div className="lg:col-span-7 space-y-5 min-w-0">
                {/* Trainings Section */}
                <div className="rounded-xl border border-border overflow-hidden bg-background">
                  <div className="overflow-x-auto">
                    <table className="w-full text-xs sm:text-[13px] border-collapse">
                      <thead>
                        <tr className="bg-orange-500/15 [.light_&]:bg-orange-500/12 border-b border-border text-foreground">
                          <th className="px-4 py-2.5 text-left font-semibold">
                            <span className="inline-flex items-center gap-1.5">
                              <GraduationCap className="size-3.5 text-orange-400 [.light_&]:text-orange-600" />
                              Trainings
                            </span>
                          </th>
                          <th className="px-3 py-2.5 text-center font-semibold w-[110px]">
                            Status
                          </th>
                          <th className="px-4 py-2.5 text-right font-semibold w-[130px]">
                            {currencyLabel}
                          </th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border/60">
                        {trainings.length === 0 ? (
                          <tr>
                            <td
                              colSpan={3}
                              className="px-4 py-5 text-center italic text-muted-foreground text-xs"
                            >
                              No trainings for this month
                            </td>
                          </tr>
                        ) : (
                          trainings.map((t) => (
                            <tr key={t.id} className="hover:bg-muted/40 transition-colors">
                              <td className="px-4 py-2.5 font-medium text-foreground">{t.name}</td>
                              <td className="px-3 py-2.5 text-center">
                                <ReportStatusBadge status={t.status} />
                              </td>
                              <td className="px-4 py-2.5 text-right font-medium text-foreground tabular-nums">
                                {money(t.amount)}
                              </td>
                            </tr>
                          ))
                        )}
                      </tbody>
                      <tfoot>
                        <tr className="bg-slate-800/70 [.light_&]:bg-slate-100 border-t border-border font-bold text-foreground">
                          <td className="px-4 py-2.5">Total 1</td>
                          <td className="px-3 py-2.5" />
                          <td className="px-4 py-2.5 text-right tabular-nums">
                            {money(totals.trainingTotal)}
                          </td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </div>

                {/* Play Session Section */}
                <div className="rounded-xl border border-border overflow-hidden bg-background">
                  <div className="overflow-x-auto">
                    <table className="w-full text-xs sm:text-[13px] border-collapse">
                      <thead>
                        <tr className="bg-orange-500/15 [.light_&]:bg-orange-500/12 border-b border-border text-foreground">
                          <th className="px-4 py-2.5 text-left font-semibold">
                            <span className="inline-flex items-center gap-1.5">
                              <CalendarDays className="size-3.5 text-orange-400 [.light_&]:text-orange-600" />
                              Play Session
                            </span>
                          </th>
                          <th className="px-3 py-2.5 text-center font-semibold w-[110px]">
                            Status
                          </th>
                          <th className="px-4 py-2.5 text-right font-semibold w-[130px]">
                            {currencyLabel}
                          </th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border/60">
                        {playSessions.length === 0 ? (
                          <tr>
                            <td
                              colSpan={3}
                              className="px-4 py-5 text-center italic text-muted-foreground text-xs"
                            >
                              No play sessions for this month
                            </td>
                          </tr>
                        ) : (
                          playSessions.map((p) => (
                            <tr key={p.id} className="hover:bg-muted/40 transition-colors">
                              <td className="px-4 py-2.5 font-medium text-foreground">{p.name}</td>
                              <td className="px-3 py-2.5 text-center">
                                <ReportStatusBadge status={p.status} />
                              </td>
                              <td className="px-4 py-2.5 text-right font-medium text-foreground tabular-nums">
                                {money(p.amount)}
                              </td>
                            </tr>
                          ))
                        )}
                      </tbody>
                      <tfoot>
                        <tr className="bg-slate-800/70 [.light_&]:bg-slate-100 border-t border-border font-bold text-foreground">
                          <td className="px-4 py-2.5">Total 2</td>
                          <td className="px-3 py-2.5" />
                          <td className="px-4 py-2.5 text-right tabular-nums">
                            {money(totals.playSessionTotal)}
                          </td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </div>

                {/* Combined Total (Total 1 + Total 2) */}
                <div className="rounded-xl border border-slate-700 [.light_&]:border-slate-300/80 bg-slate-800/80 [.light_&]:bg-slate-100 px-4 py-3 flex items-center justify-between gap-4">
                  <span className="text-sm font-bold text-foreground">
                    Total (Total 1 + Total 2)
                  </span>
                  <span className="text-base font-bold text-foreground tabular-nums">
                    {money(totals.totalIncome)}
                  </span>
                </div>
              </div>

              {/* RIGHT COLUMN: Expenses + Balance (Profit) */}
              <div className="lg:col-span-5 space-y-5 min-w-0">
                {/* Expense Section */}
                <div className="rounded-xl border border-border overflow-hidden bg-background">
                  <div className="overflow-x-auto">
                    <table className="w-full text-xs sm:text-[13px] border-collapse">
                      <thead>
                        <tr className="bg-orange-500/15 [.light_&]:bg-orange-500/12 border-b border-border text-foreground">
                          <th className="px-4 py-2.5 text-left font-semibold">
                            <span className="inline-flex items-center gap-1.5">
                              <Receipt className="size-3.5 text-orange-400 [.light_&]:text-orange-600" />
                              Expense
                            </span>
                          </th>
                          <th className="px-4 py-2.5 text-right font-semibold w-[130px]">
                            {currencyLabel}
                          </th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border/60">
                        {expenses.length === 0 ? (
                          <tr>
                            <td
                              colSpan={2}
                              className="px-4 py-5 text-center italic text-muted-foreground text-xs"
                            >
                              No expenses for this month
                            </td>
                          </tr>
                        ) : (
                          expenses.map((e) => (
                            <tr key={e.id} className="hover:bg-muted/40 transition-colors">
                              <td className="px-4 py-2.5 text-foreground">{e.name}</td>
                              <td className="px-4 py-2.5 text-right font-medium text-foreground tabular-nums">
                                {money(e.amount)}
                              </td>
                            </tr>
                          ))
                        )}
                      </tbody>
                      <tfoot>
                        <tr className="bg-slate-800/70 [.light_&]:bg-slate-100 border-t border-border font-bold text-foreground">
                          <td className="px-4 py-2.5">Total</td>
                          <td className="px-4 py-2.5 text-right tabular-nums">
                            {money(totals.expenseTotal)}
                          </td>
                        </tr>
                      </tfoot>
                    </table>
                  </div>
                </div>

                {/* Net Balance / Profit Summary */}
                <div
                  className={cn(
                    "rounded-xl border overflow-hidden",
                    isProfit
                      ? "border-emerald-500/35 bg-emerald-500/[0.06]"
                      : "border-rose-500/35 bg-rose-500/[0.06]",
                  )}
                >
                  <div className="px-4 py-3.5 space-y-2 text-xs sm:text-[13px] border-b border-border/60">
                    <div className="flex items-center justify-between text-muted-foreground">
                      <span>Total Income (Total 1 + Total 2)</span>
                      <span className="font-medium text-foreground tabular-nums">
                        {money(totals.totalIncome)}
                      </span>
                    </div>
                    <div className="flex items-center justify-between text-muted-foreground">
                      <span>Less: Total Expense</span>
                      <span className="font-medium text-foreground tabular-nums">
                        − {money(totals.expenseTotal)}
                      </span>
                    </div>
                  </div>
                  <div
                    className={cn(
                      "px-4 py-3.5 flex items-center justify-between gap-4",
                      isProfit
                        ? "bg-emerald-500/15 text-emerald-200 [.light_&]:text-emerald-800"
                        : "bg-rose-500/15 text-rose-200 [.light_&]:text-rose-800",
                    )}
                  >
                    <div className="flex items-center gap-2 font-bold text-sm">
                      {isProfit ? (
                        <TrendingUp className="size-4 shrink-0" />
                      ) : (
                        <TrendingDown className="size-4 shrink-0" />
                      )}
                      <span>Balance</span>
                    </div>
                    <span className="text-lg font-bold tabular-nums">{money(totals.balance)}</span>
                  </div>
                </div>
              </div>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

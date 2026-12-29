import { jsPDF } from "jspdf";
import autoTable, { type RowInput } from "jspdf-autotable";

export interface MonthlyReportTrainingRow {
  id: string;
  parentId: string;
  name: string;
  status: string;
  startDate: string;
  weeksCount: number;
  amount: number;
  collected: number;
  refunded: number;
}

export interface MonthlyReportPlayRow {
  id: string;
  name: string;
  status: string;
  date: string;
  isLeagueMatch: boolean;
  amount: number;
  collected: number;
  refunded: number;
}

export interface MonthlyReportExpenseRow {
  id: string;
  name: string;
  date: string;
  amount: number;
}

export interface MonthlyReportTotals {
  trainingTotal: number;
  playSessionTotal: number;
  totalIncome: number;
  expenseTotal: number;
  balance: number;
}

export interface MonthlyReportData {
  month: string;
  monthLabel: string;
  monthFullLabel: string;
  shortMonthLabel: string;
  reportName: string;
  createdDate: string;
  createdAtIso: string;
  timezone: string;
  clubName: string;
  currencySymbol: string;
  currencyLabel: string;
  trainings: MonthlyReportTrainingRow[];
  playSessions: MonthlyReportPlayRow[];
  expenses: MonthlyReportExpenseRow[];
  totals: MonthlyReportTotals;
  availableMonths: string[];
}

export function formatReportCurrency(amount: number, symbol = "€"): string {
  const num = Number.isFinite(amount) ? amount : 0;
  const isNeg = num < 0;
  const formatted = Math.abs(num).toLocaleString("en-IE", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  return `${isNeg ? "-" : ""}${symbol} ${formatted}`;
}

function capitalize(str: string): string {
  if (!str) return "";
  return str.charAt(0).toUpperCase() + str.slice(1);
}

/**
 * Download Overall Report as a clean PDF matching the reference layout:
 * - Header: Report Name | Overall Report for <Mon YYYY>
 * - Meta: <Mon-YY> | Created Date | <sysdate>
 * - Left: Trainings (Status, Currency) -> Total 1 -> Play Session (Status, Currency) -> Total 2 -> Total (Total 1 + Total 2)
 * - Right: Expense (Currency) -> Total -> Balance (soft green if >= 0, soft red if < 0)
 */
export function downloadMonthlyReportPdf(report: MonthlyReportData) {
  const doc = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });
  const pageW = doc.internal.pageSize.getWidth();
  const pageH = doc.internal.pageSize.getHeight();
  const marginX = 12;

  const headerBg: [number, number, number] = [248, 250, 252]; // #F8FAFC
  const peach: [number, number, number] = [252, 228, 214]; // #FCE4D6
  const blueTotal: [number, number, number] = [226, 232, 240]; // #E2E8F0
  const greenBalance: [number, number, number] = [220, 252, 231]; // #DCFCE7
  const greenText: [number, number, number] = [22, 101, 52]; // #166534
  const redBalance: [number, number, number] = [254, 226, 226]; // #FEE2E2
  const redText: [number, number, number] = [153, 27, 27]; // #991B1B
  const ink: [number, number, number] = [15, 23, 42]; // #0F172A
  const muted: [number, number, number] = [71, 85, 105]; // #475569
  const borderLight: [number, number, number] = [203, 213, 225]; // #CBD5E1
  const noBorder = {
    lineWidth: 0,
    fillColor: [255, 255, 255] as [number, number, number],
  };

  const symbol = report.currencySymbol || "€";
  const currencyLabel = report.currencyLabel || "Euro";
  const money = (v: number) => formatReportCurrency(v, symbol);
  const reportTitle = report.reportName || `Overall Report for ${report.monthLabel}`;

  // Subtle club header
  doc.setTextColor(...muted);
  doc.setFont("helvetica", "normal");
  doc.setFontSize(8.5);
  doc.text(report.clubName || "Club", marginX, 11);
  doc.text(`Generated: ${report.createdDate}`, pageW - marginX, 11, { align: "right" });

  const body: RowInput[] = [];

  // Row 1: Report Name | Overall Report for <Mon YYYY>
  body.push([
    {
      content: "Report Name",
      colSpan: 2,
      styles: {
        fillColor: headerBg,
        fontStyle: "bold",
        fontSize: 10.5,
        halign: "left",
        textColor: ink,
        cellPadding: { top: 3, right: 3, bottom: 3, left: 3 },
      },
    },
    {
      content: reportTitle,
      colSpan: 3,
      styles: {
        fillColor: headerBg,
        fontStyle: "bold",
        fontSize: 11.5,
        halign: "center",
        textColor: ink,
        cellPadding: { top: 3, right: 3, bottom: 3, left: 3 },
      },
    },
  ]);

  // Row 2: blank | Dec-26 | Created Date | <sysdate>
  body.push([
    { content: "", colSpan: 2, styles: { fillColor: headerBg } },
    {
      content: report.shortMonthLabel,
      styles: { fillColor: headerBg, fontStyle: "bold", halign: "right", textColor: ink },
    },
    {
      content: "Created Date",
      styles: { fillColor: headerBg, halign: "left", textColor: muted },
    },
    {
      content: report.createdDate,
      styles: { fillColor: headerBg, halign: "left", textColor: ink },
    },
  ]);

  // Row 3: Section headers
  body.push([
    {
      content: "Trainings",
      styles: { fillColor: peach, fontStyle: "bold", halign: "left", textColor: ink },
    },
    {
      content: "Status",
      styles: { fillColor: peach, fontStyle: "bold", halign: "center", textColor: ink },
    },
    {
      content: currencyLabel,
      styles: { fillColor: peach, fontStyle: "bold", halign: "right", textColor: ink },
    },
    {
      content: "Expense",
      styles: { fillColor: peach, fontStyle: "bold", halign: "left", textColor: ink },
    },
    {
      content: currencyLabel,
      styles: { fillColor: peach, fontStyle: "bold", halign: "right", textColor: ink },
    },
  ]);

  // Top rows: Trainings on left, Expenses on right
  const topRows = Math.max(report.trainings.length, report.expenses.length, 1);
  for (let i = 0; i < topRows; i++) {
    const t = report.trainings[i];
    const e = report.expenses[i];
    body.push([
      {
        content: t ? t.name : i === 0 && report.trainings.length === 0 ? "No trainings" : "",
        styles: {
          halign: "left",
          textColor: t ? ink : muted,
          fontStyle: t ? "normal" : "italic",
        },
      },
      {
        content: t ? capitalize(t.status) : "",
        styles: { halign: "center", textColor: muted },
      },
      { content: t ? money(t.amount) : "", styles: { halign: "right", textColor: ink } },
      {
        content: e ? e.name : i === 0 && report.expenses.length === 0 ? "No expenses" : "",
        styles: {
          halign: "left",
          textColor: e ? ink : muted,
          fontStyle: e ? "normal" : "italic",
        },
      },
      { content: e ? money(e.amount) : "", styles: { halign: "right", textColor: ink } },
    ]);
  }

  // Total 1 + Expense Total
  body.push([
    {
      content: "Total 1",
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "left", textColor: ink },
    },
    { content: "", styles: { fillColor: blueTotal } },
    {
      content: money(report.totals.trainingTotal),
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "right", textColor: ink },
    },
    {
      content: "Total",
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "left", textColor: ink },
    },
    {
      content: money(report.totals.expenseTotal),
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "right", textColor: ink },
    },
  ]);

  // Play Session header (right cells borderless for clean look)
  body.push([
    {
      content: "Play Session",
      styles: { fillColor: peach, fontStyle: "bold", halign: "left", textColor: ink },
    },
    {
      content: "Status",
      styles: { fillColor: peach, fontStyle: "bold", halign: "center", textColor: ink },
    },
    {
      content: currencyLabel,
      styles: { fillColor: peach, fontStyle: "bold", halign: "right", textColor: ink },
    },
    { content: "", styles: noBorder },
    { content: "", styles: noBorder },
  ]);

  // Play Session rows
  const playRows = Math.max(report.playSessions.length, 1);
  for (let i = 0; i < playRows; i++) {
    const p = report.playSessions[i];
    body.push([
      {
        content: p
          ? p.name
          : i === 0 && report.playSessions.length === 0
            ? "No play sessions"
            : "",
        styles: {
          halign: "left",
          textColor: p ? ink : muted,
          fontStyle: p ? "normal" : "italic",
        },
      },
      {
        content: p ? capitalize(p.status) : "",
        styles: { halign: "center", textColor: muted },
      },
      { content: p ? money(p.amount) : "", styles: { halign: "right", textColor: ink } },
      { content: "", styles: noBorder },
      { content: "", styles: noBorder },
    ]);
  }

  // Total 2 row
  body.push([
    {
      content: "Total 2",
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "left", textColor: ink },
    },
    { content: "", styles: { fillColor: blueTotal } },
    {
      content: money(report.totals.playSessionTotal),
      styles: { fillColor: blueTotal, fontStyle: "bold", halign: "right", textColor: ink },
    },
    { content: "", styles: noBorder },
    { content: "", styles: noBorder },
  ]);

  // Clean borderless spacer row
  body.push([
    { content: "", colSpan: 5, styles: { ...noBorder, cellPadding: 1.5 } },
  ]);

  // Grand Total + Balance (Profit)
  const isProfit = report.totals.balance >= 0;
  const balFill = isProfit ? greenBalance : redBalance;
  const balTextColor = isProfit ? greenText : redText;

  body.push([
    {
      content: "Total (Total 1 + Total 2)",
      styles: {
        fillColor: blueTotal,
        fontStyle: "bold",
        halign: "left",
        textColor: ink,
        cellPadding: { top: 2.8, right: 3, bottom: 2.8, left: 3 },
      },
    },
    { content: "", styles: { fillColor: blueTotal } },
    {
      content: money(report.totals.totalIncome),
      styles: {
        fillColor: blueTotal,
        fontStyle: "bold",
        halign: "right",
        textColor: ink,
        cellPadding: { top: 2.8, right: 3, bottom: 2.8, left: 3 },
      },
    },
    {
      content: "Balance",
      styles: {
        fillColor: balFill,
        fontStyle: "bold",
        halign: "left",
        textColor: balTextColor,
        cellPadding: { top: 2.8, right: 3, bottom: 2.8, left: 3 },
      },
    },
    {
      content: money(report.totals.balance),
      styles: {
        fillColor: balFill,
        fontStyle: "bold",
        halign: "right",
        textColor: balTextColor,
        cellPadding: { top: 2.8, right: 3, bottom: 2.8, left: 3 },
      },
    },
  ]);

  const tableWidth = pageW - marginX * 2;
  autoTable(doc, {
    startY: 15,
    body,
    theme: "grid",
    styles: {
      fontSize: 8.5,
      cellPadding: { top: 2.2, right: 2.8, bottom: 2.2, left: 2.8 },
      textColor: ink,
      lineColor: borderLight,
      lineWidth: 0.25,
      valign: "middle",
    },
    columnStyles: {
      0: { cellWidth: tableWidth * 0.34 },
      1: { cellWidth: tableWidth * 0.1 },
      2: { cellWidth: tableWidth * 0.14 },
      3: { cellWidth: tableWidth * 0.28 },
      4: { cellWidth: tableWidth * 0.14 },
    },
    margin: { left: marginX, right: marginX, bottom: 14 },
    didDrawPage: (data) => {
      doc.setDrawColor(226, 232, 240);
      doc.setLineWidth(0.3);
      doc.line(marginX, pageH - 10, pageW - marginX, pageH - 10);
      doc.setFontSize(8);
      doc.setTextColor(...muted);
      doc.text(`${report.clubName || "Club"} · ${reportTitle}`, marginX, pageH - 5);
      doc.text(`Page ${data.pageNumber}`, pageW - marginX, pageH - 5, { align: "right" });
    },
  });

  const safeMonth = report.month.replace(/[^0-9-]/g, "");
  doc.save(`overall_report_${safeMonth}.pdf`);
}

"use client";

import * as React from "react";
import { Calendar as CalendarIcon, Clock, ChevronDown } from "lucide-react";
import { format } from "date-fns";

import { cn } from "@/lib/utils";
import { parseScheduleDateTime } from "@/lib/format";
import { Button } from "@/components/ui/button";
import { Calendar } from "@/components/ui/calendar";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";

export interface DateTimePickerProps {
  value?: string; // Expects "YYYY-MM-DDTHH:mm" format or ISO string
  onChange: (value: string) => void;
  placeholder?: string;
  className?: string;
  disabled?: boolean;
  /** Earliest selectable date/time (`YYYY-MM-DDTHH:mm`). Past dates/times are blocked. */
  minDateTime?: string;
  /** When true, hides the time selection pane and displays a date-only picker. */
  hideTime?: boolean;
  /** Optional list of allowed JS day-of-week numbers (0 = Sun .. 6 = Sat). When non-empty, other days are disabled. */
  allowedDays?: number[];
  /** Optional resolver returning default `{ hour, minute }` (24-hour) when a date is picked with `hideTime`. */
  getDefaultTimeForDate?: (date: Date) => { hour: number; minute: number } | undefined;
}

function startOfDay(date: Date): Date {
  const d = new Date(date);
  d.setHours(0, 0, 0, 0);
  return d;
}

function clampToMinDateTime(value: string, minDateTime?: string): string {
  if (!minDateTime) return value;
  const valueMs = Date.parse(value);
  const minMs = Date.parse(minDateTime);
  if (!Number.isFinite(valueMs) || !Number.isFinite(minMs) || valueMs >= minMs) {
    return value;
  }
  return minDateTime;
}

const QUICK_PRESETS = [
  { label: "09:00 AM", h: 9, m: 0, p: "AM" as const },
  { label: "10:00 AM", h: 10, m: 0, p: "AM" as const },
  { label: "12:00 PM", h: 12, m: 0, p: "PM" as const },
  { label: "06:00 PM", h: 6, m: 0, p: "PM" as const },
  { label: "07:00 PM", h: 7, m: 0, p: "PM" as const },
  { label: "08:00 PM", h: 8, m: 0, p: "PM" as const },
];

export function DateTimePicker({
  value,
  onChange,
  placeholder = "Select Date & Time",
  className,
  disabled = false,
  minDateTime,
  hideTime = false,
  allowedDays,
  getDefaultTimeForDate,
}: DateTimePickerProps) {
  const [open, setOpen] = React.useState(false);

  // Parse existing value or fallback to null
  const parsedDate = React.useMemo(() => {
    if (!value) return null;
    const match = String(value).trim().match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})/);
    if (match) {
      const year = parseInt(match[1], 10);
      const month = parseInt(match[2], 10) - 1;
      const day = parseInt(match[3], 10);
      const hour = parseInt(match[4], 10);
      const minute = parseInt(match[5], 10);
      return new Date(year, month, day, hour, minute);
    }
    const d = new Date(value);
    return Number.isNaN(d.getTime()) ? null : d;
  }, [value]);

  const selectedDate = parsedDate ?? undefined;

  const minDate = React.useMemo(() => {
    if (!minDateTime) return undefined;
    const d = new Date(minDateTime);
    return Number.isNaN(d.getTime()) ? undefined : d;
  }, [minDateTime]);

  const disabledMatcher = React.useMemo(() => {
    const hasMin = Boolean(minDate);
    const hasAllowed = Array.isArray(allowedDays) && allowedDays.length > 0;
    if (!hasMin && !hasAllowed) return undefined;
    const minStart = minDate ? startOfDay(minDate) : undefined;
    const allowedSet = hasAllowed ? new Set(allowedDays) : undefined;
    return (date: Date) => {
      if (minStart && startOfDay(date) < minStart) return true;
      if (allowedSet && !allowedSet.has(date.getDay())) return true;
      return false;
    };
  }, [minDate, allowedDays]);

  // Extract initial 12-hour state
  const currentHour24 = parsedDate ? parsedDate.getHours() : 19; // Default 7 PM
  const currentMinutes = parsedDate ? parsedDate.getMinutes() : 0;

  const initialAmPm: "AM" | "PM" = currentHour24 >= 12 ? "PM" : "AM";
  let initialHour12 = currentHour24 % 12;
  if (initialHour12 === 0) initialHour12 = 12;

  const [hour12, setHour12] = React.useState<number>(initialHour12);
  const [minute, setMinute] = React.useState<number>(currentMinutes);
  const [ampm, setAmPm] = React.useState<"AM" | "PM">(initialAmPm);

  // Keep local time controls in sync when `value` prop changes
  React.useEffect(() => {
    if (parsedDate) {
      const h24 = parsedDate.getHours();
      const m = parsedDate.getMinutes();
      setAmPm(h24 >= 12 ? "PM" : "AM");
      let h12 = h24 % 12;
      if (h12 === 0) h12 = 12;
      setHour12(h12);
      setMinute(m);
    }
  }, [parsedDate]);

  // Helper to compute ISO/datetime-local string "YYYY-MM-DDTHH:mm"
  const emitValue = (baseDate: Date | null, h12: number, min: number, period: "AM" | "PM") => {
    const targetDate = baseDate ?? new Date();

    let h24 = h12 % 12;
    if (period === "PM") h24 += 12;

    const year = targetDate.getFullYear();
    const month = String(targetDate.getMonth() + 1).padStart(2, "0");
    const day = String(targetDate.getDate()).padStart(2, "0");
    const hours = String(h24).padStart(2, "0");
    const minutes = String(min).padStart(2, "0");

    const formatted = clampToMinDateTime(
      `${year}-${month}-${day}T${hours}:${minutes}`,
      minDateTime,
    );
    onChange(formatted);
  };

  const handleDateSelect = (date: Date | undefined) => {
    if (!date) return;
    if (Array.isArray(allowedDays) && allowedDays.length > 0 && !allowedDays.includes(date.getDay())) {
      return;
    }
    if (hideTime) {
      const resolved = getDefaultTimeForDate?.(date);
      const h24 = resolved ? resolved.hour : 19;
      const min = resolved ? resolved.minute : 0;
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, "0");
      const day = String(date.getDate()).padStart(2, "0");
      const hours = String(h24).padStart(2, "0");
      const minutes = String(min).padStart(2, "0");
      const formatted = clampToMinDateTime(
        `${year}-${month}-${day}T${hours}:${minutes}`,
        minDateTime,
      );
      onChange(formatted);
      setOpen(false);
      return;
    }
    emitValue(date, hour12, minute, ampm);
  };

  const handleHourChange = (newHourStr: string) => {
    const h = parseInt(newHourStr, 10);
    setHour12(h);
    emitValue(selectedDate ?? new Date(), h, minute, ampm);
  };

  const handleMinuteChange = (newMinStr: string) => {
    const m = parseInt(newMinStr, 10);
    setMinute(m);
    emitValue(selectedDate ?? new Date(), hour12, m, ampm);
  };

  const handleAmPmChange = (period: "AM" | "PM") => {
    setAmPm(period);
    emitValue(selectedDate ?? new Date(), hour12, minute, period);
  };

  const handleQuickTimeSelect = (h12: number, min: number, period: "AM" | "PM") => {
    setHour12(h12);
    setMinute(min);
    setAmPm(period);
    emitValue(selectedDate ?? new Date(), h12, min, period);
  };

  // Format trigger label
  const triggerLabel = React.useMemo(() => {
    if (!value) return placeholder;
    const parsed = parseScheduleDateTime(value);
    if (hideTime) {
      if (parsed) {
        return `${parsed.day.slice(0, 3)}, ${parsed.date}`;
      }
      if (!parsedDate) return placeholder;
      try {
        return format(parsedDate, "EEE, d MMM yyyy");
      } catch {
        return placeholder;
      }
    }
    if (parsed) {
      return `${parsed.day.slice(0, 3)}, ${parsed.date} · ${parsed.time}`;
    }
    if (!parsedDate) return placeholder;
    try {
      return format(parsedDate, "EEE, d MMM yyyy · hh:mm a");
    } catch {
      return placeholder;
    }
  }, [value, parsedDate, placeholder, hideTime]);

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          type="button"
          disabled={disabled}
          variant="outline"
          className={cn(
            "w-full justify-start text-left font-normal bg-[#1A2120] border-[rgba(255,255,255,0.06)] hover:border-[#10B981] hover:bg-[#1A2120] text-[#F1F0EE] rounded-lg h-10 px-3 transition-colors",
            !value && "text-[#8A8A98]",
            className,
          )}
        >
          <CalendarIcon className="mr-2 h-4 w-4 text-[#34D399] shrink-0" />
          <span className="truncate">{triggerLabel}</span>
        </Button>
      </PopoverTrigger>
      <PopoverContent
        align="start"
        sideOffset={6}
        className="w-auto p-3 bg-popover text-popover-foreground border border-border shadow-2xl rounded-xl max-w-[95vw] sm:max-w-none opacity-100"
      >
        {/* Compact Header Summary Bar */}
        <div className="flex items-center justify-between pb-2 mb-2.5 border-b border-border px-1">
          <div className="flex items-center gap-2">
            <CalendarIcon className="w-3.5 h-3.5 text-primary" />
            <span className="text-xs font-semibold text-foreground">
              {selectedDate ? format(selectedDate, "EEE, d MMM yyyy") : "Select Date"}
            </span>
          </div>
          {!hideTime && (
            <div className="flex items-center gap-1.5 bg-muted px-2 py-0.5 rounded-md border border-border">
              <Clock className="w-3 h-3 text-primary" />
              <span className="text-xs font-mono font-bold text-primary">
                {String(hour12).padStart(2, "0")}:{String(minute).padStart(2, "0")} {ampm}
              </span>
            </div>
          )}
        </div>

        {/* Dual-Pane Layout: Calendar (Left) & Time Controls (Right) */}
        <div className="flex flex-col sm:flex-row gap-3 items-stretch">
          {/* Calendar Pane */}
          <div className="rounded-lg border border-border bg-card p-1 flex items-center justify-center">
            <Calendar
              mode="single"
              selected={selectedDate}
              onSelect={handleDateSelect}
              disabled={disabledMatcher}
              initialFocus
              className="p-1 bg-card text-foreground [--cell-size:1.75rem]"
            />
          </div>

          {/* Time & Presets Controls Pane */}
          {!hideTime && (
            <div className="flex flex-col justify-between rounded-lg border border-border bg-card p-3 sm:w-[220px] space-y-3">
              {/* Time Pickers */}
              <div className="space-y-2">
                <label className="text-[10px] font-bold text-primary uppercase tracking-wider block">
                  Time (12-Hour)
                </label>

                <div className="grid grid-cols-3 gap-1.5">
                  {/* Hour */}
                  <div className="space-y-1">
                    <span className="text-[10px] font-semibold text-muted-foreground block text-center uppercase tracking-wide">
                      Hour
                    </span>
                    <div className="relative">
                      <select
                        value={String(hour12)}
                        onChange={(e) => handleHourChange(e.target.value)}
                        className="w-full bg-background border border-border text-foreground h-8 text-xs pl-2 pr-6 font-mono rounded-md appearance-none hover:border-ring focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-colors cursor-pointer"
                      >
                        {Array.from({ length: 12 }, (_, i) => i + 1).map((h) => (
                          <option
                            key={h}
                            value={String(h)}
                            className="bg-popover text-foreground font-mono"
                          >
                            {String(h).padStart(2, "0")}
                          </option>
                        ))}
                      </select>
                      <ChevronDown className="w-3 h-3 text-muted-foreground absolute right-1.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    </div>
                  </div>

                  {/* Minute */}
                  <div className="space-y-1">
                    <span className="text-[10px] font-semibold text-muted-foreground block text-center uppercase tracking-wide">
                      Min
                    </span>
                    <div className="relative">
                      <select
                        value={String(minute)}
                        onChange={(e) => handleMinuteChange(e.target.value)}
                        className="w-full bg-background border border-border text-foreground h-8 text-xs pl-2 pr-6 font-mono rounded-md appearance-none hover:border-ring focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-colors cursor-pointer"
                      >
                        {Array.from({ length: 12 }, (_, i) => i * 5).map((m) => (
                          <option
                            key={m}
                            value={String(m)}
                            className="bg-popover text-foreground font-mono"
                          >
                            {String(m).padStart(2, "0")}
                          </option>
                        ))}
                      </select>
                      <ChevronDown className="w-3 h-3 text-muted-foreground absolute right-1.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    </div>
                  </div>

                  {/* AM/PM Toggle */}
                  <div className="space-y-1">
                    <span className="text-[10px] font-semibold text-muted-foreground block text-center uppercase tracking-wide">
                      Period
                    </span>
                    <div className="grid grid-cols-2 p-0.5 bg-background border border-border rounded-md h-8 items-center">
                      <button
                        type="button"
                        onClick={() => handleAmPmChange("AM")}
                        className={cn(
                          "h-full text-[10px] font-bold rounded transition-all cursor-pointer flex items-center justify-center",
                          ampm === "AM"
                            ? "bg-primary text-primary-foreground shadow-sm"
                            : "text-muted-foreground hover:text-foreground",
                        )}
                      >
                        AM
                      </button>
                      <button
                        type="button"
                        onClick={() => handleAmPmChange("PM")}
                        className={cn(
                          "h-full text-[10px] font-bold rounded transition-all cursor-pointer flex items-center justify-center",
                          ampm === "PM"
                            ? "bg-primary text-primary-foreground shadow-sm"
                            : "text-muted-foreground hover:text-foreground",
                        )}
                      >
                        PM
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              {/* Quick Presets */}
              <div className="space-y-1.5">
                <span className="text-[10px] font-semibold text-muted-foreground uppercase tracking-wider block">
                  Quick Presets
                </span>
                <div className="grid grid-cols-2 gap-1.5">
                  {QUICK_PRESETS.map((preset) => (
                    <button
                      key={preset.label}
                      type="button"
                      onClick={() => handleQuickTimeSelect(preset.h, preset.m, preset.p)}
                      className={cn(
                        "py-1 px-1.5 text-[10px] rounded-md border transition-all cursor-pointer font-mono text-center truncate font-medium",
                        hour12 === preset.h && minute === preset.m && ampm === preset.p
                          ? "border-primary bg-primary/15 text-primary font-bold shadow-xs"
                          : "border-border bg-background text-foreground/80 hover:border-ring hover:text-foreground",
                      )}
                    >
                      {preset.label}
                    </button>
                  ))}
                </div>
              </div>

              {/* Done Action Button */}
              <Button
                type="button"
                size="sm"
                onClick={() => setOpen(false)}
                className="w-full h-8 text-xs font-bold bg-primary hover:bg-primary/90 text-primary-foreground cursor-pointer mt-auto rounded-md shadow-xs active:scale-[0.98] transition-all"
              >
                Done
              </Button>
            </div>
          )}
        </div>
      </PopoverContent>
    </Popover>
  );
}

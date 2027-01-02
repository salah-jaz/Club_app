import { useEffect, useId, useMemo, useRef, useState } from "react";
import { Check, ChevronDown, Loader2, Pencil, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { Input } from "@/components/ui/input";

export interface AwayTeamItem {
  id: number;
  name: string;
}

function parseCsvList(raw: string): string[] {
  return raw
    .split(",")
    .map((part) => part.trim())
    .filter(Boolean);
}

function formatCsvList(list: string[]): string {
  return list.join(", ");
}

type AwayTeamComboboxProps = {
  items: AwayTeamItem[];
  value: string;
  onValueChange: (value: string) => void;
  onEditItem?: (item: AwayTeamItem) => void;
  onDeleteItem?: (item: AwayTeamItem) => Promise<void> | void;
  deletingId?: number | null;
  loading?: boolean;
  error?: boolean;
  placeholder?: string;
  id?: string;
};

/**
 * In-dialog textable, searchable multi-select combobox (comma-separated values, no body portal).
 * Matches ExpenseCategoryCombobox UX and keeps pointer-events/focus working inside Radix Dialog.
 */
export function AwayTeamCombobox({
  items,
  value,
  onValueChange,
  onEditItem,
  onDeleteItem,
  deletingId = null,
  loading = false,
  error = false,
  placeholder = "Search or select away teams (comma-separated)…",
  id,
}: AwayTeamComboboxProps) {
  const listboxId = useId();
  const autoInputId = useId();
  const inputId = id ?? autoInputId;

  const [open, setOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState("");
  const rootRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const selectedValues = useMemo(() => parseCsvList(value), [value]);
  const selectedLowerSet = useMemo(
    () => new Set(selectedValues.map((v) => v.toLowerCase())),
    [selectedValues],
  );

  const filtered = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return items;
    return items.filter((item) => item.name.toLowerCase().includes(q));
  }, [items, searchQuery]);

  const toggleItem = (name: string) => {
    const targetLower = name.toLowerCase();
    const rawParts = value.split(",").map((part) => part.trim());
    // If user typed a trailing partial search token, drop it before toggling so no fragment remains
    if (searchQuery.trim() && rawParts.length > 0) {
      const last = rawParts[rawParts.length - 1];
      if (last.toLowerCase() === searchQuery.trim().toLowerCase() && !items.some((i) => i.name.toLowerCase() === last.toLowerCase())) {
        rawParts.pop();
      }
    }
    const currentList = rawParts.filter(Boolean);
    const exists = currentList.some((v) => v.toLowerCase() === targetLower);
    const nextList = exists
      ? currentList.filter((v) => v.toLowerCase() !== targetLower)
      : [...currentList, name];
    onValueChange(formatCsvList(nextList));
    setSearchQuery("");
    setOpen(true);
    inputRef.current?.focus();
  };

  useEffect(() => {
    if (!open) return;

    const onPointerDown = (e: PointerEvent) => {
      const target = e.target as Node | null;
      if (!target) return;
      if (rootRef.current?.contains(target)) return;
      setOpen(false);
      setSearchQuery("");
    };

    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key !== "Escape") return;
      e.preventDefault();
      e.stopPropagation();
      setOpen(false);
      setSearchQuery("");
    };

    document.addEventListener("pointerdown", onPointerDown, true);
    document.addEventListener("keydown", onKeyDown, true);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown, true);
      document.removeEventListener("keydown", onKeyDown, true);
    };
  }, [open]);

  return (
    <div ref={rootRef} className="relative">
      <div className="relative">
        <Input
          ref={inputRef}
          id={inputId}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-controls={listboxId}
          aria-autocomplete="list"
          autoComplete="off"
          value={value}
          placeholder={placeholder}
          onFocus={() => {
            setSearchQuery("");
            setOpen(true);
          }}
          onClick={() => {
            if (!open) {
              setSearchQuery("");
              setOpen(true);
            }
          }}
          onChange={(e) => {
            const next = e.target.value;
            onValueChange(next);
            const lastToken = next.split(",").pop()?.trim() ?? "";
            setSearchQuery(selectedLowerSet.has(lastToken.toLowerCase()) ? "" : lastToken);
            setOpen(true);
          }}
          className={cn(
            "bg-[#0C0F0E] border-[rgba(255,255,255,0.06)] text-[#F1F0EE] h-[38px] pr-9",
            error && "border-[#EF4444] focus-visible:ring-[#EF4444]",
          )}
        />
        <button
          type="button"
          tabIndex={-1}
          aria-label="Toggle away team dropdown"
          onClick={() => {
            setOpen((prev) => {
              const next = !prev;
              if (next) {
                setSearchQuery("");
                inputRef.current?.focus();
              } else {
                setSearchQuery("");
              }
              return next;
            });
          }}
          className="absolute right-1.5 top-1/2 -translate-y-1/2 size-7 grid place-items-center rounded text-[#8A8A98] hover:text-[#F1F0EE] cursor-pointer"
        >
          <ChevronDown className={cn("size-4 transition-transform", open && "rotate-180")} />
        </button>
      </div>

      {open && (
        <div
          id={listboxId}
          role="listbox"
          aria-multiselectable="true"
          className="absolute left-0 right-0 top-full mt-1.5 z-50 rounded-md border border-[rgba(255,255,255,0.10)] bg-[#1A2120] text-[#F1F0EE] shadow-xl overflow-hidden"
        >
          <div className="max-h-56 overflow-y-auto p-1">
            {loading ? (
              <div className="flex items-center justify-center gap-2 py-4 text-xs text-[#8A8A98]">
                <Loader2 className="size-3.5 animate-spin" />
                <span>Loading away teams…</span>
              </div>
            ) : items.length === 0 ? (
              <div className="px-3 py-3 text-xs text-[#8A8A98] text-center">
                No away teams created yet. Click + to add one.
              </div>
            ) : filtered.length === 0 ? (
              <div className="px-3 py-3 text-xs text-[#8A8A98] text-center">
                No matching away teams.
              </div>
            ) : (
              filtered.map((item) => {
                const isSelected = selectedLowerSet.has(item.name.toLowerCase());
                const isDeleting = deletingId === item.id;
                return (
                  <div
                    key={item.id}
                    role="option"
                    aria-selected={isSelected}
                    onMouseDown={(e) => e.preventDefault()}
                    onClick={() => toggleItem(item.name)}
                    className={cn(
                      "flex items-center justify-between gap-2 px-2.5 py-2 rounded text-sm cursor-pointer transition-colors",
                      isSelected
                        ? "bg-[#10B981]/15 text-[#F1F0EE]"
                        : "hover:bg-[rgba(255,255,255,0.06)] text-[#F1F0EE]",
                    )}
                  >
                    <div className="flex items-center gap-2 min-w-0 flex-1">
                      <Check
                        className={cn(
                          "size-3.5 shrink-0 text-[#10B981]",
                          isSelected ? "opacity-100" : "opacity-0",
                        )}
                      />
                      <span className="truncate">{item.name}</span>
                    </div>
                    {(onEditItem || onDeleteItem) && (
                      <div className="flex items-center gap-0.5 shrink-0">
                        {onEditItem && (
                          <button
                            type="button"
                            disabled={isDeleting}
                            title={`Edit ${item.name}`}
                            aria-label={`Edit ${item.name}`}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={(e) => {
                              e.preventDefault();
                              e.stopPropagation();
                              setOpen(false);
                              setSearchQuery("");
                              onEditItem(item);
                            }}
                            className="p-1 rounded text-[#8A8A98] hover:text-[#10B981] hover:bg-[#10B981]/10 transition-colors cursor-pointer shrink-0 disabled:opacity-50"
                          >
                            <Pencil className="size-3.5" />
                          </button>
                        )}
                        {onDeleteItem && (
                          <button
                            type="button"
                            disabled={isDeleting}
                            title={`Delete ${item.name}`}
                            aria-label={`Delete ${item.name}`}
                            onClick={(e) => {
                              e.preventDefault();
                              e.stopPropagation();
                              void onDeleteItem(item);
                            }}
                            className="p-1 rounded text-[#8A8A98] hover:text-[#EF4444] hover:bg-[#EF4444]/10 transition-colors cursor-pointer shrink-0 disabled:opacity-50"
                          >
                            {isDeleting ? (
                              <Loader2 className="size-3.5 animate-spin" />
                            ) : (
                              <Trash2 className="size-3.5" />
                            )}
                          </button>
                        )}
                      </div>
                    )}
                  </div>
                );
              })
            )}
          </div>
          {selectedValues.length > 0 && (
            <div className="px-3 py-1.5 border-t border-[rgba(255,255,255,0.06)] flex items-center justify-between text-[11px] text-[#8A8A98]">
              <span>{selectedValues.length} selected</span>
              <button
                type="button"
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  setOpen(false);
                  setSearchQuery("");
                }}
                className="text-[#10B981] hover:underline font-medium cursor-pointer"
              >
                Done
              </button>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

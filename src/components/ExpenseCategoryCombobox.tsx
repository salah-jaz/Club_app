import { useEffect, useId, useMemo, useRef, useState } from "react";
import { Check, ChevronDown, Loader2, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { Input } from "@/components/ui/input";

export interface ExpenseCategoryItem {
  id: number;
  name: string;
}

type ExpenseCategoryComboboxProps = {
  categories: ExpenseCategoryItem[];
  value: string;
  onValueChange: (value: string) => void;
  onDeleteCategory: (category: ExpenseCategoryItem) => Promise<void> | void;
  deletingId?: number | null;
  loading?: boolean;
  error?: boolean;
  placeholder?: string;
  id?: string;
};

/**
 * In-dialog textable & searchable category combobox (no body portal).
 * Keeps pointer-events and focus working inside Radix Dialog.
 */
export function ExpenseCategoryCombobox({
  categories,
  value,
  onValueChange,
  onDeleteCategory,
  deletingId = null,
  loading = false,
  error = false,
  placeholder = "Search or enter category…",
  id,
}: ExpenseCategoryComboboxProps) {
  const listboxId = useId();
  const autoInputId = useId();
  const inputId = id ?? autoInputId;

  const [open, setOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState("");
  const rootRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const filtered = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return categories;
    return categories.filter((c) => c.name.toLowerCase().includes(q));
  }, [categories, searchQuery]);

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
            setSearchQuery(next);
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
          aria-label="Toggle category dropdown"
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
          className="absolute left-0 right-0 top-full mt-1.5 z-50 rounded-md border border-[rgba(255,255,255,0.10)] bg-[#1A2120] text-[#F1F0EE] shadow-xl overflow-hidden"
        >
          <div className="max-h-56 overflow-y-auto p-1">
            {loading ? (
              <div className="flex items-center justify-center gap-2 py-4 text-xs text-[#8A8A98]">
                <Loader2 className="size-3.5 animate-spin" />
                <span>Loading categories…</span>
              </div>
            ) : categories.length === 0 ? (
              <div className="px-3 py-3 text-xs text-[#8A8A98] text-center">
                No categories created yet. Click + to add one.
              </div>
            ) : filtered.length === 0 ? (
              <div className="px-3 py-3 text-xs text-[#8A8A98] text-center">
                No matching categories.
              </div>
            ) : (
              filtered.map((cat) => {
                const isSelected = value.trim().toLowerCase() === cat.name.toLowerCase();
                const isDeleting = deletingId === cat.id;
                return (
                  <div
                    key={cat.id}
                    role="option"
                    aria-selected={isSelected}
                    onClick={() => {
                      onValueChange(cat.name);
                      setSearchQuery("");
                      setOpen(false);
                    }}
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
                      <span className="truncate">{cat.name}</span>
                    </div>
                    <button
                      type="button"
                      disabled={isDeleting}
                      title={`Delete ${cat.name}`}
                      aria-label={`Delete ${cat.name}`}
                      onClick={(e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        void onDeleteCategory(cat);
                      }}
                      className="p-1 rounded text-[#8A8A98] hover:text-[#EF4444] hover:bg-[#EF4444]/10 transition-colors cursor-pointer shrink-0 disabled:opacity-50"
                    >
                      {isDeleting ? (
                        <Loader2 className="size-3.5 animate-spin" />
                      ) : (
                        <Trash2 className="size-3.5" />
                      )}
                    </button>
                  </div>
                );
              })
            )}
          </div>
        </div>
      )}
    </div>
  );
}

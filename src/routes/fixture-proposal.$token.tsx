import { createFileRoute } from "@tanstack/react-router";
import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import {
  CalendarClock,
  CheckCircle2,
  Clock,
  MapPin,
  Shield,
  Swords,
  Award,
  Loader2,
  Lock,
  AlertCircle,
} from "lucide-react";
import { cn } from "@/lib/utils";

interface ProposedDateOption {
  value: string;
  iso: string;
  day: string;
  date: string;
  time: string;
  label: string;
  slotLimit?: number | null;
  slotsBooked?: number;
  slotsRemaining?: number | null;
  isSlotFull?: boolean;
}

interface PublicProposalResponse {
  appName: string;
  timezone: string;
  name: string;
  teamName: string;
  oppositionClub: string;
  matchType: string;
  venueType: string;
  grade: string;
  clubLocation?: string | null;
  proposedDates: ProposedDateOption[];
  proposalSentAt?: string | null;
  proposalExpiresAt?: string | null;
  proposalLocked: boolean;
  proposalSelectedDate?: ProposedDateOption | null;
  proposalRespondedAt?: string | null;
  isExpired: boolean;
}

export const Route = createFileRoute("/fixture-proposal/$token")({
  validateSearch: (search: Record<string, unknown>) => ({
    date: typeof search.date === "string" ? search.date : undefined,
  }),
  component: FixtureProposalPublicPage,
});

function normalizeDateKey(val?: string | null): string {
  if (!val) return "";
  return val.trim().replace("T", " ").slice(0, 16);
}

function FixtureProposalPublicPage() {
  const { token } = Route.useParams();
  const { date: preselectedDate } = Route.useSearch();

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [proposal, setProposal] = useState<PublicProposalResponse | null>(null);
  const [selectedValue, setSelectedValue] = useState<string>("");
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [justConfirmed, setJustConfirmed] = useState(false);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);

    api
      .get<PublicProposalResponse>(`/fixture-proposal/${encodeURIComponent(token)}`)
      .then((res) => {
        if (!active) return;
        setProposal(res);
        if (preselectedDate && Array.isArray(res.proposedDates)) {
          const targetKey = normalizeDateKey(preselectedDate);
          const matched = res.proposedDates.find(
            (opt) => normalizeDateKey(opt.value) === targetKey,
          );
          if (matched) {
            if (matched.isSlotFull) {
              setSubmitError(
                `Slot not available for ${matched.day}, ${matched.date}. Please pick another date.`,
              );
            } else {
              setSelectedValue(matched.value);
            }
          }
        }
      })
      .catch((err: any) => {
        if (!active) return;
        setError(err?.message || "This proposal link is invalid or unavailable.");
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [token, preselectedDate]);

  const handleConfirm = async () => {
    if (!selectedValue || submitting) return;
    setSubmitting(true);
    setSubmitError(null);

    try {
      const res = await api.post<{
        message: string;
        proposal: PublicProposalResponse;
      }>(`/fixture-proposal/${encodeURIComponent(token)}/select`, {
        date: selectedValue,
      });
      setProposal(res.proposal);
      setJustConfirmed(true);
    } catch (err: any) {
      setSubmitError(err?.message || "Failed to confirm the selected date.");
      try {
        const refreshed = await api.get<PublicProposalResponse>(
          `/fixture-proposal/${encodeURIComponent(token)}`,
        );
        setProposal(refreshed);
        const currentOpt = refreshed.proposedDates.find(
          (opt) => opt.value === selectedValue,
        );
        if (currentOpt?.isSlotFull) {
          setSelectedValue("");
        }
      } catch {
        // Ignore refresh errors and keep the primary error message visible
      }
    } finally {
      setSubmitting(false);
    }
  };

  const allSlotsFull =
    Boolean(proposal) &&
    !proposal?.proposalLocked &&
    !proposal?.isExpired &&
    (proposal?.proposedDates?.length ?? 0) > 0 &&
    proposal!.proposedDates.every((opt) => Boolean(opt.isSlotFull));

  return (
    <div className="min-h-screen bg-background text-foreground flex flex-col items-center justify-center px-4 py-10">
      <div className="w-full max-w-xl space-y-6">
        <div className="text-center space-y-1.5">
          <div className="inline-flex items-center justify-center size-12 rounded-2xl bg-primary/10 border border-primary/25 text-primary mx-auto">
            <CalendarClock className="size-6" />
          </div>
          <h1 className="text-2xl font-bold tracking-tight text-foreground">
            {proposal?.appName || "ClubConnect"}
          </h1>
          <p className="text-sm text-muted-foreground">Fixture Date Proposal</p>
        </div>

        {loading ? (
          <Card className="bg-card border-border">
            <CardContent className="p-10 flex flex-col items-center justify-center gap-3 text-muted-foreground">
              <Loader2 className="size-7 animate-spin text-primary" />
              <p className="text-sm">Loading proposed fixture dates...</p>
            </CardContent>
          </Card>
        ) : error || !proposal ? (
          <Card className="bg-card border-destructive/30">
            <CardContent className="p-8 text-center space-y-3">
              <div className="inline-flex items-center justify-center size-12 rounded-full bg-destructive/10 text-destructive mx-auto">
                <AlertCircle className="size-6" />
              </div>
              <h2 className="text-lg font-semibold text-foreground">Invalid Proposal Link</h2>
              <p className="text-sm text-muted-foreground">
                {error || "This link could not be found. Please contact the club administrator."}
              </p>
            </CardContent>
          </Card>
        ) : (
          <Card className="bg-card border-border signature-card-top overflow-hidden">
            <CardHeader className="pb-4 border-b border-border">
              <CardTitle className="text-lg font-bold text-foreground text-center">
                {proposal.teamName} <span className="text-primary mx-1">vs</span>{" "}
                {proposal.oppositionClub}
              </CardTitle>
              <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 text-xs text-muted-foreground pt-2">
                <span className="inline-flex items-center gap-1">
                  <Swords className="size-3.5 text-primary" /> {proposal.matchType}
                </span>
                <span className="inline-flex items-center gap-1">
                  <Shield className="size-3.5 text-sky-500" /> {proposal.venueType}
                </span>
                <span className="inline-flex items-center gap-1">
                  <Award className="size-3.5 text-amber-500" /> Grade {proposal.grade}
                </span>
                {proposal.clubLocation && (
                  <span className="inline-flex items-center gap-1">
                    <MapPin className="size-3.5 text-violet-500" /> {proposal.clubLocation}
                  </span>
                )}
              </div>
            </CardHeader>

            <CardContent className="p-5 sm:p-6 space-y-5">
              {proposal.proposalLocked && proposal.proposalSelectedDate ? (
                <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-5 text-center space-y-2.5">
                  <div className="inline-flex items-center justify-center size-12 rounded-full bg-emerald-500/20 text-emerald-500 mx-auto">
                    <CheckCircle2 className="size-6" />
                  </div>
                  <h2 className="text-base font-bold text-emerald-500">
                    {justConfirmed
                      ? "Thank you! Your match date is confirmed."
                      : "Date Already Selected & Locked"}
                  </h2>
                  <p className="text-xl font-bold text-foreground">
                    {proposal.proposalSelectedDate.label}
                  </p>
                  <p className="text-xs text-muted-foreground inline-flex items-center justify-center gap-1.5 pt-1">
                    <Lock className="size-3.5" />
                    This selection is locked. To request a change, please contact the club.
                  </p>
                </div>
              ) : proposal.isExpired ? (
                <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-5 text-center space-y-2">
                  <div className="inline-flex items-center justify-center size-11 rounded-full bg-amber-500/20 text-amber-500 mx-auto">
                    <Clock className="size-5" />
                  </div>
                  <h2 className="text-base font-bold text-amber-500">
                    Proposal Link Expired
                  </h2>
                  <p className="text-xs text-muted-foreground">
                    This link has expired. Please contact the club administrator for updated dates.
                  </p>
                </div>
              ) : (
                <>
                  <div className="space-y-1 text-center">
                    <h2 className="text-sm font-semibold text-foreground">
                      Please choose one proposed date &amp; time
                    </h2>
                    <p className="text-xs text-muted-foreground">
                      Once confirmed, your selected date will automatically update the fixture.
                    </p>
                  </div>

                  <div className="space-y-2.5">
                    {proposal.proposedDates.map((opt) => {
                      const isFull = Boolean(opt.isSlotFull);
                      const isSelected = !isFull && selectedValue === opt.value;
                      return (
                        <button
                          key={opt.value}
                          type="button"
                          disabled={isFull}
                          onClick={() => {
                            if (isFull) return;
                            setSelectedValue(opt.value);
                            setSubmitError(null);
                          }}
                          className={cn(
                            "w-full text-left rounded-xl border px-4 py-3.5 transition-all flex items-center justify-between gap-3",
                            isFull
                              ? "border-border bg-muted/50 opacity-70 cursor-not-allowed"
                              : isSelected
                                ? "border-primary bg-primary/10 ring-1 ring-primary cursor-pointer"
                                : "border-border bg-muted/40 hover:border-primary/50 hover:bg-muted cursor-pointer",
                          )}
                        >
                          <div className="min-w-0">
                            <div className="flex items-center gap-2 flex-wrap">
                              <p
                                className={cn(
                                  "text-sm font-semibold",
                                  isFull
                                    ? "text-muted-foreground line-through"
                                    : "text-foreground",
                                )}
                              >
                                {opt.day}, {opt.date}
                              </p>
                              {isFull ? (
                                <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-destructive/15 text-destructive border border-destructive/30">
                                  Slot Full
                                </span>
                              ) : (
                                typeof opt.slotsRemaining === "number" &&
                                opt.slotLimit !== null && (
                                  <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-primary/10 text-primary border border-primary/25">
                                    {opt.slotsRemaining}{" "}
                                    {opt.slotsRemaining === 1 ? "slot left" : "slots left"}
                                  </span>
                                )
                              )}
                            </div>
                            <p className="text-xs text-muted-foreground mt-0.5 flex items-center gap-1">
                              <Clock
                                className={cn(
                                  "size-3",
                                  isFull ? "text-destructive" : "text-primary",
                                )}
                              />
                              {isFull
                                ? "Not available — please pick another date"
                                : opt.time}
                            </p>
                          </div>
                          {!isFull && (
                            <div
                              className={cn(
                                "size-5 rounded-full border-2 flex items-center justify-center shrink-0 transition-colors",
                                isSelected
                                  ? "border-primary bg-primary text-primary-foreground"
                                  : "border-muted-foreground/50 bg-background",
                              )}
                            >
                              {isSelected && <CheckCircle2 className="size-3.5" />}
                            </div>
                          )}
                        </button>
                      );
                    })}
                  </div>

                  {allSlotsFull && (
                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-500 text-center">
                      All proposed date slots are currently full. Please contact the club administrator for alternative dates.
                    </div>
                  )}

                  {submitError && (
                    <div className="rounded-lg border border-destructive/30 bg-destructive/10 px-3.5 py-2.5 text-xs text-destructive">
                      {submitError}
                    </div>
                  )}

                  <Button
                    type="button"
                    disabled={!selectedValue || submitting || allSlotsFull}
                    onClick={handleConfirm}
                    className="w-full h-11 btn-premium-solid text-sm font-semibold cursor-pointer disabled:opacity-50"
                  >
                    {submitting ? (
                      <>
                        <Loader2 className="size-4 animate-spin mr-2" />
                        Confirming Date...
                      </>
                    ) : (
                      "Confirm Selected Date"
                    )}
                  </Button>
                </>
              )}
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}

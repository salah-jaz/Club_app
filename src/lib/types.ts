export type Role = "admin" | "member" | "volunteer";
export type UserStatus = "created" | "active" | "rejected";

export interface ImpersonationInfo {
  isImpersonating: boolean;
  adminId: string;
  adminName: string;
  adminEmail?: string;
}

export interface User {
  id: string;
  firstName: string;
  lastName: string;
  nickname?: string;
  sex: "male" | "female";
  dob: string;
  email: string;
  mobile: string;
  address: string;
  password: string;
  role: Role;
  status: UserStatus;
  createdAt: string;
  adminRoleId?: string | null;
  adminRoleName?: string | null;
  isSuperAdmin?: boolean;
  permissions?: string[];
  impersonation?: ImpersonationInfo | null;
}

export interface AdminRole {
  id: string;
  name: string;
  description: string | null;
  isSuper: boolean;
  isSystem: boolean;
  permissionIds: string[];
  userCount?: number;
}

export interface Permission {
  id: string;
  module: string;
  action: string;
  label: string;
}

export type MemberType = "adult" | "junior";
export interface Member {
  id: string;
  userId: string;
  /** Adult this junior belongs to (null for adults / unlinked juniors) */
  parentMemberId?: string | null;
  firstName: string;
  lastName: string;
  dob: string;
  email: string;
  mobile?: string;
  address?: string;
  sex: "male" | "female";
  memberType: MemberType;
  membership: boolean;
  trainingEligible: boolean;
  playEligible: boolean;
  skipCreditConsumption: boolean;
  applyDiscount: boolean;
  grade: string;
  biMemberId: string;
  nickname?: string;
  status: "active" | "disabled" | "pending" | "rejected";
  credit: number;
}

export interface CreditRequest {
  id: string;
  memberId?: string | null;
  amount: number;
  date: string;
  type: "credit" | "debit" | "refund" | "expense";
  status: "created" | "approved" | "rejected";
  reason?: string;
  createdAt: string;
}

export interface Transaction {
  id: string;
  memberId?: string | null;
  type: "credit" | "debit" | "refund" | "expense";
  amount: number;
  description: string;
  reason?: string;
  date: string;
}

export interface PlayerPositionItem {
  name: string;
  skipLeagueFee: boolean;
}

export interface HolidayItem {
  name: string;
  date: string;
}

export type ProposalDayOfWeek =
  | "Monday"
  | "Tuesday"
  | "Wednesday"
  | "Thursday"
  | "Friday"
  | "Saturday"
  | "Sunday";

export interface ProposalSlotItem {
  id: string;
  day: ProposalDayOfWeek;
  startTime: string; // "HH:mm" (24-hour)
  endTime: string;   // "HH:mm" (24-hour, startTime + 2 hrs)
  slots: number;
}

export interface LeagueGroupMember {
  id: string;
  firstName: string;
  lastName: string;
  grade?: string | null;
  position?: string | null;
  walletBalance?: number;
}

export interface LeagueGroup {
  id: string;
  name: string;
  description: string;
  groupType: "Adult" | "Junior";
  memberIds: string[];
  memberPositions?: Record<string, string | null>;
  /** Populated by API for display (view-only member screens). */
  members?: LeagueGroupMember[];
}

export type FixtureStatus =
  | "Created"
  | "Accepted"
  | "Scheduled"
  | "Confirmed"
  | "Completed"
  | "Opened"
  | "In Progress"
  | "Closed";

export interface Fixture {
  id: string;
  fixtureId?: string;
  name: string;
  date: string;
  proposedDates?: string[];
  proposed_dates?: string[];
  proposalSent?: boolean;
  proposal_sent?: boolean;
  proposalSentAt?: string | null;
  proposal_sent_at?: string | null;
  proposalExpiresAt?: string | null;
  proposal_expires_at?: string | null;
  proposalSelectedDate?: string | null;
  proposal_selected_date?: string | null;
  proposalRespondedAt?: string | null;
  proposal_responded_at?: string | null;
  proposalRespondedBy?: string | null;
  proposal_responded_by?: string | null;
  proposalLocked?: boolean;
  proposal_locked?: boolean;
  leagueGroupId: string;
  leagueGroupName?: string;
  leagueGroupType?: "Adult" | "Junior" | string;
  matchType: string;
  venueType: string;
  oppositionClub: string;
  teamName: string;
  clubLocation?: string | null;
  homeCaptainEmail?: string | null;
  oppositionCaptainEmail?: string | null;
  emailSent?: boolean;
  email_sent?: boolean;
  emailSentAt?: string | null;
  email_sent_at?: string | null;
  playScheduleId?: string | null;
  play_schedule_id?: string | null;
  hasPlaySchedule?: boolean;
  has_play_schedule?: boolean;
  grade: string;
  status: FixtureStatus;
  result?: "Win" | "Loss" | null;
  homeTeamName?: string | null;
  homeTotalMatches?: number | string | null;
  homeTotalGames?: number | string | null;
  homeTotalPoints?: number | string | null;
  visitingTeamName?: string | null;
  visitingTotalMatches?: number | string | null;
  visitingTotalGames?: number | string | null;
  visitingTotalPoints?: number | string | null;
  createdAt?: string;
  updatedAt?: string;
}

export interface FamilyMemberStatus {
  memberId: string;
  memberName: string;
  memberFirstName: string;
  memberType: string;
  status: string;
}

export interface PlaySchedule {
  id: string;
  parentId?: string | null;
  repeatWeeks?: number;
  name: string;
  date: string;
  courts: number;
  players: number;
  slotHours: number;
  slotDuration: string;
  sessionRate: number;
  hallRate: number;
  location: string;
  status: "open" | "released" | "rotated" | "published" | "closed" | "cancelled";
  cancelReason?: string | null;
  isLeagueMatch?: boolean;
  leagueGroupIds?: string[];
  familyStatuses?: FamilyMemberStatus[];
  /** Unique accepted members (non-PII). Prefer over counting family-scoped playInvites. */
  acceptedCount?: number;
  /** Unique waiting members (non-PII). */
  waitingCount?: number;
}

export type InviteStatus = "pending" | "open" | "accepted" | "declined" | "waiting";
export interface PlayInvitation {
  id: string;
  scheduleId: string;
  memberId: string;
  status: InviteStatus;
  debited?: boolean;
  /** When the member accepted (ISO). */
  acceptedAt?: string | null;
  updatedAt?: string;
  createdAt?: string;
  isGuest?: boolean;
  /** Present on schedule roster endpoints (e.g. GET /schedules/{id}/players). */
  memberName?: string | null;
  memberGrade?: string | null;
  memberPosition?: string | null;
}

export interface RotationPlayerInfo {
  name: string;
  grade?: string | null;
  position?: string | null;
}

export interface RotationRound {
  round: number;
  courts: { courtNo: number; courtName?: string; players: string[] }[];
  resting: string[];
}
export interface Rotation {
  scheduleId: string;
  rounds: RotationRound[];
  /** Admin-set before publish; locked after publish */
  showMemberGrades?: boolean;
  /** Display names for player IDs (needed when members list is family-scoped). */
  playerDirectory?: Record<string, RotationPlayerInfo>;
}

export interface Training {
  id: string;
  parentId?: string;
  name: string;
  startDate: string;
  endDate: string;
  repeatWeeks?: number;
  repeatMonths?: number;
  sessions: number;
  slots: number;
  duration: string;
  fees: number;
  coach: string;
  location: string;
  status: "open" | "released" | "closed" | "cancelled";
  cancelReason?: string;
  targetType?: "adult" | "junior";
  isGroupTraining?: boolean;
  leagueGroupIds?: string[];
  groupMemberIds?: string[] | null;
}

export interface TrainingInvitation {
  id: string;
  trainingId: string;
  memberId: string;
  status: InviteStatus;
  applyDiscount?: boolean | null;
  calculatedMonthlyFee?: number | null;
  calculatedPerSessionFee?: number | null;
  acceptedMonthlyFee?: number | null;
  acceptedRepeatWeeks?: number | null;
  acceptedPerSessionFee?: number | null;
  acceptedAmount?: number | null;
}

export interface TrainingDate {
  id: string;
  trainingId: string;
  memberId: string;
  date: string;
  attended: boolean | null;
  refundStatus?: "none" | "half" | "full" | null;
  refundAmount?: number | null;
}

export interface TrainingUpdateRequest {
  id: string;
  trainingId: string;
  memberId: string;
  existingSessionIds: string[];
  newSessionIds: string[];
  previouslyPaidAmount?: number;
  updatedMonthlyFee?: number;
  newPerSessionFee?: number;
  additionalAmount: number;
  status: "pending" | "accepted" | "declined";
  createdAt?: string | null;
  updatedAt?: string | null;
}

export interface EmailTemplateDefinition {
  name: string;
  description: string;
  subject: string;
  heading?: string;
  message?: string;
  button_text?: string;
  buttonText?: string;
  body: string;
  variables: string[];
  is_enabled?: boolean;
}

export type PolicyType = "member_policy" | "privacy_policy";
export type PolicySourceType = "upload" | "google_doc";

export interface PolicyDocument {
  id?: number | null;
  type: PolicyType;
  title: string;
  sourceType?: PolicySourceType;
  googleDocsUrl?: string | null;
  externalUrl?: string | null;
  fileName?: string | null;
  fileSize?: number | null;
  formattedSize?: string | null;
  mimeType?: string | null;
  uploadedBy?: string | null;
  hasDocument: boolean;
  hasFile?: boolean;
  hasGoogleDoc?: boolean;
  updatedAt?: string | null;
  previewUrl?: string | null;
  downloadUrl?: string | null;
}


import { create } from "zustand";
import type {
  AdminRole,
  CreditRequest,
  Member,
  Permission,
  PlayInvitation,
  PlaySchedule,
  Role,
  Rotation,
  Training,
  TrainingDate,
  TrainingInvitation,
  TrainingUpdateRequest,
  Transaction,
  User,
  LeagueGroup,
  Fixture,
  PlayerPositionItem,
  HolidayItem,
  ProposalSlotItem,
  EmailTemplateDefinition,
  PolicyDocument,
  PolicyType,
  PolicySourceType,
  ImpersonationInfo,
} from "./types";
import { api, setSuppress401Redirect } from "./api";

interface State {
  currentUserId: string | null;
  currentUser: User | null;
  activeRole: Role | null;
  isImpersonating: boolean;
  impersonationAdmin: ImpersonationInfo | null;
  isExitingImpersonation: boolean;
  users: User[];
  members: Member[];
  creditRequests: CreditRequest[];
  transactions: Transaction[];
  schedules: PlaySchedule[];
  upcomingPlaySessions: PlaySchedule[];
  playInvites: PlayInvitation[];
  rotations: Rotation[];
  trainings: Training[];
  uniqueTrainingsCount: number;
  trainingInvites: TrainingInvitation[];
  trainingDates: TrainingDate[];
  trainingUpdateRequests: TrainingUpdateRequest[];
  locations: string[];
  coaches: string[];
  grades: string[];
  adultGrades: string[];
  juniorGrades: string[];
  holidays: string[];
  holidayItems: HolidayItem[];
  playerPositions: string[];
  playerPositionItems: PlayerPositionItem[];
  leagueGroups: LeagueGroup[];
  fixtures: Fixture[];
  matchTypes: string[];
  venueTypes: string[];
  proposalSlots: ProposalSlotItem[];
  adminRoles: AdminRole[];
  allPermissions: Permission[];
  adminUsers: User[];
  appName: string;
  appLogoText: string;
  appLogoBase64: string | null;
  portalEyebrow: string;
  portalTitle: string;
  portalDescription: string;
  currency: string;
  timezone: string;
  mailHost: string;
  mailPort: string;
  mailUsername: string;
  mailPassword: string;
  mailEncryption: string;
  mailFromAddress: string;
  mailFromName: string;
  emailPrimaryColor: string;
  emailBgColor: string;
  emailTextColor: string;
  emailCardBgColor: string;
  emailFooterText: string;
  skipCreditConsumption: boolean;
  cancellationLockHours: number;
  debitTimingHours: number;
  autoPublishRotation: boolean;
  /** When true, court rotation chips show member grade (admin + members). */
  showGradeInCourtRotation: boolean;
  adultDiscountPercent: number;
  adultDiscountAmount: number;
  adultDiscountMode: "percent" | "amount";
  juniorDiscountPercent: number;
  juniorDiscountAmount: number;
  juniorDiscountMode: "percent" | "amount";
  emailTemplates: Record<string, EmailTemplateDefinition>;
  policies: Record<PolicyType, PolicyDocument>;

  // sync
  fetchSettings: () => Promise<void>;
  fetchPolicies: () => Promise<Record<PolicyType, PolicyDocument>>;
  uploadPolicy: (type: PolicyType, file: File, title?: string) => Promise<PolicyDocument>;
  updatePolicySource: (
    type: PolicyType,
    data: { sourceType: PolicySourceType; googleDocsUrl?: string; title?: string },
  ) => Promise<PolicyDocument>;
  deletePolicy: (type: PolicyType) => Promise<void>;
  syncData: () => Promise<void>;
  syncCurrentUser: () => Promise<User | null>;

  // auth
  register: (
    u: Omit<User, "id" | "role" | "status" | "createdAt"> & {
      agreedToPrivacy?: boolean;
      privacy_policy_accepted?: boolean;
      registerJunior?: boolean;
      junior?: {
        firstName: string;
        lastName: string;
        dob: string;
        sex: "male" | "female";
      };
    },
  ) => Promise<string>;
  verifyOtp: (email: string, otp: string) => Promise<void>;
  resendOtp: (email: string) => Promise<void>;
  forgotPassword: (email: string) => Promise<{ message: string; maskedEmail: string }>;
  verifyResetOtp: (email: string, otp: string) => Promise<{ message: string }>;
  resetPassword: (
    email: string,
    otp: string,
    password: string,
    passwordConfirmation: string,
  ) => Promise<{ message: string }>;
  login: (email: string, password: string) => Promise<User | null>;
  loginAs: (
    memberId: string,
    onBeforeStateChange?: () => Promise<void> | void,
  ) => Promise<User>;
  exitLoginAs: (
    onNavigate?: (returnPath: string) => Promise<void> | void,
  ) => Promise<{ adminUser: User | null; returnPath: string }>;
  logout: () => Promise<void>;

  // user admin
  approveUser: (
    id: string,
    opts?: {
      memberType?: Member["memberType"];
      grade?: string;
      membership?: boolean;
      trainingEligible?: boolean;
      playEligible?: boolean;
      skipCreditConsumption?: boolean;
      applyDiscount?: boolean;
    },
  ) => Promise<void>;
  approveAllUsers: () => Promise<void>;
  rejectUser: (id: string) => Promise<void>;
  setUserRole: (id: string, role: User["role"]) => Promise<void>;

  // members
  addMember: (
    m: Omit<Member, "id" | "credit"> & { mobile?: string; address?: string; password?: string },
    createLogin?: boolean,
  ) => Promise<void>;
  updateMember: (id: string, patch: Partial<Member>) => Promise<void>;
  deleteMember: (id: string) => Promise<void>;
  bulkDeleteMembers: (ids: string[]) => Promise<number>;
  approveJunior: (
    id: string,
    opts?: {
      membership?: boolean;
      trainingEligible?: boolean;
      playEligible?: boolean;
      grade?: string;
    },
  ) => Promise<void>;
  rejectJunior: (id: string) => Promise<void>;

  // credits
  requestCredit: (
    memberId: string | undefined | null,
    amount: number,
    date: string,
    type?: "credit" | "debit" | "refund" | "expense",
    reason?: string,
  ) => Promise<void>;
  approveCredit: (id: string) => Promise<void>;
  approveAllCredits: () => Promise<void>;
  rejectCredit: (id: string) => Promise<void>;
  deleteCreditRequest: (id: string) => Promise<void>;
  deleteTransaction: (id: string) => Promise<void>;

  // schedules
  createSchedule: (
    s: Omit<PlaySchedule, "id" | "status"> & { repeatWeeks?: number },
  ) => Promise<void>;
  updateSchedule: (id: string, patch: Partial<PlaySchedule>) => Promise<void>;
  releaseSchedule: (id: string) => Promise<{ message?: string; inviteCount?: number }>;
  closeSchedule: (id: string) => Promise<void>;
  cancelSchedule: (id: string, reason: string) => Promise<void>;
  deleteSchedule: (id: string) => Promise<void>;
  publishSchedule: (id: string) => Promise<void>;
  respondPlay: (inviteId: string, status: "accepted" | "declined") => Promise<PlayInvitation>;
  enrollPlay: (scheduleId: string, memberIds: string[], autoAccept?: boolean) => Promise<void>;
  /** Full accepted/waiting roster for a schedule (includes display names for other members). */
  fetchSchedulePlayers: (scheduleId: string) => Promise<PlayInvitation[]>;
  generateRotation: (scheduleId: string) => Promise<void>;
  updateRotation: (scheduleId: string, rounds: Rotation["rounds"]) => Promise<void>;
  updateRotationShowGrades: (scheduleId: string, showMemberGrades: boolean) => Promise<void>;
  revertRotation: (scheduleId: string) => Promise<void>;
  replacePlayPlayer: (
    scheduleId: string,
    outgoingMemberId: string,
    replacementMemberId: string,
  ) => Promise<{
    message?: string;
    schedule: PlaySchedule;
    rotation?: Rotation | null;
    invitations: PlayInvitation[];
  }>;

  // trainings
  createTraining: (t: Omit<Training, "id" | "status">) => Promise<void>;
  updateTraining: (id: string, patch: Partial<Training>) => Promise<void>;
  releaseTraining: (id: string, memberIds?: string[]) => Promise<{ message?: string }>;
  cancelTraining: (id: string, reason: string) => Promise<void>;
  closeTraining: (id: string) => Promise<void>;
  deleteTraining: (id: string) => Promise<void>;
  enrollTraining: (trainingId: string, memberIds: string[]) => Promise<void>;
  registerTrainingJunior: (
    trainingId: string,
    memberId: string,
    status: "accepted" | "declined",
  ) => Promise<void>;
  respondTraining: (inviteId: string, status: "accepted" | "declined") => Promise<void>;
  respondTrainingBulk: (inviteIds: string[], status: "accepted" | "declined") => Promise<void>;
  markAttendance: (dateId: string, attended: boolean) => Promise<void>;
  ensureTrainingDate: (trainingId: string, memberId: string) => Promise<TrainingDate>;
  updateMemberTrainingInvitation: (
    trainingId: string,
    memberId: string,
    sessionIds: string[],
    forceAccept?: boolean,
  ) => Promise<{ message?: string }>;
  sendTrainingAcceptReminders: (
    trainingId: string,
  ) => Promise<{ message?: string; sentCount?: number; skippedCount?: number }>;
  processTrainingRefund: (dateId: string, refundType: "none" | "half" | "full") => Promise<void>;
  processOverpaymentRefund: (
    trainingId: string,
    memberId: string,
    amount: number,
  ) => Promise<{ message: string }>;
  sendTrainingUpdateRequest: (
    trainingId: string,
    memberId: string,
    existingSessionIds: string[],
    newSessionIds: string[],
    additionalAmount: number,
    previouslyPaidAmount?: number,
    updatedMonthlyFee?: number,
    newPerSessionFee?: number,
  ) => Promise<{ message?: string; updateRequest?: TrainingUpdateRequest }>;
  respondTrainingUpdateRequest: (
    requestId: string,
    status: "accepted" | "declined",
  ) => Promise<{ message?: string; updateRequest?: TrainingUpdateRequest }>;
  updateSettings: (settings: {
    appName?: string;
    appLogoText?: string;
    appLogoBase64?: string | null;
    currency?: string;
    timezone?: string;
    locations?: string[];
    coaches?: string[];
    grades?: string[];
    adultGrades?: string[];
    juniorGrades?: string[];
    holidays?: string[];
    holidayItems?: HolidayItem[];
    playerPositions?: string[];
    playerPositionItems?: PlayerPositionItem[];
    mailHost?: string;
    mailPort?: string;
    mailUsername?: string;
    mailPassword?: string;
    mailEncryption?: string;
    mailFromAddress?: string;
    mailFromName?: string;
    emailPrimaryColor?: string;
    emailBgColor?: string;
    emailTextColor?: string;
    emailCardBgColor?: string;
    emailFooterText?: string;
    skipCreditConsumption?: boolean;
    cancellationLockHours?: number;
    debitTimingHours?: number;
    autoPublishRotation?: boolean;
    showGradeInCourtRotation?: boolean;
    portalEyebrow?: string;
    portalTitle?: string;
    portalDescription?: string;
    adultDiscountPercent?: number;
    adultDiscountAmount?: number;
    adultDiscountMode?: "percent" | "amount";
    juniorDiscountPercent?: number;
    juniorDiscountAmount?: number;
    juniorDiscountMode?: "percent" | "amount";
    matchTypes?: string[];
    venueTypes?: string[];
    proposalSlots?: ProposalSlotItem[];
    emailTemplates?: Record<string, Partial<EmailTemplateDefinition>>;
  }) => Promise<void>;
  updateProfile: (profile: {
    firstName: string;
    lastName: string;
    sex: "male" | "female";
    dob: string;
    email: string;
    mobile: string;
    address: string;
    password?: string;
  }) => Promise<void>;
  testSmtp: (settings: {
    mailHost: string;
    mailPort: string;
    mailUsername?: string;
    mailPassword?: string;
    mailEncryption?: string;
    mailFromAddress: string;
    mailFromName: string;
    testEmail?: string;
  }) => Promise<{ status: string; message: string }>;
  createLeagueGroup: (g: {
    name: string;
    description: string;
    groupType: "Adult" | "Junior";
    memberIds: string[];
    memberPositions?: Record<string, string | null>;
  }) => Promise<void>;
  updateLeagueGroup: (
    id: string,
    patch: {
      name?: string;
      description?: string;
      groupType?: "Adult" | "Junior";
      memberIds?: string[];
      memberPositions?: Record<string, string | null>;
    },
  ) => Promise<void>;
  deleteLeagueGroup: (id: string) => Promise<void>;
  createFixture: (fixture: Omit<Fixture, "id" | "createdAt" | "updatedAt">) => Promise<Fixture>;
  updateFixture: (id: string, fixture: Partial<Fixture>) => Promise<Fixture>;
  fetchFixtureById: (id: string) => Promise<Fixture | null>;
  deleteFixture: (id: string) => Promise<void>;
  bulkDeleteFixtures: (ids: string[]) => Promise<number>;
  sendFixtureMail: (
    fixtureId?: string,
    payload?: Partial<Fixture>,
  ) => Promise<{
    message: string;
    email_sent?: boolean;
    emailSent?: boolean;
    recipients?: string[];
    to?: string[];
    cc?: string[];
  }>;
  sendFixtureProposal: (
    fixtureId: string,
    payload?: Partial<Fixture>,
  ) => Promise<{
    message: string;
    to?: string[];
    fixture?: Fixture;
  }>;
  setActiveRole: (role: Role) => void;
  bulkUploadMembers: (file: File, options?: { allowExamples?: boolean }) => Promise<number>;

  // admin management
  fetchAdminRoles: () => Promise<void>;
  fetchAllPermissions: () => Promise<void>;
  fetchAdminUsers: () => Promise<void>;
  createAdminRole: (role: {
    name: string;
    description?: string;
    permissionIds: string[];
  }) => Promise<void>;
  updateAdminRole: (
    id: string,
    patch: { name?: string; description?: string; permissionIds?: string[] },
  ) => Promise<void>;
  deleteAdminRole: (id: string) => Promise<void>;
  createAdminUser: (u: {
    firstName: string;
    lastName: string;
    email: string;
    password: string;
    mobile?: string;
    adminRoleId: string;
  }) => Promise<void>;
  updateAdminUser: (
    id: string,
    patch: {
      firstName?: string;
      lastName?: string;
      email?: string;
      mobile?: string;
      adminRoleId?: string;
    },
  ) => Promise<void>;
  deleteAdminUser: (id: string) => Promise<void>;
  resetAdminPassword: (id: string, password: string) => Promise<void>;
}

const getInitialUserId = () => {
  if (typeof window !== "undefined") {
    return localStorage.getItem("clubapp_user_id");
  }
  return null;
};

const getInitialActiveRole = () => {
  if (typeof window !== "undefined") {
    return localStorage.getItem("clubapp_active_role") as Role | null;
  }
  return null;
};

const getInitialIsImpersonating = () => {
  if (typeof window !== "undefined") {
    return (
      localStorage.getItem("clubapp_is_impersonating") === "true" &&
      Boolean(localStorage.getItem("clubapp_original_admin_token"))
    );
  }
  return false;
};

export const useStore = create<State>((set, get) => ({
  currentUserId: getInitialUserId(),
  currentUser: null,
  activeRole: getInitialActiveRole(),
  isImpersonating: getInitialIsImpersonating(),
  impersonationAdmin: null,
  isExitingImpersonation: false,
  users: [],
  members: [],
  creditRequests: [],
  transactions: [],
  schedules: [],
  upcomingPlaySessions: [],
  playInvites: [],
  leagueGroups: [],
  fixtures: [],
  matchTypes: ["Friendly", "League", "Tournament", "Practice"],
  venueTypes: ["Home", "Away"],
  proposalSlots: [],
  adminRoles: [],
  allPermissions: [],
  adminUsers: [],
  rotations: [],
  trainings: [],
  uniqueTrainingsCount: 0,
  trainingInvites: [],
  trainingDates: [],
  trainingUpdateRequests: [],
  locations: [],
  coaches: ["Coach Lee", "Coach Alex", "Coach Sarah"],
  grades: [],
  adultGrades: [],
  juniorGrades: [],
  holidays: [],
  holidayItems: [],
  playerPositions: [],
  playerPositionItems: [],
  appName: "Connect App",
  appLogoText: "C",
  appLogoBase64: "/logo.png",
  portalEyebrow: "Private Member Portal",
  portalTitle: "Run your badminton club without the spreadsheet chaos.",
  portalDescription:
    "Manage memberships, credits, court rotations, and training schedules in one premium, unified interface.",
  currency: "$",
  timezone: "Europe/Dublin",
  mailHost: "",
  mailPort: "",
  mailUsername: "",
  mailPassword: "",
  mailEncryption: "",
  mailFromAddress: "",
  mailFromName: "",
  emailPrimaryColor: "#10B981",
  emailBgColor: "#0C0F0E",
  emailTextColor: "#E8F0EE",
  emailCardBgColor: "#131916",
  emailFooterText: "",
  skipCreditConsumption: false,
  cancellationLockHours: 24,
  debitTimingHours: 24,
  autoPublishRotation: true,
  showGradeInCourtRotation: false,
  adultDiscountPercent: 0,
  adultDiscountAmount: 0,
  adultDiscountMode: "percent",
  juniorDiscountPercent: 0,
  juniorDiscountAmount: 0,
  juniorDiscountMode: "percent",
  emailTemplates: {},
  policies: {
    member_policy: {
      type: "member_policy",
      title: "Member Policy",
      hasDocument: false,
    },
    privacy_policy: {
      type: "privacy_policy",
      title: "Privacy Policy",
      hasDocument: false,
    },
  },

  fetchSettings: async () => {
    try {
      const settings = await api.get<any>("/settings");
      set({
        locations: settings.locations || [],
        coaches: settings.coaches || ["Coach Lee", "Coach Alex", "Coach Sarah"],
        matchTypes: settings.matchTypes || ["Friendly", "League", "Tournament", "Practice"],
        venueTypes: settings.venueTypes || ["Home", "Away"],
        proposalSlots: settings.proposalSlots || [],
        grades: settings.grades || [],
        adultGrades: settings.adultGrades || [],
        juniorGrades: settings.juniorGrades || [],
        holidays: settings.holidays || [],
        holidayItems:
          settings.holidayItems ||
          (settings.holidays || []).map((date: string) => ({ name: "", date })),
        playerPositions: settings.playerPositions || [],
        playerPositionItems:
          settings.playerPositionItems ||
          (settings.playerPositions || []).map((name: string) => ({ name, skipLeagueFee: false })),
        appName: settings.appName || "Connect App",
        appLogoText: settings.appLogoText || "C",
        appLogoBase64: settings.appLogoBase64 || "/logo.png",
        portalEyebrow: settings.portalEyebrow || "Private Member Portal",
        portalTitle:
          settings.portalTitle || "Run your badminton club without the spreadsheet chaos.",
        portalDescription:
          settings.portalDescription ||
          "Manage memberships, credits, court rotations, and training schedules in one premium, unified interface.",
        currency: settings.currency || "$",
        timezone: settings.timezone || "Europe/Dublin",
        mailHost: settings.mailHost || "",
        mailPort: settings.mailPort || "",
        mailUsername: settings.mailUsername || "",
        mailPassword: settings.mailPassword || "",
        mailEncryption: settings.mailEncryption || "",
        mailFromAddress: settings.mailFromAddress || "",
        mailFromName: settings.mailFromName || "",
        emailPrimaryColor: settings.emailPrimaryColor || "#10B981",
        emailBgColor: settings.emailBgColor || "#0C0F0E",
        emailTextColor: settings.emailTextColor || "#E8F0EE",
        emailCardBgColor: settings.emailCardBgColor || "#131916",
        emailFooterText: settings.emailFooterText || "",
        skipCreditConsumption: settings.skipCreditConsumption ?? false,
        cancellationLockHours: settings.cancellationLockHours ?? 24,
        debitTimingHours: settings.debitTimingHours ?? 24,
        autoPublishRotation: settings.autoPublishRotation ?? true,
        showGradeInCourtRotation: settings.showGradeInCourtRotation ?? false,
        adultDiscountPercent: settings.adultDiscountPercent ?? 0,
        adultDiscountAmount: settings.adultDiscountAmount ?? 0,
        adultDiscountMode:
          settings.adultDiscountMode === "amount" || settings.adultDiscountMode === "percent"
            ? settings.adultDiscountMode
            : (settings.adultDiscountAmount ?? 0) > 0 && (settings.adultDiscountPercent ?? 0) <= 0
              ? "amount"
              : "percent",
        juniorDiscountPercent: settings.juniorDiscountPercent ?? 0,
        juniorDiscountAmount: settings.juniorDiscountAmount ?? 0,
        juniorDiscountMode:
          settings.juniorDiscountMode === "amount" || settings.juniorDiscountMode === "percent"
            ? settings.juniorDiscountMode
            : (settings.juniorDiscountAmount ?? 0) > 0 && (settings.juniorDiscountPercent ?? 0) <= 0
              ? "amount"
              : "percent",
        emailTemplates: settings.emailTemplates || {},
        policies: settings.policies || {
          member_policy: {
            type: "member_policy",
            title: "Member Policy",
            hasDocument: false,
          },
          privacy_policy: {
            type: "privacy_policy",
            title: "Privacy Policy",
            hasDocument: false,
          },
        },
      });
    } catch {
      // Ignore if unauthenticated or network error
    }
  },

  fetchPolicies: async () => {
    try {
      const res = await api.get<Record<PolicyType, PolicyDocument>>("/policies");
      if (res) {
        set({ policies: res });
        return res;
      }
    } catch (e) {
      console.error("Failed to fetch policies:", e);
    }
    return get().policies;
  },

  uploadPolicy: async (type: PolicyType, file: File, title?: string) => {
    const formData = new FormData();
    formData.append("file", file);
    if (title) formData.append("title", title);

    const res = await api.post<{ message: string; policy: PolicyDocument }>(
      `/policies/${type}`,
      formData,
    );

    if (res?.policy) {
      set((state) => ({
        policies: {
          ...state.policies,
          [type]: res.policy,
        },
      }));
      return res.policy;
    }
    throw new Error("Failed to upload policy document");
  },

  updatePolicySource: async (type: PolicyType, data: { sourceType: PolicySourceType; googleDocsUrl?: string; title?: string }) => {
    const payload: Record<string, any> = {
      source_type: data.sourceType,
    };
    if (data.googleDocsUrl !== undefined) {
      payload.google_docs_url = data.googleDocsUrl;
    }
    if (data.title) {
      payload.title = data.title;
    }

    const res = await api.put<{ message: string; policy: PolicyDocument }>(
      `/policies/${type}`,
      payload,
    );

    if (res?.policy) {
      set((state) => ({
        policies: {
          ...state.policies,
          [type]: res.policy,
        },
      }));
      return res.policy;
    }
    throw new Error("Failed to update policy source");
  },

  deletePolicy: async (type: PolicyType) => {
    const res = await api.delete<{ message: string; policy?: PolicyDocument }>(`/policies/${type}`);
    set((state) => ({
      policies: {
        ...state.policies,
        [type]: res?.policy || {
          type,
          title:
            state.policies[type]?.title ||
            (type === "member_policy" ? "Member Policy" : "Privacy Policy"),
          sourceType: "upload",
          googleDocsUrl: null,
          externalUrl: null,
          hasDocument: false,
          hasFile: false,
          hasGoogleDoc: false,
          fileName: null,
          fileSize: null,
          formattedSize: null,
          mimeType: null,
          uploadedBy: null,
          updatedAt: null,
          previewUrl: null,
          downloadUrl: null,
        },
      },
    }));
  },

  syncCurrentUser: async () => {
    try {
      const user = await api.get<User>("/me");
      const isImpersonating =
        Boolean(user.impersonation?.isImpersonating) ||
        (typeof window !== "undefined" &&
          localStorage.getItem("clubapp_is_impersonating") === "true" &&
          Boolean(localStorage.getItem("clubapp_original_admin_token")));

      set({
        currentUser: user,
        currentUserId: user.id,
        isImpersonating,
        impersonationAdmin: user.impersonation ?? get().impersonationAdmin,
      });
      if (!get().activeRole) {
        set({ activeRole: user.role });
      }
      if (typeof window !== "undefined") {
        localStorage.setItem("clubapp_user_id", user.id);
      }
      return user;
    } catch {
      set({
        currentUser: null,
        currentUserId: null,
        isImpersonating: false,
        impersonationAdmin: null,
      });
      if (typeof window !== "undefined") {
        localStorage.removeItem("clubapp_user_id");
        localStorage.removeItem("clubapp_token");
        localStorage.removeItem("clubapp_active_role");
        localStorage.removeItem("clubapp_original_admin_token");
        localStorage.removeItem("clubapp_original_admin_user_id");
        localStorage.removeItem("clubapp_original_admin_role");
        localStorage.removeItem("clubapp_original_admin_path");
        localStorage.removeItem("clubapp_is_impersonating");
      }
      return null;
    }
  },

  syncData: async () => {
    const requestToken =
      typeof window !== "undefined" ? localStorage.getItem("clubapp_token") : null;
    try {
      const syncRes = await api.get<{
        members: Member[];
        schedules: PlaySchedule[];
        upcomingPlaySessions?: PlaySchedule[];
        playInvites: PlayInvitation[];
        trainings: Training[];
        uniqueTrainingsCount: number;
        trainingInvites: TrainingInvitation[];
        trainingDates?: TrainingDate[];
        trainingUpdateRequests?: TrainingUpdateRequest[];
        settings: {
          locations: string[];
          coaches?: string[];
          matchTypes?: string[];
          venueTypes?: string[];
          proposalSlots?: ProposalSlotItem[];
          grades: string[];
          adultGrades?: string[];
          juniorGrades?: string[];
          holidays: string[];
          holidayItems?: HolidayItem[];
          playerPositions: string[];
          playerPositionItems?: PlayerPositionItem[];
          appName: string;
          appLogoText: string;
          appLogoBase64?: string | null;
          currency?: string;
          timezone?: string;
          mailHost?: string;
          mailPort?: string;
          mailUsername?: string;
          mailPassword?: string;
          mailEncryption?: string;
          mailFromAddress?: string;
          mailFromName?: string;
          emailPrimaryColor?: string;
          emailBgColor?: string;
          emailTextColor?: string;
          emailCardBgColor?: string;
          emailFooterText?: string;
          skipCreditConsumption?: boolean;
          cancellationLockHours?: number;
          debitTimingHours?: number;
          autoPublishRotation?: boolean;
          showGradeInCourtRotation?: boolean;
          adultDiscountPercent?: number;
          adultDiscountAmount?: number;
          adultDiscountMode?: "percent" | "amount";
          juniorDiscountPercent?: number;
          juniorDiscountAmount?: number;
          juniorDiscountMode?: "percent" | "amount";
          portalEyebrow?: string;
          portalTitle?: string;
          portalDescription?: string;
          emailTemplates?: Record<string, EmailTemplateDefinition>;
          [key: string]: any;
        };
        creditRequests: CreditRequest[];
        leagueGroups: LeagueGroup[];
        fixtures?: Fixture[];
        transactions?: Transaction[];
        users: User[];
      }>("/sync-data");

      if (
        typeof window !== "undefined" &&
        requestToken !== localStorage.getItem("clubapp_token")
      ) {
        return;
      }

      const {
        members,
        schedules,
        upcomingPlaySessions,
        playInvites,
        trainings,
        uniqueTrainingsCount,
        trainingInvites,
        trainingDates,
        trainingUpdateRequests,
        settings,
        creditRequests,
        leagueGroups,
        fixtures,
        users,
      } = syncRes;

      set({
        members,
        schedules,
        upcomingPlaySessions: upcomingPlaySessions || [],
        playInvites,
        trainings,
        uniqueTrainingsCount: uniqueTrainingsCount || 0,
        trainingInvites,
        trainingDates: trainingDates || [],
        trainingUpdateRequests: trainingUpdateRequests || [],
        locations: settings.locations,
        coaches: settings.coaches || ["Coach Lee", "Coach Alex", "Coach Sarah"],
        matchTypes: settings.matchTypes || ["Friendly", "League", "Tournament", "Practice"],
        venueTypes: settings.venueTypes || ["Home", "Away"],
        proposalSlots: settings.proposalSlots || [],
        grades: settings.grades,
        adultGrades: settings.adultGrades || [],
        juniorGrades: settings.juniorGrades || [],
        holidays: settings.holidays || [],
        holidayItems:
          settings.holidayItems || (settings.holidays || []).map((date) => ({ name: "", date })),
        playerPositions: settings.playerPositions || [],
        playerPositionItems:
          settings.playerPositionItems ||
          (settings.playerPositions || []).map((name) => ({ name, skipLeagueFee: false })),
        appName: settings.appName || "Connect App",
        appLogoText: settings.appLogoText || "C",
        appLogoBase64: settings.appLogoBase64 || "/logo.png",
        portalEyebrow: settings.portalEyebrow || "Private Member Portal",
        portalTitle:
          settings.portalTitle || "Run your badminton club without the spreadsheet chaos.",
        portalDescription:
          settings.portalDescription ||
          "Manage memberships, credits, court rotations, and training schedules in one premium, unified interface.",
        currency: settings.currency || "$",
        timezone: settings.timezone || "Europe/Dublin",
        mailHost: settings.mailHost || "",
        mailPort: settings.mailPort || "",
        mailUsername: settings.mailUsername || "",
        mailPassword: settings.mailPassword || "",
        mailEncryption: settings.mailEncryption || "",
        mailFromAddress: settings.mailFromAddress || "",
        mailFromName: settings.mailFromName || "",
        emailPrimaryColor: settings.emailPrimaryColor || "#10B981",
        emailBgColor: settings.emailBgColor || "#0C0F0E",
        emailTextColor: settings.emailTextColor || "#E8F0EE",
        emailCardBgColor: settings.emailCardBgColor || "#131916",
        emailFooterText: settings.emailFooterText || "",
        skipCreditConsumption: settings.skipCreditConsumption ?? false,
        cancellationLockHours: settings.cancellationLockHours ?? 24,
        debitTimingHours: settings.debitTimingHours ?? 24,
        autoPublishRotation: settings.autoPublishRotation ?? true,
        showGradeInCourtRotation: settings.showGradeInCourtRotation ?? false,
        adultDiscountPercent: settings.adultDiscountPercent ?? 0,
        adultDiscountAmount: settings.adultDiscountAmount ?? 0,
        adultDiscountMode:
          settings.adultDiscountMode === "amount" || settings.adultDiscountMode === "percent"
            ? settings.adultDiscountMode
            : (settings.adultDiscountAmount ?? 0) > 0 && (settings.adultDiscountPercent ?? 0) <= 0
              ? "amount"
              : "percent",
        juniorDiscountPercent: settings.juniorDiscountPercent ?? 0,
        juniorDiscountAmount: settings.juniorDiscountAmount ?? 0,
        juniorDiscountMode:
          settings.juniorDiscountMode === "amount" || settings.juniorDiscountMode === "percent"
            ? settings.juniorDiscountMode
            : (settings.juniorDiscountAmount ?? 0) > 0 && (settings.juniorDiscountPercent ?? 0) <= 0
              ? "amount"
              : "percent",
        emailTemplates: settings.emailTemplates || {},
        users,
        creditRequests,
        leagueGroups,
        fixtures: fixtures || [],
        // Prefer scoped transactions from sync when the API includes them
        ...(syncRes.transactions ? { transactions: syncRes.transactions } : {}),
      });

      // Fetch non-critical secondary data asynchronously in background
      void Promise.all([
        api.get<Rotation[]>("/rotations").catch(() => [] as Rotation[]),
        api.get<TrainingDate[]>("/training-dates").catch(() => [] as TrainingDate[]),
        // Keep as fallback when sync payload omits transactions
        syncRes.transactions
          ? Promise.resolve(syncRes.transactions)
          : api.get<Transaction[]>("/transactions").catch(() => [] as Transaction[]),
      ]).then(([rotations, trainingDates, transactions]) => {
        if (
          typeof window !== "undefined" &&
          requestToken !== localStorage.getItem("clubapp_token")
        ) {
          return;
        }
        set({ rotations, trainingDates, transactions });
      });
    } catch (e) {
      console.error("Failed to sync backend data:", e);
    }
  },

  register: async (u) => {
    const res = await api.post<{ message: string; user_id: string; email?: string }>(
      "/register",
      u,
    );
    return res.user_id;
  },

  verifyOtp: async (email, otp) => {
    await api.post("/register/verify-otp", { email, otp });
  },

  resendOtp: async (email) => {
    await api.post("/register/resend-otp", { email });
  },

  forgotPassword: async (email) => {
    return await api.post<{ message: string; maskedEmail: string }>("/forgot-password", { email });
  },

  verifyResetOtp: async (email, otp) => {
    return await api.post<{ message: string; verified?: boolean }>("/verify-reset-otp", {
      email,
      otp,
    });
  },

  resetPassword: async (email, otp, password, passwordConfirmation) => {
    return await api.post<{ message: string }>("/reset-password", {
      email,
      otp,
      password,
      password_confirmation: passwordConfirmation,
    });
  },

  login: async (email, password) => {
    if (typeof window !== "undefined") {
      localStorage.removeItem("clubapp_original_admin_token");
      localStorage.removeItem("clubapp_original_admin_user_id");
      localStorage.removeItem("clubapp_original_admin_role");
      localStorage.removeItem("clubapp_original_admin_path");
      localStorage.removeItem("clubapp_is_impersonating");
    }
    const res = await api.post<{ token: string; user: User }>("/login", { email, password });
    if (typeof window !== "undefined") {
      localStorage.setItem("clubapp_token", res.token);
      localStorage.setItem("clubapp_user_id", res.user.id);
      localStorage.setItem("clubapp_active_role", res.user.role);
    }
    set({
      currentUserId: res.user.id,
      currentUser: res.user,
      activeRole: res.user.role,
      isImpersonating: false,
      impersonationAdmin: null,
    });
    return res.user;
  },

  loginAs: async (memberId, onBeforeStateChange) => {
    // Preserve the original Admin session before impersonation
    if (typeof window !== "undefined") {
      const currentAdminToken = localStorage.getItem("clubapp_token");
      const currentAdminId = localStorage.getItem("clubapp_user_id");
      const currentAdminRole = localStorage.getItem("clubapp_active_role") || "admin";
      const currentPath = window.location.pathname + window.location.search;

      if (currentAdminToken) {
        localStorage.setItem("clubapp_original_admin_token", currentAdminToken);
        if (currentAdminId) {
          localStorage.setItem("clubapp_original_admin_user_id", currentAdminId);
        }
        localStorage.setItem("clubapp_original_admin_role", currentAdminRole);
        localStorage.setItem("clubapp_original_admin_path", currentPath || "/members");
        localStorage.setItem("clubapp_is_impersonating", "true");
      }
    }

    const res = await api.post<{
      token: string;
      user: User;
      impersonation?: ImpersonationInfo;
    }>(`/members/${memberId}/login-as`);

    if (typeof window !== "undefined") {
      localStorage.setItem("clubapp_token", res.token);
      localStorage.setItem("clubapp_user_id", res.user.id);
      localStorage.setItem("clubapp_active_role", res.user.role);
    }

    if (onBeforeStateChange) {
      await onBeforeStateChange();
    }

    set({
      currentUserId: res.user.id,
      currentUser: res.user,
      activeRole: res.user.role,
      isImpersonating: true,
      impersonationAdmin: res.impersonation ?? null,
    });

    await get().syncData();
    return res.user;
  },

  exitLoginAs: async (onNavigate) => {
    if (get().isExitingImpersonation) {
      const returnPath =
        (typeof window !== "undefined"
          ? localStorage.getItem("clubapp_original_admin_path")
          : null) || "/members";
      return { adminUser: get().currentUser, returnPath };
    }

    const adminToken =
      typeof window !== "undefined"
        ? localStorage.getItem("clubapp_original_admin_token")
        : null;
    const adminUserId =
      typeof window !== "undefined"
        ? localStorage.getItem("clubapp_original_admin_user_id")
        : null;
    const adminRole =
      (typeof window !== "undefined"
        ? localStorage.getItem("clubapp_original_admin_role")
        : null) || "admin";
    const returnPath =
      (typeof window !== "undefined"
        ? localStorage.getItem("clubapp_original_admin_path")
        : null) || "/members";

    let isRedirecting = false;
    set({ isExitingImpersonation: true });
    setSuppress401Redirect(true);

    try {
      // 1. Ask backend to terminate the impersonation session and revoke member token
      try {
        await api.post("/exit-login-as");
      } catch (e) {
        console.warn("Backend exit impersonation call failed or token already revoked", e);
      }

      // 2. Clear impersonation backup keys
      if (typeof window !== "undefined") {
        localStorage.removeItem("clubapp_original_admin_token");
        localStorage.removeItem("clubapp_original_admin_user_id");
        localStorage.removeItem("clubapp_original_admin_role");
        localStorage.removeItem("clubapp_original_admin_path");
        localStorage.removeItem("clubapp_is_impersonating");
      }

      // 3. Ensure we have preserved Admin token
      if (!adminToken) {
        isRedirecting = true;
        if (typeof window !== "undefined") {
          localStorage.removeItem("clubapp_token");
          localStorage.removeItem("clubapp_user_id");
          localStorage.removeItem("clubapp_active_role");
          window.location.href = "/login";
        }
        set({
          currentUserId: null,
          currentUser: null,
          activeRole: null,
          isImpersonating: false,
          impersonationAdmin: null,
        });
        throw new Error("Admin session not found. Please log in again.");
      }

      // 4. Restore Admin token and user details to localStorage
      if (typeof window !== "undefined") {
        localStorage.setItem("clubapp_token", adminToken);
        if (adminUserId) {
          localStorage.setItem("clubapp_user_id", adminUserId);
        }
        localStorage.setItem("clubapp_active_role", adminRole);
      }

      // 5. Verify the restored Admin session with the backend without mutating UI state prematurely
      let adminUser: User | null = null;
      try {
        adminUser = await api.get<User>("/me");
      } catch {
        isRedirecting = true;
        if (typeof window !== "undefined") {
          localStorage.removeItem("clubapp_user_id");
          localStorage.removeItem("clubapp_token");
          localStorage.removeItem("clubapp_active_role");
          window.location.href = "/login";
        }
        set({
          currentUserId: null,
          currentUser: null,
          activeRole: null,
          isImpersonating: false,
          impersonationAdmin: null,
        });
        throw new Error("Admin session has expired. Please log in again.");
      }

      if (!adminUser || adminUser.role !== "admin") {
        isRedirecting = true;
        if (typeof window !== "undefined") {
          localStorage.removeItem("clubapp_token");
          localStorage.removeItem("clubapp_user_id");
          localStorage.removeItem("clubapp_active_role");
          window.location.href = "/login";
        }
        set({
          currentUserId: null,
          currentUser: null,
          activeRole: null,
          isImpersonating: false,
          impersonationAdmin: null,
        });
        throw new Error("Admin session has expired. Please log in again.");
      }

      if (typeof window !== "undefined") {
        localStorage.setItem("clubapp_user_id", adminUser.id);
        localStorage.setItem("clubapp_active_role", "admin");
      }

      // 6. Atomically switch to the verified Admin session
      set({
        currentUserId: adminUser.id,
        currentUser: adminUser,
        activeRole: "admin",
        isImpersonating: false,
        impersonationAdmin: null,
      });

      // 7. Navigate to the Admin return route and sync Admin data concurrently before revealing UI
      const syncPromise = get().syncData();
      if (onNavigate) {
        await onNavigate(returnPath);
      }
      await syncPromise;

      return { adminUser, returnPath };
    } finally {
      setSuppress401Redirect(false);
      if (!isRedirecting) {
        set({ isExitingImpersonation: false });
      }
    }
  },

  logout: async () => {
    try {
      await api.post("/logout");
    } catch (e) {
      console.warn("Backend logout failed or session already terminated", e);
    }
    if (typeof window !== "undefined") {
      localStorage.removeItem("clubapp_token");
      localStorage.removeItem("clubapp_user_id");
      localStorage.removeItem("clubapp_active_role");
      localStorage.removeItem("clubapp_original_admin_token");
      localStorage.removeItem("clubapp_original_admin_user_id");
      localStorage.removeItem("clubapp_original_admin_role");
      localStorage.removeItem("clubapp_original_admin_path");
      localStorage.removeItem("clubapp_is_impersonating");
    }
    set({
      currentUserId: null,
      currentUser: null,
      activeRole: null,
      isImpersonating: false,
      impersonationAdmin: null,
    });
  },

  approveUser: async (id, opts) => {
    await api.post<{ user: User }>(`/users/${id}/approve`, opts);
    await get().syncData();
  },

  approveAllUsers: async () => {
    await api.post<{ users: User[] }>("/users/approve-all");
    await get().syncData();
  },

  rejectUser: async (id) => {
    await api.post<{ user: User }>(`/users/${id}/reject`);
    await get().syncData();
  },

  setUserRole: async (id, role) => {
    const res = await api.patch<{ user: User }>(`/users/${id}/role`, { role });
    // If the active user updated their own role, update local state
    const currentUser = get().currentUser;
    if (currentUser && currentUser.id === id) {
      set({ currentUser: res.user });
    }
    await get().syncData();
  },

  addMember: async (m, createLogin = false) => {
    const { address, password, ...member } = m;
    const payload = createLogin ? { ...member, createLogin: true, address, password } : member;
    await api.post<Member>("/members", payload);
    await get().syncData();
  },

  updateMember: async (id, patch) => {
    await api.patch<Member>(`/members/${id}`, patch);
    await get().syncData();
  },

  deleteMember: async (id) => {
    await api.delete(`/members/${id}`);
    await get().syncData();
  },

  bulkDeleteMembers: async (ids) => {
    const unique = [...new Set(ids.filter(Boolean))];
    if (unique.length === 0) return 0;
    const res = await api.post<{ deletedCount?: number }>("/members/bulk-delete", { ids: unique });
    await get().syncData();
    return res.deletedCount ?? unique.length;
  },

  approveJunior: async (id, opts = {}) => {
    await api.post(`/members/${id}/approve`, opts);
    await get().syncData();
  },

  rejectJunior: async (id) => {
    await api.post(`/members/${id}/reject`);
    await get().syncData();
  },

  requestCredit: async (memberId, amount, date, type = "credit", reason) => {
    await api.post<CreditRequest>("/credit-requests", {
      memberId: memberId || undefined,
      amount,
      date,
      type,
      reason,
    });
    await get().syncData();
  },

  approveCredit: async (id) => {
    await api.post<{ request: CreditRequest; memberCredit: number }>(
      `/credit-requests/${id}/approve`,
    );
    await get().syncData();
  },

  approveAllCredits: async () => {
    await api.post<{ requests: CreditRequest[] }>("/credit-requests/approve-all");
    await get().syncData();
  },

  rejectCredit: async (id) => {
    await api.post<{ request: CreditRequest }>(`/credit-requests/${id}/reject`);
    await get().syncData();
  },

  deleteCreditRequest: async (id) => {
    await api.delete(`/credit-requests/${id}`);
    await get().syncData();
    const transactions = await api
      .get<Transaction[]>("/transactions")
      .catch(() => [] as Transaction[]);
    set({ transactions });
  },

  deleteTransaction: async (id) => {
    await api.delete(`/transactions/${id}`);
    await get().syncData();
    const transactions = await api
      .get<Transaction[]>("/transactions")
      .catch(() => [] as Transaction[]);
    set({ transactions });
  },

  createSchedule: async (sc) => {
    await api.post<PlaySchedule>("/schedules", sc);
    await get().syncData();
  },

  updateSchedule: async (id, patch) => {
    await api.patch<PlaySchedule>(`/schedules/${id}`, patch);
    await get().syncData();
  },

  releaseSchedule: async (id) => {
    const res = await api.post<{
      schedule: PlaySchedule;
      invitations: PlayInvitation[];
      message?: string;
      inviteCount?: number;
    }>(`/schedules/${id}/release`);
    await get().syncData();
    return { message: res.message, inviteCount: res.inviteCount };
  },

  closeSchedule: async (id) => {
    await api.post<{ schedule: PlaySchedule }>(`/schedules/${id}/close`);
    await get().syncData();
  },

  cancelSchedule: async (id, reason) => {
    await api.post<{ schedule: PlaySchedule }>(`/schedules/${id}/cancel`, { reason });
    await get().syncData();
  },

  deleteSchedule: async (id) => {
    const sch = get().schedules.find((item) => item.id === id);
    if (sch && sch.status !== "cancelled") {
      const hasAccepted = get().playInvites.some(
        (i) => i.scheduleId === id && i.status === "accepted",
      );
      if (hasAccepted) {
        throw new Error(
          "Cannot delete schedule with accepted invitations. Cancel the schedule first.",
        );
      }
    }
    await api.delete(`/schedules/${id}`);
    await get().syncData();
  },

  publishSchedule: async (id) => {
    await api.post<{ schedule: PlaySchedule }>(`/schedules/${id}/publish`);
    await get().syncData();
  },

  respondPlay: async (inviteId, status) => {
    const res = await api.post<PlayInvitation & { promoted?: PlayInvitation }>(
      `/play-invitations/${inviteId}/respond`,
      { status },
    );
    const { promoted, ...updated } = res;

    // Apply response immediately so the UI flips Accept → Decline without waiting
    set((state) => ({
      playInvites: state.playInvites.map((i) => {
        if (i.id === inviteId) return { ...i, ...updated };
        if (promoted && i.id === promoted.id) return { ...i, ...promoted };
        return i;
      }),
    }));

    // Refresh invites + member balances / transactions (fee debited or refunded on accept/cancel)
    await get().syncData();

    const playInvites = get().playInvites;
    return playInvites.find((i) => i.id === inviteId) ?? updated;
  },

  enrollPlay: async (scheduleId, memberIds, autoAccept = false) => {
    const res = await api.post<{
      invitations?: PlayInvitation[];
    }>(`/schedules/${scheduleId}/enroll`, { memberIds, autoAccept });
    const created = res.invitations ?? [];
    if (created.length === 0) {
      // Fallback: light refresh of invites only
      const playInvites = await api.get<PlayInvitation[]>("/play-invitations");
      set({ playInvites });
      return;
    }
    set((state) => {
      const byId = new Map(state.playInvites.map((i) => [i.id, i]));
      for (const inv of created) byId.set(inv.id, { ...byId.get(inv.id), ...inv });
      return { playInvites: Array.from(byId.values()) };
    });
    if (autoAccept) {
      await get().syncData();
    }
  },

  fetchSchedulePlayers: async (scheduleId) => {
    return api.get<PlayInvitation[]>(`/schedules/${scheduleId}/players`);
  },

  generateRotation: async (scheduleId) => {
    await api.post<{ schedule: PlaySchedule; rotation: Rotation }>(
      `/schedules/${scheduleId}/rotate`,
    );
    await get().syncData();
  },

  updateRotation: async (scheduleId, rounds) => {
    await api.patch<{ schedule: PlaySchedule; rotation: Rotation }>(
      `/schedules/${scheduleId}/rotation`,
      { rounds },
    );
    await get().syncData();
  },

  updateRotationShowGrades: async (scheduleId, showMemberGrades) => {
    await api.patch<{ schedule: PlaySchedule; rotation: Rotation }>(
      `/schedules/${scheduleId}/rotation/show-grades`,
      { showMemberGrades },
    );
    await get().syncData();
  },

  replacePlayPlayer: async (scheduleId, outgoingMemberId, replacementMemberId) => {
    const res = await api.post<{
      message?: string;
      schedule: PlaySchedule;
      rotation?: Rotation | null;
      invitations: PlayInvitation[];
    }>(`/schedules/${scheduleId}/replace-player`, {
      outgoingMemberId,
      replacementMemberId,
    });
    await get().syncData();
    return res;
  },

  revertRotation: async (scheduleId) => {
    await api.post<{ schedule: PlaySchedule }>(`/schedules/${scheduleId}/revert-rotation`);
    await get().syncData();
  },

  createTraining: async (t) => {
    await api.post<Training>("/trainings", t);
    await get().syncData();
  },

  updateTraining: async (id, patch) => {
    await api.patch<Training>(`/trainings/${id}`, patch);
    await get().syncData();
  },

  deleteTraining: async (id) => {
    const t = get().trainings.find((item) => item.id === id);
    if (t && t.status !== "cancelled") {
      const parentId = t.parentId || t.id;
      const series = get().trainings.filter((item) => (item.parentId || item.id) === parentId);
      const sessionIds = new Set(series.map((item) => item.id));
      const hasAccepted = (get().trainingInvites ?? []).some(
        (i) => sessionIds.has(i.trainingId) && i.status === "accepted",
      );
      if (hasAccepted) {
        throw new Error(
          "Cannot delete training program with accepted invitations. Cancel the training first.",
        );
      }
    }
    await api.delete(`/trainings/${id}`);
    await get().syncData();
  },

  cancelTraining: async (id, reason) => {
    await api.post<{ training: Training }>(`/trainings/${id}/cancel`, { reason });
    await get().syncData();
  },

  closeTraining: async (id) => {
    await api.post<{ training: Training }>(`/trainings/${id}/close`);
    await get().syncData();
  },

  releaseTraining: async (trainingId, memberIds) => {
    const res = await api.post<{
      training: Training;
      invitations: TrainingInvitation[];
      dates: TrainingDate[];
      message?: string;
    }>(`/trainings/${trainingId}/release`, { memberIds: memberIds ?? [] });
    await get().syncData();
    return { message: res.message };
  },

  enrollTraining: async (trainingId, memberIds) => {
    await api.post(`/trainings/${trainingId}/enroll`, { memberIds });
    await get().syncData();
  },

  registerTrainingJunior: async (trainingId, memberId, status) => {
    await api.post(`/trainings/${trainingId}/register`, { memberId, status });
    await get().syncData();
  },

  respondTraining: async (inviteId, status) => {
    await api.post<TrainingInvitation>(`/training-invitations/${inviteId}/respond`, { status });
    await get().syncData();
  },

  respondTrainingBulk: async (inviteIds, status) => {
    await api.post(`/training-invitations/respond-bulk`, { inviteIds, status });
    await get().syncData();
  },

  markAttendance: async (dateId, attended) => {
    await api.patch<TrainingDate>(`/training-dates/${dateId}/attendance`, {
      attended,
    });
    await get().syncData();
  },

  ensureTrainingDate: async (trainingId, memberId) => {
    return api.post<TrainingDate>(`/training-dates/ensure`, {
      trainingId,
      memberId,
    });
  },

  updateMemberTrainingInvitation: async (trainingId, memberId, sessionIds, forceAccept = false) => {
    const res = await api.post<{ message?: string }>(
      `/trainings/${trainingId}/update-member-invitation`,
      {
        memberId,
        sessionIds,
        forceAccept,
      },
    );
    await get().syncData();
    return { message: res.message };
  },

  sendTrainingAcceptReminders: async (trainingId) => {
    const res = await api.post<{ message?: string; sentCount?: number; skippedCount?: number }>(
      `/trainings/${trainingId}/send-accept-reminders`,
    );
    return {
      message: res.message,
      sentCount: res.sentCount,
      skippedCount: res.skippedCount,
    };
  },

  processTrainingRefund: async (dateId, refundType) => {
    await api.post(`/training-dates/${dateId}/process-refund`, { refundType });
    await get().syncData();
  },

  processOverpaymentRefund: async (trainingId, memberId, amount) => {
    const res = await api.post<{ message: string }>(
      `/trainings/${trainingId}/process-overpayment-refund`,
      {
        memberId,
        amount,
      },
    );
    await get().syncData();
    return res;
  },

  sendTrainingUpdateRequest: async (
    trainingId,
    memberId,
    existingSessionIds,
    newSessionIds,
    additionalAmount,
    previouslyPaidAmount,
    updatedMonthlyFee,
    newPerSessionFee,
  ) => {
    const res = await api.post<{ message?: string; updateRequest?: TrainingUpdateRequest }>(
      `/trainings/${trainingId}/send-update-request`,
      {
        memberId,
        existingSessionIds,
        newSessionIds,
        additionalAmount,
        previouslyPaidAmount,
        updatedMonthlyFee,
        newPerSessionFee,
      },
    );
    await get().syncData();
    return { message: res.message, updateRequest: res.updateRequest };
  },

  respondTrainingUpdateRequest: async (requestId, status) => {
    const res = await api.post<{ message?: string; updateRequest?: TrainingUpdateRequest }>(
      `/training-update-requests/${requestId}/respond`,
      {
        status,
      },
    );
    await get().syncData();
    return { message: res.message, updateRequest: res.updateRequest };
  },

  updateSettings: async (settings) => {
    const updated = await api.post<{
      locations: string[];
      coaches?: string[];
      grades: string[];
      adultGrades?: string[];
      juniorGrades?: string[];
      proposalSlots?: ProposalSlotItem[];
      holidays: string[];
      holidayItems?: HolidayItem[];
      playerPositions: string[];
      playerPositionItems?: PlayerPositionItem[];
      appName: string;
      appLogoText: string;
      appLogoBase64: string | null;
      currency: string;
      timezone: string;
      mailHost: string;
      mailPort: string;
      mailUsername: string;
      mailPassword: string;
      mailEncryption: string;
      mailFromAddress: string;
      mailFromName: string;
      emailPrimaryColor: string;
      emailBgColor: string;
      emailTextColor: string;
      emailCardBgColor: string;
      emailFooterText: string;
      skipCreditConsumption: boolean;
      cancellationLockHours: number;
      debitTimingHours: number;
      autoPublishRotation: boolean;
      showGradeInCourtRotation: boolean;
      adultDiscountPercent: number;
      adultDiscountAmount: number;
      adultDiscountMode: "percent" | "amount";
      juniorDiscountPercent: number;
      juniorDiscountAmount: number;
      juniorDiscountMode: "percent" | "amount";
      emailTemplates?: Record<string, EmailTemplateDefinition>;
    }>("/settings", settings);
    set({
      locations: updated.locations,
      coaches: updated.coaches || ["Coach Lee", "Coach Alex", "Coach Sarah"],
      grades: updated.grades,
      adultGrades: updated.adultGrades || [],
      juniorGrades: updated.juniorGrades || [],
      proposalSlots: updated.proposalSlots || [],
      holidays: updated.holidays || [],
      holidayItems:
        updated.holidayItems || (updated.holidays || []).map((date) => ({ name: "", date })),
      playerPositions: updated.playerPositions || [],
      playerPositionItems:
        updated.playerPositionItems ||
        (updated.playerPositions || []).map((name) => ({ name, skipLeagueFee: false })),
      appName: updated.appName,
      appLogoText: updated.appLogoText,
      appLogoBase64: updated.appLogoBase64,
      currency: updated.currency,
      timezone: updated.timezone || "Europe/Dublin",
      mailHost: updated.mailHost,
      mailPort: updated.mailPort,
      mailUsername: updated.mailUsername,
      mailPassword: updated.mailPassword,
      mailEncryption: updated.mailEncryption,
      mailFromAddress: updated.mailFromAddress,
      mailFromName: updated.mailFromName,
      emailPrimaryColor: updated.emailPrimaryColor,
      emailBgColor: updated.emailBgColor,
      emailTextColor: updated.emailTextColor,
      emailCardBgColor: updated.emailCardBgColor,
      emailFooterText: updated.emailFooterText,
      skipCreditConsumption: updated.skipCreditConsumption,
      cancellationLockHours: updated.cancellationLockHours,
      debitTimingHours: updated.debitTimingHours,
      autoPublishRotation: updated.autoPublishRotation ?? true,
      showGradeInCourtRotation: updated.showGradeInCourtRotation ?? false,
      adultDiscountPercent: updated.adultDiscountPercent ?? 0,
      adultDiscountAmount: updated.adultDiscountAmount ?? 0,
      adultDiscountMode:
        updated.adultDiscountMode === "amount" || updated.adultDiscountMode === "percent"
          ? updated.adultDiscountMode
          : "percent",
      juniorDiscountPercent: updated.juniorDiscountPercent ?? 0,
      juniorDiscountAmount: updated.juniorDiscountAmount ?? 0,
      juniorDiscountMode:
        updated.juniorDiscountMode === "amount" || updated.juniorDiscountMode === "percent"
          ? updated.juniorDiscountMode
          : "percent",
      emailTemplates: updated.emailTemplates || {},
    });
    await get().syncData();
  },

  updateProfile: async (profile) => {
    const res = await api.post<{ message: string; user: User }>("/profile", profile);
    const members = await api.get<Member[]>("/members");
    set((s) => ({
      currentUser: res.user,
      users: s.users.map((u) => (u.id === res.user.id ? res.user : u)),
      members,
    }));
  },

  testSmtp: async (settings) => {
    return await api.post<{ status: string; message: string }>("/settings/test-smtp", settings);
  },

  createLeagueGroup: async (g) => {
    await api.post<LeagueGroup>("/league-groups", g);
    await get().syncData();
  },

  updateLeagueGroup: async (id, patch) => {
    await api.patch<LeagueGroup>(`/league-groups/${id}`, patch);
    await get().syncData();
  },

  deleteLeagueGroup: async (id) => {
    await api.delete(`/league-groups/${id}`);
    await get().syncData();
  },

  createFixture: async (f) => {
    const res = await api.post<Fixture>("/fixtures", f);
    set((state) => ({ fixtures: [...state.fixtures, res] }));
    await get().syncData();
    return res;
  },

  updateFixture: async (id, patch) => {
    const res = await api.patch<Fixture>(`/fixtures/${id}`, patch);
    set((state) => {
      const exists = state.fixtures.some((item) => item.id === id);
      return {
        fixtures: exists
          ? state.fixtures.map((item) => (item.id === id ? res : item))
          : [...state.fixtures, res],
      };
    });
    await get().syncData();
    return res;
  },

  fetchFixtureById: async (id: string) => {
    try {
      const fixture = await api.get<Fixture>(`/fixtures/${id}`);
      set((state) => {
        const exists = state.fixtures.some((f) => f.id === id);
        return {
          fixtures: exists
            ? state.fixtures.map((f) => (f.id === id ? fixture : f))
            : [...state.fixtures, fixture],
        };
      });
      return fixture;
    } catch {
      return null;
    }
  },

  deleteFixture: async (id) => {
    await api.delete(`/fixtures/${id}`);
    set((state) => ({
      fixtures: state.fixtures.filter((item) => item.id !== id),
    }));
    await get().syncData();
  },

  bulkDeleteFixtures: async (ids) => {
    const unique = [...new Set(ids.filter(Boolean))];
    if (unique.length === 0) return 0;
    const res = await api.post<{ deletedCount?: number }>("/fixtures/bulk-delete", { ids: unique });
    const drop = new Set(unique);
    set((state) => ({
      fixtures: state.fixtures.filter((item) => !drop.has(item.id)),
    }));
    await get().syncData();
    return res.deletedCount ?? unique.length;
  },

  sendFixtureMail: async (fixtureId?: string, payload?: Partial<Fixture>) => {
    const url = fixtureId ? `/fixtures/${fixtureId}/send-mail` : `/fixtures/send-mail`;
    const res = await api.post<{
      message: string;
      email_sent?: boolean;
      emailSent?: boolean;
      recipients?: string[];
      to?: string[];
      cc?: string[];
    }>(url, payload || {});
    if (fixtureId) {
      set((state) => ({
        fixtures: state.fixtures.map((f) =>
          f.id === fixtureId
            ? {
                ...f,
                emailSent: true,
                email_sent: true,
                emailSentAt: new Date().toISOString(),
                email_sent_at: new Date().toISOString(),
              }
            : f
        ),
      }));
    }
    return res;
  },

  sendFixtureProposal: async (fixtureId: string, payload?: Partial<Fixture>) => {
    const res = await api.post<{
      message: string;
      to?: string[];
      fixture?: Fixture;
    }>(`/fixtures/${fixtureId}/send-proposal`, payload || {});
    if (res.fixture) {
      set((state) => {
        const exists = state.fixtures.some((f) => f.id === fixtureId);
        return {
          fixtures: exists
            ? state.fixtures.map((f) => (f.id === fixtureId ? res.fixture! : f))
            : [...state.fixtures, res.fixture!],
        };
      });
    }
    return res;
  },

  setActiveRole: (role: Role) => {
    if (typeof window !== "undefined") {
      localStorage.setItem("clubapp_active_role", role);
    }
    set({ activeRole: role });
  },

  bulkUploadMembers: async (file: File, options?: { allowExamples?: boolean }) => {
    const formData = new FormData();
    formData.append("file", file);
    if (options?.allowExamples) {
      formData.append("allow_examples", "1");
    }
    const res = await api.post<{ createdCount?: number }>("/members/bulk-upload", formData);
    await get().syncData();
    return res.createdCount ?? 0;
  },

  fetchAdminRoles: async () => {
    try {
      const roles = await api.get<AdminRole[]>("/admin-roles");
      set({ adminRoles: roles });
    } catch {
      /* non-admin */
    }
  },

  fetchAllPermissions: async () => {
    try {
      const grouped = await api.get<Record<string, Omit<Permission, "module">[]>>(
        "/admin-roles/permissions",
      );
      const flat: Permission[] = Object.entries(grouped).flatMap(([module, perms]) =>
        perms.map((p) => ({ ...p, module })),
      );
      set({ allPermissions: flat });
    } catch {
      /* non-admin */
    }
  },

  fetchAdminUsers: async () => {
    try {
      const users = await api.get<User[]>("/admin-users");
      set({ adminUsers: users });
    } catch {
      /* non-admin */
    }
  },

  createAdminRole: async (role) => {
    await api.post("/admin-roles", role);
    await get().fetchAdminRoles();
  },

  updateAdminRole: async (id, patch) => {
    await api.patch(`/admin-roles/${id}`, patch);
    await get().fetchAdminRoles();
  },

  deleteAdminRole: async (id) => {
    await api.delete(`/admin-roles/${id}`);
    await get().fetchAdminRoles();
  },

  createAdminUser: async (u) => {
    await api.post("/admin-users", u);
    await get().fetchAdminUsers();
  },

  updateAdminUser: async (id, patch) => {
    await api.patch(`/admin-users/${id}`, patch);
    await get().fetchAdminUsers();
  },

  deleteAdminUser: async (id) => {
    await api.delete(`/admin-users/${id}`);
    await get().fetchAdminUsers();
  },

  resetAdminPassword: async (id, password) => {
    await api.post(`/admin-users/${id}/reset-password`, { password });
  },
}));

export function useCurrentUser() {
  return useStore((s) => s.currentUser);
}

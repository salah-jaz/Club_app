import { describe, expect, it } from "bun:test";
import { memberHasPlayScheduleAccess } from "./permissions";
import type { Member, User } from "./types";

const makeUser = (overrides: Partial<User> = {}): Pick<User, "id" | "role"> => ({
  id: "u_1",
  role: "member",
  ...overrides,
});

const makeMember = (overrides: Partial<Member> = {}): Member => ({
  id: "m_1",
  userId: "u_1",
  parentMemberId: null,
  firstName: "Jane",
  lastName: "Doe",
  dob: "1990-01-01",
  email: "jane@example.com",
  sex: "female",
  memberType: "adult",
  membership: false,
  trainingEligible: false,
  playEligible: false,
  skipCreditConsumption: false,
  applyDiscount: false,
  grade: "A",
  biMemberId: "",
  status: "active",
  credit: 0,
  ...overrides,
});

describe("memberHasPlayScheduleAccess", () => {
  it("returns true when the adult member has Club membership enabled", () => {
    expect(
      memberHasPlayScheduleAccess(makeUser(), [makeMember({ membership: true })]),
    ).toBe(true);
  });

  it("returns false when the adult member has Club membership disabled", () => {
    expect(
      memberHasPlayScheduleAccess(makeUser(), [makeMember({ membership: false })]),
    ).toBe(false);
  });

  it("toggles access off and back on when Club membership is updated", () => {
    const enabled = makeMember({ membership: true });
    expect(memberHasPlayScheduleAccess(makeUser(), [enabled])).toBe(true);

    const disabled = { ...enabled, membership: false };
    expect(memberHasPlayScheduleAccess(makeUser(), [disabled])).toBe(false);

    const reEnabled = { ...disabled, membership: true };
    expect(memberHasPlayScheduleAccess(makeUser(), [reEnabled])).toBe(true);
  });

  it("returns false when adult has no membership and junior is not play-eligible", () => {
    expect(
      memberHasPlayScheduleAccess(makeUser(), [
        makeMember({ id: "m_adult", membership: false }),
        makeMember({
          id: "m_junior",
          memberType: "junior",
          parentMemberId: "m_adult",
          membership: true,
          playEligible: false,
        }),
      ]),
    ).toBe(false);
  });

  it("returns true when adult has no membership but a junior has membership and playEligible", () => {
    expect(
      memberHasPlayScheduleAccess(makeUser(), [
        makeMember({ id: "m_adult", membership: false }),
        makeMember({
          id: "m_junior",
          memberType: "junior",
          parentMemberId: "m_adult",
          membership: true,
          playEligible: true,
        }),
      ]),
    ).toBe(true);
  });

  it("ignores members belonging to other users", () => {
    expect(
      memberHasPlayScheduleAccess(makeUser({ id: "u_1" }), [
        makeMember({ id: "m_other", userId: "u_2", membership: true }),
      ]),
    ).toBe(false);
  });
});

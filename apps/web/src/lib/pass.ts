// Server-only: the visitor pass. A real browser asks for one in the background (POST /api/pass, components/security/
// VisitPass.tsx) and sends it back as a cookie. The API starts paid store fetches only for visitors who have one, so
// programs that just download pages see saved products and cost nothing. See apps/api LiveQuota.
import { createHmac, randomBytes, timingSafeEqual } from "node:crypto";

export const PASS_COOKIE = "sr-pass";
/** Readable by the page: "a pass is there until this cookie ends". Holds no secret. */
export const PASS_MARK = "sr-pass-ok";
export const PASS_HOURS = 24;

const sign = (body: string) => createHmac("sha256", process.env.INTERNAL_API_KEY ?? "").update(`visitor-pass|${body}`).digest("base64url");

/** "<visitor id>.<ends at>.<signature>" */
export function issuePass(): string {
  const body = `${randomBytes(16).toString("hex")}.${Date.now() + PASS_HOURS * 3_600_000}`;
  return `${body}.${sign(body)}`;
}

/** The visitor id of a valid pass, or null. */
export function readPass(raw: string | undefined | null): string | null {
  const m = /^([a-f0-9]{32})\.(\d{13})\.([\w-]{43})$/.exec(raw ?? "");
  if (!m || !process.env.INTERNAL_API_KEY || Number(m[2]) < Date.now()) return null;
  const a = Buffer.from(m[3]);
  const b = Buffer.from(sign(`${m[1]}.${m[2]}`));
  return a.length === b.length && timingSafeEqual(a, b) ? m[1] : null;
}

/** The visitor id from a request's headers. */
export function passFrom(h: Headers): string | null {
  return readPass(new RegExp(`(?:^|;\\s*)${PASS_COOKIE}=([^;]+)`).exec(h.get("cookie") ?? "")?.[1]);
}

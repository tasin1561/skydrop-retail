import { NextResponse } from "next/server";
import { clientIp, isCrossSite } from "@/lib/clientIp";
import { issuePass, PASS_COOKIE, PASS_HOURS, PASS_MARK } from "@/lib/pass";

const PROGRAM = /bot|crawl|spider|curl|wget|python|httpx|scrapy|headless|phantomjs|puppeteer|playwright|selenium|java\/|go-http|axios|node/i;

/** Cloudflare Turnstile, when its keys are set; without them the page's own script asking is the check. */
async function human(token: unknown, ip: string): Promise<boolean> {
  const secret = process.env.TURNSTILE_SECRET_KEY;
  if (!secret || !process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY) return true;
  if (typeof token !== "string" || !token) return false;
  try {
    const r = await fetch("https://challenges.cloudflare.com/turnstile/v0/siteverify", {
      method: "POST",
      body: new URLSearchParams({ secret, response: token, ...(ip ? { remoteip: ip } : {}) }),
      signal: AbortSignal.timeout(6000),
    });
    return Boolean(((await r.json()) as { success?: boolean }).success);
  } catch {
    return false;
  }
}

export async function POST(req: Request) {
  const ua = req.headers.get("user-agent") ?? "";
  const body = (await req.json().catch(() => null)) as { auto?: unknown; token?: unknown } | null;
  if (isCrossSite(req) || !ua || PROGRAM.test(ua) || !body || body.auto !== false || !(await human(body.token, clientIp(req.headers)))) {
    return NextResponse.json({ ok: false }, { status: 403, headers: { "Cache-Control": "no-store" } });
  }
  const res = NextResponse.json({ ok: true }, { headers: { "Cache-Control": "no-store" } });
  const base = { path: "/", sameSite: "lax" as const, secure: process.env.NODE_ENV === "production" };
  res.cookies.set(PASS_COOKIE, issuePass(), { ...base, httpOnly: true, maxAge: PASS_HOURS * 3600 });
  // ends a little earlier, so the page renews the pass before it runs out
  res.cookies.set(PASS_MARK, "1", { ...base, maxAge: PASS_HOURS * 3600 - 900 });
  return res;
}

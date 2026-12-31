"use client";

// The browser's side of the visitor pass (lib/pass.ts). VisitPass gets one quietly on the first page; VisitCheck is
// shown when a page needed live results before the pass was there: it gets the pass and loads the page again.
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { solveTurnstile } from "@/components/security/Turnstile";
import { useT } from "@/i18n/client";

let running: Promise<boolean> | null = null;

function getPass(): Promise<boolean> {
  running ??= (async () => {
    try {
      const token = await solveTurnstile();
      const r = await fetch("/api/pass", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ auto: Boolean(navigator.webdriver), token }),
      });
      return r.ok;
    } catch {
      return false;
    }
  })().finally(() => {
    running = null;
  });
  return running;
}

export function VisitPass() {
  useEffect(() => {
    if (!document.cookie.includes("sr-pass-ok=1")) void getPass();
  }, []);
  return null;
}

/** quiet: the page already shows saved results, so nothing is said unless it fails (and then only the results stay). */
export function VisitCheck({ quiet = false }: { quiet?: boolean }) {
  const router = useRouter();
  const { t } = useT();
  const asked = useRef(false);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (asked.current) return;
    asked.current = true;
    void getPass().then((ok) => {
      if (ok) router.refresh();
      // still here after the refresh: the pass did not help (cookies off)
      setTimeout(() => setFailed(true), ok ? 8000 : 0);
    });
  }, [router]);

  if (quiet) return null;
  return (
    <div role="status" aria-live="polite" className="card flex items-center gap-3 p-4">
      {failed ? null : <i aria-hidden className="ring text-2xl text-accent" />}
      <p className="min-w-0 flex-1 text-sm font-semibold">{t(failed ? "gate.failed" : "gate.checking")}</p>
      {failed && (
        <button type="button" className="btn btn-ghost min-h-11 px-3" onClick={() => window.location.reload()}>
          {t("err.retry")}
        </button>
      )}
    </div>
  );
}

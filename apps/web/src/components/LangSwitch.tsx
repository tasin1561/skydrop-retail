"use client";

// EN | বাংলা segmented toggle. Sets the sr-lang cookie (server components re-render via router.refresh)
// and, for signed-in shoppers, saves the choice to the profile so SMS/email arrive in the same language.
import { useEffect, useRef } from "react";
import { useLang, useT } from "@/i18n/client";
import type { Lang } from "@/i18n/core";
import { useFeature } from "./features/FeaturesProvider";
import { useStore } from "@/state/store";
import { api, apiEnabled } from "@/lib/apiClient";

const OPTIONS: { id: Lang; label: string }[] = [
  { id: "en", label: "EN" },
  { id: "bn", label: "বাংলা" },
];

export function LangSwitch({ className = "", size = "md" }: { className?: string; size?: "sm" | "md" }) {
  const on = useFeature("bangla");
  const { lang, setLang } = useLang();
  const { t } = useT();
  if (!on) return null;
  const idx = OPTIONS.findIndex((o) => o.id === lang);
  return (
    <div
      role="group"
      aria-label={t("lang.label")}
      className={"lang-switch relative grid shrink-0 grid-cols-2 rounded-full bg-surface-2 p-1 " + (size === "sm" ? "w-[7.5rem] " : "w-[8.5rem] ") + className}
    >
      <span
        aria-hidden
        className="lang-switch-pill absolute bottom-1 left-1 top-1 rounded-full bg-surface shadow-[var(--shadow-1)]"
        style={{ width: "calc(50% - 4px)", transform: `translateX(${idx * 100}%)` }}
      />
      {OPTIONS.map((o) => (
        <button
          key={o.id}
          type="button"
          lang={o.id}
          aria-pressed={lang === o.id}
          onClick={() => setLang(o.id)}
          className={
            "relative z-10 min-h-11 rounded-full px-2 text-[13px] font-bold transition-colors duration-200 " +
            (lang === o.id ? "text-ink" : "text-ink-3 hover:text-ink-2")
          }
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

/** Header: one small button that switches to the other language (it shows that language's name). */
export function LangButton({ className = "" }: { className?: string }) {
  const on = useFeature("bangla");
  const { lang, setLang } = useLang();
  if (!on) return null;
  const other = OPTIONS.find((o) => o.id !== lang)!;
  return (
    <button
      type="button"
      lang={other.id}
      onClick={() => setLang(other.id)}
      className={"h-11 min-w-11 place-items-center rounded-full px-2.5 text-sm font-medium text-ink-2 transition-colors hover:bg-surface-2 hover:text-ink " + className}
    >
      {other.label}
    </button>
  );
}

/** Keeps a signed-in shopper's profile locale in step with the language they browse in. */
export function LangSync() {
  const { lang } = useLang();
  const { user, token } = useStore();
  const sent = useRef<string | null>(null);
  useEffect(() => {
    if (!apiEnabled || !token || !user) return;
    if ((user.locale ?? "en") === lang || sent.current === token + lang) return;
    sent.current = token + lang;
    api.updateMe({ locale: lang }).catch(() => {
      sent.current = null;
    });
  }, [lang, token, user]);
  return null;
}

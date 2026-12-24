"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useT } from "@/i18n/client";
import { Spinner } from "./Variants";

const GIVE_UP_MS = 45_000;

/** While the store is asked for sizes and stock. After 45 seconds it says so and offers another try. */
export function OptionsWait({ source }: { source: string }) {
  const { t } = useT();
  const router = useRouter();
  const [late, setLate] = useState(false);
  const [tries, setTries] = useState(0);
  useEffect(() => {
    const id = setTimeout(() => setLate(true), GIVE_UP_MS);
    return () => clearTimeout(id);
  }, [tries]);
  return (
    <p role="status" aria-live="polite" className="flex min-h-11 items-center gap-2 rounded-lg bg-surface-2 px-3 py-2 text-xs font-medium text-ink-2">
      {late ? (
        <>
          <span className="flex-1">{t("buy.optionsLate", { source })}</span>
          <button
            type="button"
            className="min-h-9 shrink-0 px-2 font-semibold text-accent"
            onClick={() => {
              setLate(false);
              setTries((n) => n + 1);
              router.refresh();
            }}
          >
            {t("common.tryAgain")}
          </button>
        </>
      ) : (
        <>
          <Spinner size={14} />
          {t("buy.loadingOptions", { source })}
        </>
      )}
    </p>
  );
}

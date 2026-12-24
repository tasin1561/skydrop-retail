"use client";

import Link from "next/link";
import { MARKET_IDS, storeText } from "@/lib/markets";
import { useT } from "@/i18n/client";
import { useStore } from "@/state/store";
import { StoreName } from "../store/StoreName";

export function StoreCards() {
  const { enabled } = useStore();
  const { t } = useT();
  const list = MARKET_IDS.filter((m) => enabled[m]);
  return (
    <section className="mt-8 px-4 sm:px-0" aria-labelledby="stores">
      <h2 id="stores" className="text-lg font-extrabold tracking-tight sm:text-xl">
        {t("home.whereShop")}
      </h2>
      <p className="text-sm text-ink-2">{t("home.whereShopNote")}</p>
      <div className="no-scrollbar snap-x-rail -mx-4 mt-3 flex gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0">
        {list.map((m) => {
          const s = storeText(m, t);
          return (
            <Link
              key={m}
              href={`/store/${m}`}
              data-store={m}
              className="sn relative flex w-[70vw] max-w-[300px] shrink-0 flex-col rounded-xl border border-line bg-surface p-4 transition-colors hover:border-ink-3 sm:w-auto sm:max-w-none"
            >
              <h3>
                <StoreName mode={m} variant="hero" source />
              </h3>
              <p className="mt-2 line-clamp-2 text-sm text-ink-2">{s.tagline}</p>
            </Link>
          );
        })}
      </div>
    </section>
  );
}

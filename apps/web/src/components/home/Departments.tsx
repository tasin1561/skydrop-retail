import Link from "next/link";
import { getT } from "@/i18n/server";
import { catLabel } from "@/lib/catNode";
import type { HomeTile, StoreHome } from "@/lib/data";
import type { StoreMode } from "@/lib/types";
import { frame, Photo } from "./Photo";

const href = (path: string, mode: StoreMode) => `/c/${path}${mode === "all" ? "" : `?store=${mode}`}`;

/** Four departments, each a white card with four of its categories in photos. Phones swipe sideways. */
export async function Departments({ groups, mode, first = false, prices = false }: { groups: StoreHome["groups"]; mode: StoreMode; first?: boolean; prices?: boolean }) {
  const { t, lang, bdt } = await getT();
  const bn = lang === "bn";
  if (!groups.length) return null;
  return (
    <div className={"no-scrollbar snap-x-rail mt-2 flex gap-2 overflow-x-auto px-4 sm:mt-3.5 sm:grid sm:grid-cols-2 sm:gap-3.5 sm:overflow-visible sm:px-0 xl:grid-cols-4"}>
      {groups.map((g, gi) => (
        <section key={g.path} className="flex w-[84vw] max-w-[360px] shrink-0 flex-col rounded-xl bg-surface p-4 shadow-[0_0_0_1px_var(--line)] sm:w-auto sm:max-w-none sm:p-5">
          <h2 className="panel-h">{catLabel(g, bn)}</h2>
          <ul className="mt-3 grid grid-cols-2 gap-x-3 gap-y-3.5">
            {g.items.map((c) => (
              <li key={c.path}>
                <Link href={href(c.path, mode)} prefetch={false} className="group block">
                  <Photo {...frame(c.path)} src={c.image} sizes="(min-width: 1280px) 150px, (min-width: 640px) 22vw, 38vw" className="aspect-square rounded-md" eager={first && gi === 0} />
                  <span className="mt-1.5 line-clamp-1 text-[13px] text-ink group-hover:text-accent group-hover:underline">{catLabel(c, bn)}</span>
                  {prices && c.fromBdt ? <span className="block text-sm font-semibold">{t("home.from", { amount: bdt(c.fromBdt) })}</span> : null}
                </Link>
              </li>
            ))}
          </ul>
          <Link href={href(g.path, mode)} className="-mb-2 mt-auto inline-flex min-h-11 items-center pt-2 text-sm font-medium text-accent hover:underline">
            {t("card.seeAll")}
          </Link>
        </section>
      ))}
    </div>
  );
}

/** Categories in photos with the lowest price in each. */
export async function PhotoCategories({ tiles, mode }: { tiles: HomeTile[]; mode: StoreMode }) {
  const { t, lang, bdt } = await getT();
  const bn = lang === "bn";
  if (tiles.length < 4) return null;
  return (
    <section className="panel" aria-labelledby="photo-cats">
      <div className="mb-3 flex items-end justify-between gap-3">
        <h2 id="photo-cats" className="panel-h">
          {t("home.shopByCategory")}
        </h2>
        <Link href={mode === "all" ? "/categories" : `/categories?store=${mode}`} className="-my-3 -mr-2 inline-flex min-h-11 items-center px-2 text-sm font-semibold text-accent hover:underline">
          {t("card.seeAll")}
        </Link>
      </div>
      <ul className="grid grid-cols-3 gap-x-2.5 gap-y-4 sm:grid-cols-4 sm:gap-x-4 lg:grid-cols-6">
        {tiles.map((c) => (
          <li key={c.path}>
            <Link href={href(c.path, mode)} prefetch={false} className="group block">
              <Photo {...frame(c.path)} src={c.image} sizes="(min-width: 1024px) 200px, 30vw" className="aspect-[5/6] rounded-md" />
              <span className="mt-2 line-clamp-1 text-[13px] font-medium text-ink group-hover:text-accent sm:text-sm">{catLabel(c, bn)}</span>
              {c.fromBdt ? <span className="block text-xs text-ink-2">{t("home.from", { amount: bdt(c.fromBdt) })}</span> : null}
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

const BUDGETS = [500, 1000, 2000, 5000];
/** the cheapest sunglasses cost more than the first two budgets */
const EYEWEAR_BUDGETS = [2000, 3000, 4000, 6000];

export async function ShopByBudget({ mode }: { mode: StoreMode }) {
  const { t, bdt } = await getT();
  return (
    <section className="panel" aria-labelledby="budget">
      <h2 id="budget" className="panel-h mb-3">
        {t("home.budget")}
      </h2>
      <ul className="grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3.5">
        {(mode === "lenskart" ? EYEWEAR_BUDGETS : BUDGETS).map((b) => (
          <li key={b}>
            <Link
              href={`/search?q=&store=${mode}&max=${b}&sort=rating`}
              className="flex min-h-[72px] flex-col justify-center rounded-md border border-line px-4 py-3 transition-colors hover:border-accent hover:text-accent"
            >
              <span className="text-xs text-ink-2">{t("home.budgetUnder")}</span>
              <span className="text-xl font-semibold tabular-nums sm:text-2xl">{bdt(b)}</span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

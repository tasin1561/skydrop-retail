import Link from "next/link";
import { getT } from "@/i18n/server";
import { catLabel } from "@/lib/catNode";
import type { StoreHome } from "@/lib/data";
import { storeText } from "@/lib/markets";
import type { MarketId } from "@/lib/types";
import type { MsgKey } from "@/i18n/core";
import { Departments } from "./Departments";
import { onPeople, Photo } from "./Photo";

/**
 * The top of a store's page. Each store opens with what it is best at: Myntra with a wall of outfits, Flipkart with
 * one big picture and four prices next to it, Amazon with four departments.
 */
export async function StoreLead({ market, home }: { market: MarketId; home: StoreHome }) {
  const { t, lang, bdt } = await getT();
  const bn = lang === "bn";
  const href = (p: string) => `/c/${p}?store=${market}`;
  const head = (
    <header className="px-4 pb-3 pt-1 sm:px-0 sm:pb-4">
      <h1 className="text-[22px] font-semibold leading-tight tracking-tight sm:text-[32px]">{t(`storePage.h1.${market}` as MsgKey)}</h1>
      <p className="mt-1 max-w-2xl text-sm text-ink-2 sm:text-base">{storeText(market, t).heroText}</p>
    </header>
  );
  const from = (n: number | null) => (n ? t("home.from", { amount: bdt(n) }) : null);

  if (market === "amazon" || home.lead.length < 5) {
    return (
      <>
        {head}
        <Departments groups={home.groups} mode={market} first />
      </>
    );
  }
  if (market === "flipkart") {
    const [big, ...rest] = home.lead;
    return (
      <>
        {head}
        <div className="grid grid-cols-2 gap-2 px-4 sm:gap-3.5 sm:px-0 lg:h-[440px] lg:grid-cols-4 lg:grid-rows-2">
          <Link href={href(big.path)} className="group relative col-span-2 block h-[300px] overflow-hidden rounded-xl bg-surface shadow-[0_0_0_1px_var(--line)] sm:h-[360px] lg:row-span-2 lg:h-auto">
            <Photo fill src={big.image} sizes="(min-width: 1024px) 700px, 100vw" className="h-full w-full" eager />
            <span className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 bg-gradient-to-t from-black/75 to-transparent px-4 pb-4 pt-16 text-white sm:px-6 sm:pb-5">
              <span>
                <span className="block text-2xl font-semibold sm:text-3xl">{catLabel(big, bn)}</span>
                <span className="text-sm text-white/90">{from(big.fromBdt)}</span>
              </span>
              <span className="rounded-md bg-white px-4 py-2.5 text-sm font-semibold text-[#0b0b0f]">{t("home.shopNow")}</span>
            </span>
          </Link>
          {rest.slice(0, 4).map((c) => (
            <Link key={c.path} href={href(c.path)} className="group flex min-h-0 flex-col overflow-hidden rounded-xl bg-surface shadow-[0_0_0_1px_var(--line)]">
              <Photo fill={onPeople(c.path)} src={c.image} sizes="(min-width: 1024px) 340px, 50vw" className="aspect-[4/3] w-full lg:aspect-auto lg:min-h-0 lg:flex-1" />
              <span className="block px-3 py-2.5 sm:px-4">
                <span className="line-clamp-1 text-sm font-semibold group-hover:text-accent">{catLabel(c, bn)}</span>
                <span className="text-xs text-ink-2">{from(c.fromBdt)}</span>
              </span>
            </Link>
          ))}
        </div>
      </>
    );
  }
  return (
    <>
      {head}
      <ul className="grid grid-cols-6 gap-2 px-4 sm:gap-3 sm:px-0 lg:grid-cols-5">
        {home.lead.slice(0, 5).map((c, i) => (
          <li key={c.path} className={(i < 2 ? "col-span-3" : "col-span-2") + " lg:col-span-1"}>
            <Link href={href(c.path)} className="group block overflow-hidden rounded-xl bg-surface shadow-[0_0_0_1px_var(--line)]">
              <Photo fill={onPeople(c.path)} src={c.image} sizes="(min-width: 1024px) 270px, 50vw" className="aspect-[3/4]" eager={i < 2} />
              <span className="block px-3 py-2.5 sm:px-4 sm:py-3">
                <span className="line-clamp-1 text-sm font-semibold group-hover:text-accent sm:text-base">{catLabel(c, bn)}</span>
                <span className="text-xs text-ink-2 sm:text-sm">{from(c.fromBdt)}</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </>
  );
}

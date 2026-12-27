import Link from "next/link";
import { getT } from "@/i18n/server";
import { catLabel } from "@/lib/catNode";
import type { StoreHome } from "@/lib/data";
import type { MarketId } from "@/lib/types";
import { frame, Photo } from "./Photo";

/** The store's photo wall: Myntra shows five outfits side by side, Flipkart one big picture and four smaller ones. */
export async function StoreLead({ market, home }: { market: MarketId; home: StoreHome }) {
  const { t, lang, bdt } = await getT();
  const bn = lang === "bn";
  const href = (p: string) => `/c/${p}?store=${market}`;
  const from = (n: number | null) => (n ? t("home.from", { amount: bdt(n) }) : null);

  if (home.lead.length < 5) return null;
  if (market === "flipkart") {
    const [big, ...rest] = home.lead;
    return (
      <>
        <div className="mt-2 grid grid-cols-2 gap-2 px-4 sm:mt-3.5 sm:gap-3.5 sm:px-0 lg:h-[440px] lg:grid-cols-4 lg:grid-rows-2">
          <Link href={href(big.path)} className="group relative col-span-2 block h-[300px] overflow-hidden rounded-xl bg-surface shadow-[0_0_0_1px_var(--line)] sm:h-[360px] lg:row-span-2 lg:h-auto">
            <Photo fill src={big.image} sizes="(min-width: 1024px) 700px, 100vw" className="h-full w-full" />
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
              <Photo {...frame(c.path)} src={c.image} sizes="(min-width: 1024px) 340px, 50vw" className="aspect-[4/3] w-full lg:aspect-auto lg:min-h-0 lg:flex-1" />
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
      <ul className="mt-2 grid grid-cols-6 gap-2 px-4 sm:mt-3.5 sm:gap-3 sm:px-0 lg:grid-cols-5">
        {home.lead.slice(0, 5).map((c, i) => (
          <li key={c.path} className={(i < 2 ? "col-span-3" : "col-span-2") + " lg:col-span-1"}>
            <Link href={href(c.path)} className="group block overflow-hidden rounded-xl bg-surface shadow-[0_0_0_1px_var(--line)]">
              <Photo {...frame(c.path)} src={c.image} sizes="(min-width: 1024px) 270px, 50vw" className="aspect-[3/4]" />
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

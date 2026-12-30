import Link from "next/link";
import { getT } from "@/i18n/server";
import { catLabel } from "@/lib/catNode";
import type { HomeBanner, HomeBrand, HomeTile } from "@/lib/data";
import { discountPct, priceBdt } from "@/lib/pricing";
import type { MarketId, Product } from "@/lib/types";
import { Carousel } from "./Carousel";
import { frame, Photo } from "./Photo";

const href = (path: string, m: MarketId) => `/c/${path}?store=${m}`;

/** Deep tones for white text, one per banner. */
const DEEP = ["#0b2e2c", "#4a1f2e", "#2b2a4c", "#5a2f16", "#1f3a26"];
/** Pale tones for product shots and dark text. */
const PALE = ["#e4eeec", "#f3e6e1", "#e7e8f3", "#f3ecd9", "#e6efe2"];

/**
 * The moving banners at the top of a store's page, in that store's own manner:
 * Myntra and AJIO: outfits edge to edge. Flipkart and Meesho: the price, very large. Amazon, Nykaa and Lenskart: a shelf of products on a pale ground.
 */
export async function StoreBanners({ market, slides }: { market: MarketId; slides: HomeBanner[] }) {
  const { t, lang, bdt, digits } = await getT();
  if (slides.length < 2) return null;
  const bn = lang === "bn";
  const cta = "mt-5 inline-flex min-h-11 items-center rounded-md px-5 text-sm font-semibold sm:mt-7 sm:px-6 sm:text-base";
  return (
    <Carousel label={t("home.banners")}>
      {slides.map((s, i) => {
        const name = catLabel(s, bn);
        const from = s.fromBdt ? bdt(s.fromBdt) : null;
        const off = s.offPct ? t("home.upTo", { pct: digits(s.offPct) }) : null;
        const eager = i === 0;
        if (market === "myntra" || market === "ajio") {
          return (
            <Link key={s.path} href={href(s.path, market)} className="group flex flex-col text-white md:h-[460px] md:flex-row" style={{ background: DEEP[i % DEEP.length] }}>
              <span className="order-2 flex flex-col justify-center px-5 pb-11 pt-5 md:order-1 md:w-[31%] md:py-0 md:pl-16 md:pr-6">
                <span className="text-[30px] font-semibold leading-[1.05] tracking-tight md:text-[46px]">{name}</span>
                <span className="mt-2 text-base text-white/85 md:mt-4 md:text-xl">{[off, from && t("home.from", { amount: from })].filter(Boolean).join(" · ")}</span>
                <span className={cta + " w-fit bg-white text-[#0b0b0f]"}>{t("home.shopNow")}</span>
              </span>
              <span className="order-1 grid h-[320px] grid-cols-2 md:order-2 md:h-full md:flex-1 md:grid-cols-3">
                {s.images.slice(0, 3).map((src, k) => (
                  <Photo key={src} src={src} {...frame(s.path)} sizes="(min-width: 768px) 330px, 50vw" className={"h-full min-h-0 " + (k === 2 ? "hidden md:block" : "")} eager={eager} />
                ))}
              </span>
            </Link>
          );
        }
        if (market === "flipkart" || market === "meesho") {
          return (
            <Link key={s.path} href={href(s.path, market)} className="group flex flex-col text-white md:h-[380px] md:flex-row md:items-center" style={{ background: DEEP[(i + 2) % DEEP.length] }}>
              <span className="flex flex-col px-5 pt-6 md:w-[42%] md:py-0 md:pl-16">
                <span className="text-lg font-medium text-white/90 md:text-2xl">{name}</span>
                {from && (
                  <span className="mt-1 leading-none">
                    <span className="block text-sm text-white/80 md:text-lg">{t("home.startsAt")}</span>
                    <span className="mt-1 block text-[52px] font-semibold tabular-nums tracking-tight md:text-[92px]">{from}</span>
                  </span>
                )}
                <span className="mt-3 flex flex-wrap items-center gap-3 md:mt-6">
                  <span className="inline-flex min-h-11 items-center rounded-md bg-white px-5 text-sm font-semibold text-[#0b0b0f] md:px-6 md:text-base">{t("home.shopNow")}</span>
                  {off && <span className="text-base font-medium md:text-lg">{off}</span>}
                </span>
              </span>
              <span className="grid grid-cols-3 gap-2 px-5 pb-12 pt-5 md:flex-1 md:gap-4 md:py-0 md:pl-4 md:pr-16">
                {s.images.slice(0, 3).map((src) => (
                  <Photo key={src} src={src} {...frame(s.path)} sizes="(min-width: 768px) 220px, 30vw" className="aspect-[4/5] rounded-lg" eager={eager} />
                ))}
              </span>
            </Link>
          );
        }
        return (
          <Link key={s.path} href={href(s.path, market)} className="group flex flex-col text-[#0b0b0f] md:h-[380px] md:flex-row md:items-center" style={{ background: PALE[i % PALE.length] }}>
            <span className="flex flex-col px-5 pt-6 md:w-[34%] md:py-0 md:pl-16">
              <span className="text-[28px] font-semibold leading-[1.08] tracking-tight md:text-[44px]">{name}</span>
              <span className="mt-2 text-base text-[#3b3f46] md:mt-3 md:text-xl">{[from && t("home.from", { amount: from }), off].filter(Boolean).join(" · ")}</span>
              <span className={cta + " !mt-4 w-fit bg-[var(--hero-a)] text-white md:!mt-7"}>{t("home.shopNow")}</span>
            </span>
            <span className="bn-shelf grid grid-cols-3 gap-2 px-4 pb-12 pt-3 md:h-full md:flex-1 md:items-center md:gap-6 md:py-0 md:pl-2 md:pr-16">
              {s.images.slice(0, 3).map((src) => (
                <Photo key={src} src={src} sizes="(min-width: 768px) 290px, 32vw" className="aspect-square md:aspect-auto md:h-[330px]" eager={eager} />
              ))}
            </span>
          </Link>
        );
      })}
    </Carousel>
  );
}

/** One line of round category photos right under the header: the fastest way in. */
export async function CategoryStrip({ tiles, market }: { tiles: HomeTile[]; market: MarketId }) {
  const { t, lang } = await getT();
  if (tiles.length < 6) return null;
  return (
    <nav aria-label={t("nav.categories")} className="panel no-scrollbar !mt-0 mb-2 flex gap-4 overflow-x-auto !py-3.5 sm:mb-3.5 lg:justify-between">
      {tiles.slice(0, 11).map((c) => (
        <Link key={c.path} href={href(c.path, market)} prefetch={false} className="group flex w-[68px] shrink-0 flex-col items-center gap-1.5 text-center sm:w-[88px]">
          <Photo src={c.image} {...frame(c.path)} sizes="72px" className="h-[60px] w-[60px] rounded-full sm:h-[72px] sm:w-[72px]" eager />
          <span className="line-clamp-2 text-[11px] font-medium leading-tight group-hover:text-accent sm:text-xs">{catLabel(c, lang === "bn")}</span>
        </Link>
      ))}
    </nav>
  );
}

export async function BrandWall({ brands, market, store }: { brands: HomeBrand[]; market: MarketId; store: string }) {
  const { t, digits } = await getT();
  if (brands.length < 6) return null;
  return (
    <section className="panel" aria-labelledby="brands">
      <h2 id="brands" className="panel-h mb-3">
        {t("home.brandsOn", { store })}
      </h2>
      <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 sm:gap-3.5 lg:grid-cols-6">
        {brands.slice(0, 12).map((b) => (
          <li key={b.name}>
            <Link href={`/search?q=&store=${market}&brand=${encodeURIComponent(b.name)}`} prefetch={false} className="group block h-full overflow-hidden rounded-md border border-line transition-colors hover:border-ink-3">
              <Photo src={b.image} fill={b.fashion} sizes="(min-width: 1024px) 210px, 32vw" className="aspect-[5/6]" />
              <span className="block px-2 py-2.5 text-center sm:py-3">
                <span className="line-clamp-1 text-[13px] font-semibold sm:text-base">{b.name}</span>
                <span className="block min-h-4 text-[11px] text-ink-2 sm:min-h-5 sm:text-sm">{b.offPct ? t("home.upTo", { pct: digits(b.offPct) }) : t("home.shopBrand")}</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** The ten products shoppers of this store rated most, numbered. */
export async function MostRated({ items, store }: { items: Product[]; store: string }) {
  const { t, bdt, digits } = await getT();
  if (items.length < 6) return null;
  return (
    <section className="panel" aria-labelledby="chart">
      <h2 id="chart" className="panel-h">
        {t("home.mostRated", { store })}
      </h2>
      <p className="mb-3 mt-0.5 text-xs text-ink-2 sm:text-sm">{t("home.mostRatedNote")}</p>
      <ol className="no-scrollbar -mx-4 grid auto-cols-[78%] grid-flow-col grid-rows-5 gap-x-4 overflow-x-auto px-4 sm:mx-0 sm:auto-cols-auto sm:grid-flow-row sm:grid-cols-2 sm:grid-rows-none sm:gap-x-8 sm:px-0">
        {items.slice(0, 10).map((p, i) => {
          const off = discountPct(p);
          return (
            <li key={p.id} className="border-b border-line">
              <Link href={`/p/${p.id}`} prefetch={false} className="group flex items-center gap-3 py-3 sm:gap-4">
                <span className="w-7 shrink-0 whitespace-nowrap text-center text-2xl font-semibold tabular-nums text-ink-3 sm:w-9 sm:text-[32px]">{digits(i + 1)}</span>
                {p.image && <Photo src={p.image} fill={p.category === "fashion"} sizes="88px" className="h-[76px] w-[68px] shrink-0 rounded-md sm:h-[96px] sm:w-[86px]" />}
                <span className="min-w-0 flex-1">
                  <span className="line-clamp-2 text-[13px] leading-snug group-hover:text-accent sm:text-sm">{p.title}</span>
                  <span className="mt-1 flex flex-wrap items-baseline gap-x-2 tabular-nums">
                    <span className="text-base font-semibold">{bdt(priceBdt(p))}</span>
                    {off > 0 && <span className="text-xs font-medium text-good">{t("card.off", { pct: digits(off) })}</span>}
                  </span>
                  <span className="mt-0.5 block text-xs text-ink-2">{t("home.ratings", { rating: digits(p.rating.toFixed(1)), count: digits((p.reviews ?? 0).toLocaleString("en-IN")) })}</span>
                </span>
              </Link>
            </li>
          );
        })}
      </ol>
    </section>
  );
}

/** Two wide pictures side by side: a pause between the rows of products. */
export async function WidePair({ spots, market }: { spots: HomeBanner[]; market: MarketId }) {
  const { t, lang, bdt } = await getT();
  if (spots.length < 2) return null;
  return (
    <div className="mt-2 grid gap-2 px-4 sm:mt-3.5 sm:gap-3.5 sm:px-0 md:grid-cols-2">
      {spots.slice(0, 2).map((s, i) => (
        <Link key={s.path} href={href(s.path, market)} prefetch={false} className="group overflow-hidden rounded-xl text-white" style={{ background: DEEP[(i + 1) % DEEP.length] }}>
          <span className="grid grid-cols-3 gap-0.5 bg-white">
            {s.images.slice(0, 3).map((src) => (
              <Photo key={src} src={src} {...frame(s.path)} sizes="(min-width: 768px) 230px, 33vw" className="aspect-[4/5]" />
            ))}
          </span>
          <span className="flex items-center justify-between gap-3 px-4 py-4 sm:px-6 sm:py-5">
            <span className="min-w-0">
              <span className="block text-xl font-semibold sm:text-2xl">{catLabel(s, lang === "bn")}</span>
              {s.fromBdt ? <span className="text-sm text-white/85">{t("home.from", { amount: bdt(s.fromBdt) })}</span> : null}
            </span>
            <span className="shrink-0 rounded-md bg-white px-4 py-2.5 text-sm font-semibold text-[#0b0b0f]">{t("home.shopNow")}</span>
          </span>
        </Link>
      ))}
    </div>
  );
}

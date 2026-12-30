import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { byMarket, deals, getStoreHome, searchProducts, type StoreHome } from "@/lib/data";
import { catLabel } from "@/lib/catNode";
import { parseBrands } from "@/lib/brands";
import { isMarket, MARKET_IDS, STORES, storeText } from "@/lib/markets";
import { getT } from "@/i18n/server";
import { CategoryChips } from "@/components/home/CategoryChips";
import { Departments, PhotoCategories, ShopByBudget } from "@/components/home/Departments";
import { BrandWall, CategoryStrip, MostRated, StoreBanners, WidePair } from "@/components/home/StoreSections";
import type { MsgKey } from "@/i18n/core";
import { StoreLead } from "@/components/home/StoreLead";
import { HowItWorks } from "@/components/home/HowItWorks";
import { PromoStrip } from "@/components/home/PromoStrip";
import { CmsFlash, CmsHero, CmsTiles } from "@/components/cms/CmsSlots";
import { EnabledGrid, EnabledRail, StoreGate } from "@/components/home/Gates";
import { StoreBrowse, StoreQuickBar } from "@/components/home/StoreBrowse";
import Link from "next/link";
import { Icon } from "@/components/Icon";
import { StoreName } from "@/components/store/StoreName";

export function generateStaticParams() {
  return MARKET_IDS.map((market) => ({ market }));
}

export async function generateMetadata({ params }: { params: Promise<{ market: string }> }): Promise<Metadata> {
  const { market } = await params;
  if (!isMarket(market)) return {};
  const { t } = await getT();
  return { title: t("storePage.metaTitle", { store: STORES[market].name, source: STORES[market].source }), description: storeText(market, t).tagline };
}

export default async function StorePage({
  params,
  searchParams,
}: {
  params: Promise<{ market: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { market } = await params;
  if (!isMarket(market)) notFound();
  const { t, lang } = await getT();
  const s = storeText(market, t);
  // ?brand=A,B narrows the "Everything" grid (the URL is the state; the rail's Brand section edits it).
  const brand = parseBrands((await searchParams).brand);
  const [found, all, facets] = await Promise.all([
    getStoreHome(market),
    byMarket(market, 30, undefined, brand),
    // store-wide top brands for the rail (search facets ignore the brand filter, so no brand here)
    searchProducts({ q: "", store: market, page: 1 }).then((r) => r.facets?.brands ?? []),
  ]);
  // demo mode, or the API is down: plain rows from the bundled catalog
  const home: StoreHome = found ?? {
    lead: [], groups: [], tiles: [], deals: await deals(market, 14),
    rails: await Promise.all(s.categories.map(async (c) => ({ path: c.slug, store: null, name: c.label, items: await byMarket(market, 14, c.slug) }))),
  };
  const brandWall = <BrandWall brands={home.brands ?? []} market={market} store={s.name} />;
  const wall = <StoreLead market={market} home={home} />;
  const chart = <MostRated items={home.chart ?? []} store={s.name} />;
  const categories = <PhotoCategories tiles={home.tiles} mode={market} />;
  const dealRow = <EnabledRail title={t("storePage.dealsOfDay")} note={t("home.topDealsNote")} href={`/deals?store=${market}`} items={home.deals} />;
  return (
    <StoreGate market={market}>
      <div data-store={market} className="mx-auto max-w-7xl pt-3 sm:px-4">
        <nav aria-label={t("pd.breadcrumb")} className="mb-3 px-4 sm:px-0">
          <ol className="flex items-center gap-1 whitespace-nowrap text-xs font-medium text-ink-3">
            <li>
              <Link href="/" className="inline-flex min-h-8 items-center hover:text-accent">
                {t("nav.home")}
              </Link>
            </li>
            <li className="flex items-center gap-1">
              <Icon name="right" size={12} />
              <span aria-current="page">
                <StoreName mode={market} />
              </span>
            </li>
          </ol>
        </nav>
        <div className="mb-3 flex flex-wrap items-baseline gap-x-4 px-4 sm:px-0">
          <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">{t(`storePage.h1.${market}` as MsgKey)}</h1>
          <p className="hidden text-sm text-ink-2 lg:block">{s.heroText}</p>
        </div>
        {(market === "flipkart" || market === "nykaa" || market === "lenskart" || market === "meesho") && <CategoryStrip tiles={home.tiles} market={market} />}
        <StoreBanners market={market} slides={home.slides ?? []} />
        {home.tiles.length < 4 && <CategoryChips mode={market} />}
        <CmsHero store={market} />
        {market === "myntra" && (
          <>
            {brandWall}
            {wall}
            {dealRow}
            {categories}
            <WidePair spots={home.spots ?? []} market={market} />
            <Departments groups={home.groups} mode={market} />
            {chart}
          </>
        )}
        {market === "flipkart" && (
          <>
            {dealRow}
            <Departments groups={home.groups} mode={market} prices />
            {wall}
            {brandWall}
            {chart}
            <WidePair spots={home.spots ?? []} market={market} />
            {categories}
          </>
        )}
        {market === "nykaa" && (
          <>
            {dealRow}
            <Departments groups={home.groups} mode={market} prices />
            {brandWall}
            {chart}
            <WidePair spots={home.spots ?? []} market={market} />
            {categories}
          </>
        )}
        {market === "ajio" && (
          <>
            {dealRow}
            {wall}
            {brandWall}
            <Departments groups={home.groups} mode={market} />
            {categories}
            <WidePair spots={home.spots ?? []} market={market} />
            {chart}
          </>
        )}
        {market === "lenskart" && (
          <>
            {chart}
            {dealRow}
            <WidePair spots={home.spots ?? []} market={market} />
            {brandWall}
            {categories}
          </>
        )}
        {market === "meesho" && (
          <>
            {chart}
            <Departments groups={home.groups} mode={market} prices />
            {wall}
            {dealRow}
            <WidePair spots={home.spots ?? []} market={market} />
            {categories}
          </>
        )}
        {market === "amazon" && (
          <>
            <Departments groups={home.groups.slice(0, 4)} mode={market} />
            {dealRow}
            {chart}
            <Departments groups={home.groups.slice(4)} mode={market} />
            {categories}
            <WidePair spots={home.spots ?? []} market={market} />
            {brandWall}
          </>
        )}
        <CmsTiles store={market} />
        <CmsFlash store={market} />
        <ShopByBudget mode={market} />
        {home.rails.map((r) => (
          <EnabledRail key={r.path} title={catLabel(r, lang === "bn")} href={found ? `/c/${r.path}?store=${market}` : `/search?q=&store=${market}&category=${r.path}`} items={r.items} />
        ))}
        <PromoStrip store={market} />
        <section id="everything" className="mt-8 scroll-mt-[calc(var(--hdr-h,0px)+1rem)]">
          <h2 className="px-4 text-lg font-bold tracking-tight sm:px-0 sm:text-xl">{t("storePage.everything", { store: s.name })}</h2>
          <StoreQuickBar market={market} hasBrands={facets.length > 0} />
          <StoreBrowse market={market} brands={facets} selected={brand}>
            {all.length ? <EnabledGrid items={all} /> : <p className="card p-6 text-center text-sm text-ink-2">{t("sp.noMatches")}</p>}
          </StoreBrowse>
        </section>
        <HowItWorks />
      </div>
    </StoreGate>
  );
}

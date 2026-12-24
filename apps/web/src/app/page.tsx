import Link from "next/link";
import { redirect } from "next/navigation";
import { storeFor } from "@/lib/storeMode.server";
import { Icon } from "@/components/Icon";
import { byMarket, getStoreHome, offersFeed, type StoreHome } from "@/lib/data";
import { MARKET_IDS, STORES } from "@/lib/markets";
import { catLabel } from "@/lib/catNode";
import { ShopWindow } from "@/components/home/ShopWindow";
import { StoreCards } from "@/components/home/StoreCards";
import { CategoryTiles } from "@/components/home/CategoryTiles";
import { Departments, ShopByBudget } from "@/components/home/Departments";
import { PromoStrip } from "@/components/home/PromoStrip";
import { HowItWorks } from "@/components/home/HowItWorks";
import { EnabledRail } from "@/components/home/Gates";
import { RecentlyViewed } from "@/components/home/RecentlyViewed";
import { CmsFlash, CmsHero, CmsTiles } from "@/components/cms/CmsSlots";
import { DealOfTheDay } from "@/components/home/DealOfTheDay";
import { SafeSection } from "@/components/resilience/SafeSection";
import { getT } from "@/i18n/server";

const renderedAt = () => Date.now();

/** Demo mode, or the API is down: plain rows from the bundled catalog. */
async function plain(): Promise<StoreHome> {
  const [deals, ...rows] = await Promise.all([offersFeed("all", 14), ...MARKET_IDS.map((m) => byMarket(m, 14))]);
  return { lead: [], groups: [], tiles: [], deals, rails: MARKET_IDS.map((m, i) => ({ path: null, store: m, name: STORES[m].name, items: rows[i] })) };
}

export default async function Home() {
  // shopping at one store: its own page is the home page
  const store = await storeFor();
  if (store !== "all") redirect(`/store/${store}`);
  const [{ t, lang }, found] = await Promise.all([getT(), getStoreHome("all")]);
  const home = found ?? (await plain());
  const bn = lang === "bn";
  // Phone first: categories with photos open the page; the big banner is for wider screens.
  return (
    <div className="mx-auto max-w-7xl sm:px-4 sm:pt-4">
      <div className="hidden sm:block">
        <ShopWindow lead={home.lead} />
      </div>
      <SafeSection label={t("home.shopByCategory")} quiet>
        <CategoryTiles />
      </SafeSection>
      <Departments groups={home.groups} mode="all" />
      <CmsFlash store="all" />
      <EnabledRail title={t("home.topDeals")} note={t("home.topDealsNote")} href="/deals" items={home.deals} />
      <SafeSection label={t("home.dealOfDay")} quiet>
        <DealOfTheDay items={home.deals} now={renderedAt()} />
      </SafeSection>
      <CmsHero store="all" />
      <ShopByBudget mode="all" />
      {home.rails.filter((r) => r.path).map((r) => (
        <EnabledRail key={r.path} title={catLabel(r, bn)} href={`/c/${r.path}`} items={r.items} />
      ))}
      <RecentlyViewed />
      <StoreCards />
      <CmsTiles store="all" />
      {home.rails.filter((r) => r.store).map((r) => (
        <EnabledRail
          key={r.store}
          title={t("home.popularIn", { store: STORES[r.store!].name })}
          note={t("home.sourcedFrom", { source: STORES[r.store!].source })}
          href={`/store/${r.store}`}
          items={r.items}
        />
      ))}
      <PromoStrip />
      {/* cost calculator: the "what will it really cost me?" question, answered before the shopper has to ask */}
      <Link href="/calculator" className="panel flex items-center gap-3 hover:text-accent">
        <Icon name="calc" size={24} className="shrink-0 text-accent" />
        <span className="min-w-0 flex-1">
          <span className="block font-semibold">{t("calc.title")}</span>
          <span className="line-clamp-2 text-sm text-ink-2">{t("calc.sub")}</span>
        </span>
        <Icon name="right" size={18} className="shrink-0 text-accent" />
      </Link>
      <HowItWorks />
    </div>
  );
}

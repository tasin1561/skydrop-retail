import type { Metadata } from "next";
import Link from "next/link";
import { getStoreHome, offersFeed } from "@/lib/data";
import { storeFor } from "@/lib/storeMode.server";
import { Icon } from "@/components/Icon";
import { EnabledGrid } from "@/components/home/Gates";
import { getT } from "@/i18n/server";

export async function generateMetadata(): Promise<Metadata> {
  return { title: (await getT()).t("deals.meta") };
}

type SP = Promise<Record<string, string | string[] | undefined>>;

export default async function DealsPage({ searchParams }: { searchParams: SP }) {
  const store = await storeFor((await searchParams).store);
  const [home, feed, { t }] = await Promise.all([getStoreHome(store), offersFeed(store, 60), getT()]);
  // the checked picks first, then every other live offer
  const first = home?.deals ?? [];
  const seen = new Set(first.map((p) => p.id));
  const items = [...first, ...feed.filter((p) => !seen.has(p.id))].slice(0, 60);
  return (
    <div data-store={store} className="mx-auto max-w-7xl px-4 pb-24 pt-4 md:pb-8">
      <div className="panel -mx-4 !mt-0 sm:mx-0">
        <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">{t("deals.title")}</h1>
        <p className="mt-1 text-sm text-ink-2">{t("deals.sub")}</p>
      </div>

      <div className="mt-4">
        {items.length ? (
          <EnabledGrid items={items} />
        ) : (
          <div className="card flex flex-col items-center gap-4 p-8 text-center text-sm text-ink-2">
            <p>{t("deals.none")}</p>
            <Link href="/search" className="btn btn-ghost min-h-11">
              {t("cart.keepShopping")} <Icon name="arrow" size={16} className="arrow" />
            </Link>
          </div>
        )}
      </div>
    </div>
  );
}

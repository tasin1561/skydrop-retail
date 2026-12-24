import type { Metadata } from "next";
import Link from "next/link";
import { offersFeed } from "@/lib/data";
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
  const [items, { t }] = await Promise.all([offersFeed(store, 60), getT()]);
  return (
    <div data-store={store} className="mx-auto max-w-7xl px-4 pb-24 pt-4 md:pb-8">
      <h1 className="text-2xl font-medium tracking-tight sm:text-3xl">{t("deals.title")}</h1>
      <p className="mt-1 max-w-xl text-sm text-ink-2">{t("deals.sub")}</p>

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

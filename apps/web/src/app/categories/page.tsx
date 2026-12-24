import type { Metadata } from "next";
import Link from "next/link";
import { getCategoryTree } from "@/lib/data";
import { MARKET_IDS, STORES } from "@/lib/markets";
import { storeFor } from "@/lib/storeMode.server";
import { Icon } from "@/components/Icon";
import { CategoryExplorer } from "@/components/categories/CategoryExplorer";
import { getT } from "@/i18n/server";
import { StoreName } from "@/components/store/StoreName";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getT();
  return { title: t("cat.allCategories"), description: t("cats.metaDesc"), alternates: { canonical: "/categories" } };
}

type SP = Record<string, string | string[] | undefined>;

export default async function CategoriesPage({ searchParams }: { searchParams: Promise<SP> }) {
  const store = await storeFor((await searchParams).store);
  const [tree, { t }] = await Promise.all([getCategoryTree("all"), getT()]);
  return (
    <div className="mx-auto max-w-7xl px-4 pb-24 pt-4 md:pb-8">
      <h1 className="text-2xl font-extrabold tracking-tight">{t("cat.shopBy")}</h1>
      <p className="text-sm text-ink-2">{t("cats.sub")}</p>
      <CategoryExplorer key={store} tree={tree} initialStore={store} />
      <section className="mt-10">
        <h2 className="mb-3 text-lg font-extrabold">{t("cats.orStore")}</h2>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          {MARKET_IDS.map((m) => (
            <Link key={m} href={`/store/${m}`} data-store={m} className="card cm-tile flex min-h-16 items-center gap-3 px-4 py-3">
              <span className="min-w-0 flex-1">
                <StoreName mode={m} size="text-lg" className="block tracking-tight" />
                <span className="block text-xs text-ink-2">{t("cats.fromSource", { source: STORES[m].source })}</span>
              </span>
              <Icon name="right" size={16} className="text-ink-3" />
            </Link>
          ))}
        </div>
      </section>
    </div>
  );
}

import Link from "next/link";
import { searchProducts } from "@/lib/data";
import { imgWidths, sizedImg } from "@/lib/img";
import { getT } from "@/i18n/server";
import type { MsgKey } from "@/i18n/core";

const PANELS: { path: string; label: MsgKey }[] = [
  { path: "fashion/women/clothing/sarees", label: "tile.sarees" },
  { path: "fashion/women/clothing/kurtas-kurtis", label: "tile.kurtas" },
  { path: "fashion/women/bags", label: "tile.bags" },
];

/** The best product photo of a category. Myntra's are shot on models, tall and full of colour. */
async function photo(category: string): Promise<string | null> {
  const r = await searchProducts({ q: "", store: "myntra", category, sort: "rating" }).catch(() => null);
  return r?.items.find((p) => p.image)?.image ?? null;
}

/** Tablet and desktop: what the shop does in one line, next to three tall photos that open their category. */
export async function ShopWindow() {
  const [{ t }, photos] = await Promise.all([getT(), Promise.all(PANELS.map((p) => photo(p.path)))]);
  return (
    <section className="grid overflow-hidden rounded-xl bg-[var(--hero-a)] text-white md:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)]">
      <div className="flex flex-col justify-center p-8 lg:p-12">
        <h1 className="max-w-md text-3xl font-medium leading-tight tracking-tight lg:text-[42px] lg:leading-[1.12]">{t("window.title")}</h1>
        <p className="mt-4 max-w-sm text-[15px] leading-relaxed text-white/80">{t("window.text")}</p>
        <div className="mt-7 flex items-center gap-6">
          <Link href="/c/fashion/women" className="btn bg-white text-[#0b2e2c] hover:bg-white/90">
            {t("window.shop")}
          </Link>
          <Link href="/how-it-works" className="inline-flex min-h-11 items-center text-sm font-medium text-white/85 underline decoration-white/30 underline-offset-4 hover:decoration-white">
            {t("hero.how")}
          </Link>
        </div>
      </div>
      <div className="grid h-64 grid-cols-3 gap-0.5 md:h-[340px] lg:h-[400px]">
        {PANELS.map((p, i) => (
          <Link key={p.path} href={`/c/${p.path}`} className="group relative block overflow-hidden bg-white/5">
            {photos[i] && (
              // eslint-disable-next-line @next/next/no-img-element
              <img
                src={sizedImg(photos[i]!, 360)}
                srcSet={imgWidths(photos[i], [240, 360, 480, 720])}
                sizes="(min-width: 768px) 260px, 33vw"
                alt=""
                fetchPriority={i === 0 ? "high" : undefined}
                className="h-full w-full object-cover object-top"
              />
            )}
            <span className="absolute inset-x-0 bottom-0 bg-white px-3 py-2.5 text-sm font-medium text-[#0b0b0f] group-hover:underline">{t(p.label)}</span>
          </Link>
        ))}
      </div>
    </section>
  );
}

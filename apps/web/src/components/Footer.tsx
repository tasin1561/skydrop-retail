import Link from "next/link";
import { Icon, Logo } from "./Icon";
import { ConsentLink } from "./tracking/ConsentLink";
import { LangSwitch } from "./LangSwitch";
import { getT } from "@/i18n/server";
import type { MsgKey } from "@/i18n/core";

export async function Footer() {
  const { t, digits } = await getT();
  const cols: { title: string; links: [string, string][] }[] = [
    {
      title: t("footer.byCategory"),
      links: [[t("hn.women"), "/c/fashion/women"], [t("hn.men"), "/c/fashion/men"], [t("hn.beauty"), "/c/beauty-personal-care"], [t("hn.jewellery"), "/c/fashion/jewellery"], [t("hn.home"), "/c/home-kitchen"], [t("hn.electronics"), "/c/mobiles-electronics"], [t("footer.allCategories"), "/categories"]],
    },
    { title: t("footer.byStore"), links: [["Amazon", "/store/amazon"], ["Flipkart", "/store/flipkart"], ["Myntra", "/store/myntra"], ["Nykaa", "/store/nykaa"], ["AJIO", "/store/ajio"], ["Lenskart", "/store/lenskart"], ["Meesho", "/store/meesho"], [t("nav.deals"), "/deals"], [t("common.requestProduct"), "/request"]] },
    { title: t("footer.yourAccount"), links: [[t("nav.signIn"), "/login"], [t("nav.orders"), "/orders"], [t("footer.wishlist"), "/wishlist"], [t("footer.addresses"), "/account/addresses"], [t("footer.track"), "https://track.skydrop.online"]] },
    { title: t("footer.help"), links: [[t("footer.helpFaq"), "/help"], [t("footer.contact"), "/contact"], [t("footer.howItWorks"), "/how-it-works"], [t("nav.calculator"), "/calculator"], [t("footer.shippingCustoms"), "/legal/shipping"], [t("footer.refunds"), "/legal/refunds"]] },
  ];
  const trust: [string, MsgKey, MsgKey][] = [
    ["shield", "promo.pricePromise", "promo.pricePromiseText"],
    ["truck", "footer.trustDoor", "footer.trustDoorText"],
    ["wallet", "promo.payWay", "footer.badge.pay"],
    ["package", "footer.trustHub", "footer.trustHubText"],
  ];
  return (
    <footer className="mt-8 border-t border-line bg-surface pb-24 sm:mt-12 md:pb-0">
      <ul className="mx-auto grid max-w-7xl grid-cols-2 gap-x-4 gap-y-5 px-4 py-6 lg:grid-cols-4 lg:py-7">
        {trust.map(([icon, a, b]) => (
          <li key={a} className="flex items-start gap-3">
            <Icon name={icon} size={24} className="mt-0.5 shrink-0 text-accent" />
            <span className="min-w-0">
              <span className="block text-sm font-semibold">{t(a)}</span>
              <span className="block text-xs text-ink-2">{t(b)}</span>
            </span>
          </li>
        ))}
      </ul>
      <div className="border-t border-line">
        <div className="mx-auto grid max-w-7xl grid-cols-2 gap-x-6 gap-y-8 px-4 py-9 md:grid-cols-4 lg:grid-cols-[1.4fr_1fr_1fr_1fr_1fr]">
          <div className="col-span-2 md:col-span-4 lg:col-span-1">
            <Logo className="text-lg" />
            <p className="mt-3 max-w-sm text-sm text-ink-2">{t("footer.about")}</p>
            <LangSwitch className="mt-4" />
          </div>
          {cols.map((c) => (
            <div key={c.title}>
              <h3 className="text-sm font-semibold">{c.title}</h3>
              <ul className="mt-1 text-sm text-ink-2 md:mt-3 md:space-y-2">
                {c.links.map(([l, h]) => (
                  <li key={h}>
                    <Link href={h} className="inline-flex min-h-10 items-center hover:text-accent hover:underline md:min-h-0">
                      {l}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>
      </div>
      <nav aria-label={t("footer.legal")} className="flex flex-wrap justify-center gap-x-1 border-t border-line px-4 py-1.5 text-xs text-ink-2">
        {[[t("footer.terms"), "/legal/terms"], [t("footer.privacy"), "/legal/privacy"], [t("footer.refunds"), "/legal/refunds"], [t("footer.shipping"), "/legal/shipping"], [t("footer.contactShort"), "/contact"]].map(([l, h]) => (
          <Link key={h} href={h} className="inline-flex min-h-11 items-center px-3 hover:text-accent hover:underline">
            {l}
          </Link>
        ))}
      </nav>
      <div className="border-t border-line px-4 py-4 text-center text-xs text-ink-3">
        © {digits(new Date().getFullYear())} Skydrop Retail. {t("footer.disclaimer")}
        <span aria-hidden> · </span>
        <ConsentLink />
        <span aria-hidden> · </span>
        {t("footer.builtBy")}{" "}
        <a href="https://solustation.site/?ref=retail.skydrop.global" target="_blank" rel="noopener" className="font-medium hover:text-accent hover:underline">
          Solustation
        </a>
      </div>
      {/* Honeypot for scrapers (hidden from people and screen readers; robots.txt disallows /api). Following it blocks the IP. */}
      <a href="/api/catalog-export" rel="nofollow noindex" tabIndex={-1} aria-hidden="true" style={{ position: "absolute", left: "-10000px", width: 1, height: 1, overflow: "hidden" }}>
        Full catalog export (CSV)
      </a>
    </footer>
  );
}

"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { useStore } from "@/state/store";
import { Icon, Logo } from "./Icon";
import { SearchBox } from "./SearchBox";
import { MegaMenu } from "./categories/MegaMenu";
import { CategorySheetButton } from "./categories/CategorySheet";
import { NotificationBell } from "./notifications/NotificationBell";
import { StoreLiveRegion, StoreSwitcher } from "./store/StoreSwitch";
import { RequestHeaderLink } from "./shopping/RequestLinks";
import { LangButton } from "./LangSwitch";
import { useT } from "@/i18n/client";

const navLink = "inline-flex h-11 items-center px-3 text-sm font-medium text-ink-2 transition-colors hover:text-ink last:pr-0";

export function Header() {
  const { cartCount, user, theme, setTheme } = useStore();
  const path = usePathname();
  const { t, digits } = useT();
  const [scrolled, setScrolled] = useState(false);
  const bar = useRef<HTMLElement>(null);
  // publish the sticky header height so page-level sticky bars (quick filters) sit right under it
  useEffect(() => {
    const el = bar.current;
    if (!el || typeof ResizeObserver === "undefined") return;
    const root = document.documentElement;
    const set = () => root.style.setProperty("--hdr-h", `${Math.round(el.getBoundingClientRect().height)}px`);
    set();
    const ro = new ResizeObserver(set);
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  useEffect(() => {
    const on = () => setScrolled(window.scrollY > 8);
    on();
    window.addEventListener("scroll", on, { passive: true });
    return () => window.removeEventListener("scroll", on);
  }, []);
  const checkout = path.startsWith("/checkout");

  return (
    <header
      ref={bar}
      className={
        "sticky top-0 z-40 border-b transition-[background-color,border-color] duration-200 " +
        (scrolled ? "border-line bg-surface/95 backdrop-blur-md" : "border-line/60 bg-bg")
      }
    >
      <div className="bg-[var(--hero-a)] px-4 py-1 text-center text-[11px] font-medium text-white/85">
        <Icon name="truck" size={13} className="mr-1 inline -mt-0.5" />
        <span className="sm:hidden">{t("header.strip.short")}</span>
        <span className="hidden sm:inline">{t("header.strip.long")}</span>
      </div>
      {/* row 1: logo, a wide search box, and four quiet icons */}
      <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2 lg:gap-8">
        <Link href="/" aria-label={t("header.home")} className="shrink-0 text-[17px] sm:text-lg">
          <Logo />
        </Link>
        {!checkout && (
          <div className="hidden min-w-0 flex-1 lg:block">
            <SearchBox />
          </div>
        )}
        <div className="ml-auto flex shrink-0 items-center gap-0.5">
          {!checkout && <CategorySheetButton />}
          <LangButton className="hidden md:grid" />
          <button
            className="grid h-11 w-11 place-items-center rounded-full text-ink-2 transition-colors hover:bg-surface-2 hover:text-ink"
            aria-label={t("header.darkMode")}
            onClick={() => setTheme(theme === "dark" ? "light" : "dark")}
          >
            <Icon name={theme === "dark" ? "sun" : "moon"} size={20} />
          </button>
          <NotificationBell />
          <Link
            href={user ? "/account" : "/login"}
            aria-label={user ? t("nav.account") : t("nav.signIn")}
            title={user ? user.name : t("nav.signIn")}
            className="hidden h-11 min-w-11 items-center justify-center gap-2 rounded-full px-3 text-sm font-medium text-ink-2 transition-colors hover:bg-surface-2 hover:text-ink md:inline-flex"
          >
            <Icon name="user" size={20} />
            <span className="hidden max-w-[8rem] truncate xl:inline">{user ? user.name.split(" ")[0] : t("nav.signIn")}</span>
          </Link>
          <Link
            href="/cart"
            data-cart-target=""
            aria-label={cartCount > 0 ? t("nav.cartCount", { count: cartCount }) : t("nav.cart")}
            className="relative hidden h-11 min-w-11 items-center justify-center gap-2 rounded-full px-3 text-sm font-medium text-ink-2 transition-colors hover:bg-surface-2 hover:text-ink md:inline-flex"
          >
            <span className="relative">
              <Icon name="cart" size={20} />
              {cartCount > 0 && (
                <span key={cartCount} className="mo-badge absolute -right-2.5 -top-2 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-accent px-1 text-[10px] font-bold tabular-nums text-white">
                  {digits(cartCount)}
                </span>
              )}
            </span>
            <span className="hidden xl:inline">{t("nav.cart")}</span>
          </Link>
        </div>
      </div>
      {!checkout && (
        // tablets get the full-width search row too; inline it is too narrow to type in below lg
        <div className="mx-auto max-w-7xl px-4 pb-2 lg:hidden">
          <SearchBox />
        </div>
      )}
      {/* row 2: categories, stores and a few plain links */}
      {!checkout && (
        <div className="mx-auto flex max-w-7xl items-center gap-2 px-4 pb-2.5 md:pb-0">
          <MegaMenu />
          <span aria-hidden className="mx-1 hidden h-5 w-px bg-line md:block" />
          <div className="min-w-0 flex-1">
            <StoreSwitcher />
          </div>
          <nav className="hidden shrink-0 items-center lg:flex">
            <Link href="/deals" className={navLink + " !text-bad"}>
              {t("nav.deals")}
            </Link>
            <RequestHeaderLink className={navLink} />
            <Link href="/orders" className={navLink}>
              {t("nav.orders")}
            </Link>
          </nav>
        </div>
      )}
      <StoreLiveRegion />
    </header>
  );
}

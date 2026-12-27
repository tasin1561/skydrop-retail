"use client";

import { Children, useCallback, useEffect, useRef, useState } from "react";
import { Icon } from "@/components/Icon";
import { useT } from "@/i18n/client";

const EVERY = 6000;

/**
 * Moving banners. The browser does the sliding (scroll snap), so a finger swipe feels native. It moves on by itself
 * every six seconds, but never while someone is touching, hovering or tabbing through it, in a hidden tab, or with
 * reduced motion; there is also a pause button.
 */
export function Carousel({ label, children }: { label: string; children: React.ReactNode }) {
  const slides = Children.toArray(children);
  const n = slides.length;
  const { t } = useT();
  const row = useRef<HTMLDivElement>(null);
  const [at, setAt] = useState(0);
  const [paused, setPaused] = useState(false);
  const [held, setHeld] = useState(false);

  const go = useCallback((i: number) => {
    const el = row.current;
    if (el) el.scrollTo({ left: ((i + n) % n) * el.clientWidth, behavior: "smooth" });
  }, [n]);

  useEffect(() => {
    const el = row.current;
    if (!el) return;
    const read = () => setAt(Math.round(el.scrollLeft / Math.max(1, el.clientWidth)));
    el.addEventListener("scroll", read, { passive: true });
    return () => el.removeEventListener("scroll", read);
  }, []);
  useEffect(() => {
    if (paused || held || n < 2 || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const id = setInterval(() => !document.hidden && go(at + 1), EVERY);
    return () => clearInterval(id);
  }, [at, paused, held, n, go]);

  // The banners still off screen fetch their photos once the page itself has loaded, so none slides in empty.
  useEffect(() => {
    let id: ReturnType<typeof setTimeout> | undefined;
    const fetchRest = () => {
      id = setTimeout(() => row.current?.querySelectorAll("img").forEach((img) => (img.loading = "eager")), 600);
    };
    if (document.readyState === "complete") fetchRest();
    else window.addEventListener("load", fetchRest, { once: true });
    return () => {
      clearTimeout(id);
      window.removeEventListener("load", fetchRest);
    };
  }, []);

  const arrow = "absolute top-1/2 z-10 hidden h-20 w-11 -translate-y-1/2 place-items-center bg-white/90 text-[#0b0b0f] shadow-[0_2px_10px_rgb(16_16_24/0.18)] transition-colors hover:bg-white md:grid";
  return (
    <section
      aria-roledescription="carousel"
      aria-label={label}
      className="relative overflow-hidden sm:rounded-xl"
      onPointerEnter={() => setHeld(true)}
      onPointerLeave={() => setHeld(false)}
      onTouchStart={() => setHeld(true)}
      onTouchEnd={() => setHeld(false)}
      onFocus={() => setHeld(true)}
      onBlur={() => setHeld(false)}
    >
      <div ref={row} className="no-scrollbar flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain">
        {slides.map((s, i) => (
          <div key={i} role="group" aria-roledescription="slide" aria-label={`${i + 1} / ${n}`} inert={i !== at} className="w-full shrink-0 snap-start">
            {s}
          </div>
        ))}
      </div>
      {n > 1 && (
        <>
          <button type="button" className={arrow + " left-0 rounded-r-md"} aria-label={t("pager.prev")} onClick={() => go(at - 1)}>
            <Icon name="left" size={22} />
          </button>
          <button type="button" className={arrow + " right-0 rounded-l-md"} aria-label={t("pager.next")} onClick={() => go(at + 1)}>
            <Icon name="right" size={22} />
          </button>
          <div className="absolute inset-x-0 bottom-1 z-10 flex items-center justify-center sm:bottom-2">
            <div className="flex items-center rounded-full bg-black/35 px-1.5">
              {slides.map((_, i) => (
                <button key={i} type="button" aria-label={t("home.banner", { n: i + 1 })} aria-current={i === at} onClick={() => go(i)} className="grid h-7 w-6 place-items-center">
                  <span className={"block h-1.5 rounded-full bg-white transition-[width,opacity] duration-200 " + (i === at ? "w-4" : "w-1.5 opacity-60")} />
                </button>
              ))}
              <button type="button" aria-label={t(paused ? "home.play" : "home.pause")} onClick={() => setPaused((p) => !p)} className="grid h-7 w-7 place-items-center text-white">
                {paused ? (
                  <Icon name="play" size={11} fill="currentColor" />
                ) : (
                  <span aria-hidden className="flex gap-[3px]">
                    <i className="block h-2.5 w-[3px] bg-white" />
                    <i className="block h-2.5 w-[3px] bg-white" />
                  </span>
                )}
              </button>
            </div>
          </div>
        </>
      )}
    </section>
  );
}

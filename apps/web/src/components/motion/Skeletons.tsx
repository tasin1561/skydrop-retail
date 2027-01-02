"use client";

// Route loading skeletons (used by loading.tsx files). They fade in only after 150ms (.mo-skel), so a
// fast navigation never flashes them; shimmers pause off-screen ([data-loop]). Each mirrors its page.

import { usePathname } from "next/navigation";
import { OriginTag, PriceLine, Stars } from "@/components/ProductBits";
import { useT } from "@/i18n/client";
import { cardPreview } from "@/lib/preview";
import type { MsgKey } from "@/i18n/core";

function Shell({ label, children, className, still }: { label: MsgKey; children: React.ReactNode; className?: string; /** no fade, no shimmer */ still?: boolean }) {
  const { t } = useT();
  return (
    <div className={(still ? "still " : "mo-skel ") + (className ?? "")} aria-busy="true" data-loop="" suppressHydrationWarning>
      <span className="sr-only" role="status">
        {t(label)}
      </span>
      <div aria-hidden="true">{children}</div>
    </div>
  );
}

const B = ({ c }: { c: string }) => <div className={"skeleton " + c} />;

function CardSk() {
  return (
    <div className="overflow-hidden rounded-2xl bg-surface shadow-[var(--shadow-1)]">
      <B c="aspect-square" />
      <div className="space-y-2 p-3">
        <B c="h-4 w-20 rounded-full" />
        <B c="h-3.5 w-full rounded-md" />
        <B c="h-3.5 w-3/4 rounded-md" />
        <B c="mt-3 h-5 w-24 rounded-md" />
      </div>
    </div>
  );
}

function RailSk() {
  return (
    <section className="mt-8">
      <div className="mb-3 flex items-end justify-between px-4 sm:px-0">
        <B c="h-6 w-44 rounded-lg" />
        <B c="h-4 w-14 rounded-md" />
      </div>
      <div className="flex gap-3 overflow-hidden px-4 sm:px-0">
        {[0, 1, 2, 3, 4, 5].map((i) => (
          <div key={i} className="w-[44vw] max-w-[220px] shrink-0 sm:w-[200px]">
            <CardSk />
          </div>
        ))}
      </div>
    </section>
  );
}

function GridSk({ n = 10 }: { n?: number }) {
  return (
    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-5">
      {Array.from({ length: n }, (_, i) => (
        <CardSk key={i} />
      ))}
    </div>
  );
}

export function HomeSkeleton() {
  return (
    <Shell label="skel.store" className="mx-auto max-w-7xl pt-3 sm:px-4">
      <div className="px-4 sm:px-0">
        <B c="h-[300px] rounded-[16px] sm:h-[360px]" />
      </div>
      <div className="mt-4 flex gap-2 overflow-hidden px-4 sm:px-0">
        {[0, 1, 2, 3, 4, 5, 6].map((i) => (
          <B key={i} c="h-10 w-24 shrink-0 rounded-full" />
        ))}
      </div>
      <div className="mt-6 px-4 sm:px-0">
        <B c="h-48 rounded-[16px]" />
      </div>
      <RailSk />
      <RailSk />
    </Shell>
  );
}

export function StoreSkeleton() {
  return (
    <Shell label="skel.store" className="mx-auto max-w-7xl pt-3 sm:px-4">
      <div className="px-4 sm:px-0">
        <B c="h-[260px] rounded-[16px] sm:h-[320px]" />
      </div>
      <div className="mt-4 flex gap-2 overflow-hidden px-4 sm:px-0">
        {[0, 1, 2, 3, 4, 5].map((i) => (
          <B key={i} c="h-10 w-24 shrink-0 rounded-full" />
        ))}
      </div>
      <RailSk />
      <RailSk />
    </Shell>
  );
}

export function SearchSkeleton() {
  return (
    <Shell label="skel.search" className="mx-auto max-w-7xl px-4 pb-24 pt-4 md:pb-8">
      <div className="mb-4 space-y-2">
        <B c="h-3.5 w-40 rounded-md" />
        <B c="h-7 w-64 max-w-full rounded-lg" />
        <B c="h-4 w-72 max-w-full rounded-md" />
        <div className="flex gap-2 pt-2">
          {[0, 1, 2, 3].map((i) => (
            <B key={i} c="h-10 w-24 rounded-full" />
          ))}
        </div>
      </div>
      <div className="flex gap-6">
        <div className="hidden w-60 shrink-0 space-y-3 lg:block">
          <B c="h-64 rounded-[12px]" />
          <B c="h-40 rounded-[12px]" />
        </div>
        <div className="min-w-0 flex-1">
          <GridSk />
        </div>
      </div>
    </Shell>
  );
}

/**
 * The product page while it opens: the tapped card's own photo, title and price in their final place. Nothing moves and
 * nothing flashes; only what the card did not know is a plain, still block. Same boxes as ProductDetail and Gallery.
 */
export function ProductSkeleton() {
  const path = usePathname();
  const card = cardPreview(path);
  const p = card?.p;
  const tall = p?.market === "myntra" || p?.market === "ajio" || p?.market === "meesho";
  // one photo and nothing more to come: the page will have no row of small photos either
  const rail = !p || (p.images?.length ?? 0) > 1 || !p.detailed;
  return (
    <Shell label="skel.product" still className="mx-auto max-w-7xl pb-8 sm:px-6 lg:px-8">
      <div className="px-4 pb-2 pt-3 sm:px-0 sm:pt-5">
        <div className="flex min-h-[32px] items-center">
          <B c="h-3.5 w-56 max-w-full rounded" />
        </div>
      </div>
      <div className="grid grid-cols-1 gap-0 bg-surface pb-4 sm:rounded-xl sm:p-5 sm:shadow-[0_0_0_1px_var(--line)] lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1fr)] lg:gap-10">
        <div className="lg:flex lg:gap-4">
          {rail && (
            <div className="hidden w-16 shrink-0 flex-col gap-2 lg:flex">
              {[0, 1, 2, 3, 4].map((i) => (
                <B key={i} c="h-16 w-16 rounded-[10px]" />
              ))}
            </div>
          )}
          <div
            className={
              "min-w-0 flex-1 bg-white sm:!aspect-auto sm:h-[440px] lg:h-[min(500px,calc(100dvh-250px))] lg:min-h-[340px] lg:rounded-[12px] lg:p-6 lg:shadow-[var(--shadow-1)] " +
              (tall ? "aspect-[4/5]" : "aspect-square p-4")
            }
          >
            {/* eslint-disable-next-line @next/next/no-img-element */}
            {card?.photo ? <img src={card.photo} alt="" className="h-full w-full object-contain" /> : null}
          </div>
        </div>
        <div className="px-4 pt-5 sm:px-0 lg:pt-0">
          {p ? (
            <>
              <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <OriginTag market={p.market} />
                  </div>
                  {p.brand && <p className="mt-2 text-sm font-semibold text-accent">{p.brand}</p>}
                </div>
                <B c="h-11 w-11 shrink-0 !rounded-full" />
                <B c="-ml-1 h-11 w-11 shrink-0 !rounded-full" />
              </div>
              <p className="mt-1 text-[19px] font-bold leading-snug tracking-tight text-ink sm:text-2xl">{p.title}</p>
              <div className="mt-2">
                <Stars rating={p.rating} reviews={p.reviews} />
              </div>
              <div className="mt-4">
                <PriceLine p={p} big />
              </div>
            </>
          ) : (
            <div className="space-y-3">
              <B c="h-5 w-32 rounded-full" />
              <B c="h-6 w-full rounded" />
              <B c="h-6 w-4/5 rounded" />
              <B c="h-4 w-40 rounded" />
              <B c="mt-4 h-9 w-44 rounded" />
            </div>
          )}
          <B c="mt-6 h-16 rounded-xl" />
          <div className="mt-4 grid grid-cols-2 gap-2.5">
            <B c="h-[52px] rounded-xl" />
            <B c="h-[52px] rounded-xl" />
          </div>
        </div>
      </div>
    </Shell>
  );
}

export function AccountSkeleton() {
  return (
    <Shell label="skel.account" className="mx-auto max-w-3xl px-4 pb-24 pt-6 md:pb-12">
      <div className="flex items-center gap-3">
        <B c="h-14 w-14 rounded-2xl" />
        <div className="flex-1 space-y-2">
          <B c="h-6 w-40 rounded-lg" />
          <B c="h-4 w-56 max-w-full rounded-md" />
        </div>
      </div>
      <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {[0, 1, 2, 3].map((i) => (
          <B key={i} c="h-24 rounded-[12px]" />
        ))}
      </div>
      <div className="mt-5 space-y-3">
        {[0, 1, 2, 3, 4].map((i) => (
          <B key={i} c="h-16 rounded-[12px]" />
        ))}
      </div>
    </Shell>
  );
}

export function OrdersSkeleton() {
  return (
    <Shell label="skel.orders" className="mx-auto max-w-3xl px-4 pb-24 pt-6 md:pb-12">
      <div className="flex items-center gap-3">
        <B c="h-12 w-12 rounded-2xl" />
        <div className="flex-1 space-y-2">
          <B c="h-6 w-40 rounded-lg" />
          <B c="h-4 w-52 max-w-full rounded-md" />
        </div>
      </div>
      <B c="mt-5 h-11 rounded-full" />
      <div className="mt-4 space-y-3">
        {[0, 1, 2].map((i) => (
          <B key={i} c="h-40 rounded-[12px]" />
        ))}
      </div>
    </Shell>
  );
}

export function PageSkeleton() {
  return (
    <Shell label="skel.loading" className="mx-auto max-w-6xl px-4 pb-24 pt-6">
      <B c="h-8 w-48 rounded-xl" />
      <B c="mt-3 h-4 w-72 max-w-full rounded-md" />
      <div className="mt-6 grid gap-4 md:grid-cols-[1fr_340px]">
        <B c="h-64 rounded-[12px]" />
        <B c="hidden h-64 rounded-[12px] md:block" />
      </div>
    </Shell>
  );
}

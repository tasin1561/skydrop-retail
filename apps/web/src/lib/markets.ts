import type { MarketId, StoreMode } from "./types";
import type { MsgKey, TFn } from "@/i18n/core";

export type StoreInfo = {
  id: StoreMode;
  name: string;
  short: string;
  source: string; // shown to shoppers: where the product really comes from
  tagline: string;
  heroTitle: string;
  heroText: string;
  categories: { slug: string; label: string; icon: string }[];
};

// Original store identities for Skydrop Retail. Source domains are named in plain text only,
// so shoppers always know where an item is bought; no third-party logos or trade dress.
export const STORES: Record<StoreMode, StoreInfo> = {
  all: {
    id: "all",
    name: "All Stores",
    short: "All",
    source: "Every connected Indian store",
    tagline: "India's biggest stores, delivered to Bangladesh",
    heroTitle: "Shop India. Delivered to your door in Bangladesh.",
    heroText: "Search every connected Indian store at once. Prices in BDT, delivered by Skydrop.",
    categories: [
      { slug: "electronics", label: "Electronics", icon: "phone" },
      { slug: "fashion", label: "Fashion", icon: "shirt" },
      { slug: "beauty", label: "Beauty", icon: "beauty" },
      { slug: "grocery", label: "Grocery", icon: "grain" },
      { slug: "home", label: "Home", icon: "home" },
    ],
  },
  amazon: {
    id: "amazon",
    name: "Amazon",
    short: "Amazon",
    source: "amazon.in",
    tagline: "Electronics, beauty and everything else, sourced from amazon.in",
    heroTitle: "Millions of products from amazon.in, priced in taka",
    heroText: "Phones, audio, beauty and daily needs. We buy in India and Skydrop brings it home.",
    categories: [
      { slug: "electronics", label: "Electronics", icon: "phone" },
      { slug: "beauty", label: "Beauty", icon: "beauty" },
      { slug: "fashion", label: "Fashion", icon: "shirt" },
      { slug: "grocery", label: "Drinks & Grocery", icon: "juice" },
    ],
  },
  flipkart: {
    id: "flipkart",
    name: "Flipkart",
    short: "Flipkart",
    source: "flipkart.com",
    tagline: "Fashion, gadgets and home, sourced from flipkart.com",
    heroTitle: "India's trending fashion and gadgets, now in Bangladesh",
    heroText: "Big brands and big offers from flipkart.com, with Skydrop delivery to your district.",
    categories: [
      { slug: "fashion", label: "Fashion", icon: "shirt" },
      { slug: "electronics", label: "Electronics", icon: "phone" },
      { slug: "home", label: "Home", icon: "home" },
      { slug: "beauty", label: "Beauty", icon: "beauty" },
    ],
  },
  myntra: {
    id: "myntra",
    name: "Myntra",
    short: "Myntra",
    source: "myntra.com",
    tagline: "Fashion, footwear and beauty, sourced from myntra.com",
    heroTitle: "India's favourite fashion store, now in Bangladesh",
    heroText: "Clothing, shoes, bags and beauty from myntra.com, priced in taka with Skydrop delivery.",
    categories: [
      { slug: "fashion", label: "Fashion", icon: "shirt" },
      { slug: "beauty", label: "Beauty", icon: "beauty" },
      { slug: "home", label: "Home", icon: "home" },
    ],
  },
  nykaa: {
    id: "nykaa",
    name: "Nykaa",
    short: "Nykaa",
    source: "nykaa.com",
    tagline: "Makeup, skin care and hair care, sourced from nykaa.com",
    heroTitle: "India's favourite beauty store, now in Bangladesh",
    heroText: "Makeup, skin care, hair care and fragrance from nykaa.com, priced in taka with Skydrop delivery.",
    categories: [{ slug: "beauty", label: "Beauty", icon: "beauty" }],
  },
  ajio: {
    id: "ajio",
    name: "AJIO",
    short: "AJIO",
    source: "ajio.com",
    tagline: "Fashion brands, shoes and bags, sourced from ajio.com",
    heroTitle: "India's fashion brands, now in Bangladesh",
    heroText: "Clothing, shoes, bags and jewellery from ajio.com, priced in taka with Skydrop delivery.",
    categories: [
      { slug: "fashion", label: "Fashion", icon: "shirt" },
    ],
  },
  lenskart: {
    id: "lenskart",
    name: "Lenskart",
    short: "Lenskart",
    source: "lenskart.com",
    tagline: "Sunglasses for every face, sourced from lenskart.com",
    heroTitle: "Sunglasses from lenskart.com, now in Bangladesh",
    heroText: "Aviators, squares, rounds and cat eyes from lenskart.com, priced in taka with Skydrop delivery. No eye power needed.",
    categories: [
      { slug: "fashion", label: "Fashion", icon: "glasses" },
    ],
  },
  meesho: {
    id: "meesho",
    name: "Meesho",
    short: "Meesho",
    source: "meesho.com",
    tagline: "Low-priced fashion and home, sourced from meesho.com",
    heroTitle: "India's low-price favourites, now in Bangladesh",
    heroText: "Sarees, kurtis, jewellery, bedsheets and more from meesho.com, priced in taka with Skydrop delivery.",
    categories: [
      { slug: "fashion", label: "Fashion", icon: "shirt" },
      { slug: "home", label: "Home", icon: "home" },
    ],
  },
};

const CAT_KEYS: Record<string, MsgKey> = {
  Electronics: "store.cat.electronics", Fashion: "store.cat.fashion", Beauty: "store.cat.beauty", Grocery: "store.cat.grocery",
  Home: "store.cat.home", Shoes: "store.cat.shoes", "Drinks & Grocery": "store.cat.drinks", Gadgets: "store.cat.gadgets",
  "Staples & Snacks": "store.cat.staples", Household: "store.cat.household", "Personal care": "store.cat.personal",
};

/** STORES[m] in the shopper's language. Store names (Amazon, Flipkart, Myntra, Nykaa, AJIO, Lenskart, Meesho) and source domains stay in English; shown as plain text, never logos. */
export function storeText(m: StoreMode, t: TFn): StoreInfo {
  const s = STORES[m];
  return {
    ...s,
    name: m === "all" ? t("store.all.name") : s.name,
    short: m === "all" ? t("store.all.short") : s.short,
    source: m === "all" ? t("store.all.source") : s.source,
    tagline: t(`store.${m}.tagline` as MsgKey),
    heroTitle: t(`store.${m}.heroTitle` as MsgKey),
    heroText: t(`store.${m}.heroText` as MsgKey),
    categories: s.categories.map((c) => ({ ...c, label: CAT_KEYS[c.label] ? t(CAT_KEYS[c.label]) : c.label })),
  };
}

export const MARKET_IDS: MarketId[] = ["amazon", "flipkart", "myntra", "nykaa", "ajio", "lenskart", "meesho"];
export const STORE_MODES: StoreMode[] = ["all", "amazon", "flipkart", "myntra", "nykaa", "ajio", "lenskart", "meesho"];

/** Usual door-to-door days from each Indian store to Bangladesh (also used by the store-compare matcher). */
export const DELIVERY_DAYS: Record<MarketId, [number, number]> = { amazon: [7, 12], flipkart: [8, 13], myntra: [8, 13], nykaa: [8, 13], ajio: [8, 13], lenskart: [8, 13], meesho: [9, 14] };

export function isMarket(x: string): x is MarketId {
  return (MARKET_IDS as string[]).includes(x);
}

export function isStoreMode(x: string | null | undefined): x is StoreMode {
  return !!x && (STORE_MODES as string[]).includes(x);
}

// Default on/off state. In production this comes from the admin panel (marketplaces table).
export const DEFAULT_ENABLED: Record<MarketId, boolean> = {
  amazon: true,
  flipkart: true,
  myntra: true,
  nykaa: true,
  ajio: true,
  lenskart: true,
  meesho: true,
};

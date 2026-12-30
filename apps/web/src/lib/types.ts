export type MarketId = "amazon" | "flipkart" | "myntra" | "nykaa" | "ajio" | "lenskart" | "meesho";
export type StoreMode = MarketId | "all";

export type Variant = {
  id: string | null;
  label: string;
  dimensions: Record<string, string>;
  swatch: string | null;
  selected: boolean;
  /** From the API: false when the store shows this option as sold out (Myntra sizes have no id of their own). */
  available?: boolean;
};

export type Review = {
  author: string;
  rating: number;
  title: string;
  content: string;
  date: string;
};

export type OfferType =
  | "coupon"
  | "deal"
  | "lightning"
  | "bank"
  | "cashback"
  | "emi"
  | "partner"
  | "combo"
  | "special_price"
  | "subscribe"
  | "exchange"
  | "other";

export type Offer = {
  type: OfferType;
  title: string;
  detail?: string;
  savingInr?: number | null;
  /** true when we can use it when we buy (coupon, deal price): already in the shopper's price */
  appliesToOurPrice: boolean;
  endsAt?: string;
  claimedPct?: number;
  count?: number;
};

export type Product = {
  id: string;
  market: MarketId;
  category: string;
  title: string;
  brand: string;
  priceInr: number;
  mrpInr: number;
  rating: number;
  reviews: number;
  image: string | null;
  images: string[];
  placeholder?: { hue: number; icon: string };
  prime: boolean;
  bestSeller: boolean;
  amazonsChoice: boolean;
  salesVolume: string;
  detailed: boolean;
  demo?: boolean;
  stock?: string;
  bullets?: string[];
  specs?: Record<string, string>;
  weight?: string | null;
  variants?: Variant[];
  aplus?: string[];
  hasVideos?: boolean;
  videos?: { hls: string; thumb: string | null }[];
  reviewList?: Review[];
  starBreakdown?: { rating: number; percentage: number }[];
  deliveryKolkata?: string | null;
  categoryPath?: string[];
  /** Our category node and its parents (API), for the breadcrumb. */
  categoryTrail?: { path: string; name: string; nameBn?: string | null }[];
  offers?: Offer[];
  dealBadge?: string | null;
  couponInr?: number | null;
  effectivePriceInr?: number | null;
  dealEndsAt?: string | null;
  /** CMS flash sale: extra Skydrop discount already inside the API priceBdt (web priceBdt() subtracts it while live). */
  flashSale?: FlashSaleInfo | null;
  /** Can this ship to Bangladesh? block = cannot order, warn = info, surcharge = added to price. */
  restriction?: Restriction | null;
  /** Shopping: card badge from price history ("Lowest price in 30 days" / "Price dropped ৳X this week"). */
  priceInsight?: { type: "lowest" | "drop"; label: string; days?: number; dropBdt?: number } | null;
};

export type FlashSaleInfo = { saleId?: number | string; title?: string; endsAt: string; extraOffBdt: number; maxQty?: number | null };
export type Restriction = { action: "block" | "warn" | "surcharge"; message: string; surchargeBdt?: number };

export type CartItem = {
  productId: string;
  market: MarketId;
  title: string;
  image: string | null;
  placeholder?: { hue: number; icon: string };
  variant?: string;
  unitBdt: number;
  weightKg: number;
  qty: number;
};

export type Address = {
  id: string;
  name: string;
  phone: string;
  division: string;
  district: string;
  area: string;
  line: string;
  isDefault?: boolean;
};

export type OrderStatus =
  | "placed"
  | "verified"
  | "purchased"
  | "india_hub"
  | "in_transit"
  | "dhaka_hub"
  | "out_for_delivery"
  | "delivered"
  | "cancelled";

export type Order = {
  id: string;
  createdAt: string;
  items: CartItem[];
  address: Address;
  payment: string;
  subtotal: number;
  shipping: number;
  discount: number;
  total: number;
  status: OrderStatus;
  trackingCode: string;
  paymentStatus?: string;
  pointsRedeemed?: number;
  pointsDiscount?: number;
  pointsEarned?: number;
  timeline?: { status: string; at: string; note?: string }[];
};

export type User = { name: string; phone: string; email?: string; locale?: "en" | "bn" };

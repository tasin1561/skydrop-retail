import type { Product } from "./types";

// The product card that was just tapped. The product page opens with what the card already showed (photo, title, price)
// instead of grey boxes, and the rest fills in. Kept in this browser tab only.
let last: { p: Product; photo: string; at: number } | null = null;

export function rememberCard(p: Product, photo: string) {
  last = { p, photo, at: Date.now() };
}

/** The tapped card, for as long as its page may still be opening. */
export function cardPreview(path?: string | null) {
  if (typeof window === "undefined" || !last || Date.now() - last.at > 60_000) return null;
  return !path?.startsWith("/p/") || path === `/p/${last.p.id}` ? last : null;
}

/** The card's own photo, already downloaded: shown until the big one is there. */
export function cardPhoto(image: string | null | undefined): string | undefined {
  return image && last && last.p.image === image && Date.now() - last.at < 60_000 ? last.photo || undefined : undefined;
}

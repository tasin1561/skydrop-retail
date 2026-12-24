// The store the shopper is shopping at, in a cookie the server can read: every page (home, categories, search, deals)
// shows that store until the shopper picks another one. localStorage (state/store.tsx) keeps the client's copy.
import type { StoreMode } from "./types";

export const STORE_COOKIE = "sr-store";

export function writeStoreCookie(m: StoreMode) {
  try {
    document.cookie = `${STORE_COOKIE}=${m}; path=/; max-age=31536000; samesite=lax`;
  } catch {
    /* cookies blocked: links that name the store still work */
  }
}

export function hasStoreCookie(): boolean {
  try {
    return document.cookie.split("; ").some((c) => c.startsWith(`${STORE_COOKIE}=`));
  } catch {
    return true;
  }
}

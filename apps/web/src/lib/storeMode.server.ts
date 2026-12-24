import { cookies } from "next/headers";
import { isStoreMode } from "./markets";
import { STORE_COOKIE } from "./storeMode";
import type { StoreMode } from "./types";

/** The store a page is for: the one its URL names (?store=x), else the one the shopper chose, else every store. */
export async function storeFor(param?: string | string[]): Promise<StoreMode> {
  const p = Array.isArray(param) ? param[0] : param;
  if (isStoreMode(p)) return p;
  const chosen = (await cookies()).get(STORE_COOKIE)?.value;
  return isStoreMode(chosen) ? chosen : "all";
}

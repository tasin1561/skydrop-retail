"use client";

import { useRouter } from "next/navigation";
import { useCallback, useState } from "react";
import { ErrorState } from "./ErrorState";

/** ErrorState for server pages: "Try again" (and one automatic retry) re-renders the page from the server. */
export function RetryError(props: { title?: string; body?: string }) {
  const router = useRouter();
  const [n, setN] = useState(0);
  const retry = useCallback(() => {
    setN((x) => x + 1);
    router.refresh();
  }, [router]);
  return <ErrorState key={n} {...props} retry={retry} />;
}

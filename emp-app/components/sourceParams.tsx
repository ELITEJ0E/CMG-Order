"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";

export function CaptureSourceParams() {
  const router = useRouter();

  useEffect(() => {
    // Delay until the page is fully loaded and search params exist
    const handleCapture = () => {
      const params = new URLSearchParams(window.location.search);
      const source = params.get("source");
      const sourceId = params.get("sourceId");
      const refCode = params.get("ref");
      const referrerAccountId = params.get("accID");

      if ((source && sourceId) || (refCode && referrerAccountId)) {
        sessionStorage.setItem(
          "qr_params",
          JSON.stringify({ source, sourceId })
        );

        sessionStorage.setItem(
          "ref_params",
          JSON.stringify({ refCode, referrerAccountId })
        );

        // Remove the query params from URL without reloading
        const cleanUrl = window.location.pathname;
        router.replace(cleanUrl, { scroll: false });
      }
    };

    // Use requestAnimationFrame to ensure window.location.search is updated
    requestAnimationFrame(handleCapture);

    // Optionally, listen to popstate (back/forward navigation)
    window.addEventListener("popstate", handleCapture);

    return () => {
      window.removeEventListener("popstate", handleCapture);
    };
  }, [router]);

  return null;
}
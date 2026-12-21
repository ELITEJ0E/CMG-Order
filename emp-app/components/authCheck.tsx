"use client";

import { useEffect } from "react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import Cookies from "js-cookie";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { toast } from "sonner";

const allowedPath = [
  "/auth",
  "/otp",
  "/signup",
  "/privacy_policy",
  "/terms_of_service",
  "/home",
];

export function AuthCheck({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const searchParams = useSearchParams();
  const token = searchParams.get("token");
  const authCookies = Cookies.get("accountId");
  const sessionStart = Cookies.get("sessionStart");

  const isAllowed = allowedPath.includes(pathname) || pathname.startsWith("/menu") || pathname.startsWith("/checkout");

  const { translate } = useTranslation();


  useEffect(() => {
    try {
      if (sessionStorage.getItem("accountUnavailable")) {
        sessionStorage.removeItem("accountUnavailable");
        toast.error(translate("AccountUnavailable"), {
          id: "account-unavailable",
        });
      }
    } catch {
      // sessionStorage unavailable — skip the message
    }
  }, [translate]);

  useEffect(() => {
    // allow /home?token=xxx (a login may be in progress)
    if (pathname === "/home" && token) return;

    // session expiry check — runs on EVERY page while logged in, including
    // public ones like /menu and /checkout, so an expired session is caught
    // as soon as the page opens instead of when an order is submitted.
    // Read the cookies NOW, not the values captured at render — the effect can
    // re-run (React Strict Mode in dev, or `translate` changing) after the
    // first run already removed them, which would show the toast twice.
    const currentAccountId = Cookies.get("accountId");
    const currentSessionStart = Cookies.get("sessionStart");

    if (currentAccountId && currentSessionStart) {
      const startedAt = Date.parse(currentSessionStart);
      const maxAgeMs = 30 * 24 * 60 * 60 * 1000;

      if (!Number.isNaN(startedAt) && Date.now() - startedAt > maxAgeMs) {
        Cookies.remove("accountId");
        Cookies.remove("token");
        Cookies.remove("sessionStart");

        // Fixed id: sonner replaces a toast with the same id instead of
        // stacking a second one.
        toast.error(translate("SessionExpired"), { id: "session-expired" });

        if (pathname !== "/home") router.replace("/home");
        return;
      }
    }

    // allow public pages
    if (isAllowed) return;

    // no login
    if (!authCookies) {
      router.replace("/home");
    }
  }, [
    pathname,
    token,
    authCookies,
    sessionStart,
    isAllowed,
    router,
    translate,
  ]);

  // prevent flashing protected page
  if (!isAllowed && !authCookies && pathname !== "/home") {
    return null;
  }

  return children;
}
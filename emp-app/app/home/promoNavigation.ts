import type { AppRouterInstance } from "next/dist/shared/lib/app-router-context.shared-runtime";

export type PromoNavigationTarget =
  | { type: "menu-item"; callToId: string }
  | { type: "custom-page"; url: string }
  | { type: "rewards"; url?: string }
  | { type: "referral"; url?: string }
  | { type: "unknown"; callToId: string }
  | { type: "default" };

export function resolveCallToModule(
  callToModule?: string,
  callToId?: string,
): PromoNavigationTarget {
  switch (callToModule) {
    case "menu":
      return callToId ? { type: "menu-item", callToId } : { type: "default" };
    case "custom_page":
      return callToId
        ? { type: "custom-page", url: callToId }
        : { type: "default" };
    case "rewards":
      return callToId
        ? { type: "rewards", url: callToId }
        : { type: "rewards" };
    case "referral":
      return callToId
        ? { type: "referral", url: callToId }
        : { type: "referral" };
    default:
      return callToId ? { type: "unknown", callToId } : { type: "default" };
  }
}

export function getOrderNowLabel(callToModule?: string): string | null {
  switch (callToModule) {
    case "menu":
      return "View Menu Item";
    case "custom_page":
      return "View Promotion";
    case "rewards":
      return "View Rewards";
    default:
      return null;
  }
}

export function navigateToUrl(router: AppRouterInstance, url: string): void {
  if (!/^https?:\/\//i.test(url)) {
    router.push(url);
    return;
  }

  const parsedUrl = new URL(url);
  router.push(`${parsedUrl.pathname}${parsedUrl.search}${parsedUrl.hash}`);
}

// lib/analytics-init.ts
import ReactGA from "react-ga4";
import Cookies from "js-cookie";

const GA_MEASUREMENT_ID = process.env.NEXT_PUBLIC_GA_MEASUREMENT_ID;

// Store previous page for navigation tracking
let previousPage: string | null = null;
let pageVisitStartTime: number | null = null;

export const initializeAnalytics = () => {
  if (typeof window !== "undefined" && GA_MEASUREMENT_ID) {
    if (!window._gaInitialized) {
      ReactGA.initialize(GA_MEASUREMENT_ID);
      window._gaInitialized = true;
      console.log("GA4 initialized successfully");
    }
  }
};

export const trackPageView = (path: string, title?: string) => {
  if (typeof window !== "undefined") {
    const currentPage = path;
    const authCookies = Cookies.get("accountId");
    const userType = authCookies ? "logged_in" : "guest";

    // 1. Track time spent on previous page (if exists)
    if (previousPage && pageVisitStartTime) {
      const timeSpent = (Date.now() - pageVisitStartTime) / 1000; // in seconds

      // Track engagement time
      ReactGA.event("page_engagement", {
        page: previousPage,
        time_spent_seconds: Math.round(timeSpent),
        user_type: userType,
        next_page: currentPage,
      });
    }

    // 2. Track navigation (from → to)
    if (previousPage && previousPage !== currentPage) {
      ReactGA.event("navigation", {
        from_page: previousPage,
        to_page: currentPage,
        user_type: userType,
        is_returning: document.referrer ? "yes" : "no",
      });
    }

    // 3. Send the page view
    ReactGA.send({
      hitType: "pageview",
      page: path,
      title: title ?? document.title,
    });

    // 4. Track page-specific view with user context
    ReactGA.event("page_view", {
      page_path: path,
      page_title: title ?? document.title,
      user_type: userType,
      is_authenticated: !!authCookies,
      // You can add more context here
    });

    // 5. Update for next navigation
    previousPage = currentPage;
    pageVisitStartTime = Date.now();
  }
};

export const trackEvent = (eventName: string, params?: Record<string, any>) => {
  if (typeof window !== "undefined") {
    ReactGA.event(eventName, params);
  }
};

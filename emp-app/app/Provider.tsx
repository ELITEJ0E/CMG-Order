// app/Provider.tsx
"use client";

import { useEffect } from "react";
import { TRPCReactProvider } from "@/trpc/react";
import { AppProvider } from "./context/AppContext";
import { CartProvider } from "./context/CartContext";
import { Toaster } from "@/components/ui/sonner";
import { ThemeProvider } from "./context/ThemeContext";
import { AuthCheck } from "@/components/authCheck";
import { CaptureSourceParams } from "@/components/sourceParams";
import { initializeAnalytics } from "@/lib/analytics-init";

export function Providers({ children }: { children: React.ReactNode }) {
  useEffect(() => {
    initializeAnalytics();

    if ("serviceWorker" in navigator) {
      navigator.serviceWorker
        .register("/sw.js")
        .then((registration) => {
          console.log(
            "Service Worker registered with scope:",
            registration.scope,
          );
        })
        .catch((error) => {
          console.error("Service Worker registration failed:", error);
        });
    }
  }, []);

  return (
    <TRPCReactProvider>
      <ThemeProvider>
        <CartProvider>
          <AppProvider>
            <CaptureSourceParams />
            <AuthCheck>
              {children}
              <Toaster richColors position="top-center" />
            </AuthCheck>
          </AppProvider>
        </CartProvider>
      </ThemeProvider>
    </TRPCReactProvider>
  );
}

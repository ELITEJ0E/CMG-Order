"use client";

import React, { useEffect, useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import { X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { PWAInstallDialog } from "./PWAInstallDialog";
import { useTheme } from "@/app/context/ThemeContext";
import { useAppContext } from "@/app/context/AppContext";

const DISMISSAL_WINDOW_MS = 7 * 24 * 60 * 60 * 1000;

interface PWAInstallBannerProps {
  showImmediately?: boolean;
  paymentPrompt?: boolean;
}

export const PWAInstallBanner: React.FC<PWAInstallBannerProps> = ({
  showImmediately = false,
  paymentPrompt = false,
}) => {
  const theme = useTheme();
  const { deferredPrompt, setDeferredPrompt } = useAppContext();
  const [showBanner, setShowBanner] = useState(false);
  const [showDialog, setShowDialog] = useState(false);
  const [isDismissed, setIsDismissed] = useState(false);
  const [doNotShowAgain, setDoNotShowAgain] = useState(false);
  const [isIOS, setIsIOS] = useState(false);
  const [isStandalone, setIsStandalone] = useState(false);
  const [isInstalled, setIsInstalled] = useState(false);

  useEffect(() => {
    const userAgent = window.navigator.userAgent;
    const ios =
      /iPad|iPhone|iPod/.test(userAgent) &&
      !(window as Window & { MSStream?: unknown }).MSStream;
    const standalone =
      window.matchMedia("(display-mode: standalone)").matches ||
      (window.navigator as Navigator & { standalone?: boolean }).standalone ===
        true ||
      document.referrer.startsWith("android-app://");

    setIsIOS(ios);
    setIsStandalone(standalone);

    if (standalone) {
      setIsInstalled(true);
      return;
    }

    const hasDoNotShowAgain =
      localStorage.getItem("doNotShowPwa") === "true";
    setDoNotShowAgain(hasDoNotShowAgain);
    if (hasDoNotShowAgain) {
      setIsDismissed(true);
      return;
    }

    const lastDismissed = localStorage.getItem("pwaInstallPromptDismissedAt");
    if (
      !paymentPrompt &&
      lastDismissed &&
      Date.now() - Number(lastDismissed) < DISMISSAL_WINDOW_MS
    ) {
      setIsDismissed(true);
      return;
    }

    const timer = window.setTimeout(
      () => setShowBanner(true),
      showImmediately ? 0 : 2000,
    );
    return () => window.clearTimeout(timer);
  }, [paymentPrompt, showImmediately]);

  useEffect(() => {
    const handleBeforeInstallPrompt = (event: Event) => {
      event.preventDefault();
      localStorage.removeItem("pwaInstalled");
      setIsInstalled(false);
      setDeferredPrompt(event);
      if (
        !isDismissed &&
        !isInstalled &&
        !isStandalone &&
        localStorage.getItem("doNotShowPwa") !== "true"
      ) {
        const lastDismissed = localStorage.getItem(
          "pwaInstallPromptDismissedAt",
        );
        if (
          paymentPrompt ||
          !lastDismissed ||
          Date.now() - Number(lastDismissed) >= DISMISSAL_WINDOW_MS
        ) {
          setShowBanner(true);
        }
      }
    };

    const handleAppInstalled = () => {
      setIsInstalled(true);
      setShowBanner(false);
      setShowDialog(false);
      setDeferredPrompt(null);
      localStorage.setItem("pwaInstalled", "true");
      localStorage.removeItem("pwaInstallPromptDismissedAt");
    };

    window.addEventListener("beforeinstallprompt", handleBeforeInstallPrompt);
    window.addEventListener("appinstalled", handleAppInstalled);

    return () => {
      window.removeEventListener(
        "beforeinstallprompt",
        handleBeforeInstallPrompt,
      );
      window.removeEventListener("appinstalled", handleAppInstalled);
    };
  }, [isDismissed, isInstalled, isStandalone, setDeferredPrompt]);

  const handleCloseBanner = () => {
    if (doNotShowAgain) {
      localStorage.setItem("doNotShowPwa", "true");
    } else {
      localStorage.removeItem("doNotShowPwa");
    }
    setIsDismissed(true);
    setShowBanner(false);
    localStorage.setItem("pwaInstallPromptDismissedAt", Date.now().toString());
  };

  const handleDoNotShowAgain = () => {
    localStorage.setItem("doNotShowPwa", "true");
    setIsDismissed(true);
    setShowBanner(false);
    setShowDialog(false);
  };

  const handleBannerDoNotShowAgain = (checked: boolean | "indeterminate") => {
    const value = checked === true;
    setDoNotShowAgain(value);
    if (value) {
      localStorage.setItem("doNotShowPwa", "true");
    } else {
      localStorage.removeItem("doNotShowPwa");
    }
  };

  const handleSwipeDown = (
    _event: MouseEvent | TouchEvent | PointerEvent,
    info: { offset: { y: number } },
  ) => {
    if (info.offset.y > 80) {
      setShowBanner(false);
    }
  };

  if (isInstalled || isStandalone) return null;

  return (
    <>
      <AnimatePresence>
        {showBanner && !isDismissed && (
          <motion.div
            initial={{ y: 100, opacity: 0 }}
            animate={{ y: 0, opacity: 1 }}
            exit={{ y: 100, opacity: 0 }}
            transition={{ duration: 0.3, ease: "easeOut" }}
            drag="y"
            dragConstraints={{ top: 0, bottom: 160 }}
            dragElastic={{ top: 0.05, bottom: 0.2 }}
            onDragEnd={handleSwipeDown}
            className="fixed bottom-20 left-0 right-0 max-w-md mx-auto z-50 px-3 touch-pan-x"
          >
            <div className="bg-primary rounded-2xl shadow-lg border border-gray-100 p-3 relative">
              <button
                onClick={handleCloseBanner}
                aria-label="Dismiss install reminder"
                className="absolute top-2 right-2 p-1 hover:bg-gray-100 rounded-full transition-colors z-10"
              >
                <X className="w-4 h-4 text-primary-foreground/40" />
              </button>

              <div className="flex items-center gap-3 pr-6">
                <div className="flex-shrink-0 w-12 h-14 flex items-center justify-center">
                  <img
                    src={
                      theme.data?.seoFavicon ?? "/images/default-favicon.png"
                    }
                    alt="App logo"
                    className="w-12 h-12 rounded-2xl object-contain"
                  />
                </div>

                <div className="flex-1 min-w-0">
                  <h4 className="text-primary-foreground font-bold text-sm leading-tight">
                    Install our app for faster ordering
                  </h4>
                  <p className="text-primary-foreground/60 text-xs mt-1 leading-tight">
                    Get quick access and exclusive deals
                  </p>
                  <div className="flex items-center gap-1.5 mt-1">
                    <Checkbox
                      id="pwa-banner-do-not-show-again"
                      checked={doNotShowAgain}
                      onCheckedChange={handleBannerDoNotShowAgain}
                      className="border-primary-foreground/40 bg-transparent"
                    />
                    <label
                      htmlFor="pwa-banner-do-not-show-again"
                      className="text-xs text-primary-foreground/70 cursor-pointer leading-none"
                    >
                      Do not show again
                    </label>
                  </div>
                </div>

                <Button
                  onClick={() => setShowDialog(true)}
                  size="sm"
                  className="flex-shrink-0 rounded-full px-4 py-1.5 h-auto text-xs font-semibold bg-tertiary text-primary hover:bg-tertiary/90 primaryspace-nowrap"
                >
                  Install
                </Button>
              </div>
            </div>
          </motion.div>
        )}
      </AnimatePresence>

      <PWAInstallDialog
        isOpen={showDialog}
        onClose={() => setShowDialog(false)}
        onInstall={() => setDeferredPrompt(null)}
        onDoNotShowAgain={handleDoNotShowAgain}
        showDoNotShowAgain
        isIOS={isIOS}
        deferredPrompt={deferredPrompt}
      />
    </>
  );
};
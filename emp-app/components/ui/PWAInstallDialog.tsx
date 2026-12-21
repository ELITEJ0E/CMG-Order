"use client";

import { Dialog, DialogContent, DialogTitle } from "@/components/ui/dialog";
import { X } from "lucide-react";
import React, { useState, useEffect } from "react";
import { useTheme } from "@/app/context/ThemeContext";
import { Checkbox } from "@/components/ui/checkbox";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";


interface PWAInstallDialogProps {
  isOpen: boolean;
  onClose: () => void;
  onInstall: () => void;
  onDoNotShowAgain?: () => void;
  showDoNotShowAgain?: boolean;
  isIOS?: boolean;
  isDesktop?: boolean;
  deferredPrompt?: any;
}

export const PWAInstallDialog: React.FC<PWAInstallDialogProps> = ({
  isOpen,
  onClose,
  onInstall,
  onDoNotShowAgain,
  showDoNotShowAgain = false,
  isIOS = false,
  isDesktop = false,
  deferredPrompt,
}) => {
  const theme = useTheme();
  const { translate } = useTranslation();
  const seoFavicon = theme?.data?.seoFavicon;
  const [isClicked, setIsClicked] = useState(false);
  const [doNotShowAgain, setDoNotShowAgain] = useState(false);

  useEffect(() => {
    if (isOpen) {
      setIsClicked(false);
      setDoNotShowAgain(
        showDoNotShowAgain &&
          localStorage.getItem("doNotShowPwa") === "true",
      );
    }
  }, [isOpen, showDoNotShowAgain]);

  const handleDoNotShowAgainChange = (checked: boolean | "indeterminate") => {
    setDoNotShowAgain(checked === true);
  };

  const handleClose = () => {
    setIsClicked(false);

    if (showDoNotShowAgain) {
      if (doNotShowAgain) {
        localStorage.setItem("doNotShowPwa", "true");
        onDoNotShowAgain?.();
      } else {
        localStorage.removeItem("doNotShowPwa");
      }
    }

    onClose();
  };

  const handleInstall = async () => {
    setIsClicked(true);

    if (deferredPrompt && !isIOS) {
      try {
        deferredPrompt.prompt();

        const { outcome } = await deferredPrompt.userChoice;
        console.log(`User response to the install prompt: ${outcome}`);

        if (outcome === "dismissed") {
          setIsClicked(false);
          return;
        }

        onInstall();
      } catch (error) {
        console.error("Error during install:", error);
        setIsClicked(false);
        return;
      }
    }

    onClose();
  };

  return (
    <Dialog open={isOpen} onOpenChange={handleClose}>
      <DialogContent className="sm:max-w-sm p-6 gap-4 bg-primary rounded-2xl select-none">
        <DialogTitle className="sr-only">{translate("InstallShortcut")}</DialogTitle>

        <div className="flex flex-col items-center text-center">
          <div className="mb-4 mt-2">
            {seoFavicon ? (
              <div className="w-20 h-20 rounded-2xl overflow-hidden">
                <img
                  src={seoFavicon}
                  alt="App Logo"
                  className="w-full h-full object-cover"
                />
              </div>
            ) : (
              <div className="w-20 h-20 rounded-2xl bg-tertiary flex items-center justify-center shadow-lg">
                <span className="text-primary font-bold italic text-3xl">
                  S
                </span>
              </div>
            )}
          </div>

          <h2 className="text-xl font-bold text-primary-foreground mb-2">
            {isIOS ? "Add to Home Screen" : translate("InstallShortcut")}
          </h2>

          <p className="text-primary-foreground/60 mx-auto text-center text-sm mb-6">
            {isIOS
              ? "Add this app to your home screen for quick and easy access"
              : "Install this app on your device for quick and easy access"}
          </p>

          {isIOS ? (
            <>
              <div className="space-y-3 w-full mb-6">
                <div className="flex items-start gap-3 text-left bg-primary p-4 rounded-xl">
                  <div className="flex-shrink-0 w-7 h-7 bg-tertiary text-primary rounded-full flex items-center justify-center text-sm font-bold">
                    1
                  </div>
                  <p className="text-primary-foreground/70 text-sm">
                    Tap the{" "}
                    <span className="font-bold text-primary-foreground">
                      Share
                    </span>{" "}
                    button
                    <span className="inline-block mx-1">📤</span> at the bottom
                    of the screen
                  </p>
                </div>
                <div className="flex items-start gap-3 text-left bg-primary p-4 rounded-xl">
                  <div className="flex-shrink-0 w-7 h-7 bg-tertiary text-primary rounded-full flex items-center justify-center text-sm font-bold">
                    2
                  </div>
                  <p className="text-primary-foreground/70 text-sm">
                    Scroll down and tap{" "}
                    <span className="font-bold text-primary-foreground">
                      &quot;Add to Home Screen&quot;
                    </span>
                  </p>
                </div>
                <div className="flex items-start gap-3 text-left bg-primary p-4 rounded-xl">
                  <div className="flex-shrink-0 w-7 h-7 bg-tertiary text-primary rounded-full flex items-center justify-center text-sm font-bold">
                    3
                  </div>
                  <p className="text-primary-foreground/70 text-sm">
                    Tap{" "}
                    <span className="font-bold text-primary-foreground">
                      &quot;Add&quot;
                    </span>{" "}
                    in the top right corner
                  </p>
                </div>
              </div>
              <button
                onClick={handleClose}
                className="w-full py-3.5 px-4 bg-tertiary text-primary font-bold rounded-xl hover:opacity-90 transition-opacity active:scale-[0.98]"
              >
                Got it
              </button>
            </>
          ) : (
            <>
              <p className="text-primary-foreground/60 text-sm mb-6">
                Tap Install to add this app to your home screen
              </p>
              {showDoNotShowAgain && (
                <div className="flex items-center justify-center gap-2 mb-6 text-center">
                  <Checkbox
                    id="pwa-do-not-show-again"
                    checked={doNotShowAgain}
                    onCheckedChange={handleDoNotShowAgainChange}
                    className="border-primary-foreground/40 bg-transparent"
                  />
                  <label
                    htmlFor="pwa-do-not-show-again"
                    className="text-sm text-primary-foreground/70 cursor-pointer"
                  >
                    Do not show again
                  </label>
                </div>
              )}
              <button
                onClick={handleInstall}
                className={`w-full py-3.5 px-4 font-bold rounded-full transition-all duration-200 active:scale-[0.98] ${
                  isClicked
                    ? "bg-tertiary-foreground text-primary-foreground"
                    : "bg-tertiary text-primary hover:opacity-90"
                }`}
              >
                Install
              </button>
            </>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
};

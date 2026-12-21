"use client";

import React, { useState, useEffect, useContext } from "react";
import { useRouter } from "next/navigation";
import Cookies from "js-cookie";
import { ThemeContext } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";

interface WelcomeSheetProps {
  isOpen: boolean;
  onClose: () => void;
}

export const WelcomeSheet: React.FC<WelcomeSheetProps> = ({
  isOpen,
  onClose,
}) => {
  const router = useRouter();
  const theme = useContext(ThemeContext);
  const [isMounted, setIsMounted] = useState(false);
  const [isVisible, setIsVisible] = useState(false);
  const utils = api.useUtils();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const authCookies = Cookies.get("accountId");

  const WELCOME_IMAGE_URL = process.env.NEXT_PUBLIC_PROMOTION_BUCKET + "/welcome.svg" || "";

  useEffect(() => {
    if (!isOpen) return;

    void utils.promotion
      .getAllBanner.fetch({
        category: "carousel",
        storeBrand: storeBrand,
      })
      .then(() =>
        utils.loyalty.getLoyaltyAcc.invalidate({
          accID: authCookies ?? "",
          brandId: storeBrand,
        }),
      )
  }, [authCookies, isOpen, storeBrand, utils]);

  useEffect(() => {
    if (isOpen) {
      setIsMounted(true);
      const timer = setTimeout(() => {
        requestAnimationFrame(() => {
          setIsVisible(true);
        });
      }, 50);
      return () => clearTimeout(timer);
    } else {
      setIsVisible(false);
      const timer = setTimeout(() => setIsMounted(false), 500);
      return () => clearTimeout(timer);
    }
  }, [isOpen]);

  const handleClose = () => {
    onClose();
  };

  const handleMyRewards = () => {
    if (authCookies) {
      router.push("/rewards");
    } else {
      router.push("/signup");
    }
    onClose();
  };

  if (!isMounted) return null;

  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center pointer-events-none">
      <div
        className={`fixed inset-0 bg-primary-foreground/60 backdrop-blur-sm transition-opacity duration-500 ease-out pointer-events-auto ${
          isVisible ? "opacity-100" : "opacity-0"
        }`}
        onClick={handleClose}
      />

      <div
        className={`w-full max-w-md bg-white rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500 ${
          isVisible ? "translate-y-0" : "translate-y-full"
        }`}
        style={{
          maxHeight: "min(549px, 85dvh)",
          height: "auto",
          transitionTimingFunction: "cubic-bezier(0.32, 0.72, 0, 1)",
          willChange: "transform",
          position: "fixed",
          bottom: 0,
          left: "50%",
          transform: isVisible
            ? "translateX(-50%) translateY(0)"
            : "translateX(-50%) translateY(100%)",
        }}
      >
        <div className="flex flex-col h-full overflow-y-auto px-10 py-8 pb-4 scrollbar-hide">
          <div className="w-full rounded-xl overflow-hidden mb-4 flex-shrink-0">
            <img
              src={WELCOME_IMAGE_URL}
              alt="Welcome to Subway"
              className="w-full h-[245px] object-contain"
            />
          </div>

          <div className="flex flex-col justify-center flex-1 mb-4">
            <h3 className="text-2xl font-bold text-center text-primary-foreground mb-2 px-10">
              You&apos;re officially a{" "}
              <span className="text-tertiary">Subway Friend</span> now!
            </h3>

            <p className="text-sm text-gray-600 text-center px-2">
              Check your rewards balance anytime in the app under{" "}
              <span className="text-tertiary font-medium">
                &quot;My Rewards&quot;
              </span>{" "}
              and keep an eye out for exclusive member-only offers along the
              way.
            </p>
          </div>

          <div className="flex-shrink-0">
            <Button
              variant="default"
              onClick={handleMyRewards}
              className="w-full py-6 rounded-full font-bold hover:bg-tertiary-foreground/90 text-xl"
            >
              My Rewards
            </Button>

            <button
              onClick={onClose}
              className="text-gray-500 text-sm font-medium mt-3 mx-auto block hover:text-gray-700 transition-colors underline"
            >
              Close
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

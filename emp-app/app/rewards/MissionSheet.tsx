"use client";

import { useEffect, useContext } from "react";
import { ChevronLeft, ChevronUp } from "lucide-react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { ThemeContext } from "@/app/context/ThemeContext";
import { cn } from "@/lib/utils";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import type { StampProgram } from "@/server/api/routers/loyalty";

interface MissionSheetProps {
  isOpen: boolean;
  onClose: () => void;
  stampsCollected: number;
  totalStampsNeeded: number;
  daysLeft: number;
  stampProgram?: StampProgram | null;
}

export default function MissionSheet({
  isOpen,
  onClose,
  stampsCollected,
  totalStampsNeeded,
  stampProgram,
}: MissionSheetProps) {
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();

  const defaultIcon = stampProgram?.stampDesigns?.useDefaultStampIcon
    ? theme?.data?.pointIcon
    : (stampProgram?.stampDesigns?.collectedStampIconURL ??
      theme?.data?.pointIcon);

  const pendingIcon = stampProgram?.stampDesigns?.useDefaultStampIcon
    ? theme?.data?.pointIcon
    : (stampProgram?.stampDesigns?.pendingStampIconURL ??
      theme?.data?.pointIcon);

  const rewardIcon = stampProgram?.stampDesigns?.useDefaultRewardIcon
    ? "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/present-icon.svg"
    : (stampProgram?.stampDesigns?.rewardToClaimIconURL ??
      "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/present-icon.svg");

  const heroImage = stampProgram?.stampDesigns?.useDefaultHeroImage
    ? "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/mission_unlock.svg"
    : (stampProgram?.stampDesigns?.heroImageURL ??
      "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/mission_unlock.svg");

  const termsAndConditions =
    stampProgram?.stampDesigns?.termAndConditions ||
    translate("NoTermsAndConditions");

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => onClose();
    window.history.pushState({ sheet: "freeCookies" }, "");
    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [isOpen, onClose]);

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="right"
        className="w-full max-w-md p-0 bg-primary mx-auto"
      >
        <div className="flex flex-col h-full select-none">
          <div className="flex-1 overflow-y-auto scrollbar-hide relative">
            <div className="relative w-full h-56">
              <img
                src={heroImage}
                alt={stampProgram?.programName ?? "Mission"}
                className="w-full h-full object-cover"
              />
              <button
                onClick={onClose}
                className="absolute top-4 left-4 p-2 bg-primary rounded-full hover:bg-primary/70 transition-colors"
              >
                <ChevronLeft className="h-5 w-5 text-primary-foreground" />
              </button>
            </div>

            <div className="p-4">
              <div className="text-center mb-5">
                <h3 className="text-primary-foreground font-bold text-2xl mb-2">
                  {totalStampsNeeded} {translate("StampsToGet")}{" "}
                  {stampProgram?.programName}!
                </h3>
                <p className="text-primary-foreground text-base font-medium">
                  {stampProgram?.programDescription}                </p>
              </div>

              <div className="flex items-center justify-center gap-1 mb-4 px-4">
                {Array.from({ length: totalStampsNeeded }).map((_, index) => (
                  <div key={index} className="flex-shrink-0">
                    <img
                      src={index < stampsCollected ? defaultIcon : pendingIcon}
                      alt="Stamp"
                      className={cn(
                        "w-12 h-12 transition-all",
                        index < stampsCollected
                          ? "opacity-100"
                          : "opacity-30 grayscale",
                      )}
                    />
                  </div>
                ))}
                <div className="text-primary-foreground text-2xl mx-1 font-light">
                  =
                </div>
                <img
                  src={rewardIcon}
                  alt="Reward"
                  className="w-14 h-14 flex-shrink-0"
                />
              </div>

              <div className="text-center">
                <p className="text-primary-foreground text-base font-medium mb-4">
                  {translate("EveryStampRedemption")}
                </p>
                <div className="flex items-center justify-center gap-3">
                  <img src={rewardIcon} alt="Gift" className="w-12 h-12" />
                  <div className="text-left">
                    <p className="text-primary-foreground font-bold text-base">
                      1 x {stampProgram?.programName}
                    </p>
                    <p className="text-primary-foreground/50 text-xs">
                      {translate("ValidFor90Days")}
                    </p>
                  </div>
                </div>
              </div>

              <div className="mt-6 border-t border-primary-foreground/10 pt-4">
                <details className="group">
                  <summary className="flex items-center justify-between cursor-pointer list-none">
                    <p className="text-primary-foreground/70 text-sm font-medium">
                      {translate("TermsAndConditions")}
                    </p>
                    <ChevronUp className="h-4 w-4 text-primary-foreground/60 transition-transform group-open:rotate-180" />
                  </summary>
                  <div
                    className="text-primary-foreground/50 text-xs mt-3 leading-relaxed prose prose-sm max-w-none"
                    dangerouslySetInnerHTML={{ __html: termsAndConditions }}
                  />
                </details>
              </div>
            </div>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
}

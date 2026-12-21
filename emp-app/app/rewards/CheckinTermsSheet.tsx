"use client";

import { useEffect } from "react";
import { ChevronLeft } from "lucide-react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

interface CheckinTermsSheetProps {
  isOpen: boolean;
  onClose: () => void;
  terms: string;
}

export default function CheckinTermsSheet({
  isOpen,
  onClose,
  terms,
}: CheckinTermsSheetProps) {
  const { translate } = useTranslation();

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => onClose();
    window.history.pushState({ sheet: "checkinTerms" }, "");
    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [isOpen, onClose]);

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="bottom"
        className="p-0 bg-white mx-auto w-full max-w-md rounded-t-3xl overflow-hidden"
      >
        <div
          className="h-[50vh] overflow-y-auto"
          style={{ scrollbarWidth: "none", height: "50dvh" }}
        >
          <div className="flex flex-col p-6">
            <div className="top-0 z-50 text-primary-foreground p-4 flex items-center min-h-16 justify-between">
              <ChevronLeft
                className="w-6 h-6 cursor-pointer"
                onClick={onClose}
              />
              <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-primary">
                {translate("TermsAndConditions")}
              </h1>
            </div>

            <div className="border-b border-gray-300 opacity-40 mb-3" />

            <div
              className="text-base text-primary-foreground font-normal leading-relaxed prose prose-sm max-w-none whitespace-pre-line"
              dangerouslySetInnerHTML={{ __html: terms }}
            />
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
}

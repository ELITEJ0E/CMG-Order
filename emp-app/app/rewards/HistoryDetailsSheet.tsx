import React from "react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { useTranslation } from "../context/LanguageContext/useTranslation";

type HistoryDetailsSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  amount: string;
  points: number;
  status: string;
  // description: string;
  image: string; // Add image prop
};

export const HistoryDetailsSheet: React.FC<HistoryDetailsSheetProps> = ({
  isOpen,
  onClose,
  amount,
  points,
  status,
  // description,
  image, // Add image prop
}) => {
  const { translate } = useTranslation();
  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="bottom"
        className="h-full p-0 bg-white mx-auto w-full max-w-md rounded-t-3xl overflow-hidden"
      >
        <div
          className="h-full overflow-y-auto"
          style={{ scrollbarWidth: "none" }}
        >
          <div className="flex flex-col p-6">
            <div className="flex justify-between items-center mx-auto mb-6">
              <h3 className="text-xl font-bold text-primary ">
                {amount} {translate("Voucher")}
              </h3>
            </div>

            <div className="border-b border-gray-300 opacity-40 mb-3" />

            {/* Voucher Card */}
            <div className="bg-white rounded-xl p-6 mb-6">
              {/* Add image here */}
              <div className="mb-4 flex items-center justify-center">
                <img
                  src={image}
                  alt={`${amount} off reward`}
                  className="w-80 h-48 object-cover rounded-3xl grayscale"
                />
              </div>
              <div className="flex flex-row gap-2 my-6 mx-auto justify-center">
                <p className="text-lg text-black mb-1 font-semibold">
                  RM10 {translate("Voucher")}
                </p>
                <p className="text-lg text-tertiary-foreground font-semibold">
                  ({points} {translate("SF_Points")})
                </p>
              </div>

              <div className="border-b border-gray-300 opacity-40 my-8" />

              <div className="space-y-8 flex flex-col">
                <p className="text-lg text-primary font-semibold text-center uppercase">
                  {status}
                </p>
              </div>
            </div>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
};

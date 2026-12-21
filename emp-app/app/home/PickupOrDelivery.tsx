"use client";
import React, { useEffect, useState } from "react";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { useAppContext } from "../context/AppContext";
import { useTheme } from "../context/ThemeContext";
import { SelectOutletSheet } from "../cart/SelectOutletSheet";
import { SelectAddressSheet } from "../cart/SelectAddressSheet";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface PickupOrDeliveryProps {
  isOpen: boolean;
  onClose: () => void;
  param?: string;
  rewardOrderType?: string[];
}

export function PickupOrDelivery({
  isOpen,
  onClose,
  param,
  rewardOrderType = [],
}: PickupOrDeliveryProps) {
  const router = useRouter();
  const { orderType, setOrderType, returnUrl, setOrderTypeMenuPricing } =
    useAppContext();
  const [showOutletSheet, setShowOutletSheet] = useState(false);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);

  const rewardTypes = (rewardOrderType ?? []).map((t) => t.toLowerCase());

  const isPickupDisabled =
    rewardTypes.length > 0 && !rewardTypes.includes("pickup");

  console.log("rewardOrderType", rewardOrderType);

  const theme = useTheme();
  const { translate } = useTranslation();

  console.log("rewardOrderType", rewardOrderType);

  const handlePickup = () => {
    if (!orderType) {
      setShowPickupDeliverySheet(true);
    }
    setOrderType("pickup"); // Sync with existing orderType in AppContext
    setOrderTypeMenuPricing("pickup");
    setShowOutletSheet(true);
  };

  const handleDelivery = () => {
    if (!orderType) {
      setShowPickupDeliverySheet(true);
    }
    setOrderType("delivery"); // Sync with existing orderType in AppContext
    setOrderTypeMenuPricing("delivery");
    setShowDeliverySheet(true);
  };

  useEffect(() => {
    if (!isOpen) return;

    const onPopState = () => {
      onClose?.(); // ✅ notify parent if needed
    };

    window.history.pushState({ sheet: true }, "");
    window.addEventListener("popstate", onPopState);

    return () => {
      window.removeEventListener("popstate", onPopState);
    };
  }, [isOpen, onClose]);

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="bottom"
        className="mx-auto w-full max-w-md px-0 pt-0 pb-8 overflow-auto h-fit rounded-t-[40px] bg-white"
        showCloseButton={false}
      >
        <div className="flex flex-col">
          <div className="bg-white rounded-t-[40px] py-5 border-b border-gray-400">
            <h1 className="text-primary text-2xl font-bold font-secondary text-center">
              {translate("ReadyToOrder")}
            </h1>
          </div>
          <div className="bg-white px-6 w-full">
            <p className="text-center text-primary text-lg leading-[24px] font-medium tracking-[0.1px] my-7 mx-20">
              {translate("AskForOrderType")}
            </p>

            <div className="flex justify-between gap-4">
              <Button
                disabled={
                  process.env.NEXT_PUBLIC_EMP_REF_URL ===
                    "https://emp.cmg.com.my" ||
                  rewardOrderType?.includes("delivery")
                    ? false
                    : true
                }
                className={`flex-1 h-full w-full bg-gray-100 border border-gray-300 hover:bg-secondary rounded-2xl pt-6 px-6 flex flex-col items-center text-primary ${
                  process.env.NEXT_PUBLIC_EMP_REF_URL ===
                  "https://emp.cmg.com.my"
                    ? "opacity-50 cursor-not-allowed"
                    : ""
                }`}
                onClick={handleDelivery}
              >
                <img
                  src={theme.data?.deliveryIcon ?? "/images/HomeRider.svg"}
                  alt="Delivery"
                  width={120}
                  height={120}
                  className="rounded-lg" // Optional, if you want rounded image edges
                />
                {process.env.NEXT_PUBLIC_EMP_REF_URL ===
                "https://emp.cmg.com.my" ? (
                  <span className="text-center mt-1">
                    {translate("Delivery")}
                    {process.env.NEXT_PUBLIC_EMP_REF_URL ===
                      "https://emp.cmg.com.my" && (
                      <div className="text-xs italic">
                        {translate("ComingSoon")}
                      </div>
                    )}
                  </span>
                ) : (
                  <span className="mt-5 font-semibold">
                    {translate("Delivery")}
                  </span>
                )}
              </Button>
              <Button
                disabled={rewardOrderType?.includes("pickup") ? false : true}
                className="flex-1 h-full bg-gray-100 hover:bg-secondary hover:border-primary hover:border border border-gray-300 text-primary rounded-2xl pt-6 px-6 flex flex-col items-center"
                onClick={handlePickup}
              >
                <img
                  src={theme.data?.pickUpIcon ?? "/images/HomeBag.svg"}
                  alt="Pick Up"
                  width={120}
                  height={120}
                />
                <span className="mt-5 font-semibold">
                  {translate("Pickup")}
                </span>
              </Button>
            </div>
          </div>
          <PickupOrDelivery
            isOpen={showPickupDeliverySheet}
            onClose={() => setShowPickupDeliverySheet(false)}
          />
          <SelectOutletSheet
            open={showOutletSheet}
            onClose={() => {
              setShowOutletSheet(false);
              onClose();
            }}
            param={param}
          />
          <SelectAddressSheet
            open={showDeliverySheet}
            onClose={() => {
              setShowDeliverySheet(false);
              onClose();
            }}
            param={param}
          />
        </div>
      </SheetContent>
    </Sheet>
  );
}

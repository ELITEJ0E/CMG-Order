import React, { useState } from "react";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { useAppContext } from "../context/AppContext";
import { useTheme } from "../context/ThemeContext";
import { SelectAddressSheet } from "../cart/SelectAddressSheet";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface PickupOrDeliveryProps {
  isOpen: boolean;
  onClose: () => void;
  outletInfo?: {
    id: string;
    name: string;
    address: string;
    hours: string;
    isOpen: boolean;
    image: string;
    phone: string;
    distance: string;
    lat: number;
    lng: number;
    storePickUpStart: string;
    storePickUpEnd: string;
    storeDeliveryStart: string;
    storeDeliveryEnd: string;
    storePickUpInterval: number;
    storeDeliveryInterval: number;
    storeTypeOrderPeriod: number;
    storeTypeCustInterval_Mins: number;
    storePickUpEstimated: number;
    storeDeliveryEstimated: number;
    storeDeliveryTimeSlot: string;
    storePickupTimeSlot: string;
    storeOperationStart: string;
    storeOperationEnd: string;
    storeWeekendMon: string;
    storeWeekendTue: string;
    storeWeekendWed: string;
    storeWeekendThu: string;
    storeWeekendFri: string;
    storeWeekendSat: string;
    storeWeekendSun: string;
    storePriceTier: number;
    storeDeliveryFirstInterval: number;
    storePickUpFirstInterval: number;
    serviceType: string;
    serviceHours: string;
  };
}

export function HomePD({ isOpen, onClose, outletInfo }: PickupOrDeliveryProps) {
  const { translate } = useTranslation();
  const router = useRouter();
  const { setOrderType, setSelectedPickupOutlet, setOrderTypeMenuPricing } = useAppContext();
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const theme = useTheme();

  const handlePickup = () => {
    // Set the order type to pickup
    setOrderType("pickup");
    setOrderTypeMenuPricing("pickup");

    // If we have outlet info, set it in the context
    if (outletInfo) {
      setSelectedPickupOutlet({
        id: outletInfo.id,
        name: outletInfo.name,
        address: outletInfo.address,
        hours: outletInfo.hours,
        isOpen: outletInfo.isOpen,
        image: outletInfo.image,
        phone: outletInfo.phone,
        distance: outletInfo.distance,
        lat: outletInfo.lat,
        lng: outletInfo.lng,
        storePickUpStart: outletInfo.storePickUpStart,
        storePickUpEnd: outletInfo.storePickUpEnd,
        storeDeliveryStart: outletInfo.storeDeliveryStart,
        storeDeliveryEnd: outletInfo.storeDeliveryEnd,
        storePickUpInterval: outletInfo.storePickUpInterval,
        storeDeliveryInterval: outletInfo.storeDeliveryInterval,
        storeTypeOrderPeriod: outletInfo.storeTypeOrderPeriod,
        storeTypeCustInterval_Mins: outletInfo.storeTypeCustInterval_Mins,
        storePickUpEstimated: outletInfo.storePickUpEstimated,
        storeDeliveryEstimated: outletInfo.storeDeliveryEstimated,
        storeDeliveryTimeSlot: outletInfo.storeDeliveryTimeSlot,
        storePickupTimeSlot: outletInfo.storePickupTimeSlot,
        storeOperationStart: outletInfo.storeOperationStart,
        storeOperationEnd: outletInfo.storeOperationEnd,
        storeWeekendMon: outletInfo.storeWeekendMon,
        storeWeekendTue: outletInfo.storeWeekendTue,
        storeWeekendWed: outletInfo.storeWeekendWed,
        storeWeekendThu: outletInfo.storeWeekendThu,
        storeWeekendFri: outletInfo.storeWeekendFri,
        storeWeekendSat: outletInfo.storeWeekendSat,
        storeWeekendSun: outletInfo.storeWeekendSun,
        storePriceTier: outletInfo.storePriceTier ?? 0,
        storeDeliveryFirstInterval: outletInfo.storeDeliveryFirstInterval,
        storePickUpFirstInterval: outletInfo.storePickUpFirstInterval,
        serviceType: outletInfo.serviceType,
        serviceHours: outletInfo.serviceHours, 
      });
    }

    // Navigate to the pickup menu
    // router.push("/menu/pickup");
    router.push("/pickup"); // temporary change to this route
  };

  const handleDelivery = () => {
    setOrderType("delivery");
    setOrderTypeMenuPricing("delivery");
    setShowDeliverySheet(true);
  };

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="bottom"
        className="mx-auto w-full max-w-md px-0 pt-0 pb-8 overflow-auto h-fit rounded-t-[40px] bg-white"
      >
        <div className="flex flex-col">
          <div className="bg-white rounded-t-[40px] py-5 border-b border-gray-400">
            <h1 className="text-primary text-2xl font-bold text-center">
              Ready to Order?
            </h1>
          </div>
          <div className="bg-white px-6 w-full">
            <p className="text-center text-primary text-lg leading-[24px] font-medium tracking-[0.1px] my-7 mx-20">
              {translate("AskForOrderType")}
            </p>

            <div className="flex justify-between gap-4">
              <Button
                className="flex-1 h-full bg-gray-100 hover:bg-secondary hover:border-primary hover:border border border-gray-300 text-primary rounded-2xl pt-6 px-6 flex flex-col items-center"
                onClick={handleDelivery}
              >
                <img
                  src={theme.data?.deliveryIcon ?? "/images/HomeRider.svg"}
                  alt="Delivery"
                  width={120}
                  height={120}
                />
                <span className="mt-5 font-semibold">
                  {translate("Delivery")}
                </span>
              </Button>
              <Button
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
          <SelectAddressSheet
            open={showDeliverySheet}
            onClose={() => {
              setShowDeliverySheet(false);
              onClose();
            }}
          />
        </div>
      </SheetContent>
    </Sheet>
  );
}

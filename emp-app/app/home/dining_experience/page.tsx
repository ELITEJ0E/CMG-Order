"use client";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Clock, MapPin, ChevronLeft, Phone } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { useAppContext } from "@/app/context/AppContext";
import { cn } from "@/lib/utils";
import { useState, useEffect, useMemo } from "react";
import { HomePD } from "../HomePD";
import { api } from "@/trpc/react";

export default function RestaurantCard() {
  const { setSelectedReservationOutlet } = useAppContext();
  const { data: storeData } = api.get.getStores.useQuery({
    storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  });
  const router = useRouter();
  const searchParams = useSearchParams();

  const name = searchParams.get("name") ?? "";
  const address = searchParams.get("address") ?? "";
  const hours = searchParams.get("hours") ?? "";
  const isOpen = searchParams.get("isOpen") === "true";
  const image = searchParams.get("image") ?? "/images/shop.png";
  const phone = searchParams.get("phone") ?? "";
  // Additional outlet information
  const outletInfo = {
    id: searchParams.get("id") ?? "",
    name,
    address,
    hours,
    isOpen,
    image,
    phone,
    distance: searchParams.get("distance") ?? "",
    lat: parseFloat(searchParams.get("lat") ?? "0"),
    lng: parseFloat(searchParams.get("lng") ?? "0"),
    storePickUpStart: searchParams.get("storePickUpStart") ?? "",
    storePickUpEnd: searchParams.get("storePickUpEnd") ?? "",
    storeDeliveryStart: searchParams.get("storeDeliveryStart") ?? "",
    storeDeliveryEnd: searchParams.get("storeDeliveryEnd") ?? "",
    storePickUpInterval: parseInt(
      searchParams.get("storePickUpInterval") ?? "0",
    ),
    storeDeliveryInterval: parseInt(
      searchParams.get("storeDeliveryInterval") ?? "0",
    ),
    storeTypeOrderPeriod: parseInt(
      searchParams.get("storeTypeOrderPeriod") ?? "0",
    ),
    storeTypeCustInterval_Mins: parseInt(
      searchParams.get("storeTypeCustInterval_Mins") ?? "0",
    ),
    storePickUpEstimated: parseInt(
      searchParams.get("storePickUpEstimated") ?? "0",
    ),
    storeDeliveryEstimated: parseInt(
      searchParams.get("storeDeliveryEstimated") ?? "0",
    ),
    storeDeliveryTimeSlot: searchParams.get("storeDeliveryTimeSlot") ?? "",
    storePickupTimeSlot: searchParams.get("storePickupTimeSlot") ?? "",
    storeOperationStart: searchParams.get("storeOperationStart") ?? "",
    storeOperationEnd: searchParams.get("storeOperationEnd") ?? "",
    storeWeekendMon: searchParams.get("storeWeekendMon") ?? "",
    storeWeekendTue: searchParams.get("storeWeekendTue") ?? "",
    storeWeekendWed: searchParams.get("storeWeekendWed") ?? "",
    storeWeekendThu: searchParams.get("storeWeekendThu") ?? "",
    storeWeekendFri: searchParams.get("storeWeekendFri") ?? "",
    storeWeekendSat: searchParams.get("storeWeekendSat") ?? "",
    storeWeekendSun: searchParams.get("storeWeekendSun") ?? "",
    storePriceTier: parseInt(searchParams.get("storePriceTier") ?? "0", 10),
    storeDeliveryFirstInterval: parseInt(
      searchParams.get("storeDeliveryFirstInterval") ?? "0",
    ),
    storePickUpFirstInterval: parseInt(
      searchParams.get("storePickUpFirstInterval") ?? "0",
    ),
    serviceType: searchParams.get("serviceType") ?? "",
    serviceHours: searchParams.get("serviceHours") ?? "",
  };

  const [isSheetOpen, setIsSheetOpen] = useState(false);

  return (
    <div className="max-w-md mx-auto min-h-screen bg-white">
      <div className="relative">
        <Button
          variant="link"
          size="icon"
          className="absolute top-4 left-4 z-10 bg-background/30 text-white rounded-full"
          onClick={() => {
            router.push("/home");
          }}
        >
          <ChevronLeft className="h-6 w-6" />
        </Button>
        <div className="flex flex-col justify-between h-screen">
          <img
            src={image}
            alt="Restaurant interior"
            className="w-full h-[70vh] object-cover"
          />
          <div className="flex flex-col p-6 pt-10 rounded-t-3xl bg-white h-fit my-auto -mt-8">
            <div className="flex items-center justify-between">
              <h1 className="text-xl font-bold font-secondary text-primary">
                {name}
              </h1>
              <div className="bg-quaternary-foreground/30 text-quaternary-foreground rounded-full p-2">
                <Phone className="size-5" />
              </div>
            </div>

            <div className="space-y-2 text-sm text-primary">
              <div className="flex items-center gap-2">
                <span>{hours}</span>
                <Badge
                  variant="secondary"
                  className={cn(
                    "border rounded-lg",
                    isOpen
                      ? "bg-green-100 text-green-800 border-green-800"
                      : "bg-red-100 text-red-800 border-red-800",
                  )}
                >
                  {isOpen ? "Open" : "Close"}
                </Badge>
              </div>
              <div className="flex items-center gap-2">
                <span>{address}</span>
              </div>
            </div>
            <div className="grid gap-4 pt-4">
              {/* <Button
                variant="default"
                className="w-full rounded-full"
                onClick={() => {
                const params = new URLSearchParams(
                Object.fromEntries(
                Object.entries(outletInfo).map(([k, v]) => [k, String(v)])
                 )
               );
               router.push(`/home/reservation/detail?${params.toString()}`);
}}
              >
                Book Now
              </Button> */}
            </div>
          </div>
        </div>
      </div>

      <HomePD
        isOpen={isSheetOpen}
        onClose={() => setIsSheetOpen(false)}
        outletInfo={outletInfo}
      />
    </div>
  );
}

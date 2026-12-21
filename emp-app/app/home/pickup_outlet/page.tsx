"use client";

import { GoogleMap, MarkerF } from "@react-google-maps/api";
import { Button } from "@/components/ui/button";
import { MapProvider } from "@/app/map/MapProvider";
import { cn } from "@/lib/utils";
import { ChevronLeft, Phone, Search, X } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useEffect, useMemo } from "react";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { useTheme } from "@/app/context/ThemeContext";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
// import { getTodayStoreHours } from "@/lib/operationTimeUtils";
import Cookies from "js-cookie";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import LoadingAnimation from "@/components/loadingAnimation";

interface Coordinates {
  lat: number;
  lng: number;
}

const defaultMapContainerStyle = {
  width: "100%",
  height: "250px",
};

const calculateDistance = (
  lat1: number,
  lon1: number,
  lat2: number,
  lon2: number,
): number => {
  const R = 6371;
  const dLat = ((lat2 - lat1) * Math.PI) / 180;
  const dLon = ((lon2 - lon1) * Math.PI) / 180;
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos((lat1 * Math.PI) / 180) *
      Math.cos((lat2 * Math.PI) / 180) *
      Math.sin(dLon / 2) *
      Math.sin(dLon / 2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return R * c;
};

const defaultMapZoom = 12;

const defaultMapOptions = {
  zoomControl: true,
  tilt: 0,
  gestureHandling: "auto",
  streetViewControl: false,
  mapTypeControl: false,
  fullscreenControl: false,
  styles: [
    {
      featureType: "poi",
      elementType: "labels",
      stylers: [{ visibility: "off" }],
    },
    {
      featureType: "transit",
      elementType: "labels",
      stylers: [{ visibility: "off" }],
    },
  ],
};

export default function PickupOutlet() {
  const router = useRouter();
  const [mapCenter, setMapCenter] = useState<Coordinates | null>(null);
  const [userLocation, setUserLocation] = useState<Coordinates | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [searchQuery, setSearchQuery] = useState<string>("");
  const [isSearching, setIsSearching] = useState<boolean>(false);
  const {
    setOrderType,
    setOrderTypeMenuPricing,
    setSelectedPickupOutlet,
    setPhoneNumber,
    selectedPickupOutlet,
    cart,
    setCart,
    setVoucherDiscount,
    setSelectedVouchers,
  } = useAppContext();
  const [selectedStore, setSelectedStore] =
    useState<DeliveryPickupOutlet | null>(null);
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID;
  console.log("storeBrand", storeBrand);
  const { data: storeData, isLoading: isStoreLoading } = api.get.getPickupStore.useQuery({
    storeBrand: storeBrand ?? "SUBWAY",
  });
  const [isShowDialog, setIsShowDialog] = useState(false);

  const account = Cookies.get("accountId");
  const { data: accData, isLoading: isAccLoading } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    {
      // Only enable the query when account is not null
      enabled: !!account,
    },
  );

  const theme = useTheme();
  const { translate } = useTranslation();

  const shops = useMemo(
    () =>
      storeData?.store
        ?.filter(
          (store) =>
            store.storeStatus === "A" &&
            (store.storeLat > 0 || store.storeLon > 0),
        )
        .map((store) => {
          // Parse the current time and store operation times
          const currentTime = new Date();
          const storeStartTime = new Date(currentTime);
          const storeEndTime = new Date(currentTime);

          // const todayHours = getTodayStoreHours(store);
          // const extractStartTime = todayHours?.startTime || "";
          // const extractEndTime = todayHours?.endTime || "";

          // Set hours and minutes for operation start and end
          const [startHours, startMinutes] = store.storeOperationStart
            .split(":")
            .map(Number);
          const [endHours, endMinutes] = store.storeOperationEnd
            .split(":")
            .map(Number);

          storeStartTime.setHours(startHours, startMinutes, 0, 0);
          storeEndTime.setHours(endHours, endMinutes, 0, 0);

          // Determine if the store is open based on current time and status
          const isOpenNow =
            currentTime >= storeStartTime && currentTime <= storeEndTime;

          return {
            id: store.storeID,
            name: store.storeName,
            storetype: store.storeType,
            address: store.storeAddress,
            hours: `${store.storeOperationStart} - ${store.storeOperationEnd}`,
            isOpen: isOpenNow, // Save the boolean
            image: store.storeImage,
            phone: store.storePhone,
            lat: store.storeLat,
            lng: store.storeLon,
            storePickUpStart: store.storePickUpStart,
            storePickUpEnd: store.storePickUpEnd,
            storeDeliveryStart: store.storeDeliveryStart,
            storeDeliveryEnd: store.storeDeliveryEnd,
            storePickUpInterval: store.storePickUpInterval,
            storeDeliveryInterval: store.storeDeliveryInterval,
            storePickUpEstimated: store.storePickUpEstimated,
            storeDeliveryEstimated: store.storeDeliveryEstimated,
            storeTypeOrderPeriod: store.storeTypeOrderPeriod,
            storeTypeCustInterval_Mins: store.storeTypeCustInterval_Mins,
            storePickupTimeSlot: store.storePickupTimeSlot,
            storeDeliveryTimeSlot: store.storeDeliveryTimeSlot,
            storePriceTier: store.storePriceTier,
            storeDeliveryFirstInterval: store.storeDeliveryFirstInterval,
            storePickUpFirstInterval: store.storePickUpFirstInterval,
            serviceType: store.serviceType,
            serviceHours: store.serviceHours,
          };
        }) ?? [],
    [storeData],
  );

  const filteredShops = useMemo(() => {
    if (!searchQuery) return shops;
    const query = searchQuery.toLowerCase();
    return shops.filter(
      (shop) =>
        shop.name.toLowerCase().includes(query) ||
        shop.address.toLowerCase().includes(query),
    );
  }, [shops, searchQuery]);

  useEffect(() => {
    if (!shops.length) return;

    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const userPos: Coordinates = {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          };
          setUserLocation(userPos);

          let nearestShop = shops[0];
          let shortestDistance = calculateDistance(
            userPos.lat,
            userPos.lng,
            shops[0].lat,
            shops[0].lng,
          );

          shops.forEach((shop) => {
            const distance = calculateDistance(
              userPos.lat,
              userPos.lng,
              shop.lat,
              shop.lng,
            );
            if (distance < shortestDistance) {
              shortestDistance = distance;
              nearestShop = shop;
            }
          });

          setMapCenter({
            lat: nearestShop.lat,
            lng: nearestShop.lng,
          });
          setLoading(false);
        },
        (error) => {
          console.error("Error getting location:", error);
          setMapCenter({
            lat: shops[0].lat,
            lng: shops[0].lng,
          });
          setLoading(false);
        },
      );
    } else {
      setMapCenter({
        lat: shops[0].lat,
        lng: shops[0].lng,
      });
      setLoading(false);
    }
  }, [shops]);

  const handleSearchChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;
    setSearchQuery(value);
    setIsSearching(!!value);
  };

  const clearSearch = () => {
    setSearchQuery("");
    setIsSearching(false);
  };

  const handleSelectOutlet = (shop: DeliveryPickupOutlet) => {
    const distance = userLocation
      ? calculateDistance(
          userLocation.lat,
          userLocation.lng,
          shop.lat ?? 0,
          shop.lng ?? 0,
        ).toFixed(1)
      : null;

    if (
      selectedPickupOutlet?.storePriceTier !== shop.storePriceTier ||
      selectedPickupOutlet?.id !== shop.id
    ) {
      setCart([]);
      setVoucherDiscount(0);
      setSelectedVouchers([]);
    }

    setOrderType("pickup");
    setOrderTypeMenuPricing("pickup");
    setSelectedPickupOutlet({
      id: shop.id ?? "",
      name: shop.name ?? "",
      address: shop.address ?? "",
      hours: shop.hours ?? "",
      isOpen: shop.isOpen ?? false,
      image: shop.image ?? "",
      phone: shop.phone ?? "",
      distance: distance ? `${distance} km` : null,
      lat: shop.lat ?? 0,
      lng: shop.lng ?? 0,
      storePickUpStart: shop.storePickUpStart ?? "",
      storePickUpEnd: shop.storePickUpEnd ?? "",
      storeDeliveryStart: shop.storeDeliveryStart ?? "",
      storeDeliveryEnd: shop.storeDeliveryEnd ?? "",
      storePickUpInterval: shop.storePickUpInterval ?? 0,
      storeDeliveryInterval: shop.storeDeliveryInterval ?? 0,
      storeTypeOrderPeriod: shop.storeTypeOrderPeriod ?? 0,
      storeTypeCustInterval_Mins: shop.storeTypeCustInterval_Mins ?? 0,
      storePickUpEstimated: shop.storePickUpEstimated ?? 0,
      storeDeliveryEstimated: shop.storeDeliveryEstimated ?? 0,
      storeDeliveryTimeSlot: shop.storeDeliveryTimeSlot ?? "",
      storePickupTimeSlot: shop.storePickupTimeSlot ?? "",
      storeOperationStart: shop.storeOperationStart ?? "",
      storeOperationEnd: shop.storeOperationEnd ?? "",
      storeWeekendMon: shop.storeWeekendMon ?? "",
      storeWeekendTue: shop.storeWeekendTue ?? "",
      storeWeekendWed: shop.storeWeekendWed ?? "",
      storeWeekendThu: shop.storeWeekendThu ?? "",
      storeWeekendFri: shop.storeWeekendFri ?? "",
      storeWeekendSat: shop.storeWeekendSat ?? "",
      storeWeekendSun: shop.storeWeekendSun ?? "",
      storePriceTier: shop.storePriceTier ?? 0,
      storeDeliveryFirstInterval: shop.storeDeliveryFirstInterval ?? 0,
      storePickUpFirstInterval: shop.storePickUpFirstInterval ?? 0,
      serviceType: shop.serviceType ?? "",
      serviceHours: shop.serviceHours ?? "",
    });
    setPhoneNumber(accData?.account.accPhone ?? "");
    setVoucherDiscount(0);
    setSelectedVouchers([]);

    // router.replace("/menu/pickup");
    router.replace("/pickup"); // temporary change to this route
  };

  const handleChecking = (shop: DeliveryPickupOutlet) => {
    if (
      cart.length > 0 &&
      (selectedPickupOutlet?.id !== shop.id ||
        selectedPickupOutlet?.storePriceTier !== shop.storePriceTier)
    ) {
      setSelectedStore(shop);
      setIsShowDialog(true);
    } else {
      const distance = userLocation
        ? calculateDistance(
            userLocation.lat,
            userLocation.lng,
            shop.lat ?? 0,
            shop.lng ?? 0,
          ).toFixed(1)
        : null;

      setOrderType("pickup");
      setOrderTypeMenuPricing("pickup");
      setSelectedPickupOutlet({
        id: shop.id ?? "",
        name: shop.name ?? "",
        address: shop.address ?? "",
        hours: shop.hours ?? "",
        isOpen: shop.isOpen ?? false,
        image: shop.image ?? "",
        phone: shop.phone ?? "",
        distance: distance ? `${distance} km` : null,
        lat: shop.lat ?? 0,
        lng: shop.lng ?? 0,
        storePickUpStart: shop.storePickUpStart ?? "",
        storePickUpEnd: shop.storePickUpEnd ?? "",
        storeDeliveryStart: shop.storeDeliveryStart ?? "",
        storeDeliveryEnd: shop.storeDeliveryEnd ?? "",
        storePickUpInterval: shop.storePickUpInterval ?? 0,
        storeDeliveryInterval: shop.storeDeliveryInterval ?? 0,
        storeTypeOrderPeriod: shop.storeTypeOrderPeriod ?? 0,
        storeTypeCustInterval_Mins: shop.storeTypeCustInterval_Mins ?? 0,
        storePickUpEstimated: shop.storePickUpEstimated ?? 0,
        storeDeliveryEstimated: shop.storeDeliveryEstimated ?? 0,
        storeDeliveryTimeSlot: shop.storeDeliveryTimeSlot ?? "",
        storePickupTimeSlot: shop.storePickupTimeSlot ?? "",
        storeOperationStart: shop.storeOperationStart ?? "",
        storeOperationEnd: shop.storeOperationEnd ?? "",
        storeWeekendMon: shop.storeWeekendMon ?? "",
        storeWeekendTue: shop.storeWeekendTue ?? "",
        storeWeekendWed: shop.storeWeekendWed ?? "",
        storeWeekendThu: shop.storeWeekendThu ?? "",
        storeWeekendFri: shop.storeWeekendFri ?? "",
        storeWeekendSat: shop.storeWeekendSat ?? "",
        storeWeekendSun: shop.storeWeekendSun ?? "",
        storePriceTier: shop.storePriceTier ?? 0,
        storeDeliveryFirstInterval: shop.storeDeliveryFirstInterval ?? 0,
        storePickUpFirstInterval: shop.storePickUpFirstInterval ?? 0,
        serviceType: shop.serviceType ?? "",
        serviceHours: shop.serviceHours ?? "",
      });
      setPhoneNumber(accData?.account.accPhone ?? "");

      // router.replace("/menu/pickup");
      router.replace("/pickup"); // temporary change to this route
    }
  };

  const getShopDistance = (shop: DeliveryPickupOutlet): string | null => {
    if (!userLocation) return null;
    return calculateDistance(
      userLocation.lat,
      userLocation.lng,
      shop.lat ?? 0,
      shop.lng ?? 0,
    ).toFixed(1);
  };

  // if (loading || !mapCenter || !shops.length) {
  //   return (
  //     <div className="flex items-center justify-center h-screen">
  //       <div className="text-primary">Loading map...</div>
  //     </div>
  //   );
  // }

  return (
    <div className="bg-white mx-auto text-primary h-screen w-full max-w-md flex flex-col">
      <div className="sticky shadow-lg top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between">
        <ChevronLeft
          className="w-6 h-6 cursor-pointer"
          onClick={() => router.back()}
        />
        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
          {translate("SelectOutlet")}
        </h1>
      </div>

      <div className="sticky top-14 bg-white p-4">
        <div className="flex sm:flex-row items-center gap-4">
          <div className="relative flex-grow w-full sm:w-auto">
            <div className="relative flex items-center h-12 border border-gray-400 rounded-2xl">
              <Search className="absolute left-3 text-primary" size={20} />
              <input
                type="text"
                placeholder={translate("SearchForLocation")}
                className="w-full h-full pl-10 pr-8 text-primary placeholder-gray-400 rounded-2xl focus:outline-none"
                value={searchQuery}
                onChange={handleSearchChange}
              />
              {searchQuery && (
                <Button
                  variant="link"
                  className="absolute right-0 text-primary"
                  onClick={clearSearch}
                >
                  <X size={16} />
                </Button>
              )}
            </div>
          </div>
          <Button
            variant="secondary"
            className="flex-shrink-0 w-12 h-12 bg-secondary rounded-lg flex items-center justify-center transition-colors p-0"
            onClick={() => {
              if (shops.length) {
                setMapCenter({
                  lat: shops[0].lat,
                  lng: shops[0].lng,
                });
              }
            }}
          >
            <img
              src="/images/OutletLocation.svg"
              alt="Select Outlet Location"
              width={30}
              height={30}
            />
          </Button>
        </div>
      </div>

      <div
        className="flex-1 overflow-y-auto"
        style={{ scrollbarWidth: "none" }}
      >
        {mapCenter && !isSearching && (
          <div className="mb-4">
            <MapProvider>
              <GoogleMap
                mapContainerStyle={defaultMapContainerStyle}
                mapContainerClassName="map-container"
                center={mapCenter}
                zoom={defaultMapZoom}
                options={defaultMapOptions}
              >
                {shops.map((shop) => (
                  <MarkerF
                    key={shop.id}
                    position={{ lat: shop.lat, lng: shop.lng }}
                    title={shop.name}
                    icon={theme.data?.mapPinIcon ?? "/images/MapPin.svg"}
                    onClick={() => handleChecking(shop)}
                  />
                ))}
              </GoogleMap>
            </MapProvider>
          </div>
        )}


        {(isStoreLoading || isAccLoading) && <LoadingAnimation />}
        <div className="px-4 pb-6">
          <h2 className="text-lg font-semibold mb-4">
            {/* {isSearching ? "Search Result" : translate("NearByOutlets")} */}
            {/* {translate("NearByOutlets")} */}
            {filteredShops.length === 0
              ? translate("NoOutletsFound")
              : translate("NearByOutlets")}
          </h2>
          <div className="space-y-6">
            {filteredShops
              .sort((a, b) => {
                if (!userLocation) return 0;
                const distA = calculateDistance(
                  userLocation.lat,
                  userLocation.lng,
                  a.lat,
                  a.lng,
                );
                const distB = calculateDistance(
                  userLocation.lat,
                  userLocation.lng,
                  b.lat,
                  b.lng,
                );
                return distA - distB;
              })
              .map((shop) => (
                <div
                  key={shop.id}
                  className="w-full max-w-md overflow-hidden rounded-3xl bg-gray-100 border border-gray-300 p-5 cursor-pointer hover:border-secondary hover:border"
                  onClick={() => handleChecking(shop)}
                >
                  <div className="rounded-2xl">
                    <img
                      src={shop.image}
                      alt={shop.name}
                      className="w-full rounded-2xl"
                    />
                  </div>
                  <div className="mt-4 gap-2">
                    <h3 className="text-lg font-bold text-primary mb-2">
                      {shop.name}
                    </h3>
                    <div className="flex font-semibold items-center mb-2">
                      <span className="text-sm text-primary mr-2">
                        {getShopDistance(shop)
                          ? `${getShopDistance(shop)}km`
                          : "..."}
                      </span>
                      <span className="text-sm text-primary mr-2">|</span>
                      <span className="text-sm text-primary mr-2">
                        {convertTo12HourFormat(shop.hours)}
                      </span>
                      <span
                        className={cn("text-sm font-semibold px-2.5 rounded", {
                          "bg-green-100 text-green-800 border-tertiary-foreground border":
                            shop.isOpen,
                          "bg-red-100 text-red-800 border-red-800 border":
                            !shop.isOpen,
                        })}
                      >
                        {shop.isOpen ? "Open" : "Close"}
                      </span>
                    </div>
                    <p className="text-sm text-primary mb-2">{shop.address}</p>
                    <div className="flex flex-row items-center text-sm text-primary gap-3">
                      <p>{shop.phone}</p>
                      <Phone size={14} />
                    </div>
                  </div>
                </div>
              ))}
          </div>
        </div>
      </div>
      <Dialog open={isShowDialog} onOpenChange={setIsShowDialog}>
        <DialogContent className="max-w-xs bg-white rounded-[32px]">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/YellowExclamationMark.svg"
                className="w-auto h-auto mx-auto"
                alt="YellowExclamationMark"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary mx-auto text-center font-bold text-2xl">
             Your cart will be cleared., are you sure you
            want to continue?
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary bg-secondary border border-secondary"
              onClick={() => setIsShowDialog(false)}
            >
              No
            </Button>
            <Button
              className="w-full h-12 rounded-full text-secondary bg-primary border border-secondary"
              onClick={() => handleSelectOutlet(selectedStore ?? {})}
            >
              Yes
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}

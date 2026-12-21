import { GoogleMap, MarkerF } from "@react-google-maps/api";
import { Button } from "@/components/ui/button";
import { MapProvider } from "@/app/map/MapProvider";
import { cn } from "@/lib/utils";
import { ChevronLeft, Phone, Search, X } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useEffect, useMemo, useCallback } from "react";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { useTheme } from "@/app/context/ThemeContext";
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { convertTo12HourFormat } from "../utils/convert_12_hour_format";
import { useTranslation } from "../context/LanguageContext/useTranslation";
// import { getTodayStoreHours } from "@/lib/operationTimeUtils";

import Cookies from "js-cookie";
import LoadingAnimation from "@/components/loadingAnimation";
import { type MenuItemProps } from "@/models/menuItemModel";

interface Coordinates {
  lat: number;
  lng: number;
}

type Topping = {
  ingredientId: string;
  ingredientType: string;
  ingredientName: string;
  ingredientCode: string;
  productID: string;
  ingredientSizeCode: string;
  ingredientGroup: string;
  unitPrice: number;
  maxToppingCount: string;
  baseTopping: string;
  isExtraChoice: string;
  ingredientGroupName: string;
  modifierGroupSequence: number;
  modifierSequence: number;
};

type ComboMealResponse = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: {
    mealId: string;
    mealName: string;
    mealCategory: string;
    mealPrice: number;
  }[];
};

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

export function SelectOutletSheet(props: {
  open: boolean;
  onClose: () => void;
  param?: string;
}) {
  const router = useRouter();
  const [mapCenter, setMapCenter] = useState<Coordinates | null>(null);
  const [userLocation, setUserLocation] = useState<Coordinates | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [searchQuery, setSearchQuery] = useState<string>("");
  const [isSearching, setIsSearching] = useState<boolean>(false);
  const {
    setOrderType,
    selectedPickupOutlet,
    setSelectedPickupOutlet,
    cart,
    setCart,
    setPhoneNumber,
    setVoucherDiscount,
    setSelectedVouchers,
    orderType,
    selectedDateTime,
    storeId,
  } = useAppContext();
  const [selectedStore, setSelectedStore] =
    useState<DeliveryPickupOutlet | null>(null);
  const { data: storeData, isLoading: isStoreLoading } =
    api.get.getPickupStore.useQuery({
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });
  const account = Cookies.get("accountId");
  const { data: accData, isLoading: isAccLoading } =
    api.loyalty.getLoyaltyAcc.useQuery(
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

          // const extractStartTime = todayHours.startTime;
          // const extractEndTime = todayHours.endTime;

          // Set hours and minutes for operation start and end
          // const [startHours, startMinutes] = extractStartTime
          //   .split(":")
          //   .map(Number);
          // const [endHours, endMinutes] = extractEndTime.split(":").map(Number);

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
            storeWeekendMon: store.storeWeekendMon,
            storeWeekendTue: store.storeWeekendTue,
            storeWeekendWed: store.storeWeekendWed,
            storeWeekendThu: store.storeWeekendThu,
            storeWeekendFri: store.storeWeekendFri,
            storeWeekendSat: store.storeWeekendSat,
            storeWeekendSun: store.storeWeekendSun,
            storePriceTier: store.storePriceTier,
            storeDeliveryFirstInterval: store.storeDeliveryFirstInterval,
            storePickUpFirstInterval: store.storePickUpFirstInterval,
            serviceType: store.serviceType,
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

  // Memoize location finding logic to prevent unnecessary re-renders
  const findNearestShop = useCallback(() => {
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

  // Use useEffect to trigger location finding only when shops change
  useEffect(() => {
    findNearestShop();
  }, [findNearestShop]);

  useEffect(() => {
    if (!props.open) {
      // Reset keyboard when sheet closes
      setAllowKeyboard(false);
      return;
    }

    // Push a new history state when sheet opens
    window.history.pushState({ sheet: true }, "");

    const handlePopState = () => {
      props.onClose(); // close the sheet instead of navigating
    };

    window.addEventListener("popstate", handlePopState);

    return () => {
      window.removeEventListener("popstate", handlePopState);
    };
  }, [props.open, props.onClose]);

  const handleSearchChange = useCallback(
    (e: React.ChangeEvent<HTMLInputElement>) => {
      const value = e.target.value;
      setSearchQuery(value);
      setIsSearching(!!value);
    },
    [],
  );

  const handleInputClick = useCallback(() => {
    setAllowKeyboard(true);
  }, []);

  const clearSearch = useCallback(() => {
    setSearchQuery("");
    setIsSearching(false);
  }, []);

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
      storeWeekendMon: shop.storeWeekendMon ?? "",
      storeWeekendTue: shop.storeWeekendTue ?? "",
      storeWeekendWed: shop.storeWeekendWed ?? "",
      storeWeekendThu: shop.storeWeekendThu ?? "",
      storeWeekendFri: shop.storeWeekendFri ?? "",
      storeWeekendSat: shop.storeWeekendSat ?? "",
      storeWeekendSun: shop.storeWeekendSun ?? "",
      storePriceTier: shop.storePriceTier ?? 0,
      storeOperationStart: shop.storeOperationStart ?? "",
      storeOperationEnd: shop.storeOperationEnd ?? "",
      storeDeliveryFirstInterval: shop.storeDeliveryFirstInterval ?? 0,
      storePickUpFirstInterval: shop.storePickUpFirstInterval ?? 0,
      serviceType: shop.serviceType ?? "",
      serviceHours: shop.serviceHours ?? "",
    });
    setPhoneNumber(accData?.account.accPhone ?? "");
    props.onClose();
    // router.push(`/menu/pickup?${props.param ?? ""}`);
    router.push(`/pickup?${props.param ?? ""}`); // temporary change to this route
  };

  const handleChecking = (shop: DeliveryPickupOutlet) => {
    console.log(cart.length, "Ruka");
    if (
      cart.length > 0 &&
      (selectedPickupOutlet?.id !== shop.id ||
        selectedPickupOutlet?.storePriceTier !== shop.storePriceTier)
    ) {
      setSelectedStore(shop);
      handleSelectOutlet(shop ?? {});
    } else {
      const distance = userLocation
        ? calculateDistance(
            userLocation.lat,
            userLocation.lng,
            shop.lat ?? 0,
            shop.lng ?? 0,
          ).toFixed(1)
        : null;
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
      props.onClose();
      // router.push("/menu/pickup");
      router.push("/pickup"); // temporary change to this route
    }
  };

  const getShopDistance = useCallback(
    (shop: DeliveryPickupOutlet): string | null => {
      if (!userLocation) return null;
      return calculateDistance(
        userLocation.lat,
        userLocation.lng,
        shop.lat ?? 0,
        shop.lng ?? 0,
      ).toFixed(1);
    },
    [userLocation],
  );

  const [allowKeyboard, setAllowKeyboard] = useState(false);

  return (
    <Sheet open={props.open} onOpenChange={props.onClose}>
      <SheetContent className="p-0 mx-auto w-full max-w-md overflow-hidden">
        <div className="bg-white mx-auto text-primary h-screen w-full max-w-md flex flex-col">
          <div className="sticky shadow-lg top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between">
            <SheetTrigger asChild>
              <ChevronLeft className="w-6 h-6 cursor-pointer" />
            </SheetTrigger>
            <h1 className="flex-grow text-center text-xl text-primary font-bold font-secondary">
              {translate("SelectOutlet")}
            </h1>
          </div>

          <div className="sticky top-16 bg-white z-40 p-4">
            <div className="flex sm:flex-row items-center gap-4">
              <div className="relative flex-grow w-full sm:w-auto">
                <div className="relative flex items-center h-12 border border-gray-400 rounded-2xl">
                  <Search className="absolute left-3 text-primary" size={20} />
                  <input
                    type="text"
                    placeholder="Search for location"
                    className="w-full h-full pl-10 pr-8 text-primary placeholder-gray-400 rounded-2xl focus:outline-none"
                    value={searchQuery}
                    onChange={handleSearchChange}
                    onClick={handleInputClick}
                    inputMode={allowKeyboard ? "text" : "none"}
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
                            className={cn(
                              "text-sm font-semibold px-2.5 rounded",
                              {
                                "bg-green-100 text-green-800 border-tertiary-foreground border":
                                  shop.isOpen,
                                "bg-red-100 text-red-800 border-red-800 border":
                                  !shop.isOpen,
                              },
                            )}
                          >
                            {shop.isOpen
                              ? translate("OpenBusiness")
                              : translate("CloseBusiness")}
                          </span>
                        </div>
                        <p className="text-sm text-primary mb-2">
                          {shop.address}
                        </p>
                        <div className="flex flex-row items-center text-sm text-primary gap-3">
                          {shop.phone && (
                            <p>
                              {shop.phone.replace(
                                /(\d{2})(\d{4})(\d{4})/,
                                "$1 $2 $3",
                              )}
                            </p>
                          )}
                          <Phone size={14} />
                        </div>
                      </div>
                    </div>
                  ))}
              </div>
            </div>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
}

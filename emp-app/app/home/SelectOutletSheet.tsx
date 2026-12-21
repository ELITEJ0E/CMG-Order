"use client";

import { useEffect, useState, useMemo, useCallback, useRef } from "react";
import {
  ChevronLeft,
  Smartphone,
  Clock,
  Search,
  X,
  Navigation,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { useTheme } from "@/app/context/ThemeContext";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import Cookies from "js-cookie";
import { useCart } from "@/app/context/CartContext";
import { type MenuItemProps } from "@/models/menuItemModel";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import React from "react";

type Coordinates = {
  lat: number;
  lng: number;
};

const formatTime12Hour = (time: string): string => {
  const [hours, minutes] = time.trim().split(":").map(Number);
  if (!Number.isFinite(hours) || !Number.isFinite(minutes)) return time;

  const period = hours >= 12 ? "PM" : "AM";
  const hour12 = hours % 12 || 12;
  return `${hour12}:${String(minutes).padStart(2, "0")} ${period}`;
};

const formatHours12Hour = (hours: string): string =>
  hours
    .split("-")
    .map((time) => formatTime12Hour(time))
    .join(" - ");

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

type Outlet = {
  id?: string;
  name?: string;
  storetype?: string;
  address?: string;
  hours?: string;
  isOpen?: boolean;
  image?: string;
  phone?: string;
  lat?: number;
  lng?: number;
  storePickUpEstimated?: number;
  storeDeliveryEstimated?: number;
  storePickupTimeSlot?: string;
  storeDeliveryTimeSlot?: string;
  storePickUpStart?: string;
  storePickUpEnd?: string;
  storeDeliveryStart?: string;
  storeDeliveryEnd?: string;
  storePickUpInterval?: number;
  storeDeliveryInterval?: number;
  storeTypeOrderPeriod?: number;
  storeTypeCustInterval_Mins?: number;
  storeDeliveryFirstInterval?: number;
  storePickUpFirstInterval?: number;
  storeOperationStart?: string;
  storeOperationEnd?: string;
  storeWeekendMon?: string;
  storeWeekendTue?: string;
  storeWeekendWed?: string;
  storeWeekendThu?: string;
  storeWeekendFri?: string;
  storeWeekendSat?: string;
  storeWeekendSun?: string;
  storePriceTier?: number;
  serviceType?: string;
  serviceHours?: string;
  tax1Applicable?: string;
  tax2Applicable?: string;
  tax1?: number;
  tax2?: number;
  isBusy?: string;
  storeActive?: string;
};

interface OutletSheetProps {
  isOpen: boolean;
  onClose: () => void;
  onSelectOutlet?: (outlet: Outlet) => void;
  title?: string;
  manageHistory?: boolean;
  propOrderType?: string;
}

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

const findNearestOutlet = (
  from: Coordinates,
  list: Outlet[],
): Outlet | null => {
  let nearest: Outlet | null = null;
  let minDistance = Infinity;
  for (const outlet of list) {
    if (!outlet.lat || !outlet.lng) continue;
    const distance = calculateDistance(
      from.lat,
      from.lng,
      outlet.lat,
      outlet.lng,
    );
    if (distance < minDistance) {
      minDistance = distance;
      nearest = outlet;
    }
  }
  return nearest;
};

const OutletCardSkeleton = () => (
  <div className="rounded-xl border border-gray-200 p-4 animate-pulse">
    <div className="h-5 bg-gray-200 rounded w-3/4 mb-2" />
    <div className="h-3 bg-gray-200 rounded w-5/6 mb-3" />
    <div className="flex items-center justify-between mb-3">
      <div className="flex items-center gap-2">
        <div className="h-6 w-16 bg-gray-200 rounded-full" />
        <div className="h-6 w-16 bg-gray-200 rounded-full" />
      </div>
    </div>
    <div className="space-y-2 mb-3">
      <div className="flex items-center gap-2">
        <div className="w-3.5 h-3.5 bg-gray-200 rounded-full" />
        <div className="h-3 bg-gray-200 rounded w-48" />
      </div>
      <div className="flex items-center gap-2">
        <div className="w-3.5 h-3.5 bg-gray-200 rounded-full" />
        <div className="h-3 bg-gray-200 rounded w-32" />
      </div>
    </div>
    <div className="flex justify-end">
      <div className="h-8 w-24 bg-gray-200 rounded-full" />
    </div>
  </div>
);

export default function SelectOutletSheet({
  isOpen,
  onClose,
  onSelectOutlet,
  title = "Find a Subway",
  manageHistory = true,
  propOrderType,
}: OutletSheetProps) {
  const theme = useTheme();
  const [searchQuery, setSearchQuery] = useState("");
  const [isSearching, setIsSearching] = useState(false);
  const [userLocation, setUserLocation] = useState<Coordinates | null>(null);
  const [allowKeyboard, setAllowKeyboard] = useState(false);
  const [selectedOutletId, setSelectedOutletId] = useState<string>("");
  const [isGettingLocation, setIsGettingLocation] = useState(false);
  const [locationError, setLocationError] = useState<string | null>(null);
  const [focusedOutletId, setFocusedOutletId] = useState<string>("");
  const [showLocationPrompt, setShowLocationPrompt] = useState(false);
  const [geoResolved, setGeoResolved] = useState(false);

  const {
    setOrderType,
    selectedPickupOutlet,
    setSelectedPickupOutlet,
    cart,
    setCart,
    setPhoneNumber,
    setVoucherDiscount,
    setSelectedVouchers,
    setOrderTypeMenuPricing,
    setStoreId,
    storeId,
    selectedDateTime,
  } = useAppContext();

  const selectedPickupOutletId = selectedPickupOutlet?.id;

  const outletRefs = useRef<Record<string, HTMLDivElement | null>>({});
  const autoFocusDoneRef = useRef(false);

  const {
    data: storeData,
    isLoading: isStoreLoading,
    refetch: refetchStores,
  } = api.get.getStoresNew.useQuery({
    storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  });

  const isIOS =
    typeof navigator !== "undefined" &&
    /iPad|iPhone|iPod/.test(navigator.userAgent);

  const readStoredLocation = (): Coordinates | null => {
    try {
      const stored = sessionStorage.getItem("userLocation");
      if (!stored) return null;
      const parsed = JSON.parse(stored) as { lat?: number; lng?: number };
      if (typeof parsed.lat === "number" && typeof parsed.lng === "number") {
        return { lat: parsed.lat, lng: parsed.lng };
      }
    } catch {}
    return null;
  };

  useEffect(() => {
    if (!isOpen) return;

    if (isIOS) {
      setGeoResolved(true);
      return;
    }

    const storedLocation = readStoredLocation();
    if (storedLocation && !userLocation) {
      setUserLocation(storedLocation);
      setGeoResolved(true);
    }

    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const fresh = {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          };
          setUserLocation(fresh);
          setGeoResolved(true);
          try {
            sessionStorage.setItem("userLocation", JSON.stringify(fresh));
          } catch {}
        },
        () => {
          if (!storedLocation) setShowLocationPrompt(true);
          setGeoResolved(true);
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
      );
    } else {
      setGeoResolved(true);
    }
  }, [isOpen, isIOS]);

  useEffect(() => {
    if (isOpen) {
      refetchStores();
      autoFocusDoneRef.current = false;
      setSelectedOutletId("");
    }
  }, [isOpen, refetchStores]);

  const account = Cookies.get("accountId");
  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    { enabled: !!account },
  );

  const { translate } = useTranslation();
  const { clearCart, cart: cartState } = useCart();
  const [pendingOutlet, setPendingOutlet] = useState<Outlet | null>(null);
  const [showDistanceWarning, setShowDistanceWarning] = useState(false);

  const getOutletIsOpen = useCallback(
    (
      storeId: string,
      storeOpStart?: string,
      storeOpEnd?: string,
      serviceHoursStr?: string,
    ): boolean => {
      if (storeId === selectedPickupOutlet?.id) {
        return selectedPickupOutlet?.isOpen ?? false;
      }

      let startTime = storeOpStart ?? "08:30";
      let endTime = storeOpEnd ?? "22:00";

      // Use today's serviceHours if available
      if (serviceHoursStr) {
        try {
          const serviceHours = JSON.parse(serviceHoursStr) as Record<
            string,
            string
          >;
          const now = new Date();
          const dayNames = [
            "Sunday",
            "Monday",
            "Tuesday",
            "Wednesday",
            "Thursday",
            "Friday",
            "Saturday",
          ];
          const dayName = dayNames[now.getDay()];
          const todayHours = serviceHours[dayName];
          if (todayHours) {
            const [start, end] = todayHours.split(" - ").map((s) => s.trim());
            startTime = start || startTime;
            endTime = end || endTime;
          }
        } catch {
          // fallback to defaults storeOperation
        }
      }

      const now = new Date();
      const currentMin = now.getHours() * 60 + now.getMinutes();
      const [startH, startM] = startTime.split(":").map(Number);
      const [endH, endM] = endTime.split(":").map(Number);
      const startMin = startH * 60 + startM;
      const endMin = endH * 60 + endM;

      if (endMin <= startMin) {
        return currentMin >= startMin || currentMin <= endMin;
      }
      return currentMin >= startMin && currentMin <= endMin;
    },
    [selectedPickupOutlet?.isOpen, selectedPickupOutlet?.id],
  );

  const outlets = useMemo(
    () =>
      storeData?.store
        ?.filter(
          (store) =>
            store.storeActive === "Y" &&
            (Number(store.storeLat) >= 0 || Number(store.storeLon) >= 0),
        )
        .map((store) => ({
          id: store.storeId,
          name: store.storeName,
          storetype: store.storeType,
          address: store.storeAddress,
          hours: (() => {
            if (store.serviceHours) {
              try {
                const serviceHours = JSON.parse(store.serviceHours) as Record<
                  string,
                  string
                >;
                const today = new Date();
                const dayNames = [
                  "Sunday",
                  "Monday",
                  "Tuesday",
                  "Wednesday",
                  "Thursday",
                  "Friday",
                  "Saturday",
                ];
                const dayName = dayNames[today.getDay()];
                const todayHours = serviceHours[dayName];
                if (todayHours) return formatHours12Hour(todayHours);
              } catch {}
            }
            return formatHours12Hour(
              `${store.operationStart} - ${store.operationEnd}`,
            );
          })(),

          isOpen: getOutletIsOpen(
            store.storeId,
            store.operationStart ?? "",
            store.operationEnd ?? "",
            store.serviceHours,
          ),
          image: store.storeImage ?? "",
          phone: store.storeTel ?? "",
          lat: Number(store.storeLat) || 0,
          lng: Number(store.storeLon) || 0,
          storePickUpStart: store.storeTypePickUpOpsStart,
          storePickUpEnd: store.storeTypePickUpOpsEnd,
          storeDeliveryStart: store.storeTypeDeliveryOpsStart,
          storeDeliveryEnd: store.storeTypeDeliveryOpsEnd,
          storePickUpInterval: store.storeTypePickUpInterval_Mins,
          storeDeliveryInterval: store.storeTypeDeliveryInterval_Mins,
          storePickUpEstimated: store.storeTypePickUpEstimated_Mins,
          storeDeliveryEstimated: store.storeTypeDeliveryEstimated_Mins,
          storeTypeOrderPeriod: store.storeTypeOrderPeriod_Days,
          storeTypeCustInterval_Mins: store.storeTypeCustInterval_Mins,
          storePickupTimeSlot: store.storePickupTimeSlot,
          storeDeliveryTimeSlot: store.storeDeliveryTimeSlot,
          storePriceTier: Number(store.storeTierNo) || 0,
          storeDeliveryFirstInterval: store.storeTypeDeliveryFirstInterval_Mins,
          storePickUpFirstInterval: store.storeTypePickUpFirstInterval_Mins,
          serviceType: store.serviceType,
          serviceHours: store.serviceHours,
          storeOperationStart: store.operationStart,
          storeOperationEnd: store.operationEnd,
          tax1Applicable: store.tax1Applicable ?? "",
          tax2Applicable: store.tax2Applicable ?? "",
          tax1: store.tax1 ?? 0,
          tax2: store.tax2 ?? 0,
          isBusy: store.isBusy ?? false,
          storeActive: store.storeActive ?? "",
        })) ?? [],
    [storeData, getOutletIsOpen],
  );

  const sortedOutlets = useMemo(() => {
    if (!userLocation) return outlets;
    return [...outlets].sort((a, b) => {
      const distA = calculateDistance(
        userLocation.lat,
        userLocation.lng,
        a.lat ?? 0,
        a.lng ?? 0,
      );
      const distB = calculateDistance(
        userLocation.lat,
        userLocation.lng,
        b.lat ?? 0,
        b.lng ?? 0,
      );
      return distA - distB;
    });
  }, [outlets, userLocation]);

  const filteredOutlets = useMemo(() => {
    const radiusKm = (storeData?.radius ?? 30000) / 1000;
    if (searchQuery) {
      // Search: show all matching outlets (no radius limit)
      const query = searchQuery.toLowerCase();
      return sortedOutlets.filter(
        (outlet) =>
          (outlet.name ?? "").toLowerCase().includes(query) ||
          (outlet.address ?? "").toLowerCase().includes(query),
      );
    }
    // Default: only show outlets within the radius, sorted by distance.
    // The currently selected outlet is always kept in the list even when it
    // falls outside the radius, so the user's current selection stays visible
    // and highlighted.
    if (!userLocation) return sortedOutlets;
    return sortedOutlets.filter((outlet) => {
      if (outlet.id === selectedPickupOutletId) return true;
      const distance = calculateDistance(
        userLocation.lat,
        userLocation.lng,
        outlet.lat ?? 0,
        outlet.lng ?? 0,
      );
      return distance <= radiusKm;
    });
  }, [
    sortedOutlets,
    searchQuery,
    userLocation,
    storeData?.radius,
    selectedPickupOutletId,
  ]);

  const isResolvingLocation = !geoResolved && !userLocation;
  const showOutletSkeleton =
    isResolvingLocation || (isStoreLoading && !storeData);

  const initialFocusOutlet = useMemo(() => {
    if (filteredOutlets.length === 0) return null;
    return (
      filteredOutlets.find((o) => o.id === selectedPickupOutletId) ??
      filteredOutlets[0] ??
      null
    );
  }, [filteredOutlets, selectedPickupOutletId]);

  useEffect(() => {
    if (outlets.length > 0 && !selectedOutletId) {
      if (
        selectedPickupOutlet?.id &&
        outlets.some((o) => o.id === selectedPickupOutlet.id)
      ) {
        setSelectedOutletId(selectedPickupOutlet.id);
      }
    }
  }, [outlets, selectedPickupOutlet, selectedOutletId]);

  useEffect(() => {
    if (!isOpen) return;
    if (!initialFocusOutlet) return;
    if (!geoResolved) return;

    const targetOutlet = initialFocusOutlet;
    if (!targetOutlet?.id) return;

    if (autoFocusDoneRef.current) return;

    autoFocusDoneRef.current = true;

    if (focusedOutletId === targetOutlet.id) return;

    handleFocusOutlet(targetOutlet);
  }, [isOpen, initialFocusOutlet, userLocation, geoResolved, focusedOutletId]);

  useEffect(() => {
    if (!manageHistory || !isOpen) return;
    window.history.pushState({ sheet: "selectOutlet" }, "");
    const handlePopState = () => onClose();
    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [isOpen, onClose, manageHistory]);

  const confirmOutletSelection = (outlet: Outlet) => {
    console.log("confirmOutletSelection", outlet);
    const newStoreId = outlet.id ?? "";
    setStoreId(newStoreId);
    const distance =
      userLocation && outlet.lat && outlet.lng
        ? calculateDistance(
            userLocation.lat,
            userLocation.lng,
            outlet.lat,
            outlet.lng,
          ).toFixed(1)
        : null;

    const effectiveOrderType = propOrderType === "eat-in" ? "eat-in" : "to-go";
    setOrderType(effectiveOrderType);
    setOrderTypeMenuPricing(propOrderType === "eat-in" ? "eat-in" : "to-go");
    setSelectedPickupOutlet({
      id: outlet.id ?? "",
      name: outlet.name ?? "",
      address: outlet.address ?? "",
      hours: outlet.hours ?? "",
      isOpen: outlet.isOpen ?? false,
      image: outlet.image ?? "",
      phone: outlet.phone ?? "",
      distance: distance ? `${distance} km` : null,
      lat: outlet.lat ?? 0,
      lng: outlet.lng ?? 0,
      storePickUpStart: outlet.storePickUpStart ?? "",
      storePickUpEnd: outlet.storePickUpEnd ?? "",
      storeDeliveryStart: outlet.storeDeliveryStart ?? "",
      storeDeliveryEnd: outlet.storeDeliveryEnd ?? "",
      storePickUpInterval: outlet.storePickUpInterval ?? 0,
      storeDeliveryInterval: outlet.storeDeliveryInterval ?? 0,
      storeTypeOrderPeriod: outlet.storeTypeOrderPeriod ?? 0,
      storeTypeCustInterval_Mins: outlet.storeTypeCustInterval_Mins ?? 0,
      storePickUpEstimated: outlet.storePickUpEstimated ?? 0,
      storeDeliveryEstimated: outlet.storeDeliveryEstimated ?? 0,
      storeDeliveryTimeSlot: outlet.storeDeliveryTimeSlot ?? "",
      storePickupTimeSlot: outlet.storePickupTimeSlot ?? "",
      storeOperationStart: outlet.storeOperationStart ?? "",
      storeOperationEnd: outlet.storeOperationEnd ?? "",
      storeWeekendMon: outlet.storeWeekendMon ?? "",
      storeWeekendTue: outlet.storeWeekendTue ?? "",
      storeWeekendWed: outlet.storeWeekendWed ?? "",
      storeWeekendThu: outlet.storeWeekendThu ?? "",
      storeWeekendFri: outlet.storeWeekendFri ?? "",
      storeWeekendSat: outlet.storeWeekendSat ?? "",
      storeWeekendSun: outlet.storeWeekendSun ?? "",
      storePriceTier: outlet.storePriceTier ?? 0,
      storeDeliveryFirstInterval: outlet.storeDeliveryFirstInterval ?? 0,
      storePickUpFirstInterval: outlet.storePickUpFirstInterval ?? 0,
      serviceType: outlet.serviceType ?? "",
      serviceHours: outlet.serviceHours ?? "",
      tax1Applicable: outlet.tax1Applicable ?? "",
      tax2Applicable: outlet.tax2Applicable ?? "",
      tax1: outlet.tax1 ?? 0,
      tax2: outlet.tax2 ?? 0,
      isBusy: outlet.isBusy ?? "",
      storeActive: outlet.storeActive ?? "",
    });
    setPhoneNumber(accData?.account?.accPhone ?? "");
    onSelectOutlet?.(outlet);

    checkItemPrice(
      newStoreId,
      effectiveOrderType === "eat-in" ? "EATIN" : "PICKUP",
    );

    onClose();
  };

  const malaysiaTime = useMemo(() => {
    if (selectedDateTime) {
      const d = new Date(selectedDateTime);
      const hours = d.getHours().toString().padStart(2, "0");
      const minutes = d.getMinutes().toString().padStart(2, "0");
      return `${hours}:${minutes}`;
    } else {
      const now = new Date();
      return now.toLocaleTimeString("en-MY", {
        timeZone: "Asia/Kuala_Lumpur",
        hour: "2-digit",
        minute: "2-digit",
        hour12: false,
      });
    }
  }, [selectedDateTime]);

  const utils = api.useUtils();

  const checkItemPrice = async (
    targetStoreId: string,
    targetOrderType: string,
  ) => {
    try {
      const menu = await utils.get.getAllCateogories.fetch({
        storeid: targetStoreId,
        lang: "EN",
        orderType: targetOrderType,
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        orderDateTime: selectedDateTime
          ? new Date(selectedDateTime).toISOString()
          : new Date().toISOString(),
      });

      const menuList = menu?.categories ?? [];
      const allProducts = menuList.flatMap((category) => category.products);
      const productByCode = new Map(allProducts.map((p) => [p.productCode, p]));

      const updatedCart: MenuItemProps[] = await Promise.all(
        cart.map(async (cartItem): Promise<MenuItemProps> => {
          const latestProduct = productByCode.get(cartItem.productCode);

          // base price: override price wins if a campaign is active, otherwise latest catalog price
          const basePrice = latestProduct?.price ?? cartItem.price;
          const latestPrice = basePrice;

          // --- Toppings ---
          let latestToppingPrice = cartItem.toppingPrice ?? 0;
          let latestToppingName = cartItem.topping?.toppingName ?? "";

          if (cartItem.toppingList) {
            // Keep BOTH the ingredient code and its quantity (e.g. "6500101:2" -> EXTRA = 2x)
            const toppingCodes = cartItem.toppingList
              .split(",")
              .filter(Boolean)
              .map((entry) => {
                const [code, qty] = entry.split(":");
                return { code, qty: parseInt(qty, 10) || 1 };
              });

            try {
              const toppingResponse = await utils.get.getProductTopping.fetch({
                productID: cartItem.productID || cartItem.productCode,
                storeID: targetStoreId,
                orderType: targetOrderType,
                storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
                toppingDateTime: malaysiaTime,
              });

              const toppings =
                (toppingResponse as unknown as { toppings?: Topping[] })
                  ?.toppings ?? [];

              latestToppingPrice = toppingCodes.reduce((sum, { code, qty }) => {
                const matchedTopping = toppings.find(
                  (t) => t.ingredientCode === code,
                );
                return sum + (matchedTopping?.unitPrice ?? 0) * qty;
              }, 0);

              latestToppingName = toppingCodes
                .map(({ code, qty }) => {
                  const matched = toppings.find(
                    (t) => t.ingredientCode === code,
                  );
                  if (!matched) return null;
                  return qty === 2
                    ? `${code}:${matched.ingredientName} x2`
                    : `${code}:${matched.ingredientName}`;
                })
                .filter(Boolean)
                .join(", ");
            } catch (err) {
              console.error(
                `Failed to refresh topping prices for ${cartItem.productCode}:`,
                err,
              );
              // fall back to existing toppingPrice / toppingName on failure
            }
          }

          // --- Meal (combo) ---
          let latestMealPrice = cartItem.mealPrice ?? 0;
          let latestMealData = cartItem.mealData;

          if (cartItem.mealData) {
            try {
              const comboResponse =
                (await utils.get.getGroupProductsComboMeal.fetch({
                  productId: cartItem.productID || cartItem.productCode,
                  storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
                  productGroupId: cartItem.categoryID ?? 0,
                  storeId: targetStoreId,
                })) as unknown as ComboMealResponse[];

              const allMeals = (comboResponse ?? []).flatMap(
                (combo) => combo.meals ?? [],
              );

              const matchedMeal = allMeals.find(
                (m) => m.mealId === cartItem.mealId,
              );

              if (matchedMeal) {
                latestMealPrice = matchedMeal.mealPrice;
                latestMealData = {
                  ...cartItem.mealData,
                  mealPrice: matchedMeal.mealPrice,
                };
              }
            } catch (err) {
              console.error(
                `Failed to refresh meal price for ${cartItem.productCode}:`,
                err,
              );
              // fall back to existing mealPrice on failure
            }
          }

          const mealToppingPrice = cartItem.mealToppingPrice ?? 0;

          // fullPrice = qty * (price(or override) + toppingPrice + mealPrice + mealToppingPrice)
          const newFullPrice =
            latestPrice +
            latestToppingPrice +
            latestMealPrice +
            mealToppingPrice;

          return {
            ...cartItem,
            price: latestPrice,
            toppingPrice: latestToppingPrice,
            toppingName: latestToppingName,
            topping: {
              ...cartItem.topping,
              toppingPrice: latestToppingPrice,
              toppingName: latestToppingName,
              toppingList: cartItem.topping?.toppingList ?? "",
              baseToppingList: cartItem.topping?.baseToppingList ?? [],
              additionalToppingList:
                cartItem.topping?.additionalToppingList ?? [],
            },
            mealPrice: latestMealPrice,
            mealData: latestMealData,
            fullPrice: newFullPrice,
          };
        }),
      );

      setCart(updatedCart);
    } catch (error) {
      console.error("Failed to check item prices:", error);
    }
  };

  const handleSelectOutlet = (outlet: Outlet) => {
    // Check if the outlet is beyond the allowed radius
    if (userLocation && outlet.lat && outlet.lng) {
      const radiusKm = (storeData?.radius ?? 30000) / 1000;
      const distance = calculateDistance(
        userLocation.lat,
        userLocation.lng,
        outlet.lat,
        outlet.lng,
      );
      if (distance > radiusKm) {
        setPendingOutlet(outlet);
        setShowDistanceWarning(true);
        return;
      }
    }

    if (cart.length > 0 && storeId !== outlet.id) {
      setPendingOutlet(outlet);
      confirmOutletSelection(outlet);
      return;
    }

    confirmOutletSelection(outlet);
  };

  const handleFocusOutlet = useCallback((outlet: Outlet) => {
    const outletId = outlet.id ?? "";
    setSelectedOutletId(outletId);
    setFocusedOutletId(outletId);

    outletRefs.current[outletId]?.scrollIntoView({
      behavior: "smooth",
      block: "center",
    });
  }, []);

  const getShopDistance = (shop: Outlet): string | null => {
    if (!userLocation || !shop.lat || !shop.lng) return null;
    const distance = calculateDistance(
      userLocation.lat,
      userLocation.lng,
      shop.lat,
      shop.lng,
    );
    return distance < 1
      ? `${(distance * 1000).toFixed(0)}m`
      : `${distance.toFixed(1)} km`;
  };

  const requestLocationFromGesture = useCallback(() => {
    if (!navigator.geolocation) {
      setLocationError("Geolocation is not supported by your browser");
      return;
    }

    setIsGettingLocation(true);
    setShowLocationPrompt(false);

    navigator.geolocation.getCurrentPosition(
      (position) => {
        const userPos: Coordinates = {
          lat: position.coords.latitude,
          lng: position.coords.longitude,
        };
        setUserLocation(userPos);
        setLocationError(null);
        setIsGettingLocation(false);

        try {
          sessionStorage.setItem("userLocation", JSON.stringify(userPos));
        } catch {}

        const nearest = findNearestOutlet(userPos, filteredOutlets);
        setFocusedOutletId(nearest?.id ?? "");
        if (nearest?.id) {
          setSelectedOutletId(nearest.id);
          outletRefs.current[nearest.id]?.scrollIntoView({
            behavior: "smooth",
            block: "center",
          });
        }
      },
      (error) => {
        console.log("Location error:", error.message);
        setLocationError(
          "Unable to access your location. Please enable location services.",
        );
        setIsGettingLocation(false);
      },
      {
        enableHighAccuracy: true,
        timeout: 10000,
        maximumAge: 0,
      },
    );
  }, [filteredOutlets]);

  return (
    <>
      <Sheet
        open={isOpen}
        onOpenChange={(open) => {
          onClose();
        }}
      >
        <SheetContent
          side="right"
          className="w-full max-w-md p-0 bg-primary mx-auto select-none"
        >
          <div className="flex flex-col h-full">
            <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center">
              <button onClick={onClose} className="mr-4">
                <ChevronLeft className="h-6 w-6 text-primary" />
              </button>
              <SheetTitle className="flex-1 text-center text-lg font-medium text-primary">
                {translate("FindSub")}
              </SheetTitle>
              <div className="w-6" />
            </div>

            <div className="bg-primary px-4 py-4 border-b border-gray-100">
              <div className="flex gap-2">
                <div className="relative flex-1">
                  <div className="relative flex items-center h-11 border border-gray-200 rounded-full bg-gray-50">
                    <Search
                      className="absolute left-3 text-primary-foreground/50"
                      size={18}
                    />
                    <input
                      type="text"
                      placeholder={translate("SearchOutlet")}
                      className="w-full h-full pl-10 pr-8 text-primary-foreground placeholder-primary-foreground/50 rounded-full focus:outline-none focus:ring-2 focus:ring-tertiary bg-transparent"
                      value={searchQuery}
                      onChange={(e) => {
                        setSearchQuery(e.target.value);
                        setIsSearching(!!e.target.value);
                      }}
                      onClick={() => setAllowKeyboard(true)}
                      inputMode={allowKeyboard ? "text" : "none"}
                    />
                    {searchQuery && (
                      <Button
                        variant="ghost"
                        size="sm"
                        className="absolute right-1 text-primary-foreground/50 hover:text-primary-foreground hover:bg-transparent"
                        onClick={() => {
                          setSearchQuery("");
                          setIsSearching(false);
                        }}
                      >
                        <X size={16} />
                      </Button>
                    )}
                  </div>
                </div>
                <Button
                  variant="outline"
                  onClick={requestLocationFromGesture}
                  disabled={isGettingLocation}
                  className="flex-shrink-0 w-11 h-11 hover:bg-primary-foreground/10 border-primary-foreground/10 bg-primary-foreground/5 rounded-full flex items-center justify-center"
                  title={translate("CurrentLocation")}
                >
                  <Navigation className="text-primary-foreground w-auto h-auto" />
                </Button>
              </div>
            </div>

            <div className="flex-1 overflow-y-auto px-4 pb-6 pt-4 space-y-4">
              {showOutletSkeleton ? (
                <>
                  <OutletCardSkeleton />
                  <OutletCardSkeleton />
                  <OutletCardSkeleton />
                  <OutletCardSkeleton />
                  <OutletCardSkeleton />
                  <OutletCardSkeleton />
                </>
              ) : (
                filteredOutlets.map((outlet) => {
                  const isOpen = getOutletIsOpen(
                    outlet.id ?? "",
                    outlet.storeOperationStart ?? "",
                    outlet.storeOperationEnd ?? "",
                    outlet.serviceHours ?? "",
                  );

                  return (
                    <div
                      key={outlet.id}
                      ref={(el) => {
                        outletRefs.current[outlet.id ?? ""] = el;
                      }}
                      onClick={() => handleFocusOutlet(outlet)}
                      className={`rounded-xl border p-4 cursor-pointer transition-colors ${
                        selectedOutletId === outlet.id
                          ? "border-secondary-foreground bg-secondary-foreground/5"
                          : "border-gray-200 hover:border-gray-300"
                      }`}
                    >
                      <h3 className="font-bold text-primary-foreground text-base mb-1">
                        {outlet.name}
                      </h3>
                      {outlet.address && (
                        <p className="text-xs text-primary-foreground/60 mb-2">
                          {outlet.address}
                        </p>
                      )}

                      <div className="flex items-center justify-between mb-3">
                        <div className="flex items-center gap-2">
                          <span
                            className={`text-xs font-semibold px-2 py-0.5 rounded-full ${
                              outlet.storeActive === "N"
                                ? "bg-red-100 text-red-800"
                                : outlet.isBusy === "Y"
                                  ? "bg-tertiary-foreground text-primary-foreground"
                                  : isOpen
                                    ? "bg-green-100 text-green-800"
                                    : "bg-red-100 text-red-800"
                            }`}
                          >
                            {outlet.storeActive === "N"
                              ? "Unavailable"
                              : outlet.isBusy === "Y"
                                ? "Busy"
                                : isOpen
                                  ? translate("OpenBusiness")
                                  : translate("CloseBusiness")}
                          </span>
                          {getShopDistance(outlet) && (
                            <span className="bg-tertiary/20 text-primary-foreground text-xs font-semibold px-2 py-0.5 rounded-full">
                              {getShopDistance(outlet)}
                            </span>
                          )}
                        </div>
                      </div>

                      <div className="flex items-center justify-between mb-3 text-xs text-primary-foreground">
                        <div className="flex items-center gap-1.5">
                          <Clock className="w-3.5 h-3.5 text-primary-foreground/50 flex-shrink-0" />
                          <span>{outlet.hours}</span>
                        </div>
                        {outlet.phone && (
                          <a
                            href={`tel:${outlet.phone?.replace(/\s+/g, "")}`}
                            onClick={(e) => e.stopPropagation()}
                            className="flex items-center gap-1.5 underline underline-offset-2 hover:text-tertiary transition-colors"
                          >
                            <Smartphone className="w-3.5 h-3.5 text-primary-foreground/50 flex-shrink-0" />
                            <span>{outlet.phone}</span>
                          </a>
                        )}
                      </div>

                      <div className="flex justify-end">
                        <Button
                          onClick={(e) => {
                            e.stopPropagation();
                            handleSelectOutlet(outlet);
                          }}
                          className="bg-tertiary-foreground hover:bg-tertiary-foreground/90 text-primary-foreground font-bold rounded-full text-base transition-colors"
                        >
                          {translate("OrderHere")}
                        </Button>
                      </div>
                    </div>
                  );
                })
              )}

              {!showOutletSkeleton && filteredOutlets.length === 0 && (
                <div className="text-center py-8">
                  <p className="text-primary-foreground/60">
                    {translate("NoOutletsFound")}
                  </p>
                </div>
              )}
            </div>
          </div>
        </SheetContent>
      </Sheet>

      {/* Distance warning dialog */}
      <Dialog open={showDistanceWarning} onOpenChange={setShowDistanceWarning}>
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
          <div className="text-primary-foreground mx-auto text-center font-bold text-xl">
            {translate("DistanceWarning")}
          </div>
          <div className="text-primary-foreground mx-auto text-center font-normal text-base">
            {translate("DistanceWarningDesc")}
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={() => setShowDistanceWarning(false)}
            >
              {translate("Change")}
            </Button>
            <Button
              className="w-full h-12 rounded-full font-bold"
              onClick={() => {
                setShowDistanceWarning(false);
                if (pendingOutlet) {
                  confirmOutletSelection(pendingOutlet);
                }
              }}
            >
              {translate("Proceed")}
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

"use client";

import React, {
  useContext,
  useEffect,
  useState,
  useCallback,
  useRef,
} from "react";
import SubNavBar from "@/app/SubNavBar";
import { SubwayHomeSections } from "./HomeSection";
import { ThemeContext } from "@/app/context/ThemeContext";
import Cookies from "js-cookie";
import { useRouter } from "next/navigation";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { trackPageView, trackEvent } from "@/lib/analytics-init";
import { ArrowRight } from "lucide-react";
import { useAppContext } from "../context/AppContext";
import { toast } from "sonner";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { DateTimePicker } from "@/app/menu/DateTimePicker";
import SelectOutletSheet from "../home/SelectOutletSheet";
import { format } from "date-fns";
import { type MenuItemProps } from "@/models/menuItemModel";
import { Toast } from "@/components/ui/toast";
import { v4 as uuid } from "uuid";
import { WelcomeSheet } from "./WelcomeSheet";
import CartSheet from "../menu/CartSheet";
import LoadingAnimation from "@/components/loadingAnimation";

type RecentOrder = {
  firstItemName: string;
  totalItemQuantity: number;
  id: string;
  storeID: string;
  restaurant: string;
  total: number;
  date: string;
  time: string;
  status: string;
  orderRemark: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  totalWeightGram: number;
  isBulkOrder: boolean;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  deliveryFee: string;
  grandTotal: string;
  pointEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  deliveryDT: string;
  ratedOrders: [];
};

type ReorderItem = {
  itemQty: number;
  totalPrice: number;
  topping?: string;
  toppingPrice: number;
  toppingNames?: string;
  orderType: string;
  storeID: string;
  isBusy: string;
  image: string;
  name: string;
  productCode: string;
  productID: string;
  productType: string;
  tierNo: number;
  price: number;
  categoryID: number;
  category: string;
  sizeID: string;
  sizeCode: string;
  sizeName: string;
  desc?: string;
  type: string;
  groupName: string;
  storeBrand: string;
  isNotBlock: string;
  histOrderQty: number;
  itemRemark: string;
  packaging?: Packaging;
  productWeight: number;
  hasTopping: boolean;
  campaign: Campaign;
};

type Campaign = {
  id: number;
  type: string;
  campaignName: string;
  overridePrice: number;
  buyQty: number;
  freeQty: number;
  multiplierValue: number;
  stampThreshold: string;
  dayControl: string;
  dateFrom: Date;
  dateTo: Date;
  timeFrom: Date;
  timeTo: Date;
  isStackable: string;
  priority: number;
};

type Packaging = {
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
  takeawaySizeId: string;
};

type ReorderListResponse = {
  reorderList: ReorderItem[];
};

type Coordinates = {
  lat: number;
  lng: number;
};

type ItemPackaging = {
  id: string;
  productCode: string;
  sizeID: string;
  menuGroup: string;
  unitPrice: number;
  toppingPrice: number;
  quantity: number;
  itemProductCode: string;
  remarks: string;
  sizeName: string;
  name: string;
  packagingSizeID: string;
  toppingNames?: string;
  topping?: ToppingList;
};

type ToppingList = {
  toppingList: string;
  baseToppingList: ToppingItem[];
  additionalToppingList: ToppingItem[];
  toppingPrice: number;
  toppingName?: string;
};

type ToppingItem = {
  ingredientId: string;
  ingredientType: string;
  ingredientName: string;
  ingredientCode: string;
  productID: string;
  ingredientSizeCode: string;
  ingredientGroup: string;
  unitPrice: number;
  maxToppingCount: string;
  baseTopping: boolean;
  isSelected: boolean;
};

export default function SubwayHomePage() {
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const authCookies = Cookies.get("accountId");
  const router = useRouter();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const sessionId = sessionStorage.getItem("sessionId");
  const [isReording, setIsReording] = useState(false);
  const [isSelectStoreDialogOpen, setIsSelectStoreDialogOpen] = useState(false);
  const utils = api.useUtils();
  const {
    setCart,
    setItemPackaging,
    orderType,
    selectedDateTime,
    setOrderType,
    setOrderTypeMenuPricing,
    setStoreId,
    setSelectedDateTime,
    setSelectedPickupOutlet,
    startPaymentTimer,
    setSelectedVouchers,
  } = useAppContext();
  const [isSelectTimeDialogOpen, setIsSelectTimeDialogOpen] = useState(false);
  const [pendingReorderOrder, setPendingReorderOrder] =
    useState<RecentOrder | null>(null);
  const [isSelectOutletOpen, setIsSelectOutletOpen] = useState(false);
  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [storeName, setStoreName] = useState("");
  const [isWelcomeOpen, setIsWelcomeOpen] = useState(false);
  const isReorderClickLockRef = useRef(false);
  const isReorderingRef = useRef(false);

  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: authCookies ?? "", brandId: storeBrand },
    { enabled: !!authCookies },
  );

  const { data: pointsResponse, isLoading: isLoadingPoints } =
    api.loyalty.getUserPoints.useQuery(
      { accID: authCookies ?? "" },
      {
        enabled: !!authCookies,
        placeholderData: { points: [] },
      },
    );

  const { data: voucherResponse, isLoading: isLoadingVoucher } =
    api.post.getVouchers.useQuery(
      { accountId: authCookies ?? "", lang: "en" },
      {
        enabled: !!authCookies,
        placeholderData: { vouchers: [] },
      },
    );

  const { data: recentOrder } = api.get.getRecentOrder.useQuery(
    {
      accountID: authCookies ?? "",
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    },
    {
      enabled: !!authCookies && !!process.env.NEXT_PUBLIC_BRAND_ID,
    },
  );

  const { data: storeData, refetch: refetchStores } =
    api.get.getStoresNew.useQuery(
      { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
      {
        enabled: false,
      },
    );

  const accountName = accData?.account?.accName ?? "";
  const displayName = accData?.account?.displayName ?? "";
  const accPoints = pointsResponse?.points.totalPoints ?? 0;

  useEffect(() => {
    trackPageView(window.location.pathname, "Home Page");

    trackEvent("home_page_view", {
      user_type: authCookies ? "logged_in" : "guest",
      has_points: authCookies ? accPoints > 0 : false,
      points_balance: authCookies ? accPoints : 0,
      voucher_count: voucherResponse?.vouchers?.length ?? 0,
      user_name: authCookies ? displayName || accountName : "guest",
    });
  }, [authCookies, accPoints, voucherResponse, displayName, accountName]);

  // ============ GA4: POINTS/VOUCHER TRACKING ============
  useEffect(() => {
    if (authCookies && pointsResponse?.points) {
      trackEvent("loyalty_data_loaded", {
        total_points: accPoints,
        vouchers_available: voucherResponse?.vouchers?.length ?? 0,
        account_name: displayName || accountName,
      });
    }
  }, [pointsResponse, voucherResponse, accPoints, displayName, accountName]);

  // ============ GA4: TRACK POINTS CLICK ============
  const handlePointsClick = () => {
    trackEvent("home_points_click", {
      user_type: authCookies ? "logged_in" : "guest",
      current_points: authCookies ? accPoints : 0,
      destination: authCookies ? "rewards" : "signup",
    });
    router.push(authCookies ? "/rewards" : "/signup");
  };

  // ============ GA4: TRACK VOUCHERS CLICK ============
  const handleVouchersClick = () => {
    trackEvent("home_vouchers_click", {
      user_type: authCookies ? "logged_in" : "guest",
      vouchers_available: voucherResponse?.vouchers?.length ?? 0,
      destination: authCookies ? "rewards" : "signup",
    });
    router.push(authCookies ? "/rewards" : "/signup");
  };

  useEffect(() => {
    const locationRequested = sessionStorage.getItem("locationRequested");
    if (!locationRequested && navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const userPos = {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          };
          sessionStorage.setItem("userLocation", JSON.stringify(userPos));
          sessionStorage.setItem("locationRequested", "true");
        },
        () => {
          sessionStorage.setItem("locationRequested", "true");
        },
        { enableHighAccuracy: false, timeout: 5000, maximumAge: 300000 },
      );
    }
  }, []);

  useEffect(() => {
    console.log("accDatas", accData);
    if (authCookies && accData?.account?.isNewMember === true) {
      setIsWelcomeOpen(true);
    }
  }, [authCookies, accData]);

  function RecentOrdersSection({
    order,
  }: {
    order: RecentOrder | undefined | null;
  }) {
    const itemQty = (order?.totalQty ?? 0) - 1;
    return (
      <div className="px-3 mt-4">
        <div className="bg-gray-50 rounded-xl p-4">
          <div className="flex item-center">
            <h1 className="text-xs font-medium text-primary-foreground">
              Recent Order
            </h1>
            <ArrowRight className="h-4 w-4 pt-1" />
          </div>
          <div className="flex gap-4 items-center mt-3">
            <div className="w-14 h-14 bg-tertiary/10 rounded-full flex items-center justify-center flex-shrink-0">
              <img
                src={theme?.data?.pickUpIcon}
                alt="Icon"
                className="object-cover p-4"
              />
            </div>
            <div className="flex-1">
              <p className="text-primary-foreground text-xs font-normal mb-0.5">
                {order?.type === "EATIN" ? "Eat in at" : "To go at"}
              </p>
              <h4 className="text-primary-foreground font-bold text-base mb-0.5">
                {order?.restaurant}
              </h4>
              <p className="text-primary-foreground text-sm">
                {order?.firstItemName}
                {itemQty > 0 && ` + ${itemQty} ${translate("Items")}`}
              </p>
            </div>
            <button
              className="px-5 py-2 rounded-full bg-tertiary text-primary text-sm font-bold whitespace-nowrap ml-3"
              onClick={() => handleReorder(order ?? null)}
              disabled={isReording}
            >
              Reorder
            </button>
          </div>
        </div>
      </div>
    );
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
      Math.sin(dLat / 2) ** 2 +
      Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) ** 2;

    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  };

  const getSelectedDate = useCallback(() => {
    if (!selectedDateTime) return translate("Today");
    const dt = new Date(selectedDateTime);
    const today = new Date();
    const tomorrow = new Date(today);
    tomorrow.setDate(tomorrow.getDate() + 1);

    if (dt.toDateString() === today.toDateString()) return translate("Today");
    if (dt.toDateString() === tomorrow.toDateString())
      return translate("Tomorrow");
    return format(dt, "EEE, do MMM");
  }, [selectedDateTime, translate]);

  const getSelectedTime = useCallback(() => {
    if (!selectedDateTime) return "ASAP";
    const dt = new Date(selectedDateTime);
    const now = new Date();

    if (
      dt.toDateString() === now.toDateString() &&
      dt.getTime() < now.getTime()
    ) {
      return "ASAP";
    }

    const hours = dt.getHours();
    const minutes = dt.getMinutes();
    const ampm = hours >= 12 ? "PM" : "AM";
    const displayHour = hours > 12 ? hours - 12 : hours === 0 ? 12 : hours;
    return `${displayHour}:${String(minutes).padStart(2, "0")} ${ampm}`;
  }, [selectedDateTime]);

  const handleOutletSelect = (order: RecentOrder | null) => {
    setIsSelectOutletOpen(false);

    if (order) {
      setSelectedVouchers([]);
      handleReorderItem(order);
      setPendingReorderOrder(null); // clear after use
    }
  };

  const handleWelcomeClose = () => {
    setIsWelcomeOpen(false);
  };

  const handleReorder = async (order: RecentOrder | null) => {
    if (isReorderClickLockRef.current) return;
    isReorderClickLockRef.current = true;

    setIsReording(true);
    const { data } = await refetchStores();
    const stores = data?.store ?? [];

    const orderTypes = order?.type.toLowerCase().includes("eatin")
      ? "eat-in"
      : "to-go";

    setStoreName(order?.restaurant ?? "");

    const fallbackToOrderStore = () => {
      if (stores.length === 0) {
        setIsReording(false);
        isReorderClickLockRef.current = false; // NEW — bail-out, release the lock
        toast.error("No stores found");
        return;
      }

      const pickupAddressIndex = stores.findIndex(
        (store) => String(store.storeId) === String(order?.storeID),
      );

      if (pickupAddressIndex === -1) {
        setIsReording(false);
        isReorderClickLockRef.current = false;
        setPendingReorderOrder(order);
        setIsStoreAvailable(true);
        return;
      }

      const selectedStore = stores[pickupAddressIndex];
      const currentTime = new Date();

      let serviceHoursMap: Record<string, string> = {};
      try {
        serviceHoursMap = JSON.parse(selectedStore.serviceHours ?? "{}");
      } catch {
        serviceHoursMap = {};
      }

      const normalizedServiceHours: Record<string, string> = {};
      Object.entries(serviceHoursMap).forEach(([key, value]) => {
        normalizedServiceHours[key.replace(/\s+/g, "")] = value;
      });

      const dayNames = [
        "Sunday",
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
      ];
      const todayName = dayNames[currentTime.getDay()];
      const todayHoursStr =
        normalizedServiceHours[todayName] ?? "00:00 - 00:00";
      const [startTimeStr, endTimeStr] = todayHoursStr
        .split("-")
        .map((s) => s.trim());
      const [startHours, startMinutes] = startTimeStr.split(":").map(Number);
      const [endHours, endMinutes] = endTimeStr.split(":").map(Number);

      const storeStartTime = new Date(currentTime);
      storeStartTime.setHours(startHours, startMinutes, 0, 0);
      const storeEndTime = new Date(currentTime);
      storeEndTime.setHours(endHours, endMinutes, 0, 0);

      const formatHHmm = (date: Date) =>
        `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`;
      const storeStartTimeStr = formatHHmm(storeStartTime);
      const storeEndTimeStr = formatHHmm(storeEndTime);
      const isOpenNow =
        currentTime >= storeStartTime && currentTime <= storeEndTime;

      setSelectedPickupOutlet({
        id: selectedStore.storeId,
        name: selectedStore.storeName,
        address: selectedStore.storeAddress,
        hours: `${storeStartTimeStr} - ${storeEndTimeStr}`,
        isOpen: isOpenNow,
        image: selectedStore.storeImage ?? "",
        phone: selectedStore.storeTel,
        distance: null,
        lat: Number(selectedStore.storeLat),
        lng: Number(selectedStore.storeLon),
        storePickUpStart: selectedStore.storeTypePickUpOpsStart ?? "",
        storePickUpEnd: selectedStore.storeTypePickUpOpsEnd ?? "",
        storeDeliveryStart: selectedStore.storeTypeDeliveryOpsStart ?? "",
        storeDeliveryEnd: selectedStore.storeTypeDeliveryOpsEnd ?? "",
        storePickUpInterval: selectedStore.storeTypePickUpInterval_Mins ?? 0,
        storeDeliveryInterval:
          selectedStore.storeTypeDeliveryInterval_Mins ?? 0,
        storeTypeOrderPeriod: selectedStore.storeTypeOrderPeriod_Days ?? 0,
        storeTypeCustInterval_Mins:
          selectedStore.storeTypeCustInterval_Mins ?? 0,
        storePickUpEstimated: selectedStore.storeTypePickUpEstimated_Mins ?? 0,
        storeDeliveryEstimated:
          selectedStore.storeTypeDeliveryEstimated_Mins ?? 0,
        storeDeliveryTimeSlot: selectedStore.storeDeliveryTimeSlot ?? "",
        storePickupTimeSlot: selectedStore.storePickupTimeSlot ?? "",
        storeOperationStart: selectedStore.operationStart ?? "",
        storeOperationEnd: selectedStore.operationEnd ?? "",
        storeDeliveryFirstInterval:
          selectedStore.storeTypeDeliveryFirstInterval_Mins ?? 0,
        storePickUpFirstInterval:
          selectedStore.storeTypePickUpFirstInterval_Mins ?? 0,
        serviceType: selectedStore.serviceType ?? "",
        serviceHours: selectedStore.serviceHours ?? "",
        tax1Applicable: selectedStore.tax1Applicable ?? "",
        tax2Applicable: selectedStore.tax2Applicable ?? "",
        tax1: selectedStore.tax1 ?? 0,
        tax2: selectedStore.tax2 ?? 0,
        isBusy: selectedStore.isBusy ?? "",
        storeActive: selectedStore.storeActive ?? "",
      });
      setStoreId(selectedStore.storeId);
      const now = new Date();
      if (!selectedDateTime) {
        setSelectedDateTime(now);
      }
      setSelectedVouchers([]);
      setOrderType(orderTypes);
      setOrderTypeMenuPricing(orderTypes);
      isReorderClickLockRef.current = false;
      handleReorderItem(order);
    };

    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const userPos: Coordinates = {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
          };

          const storesWithDistance = stores
            .filter((store) => store.storeActive !== "N")
            .map((store) => {
              const distance = calculateDistance(
                userPos.lat,
                userPos.lng,
                Number(store.storeLat),
                Number(store.storeLon),
              );
              return { ...store, distance };
            });

          storesWithDistance.sort((a, b) => a.distance - b.distance);
          const nearestStore = storesWithDistance[0];

          if (!nearestStore) {
            setIsReording(false);
            isReorderClickLockRef.current = false; // NEW — bail-out, release the lock
            return;
          }

          const currentTime = new Date();
          let serviceHoursMap: Record<string, string> = {};
          try {
            serviceHoursMap = JSON.parse(nearestStore.serviceHours ?? "{}");
          } catch {
            serviceHoursMap = {};
          }

          const normalizedServiceHours: Record<string, string> = {};
          Object.entries(serviceHoursMap).forEach(([key, value]) => {
            normalizedServiceHours[key.replace(/\s+/g, "")] = value;
          });

          const dayNames = [
            "Sunday",
            "Monday",
            "Tuesday",
            "Wednesday",
            "Thursday",
            "Friday",
            "Saturday",
          ];
          const todayName = dayNames[currentTime.getDay()];
          const todayHoursStr =
            normalizedServiceHours[todayName] ?? "00:00 - 00:00";
          const [startTimeStr, endTimeStr] = todayHoursStr
            .split("-")
            .map((s) => s.trim());
          const [startHours, startMinutes] = startTimeStr
            .split(":")
            .map(Number);
          const [endHours, endMinutes] = endTimeStr.split(":").map(Number);

          const storeStartTime = new Date(currentTime);
          storeStartTime.setHours(startHours, startMinutes, 0, 0);
          const storeEndTime = new Date(currentTime);
          storeEndTime.setHours(endHours, endMinutes, 0, 0);

          const formatHHmm = (date: Date) =>
            `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`;
          const storeStartTimeStr = formatHHmm(storeStartTime);
          const storeEndTimeStr = formatHHmm(storeEndTime);
          const isOpenNow =
            currentTime >= storeStartTime && currentTime <= storeEndTime;

          setSelectedPickupOutlet({
            id: nearestStore.storeId,
            name: nearestStore.storeName,
            address: nearestStore.storeAddress,
            hours: `${storeStartTimeStr} - ${storeEndTimeStr}`,
            isOpen: isOpenNow,
            image: nearestStore.storeImage ?? "",
            phone: nearestStore.storeTel,
            distance: nearestStore.distance.toFixed(2),
            lat: Number(nearestStore.storeLat),
            lng: Number(nearestStore.storeLon),
            storePickUpStart: nearestStore.storeTypePickUpOpsStart ?? "",
            storePickUpEnd: nearestStore.storeTypePickUpOpsEnd ?? "",
            storeDeliveryStart: nearestStore.storeTypeDeliveryOpsStart ?? "",
            storeDeliveryEnd: nearestStore.storeTypeDeliveryOpsEnd ?? "",
            storePickUpInterval: nearestStore.storeTypePickUpInterval_Mins ?? 0,
            storeDeliveryInterval:
              nearestStore.storeTypeDeliveryInterval_Mins ?? 0,
            storeTypeOrderPeriod: nearestStore.storeTypeOrderPeriod_Days ?? 0,
            storeTypeCustInterval_Mins:
              nearestStore.storeTypeCustInterval_Mins ?? 0,
            storePickUpEstimated:
              nearestStore.storeTypePickUpEstimated_Mins ?? 0,
            storeDeliveryEstimated:
              nearestStore.storeTypeDeliveryEstimated_Mins ?? 0,
            storeDeliveryTimeSlot: nearestStore.storeDeliveryTimeSlot ?? "",
            storePickupTimeSlot: nearestStore.storePickupTimeSlot ?? "",
            storeOperationStart: nearestStore.operationStart ?? "",
            storeOperationEnd: nearestStore.operationEnd ?? "",
            storeDeliveryFirstInterval:
              nearestStore.storeTypeDeliveryFirstInterval_Mins ?? 0,
            storePickUpFirstInterval:
              nearestStore.storeTypePickUpFirstInterval_Mins ?? 0,
            serviceType: nearestStore.serviceType ?? "",
            serviceHours: nearestStore.serviceHours ?? "",
            tax1Applicable: nearestStore.tax1Applicable ?? "",
            tax2Applicable: nearestStore.tax2Applicable ?? "",
            tax1: nearestStore.tax1 ?? 0,
            tax2: nearestStore.tax2 ?? 0,
            isBusy: nearestStore.isBusy ?? "",
            storeActive: nearestStore.storeActive ?? "",
          });
          setStoreId(nearestStore.storeId);
          const now = new Date();
          if (!selectedDateTime) {
            setSelectedDateTime(now);
          }
          setSelectedVouchers([]);
          setOrderType(orderTypes);
          setOrderTypeMenuPricing(orderTypes);
          isReorderClickLockRef.current = false;
          handleReorderItem(order);
        },
        (error) => {
          fallbackToOrderStore();
        },
      );
    } else {
      fallbackToOrderStore();
    }
  };

  const handleReorderItem = async (order: RecentOrder | null) => {
    if (isReorderingRef.current) return;
    isReorderingRef.current = true;
    setIsReording(true);

    try {
      const response = await utils.post.getReorder.fetch({
        sessionID: order?.sessionID ?? "",
        storeId: order?.storeID ?? "",
        orderDateTime: selectedDateTime
          ? new Date(selectedDateTime).toISOString()
          : new Date().toISOString(),
      });
      const reorderData = (response as ReorderListResponse)?.reorderList;
      if (!reorderData) return;

      const reorderItems: MenuItemProps[] = [];
      const packagingList: ItemPackaging[] = [];

      reorderData
        .filter((item) => item.productType !== "PROMO")
        .forEach((item) => {
          const id = uuid();
          const prices = item.campaign
            ? item.campaign.overridePrice + item.toppingPrice
            : (item.packaging?.takeawayPrice ?? 0) +
              (item.price ? item.price : (item.totalPrice ?? 0)) +
              item.toppingPrice;

          const toppingIds =
            item.topping
              ?.split(",")
              .map((entry) => entry.split(":")[0]?.trim()) ?? [];
          const toppingNamesArr =
            item.toppingNames
              ?.split(",")
              .map((n) => n.trim().replace(/^\d+x\s*/i, "")) ?? [];
          const combinedToppingName =
            toppingIds.length === toppingNamesArr.length
              ? toppingIds
                  .map((tid, i) => `${tid}:${toppingNamesArr[i]}`)
                  .join(", ")
              : (item.toppingNames?.replace(/\d+x\s*/gi, "") ?? "");

          const parsedVegetables: string[] = [];
          const parsedVegetableDetails: Record<string, string> = {};
          if (item.toppingNames) {
            item.toppingNames
              .split(", ")
              .filter(Boolean)
              .forEach((entry) => {
                let name: string;
                if (entry.includes(":")) {
                  name = entry.split(":").slice(1).join(":");
                } else {
                  name = entry;
                }
                name = name.replace(/^\d+x\s*/i, "").trim();
                if (name) {
                  parsedVegetables.push(name);
                  parsedVegetableDetails[name] = "STANDARD";
                }
              });
          }

          const roundPrice = (n: number): number => Math.round(n * 100) / 100;
          const price =
            item.price === 0
              ? roundPrice(item.totalPrice ?? 0 - item.toppingPrice)
              : item.price;

          const menuItem: MenuItemProps = {
            id,
            categoryID: item.categoryID,
            image: item.image,
            name: item.name,
            productCode: item.productCode,
            productType: item.productType,
            rating: item.category,
            productID: item.productID,
            price: price,
            category: item.category,
            sizeID: item.sizeID,
            sizeName: item.sizeName,
            quantity: item.itemQty,
            desc: item.desc,
            type: item.type,
            tierNo: item.tierNo,
            groupName: item.groupName,
            remarks: item.itemRemark ?? "",
            histOrderQty: item.histOrderQty,
            fullPrice: prices,
            packaging: item.packaging,
            normalPrice: item.price,
            topping: {
              toppingList: item.topping ?? "",
              toppingPrice: item.toppingPrice ?? 0,
              toppingName: combinedToppingName,
              baseToppingList: [],
              additionalToppingList: [],
            },
            toppingList: item.topping,
            toppingPrice: item.toppingPrice,
            toppingName: combinedToppingName,
            campaign: item.campaign,
            vegetables: parsedVegetables,
            vegetableDetails: parsedVegetableDetails,
          };
          reorderItems.push(menuItem);

          if (item?.campaign && item.campaign.overridePrice !== 0) {
            const discountPrice =
              item.price - (item.campaign?.overridePrice ?? 0);
            const campaignId = item.campaign.id.toString();

            setSelectedVouchers((prevVouchers) => {
              if (!prevVouchers) return [];
              const existingVoucher = prevVouchers?.find(
                (v) => v.itemID === campaignId,
              );

              if (existingVoucher) {
                return prevVouchers.map((v) =>
                  v.itemID === campaignId
                    ? {
                        ...v,
                        applyQuantity:
                          (v.applyQuantity ?? 0) + (item.itemQty ?? 0),
                      }
                    : v,
                );
              }

              const selectedVoucher = {
                promoCode: "",
                menuGroup: "DISCOUNT",
                itemID: campaignId,
                itemName: item?.campaign?.campaignName ?? "",
                itemQty: "",
                itemPrice: "",
                sizeID: "0",
                specialInstruction: "",
                minSpendingAmount: 0,
                voucherCode: "",
                discountMenuItemCodes: [menuItem.productCode ?? []],
                menuId: "",
                voucherTypes: "",
                campaignId: "",
                voucherType: "cash",
                isAllMenuItem: false,
                menuItemCodes: [],
                applyQuantity: item.itemQty ?? 0,
                maxCapped: 0,
                discountAmount: discountPrice ?? 0,
                discountPercentage: 0,
                quantity: 0,
                isLowestPrice: false,
                isCampaign: true,
                valueType: "absolute",
                type: item?.campaign?.type,
                isStackable: item?.campaign?.isStackable,
                priority: item?.campaign?.priority,
              };

              return [...(prevVouchers ?? []), selectedVoucher];
            });
          }

          if (item.packaging) {
            packagingList.push({
              id,
              productCode: item.packaging?.takeawayCode ?? "",
              sizeID: item.sizeID,
              menuGroup: item.packaging?.takeawayType ?? "",
              unitPrice: item.packaging?.takeawayPrice ?? 0,
              toppingPrice: 0,
              quantity: item.itemQty,
              itemProductCode: item.productCode,
              remarks: item.itemRemark ?? "",
              sizeName: item.sizeName ?? "",
              name: item.packaging?.takeawayName ?? "",
              packagingSizeID: item.packaging?.takeawaySizeId ?? "",
              toppingNames: item.toppingNames ?? "",
            });
          }
        });

      setCart(reorderItems);
      setItemPackaging(packagingList);
      toast.success(translate("ReorderSuccessful"));
      router.push("/checkout");
    } finally {
      isReorderingRef.current = false;
      setIsReording(false);
    }
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md min-h-screen bg-primary select-none">
      {isReording && (
        <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-6" />
      )}
      <div className="bg-tertiary">
        <div className="px-7 pt-5 pb-2">
          <p className="text-primary text-xl sm:text-xl">
            {authCookies ? (
              <>
                {translate("Hello")}{" "}
                <span
                  className="font-bold text-xl text-tertiary-foreground"
                  title={accountName}
                >
                  {accountName.length > 25
                    ? accountName.slice(0, 25)
                    : accountName}
                </span>
              </>
            ) : (
              <span>
                <span className="text-primary text-xl sm:text-xl">
                  Welcome to{" "}
                </span>
                <span className="font-bold text-xl text-tertiary-foreground">
                  Subway
                </span>
              </span>
            )}
          </p>
          <div className="flex items-center gap-3 sm:gap-4 mt-3 text-sm">
            <div
              className="flex items-center gap-2 cursor-pointer"
              onClick={handlePointsClick}
            >
              <img
                src={theme?.data?.pointIcon}
                alt="Points"
                className="w-5 h-5 sm:w-6 sm:h-6"
              />
              <span className="font-bold text-primary">
                {authCookies
                  ? `${accPoints.toLocaleString()} ${translate("Pts")}`
                  : `0 ${translate("Pts")}`}
              </span>
            </div>

            <div className="w-px h-5 bg-primary/70" />

            <div
              className="flex items-center gap-2 cursor-pointer"
              onClick={handleVouchersClick}
            >
              <img
                src={theme?.data?.voucherIcon}
                alt="Vouchers"
                className="w-5 h-5 sm:w-6 sm:h-6"
              />
              <span className="font-bold text-primary">
                {voucherResponse?.vouchers?.length ?? 0} {translate("Vouchers")}
              </span>
            </div>
          </div>
        </div>

        <SubwayHomeSections sections={["Promotions", "OrderTypeBtns"]} />
      </div>

      <div>
        {recentOrder?.recentOrder && (
          <RecentOrdersSection order={recentOrder.recentOrder} />
        )}
      </div>

      <div className="bg-primary">
        <SubwayHomeSections sections={["MakeFirstOrder", "RecommendedDeal"]} />
      </div>

      <div className="pb-20" />

      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Home" />
      </div>

      <SelectOutletSheet
        isOpen={isSelectOutletOpen}
        onClose={() => setIsSelectOutletOpen(false)}
        onSelectOutlet={() => handleOutletSelect(pendingReorderOrder)}
        propOrderType={orderType ?? ""}
      />

      <DateTimePicker
        isOpen={isDateTimePickerOpen}
        onClose={() => setIsDateTimePickerOpen(false)}
        selectedDate={getSelectedDate()}
        selectedTime={getSelectedTime()}
        onConfirm={
          pendingReorderOrder
            ? () => {
                setSelectedVouchers([]);
                handleReorderItem(pendingReorderOrder);
                setPendingReorderOrder(null); // clear after use
              }
            : undefined
        }
      />

      <WelcomeSheet isOpen={isWelcomeOpen} onClose={handleWelcomeClose} />

      <Dialog
        open={isSelectTimeDialogOpen}
        onOpenChange={setIsSelectTimeDialogOpen}
      >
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
          <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
            The store is currently not operating, please select another time
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-primary"
              onClick={() => {
                setIsSelectTimeDialogOpen(false); // close this dialog first
                setIsDateTimePickerOpen(true); // then open the picker
              }}
            >
              Okay
            </Button>
            {/* <Button
              className="w-full h-12 rounded-full text-secondary bg-primary border border-secondary"
              onClick={() => {
                if (selectedAddressForDialog) {
                  handleSelectAddress(selectedAddressForDialog);
                }
              }}
            >
              Yes
            </Button> */}
          </div>
        </DialogContent>
      </Dialog>

      <Dialog
        open={isSelectStoreDialogOpen}
        onOpenChange={setIsSelectStoreDialogOpen}
      >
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
          <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
            The store is currently unavailable, please select another store
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-tertiary border border-secondary"
              onClick={() => {
                setIsSelectStoreDialogOpen(false); // close this dialog first
                setIsSelectOutletOpen(true); // then open the picker
              }}
            >
              Okay
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={isStoreAvailable} onOpenChange={setIsStoreAvailable}>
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
            <div>Pickup Store:</div>
            <div>{storeName}</div>
          </div>
          <div className="text-primary-foreground mx-auto text-center font-normal text-base">
            This store is currently unavailable. Please select another store.
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={() => {
                setIsStoreAvailable(false);
                setIsSelectOutletOpen(true);
              }}
            >
              Okay
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}

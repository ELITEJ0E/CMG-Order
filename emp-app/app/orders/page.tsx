"use client";

import { useState, useEffect, useContext, useRef, useCallback } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { motion, AnimatePresence } from "framer-motion";
import SubNavBar from "@/app/SubNavBar";
import WaitingPaymentSheet from "./WaitingPaymentSheet";
import PaymentSheet from "@/app/cart/PaymentSheet";
import { ThemeContext } from "@/app/context/ThemeContext";
import Cookies from "js-cookie";
import { api } from "@/trpc/react";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { v4 as uuid } from "uuid";
import { Toast } from "@/components/ui/toast";
import { useAppContext } from "@/app/context/AppContext";
import ViewOrderSheet from "./ViewOrderSheet";
import { useCart } from "@/app/context/CartContext";
import { toast } from "sonner";
import { type ComboMealData, type MenuItemProps } from "@/models/menuItemModel";
import { format } from "date-fns";
import LoadingAnimation from "@/components/loadingAnimation";
import CartSheet from "../menu/CartSheet";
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
import { EatInOrToGo } from "@/app/home/EatInOrToGo";

type OrderDetails = {
  id: string;
  storeID: string;
  restaurant: string;
  point: number;
  total: number;
  date: string;
  time: string;
  status: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  grandTotal: string;
  pointsEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  isBulkOrder: boolean;
};

type Order = {
  id: string;
  storeID: string;
  restaurant: string;
  point: number;
  total: number;
  date: string;
  time: string;
  status: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  firstItemName: string;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  grandTotal: string;
  pointsEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  isBulkOrder: boolean;
  deliveryDT: string;
  ratedOrders: RateOrder[];
  ratingEligibility: RatingEligibility;
  eInvoiceUrl: string | null;
};

type RatingEligibility = {
  canRate: boolean;
  hasRated: boolean;
  ratedAt: string | null;
  daysRemainingToRate: number | null;
  message: string;
};

type RateOrder = {
  orderRateId: number;
  question: string;
  rateMode: string;
  rateStar: number;
  rateComment: string;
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

function OrderRatingButton({
  order,
  onRate,
  className,
}: {
  order: Order;
  onRate: (order: Order) => void;
  className: string;
}) {
  const { translate } = useTranslation();

  const canRate = order.ratingEligibility?.canRate === true;
  const hasRated = order.ratingEligibility?.hasRated === true;

  // can't rate and hasn't rated → no button
  if (!canRate && !hasRated) return null;

  return (
    <button type="button" onClick={() => onRate(order)} className={className}>
      {hasRated ? translate("ViewRate") : translate("Rate")}
    </button>
  );
}

function OrderCardActions({
  order,
  onRate,
  onReorder,
  onView,
  onEInvoice,
  isReorderLoading,
}: {
  order: Order;
  onRate: (order: Order) => void;
  onReorder: (order: Order) => void;
  onView: (order: Order) => void;
  onEInvoice: (order: Order) => void;
  isReorderLoading: boolean;
}) {
  const { translate } = useTranslation();

  const ButtonsSkeleton = () => (
    <div className="flex gap-2 sm:gap-3 w-full animate-pulse">
      <div className="h-11 sm:h-12 bg-gray-100 rounded-full flex-1"></div>
      <div className="h-11 sm:h-12 bg-gray-100 rounded-full flex-1"></div>
    </div>
  );

  return (
    <>
      <button
        onClick={() => onView(order)}
        className="flex-1 min-w-0 h-11 sm:h-12 bg-gray-100 text-primary-foreground font-bold text-xs sm:text-sm rounded-full whitespace-nowrap overflow-hidden text-ellipsis px-2 active:scale-95 transition-transform"
      >
        {translate("View")}
      </button>
      {order.status === "Completed" &&
        order.ratingEligibility?.canRate === true && (
          <>
            <button
              onClick={() => onRate(order)}
              className="flex-1 min-w-0 h-11 sm:h-12 bg-gray-100 text-primary-foreground font-bold text-xs sm:text-sm rounded-full whitespace-nowrap overflow-hidden text-ellipsis px-2 active:scale-95 transition-transform"
            >
              {order.ratingEligibility?.hasRated
                ? translate("ViewRate")
                : translate("Rate")}
            </button>
            {order.eInvoiceUrl && (
              <button
                onClick={() => onEInvoice(order)}
                className="flex-1 min-w-0 h-11 sm:h-12 bg-gray-100 text-primary-foreground font-bold text-xs sm:text-sm rounded-full whitespace-nowrap overflow-hidden text-ellipsis px-2 active:scale-95 transition-transform"
              >
                {translate("EInvoice")}
              </button>
            )}
          </>
        )}

      <button
        onClick={() => onReorder(order)}
        className="flex-1 min-w-0 h-11 sm:h-12 text-primary-foreground font-bold text-xs sm:text-sm rounded-full whitespace-nowrap overflow-hidden text-ellipsis px-2 active:scale-95 transition-transform"
        style={{ background: "#FFC107" }}
        disabled={isReorderLoading}
      >
        {translate("Reorder")}
      </button>
    </>
  );
}

export default function OrdersPage() {
  const router = useRouter();
  const theme = useContext(ThemeContext);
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
    selectedPickupOutlet,
    startPaymentTimer,
    getPaymentTimeLeft,
    setSelectedVouchers,
  } = useAppContext();
  const { addItem, clearCart } = useCart();
  const accountId = Cookies.get("accountId");
  const [activeTab, setActiveTab] = useState<"active" | "past">("active");
  const [orderStatus, setOrderStatus] = useState<"ACTIVE" | "HISTORY">(
    "ACTIVE",
  );
  const [selectedOrder, setSelectedOrder] = useState<OrderDetails | null>(null);
  const [isWaitingPaymentOpen, setIsWaitingPaymentOpen] = useState(false);
  const [isPaymentSheetOpen, setIsPaymentSheetOpen] = useState(false);
  const [sessionID, setSessionID] = useState("");
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(true);
  const [ordersByStatus, setOrdersByStatus] = useState<
    Record<"ACTIVE" | "HISTORY", Order[]>
  >({ ACTIVE: [], HISTORY: [] });
  const [isInitialLoad, setIsInitialLoad] = useState(true);
  const [shouldLoadMore, setShouldLoadMore] = useState(false);

  const [isViewOrderOpen, setIsViewOrderOpen] = useState(false);
  const [viewOrderSessionID, setViewOrderSessionID] = useState("");
  const [viewOrderId, setViewOrderId] = useState("");

  const loadingRef = useRef<HTMLDivElement>(null);
  const observerRef = useRef<IntersectionObserver | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const { translate } = useTranslation();
  const utils = api.useUtils();
  const [isReording, setIsReording] = useState(false);
  const [isSelectStoreDialogOpen, setIsSelectStoreDialogOpen] = useState(false);
  const [isSelectTimeDialogOpen, setIsSelectTimeDialogOpen] = useState(false);
  const [isSelectOutletOpen, setIsSelectOutletOpen] = useState(false);
  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [pendingReorderOrder, setPendingReorderOrder] = useState<Order | null>(
    null,
  );
  const [isEatInOrToGoOpen, setIsEatInOrToGoOpen] = useState(false);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [storeName, setStoreName] = useState("");
  const [isPaymentExpiredDialogOpen, setIsPaymentExpiredDialogOpen] =
    useState(false);

  const sessionId = sessionStorage.getItem("sessionId");
  const isReorderingRef = useRef(false);
  const isReorderClickLockRef = useRef(false);

  const {
    data: paymentStatus,
    isLoading,
    isFetched,
  } = api.get.getPaymentStatus.useQuery(
    { sessionId: sessionId ?? "" },
    { enabled: !!sessionId },
  );

  const {
    data: orderList,
    isLoading: isOrderListLoading,
    isFetching,
    refetch: refetchOrders,
  } = api.post.getOrderList.useQuery(
    {
      accountID: accountId ?? "",
      orderType: "",
      orderStatus: orderStatus,
      page: page,
      pageSize: 10,
    },
    {
      enabled: !!accountId,
      staleTime: 0,
    },
  );

  const { data: storeData, refetch: refetchStores } =
    api.get.getStoresNew.useQuery(
      { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
      {
        enabled: false,
      },
    );

  useEffect(() => {
    if (isFetching || !orderList?.orderList) return;
    const processedOrders = orderList.orderList as Order[];
    setOrdersByStatus((prev) => {
      if (page === 1) {
        return { ...prev, [orderStatus]: processedOrders };
      }

      const existingSessionIds = new Set(
        prev[orderStatus].map((order) => order.sessionID),
      );
      const newOrders = processedOrders.filter(
        (order) => !existingSessionIds.has(order.sessionID),
      );
      return {
        ...prev,
        [orderStatus]: [...prev[orderStatus], ...newOrders],
      };
    });
    setIsInitialLoad(false);
    if (orderList.orderList.length < 10) setHasMore(false);
    else setHasMore(true);
    setShouldLoadMore(false);
  }, [orderList, orderStatus, page, isFetching]);

  useEffect(() => {
    if (shouldLoadMore && !isFetching && hasMore) {
      setPage((prev) => prev + 1);
      setShouldLoadMore(false);
    }
  }, [shouldLoadMore, isFetching, hasMore]);

  useEffect(() => {
    if (!hasMore || isFetching || isInitialLoad) return;
    if (observerRef.current) {
      observerRef.current.disconnect();
      observerRef.current = null;
    }
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries[0].isIntersecting && !isFetching && hasMore)
          setShouldLoadMore(true);
      },
      { root: null, rootMargin: "100px", threshold: 0.1 },
    );
    observerRef.current = observer;
    const timeoutId = setTimeout(() => {
      if (loadingRef.current) observer.observe(loadingRef.current);
    }, 100);
    return () => {
      clearTimeout(timeoutId);
      if (observerRef.current) {
        observerRef.current.disconnect();
        observerRef.current = null;
      }
    };
  }, [hasMore, isFetching, isInitialLoad]);

  useEffect(() => {
    // Don't act until the query has actually resolved
    if (!sessionId || isLoading || !isFetched) return;

    const status = paymentStatus?.paymentStatus?.status;

    console.log("homepage effect:", { status, sessionId, paymentStatus });

    if (status === "pending" || status === "failed") {
      console.log("paymentStatusss", paymentStatus);
      startPaymentTimer(sessionId);
      sessionStorage.removeItem("sessionId");
    } else {
      sessionStorage.removeItem("sessionId");
    }
  }, [paymentStatus, isLoading, isFetched, sessionId, startPaymentTimer]);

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

  const handleTabChange = (tab: "active" | "past") => {
    const nextStatus = tab === "active" ? "ACTIVE" : "HISTORY";
    setActiveTab(tab);
    setOrderStatus(nextStatus);
    setPage(1);
    setHasMore(true);
    setShouldLoadMore(false);
    setIsInitialLoad(true);
    setOrdersByStatus((prev) => ({ ...prev, [nextStatus]: [] }));
    containerRef.current?.scrollTo({
      left: tab === "past" ? containerRef.current.clientWidth : 0,
      behavior: "auto",
    });
  };

  const handleOrdersScroll = () => {
    const container = containerRef.current;
    if (!container) return;

    const isPast = container.scrollLeft >= container.clientWidth / 2;
    const nextTab = isPast ? "past" : "active";
    if (nextTab === activeTab) return;
    handleTabChange(nextTab);
  };

  const getOrderIdParts = (orderId: string) => {
    const idx = orderId.indexOf("-");
    if (idx === -1) return null;
    return {
      prefix: orderId.slice(0, idx + 1),
      number: orderId.slice(idx + 1),
    };
  };

  const formatOrderTypeLabel = (orderType?: string) => {
    if (!orderType) return "";
    const prefix = orderType.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In";
    if (prefix === "PICKUP") return "To Go";
    return orderType
      .replace(/[-_]/g, " ")
      .replace(/\b\w/g, (character) => character.toUpperCase());
  };

  const getStatusColor = (status: string) => {
    switch (status?.toLowerCase()) {
      case "completed":
        return "bg-green-100 text-green-700";
      case "to pay":
      case "topay":
        return "bg-amber-100 text-amber-700";
      case "inprogress":
      case "in progress":
        return "bg-blue-100 text-blue-700";
      case "cancelled":
        return "bg-red-100 text-red-700";
      case "pending":
        return "bg-yellow-100 text-yellow-700";
      case "preparing":
        return "bg-purple-100 text-purple-700";
      case "ready":
        return "bg-teal-100 text-teal-700";
      default:
        return "bg-gray-100 text-gray-600";
    }
  };

  function formatTo12Hour(dateTimeStr: string): string {
    const [datePart, timePart] = dateTimeStr.split(" ");
    const [hourStr, minuteStr] = timePart.split(":");
    const hour = Number(hourStr);
    const minute = minuteStr;

    const period = hour >= 12 ? "pm" : "am";
    let hour12 = hour % 12;
    if (hour12 === 0) hour12 = 12;

    const formattedHour = String(hour12).padStart(2, "0");

    return `${datePart} ${formattedHour}:${minute}${period}`;
  }

  function formatTimeString(timeStr: string): string {
    const [hoursStr, minutesStr] = timeStr.split(":");
    let hours = Number(hoursStr);
    const minutes = minutesStr.padStart(2, "0");

    const period = hours >= 12 ? "pm" : "am";
    hours = hours % 12;
    if (hours === 0) hours = 12;

    return `${hours}:${minutes}${period}`;
  }

  const handleReorder = async (order: Order) => {
    if (isReorderClickLockRef.current) return;
    isReorderClickLockRef.current = true;
    setIsReording(true);
    const { data } = await refetchStores();
    const orderDetails = await utils.post.getOrderSummary.fetch({
      sessionID: order.sessionID,
    });
    const stores = data?.store ?? [];
    setStoreName(orderDetails.restaurant);

    const orderTypes = orderDetails.orderType.toLowerCase().includes("eatin")
      ? "eat-in"
      : "to-go";

    // Fallback: use the store the order was originally placed at
    const fallbackToOrderStore = () => {
      if (stores.length === 0) {
        setIsReording(false);
        isReorderClickLockRef.current = false;
        toast.error("No stores found");
        return;
      }

      const pickupAddressIndex = stores.findIndex(
        (store) =>
          String(store.storeId) === String(orderDetails.storeInfo.storeID),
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
        `${date.getHours() % 12 || 12}:${String(date.getMinutes()).padStart(2, "0")} ${date.getHours() >= 12 ? "PM" : "AM"}`;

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
            isReorderClickLockRef.current = false;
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
            `${date.getHours() % 12 || 12}:${String(date.getMinutes()).padStart(2, "0")} ${date.getHours() >= 12 ? "PM" : "AM"}`;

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
          // Geolocation failed (permission denied, timeout, unavailable) —
          // fall back to the store the order was originally placed at
          fallbackToOrderStore();
        },
      );
    } else {
      // Browser doesn't support geolocation at all
      fallbackToOrderStore();
    }
  };

  const handleReorderItem = async (order: Order) => {
    if (isReorderingRef.current) return;
    isReorderingRef.current = true;
    setIsReording(true);

    try {
      const response = await utils.post.getReorder.fetch({
        sessionID: order.sessionID,
        storeId: order.storeID ?? "",
        orderDateTime: selectedDateTime
          ? new Date(selectedDateTime).toISOString()
          : new Date().toISOString(),
      });
      const reorderData = (response as ReorderListResponse)?.reorderList;
      if (!reorderData) return;

      const reorderItems: MenuItemProps[] = [];
      const packagingList: ItemPackaging[] = [];
      const comboFetchParams: Array<{
        id: string;
        productId: string;
        categoryID: number;
        storeId: string;
      }> = [];

      reorderData
        .filter((item) => item.productType !== "PROMO")
        .forEach((item) => {
          // ...unchanged item-building logic, exactly as before...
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
            topping: {
              toppingList: item.topping ?? "",
              toppingPrice: item.toppingPrice ?? 0,
              toppingName: combinedToppingName,
              baseToppingList: [],
              additionalToppingList: [],
            },
            normalPrice: item.price,
            toppingList: item.topping,
            toppingPrice: item.toppingPrice,
            toppingName: combinedToppingName,
            campaign: item.campaign,
            vegetables: parsedVegetables,
            vegetableDetails: parsedVegetableDetails,
          };
          reorderItems.push(menuItem);

          comboFetchParams.push({
            id,
            productId: item.productID || item.productCode,
            categoryID: item.categoryID ?? 0,
            storeId: item.storeID || order.storeID || "",
          });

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

      const comboResults = await Promise.all(
        comboFetchParams.map(async (p) => {
          try {
            const comboResponse =
              (await utils.get.getGroupProductsComboMeal.fetch({
                productId: p.productId,
                storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
                productGroupId: p.categoryID,
                storeId: p.storeId,
              })) as unknown as ComboMealData[] | null;
            if (comboResponse && comboResponse.length > 0) {
              return { id: p.id, comboMealsData: comboResponse };
            }
          } catch {
            // product has no combo meals - leave the item ala-carte
          }
          return null;
        }),
      );
      const comboMealsMap = new Map<string, ComboMealData[]>();
      comboResults.forEach((r) => {
        if (r) comboMealsMap.set(r.id, r.comboMealsData);
      });
      const reorderItemsWithMeals = reorderItems.map((mi) =>
        comboMealsMap.has(mi.id)
          ? { ...mi, comboMealsData: comboMealsMap.get(mi.id) }
          : mi,
      );

      setCart(reorderItemsWithMeals);
      setItemPackaging(packagingList);
      toast.success(translate("ReorderSuccessful"));
      router.push("/checkout");
    } finally {
      // NEW: guarantees both the ref and the state reset regardless of
      // which path this function exits through — success, the !reorderData
      // early return, or an unhandled error from any of the awaited fetches.
      isReorderingRef.current = false;
      setIsReording(false);
    }
  };

  const handleOutletSelect = (order: Order | null) => {
    setIsSelectOutletOpen(false);

    if (order) {
      setSelectedVouchers([]);
      handleReorderItem(order);
      setPendingReorderOrder(null); // clear after use
    } else {
      router.push(`/menu/${orderType}`);
    }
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

  const isPaymentExpired = (order: Order): boolean => {
    if (order.status?.toLowerCase() === "cancelled") return true;
    return getPaymentTimeLeft(order.sessionID) === 0;
  };

  const handlePayNow = (order: Order) => {
    if (isPaymentExpired(order)) {
      setIsPaymentExpiredDialogOpen(true);
      return;
    }
    setSelectedOrder(order);
    startPaymentTimer(order.sessionID);
    setIsWaitingPaymentOpen(true);
  };
  const handleViewOrder = (order: Order) => {
    if (
      isPaymentExpired(order) &&
      order.status?.toLowerCase() !== "cancelled"
    ) {
      setIsPaymentExpiredDialogOpen(true);
      return;
    }
    setViewOrderSessionID(order.sessionID);
    setViewOrderId(order.id);
    setIsViewOrderOpen(true);
  };
  const handleRateOrder = (order: Order) => {
    sessionStorage.removeItem("rateOrder");
    sessionStorage.setItem("rateOrder", JSON.stringify(order));
    router.push(`/orders/rate`);
  };

  const handleEInvoice = (order: Order) => {
    if (order.eInvoiceUrl) {
      window.open(order.eInvoiceUrl, "_blank", "noopener,noreferrer");
    }
  };

  const SkeletonCard = () => (
    <div className="animate-pulse bg-primary rounded-2xl border border-gray-200 p-4">
      <div className="flex justify-between items-start mb-3">
        <div>
          <div className="h-6 bg-gray-200 rounded w-28 mb-2"></div>
          <div className="h-4 bg-gray-100 rounded w-36"></div>
        </div>
        <div className="h-7 bg-gray-100 rounded-full w-24"></div>
      </div>
      <div className="border-t border-gray-100 my-3"></div>
      <div className="flex gap-4 mb-4">
        <div className="w-14 h-14 bg-gray-100 rounded-full flex-shrink-0"></div>
        <div className="flex-1 py-1">
          <div className="h-3 bg-gray-100 rounded w-16 mb-2"></div>
          <div className="h-5 bg-gray-200 rounded w-40 mb-2"></div>
          <div className="h-4 bg-gray-100 rounded w-48"></div>
        </div>
      </div>
      <div className="flex gap-3">
        <div className="h-12 bg-gray-100 rounded-full flex-1"></div>
        <div className="h-12 bg-gray-100 rounded-full flex-1"></div>
      </div>
    </div>
  );

  const isLoading_ = isInitialLoad && isOrderListLoading;
  const allOrders = ordersByStatus[orderStatus];
  const isEmpty = allOrders.length === 0 && !isLoading_ && !isOrderListLoading;
  const shouldShowSkeletons = isLoading_ || (isFetching && page === 1);

  if (!accountId) {
    return (
      <div className="flex flex-col mx-auto w-full max-w-md h-dvh min-h-0 bg-primary overflow-hidden select-none">
        <header className="bg-tertiary px-4 py-4 flex items-center text-primary flex-shrink-0">
          <h1 className="text-lg font-bold flex-1 text-center">
            {translate("MyOrders")}
          </h1>
        </header>
        <div className="flex-1 flex items-center justify-center">
          <div className="text-center py-12">
            <div className="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
              <img
                src={theme?.data?.pickUpIcon}
                alt="Icon"
                className="object-cover p-4"
              />
            </div>
            <h3 className="text-lg font-bold text-primary-foreground mb-2">
              Please Login
            </h3>
            <p className="text-primary-foreground/50">
              Login to view your orders
            </p>
            <button
              onClick={() => router.push("/signup")}
              className="mt-4 px-6 py-2 rounded-full text-sm font-bold bg-tertiary text-primary"
            >
              {translate("Login")}
            </button>
          </div>
        </div>
        <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
          <SubNavBar activePage="Order" />
        </div>
      </div>
    );
  }

  const handleOrderType = () => {
    if (!orderType) {
      setIsEatInOrToGoOpen(true);
    } else if (orderType && !selectedPickupOutlet) {
      setIsSelectOutletOpen(true);
    } else {
      router.push(`/menu/${orderType}`);
    }
  };

  const handleEatInOrToGoClose = () => {
    setIsEatInOrToGoOpen(false);
  };

  const handleEatInOrToGoSelect = (orderType: "eat-in" | "to-go") => {
    setOrderType(orderType);
    setIsEatInOrToGoOpen(false);
    setTimeout(() => {
      setIsSelectOutletOpen(true);
    }, 300);
  };

  const renderOrderActions = (order: Order) => {
    const status = order.status?.toLowerCase();

    if (status === "topay" || status === "to pay") {
      return (
        <button
          onClick={() => handlePayNow(order)}
          className="flex-1 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
          style={{ background: "#FFC107" }}
        >
          {translate("PayNow")}
        </button>
      );
    }

    if (status === "inprogress" || status === "in progress") {
      return (
        <button
          onClick={() => handleViewOrder(order)}
          className="flex-1 bg-gray-100 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
        >
          {translate("View")}
        </button>
      );
    }

    if (status === "cancelled") {
      return (
        <>
          <button
            onClick={() => handleViewOrder(order)}
            className="flex-1 bg-gray-100 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
          >
            {translate("View")}
          </button>
          <button
            onClick={() => handleReorder(order)}
            className="flex-1 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
            style={{ background: "#FFC107" }}
            disabled={isReording}
          >
            {translate("Reorder")}
          </button>
        </>
      );
    }

    // default: completed / delivered / etc.
    return (
      <>
        <OrderRatingButton
          order={order}
          onRate={handleRateOrder}
          className="flex-1 bg-gray-100 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
        />
        {order.status === "Completed" && order.eInvoiceUrl && (
          <button
            onClick={() => handleEInvoice(order)}
            className="flex-1 bg-gray-100 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
          >
            {translate("EInvoice") ?? "E-Invoice"}
          </button>
        )}

        <button
          onClick={() => handleReorder(order)}
          className="flex-1 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
          style={{ background: "#FFC107" }}
          disabled={isReording}
        >
          {translate("Reorder")}
        </button>
      </>
    );
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-dvh min-h-0 bg-primary overflow-hidden select-none">
      {isReording && (
        <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-6" />
      )}
      <header className="bg-tertiary px-4 py-4 flex items-center text-primary flex-shrink-0">
        <h1 className="text-lg font-bold flex-1 text-center">
          {translate("MyOrders")}
        </h1>
      </header>

      <div className="z-10 bg-primary pt-4 pb-2 flex-shrink-0">
        <div className="px-4 flex justify-center">
          <div className="bg-gray-50 rounded-full p-1 flex items-center relative">
            <motion.div
              className="absolute bg-tertiary rounded-full"
              layoutId="activeTab"
              transition={{ type: "spring", stiffness: 500, damping: 30 }}
              style={{
                width: "50%",
                height: "calc(100% - 8px)",
                top: "4px",
                left: activeTab === "active" ? "4px" : "50%",
              }}
            />
            <button
              onClick={() => handleTabChange("active")}
              className={`relative z-10 px-6 py-2 rounded-full text-sm font-bold transition-colors ${activeTab === "active" ? "text-primary" : "text-primary-foreground/50"}`}
            >
              {translate("ActiveOrders")}
            </button>
            <button
              onClick={() => handleTabChange("past")}
              className={`relative z-10 px-6 py-2 rounded-full text-sm font-bold transition-colors ${activeTab === "past" ? "text-primary" : "text-primary-foreground/50"}`}
            >
              {translate("PastOrders")}
            </button>
          </div>
        </div>
      </div>

      <div className="flex-1 overflow-hidden">
        <div
          className="flex overflow-x-auto snap-x snap-mandatory scrollbar-hide h-full"
          ref={containerRef}
          onScroll={handleOrdersScroll}
        >
          {/* Active Orders */}
          <div className="w-full flex-shrink-0 snap-start overflow-y-auto scrollbar-hide px-4 pb-[calc(6rem+env(safe-area-inset-bottom))]">
            {shouldShowSkeletons ? (
              <div className="space-y-4">
                <SkeletonCard />
                <SkeletonCard />
                <SkeletonCard />
              </div>
            ) : isEmpty ? (
              <div className="text-center py-12">
                <div className="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
                  <img
                    src={theme?.data?.pickUpIcon}
                    alt="Icon"
                    className="object-cover p-4"
                  />
                </div>
                <h3 className="text-lg font-bold text-primary-foreground mb-2">
                  {translate("NoActiveOrders")}
                </h3>
                <p className="text-primary-foreground/50">
                  {translate("NoActiveOrdersDesc")}
                </p>
                {orderStatus === "ACTIVE" && (
                  <Button
                    variant="secondaryBtn"
                    className="mt-6 px-8"
                    onClick={() => handleOrderType()}
                  >
                    {translate("BrowseMenu")}
                  </Button>
                )}
              </div>
            ) : (
              <div className="space-y-4">
                {allOrders.map((order, index) => (
                  <motion.div
                    key={order.sessionID}
                    initial={{ opacity: 0, y: 20 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.3, delay: index * 0.05 }}
                    className="bg-primary rounded-2xl border border-gray-200 p-4"
                  >
                    <div className="flex justify-between items-start mb-3">
                      <div>
                        <Link
                          href={`/cart/confirmation/${encodeURIComponent(order.sessionID)}`}
                          className="font-bold text-lg underline underline-offset-2"
                        >
                          {getOrderIdParts(order.id) ? (
                            <>
                              <span className="text-tertiary">
                                {getOrderIdParts(order.id)?.prefix}
                              </span>
                              <span className="text-tertiary-foreground">
                                {getOrderIdParts(order.id)?.number}
                              </span>
                            </>
                          ) : (
                            <span className="text-tertiary-foreground">
                              {order.id}
                            </span>
                          )}
                        </Link>
                        <p className="text-primary-foreground/50 text-sm">
                          Ordered on {order.date} •{" "}
                          {formatTimeString(order.time)}
                        </p>
                      </div>
                      <span
                        className={`px-3 py-1.5 rounded-full text-xs font-bold ${getStatusColor(order.status)}`}
                      >
                        {order.status}
                      </span>
                    </div>
                    <div className="border-t border-primary-foreground/10 my-3" />
                    <div className="flex gap-4 mb-4">
                      <div className="w-14 h-14 bg-tertiary/10 rounded-full flex items-center justify-center flex-shrink-0">
                        <img
                          src={theme?.data?.pickUpIcon}
                          alt="Icon"
                          className="object-cover p-4"
                        />
                      </div>
                      <div className="flex-1">
                        {order.status?.toLowerCase() === "in progress" && (
                          <p className="text-primary-foreground/50 text-xs mb-0.5">
                            {translate("PickupAt")}{" "}
                            {order.deliveryDT && order.deliveryDT !== "-"
                              ? formatTo12Hour(order.deliveryDT)
                              : ""}
                          </p>
                        )}
                        {order.status?.toLowerCase() === "to pay" && (
                          <p className="text-primary-foreground/50 text-xs mb-0.5">
                            {"Estimate Pickup at"}{" "}
                            {order.deliveryDT && order.deliveryDT !== "-"
                              ? formatTo12Hour(order.deliveryDT)
                              : ""}
                          </p>
                        )}
                        <div className="flex items-start justify-between gap-2 min-w-0">
                          <h4 className="min-w-0 flex-1 break-words text-primary-foreground font-bold text-base mb-0.5">
                            {order.restaurant}
                          </h4>
                          <span className="flex-shrink-0 bg-secondary-foreground text-primary rounded-full px-2 py-1 text-xs font-semibold">
                            {formatOrderTypeLabel(order.type)}
                          </span>
                        </div>
                        <p className="text-primary-foreground/60 text-sm">
                          {order.firstItemName}
                          {order.totalQty - 1 > 0 &&
                            ` + ${order.totalQty - 1} ${translate("Items")}`}
                        </p>
                      </div>
                    </div>
                    <div className="flex gap-3">
                      {order.status?.toLowerCase() === "topay" ||
                      order.status?.toLowerCase() === "to pay" ? (
                        <button
                          onClick={() => handlePayNow(order)}
                          className="flex-1 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
                          style={{ background: "#FFC107" }}
                        >
                          {translate("PayNow")}
                        </button>
                      ) : order.status?.toLowerCase() === "inprogress" ||
                        order.status?.toLowerCase() === "in progress" ? (
                        <button
                          onClick={() => handleViewOrder(order)}
                          className="flex-1 bg-gray-100 text-primary-foreground font-bold py-3 rounded-full active:scale-95 transition-transform"
                        >
                          {translate("View")}
                        </button>
                      ) : (
                        <OrderCardActions
                          order={order}
                          onRate={handleRateOrder}
                          onReorder={handleReorder}
                          onView={handleViewOrder}
                          onEInvoice={handleEInvoice}
                          isReorderLoading={isReording}
                        />
                      )}
                    </div>
                  </motion.div>
                ))}
                <div
                  ref={loadingRef}
                  className="py-6 flex justify-center items-center"
                >
                  {isFetching && hasMore && (
                    <div className="space-y-4 w-full">
                      <SkeletonCard />
                      <SkeletonCard />
                    </div>
                  )}
                  {!isFetching && hasMore && (
                    <span className="text-xs text-primary-foreground/30">
                      Scroll for more
                    </span>
                  )}
                  {!hasMore && allOrders.length > 0 && (
                    <span className="text-xs text-primary-foreground/30">
                      All orders loaded
                    </span>
                  )}
                </div>
              </div>
            )}
          </div>

          {/* Past Orders */}
          <div className="w-full flex-shrink-0 snap-start overflow-y-auto scrollbar-hide px-4 pb-[calc(6rem+env(safe-area-inset-bottom))]">
            {shouldShowSkeletons ? (
              <div className="space-y-4">
                <SkeletonCard />
                <SkeletonCard />
                <SkeletonCard />
              </div>
            ) : isEmpty ? (
              <div className="text-center py-12">
                <div className="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
                  <img
                    src={theme?.data?.pickUpIcon}
                    alt="Icon"
                    className="object-cover p-4"
                  />
                </div>
                <h3 className="text-lg font-bold text-primary-foreground mb-2">
                  {translate("NoPastOrders")}
                </h3>
                <p className="text-primary-foreground/50">
                  {translate("NoPastOrdersDesc")}
                </p>
              </div>
            ) : (
              <div className="space-y-4">
                {allOrders.map((order, index) => (
                  <motion.div
                    key={order.sessionID}
                    initial={{ opacity: 0, y: 20 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.3, delay: index * 0.05 }}
                    className="bg-primary rounded-2xl border border-gray-200 p-4"
                  >
                    <div className="flex justify-between items-start mb-3">
                      <div>
                        <Link
                          href={`/cart/confirmation/${encodeURIComponent(order.sessionID)}`}
                          className="font-bold text-lg underline underline-offset-2"
                        >
                          {getOrderIdParts(order.id) ? (
                            <>
                              <span className="text-tertiary">
                                {getOrderIdParts(order.id)?.prefix}
                              </span>
                              <span className="text-tertiary-foreground">
                                {getOrderIdParts(order.id)?.number}
                              </span>
                            </>
                          ) : (
                            <span className="text-tertiary-foreground">
                              {order.id}
                            </span>
                          )}
                        </Link>
                        <p className="text-primary-foreground/50 text-sm">
                          {order.date} • {formatTimeString(order.time)}
                        </p>
                      </div>
                      <span
                        className={`px-3 py-1.5 rounded-full text-xs font-bold ${getStatusColor(order.status)}`}
                      >
                        {order.status}
                      </span>
                    </div>
                    <div className="border-t border-primary-foreground/10 my-3" />
                    <div className="flex gap-4 mb-4">
                      <div className="w-14 h-14 bg-tertiary/10 rounded-full flex items-center justify-center flex-shrink-0">
                        <img
                          src={theme?.data?.pickUpIcon}
                          alt="Icon"
                          className="object-cover p-4"
                        />
                      </div>
                      <div className="flex-1">
                        <div className="flex items-start justify-between gap-2 min-w-0">
                          <h4 className="min-w-0 flex-1 break-words text-primary-foreground font-bold text-base mb-0.5">
                            {order.restaurant}
                          </h4>
                          <span className="flex-shrink-0 bg-secondary-foreground text-primary rounded-full px-2 py-1 text-xs font-semibold">
                            {formatOrderTypeLabel(order.type)}
                          </span>
                        </div>
                        <p className="text-primary-foreground/60 text-sm">
                          x{order.totalQty} {translate("Items")}
                        </p>
                      </div>
                    </div>
                    <div className="flex gap-3">
                      {renderOrderActions(order)}
                    </div>
                  </motion.div>
                ))}
                <div
                  ref={loadingRef}
                  className="py-6 flex justify-center items-center"
                >
                  {isFetching && hasMore && (
                    <div className="space-y-4 w-full">
                      <SkeletonCard />
                      <SkeletonCard />
                    </div>
                  )}
                  {!isFetching && hasMore && (
                    <span className="text-xs text-primary-foreground/30">
                      Scroll for more
                    </span>
                  )}
                  {!hasMore && allOrders.length > 0 && (
                    <span className="text-xs text-primary-foreground/30">
                      All orders loaded
                    </span>
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      </div>

      <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
        <SubNavBar activePage="Order" />
      </div>

      {selectedOrder && (
        <>
          <WaitingPaymentSheet
            isOpen={isWaitingPaymentOpen}
            onClose={() => {
              setIsWaitingPaymentOpen(false);
              setSelectedOrder(null);
            }}
            onOrderCancelled={() => {
              setActiveTab("past");
              setOrderStatus("HISTORY");
              refetchOrders();
            }}
            sessionID={selectedOrder.sessionID}
            orderId={selectedOrder.id}
            totalAmount={selectedOrder.total}
          />
          <PaymentSheet
            isOpen={isPaymentSheetOpen}
            onClose={() => setIsPaymentSheetOpen(false)}
            grandTotal={selectedOrder.total}
            orderDetails={{
              orderId: `REORDER-${selectedOrder.id}-${Date.now()}`,
              customerName: translate("Guest"),
              customerMobile: "",
              description: `${translate("Reorder")} ${selectedOrder.id}`,
            }}
            onPaymentSuccess={() => {
              setIsPaymentSheetOpen(false);
              setSelectedOrder(null);
            }}
          />
        </>
      )}

      <ViewOrderSheet
        isOpen={isViewOrderOpen}
        onClose={() => {
          setIsViewOrderOpen(false);
          setViewOrderSessionID("");
          setViewOrderId("");
        }}
        sessionID={viewOrderSessionID}
        orderId={viewOrderId}
      />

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

      <Dialog
        open={isPaymentExpiredDialogOpen}
        onOpenChange={setIsPaymentExpiredDialogOpen}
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
            The order has passed the payment time
          </div>
          <div className="text-primary-foreground mx-auto text-center font-normal text-base mt-2">
            The page will refresh to update the status of your order. Please
            press OK to continue.
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={async () => {
                setIsPaymentExpiredDialogOpen(false);
                try {
                  await utils.post.getOrderList.fetch({
                    accountID: accountId ?? "",
                    orderType: "",
                    orderStatus: orderStatus,
                    page: page,
                    pageSize: 10,
                  });
                } catch (error) {
                  console.error("Failed to refresh order status:", error);
                }
                window.location.reload();
              }}
            >
              OK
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
      {isEatInOrToGoOpen && (
        <EatInOrToGo
          isOpen={isEatInOrToGoOpen}
          onClose={handleEatInOrToGoClose}
          onSelect={handleEatInOrToGoSelect}
        />
      )}
    </div>
  );
}

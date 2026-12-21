"use client";

import { useEffect, useState, useCallback, useRef } from "react";
import { useRouter } from "next/navigation";
import { cn } from "@/lib/utils";
import {
  ChevronLeft,
  Phone,
  Clock,
  MapPin,
  Calendar,
  CreditCard,
  Receipt,
  Package,
  ChevronDown,
  ChevronUp,
  Info,
} from "lucide-react";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import { useTranslation } from "../context/LanguageContext/useTranslation";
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

type GetOrderItemWithMeal = {
  itemCategory: string;
  itemDesc: string | null;
  groupID: string;
  groupName: string;
  itemID: string;
  itemIDSub: string;
  itemImage: string;
  itemKey: string | null;
  sequence: number;
  name: string;
  price: number;
  totalPrice: number;
  itemCode: string;
  itemQuantity: number;
  sizeID: string;
  sizeCode: string;
  sizeName: string;
  tierNo: number;
  itemType: string;
  remarks: string;
  productGroupName: string;
  toppings: string;
  toppingNames: string;
  toppingsPrice: number;
  weightGram: number;
  meal: {
    itemCategory: string;
    itemID: string;
    itemIDSub: string;
    itemImage: string;
    sequence: number;
    name: string;
    price: number;
    totalPrice: number;
    itemCode: string;
    itemQuantity: number;
    sizeID: string;
    sizeCode: string;
    sizeName: string;
    tierNo: number;
    itemType: string;
    toppings: string;
    toppingNames: string;
    toppingsPrice: number;
  } | null;
};

interface WaitingPaymentSheetProps {
  isOpen: boolean;
  onClose: () => void;
  onOrderCancelled?: () => void;
  sessionID: string;
  orderId: string;
  totalAmount: number;
  variant?: "sheet" | "page";
}

const PAYMENT_WINDOW_SECONDS = 600;

const parseOrderTime = (timeStr?: string | null): number | null => {
  if (!timeStr) return null;
  const parts = timeStr.split(":").map((p) => Number(p));
  if (parts.length < 2 || parts.some((p) => isNaN(p))) return null;
  const [h, m, s = 0] = parts;
  return h * 3600 + m * 60 + s;
};

const getPaymentTimeLeft = (orderTime?: string | null): number => {
  const orderSecs = parseOrderTime(orderTime);
  if (orderSecs === null) return PAYMENT_WINDOW_SECONDS;
  const now = new Date();
  const nowSecs =
    now.getHours() * 3600 + now.getMinutes() * 60 + now.getSeconds();
  let elapsed = nowSecs - orderSecs;
  if (elapsed < 0) elapsed += 86400;
  return Math.max(0, PAYMENT_WINDOW_SECONDS - elapsed);
};
const isValidPaymentUrl = (url: string): boolean => {
  if (!url) return false;
  try {
    const parsed = new URL(url);
    return parsed.protocol === "http:" || parsed.protocol === "https:";
  } catch {
    return false;
  }
};

export default function WaitingPaymentSheet({
  isOpen,
  onClose,
  onOrderCancelled,
  sessionID,
  orderId,
  totalAmount,
  variant = "sheet",
}: WaitingPaymentSheetProps) {
  const router = useRouter();
  const theme = useTheme();
  const pageVariant = variant === "page";
  const { translate } = useTranslation();

  const [isClosing, setIsClosing] = useState(false);
  const [shouldRender, setShouldRender] = useState(false);
  const [displayTimeLeft, setDisplayTimeLeft] = useState(
    PAYMENT_WINDOW_SECONDS,
  );
  const [isTimerReady, setIsTimerReady] = useState(false);
  const [showItems, setShowItems] = useState(false);
  const [showPayments, setShowPayments] = useState(false);
  const [isProcessingPayment, setIsProcessingPayment] = useState(false);
  const [isCancelling, setIsCancelling] = useState(false);
  const [paymentStatus, setPaymentStatus] = useState<string | null>(null);
  const [shouldFetchPayment, setShouldFetchPayment] = useState(false);
  const [isConfirmCancelDialogOpen, setIsConfirmCancelDialogOpen] =
    useState(false);
  const [isExpiredDialogOpen, setIsExpiredDialogOpen] = useState(false);

  const closingRef = useRef(false);
  const closeTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const timerRef = useRef<NodeJS.Timeout | null>(null);
  const mountTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const cancelTriggeredRef = useRef(false);
  const dismissCancelDialogRef = useRef(false);

  const { data: orderSummary, isLoading: isOrderSummaryLoading } =
    api.post.getOrderSummary.useQuery(
      {
        sessionID: sessionID,
      },
      {
        enabled: isOpen && !!sessionID,
        staleTime: 0,
      },
    );

  const { mutateAsync: cancelOrder } = api.post.submitOrderCancel.useMutation({
    onSuccess: () => {
      toast.success("Order cancelled successfully");

      if (pageVariant) {
        router.replace("/orders");
        return;
      }

      onOrderCancelled?.();
      handleClose();
    },
    onError: (error) => {
      console.error("Error cancelling order:", error);
      toast.error("Failed to cancel order");
      setIsCancelling(false);
      cancelTriggeredRef.current = false;
    },
  });

  // Get payment request URL
  const { data: paymentRequestData, refetch: getPaymentRequest } =
    api.get.getPaymentRequest.useQuery(
      { sessionId: sessionID },
      {
        enabled: false,
        retry: false,
      },
    );

  // Check payment status
  const { data: paymentStatusData, refetch: checkPaymentStatus } =
    api.get.getPaymentStatus.useQuery(
      { sessionId: sessionID },
      {
        enabled: shouldFetchPayment && isOpen,
        refetchInterval: 3000,
        retry: false,
      },
    );

  // Watch payment status changes
  useEffect(() => {
    if (paymentStatusData?.paymentStatus?.status === "success") {
      setPaymentStatus("success");
      setShouldFetchPayment(false);
      setIsProcessingPayment(false);
      setTimeout(() => {
        handleClose();
      }, 2000);
    } else if (paymentStatusData?.paymentStatus?.status === "failed") {
      setPaymentStatus("failed");
      setShouldFetchPayment(false);
      setIsProcessingPayment(false);
    }
  }, [paymentStatusData]);

  const formatTime = (seconds: number) => {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return { mins, secs };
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

  const { mins, secs } = formatTime(Math.max(0, displayTimeLeft));

  const getOrderIdParts = (orderIdValue: string) => {
    const idx = orderIdValue.indexOf("-");
    if (idx === -1) return null;
    return {
      prefix: orderIdValue.slice(0, idx + 1),
      number: orderIdValue.slice(idx + 1),
    };
  };

  const formatDateTime = (dateStr?: string, timeStr?: string) => {
    if (!dateStr && !timeStr) return "";
    if (dateStr && timeStr) {
      const date = new Date(`${dateStr}T${timeStr}`);

      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, "0");
      const day = String(date.getDate()).padStart(2, "0");

      let hours = date.getHours();
      const minutes = String(date.getMinutes()).padStart(2, "0");
      const period = hours >= 12 ? "pm" : "am";

      hours = hours % 12;
      if (hours === 0) hours = 12;

      return `${year}-${month}-${day} ${hours}:${minutes}${period}`;
    }
    return "";
  };

  const formatOrderTypeLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In";
    if (prefix === "PICKUP") return "To Go";
    return prefix ?? "";
  };

  const isTimedOrder = (orderType?: string) =>
    orderType?.trim().toUpperCase().endsWith("TIMED") ?? false;

  const getScheduledOrderTypeLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In At";
    if (prefix === "PICKUP") return "To Go At";
    return "Order At";
  };

  const formatDisplayDate = (dateStr?: string) => {
    if (!dateStr) return "-";
    const date = new Date(dateStr.replace(/-/g, "/"));
    if (isNaN(date.getTime())) return "-";

    const days = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
    const months = [
      "Jan",
      "Feb",
      "Mar",
      "Apr",
      "May",
      "Jun",
      "Jul",
      "Aug",
      "Sep",
      "Oct",
      "Nov",
      "Dec",
    ];
    const day = date.getDate();
    const suffix =
      day % 10 === 1 && day !== 11
        ? "st"
        : day % 10 === 2 && day !== 12
          ? "nd"
          : day % 10 === 3 && day !== 13
            ? "rd"
            : "th";

    return `${days[date.getDay()]}, ${day}${suffix} ${months[date.getMonth()]}`;
  };

  const formatDisplayClockTime = (timeStr?: string) => {
    if (!timeStr) return "-";
    const [hours, minutes] = timeStr.split(":").map(Number);
    if (isNaN(hours) || isNaN(minutes)) return "-";

    const period = hours >= 12 ? "pm" : "am";
    const hour = hours % 12 || 12;
    return `${hour}:${String(minutes).padStart(2, "0")}${period}`;
  };

  useEffect(() => {
    if (isOpen) {
      if (mountTimeoutRef.current) {
        clearTimeout(mountTimeoutRef.current);
      }
      setShouldRender(true);
      setIsClosing(true);
      mountTimeoutRef.current = setTimeout(() => {
        setIsClosing(false);
        mountTimeoutRef.current = null;
      }, 20);
    } else {
      setIsClosing(true);
      const timer = setTimeout(() => {
        setShouldRender(false);
      }, 300);
      return () => clearTimeout(timer);
    }
  }, [isOpen]);

  useEffect(() => {
    return () => {
      if (closeTimeoutRef.current) clearTimeout(closeTimeoutRef.current);
      if (timerRef.current) clearInterval(timerRef.current);
      if (mountTimeoutRef.current) clearTimeout(mountTimeoutRef.current);
    };
  }, []);

  useEffect(() => {
    if (isOpen) {
      setPaymentStatus(null);
      setShouldFetchPayment(false);
      closingRef.current = false;
      cancelTriggeredRef.current = false;

      if (!pageVariant) {
        document.body.style.overflow = "hidden";
        window.history.pushState({ sheet: "waitingPayment" }, "");
      }
    } else {
      document.body.style.overflow = "";
      if (timerRef.current) {
        clearInterval(timerRef.current);
        timerRef.current = null;
      }
    }

    if (!isOpen) return;

    const handlePopState = (event: PopStateEvent) => {
      if (closingRef.current) return;

      if (pageVariant) {
        router.replace("/orders");
        return;
      }

      event.preventDefault();
      handleClose();
    };

    window.addEventListener("popstate", handlePopState);
    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
      if (timerRef.current) {
        clearInterval(timerRef.current);
        timerRef.current = null;
      }
    };
  }, [isOpen, sessionID, pageVariant, router]);

  useEffect(() => {
    if (!isOpen) return;

    const updateTimer = () => {
      // Only expose the countdown once the real order time is available;
      if (orderSummary?.time) {
        setIsTimerReady(true);
      }

      const remaining = getPaymentTimeLeft(orderSummary?.time);

      setDisplayTimeLeft(remaining);

      if (remaining === 0 && !cancelTriggeredRef.current) {
        cancelTriggeredRef.current = true; // fires exactly once per expiry

        setIsExpiredDialogOpen(true);
      }
    };

    updateTimer();
    timerRef.current = setInterval(updateTimer, 1000);

    return () => {
      if (timerRef.current) {
        clearInterval(timerRef.current);
        timerRef.current = null;
      }
    };
  }, [isOpen, orderSummary?.time]);

  const handleCancelOrder = async () => {
    if (closingRef.current || isCancelling) return;

    setIsConfirmCancelDialogOpen(false);

    setIsCancelling(true);
    try {
      await cancelOrder({ sessionId: sessionID });
    } catch (error) {
      console.error("Error cancelling order:", error);
      setIsCancelling(false);
    }
  };

  const handleClose = useCallback(() => {
    if (closingRef.current) return;

    closingRef.current = true;
    setIsClosing(true);

    if (closeTimeoutRef.current) {
      clearTimeout(closeTimeoutRef.current);
    }
    if (timerRef.current) {
      clearInterval(timerRef.current);
      timerRef.current = null;
    }
    if (mountTimeoutRef.current) {
      clearTimeout(mountTimeoutRef.current);
      mountTimeoutRef.current = null;
    }
    setShouldFetchPayment(false);

    closeTimeoutRef.current = setTimeout(() => {
      onClose();
      closingRef.current = false;
      closeTimeoutRef.current = null;
    }, 300);
  }, [onClose]);

  const goToOrders = () => {
    router.replace("/orders");
  };

  const handlePayNow = async () => {
    if (isProcessingPayment) return;

    setIsProcessingPayment(true);
    try {
      let paymentUrl = sessionStorage.getItem("paymentRequestUrl") ?? "";

      if (!isValidPaymentUrl(paymentUrl)) {
        const result = await getPaymentRequest();
        paymentUrl = result.data?.paymentRequest ?? "";
      }

      if (isValidPaymentUrl(paymentUrl)) {
        setShouldFetchPayment(true);
        // Same-tab redirect to the payment gateway (consistent with the cart
        // checkout flow)
        window.location.href = paymentUrl;
      } else {
        console.warn("No valid payment request URL for session:", sessionID);
        toast.error(translate("PaymentFailed"));
        setIsProcessingPayment(false);
      }
    } catch (error) {
      console.warn("Payment request failed:", error);
      setIsProcessingPayment(false);
    }
  };

  if (!shouldRender) return null;

  const isLoading = isOrderSummaryLoading || !orderSummary;
  const isPaymentSuccessful = paymentStatus === "success";
  const isPaymentFailed = paymentStatus === "failed";
  const isButtonDisabled =
    isProcessingPayment || isPaymentSuccessful || isCancelling;
  const isTimerExpired = displayTimeLeft <= 0;

  return (
    <>
      {!pageVariant && (
        <div
          className={cn(
            "fixed inset-0 bg-black/60 z-50 transition-opacity duration-300",
            !isClosing
              ? "opacity-100 pointer-events-auto"
              : "opacity-0 pointer-events-none",
          )}
          onClick={handleClose}
        />
      )}

      <div
        className={cn(
          pageVariant
            ? "min-h-screen w-full max-w-md mx-auto bg-white"
            : "fixed right-0 top-0 h-full w-full max-w-md bg-primary shadow-xl z-50 transition-transform duration-300 ease-out will-change-transform",
          !pageVariant && (isClosing ? "translate-x-full" : "translate-x-0"),
        )}
      >
        <div
          className={cn(pageVariant ? "flex flex-col" : "flex flex-col h-full")}
        >
          {/* Header */}
          <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center">
            <button
              onClick={pageVariant ? goToOrders : handleClose}
              className="mr-4"
              disabled={isCancelling}
            >
              <ChevronLeft className="h-6 w-6 text-primary" />
            </button>
            <h1 className="flex-1 text-center text-lg font-bold text-primary select-none">
              Pending Payment
            </h1>
            <div className="w-6" />
          </div>

          <div className="flex-1 overflow-y-auto scrollbar-hide pb-24">
            <div className="flex flex-col px-4 pt-6">
              <h1 className="orderId-text text-center">
                #
                {getOrderIdParts(orderSummary?.displayID ?? orderId) ? (
                  <>
                    <span className="text-tertiary">
                      {
                        getOrderIdParts(orderSummary?.displayID ?? orderId)
                          ?.prefix
                      }
                    </span>
                    <span className="text-tertiary-foreground">
                      {
                        getOrderIdParts(orderSummary?.displayID ?? orderId)
                          ?.number
                      }
                    </span>
                  </>
                ) : (
                  <span className="text-tertiary-foreground">
                    {orderSummary?.displayID ?? orderId}
                  </span>
                )}
              </h1>
            </div>

            {/* Timer Section */}
            <div className="px-6 pt-8 pb-6 text-center border-b border-gray-100">
              {isTimerReady ? (
                <div className="inline-flex items-center gap-2">
                  <span className="text-6xl font-bold text-tertiary">
                    {String(mins).padStart(2, "0")}
                  </span>
                  <span className="text-5xl font-bold text-tertiary">:</span>
                  <span className="text-6xl font-bold text-tertiary-foreground">
                    {String(secs).padStart(2, "0")}
                  </span>
                </div>
              ) : (
                <div
                  className="inline-flex items-center gap-2"
                  aria-busy="true"
                  aria-label="Calculating payment countdown"
                >
                  <div className="w-16 h-14 bg-gray-200 rounded-2xl animate-pulse" />
                  <span className="text-5xl font-bold text-gray-200">:</span>
                  <div className="w-16 h-14 bg-gray-200 rounded-2xl animate-pulse" />
                </div>
              )}
              <p className="text-sm text-primary-foreground/60 mt-4 px-4">
                {isTimerExpired
                  ? "Timer expired. Your order has been cancelled."
                  : "Please complete your payment before the timer expires to secure your order."}
              </p>
            </div>

            {/* Status Messages */}
            {isPaymentSuccessful && (
              <div className="mx-4 mb-4 p-4 bg-green-100 rounded-2xl">
                <p className="text-tertiary font-semibold text-center">
                  ✓ Payment successful! Your order has been confirmed.
                </p>
              </div>
            )}
            {isPaymentFailed && (
              <div className="mx-4 mb-4 p-4 bg-red-100 rounded-2xl">
                <p className="text-red-700 font-semibold text-center">
                  Payment failed. Please try again.
                </p>
              </div>
            )}

            {/* Store Info */}
            <div className="bg-gray-50 mx-4 rounded-2xl p-4 mb-4">
              <div className="flex flex-col mb-4">
                <div className="flex flex-row items-start justify-between gap-2">
                  <h1 className="estimated-ready-time-text leading-none">Order Submitted</h1>
                  {!isLoading && orderSummary?.orderType && (
                    <div className="bg-secondary-foreground rounded-3xl py-1.5 px-3">
                      <p className="text-center text-base font-semibold text-primary">
                        {formatOrderTypeLabel(orderSummary.orderType)}
                      </p>
                    </div>
                  )}
                </div>
                {isLoading ? (
                  <div className="flex flex-row gap-3" aria-busy="true">
                    <div className="h-4 w-28 rounded bg-gray-200 animate-pulse" />
                    <div className="h-4 w-2 rounded bg-gray-200 animate-pulse" />
                    <div className="h-4 w-16 rounded bg-gray-200 animate-pulse" />
                  </div>
                ) : (
                  <div className="flex flex-row gap-3">
                    <p className="order-date-time-text">
                      {formatDisplayDate(orderSummary?.date)}
                    </p>
                    <p className="order-date-time-text">|</p>
                    <p className="order-date-time-text">
                      {formatDisplayClockTime(orderSummary?.time)}
                    </p>
                  </div>
                )}
                {isTimedOrder(orderSummary?.orderType) && (
                  <div className="pt-3">
                    <h1 className="estimated-ready-time-text">
                      {getScheduledOrderTypeLabel(orderSummary?.orderType)}
                    </h1>
                    {isLoading ? (
                      <div className="flex flex-row gap-3" aria-busy="true">
                        <div className="h-4 w-28 rounded bg-gray-200 animate-pulse" />
                        <div className="h-4 w-2 rounded bg-gray-200 animate-pulse" />
                        <div className="h-4 w-16 rounded bg-gray-200 animate-pulse" />
                      </div>
                    ) : (
                      <div className="flex flex-row gap-3">
                        <p className="order-date-time-text">
                          {formatDisplayDate(
                            orderSummary?.deliveries?.[0]?.puDate,
                          )}
                        </p>
                        <p className="order-date-time-text">|</p>
                        <p className="order-date-time-text">
                          {formatDisplayClockTime(
                            orderSummary?.deliveries?.[0]?.puTime,
                          )}
                        </p>
                      </div>
                    )}
                  </div>
                )}
              </div>
              <div className="flex items-start gap-3 mb-4">
                <MapPin className="w-5 h-5 text-tertiary flex-shrink-0 mt-0.5" />
                <div className="flex-1">
                  <h3 className="font-bold text-primary-foreground text-lg">
                    {isLoading ? "Loading..." : orderSummary?.restaurant}
                  </h3>
                  <p className="text-sm text-primary-foreground/60 mt-1">
                    {isLoading ? "Loading..." : orderSummary?.restaurantAddr}
                  </p>
                </div>
              </div>

              <div className="flex items-center gap-3 mb-3">
                <div className="bg-tertiary rounded-full px-2 py-1">
                  <span className="store-status-text font-bold">Open</span>
                </div>
              </div>

              <div className="flex items-start gap-3 mt-3">
                <Clock className="w-4 h-4 text-primary-foreground/40 flex-shrink-0 mt-0.5" />
                <span className="text-sm text-primary-foreground/60">
                  {isLoading
                    ? "Loading..."
                    : `${orderSummary?.opsStart} - ${orderSummary?.opsEnd}`}
                </span>
              </div>
              {orderSummary?.storeInfo?.storePhoneNo && (
                <div className="flex items-start gap-3 mt-2">
                  <Phone className="w-4 h-4 text-primary-foreground/40 flex-shrink-0 mt-0.5" />
                  <span className="text-sm text-primary-foreground/60">
                    {isLoading
                      ? "Loading..."
                      : orderSummary?.storeInfo?.storePhoneNo}
                  </span>
                </div>
              )}
            </div>

            {/* Order Items */}
            <div className="mx-4 mb-4">
              <button
                onClick={() => setShowItems(!showItems)}
                className="w-full flex items-center justify-between p-4 bg-gray-50 rounded-2xl"
              >
                <div className="flex items-center gap-2">
                  <Package className="w-5 h-5 text-tertiary" />
                  <span className="font-bold text-primary-foreground">
                    Order Items ({orderSummary?.items?.length || 0})
                  </span>
                </div>
                {showItems ? (
                  <ChevronUp size={20} />
                ) : (
                  <ChevronDown size={20} />
                )}
              </button>

              {showItems && (
                <div className="mt-2 bg-gray-50 rounded-2xl overflow-hidden">
                  {(
                    orderSummary?.items as unknown as GetOrderItemWithMeal[]
                  )?.map((item, idx) => {
                    const hasMeal =
                      item.meal !== null && item.meal !== undefined;

                    const combinedTotal = hasMeal
                      ? (item.totalPrice || 0) + (item.meal?.totalPrice || 0)
                      : item.totalPrice || 0;

                    return (
                      <div
                        key={idx}
                        className="p-4 border-b border-gray-100 last:border-0"
                      >
                        {/* Main Item */}
                        <div className="flex justify-between items-start">
                          <div className="flex-1">
                            <div className="flex items-center gap-2">
                              <p className="font-semibold text-primary-foreground">
                                {item.name}
                              </p>
                              {hasMeal && (
                                <span className="text-[10px] font-bold text-tertiary bg-tertiary/10 px-2 py-0.5 rounded-full">
                                  Combo
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-primary-foreground/50 mt-1">
                              Qty: {item.itemQuantity}
                            </p>
                            {item.toppings && (
                              <p className="text-xs text-primary-foreground/50 mt-1">
                                {item.toppingNames || item.toppings}
                              </p>
                            )}
                            {item.remarks && (
                              <p className="text-xs text-primary-foreground/50 mt-1">
                                Note: {item.remarks}
                              </p>
                            )}
                          </div>
                          <p className="font-bold text-primary-foreground whitespace-nowrap ml-4">
                            RM {combinedTotal.toFixed(2)}
                          </p>
                        </div>

                        {/* Meal Item */}
                        {hasMeal && item.meal && (
                          <div className="mt-3 pt-3 border-t border-gray-200/50">
                            <div className="flex justify-between items-start">
                              <div className="flex-1 mx-8">
                                <div className="flex items-center gap-2">
                                  <p className="text-sm font-medium text-primary-foreground">
                                    {item.meal.name}
                                  </p>
                                </div>
                                {item.meal.toppings && (
                                  <p className="text-xs text-primary-foreground/50 mt-1">
                                    {item.meal.toppingNames ||
                                      item.meal.toppings}
                                  </p>
                                )}
                              </div>
                            </div>
                          </div>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            {/* Payment Summary */}
            <div className="mx-4 mb-4">
              <div className="bg-gray-50 rounded-2xl p-4">
                <h4 className="font-bold text-primary-foreground mb-3">
                  Payment Summary
                </h4>
                <div className="space-y-2">
                  {orderSummary?.discounts &&
                    orderSummary.discounts.length > 0 && (
                      <div className="flex justify-between text-sm font-bold">
                        <span className="text-primary-foreground/60">
                          Discount
                        </span>
                        <span className="text-tertiary">
                          -{theme.data?.currency}{" "}
                          {orderSummary.discounts
                            .reduce(
                              (sum, d) => sum + (Number(d.discountAmount) || 0),
                              0,
                            )
                            .toFixed(2)}
                        </span>
                      </div>
                    )}
                  <div className="flex justify-between text-sm">
                    <span className="text-primary-foreground/60">Subtotal</span>
                    <span className="text-primary-foreground">
                      {theme.data?.currency} {orderSummary?.subtotal || "0.00"}
                    </span>
                  </div>
                  {orderSummary?.tax1Applicable === "Y" && (
                    <div className="flex justify-between text-sm">
                      <span className="text-primary-foreground/60">
                        Service Tax
                      </span>
                      <span className="text-primary-foreground">
                        {theme.data?.currency}{" "}
                        {orderSummary?.serviceTax || "0.00"}
                      </span>
                    </div>
                  )}
                  {orderSummary?.vouchers &&
                    orderSummary.vouchers.length > 0 && (
                      <div className="flex justify-between text-sm font-bold">
                        <span className="text-primary-foreground/60">Cash</span>
                        <span className="text-tertiary">
                          - {theme.data?.currency}{" "}
                          {orderSummary.vouchers
                            .reduce(
                              (sum, v) => sum + (Number(v.voucherAmount) || 0),
                              0,
                            )
                            .toFixed(2)}
                        </span>
                      </div>
                    )}
                  <div className="border-t border-gray-200 pt-2 mt-2">
                    <div className="flex justify-between font-bold">
                      <span className="text-primary-foreground">
                        Grand Total
                      </span>
                      <span className="text-primary-foreground">
                        RM {orderSummary?.grandTotal || totalAmount.toFixed(2)}
                      </span>
                    </div>
                  </div>
                  <div className="flex justify-between text-sm pt-2">
                    <div className="flex items-center gap-2">
                      <img
                        src={theme?.data?.pointIcon}
                        alt="points"
                        className="w-5 h-5"
                      />
                      <span className="text-sm text-primary-foreground/50">
                        {translate("PointsToBeEarned")}
                      </span>
                    </div>
                    <span className="text-tertiary font-bold">
                      +{orderSummary?.pointsEarned ?? 0} points
                    </span>
                  </div>
                </div>
              </div>
            </div>

            {/* Customer Information */}
            <div className="mx-4 mb-4">
              <div className="bg-gray-50 rounded-2xl p-4">
                <h4 className="font-bold text-primary-foreground mb-2">
                  Customer Information
                </h4>
                <p className="text-sm text-primary-foreground">
                  {orderSummary?.customerName}
                </p>
                <p className="text-sm text-primary-foreground/60 mt-1">
                  {orderSummary?.customerContact}
                </p>
                <p className="text-sm text-primary-foreground/60">
                  {orderSummary?.customerEmail}
                </p>
                {orderSummary?.orderRemarks && (
                  <p className="text-sm text-primary-foreground/60 mt-2">
                    Note: {orderSummary.orderRemarks}
                  </p>
                )}
              </div>
            </div>
          </div>

          {/* Bottom Buttons */}
          <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto p-4 border-t border-gray-200 bg-primary shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)]">
            <div className="flex gap-3">
              <button
                onClick={() => setIsConfirmCancelDialogOpen(true)}
                disabled={isButtonDisabled}
                className={cn(
                  "flex-1 py-3 rounded-full border-2 border-gray-300 text-primary-foreground font-semibold text-base hover:bg-gray-50 transition-colors",
                  (isButtonDisabled || isTimerExpired) &&
                    "opacity-50 cursor-not-allowed",
                )}
              >
                {isCancelling ? "Cancelling..." : "Cancel"}
              </button>
              <button
                onClick={handlePayNow}
                disabled={isButtonDisabled || isTimerExpired}
                className={cn(
                  "flex-1 py-3 rounded-full text-primary-foreground font-bold text-base hover:opacity-90 transition-opacity",
                  (isButtonDisabled || isTimerExpired) &&
                    "opacity-50 cursor-not-allowed",
                )}
                style={{ background: "#FFC107" }}
              >
                {isProcessingPayment
                  ? "Processing..."
                  : isPaymentSuccessful
                    ? "Paid"
                    : "Pay now"}
              </button>
            </div>
          </div>
        </div>
      </div>

      <Dialog
        open={isConfirmCancelDialogOpen}
        onOpenChange={(open) => {
          if (!open) {
            if (dismissCancelDialogRef.current) {
              dismissCancelDialogRef.current = false;
              setIsConfirmCancelDialogOpen(false);
              return;
            }
            void handleCancelOrder();
          }
        }}
      >
        <DialogContent
          className="max-w-xs bg-white rounded-[32px]"
          hideCloseButton
        >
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
            {translate("AreYouSureWantToCancelOrder")}
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={() => {
                dismissCancelDialogRef.current = true;
                setIsConfirmCancelDialogOpen(false);
              }}
            >
              {translate("No")}
            </Button>
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={() => void handleCancelOrder()}
            >
              {translate("Confirm")}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog
        open={isExpiredDialogOpen}
        onOpenChange={(open) => {
          if (!open) {
            setIsExpiredDialogOpen(false);
            cancelOrder({ sessionId: sessionID })
              .then(() => {
                if (pageVariant) router.replace("/orders");
              })
              .catch((error) => {
                console.error("Failed to cancel order:", error);
              });
          }
        }}
      >
        <DialogContent
          className="max-w-xs bg-white rounded-[32px]"
          hideCloseButton
        >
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
            This order has exceeded its payment time limit and its status will be updated to Cancelled.
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={async () => {
                setIsExpiredDialogOpen(false);
                try {
                  window.location.reload();
                } catch (error) {
                  console.error("Failed to cancel order:", error);
                }
                if (pageVariant) router.replace("/orders");
              }}
            >
              OK
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

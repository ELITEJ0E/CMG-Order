"use client";

import { useEffect, useState, useCallback, useRef } from "react";
import { cn } from "@/lib/utils";
import { ChevronLeft, Clock, Info } from "lucide-react";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { toast } from "sonner";

interface ViewOrderSheetProps {
  isOpen: boolean;
  onClose: () => void;
  sessionID: string;
  orderId: string;
}

export default function ViewOrderSheet({
  isOpen,
  onClose,
  sessionID,
  orderId,
}: ViewOrderSheetProps) {
  const theme = useTheme();
  const { translate } = useTranslation();
  const [isClosing, setIsClosing] = useState(false);
  const [shouldRender, setShouldRender] = useState(false);
  const [isAnimating, setIsAnimating] = useState(false);
  const [isOpenNow, setIsOpenNow] = useState<boolean | null>(null);
  const closingRef = useRef(false);
  const closeTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const mountTimeoutRef = useRef<NodeJS.Timeout | null>(null);

  const { data: orderSummary, isLoading, isFetching } = api.post.getOrderSummary.useQuery(
    { sessionID: sessionID },
    {
        enabled: isOpen && !!sessionID,
        staleTime: 0,
        refetchOnMount: "always"
    },
  );

  const paymentSuccessTime = (
    orderSummary as
      | {
          payment?: {
            paymentTime?: string;
            paymentState?: string;
          }[];
        }
      | undefined
  )?.payment?.find((payment) => payment.paymentState === "success")?.paymentTime;

  const { data: paymentStatus } = api.get.getPaymentStatus.useQuery({
    sessionId: sessionID ?? "",
  });

  useEffect(() => {
    if (orderSummary?.opsStart && orderSummary?.opsEnd) {
      const now = new Date();
      const [startH, startM] = orderSummary.opsStart.split(":").map(Number);
      const [endH, endM] = orderSummary.opsEnd.split(":").map(Number);

      const startTime = new Date();
      startTime.setHours(startH, startM, 0, 0);

      const endTime = new Date();
      endTime.setHours(endH, endM, 0, 0);

      if (endTime < startTime) {
        endTime.setDate(endTime.getDate() + 1);
      }

      setIsOpenNow(now >= startTime && now <= endTime);
    }
  }, [orderSummary]);

  useEffect(() => {
    if (isOpen) {
      if (mountTimeoutRef.current) clearTimeout(mountTimeoutRef.current);

      setShouldRender(true);
      setIsClosing(true);
      setIsAnimating(true);
      closingRef.current = false;
      document.body.style.overflow = "hidden";
      window.history.pushState({ sheet: "viewOrder" }, "");

      mountTimeoutRef.current = setTimeout(() => {
        setIsClosing(false);
        setTimeout(() => {
          setIsAnimating(false);
        }, 350);
        mountTimeoutRef.current = null;
      }, 20);
    } else {
      setIsClosing(true);
      setIsAnimating(true);

      const timer = setTimeout(() => {
        setShouldRender(false);
        setIsAnimating(false);
      }, 300);
      return () => clearTimeout(timer);
    }
  }, [isOpen]);

  useEffect(() => {
    return () => {
      if (closeTimeoutRef.current) clearTimeout(closeTimeoutRef.current);
      if (mountTimeoutRef.current) clearTimeout(mountTimeoutRef.current);
    };
  }, []);

  useEffect(() => {
    const handlePopState = (event: PopStateEvent) => {
      if (isOpen && !closingRef.current && !isAnimating) {
        event.preventDefault();
        handleClose();
      }
    };

    window.addEventListener("popstate", handlePopState);
    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen, isAnimating]);

  const handleClose = useCallback(() => {
    if (closingRef.current) return;
    closingRef.current = true;
    setIsClosing(true);
    setIsAnimating(true);

    if (closeTimeoutRef.current) clearTimeout(closeTimeoutRef.current);
    if (mountTimeoutRef.current) clearTimeout(mountTimeoutRef.current);

    closeTimeoutRef.current = setTimeout(() => {
      onClose();
      closingRef.current = false;
      closeTimeoutRef.current = null;
    }, 300);
  }, [onClose]);

  const getOrderIdParts = (orderIdValue: string) => {
    const idx = orderIdValue.indexOf("-");
    if (idx === -1) return null;
    return {
      prefix: orderIdValue.slice(0, idx + 1),
      number: orderIdValue.slice(idx + 1),
    };
  };

  const formatDate = (dateStr?: string) => {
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
    const d = date.getDate();
    const suffix =
      d % 10 === 1 && d !== 11
        ? "st"
        : d % 10 === 2 && d !== 12
          ? "nd"
          : d % 10 === 3 && d !== 13
            ? "rd"
            : "th";
    return `${days[date.getDay()]}, ${d}${suffix} ${months[date.getMonth()]}`;
  };

  const formatTime = (timeStr?: string) => {
    if (!timeStr) return "-";
    const [h, m] = timeStr.split(":").map(Number);
    if (isNaN(h) || isNaN(m)) return "-";
    const ampm = h >= 12 ? "pm" : "am";
    const hour = h % 12 || 12;
    return `${hour}:${String(m).padStart(2, "0")} ${ampm}`;
  };

  const formatOrderTypeLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In";
    if (prefix === "PICKUP") return "To Go";
    return prefix ?? "";
  };

  const isTimedOrder = (orderType?: string) =>
    orderType?.trim().toUpperCase().split(/\s+/).includes("TIMED") ?? false;

  const getOrderTypeAtLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In At";
    if (prefix === "PICKUP") return "To Go At";
    return "Order At";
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

  const formatPhoneForTel = (phone: string) =>
    String(phone).replace(/[^+\d]/g, "");

  if (!shouldRender) return null;

  return (
    <>
      {/* Backdrop */}
      <div
        className={cn(
          "fixed inset-0 bg-black/60 z-50 transition-opacity duration-300",
          !isClosing
            ? "opacity-100 pointer-events-auto"
            : "opacity-0 pointer-events-none",
        )}
        onClick={handleClose}
      />

      {/* Sheet */}
      <div
        className={cn(
          "fixed right-0 top-0 h-full w-full max-w-md bg-primary shadow-xl z-50 transition-transform duration-300 ease-out will-change-transform",
          !isClosing ? "translate-x-0" : "translate-x-full",
        )}
      >
        <div className="flex flex-col h-full">
          <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center">
            <button onClick={handleClose} className="mr-4">
              <ChevronLeft className="h-6 w-6 text-primary" />
            </button>
            <h1 className="flex-1 text-center text-lg font-bold text-primary select-none">
              Order Details
            </h1>
            <div className="w-6" />
          </div>

          <div className="flex-1 overflow-y-auto scrollbar-hide">
            { (isLoading || isFetching) ? (
              <div className="animate-pulse space-y-4 p-4">
                <div className="h-6 bg-gray-200 rounded w-1/3 mx-auto" />
                <div className="h-4 bg-gray-100 rounded w-2/3 mx-auto" />
                <div className="h-4 bg-gray-100 rounded w-1/2 mx-auto" />
                <div className="h-40 bg-gray-100 rounded-2xl" />
              </div>
            ) : orderSummary ? (
              <>
                {orderSummary.orderStatus === "CL" ||
                paymentStatus?.paymentStatus.status === "cancelled" ? (
                  <div className="flex flex-col px-4 pt-6">
                    <h1 className="orderId-text text-center">
                      #
                      {getOrderIdParts(orderSummary.displayID) ? (
                        <>
                          <span className="text-tertiary">
                            {getOrderIdParts(orderSummary.displayID)?.prefix}
                          </span>
                          <span className="text-tertiary-foreground">
                            {getOrderIdParts(orderSummary.displayID)?.number}
                          </span>
                        </>
                      ) : (
                        <span className="text-tertiary-foreground">
                          {orderSummary.displayID}
                        </span>
                      )}
                    </h1>
                    <p className="got-your-order-text text-center">
                      Order Cancelled
                    </p>
                  </div>
                ) : (
                  <div className="flex flex-col px-4 pt-6">
                    <h1 className="orderId-text text-center">
                      #
                      {getOrderIdParts(orderSummary.displayID) ? (
                        <>
                          <span className="text-tertiary">
                            {getOrderIdParts(orderSummary.displayID)?.prefix}
                          </span>
                          <span className="text-tertiary-foreground">
                            {getOrderIdParts(orderSummary.displayID)?.number}
                          </span>
                        </>
                      ) : (
                        <span className="text-tertiary-foreground">
                          {orderSummary.displayID}
                        </span>
                      )}
                    </h1>
                    <p className="got-your-order-text text-center">
                      {orderSummary.orderStatus === "CP"
                        ? "Enjoy your meal!"
                        : translate("WeGotYourOrder")}
                    </p>
                    <p className="text-size-14 text-center pb-4">
                      {orderSummary.orderStatus === "CP"
                        ? "How was your Subway experience today?"
                        : translate("ShowThisCodeAtCounter")}
                    </p>

                    {orderSummary.orderStatus !== "CP" && (
                      <div className="flex flex-col bg-tertiary-foreground py-2 rounded-full items-center justify-center gap-1">
                        <div className="flex flex-row items-center justify-center gap-2">
                          <Info className="w-5 h-5 text-primary-foreground" />
                          <p className="estimated-ready-time-text text-center">
                            {translate("EstimatedReadyTime")}
                          </p>
                        </div>
                        <p className="text-size-18-bold">
                          {orderSummary.deliveryDT &&
                          orderSummary.deliveryDT !== "-"
                            ? formatTo12Hour(orderSummary.deliveryDT)
                            : "Calculating..."}
                        </p>
                      </div>
                    )}
                  </div>
                )}
                <div className="flex flex-col py-6 px-4">
                  <p className="order-summary-store-name pb-2">
                    {orderSummary?.restaurant}
                  </p>
                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <span
                        className={`text-xs font-semibold px-2 py-0.5 rounded-full ${
                          isOpenNow
                            ? "bg-green-100 text-green-800"
                            : "bg-red-100 text-red-800"
                        }`}
                      >
                        {isOpenNow
                          ? translate("OpenBusiness")
                          : translate("CloseBusiness")}
                      </span>
                    </div>
                  </div>

                  <div className="flex flex-row justify-between py-2 items-center">
                    <div className="flex flex-row gap-2">
                      <Clock className="h-5 w-5 text-primary-foreground" />
                      <p className="store-operating-time-text">
                        {orderSummary.opsStart} - {orderSummary.opsEnd}
                      </p>
                    </div>
                    {orderSummary.storeInfo.storePhoneNo && (
                      <div className="flex flex-row">
                        <img
                          src={theme.data?.mobileIcon}
                          alt="Mobile Icon"
                          className="w-5 h-5"
                        />
                        <a
                          href={`tel:${formatPhoneForTel(String(orderSummary.storeInfo.storePhoneNo))}`}
                          className="store-phone-number-text"
                        >
                          {orderSummary.storeInfo.storePhoneNo}
                        </a>
                      </div>
                    )}
                  </div>
                  <p className="text-size-14">{orderSummary.restaurantAddr}</p>
                </div>

                <div className="border-b border-gray-200 w-full py-2" />

                <div className="px-4 py-3">
                  <div className="flex flex-row items-start justify-between gap-2">
                    <h1 className="estimated-ready-time-text leading-none">
                      Order Submitted
                    </h1>
                    <div className="bg-secondary-foreground rounded-3xl py-1.5 px-3">
                      <p className="text-center text-base font-semibold text-primary">
                        {formatOrderTypeLabel(orderSummary.orderType)}
                      </p>
                    </div>
                  </div>
                  <div className="flex flex-row gap-3">
                    <p className="order-date-time-text">
                      {formatDate(
                        paymentSuccessTime?.split(" ")[0] ?? orderSummary.date,
                      )}
                    </p>
                    <p className="order-date-time-text">|</p>
                    <p className="order-date-time-text">
                      {formatTime(
                        paymentSuccessTime?.split(" ")[1] ?? orderSummary.time,
                      )}
                    </p>
                  </div>
                  {isTimedOrder(orderSummary.orderType) && (
                    <div className="pt-3">
                      <h1 className="estimated-ready-time-text">
                        {getOrderTypeAtLabel(orderSummary.orderType)}
                      </h1>
                      <div className="flex flex-row gap-3">
                        <p className="order-date-time-text">
                          {formatDate(orderSummary.deliveries?.[0]?.puDate)}
                        </p>
                        <p className="order-date-time-text">|</p>
                        <p className="order-date-time-text">
                          {formatTime(orderSummary.deliveries?.[0]?.puTime)}
                        </p>
                      </div>
                    </div>
                  )}
                </div>

                <div className="border-b border-gray-200 w-full pb-2" />

                {(orderSummary.items as any[])?.map((item, idx) => {
                  const hasMeal = item.meal !== null && item.meal !== undefined;
                  const itemTotal: number = item.totalPrice ?? 0;
                  const mealTotal: number = hasMeal
                    ? (item.meal?.totalPrice ?? 0)
                    : 0;
                  const combinedTotal = itemTotal + mealTotal;

                  return (
                    <div
                      key={idx}
                      className="px-4 py-2 border-b border-gray-100 last:border-b-0"
                    >
                      {/* Main Item */}
                      <div className="flex justify-between items-start">
                        <div className="flex-1">
                          <div className="flex items-center gap-2">
                            <h1 className="product-name-text mt-1">
                              {item.name}
                            </h1>
                            {hasMeal && (
                              <span className="text-[10px] font-bold text-tertiary bg-tertiary/10 px-2 py-0.5 rounded-full">
                                Combo
                              </span>
                            )}
                          </div>
                          {item.toppingNames && (
                            <div className="topping-details-text">
                              {item.toppingNames
                                .split(",")
                                .map((topping: string, index: number) => (
                                  <div key={index}>{topping.trim()}</div>
                                ))}
                            </div>
                          )}
                          {item.itemSize && (
                            <p className="topping-details-text">
                              {item.itemSize}
                            </p>
                          )}
                          {item.remarks && (
                            <p className="topping-details-text">
                              Note: {item.remarks}
                            </p>
                          )}
                        </div>
                      </div>

                      {/* Meal Item */}
                      {hasMeal && item.meal && (
                        <div className="mt-2">
                          <div className="flex justify-between items-start">
                            <div className="flex-1 ml-6">
                              <div className="flex items-center gap-2">
                                <p className="text-sm font-medium text-primary-foreground">
                                  {item.meal.name}
                                </p>
                              </div>
                              {item.meal.toppingNames && (
                                <div className="topping-details-text">
                                  {item.meal.toppingNames
                                    .split(",")
                                    .map((topping: string, index: number) => (
                                      <div key={index}>{topping.trim()}</div>
                                    ))}
                                </div>
                              )}
                            </div>
                          </div>
                        </div>
                      )}
                      <div className="flex flex-row justify-between py-2">
                        <p className="product-quantity-text">
                          x{item.itemQuantity}
                        </p>
                        <p className="product-quantity-text">
                          {theme.data?.currency}
                          {combinedTotal.toFixed(2)}
                        </p>
                      </div>
                    </div>
                  );
                })}

                <div className="px-4">
                  <div className="flex flex-col gap-2 py-4">
                    <div className="flex flex-row justify-between">
                      <p className="order-price-text">{translate("Amount")}</p>
                      <p className="order-price-text">
                        {theme.data?.currency}
                        {orderSummary.subtotalBeforeDiscount}
                      </p>
                    </div>
                    {orderSummary.discounts &&
                      orderSummary.discounts.length > 0 && (
                        <div className="flex flex-row justify-between">
                          <p className="order-price-text font-bold">Discount</p>
                          <p className="discount-amount font-bold">
                            -{theme.data?.currency}
                            {orderSummary.discounts
                              .reduce(
                                (sum, d) =>
                                  sum + (Number(d.discountAmount) || 0),
                                0,
                              )
                              .toFixed(2)}
                          </p>
                        </div>
                      )}
                  </div>

                  <div className="border-b-2 border-gray-200 w-full py-1" />

                  <div className="flex flex-col gap-2 py-2">
                    <div className="flex flex-row justify-between">
                      <p className="order-price-text">
                        {translate("Subtotal")}
                      </p>
                      <p className="order-price-text">
                        {theme.data?.currency}
                        {orderSummary.subtotal}
                      </p>
                    </div>
                    {orderSummary.vouchers.length > 0 && (
                      <div className="flex flex-row justify-between">
                        <p className="order-price-text">{translate("Cash")}</p>
                        <p className="discount-amount">
                          -{theme.data?.currency}
                          {orderSummary.vouchers
                            .reduce(
                              (sum, v) => sum + (Number(v.voucherAmount) || 0),
                              0,
                            )
                            .toFixed(2)}
                        </p>
                      </div>
                    )}
                    {orderSummary && (orderSummary?.tax1Amount ?? 0) > 0 && (
                      <div className="flex flex-row justify-between">
                        {orderSummary &&
                          orderSummary?.tax1Applicable === "Y" && (
                            <p className="order-price-text">
                              Service tax ({orderSummary.tax1Amount}%)
                            </p>
                          )}
                        {orderSummary &&
                          orderSummary?.tax1Applicable === "Y" &&
                          orderSummary?.tax1Amount > 0 && (
                            <p className="order-price-text">
                              {theme.data?.currency}
                              {orderSummary.serviceTax}
                            </p>
                          )}
                      </div>
                    )}
                    {orderSummary.roundingApplicable !== "N" && (
                      <div className="flex flex-row justify-between">
                        <p className="order-price-text">
                          {translate("RoundingAdjustment")}
                        </p>
                        <p className="order-price-text">
                          {theme.data?.currency}
                          {orderSummary.roundingAdjustment}
                        </p>
                      </div>
                    )}
                  </div>

                  <div className="border-b-2 border-gray-200 w-full py-1" />

                  <div className="flex flex-col gap-2 py-4">
                    <div className="flex flex-row justify-between">
                      <p className="grand-total-text">
                        {translate("GrandTotal")}
                      </p>
                      <p className="grand-total-amount">
                        {theme.data?.currency}
                        {orderSummary.grandTotal}
                      </p>
                    </div>
                    <div className="flex flex-row justify-between">
                      <div className="flex flex-row items-center gap-2">
                        <img
                          src={theme.data?.navInactiveProfileIcon}
                          alt="logo"
                        />
                        <p className="footertext">
                          {translate("SubwayPointsEarned")}
                        </p>
                      </div>
                      <p className="discount-amount">
                        {orderSummary.pointsEarned} {translate("Points")}
                      </p>
                    </div>
                  </div>
                </div>

                <div className="h-6" />
              </>
            ) : (
              <div className="text-center py-12">
                <p className="text-primary-foreground/60">Order not found</p>
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
}

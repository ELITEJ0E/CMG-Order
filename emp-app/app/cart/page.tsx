//ai team dev 21-1-2025 app/cart/page

"use client";

import { Button } from "@/components/ui/button";
import { ChevronRight, Search, Trash2 } from "lucide-react";
import { useRouter, useSearchParams } from "next/navigation";
import { useAppContext } from "../context/AppContext";
import { useEffect, useState, useMemo } from "react";
import { SelectOutletSheet } from "./SelectOutletSheet";
import { SelectAddressSheet } from "./SelectAddressSheet";
import { format, addMinutes, addDays } from "date-fns";
import { Sheet, SheetTrigger } from "@/components/ui/sheet";
import { useSwipeable } from "react-swipeable";
import { type FoodItem } from "../menu/constants";
import EditMenuItemDetails from "./EditMenuDetails";
import { SwitchCart } from "@/components/ui/switchCart";
import { type Voucher, StoreVoucher } from "@/server/api/routers/post";
import VoucherSheet from "./VoucherSheet";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import {DateTimePicker} from "../menu/DateTimePicker";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import {
  AvailableTimeSlot,
  extractAvailableTimeSlots,
  getNextAvailableSlot,
  isDayAvailable,
} from "@/lib/timeSlotUtils";
import { convertTo12HourFormat } from "../utils/convert_12_hour_format";
// import { getTodayStoreHours } from "@/lib/operationTimeUtils";

// import { OrderSummary } from "./OrderSummary";

type TabType = "pickup" | "delivery";
interface CartItem extends FoodItem {
  quantity: number; // Make quantity required for cart items
}

interface Flag {
  flagName: string;
  flagProp: string;
  flagImage: string;
}

interface OrderTabsProps {
  activeTab: TabType;
  setActiveTab: (tab: TabType) => void;
}

interface OrderData {
  serviceFee: number;
  voucherDiscount: number;
  voucher?: StoreVoucher;
  deliveryFees: number;
  pointsEarned: number;
  voucherType?: string;
}

const OrderTabs: React.FC<OrderTabsProps> = ({ activeTab, setActiveTab }) => {
  const { orderType } = useAppContext();
  const { translate } = useTranslation();

  // Update activeTab whenever orderType changes
  useEffect(() => {
    if (orderType === "pickup" || orderType === "delivery") {
      setActiveTab(orderType);
    }
  }, [orderType, setActiveTab]);

  return (
    <nav className="text-primary flex justify-around items-center text-lg font-bold mt-4">
      <div
        className={`relative flex flex-col items-center cursor-pointer pb-3 w-[150px] ${
          activeTab === "pickup" ? "" : ""
        }`}
        onClick={() => setActiveTab("pickup")}
      >
        <div>{translate("Pickup")}</div>
        {activeTab === "pickup" && (
          <div className="absolute bottom-0 bg-quaternary-foreground w-16 h-1 rounded-full" />
        )}
      </div>
      <div
        className={`relative flex flex-col items-center cursor-pointer pb-3 w-[150px] ${
          activeTab === "delivery" ? "" : ""
        }`}
        onClick={() => setActiveTab("delivery")}
      >
        <div>{translate("Delivery")}</div>
        {activeTab === "delivery" && (
          <div className="absolute bottom-0 bg-quaternary-foreground w-16 h-1 rounded-full" />
        )}
      </div>
    </nav>
  );
};

const DeliveryOutletContent: React.FC<DeliveryPickupOutlet> = (
  deliveryOutlet,
) => {
  const { selectedDeliveryAddress } = useAppContext();
  const deliveryOutletHours = convertTo12HourFormat(deliveryOutlet.hours ?? "");
  const { translate } = useTranslation();

  return (
    <div className="flex flex-col bg-white py-4 px-6">
      <div className="flex bg-transparent items-center overflow-hidden gap-2 my-1">
        <img src="/images/MenuLocation.png" alt="" className="w-13 h-6" />
        <p className="font-bold text-primary text-xl">
          {translate("DeliveryOutlet")}
        </p>
      </div>
      <div className="flex flex-row items-center">
        <div className="flex flex-col pb-2 flex-grow">
          {selectedDeliveryAddress ? (
            <>
              <p
                className="text-tertiary-foreground font-bold text-lg"
                style={{ wordSpacing: "0.2em" }}
              >
                {deliveryOutlet.name}
              </p>
              <div className="flex items-center gap-4">
                <p
                  className="text-tertiary-foreground text-base"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {deliveryOutletHours}
                </p>

                {deliveryOutlet.isOpen ? (
                  <p className="bg-green-100 text-green-800 border-tertiary-foreground border font-semibold px-2.5 rounded">
                    {deliveryOutlet.isOpen
                      ? translate("OpenBusiness")
                      : translate("CloseBusiness")}
                  </p>
                ) : (
                  <p className="bg-red-100 text-red-800 border-red-800 border font-semibold px-2.5 rounded">
                    {deliveryOutlet.isOpen
                      ? translate("OpenBusiness")
                      : translate("CloseBusiness")}
                  </p>
                )}
              </div>

              <div
                className="flex flex-row items-center text-primary font-medium text-base"
                style={{ wordSpacing: "0.2em" }}
              >
                <img
                  src="/images/AddressPhone.svg"
                  alt="phone"
                  className="size-6 mr-2"
                />
                {deliveryOutlet.phone || "-"}
              </div>
              <div className="flex flex-row">
                <p
                  className="text-primary font-normal text-sm"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {deliveryOutlet.address}
                </p>
              </div>
            </>
          ) : (
            <p className="text-tertiary-foreground font-bold">-</p>
          )}
        </div>
      </div>
    </div>
  );
};

const PickUpLocationContent: React.FC = () => {
  const { selectedPickupOutlet } = useAppContext();
  const router = useRouter();
  const { translate } = useTranslation();
  const [showOutletSheet, setShowOutletSheet] = useState(false);

  return (
    <div className="flex flex-col bg-white py-4 px-6 cursor-pointer">
      <div className="flex bg-transparent items-center overflow-hidden gap-2 my-1">
        <img src="/images/MenuLocation.png" alt="" className="w-13 h-6" />
        <p className="font-bold text-primary text-xl">
          {translate("PickUpOutlet")}
        </p>
      </div>
      <div
        className="flex flex-row items-center"
        onClick={() => {
          setShowOutletSheet(true);
        }}
      >
        <div className="flex flex-col pb-2 flex-grow">
          {selectedPickupOutlet ? (
            <>
              <p
                className="text-tertiary-foreground font-bold text-lg"
                style={{ wordSpacing: "0.2em" }}
              >
                {selectedPickupOutlet.name}
              </p>
              <div className="flex flex-row gap-2.5 items-center">
                <p
                  className="text-tertiary-foreground gap-2 font-medium text-base"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {selectedPickupOutlet.distance} | {selectedPickupOutlet.hours}
                </p>
                <div className="h-[20px] w-[52px] rounded bg-tertiary-foreground/10">
                  <p className="text-tertiary-foreground text-base font-medium flex items-center justify-center">
                    {selectedPickupOutlet.isOpen
                      ? translate("OpenBusiness")
                      : translate("CloseBusiness")}
                  </p>
                </div>
              </div>
              <p className="text-tertiary-foreground font-medium text-base">
                {selectedPickupOutlet.phone}
              </p>
              <div className="flex flex-row">
                <p
                  className="text-primary font-normal text-sm"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {selectedPickupOutlet.address}
                </p>
              </div>
            </>
          ) : (
            <p className="text-tertiary-foreground font-bold">
              {translate("PleaseChooseOutlet")}
            </p>
          )}
        </div>
        <div className="flex justify-center items-center pl-3">
          <ChevronRight className="size-6 text-primary" />
        </div>
      </div>
      <SelectOutletSheet
        open={showOutletSheet}
        onClose={() => setShowOutletSheet(false)}
      />
    </div>
  );
};

const DeliveryLocationContent: React.FC = () => {
  const router = useRouter();
  const { translate } = useTranslation();
  const { selectedDeliveryAddress } = useAppContext();
  const [showAddressSheet, setShowAddressSheet] = useState(false);

  return (
    <div className="flex flex-col bg-white py-4 px-6 cursor-pointer">
      <div className="flex bg-transparent items-center overflow-hidden gap-2 my-1">
        <img src="/images/MenuLocation.png" alt="" className="w-13 h-6" />
        <p className="font-bold text-primary text-xl">
          {translate("DeliveryTo")}
        </p>
      </div>
      <div
        className="flex flex-row items-center"
        onClick={() => {
          setShowAddressSheet(true);
        }}
      >
        <div className="flex flex-col pb-2 flex-grow">
          {selectedDeliveryAddress ? (
            <>
              <p
                className="text-primary font-bold text-lg"
                style={{ wordSpacing: "0.2em" }}
              >
                {selectedDeliveryAddress.person}
              </p>
              <div
                className="flex flex-row items-center text-tertiary-foreground font-medium text-base"
                style={{ wordSpacing: "0.2em" }}
              >
                <img
                  src="/images/AddressPhone.svg"
                  alt="phone"
                  className="size-6 mr-2"
                />
                {selectedDeliveryAddress.phone && selectedDeliveryAddress.phone}
              </div>
              <div className="flex flex-row">
                <p
                  className="text-primary font-normal text-sm"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {selectedDeliveryAddress.address}
                </p>
              </div>
            </>
          ) : (
            <p className="text-tertiary-foreground font-bold">
              {translate("PleaseSelectAddress")}
            </p>
          )}
        </div>
        <div className="flex justify-center items-center">
          <ChevronRight className="w-6 h-6 text-primary" />
        </div>
      </div>
      <SelectAddressSheet
        open={showAddressSheet}
        onClose={() => setShowAddressSheet(false)}
      />
    </div>
  );
};

const CartItemComponent: React.FC<{
  item: CartItem;
  index: number;
  onUpdateQuantity: (index: number, change: number) => void;
  onEdit: (item: CartItem) => void;
  onRemove: (index: number) => void;
  swipeOffset: number;
  setSwipeOffset: (index: number, offset: number) => void;
}> = ({
  item,
  index,
  onUpdateQuantity,
  onEdit,
  onRemove,
  swipeOffset,
  setSwipeOffset,
}) => {
  const [imageError, setImageError] = useState(false);
  const { translate } = useTranslation();

  const handleImageError = () => {
    setImageError(true);
  };

  const handlers = useSwipeable({
    onSwiping: (eventData: { deltaX: number }) => {
      if (eventData.deltaX < 0) {
        setSwipeOffset(index, Math.max(-100, eventData.deltaX));
      }
    },
    onSwipedLeft: () => {
      if (swipeOffset <= -50) {
        setSwipeOffset(index, -100);
      } else {
        setSwipeOffset(index, 0);
      }
    },
    onSwipedRight: () => {
      setSwipeOffset(index, 0);
    },
    trackMouse: true,
  });

  // Assuming displayFlags comes from item or is passed as a prop
  const displayFlags: Flag[] = item.flags || [];

  return (
    <div className="relative mb-4 overflow-hidden rounded-2xl">
      <div
        {...handlers}
        className="flex bg-gray-100 border border-gray-300 transition-all duration-300"
        style={{
          transform: `translateX(${swipeOffset}px)`,
        }}
      >
        <div className="relative w-32 h-full">
          {/* Flag container with fixed positioning */}
          <div className="absolute ml-3 top-4 z-20 flex gap-2">
            {displayFlags.map((flag, index) => (
              <div
                key={`${flag.flagName}-${index}`}
                className="flex h-[24px] w-[24px] items-center justify-center rounded-full"
                style={{
                  backgroundColor: flag.flagProp,
                }}
              >
                <img
                  className="h-[16px] w-[16px]"
                  src={flag.flagImage}
                  alt={flag.flagName}
                />
              </div>
            ))}
          </div>
          <img
            src={
              !item.image || imageError
                ? ""
                : item.image
            }
            alt={item.name}
            className="h-full w-32 object-cover"
            onError={handleImageError}
          />
        </div>
        <div className="flex flex-col flex-grow p-3">
          <div className="flex justify-between items-start">
            <h3 className="w-40 font-semibold text-primary text-lg truncate">
              {item.name}
            </h3>
            <Button
              variant="link"
              className="text-secondary font-bold text-sm p-0 mt-[-8px]"
              onClick={() => onEdit(item)}
            >
              {translate("Edit")}
            </Button>
          </div>
          {item.variation !== "" && (
            <div className="w-44 line-clamp-2">
              <p className="text-gray-600 text-sm mt-1 truncate">
                {item.sizeName},{item.variation}
              </p>
            </div>
          )}
          {item.variation === "" && (
            <div className="w-44 line-clamp-2">
              <p className="text-gray-600 text-sm mt-1 truncate">
                {item.sizeName}
              </p>
            </div>
          )}
          <div className="w-44 line-clamp-2">
            <p className="text-gray-600 text-sm mt-1 truncate">
              {item.remarks}
            </p>
          </div>

          <div className="mt-auto flex justify-between items-center">
            <span className="text-lg font-semibold text-primary">
              x {item.quantity || 1}
            </span>
            <p className="text-tertiary-foreground font-bold text-xl">
              RM {((item.price || 0) * (item.quantity || 1)).toFixed(2)}
            </p>
          </div>
        </div>
      </div>
      <div
        className="absolute inset-y-0 right-0 flex items-center justify-center bg-[#F53B49] w-[100px] transition-transform duration-300 ease-out"
        style={{
          transform: `translateX(${Math.min(100 + swipeOffset)}px)`,
        }}
        onClick={() => onRemove(index)}
      >
        <div className="flex flex-col items-center gap-1 cursor-pointer">
          <Trash2 className="text-white h-5 w-5" />
          <span className="text-white text-xs">{translate("Remove")}</span>
        </div>
      </div>
    </div>
  );
};

export default function Page() {
  const [showEnterNameDialog, setShowEnterNameDialog] = useState(false);
  const [showTimeUnavailableDialog, setShowTimeUnavailableDialog] =
    useState(false);
  const searchParams = useSearchParams();
  const promoCode = searchParams.get("promoCode");

  const [showPaymentSheet, setShowPaymentSheet] = useState(false);
  const { paymentMethod, setPaymentMethod } = useAppContext();
  const [selectedPaymentMethod, setSelectedPaymentMethod] = useState(
    paymentMethod || "Fiuu Pay",
  ); //

  const handlePaymentMethodSelect = (
    method: string,
    walletBalance?: number,
  ) => {
    console.log("Selected payment method:", method);
    if (walletBalance !== undefined) {
      console.log("Wallet balance:", walletBalance);
    }
    // You can add additional logic here if needed
  };
  const convertMillisecondsToMinutes = (milliseconds: number) => {
    // Convert to total minutes (ignore hours)
    const totalMinutes = Math.floor(milliseconds / (1000 * 60));

    return totalMinutes;
  };

  const {
    orderType,
    dateTimePickerRef,
    selectedDateTime,
    setSelectedDateTime,
    selectedDeliveryAddress,
    setSelectedDeliveryAddress,
    selectedPickupOutlet,
    setStoreId,
  } = useAppContext();

  const {
    cart,
    setCart,
    selectedVouchers,
    setSelectedVouchers,
    menuItemCodes,
    selectedDateDifference,
    setSelectedDateDifference,
  } = useAppContext();

  const { deliveryFee, setDeliveryFee, voucherAmount, setVoucherAmount } =
    useAppContext();

  const account = Cookies.get("accountId");
  const { resetAllAppContext, setSubmitOrderResponse } = useAppContext();

  const { phoneNumber } = useAppContext();
  const [totalItem, setTotalItem] = useState(0);
  const [sessionID, setSessionID] = useState<string | null>(null);

  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    {
      // Only enable the query when account is not null
      enabled: !!account,
    },
  );

  const profile = accData?.account;
  const [deliveryStoreId, setDeliveryStoreId] = useState("");
  const [deliveryOutlet, setDeliveryOutlet] =
    useState<DeliveryPickupOutlet | null>(null);

  const {
    selectedDeliveryOutlet,
    setSelectedDeliveryOutlet,
    setDeliveryDistance,
  } = useAppContext();

  let storeDt: Record<string, string> = {};
  try {
    // to get shop data from CartSheet when on click on date time picker
    const shopDataAttr = dateTimePickerRef?.current?.getAttribute("shop-data");
    storeDt = shopDataAttr ? JSON.parse(shopDataAttr) : {};
  } catch (error) {
    console.error("Error parsing shop-data:", error);
  }

  const [tempDate] = useState(0);
  const [activeTab, setActiveTab] = useState<TabType>("pickup");

  useEffect(() => {
    // Get current date and time
    const now = new Date();

    // const availableSlots = extractAvailableTimeSlots(selectedDeliveryOutlet?.storeDeliveryTimeSlot ?? "", tempDate)

    let day = 0;
    const timeSlot =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeDeliveryTimeSlot ?? ""
        : selectedPickupOutlet?.storePickupTimeSlot ?? "";
    const orderPeriod =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeTypeOrderPeriod ?? 0
        : selectedPickupOutlet?.storeTypeOrderPeriod ?? 0;
    const bufferPeriod =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeDeliveryEstimated ?? 0
        : selectedPickupOutlet?.storePickUpEstimated ?? 0;
    while (!isDayAvailable(timeSlot, day, bufferPeriod)) {
      day += 1;
      if (day >= orderPeriod) break;
    }
    const defaultDayStartTime = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).startTime;
    const defaultDayEndTime = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).endTime;
    const defaultDayAvailableSlots = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).availableSlots;

    // Parse store hours
    const [startHours, startMinutes] = defaultDayStartTime
      .split(":")
      .map(Number);
    const [endHours, endMinutes] = defaultDayEndTime.split(":").map(Number);
    const defaultDate = addDays(now, day);
    const todayStartTime = defaultDate;
    todayStartTime.setHours(startHours, startMinutes, 0, 0);

    const todayEndTime = new Date(now);
    todayEndTime.setHours(endHours, endMinutes, 0, 0);
    console.log("default end time", todayEndTime);
    let isAsap = false;
    let newDateTime = todayStartTime;

    if (now < todayStartTime) {
      // If before opening, set to today's start time
      newDateTime = todayStartTime;
    } else if (now > todayEndTime) {
      // If after closing, set to tomorrow's start time
      newDateTime = new Date(todayStartTime);
      newDateTime.setDate(newDateTime.getDate() + 1);
    } else {
      // During operating hours - set to current time and mark as ASAP
      newDateTime = now;
      isAsap = true;
    }
    setSelectedDateDifference(day);
    // Update the selected date time
    const isFromMenu =
      dateTimePickerRef.current?.getAttribute("from-menu") == "true"
        ? true
        : false;
    if (isFromMenu) {
      setSelectedDateTime(selectedDateTime);
    } else {
      setSelectedDateTime(newDateTime);
    }

    //Update temp time attribute
    if (dateTimePickerRef.current) {
      dateTimePickerRef.current.setAttribute(
        "data-temp-time",
        isAsap ? "asap" : "",
      );
      dateTimePickerRef.current.setAttribute(
        "data-selected-date",
        newDateTime.toISOString(),
      );
    }
  }, [activeTab]); //

  const timeSlotData = useMemo(() => {
    let slotData,
      storeEstimatedTime,
      storeInterval,
      intervalMins,
      operationStartTime;

    if (activeTab === "delivery") {
      slotData = extractAvailableTimeSlots(
        deliveryOutlet?.storeDeliveryTimeSlot ??
          selectedDeliveryOutlet?.storeDeliveryTimeSlot ??
          "",
        tempDate,
        selectedDeliveryOutlet?.storeDeliveryEstimated ?? 0,
      );
      storeEstimatedTime =
        Number(selectedDeliveryOutlet?.storeDeliveryEstimated) || 0;
      storeInterval =
        Number(selectedDeliveryOutlet?.storeDeliveryFirstInterval) || 0;
      intervalMins =
        Number(selectedDeliveryOutlet?.storeDeliveryInterval || selectedDeliveryOutlet?.storeTypeCustInterval_Mins);
      
      // operationStartTime = selectedDeliveryOutlet?.storeOperationStart ?? "";
      // const todayHours = getTodayStoreHours(
      //   selectedDeliveryOutlet as StoreHours
      // );

      // operationStartTime = todayHours?.startTime;

      operationStartTime = selectedDeliveryOutlet?.storeOperationStart ?? "";
    } else {
      slotData = extractAvailableTimeSlots(
        selectedPickupOutlet?.storePickupTimeSlot ?? "",
        tempDate,
        selectedPickupOutlet?.storeDeliveryEstimated ?? 0,
      );
      storeEstimatedTime = Number(storeDt.storePickUpEstimated) || 0;
      storeInterval = Number(storeDt.storePickUpFirstInterval) || 0;
      intervalMins = Number(storeDt.storePickUpInterval || storeDt.storeTypeCustInterval_Mins);

      operationStartTime = selectedPickupOutlet?.storeOperationStart ?? "";

      // const todayHours = getTodayStoreHours(selectedPickupOutlet as StoreHours);
      // operationStartTime = todayHours?.startTime;
    }

    return {
      startTime: slotData?.startTime || operationStartTime || "",
      endTime: slotData?.endTime || "",
      availableSlots: slotData?.availableSlots || [],
      storeEstimatedTime,
      storeInterval,
      intervalMins,
    };
  }, [
    activeTab,
    deliveryOutlet,
    selectedDeliveryOutlet,
    selectedPickupOutlet,
    tempDate,
    storeDt,
  ]);

  function formatDateTo12Hour(date: Date): string {
    let hours = date.getHours();
    const minutes = date.getMinutes();
    const ampm = hours >= 12 ? "PM" : "AM";
    hours = hours % 12;
    hours = hours ? hours : 12; // If hours is 0, make it 12
    const formattedHours = hours < 10 ? `0${hours}` : hours; // Add leading zero for single-digit hours
    const formattedMinutes = minutes < 10 ? `0${minutes}` : minutes; // Add leading zero for single-digit minutes
    return `${formattedHours}:${formattedMinutes} ${ampm}`;
  }
  // Get today's date
  const today = new Date();
  const now = new Date().getTime();

  // Parse the time string and set it to today's date
  const [hours, minutes] = timeSlotData.startTime.split(":").map(Number);

  const todayDlpuStartTime = new Date(
    today.getFullYear(),
    today.getMonth(),
    today.getDate(),
    hours,
    minutes,
    0,
    0,
  );

  // Calculate the buffer time (store start time - estimated time)
  const bufferTime =
    todayDlpuStartTime.getTime() - timeSlotData.storeEstimatedTime * 60 * 1000;

  // Check if current time has exceeded the buffer time
  const hasExceededBufferTime = now >= bufferTime;

  // Check if it's a future scheduled time
  const isFutureTime = selectedDateTime
    ? selectedDateTime.getTime() > new Date().getTime() &&
      selectedDateTime.getTime() > todayDlpuStartTime.getTime()
    : false;
  console.log("cart sheet selected datetime ", selectedDateTime);
  // Logic for displaying time
  const displayTime = (() => {
    if (isFutureTime && selectedDateTime) {
      // Show the scheduled future time
      return formatDateTo12Hour(selectedDateTime);
    } else if (hasExceededBufferTime) {
      // tempTime == "asap" ||
      // Once buffer time is exceeded, show ASAP
      return "ASAP";
    } else {
      return timeSlotData.startTime ?? "";
    }
  })();

  useEffect(() => {
    if (orderType === "delivery" && deliveryStoreId) {
      setStoreId(deliveryStoreId);
    } else if (orderType === "pickup" && selectedPickupOutlet?.id) {
      setStoreId(selectedPickupOutlet.id);
    }
  }, [orderType, deliveryStoreId, selectedPickupOutlet?.id]);

  useEffect(() => {
    // Get current date and time
    const now = new Date();

    // const availableSlots = extractAvailableTimeSlots(selectedDeliveryOutlet?.storeDeliveryTimeSlot ?? "", tempDate)

    let day = 0;
    const timeSlot =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeDeliveryTimeSlot ?? ""
        : selectedPickupOutlet?.storePickupTimeSlot ?? "";
    const orderPeriod =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeTypeOrderPeriod ?? 0
        : selectedPickupOutlet?.storeTypeOrderPeriod ?? 0;
    const bufferPeriod =
      orderType == "delivery"
        ? selectedDeliveryOutlet?.storeDeliveryEstimated ?? 0
        : selectedPickupOutlet?.storePickUpEstimated ?? 0;
    while (!isDayAvailable(timeSlot, day, bufferPeriod)) {
      day += 1;
      if (day >= orderPeriod) break;
    }
    const defaultDayStartTime = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).startTime;
    const defaultDayEndTime = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).endTime;
    const defaultDayAvailableSlots = extractAvailableTimeSlots(
      timeSlot,
      day,
      bufferPeriod,
    ).availableSlots;

    // Parse store hours
    const [startHours, startMinutes] = defaultDayStartTime
      .split(":")
      .map(Number);
    const [endHours, endMinutes] = defaultDayEndTime.split(":").map(Number);
    const defaultDate = addDays(now, day);
    const todayStartTime = defaultDate;
    todayStartTime.setHours(startHours, startMinutes, 0, 0);

    const todayEndTime = new Date(now);
    todayEndTime.setHours(endHours, endMinutes, 0, 0);
    console.log("default end time", todayEndTime);
    let isAsap = false;
    let newDateTime = todayStartTime;

    if (now < todayStartTime) {
      // If before opening, set to today's start time
      newDateTime = todayStartTime;
    } else if (now > todayEndTime) {
      // If after closing, set to tomorrow's start time
      newDateTime = new Date(todayStartTime);
      newDateTime.setDate(newDateTime.getDate() + 1);
    } else {
      // During operating hours - set to current time and mark as ASAP
      newDateTime = now;
      isAsap = true;
    }
    setSelectedDateDifference(day);
    // Update the selected date time
    const isFromMenu =
      dateTimePickerRef.current?.getAttribute("from-menu") == "true"
        ? true
        : false;
    if (isFromMenu) {
      setSelectedDateTime(selectedDateTime);
    } else {
      setSelectedDateTime(newDateTime);
    }

    //Update temp time attribute
    if (dateTimePickerRef.current) {
      dateTimePickerRef.current.setAttribute(
        "data-temp-time",
        isAsap ? "asap" : "",
      );
      dateTimePickerRef.current.setAttribute(
        "data-selected-date",
        newDateTime.toISOString(),
      );
    }
  }, [activeTab]); // Dependencies include activeTab

  const router = useRouter();
  const { translate } = useTranslation();
  const [selectedTime, setSelectedTime] = useState(new Date());
  const [swipeOffsets, setSwipeOffsets] = useState<Record<number, number>>({});
  const [cutlery, setCutlery] = useState<string>("N");
  const { setVoucherDiscount, storeId } = useAppContext();
  const [note, setNote] = useState("");
  const [orderData, setOrderData] = useState<OrderData>({
    serviceFee: 0,
    voucherDiscount: 0,
    deliveryFees: 1, // Default delivery fee is 5
    pointsEarned: 0,
    voucher: undefined,
  });
  const {
    data: storeTax,
    isLoading,
    isError,
  } = api.post.getStoreTax.useQuery(
    {
      storeID: storeId ?? "",
    },
    {
      enabled: !!storeId,
    },
  );
  const { returnUrl, setReturnUrl } = useAppContext();
  const { mutate: submitOrder, isPending } = api.post.submitOrder.useMutation({
    onSuccess: (data) => {
      if (data.response === "OK") {
        setCart([]);
        console.log("\n\n\ndata:", data);
        console.log(data.result.url);
        // Insert the order confirmation page into the browser history before
        // redirecting to the payment gateway
        if (data.result?.sessionID) {
          window.history.pushState(
            { fromCheckout: true },
            "",
            `/cart/confirmation/${data.result.sessionID}`,
          );
        }
        window.location.href = data.result.url;
      } else {
        toast.error(translate("ErrorPlacingOrder"));
      }
    },
    onError: (error) => {
      console.error("Error submitting order:", error);
      toast.error(translate("ErrorPlacingOrder"));
    },
  });

  const handleAddItems = () => {
    if (orderType === "pickup") {
      // router.push("/menu/pickup");
      router.push("/pickup"); // temporary change to this route
    } else if (orderType === "delivery") {
      router.push("/menu/delivery");
    } else {
      // router.push("/menu/pickup");
      router.push("/pickup"); // temporary change to this route
    }
  };
  const updateQuantity = (index: number, change: number) => {
    const updatedCart = cart.map((item, i) =>
      i === index
        ? { ...item, quantity: Math.max(1, (item.quantity || 1) + change) }
        : item,
    );
    setCart(updatedCart);
  };
  const [editingItem, setEditingItem] = useState<FoodItem | undefined>(
    undefined,
  );
  const [isEditSheetOpen, setIsEditSheetOpen] = useState(false);
  const handleEdit = (item: CartItem) => {
    setEditingItem(item);
    setIsEditSheetOpen(true);
  };

  const calculateGrandTotal = () => {
    const subtotal = calculateSubtotal();
    const serviceTax = calculateServiceTax(subtotal);

    // Calculate grand total by:
    // 1. Taking subtotal
    // 2. Adding service tax
    // 3. Subtracting voucher discount
    // 4. Adding delivery fee
    const total =
      subtotal +
      serviceTax -
      orderData.voucherDiscount +
      orderData.deliveryFees;

    // Ensure total doesn't go below 0
    return Math.max(0, total);
  };

  const handleRemove = (index: number) => {
    const updatedCart = cart.filter((_, i) => i !== index);
    setCart(updatedCart);
    setSwipeOffsets((prev) => {
      const newOffsets = { ...prev };
      delete newOffsets[index];
      return newOffsets;
    });
  };

  const calculateSubtotal = () => {
    return cart.reduce(
      (total, item) => total + (item.price || 0) * (item.quantity || 1),
      0,
    );
  };

  const calculateServiceTax = (subtotal: number) => {
    // Service tax should be calculated on the subtotal before any discounts
    const taxRate = (storeTax?.tax_1 || 0) / 100;
    // console.log(
    //   "sdbkajsbdkjasbdkjsabdkjsabdkjsabkjdbskdjbsakdbsakjbd",
    //   taxRate
    // );
    return subtotal * taxRate;
  };

  const [selectedWalletBalance, setSelectedWalletBalance] = useState<number>(0);

  const handleSelectPaymentMethod = (
    method: string,
    walletBalance?: number,
  ) => {
    console.log(method, "selected payment method");
    setSelectedPaymentMethod(method);
    setPaymentMethod(method);
    if (method === "Wallet" && walletBalance !== undefined) {
      setSelectedWalletBalance(walletBalance);
      console.log("Wallet balance:", walletBalance);
    } else {
      setSelectedWalletBalance(0);
    }
  };

  // const handleVoucherSelect = (
  //   voucherAmount: string,
  //   voucher?: StoreVoucher,
  // ) => {
  //   let newVoucherDiscount = 0;
  //   let newDeliveryFee = 3; // Reset to default

  //   if (voucherAmount === "Free Delivery") {
  //     newDeliveryFee = 0;
  //   } else if (voucherAmount.includes("RM")) {
  //     // Handle fixed amount discount
  //     const amount = parseFloat(
  //       voucherAmount.replace("RM", "").replace(" OFF", ""),
  //     );
  //     newVoucherDiscount = amount;
  //   } else if (voucherAmount.includes("%")) {
  //     // Handle percentage discount
  //     const percentage = parseFloat(voucherAmount.replace("% OFF", ""));
  //     newVoucherDiscount = (calculateSubtotal() * percentage) / 100;
  //   }

  //   // Update AppContext instead of local state
  //   setVoucherDiscount(newVoucherDiscount);
  //   setDeliveryFee(newDeliveryFee);

  //   setOrderData((prev) => ({
  //     ...prev,
  //     voucherDiscount: newVoucherDiscount,
  //     deliveryFees: newDeliveryFee,
  //     voucherType: voucherAmount,
  //     voucher: voucher,
  //   }));
  // };

  const handleVoucherSelect = (
    amount: number,
    voucher?: StoreVoucher,
    menuItemCodes?: string[],
    valueType?: string,
    maxCapped?: number,
  ) => {
    setOrderData((prev) => ({
      ...prev,
      voucherDiscount: amount,
      voucherType: voucher?.rewardCatalogue.catalogueCategory.type,
      deliveryFees: voucher?.deliveryFee ?? 0,
      voucher: voucher,
      valueTypea: valueType,
      menuItemCodes: menuItemCodes,
      maxCapped: maxCapped,
    }));
    // let newVoucherDiscount = 0;
    // let newDeliveryFee = 3; // Reset to default

    // if (amount === "Free Delivery") {
    //   newDeliveryFee = 0;
    // } else if (amount.includes("RM")) {
    //   // Handle fixed amount discount
    //   const amount = parseFloat(
    //     voucherAmount.replace("RM", "").replace(" OFF", ""),
    //   );
    //   newVoucherDiscount = amount;
    // } else if (voucherAmount.includes("%")) {
    //   // Handle percentage discount
    //   const percentage = parseFloat(voucherAmount.replace("% OFF", ""));
    //   newVoucherDiscount = (calculateSubtotal() * percentage) / 100;
    // }
    // // Update AppContext instead of local state
    // setVoucherDiscount(newVoucherDiscount);
    // setDeliveryFee(newDeliveryFee);

    // setOrderData((prev) => ({
    //   ...prev,
    //   voucherDiscount: newVoucherDiscount,
    //   deliveryFees: newDeliveryFee,
    //   voucherType: voucherAmount,
    //   voucher: voucher,
    // }));
  };

  const calculatePointsEarned = (grandTotal: number) => {
    // Assuming 1 point per RM 1 spent, rounded down
    return Math.floor(grandTotal);
  };

  const handlePlaceOrder = () => {
    try {
      // Validate if account empty, will navigate user to sign up page
      if (!account) {
        toast.error(translate("LoginToPlaceOrder"));
        router.push("../signup");
        return;
      }

      // Validate cart is not empty
      if (cart.length === 0) {
        toast.error(translate("CartEmpty"));
        return;
      }

      const subtotal = calculateSubtotal();
      const serviceTax = calculateServiceTax(subtotal);
      const grandTotal = calculateGrandTotal();

      // Format cart items to match the expected API structure
      const orderItems = cart.map((item) => ({
        menuGroup: item.category || "DEFAULT_CATEGORY",
        itemID: item.productCode,
        toppingList: "",
        toppingPrice: "0",
        itemQty: item.quantity.toString(),
        itemPrice: item.price.toFixed(2),
        totalPrice: (item.price * item.quantity).toFixed(2),
        sizeID: "5",
        specialInstruction: "",
        itemName: item.name,
      }));

      // Voucher items (if any)
      const voucherItems = orderData.voucherType
        ? [
            {
              menuGroup: "VOUCHER",
              itemID: orderData.voucher?.voucherDetailsId ?? "",
              itemQty: "1",
              itemPrice: orderData.voucherDiscount.toString(),
              sizeID: "0",
              specialInstruction: orderData.voucherType || "",
              itemName: orderData.voucherType || "",
            },
          ]
        : [];

      let sessionID;
      if (process.env.NEXT_PUBLIC_DEV_IP110 == "0") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV0";
      } else if (process.env.NEXT_PUBLIC_DEV_IP210 == "1") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV1";
      } else if (process.env.NEXT_PUBLIC_DEV_IP183 == "2") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV2";
      } else if (process.env.NEXT_PUBLIC_DEV_IP102 == "3") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV3";
      } else if (process.env.NEXT_PUBLIC_DEV_IP121 == "4") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV4";
      } else if (process.env.NEXT_PUBLIC_DEV_IP == "5") {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV5";
      } else {
        sessionID = `${activeTab.toUpperCase()}_${Date.now()}`;
      }

      const currentDate = new Date().toISOString().split("T")[0];
      console.log("Cutlery Status:", cutlery ? "Y" : "N");
      // Construct the order payload
      //storeId:11111
      const orderPayload = {
        session: {
          orderDate: currentDate,
          storeID: storeId ?? "",
          sessionID: sessionID,
          priceTier: "1",
          tableNo: "0",
          orderType: activeTab.toUpperCase(),
          userName: "CMG ADMIN",
          phoneNumber: "60183732306", // You might want to get this from user input or context
          userEmail: "",
          accID: "6720784bef58de63725cc198",
          pointsEarned:
            calculatePointsEarned(calculateGrandTotal()).toString() || "0",
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
          orderNote: note || "",
        },
        request: {
          items: orderItems,
        },
        serviceTax: {
          tax_1: serviceTax.toFixed(2),
          tax_2: "0", // If you have a second tax, add it here
        },
        total: {
          subTotal: subtotal.toFixed(2),
          grandTotal: grandTotal.toFixed(2),
        },
        delivery: {
          deliveryFees: orderData.deliveryFees.toFixed(2),
          deliveryTax: "0", // Add delivery tax if applicable
          dlpuDateTime: "",
        },
        cultery: {
          isCultery: cutlery, // Set "Y" when checked, "N" when unchecked
        },
        voucher: {
          voucherList: voucherItems,
        },
        addressInfo: {
          orderAddress: selectedDeliveryAddress?.address ?? "",
          orderPostcode: selectedDeliveryAddress?.postcode ?? "",
          orderLatitude: selectedDeliveryAddress?.lat?.toString() ?? "",
          orderLongitude: selectedDeliveryAddress?.lon?.toString() ?? "",
        },
      };
      console.log("Order Payload Cultery:", orderPayload.cultery);

      // Submit the order
      console.log("Submitting order with payload:", orderPayload);

      // submitOrder(orderPayload);
    } catch (error) {
      console.error("Error preparing order:", error);
      toast.error(translate("ErrorPlacingOrder"));
    }
  };

  const utils = api.useUtils();
  const { data: pickupStoreData } = api.get.getPickupStore.useQuery(
    { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    {
      enabled: orderType === "pickup",
    },
  );

  const { data: deliveryStoreData } = api.get.getDeliveryStore.useQuery(
    { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    {
      enabled: orderType === "delivery",
    },
  );

  const storeData =
    orderType === "pickup" ? pickupStoreData : deliveryStoreData;

  const shops = useMemo(
    () =>
      storeData?.store
        ?.filter((store) => store.storeStatus === "A" && (store.storeLat > 0 || store.storeLon > 0))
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
          
          const [endHours, endMinutes] = store.storeOperationEnd.split(":").map(Number);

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
            storeOperationStart: store.storeOperationStart,
            storeOperationEnd: store.storeOperationEnd,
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
            serviceHours: store.serviceHours
          };
        }) ?? [],
    [storeData],
  );
  const { data: configDelivery } = api.get.configDelivery.useQuery({
    brandID: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  });

  const configDeliveryDistance = Number(configDelivery?.required ?? "");
  const convertedConfigDelivery = configDeliveryDistance / 1000;

  useEffect(() => {
    // Debug logging for effect triggers
    console.log("Effect triggered with:", {
      shopsLength: shops.length,
      hasDeliveryAddress: !!selectedDeliveryAddress,
      orderType,
      activeTab,
      configDistance: convertedConfigDelivery,
    });

    // Early return if required data is missing
    if (!shops.length || !selectedDeliveryAddress) {
      console.log("Early return due to missing data");
      return;
    }

    const userPos = {
      lat: selectedDeliveryAddress?.lat || 0,
      lng: selectedDeliveryAddress?.lon || 0,
    };

    // Initialize with first shop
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
    let nearestShop = shops[0];
    let shortestDistance = calculateDistance(
      userPos.lat,
      userPos.lng,
      nearestShop.lat,
      nearestShop.lng,
    );

    // Find the nearest shop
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

    console.log("Calculated nearest shop:", {
      shopId: nearestShop.id,
      distance: shortestDistance,
      maxAllowedDistance: convertedConfigDelivery,
    });

    // Handle delivery radius check
    if (orderType === "delivery") {
      if (shortestDistance > convertedConfigDelivery) {
        console.log("Distance exceeded maximum allowed distance");
        toast.error(
          "No restaurants available for delivery to your location. Please select a different delivery address.",
          { id: "delivery-distance-error" },
        );
        // Clear all delivery-related state
        setStoreId("");
        setSelectedDeliveryAddress(null);
        router.push("/home/address");

        // return; // Exit early after clearing state
      } else {
        // Within delivery radius - set delivery outlet and store
        setDeliveryOutlet(nearestShop);
        setDeliveryStoreId(nearestShop.id);
        setDeliveryDistance(shortestDistance);
      }
    }

    // Always update selected delivery outlet regardless of order type
    const deliveryOutletData = {
      id: nearestShop.id,
      name: nearestShop.name,
      address: nearestShop.address,
      hours: nearestShop.hours,
      isOpen: nearestShop.isOpen,
      image: nearestShop.image,
      phone: nearestShop.phone,
      distance: `${shortestDistance.toFixed(2)} km`,
      lat: nearestShop.lat,
      lng: nearestShop.lng,
      storePickUpStart: nearestShop.storePickUpStart,
      storePickUpEnd: nearestShop.storePickUpEnd,
      storeDeliveryStart: nearestShop.storeDeliveryStart,
      storeDeliveryEnd: nearestShop.storeDeliveryEnd,
      storePickUpInterval: nearestShop.storePickUpInterval,
      storeDeliveryInterval: nearestShop.storeDeliveryInterval,
      storeTypeOrderPeriod: nearestShop.storeTypeOrderPeriod,
      storeTypeCustInterval_Mins: nearestShop.storeTypeCustInterval_Mins,
      storePickUpEstimated: nearestShop.storePickUpEstimated,
      storeDeliveryEstimated: nearestShop.storeDeliveryEstimated,
      storePickupTimeSlot: nearestShop.storePickupTimeSlot,
      storeDeliveryTimeSlot: nearestShop.storeDeliveryTimeSlot,
      storeOperationStart: nearestShop.storeOperationStart,
      storeOperationEnd: nearestShop.storeOperationEnd,
      storeWeekendMon: nearestShop.storeWeekendMon,
      storeWeekendTue: nearestShop.storeWeekendTue,
      storeWeekendWed: nearestShop.storeWeekendWed,
      storeWeekendThu: nearestShop.storeWeekendThu,
      storeWeekendFri: nearestShop.storeWeekendFri,
      storeWeekendSat: nearestShop.storeWeekendSat,
      storeWeekendSun: nearestShop.storeWeekendSun,
      storePriceTier: nearestShop.storePriceTier,
      storeDeliveryFirstInterval: nearestShop.storeDeliveryFirstInterval,
      storePickUpFirstInterval: nearestShop.storePickUpFirstInterval,
      serviceType: nearestShop.serviceType,
      serviceHours: nearestShop.serviceHours,
    };
    setSelectedDeliveryOutlet(deliveryOutletData);
  }, [
    shops,
    selectedDeliveryAddress,
    convertedConfigDelivery,
    orderType,
    activeTab,
    setSelectedDeliveryOutlet,
    setSelectedDeliveryAddress,
    setDeliveryOutlet,
    setDeliveryStoreId,
  ]);

  return (
    <div className="bg-white mx-auto text-primary h-screen w-full max-w-md flex flex-col">
      <header className="flex items-center justify-between p-4 bg-primary sticky top-0 z-50">
        <Button
          variant="default"
          className="w-8 h-8 p-0"
          onClick={() => {
            setReturnUrl("/cart");
            // router.push("/menu/pickup");
            router.push("/pickup"); // temporary change to this route
          }}
        >
          <img src="/images/LeftIcon.svg" alt="left" />
        </Button>
        <h1 className="flex-grow text-center text-xl font-semibold text-secondary">
          {translate("ConfirmOrder")}
        </h1>
        <div className="w-6" />
      </header>
      <div className="bg-white pt-2 max-w-full">
        <OrderTabs activeTab={activeTab} setActiveTab={setActiveTab} />
      </div>
      {/* Conditional rendering based on active tab */}
      {activeTab === "pickup" ? (
        <PickUpLocationContent />
      ) : (
        <>
          <div>
            <DeliveryOutletContent
              id={deliveryOutlet?.id ?? ""}
              name={deliveryOutlet?.name ?? ""}
              storetype={deliveryOutlet?.storetype ?? ""}
              address={deliveryOutlet?.address ?? ""}
              hours={deliveryOutlet?.hours ?? ""}
              isOpen={deliveryOutlet?.isOpen ?? false}
              image={deliveryOutlet?.image ?? ""}
              phone={deliveryOutlet?.phone ?? ""}
              lat={deliveryOutlet?.lat ?? 0}
              lng={deliveryOutlet?.lng ?? 0}
              storeDeliveryEstimated={
                deliveryOutlet?.storeDeliveryEstimated ?? 0
              }
              storePickUpEstimated={deliveryOutlet?.storePickUpEstimated ?? 0}
              storePickupTimeSlot={deliveryOutlet?.storePickupTimeSlot ?? ""}
              storeDeliveryTimeSlot={
                deliveryOutlet?.storeDeliveryTimeSlot ?? ""
              }
              storeOperationStart={deliveryOutlet?.storeOperationStart ?? ""}
              storeWeekendMon={deliveryOutlet?.storeWeekendMon ?? ""}
              storeWeekendTue={deliveryOutlet?.storeWeekendTue ?? ""}
              storeWeekendWed={deliveryOutlet?.storeWeekendWed ?? ""}
              storeWeekendThu={deliveryOutlet?.storeWeekendThu ?? ""}
              storeWeekendFri={deliveryOutlet?.storeWeekendFri ?? ""}
              storeWeekendSat={deliveryOutlet?.storeWeekendSat ?? ""}
              storeWeekendSun={deliveryOutlet?.storeWeekendSun ?? ""}
              storeDeliveryFirstInterval={deliveryOutlet?.storeDeliveryFirstInterval ?? 0}
              storePickUpFirstInterval={deliveryOutlet?.storePickUpFirstInterval ?? 0}
              serviceType={deliveryOutlet?.serviceType ?? ""}
            />
          </div>
          <div className="bg-gray-100 mt-3">
            <DeliveryLocationContent />
          </div>
        </>
      )}
      {/* Date & Time */}
      <div
        className="flex flex-row justify-between items-center bg-white py-4 px-6 mt-3"
        onClick={() => {
          if (activeTab === "delivery") {
            // delivery
            if (!deliveryOutlet) {
              toast.error(translate("SelectDeliveryOutlet"));
              return;
            }
            // pass delivery shop data to date time picker
            dateTimePickerRef.current?.setAttribute(
              "shop-data",
              JSON.stringify(deliveryOutlet),
            );
          } else {
            // pick up
            if (!selectedPickupOutlet) {
              toast.error(translate("SelectPickupOutlet"));
              return;
            }
            // pass outlet shop data to date time picker
            dateTimePickerRef.current?.setAttribute(
              "shop-data",
              JSON.stringify(selectedPickupOutlet),
            );
          }
          dateTimePickerRef.current?.click();
          // pass active tab to check whether current tab is pick up / delivery
          dateTimePickerRef.current?.setAttribute("active-tab", activeTab);
        }}
      >
        <div className="flex flex-col">
          <div className="flex items-center gap-2 mb-1">
            <img
              src="/images/OrderCalendar.png"
              alt="Calendar icon"
              className="w-6 h-6"
            />
            <span className="font-bold text-primary items-center text-lg my-1">
              {translate("DateTimeSelection")}
            </span>
          </div>
          <div
            className="text-tertiary-foreground font-medium text-base"
            style={{ wordSpacing: "0.2em" }}
          >
            {selectedDateTime &&
              (isFutureTime && selectedDateTime
                ? `${format(selectedDateTime, "EEE, do MMM")} ${displayTime}`
                : hasExceededBufferTime
                ? `${format(selectedDateTime, "EEE, do MMM")} ${translate(
                    "ASAP",
                  )}`
                : `${format(selectedDateTime, "EEE, do MMM")} ${
                    timeSlotData.startTime
                  }`)}
          </div>
        </div>
        <div className="flex justify-center items-center pl-3">
          <ChevronRight className="size-6 text-primary" />
        </div>
      </div>
      {/* Order Summary */}
      <div className="p-4 bg-white my-3">
        <div className="flex justify-between items-center m-4">
          <h2 className="text-lg font-bold text-primary">
            {translate("OrderSummary")}
          </h2>
          <Sheet>
            <SheetTrigger asChild>
              <Button
                variant={"link"}
                className="text-black text-sm font-bold"
                onClick={handleAddItems}
              >
                {translate("AddItems")}
              </Button>
            </SheetTrigger>
          </Sheet>
        </div>

        {/* Food Items */}
        {cart.map((item, index) => (
          <CartItemComponent
            key={index}
            item={item}
            index={index}
            onUpdateQuantity={(_, change) => updateQuantity(index, change)}
            onEdit={handleEdit}
            onRemove={() => handleRemove(index)}
            swipeOffset={swipeOffsets[index] || 0}
            setSwipeOffset={(index, offset) =>
              setSwipeOffsets((prev) => ({ ...prev, [index]: offset }))
            }
          />
        ))}
      </div>
      {/* Add MenuItemDetails component */}
      <EditMenuItemDetails
        isOpen={isEditSheetOpen}
        onOpenChange={setIsEditSheetOpen}
        item={editingItem}
      />
      <div className="bg-transparent">
        {/* Cutlery Toggle */}
        <div className="flex flex-row justify-between items-center bg-white py-5 px-6">
          <div>
            <h2 className="font-bold text-primary text-lg">
              {translate("Cutlery")}
            </h2>
            <p className="text-base font-normal text-primary">
              {translate("CutleryNoDesc")}
            </p>
          </div>
          <SwitchCart
            checked={cutlery === "Y"} // Convert to boolean for switch
            onCheckedChange={(checked) => {
              setCutlery(checked ? "Y" : "N"); // Set "Y" or "N" based on checked state
            }}
          />
        </div>

        {/* Note */}
        <div className="flex flex-row justify-between items-center bg-white py-5 px-6 mt-3">
          <div className="flex flex-col flex-grow">
            <div className="flex items-center gap-2 mb-1">
              <img
                src="/images/CartVoucher.png"
                alt="Note icon"
                className="w-6 h-6 mr-1"
              />
              <span className="font-bold text-lg text-primary my-1">
                {translate("Note")}
              </span>
            </div>
            <div>
              <input
                type="text"
                name="noteTitle"
                className="w-full p-2.5 border border-gray-200 rounded-lg focus:outline-none focus:border-[#C69749] text-[#003828] bg-gray-100"
                placeholder={translate("PH_Note")}
                maxLength={150}
                onChange={(e) => setNote(e.target.value)}
                value={note}
              />
            </div>
          </div>
        </div>

        {/* Select Voucher */}
        <VoucherSheet
          promoCode={promoCode ?? null}
          onVoucherSelect={handleVoucherSelect}
          subtotal={calculateSubtotal()}
        />

        {/* Update the payment method div to open the sheet when clicked */}
        <div
          onClick={() => {
            const subtotal = calculateSubtotal();
            const serviceTax = calculateServiceTax(subtotal);
            const grandTotal = calculateGrandTotal();

            // Format cart items to match the expected API structure
            const orderItems = cart.map((item, index) => ({
              menuGroup: item.category || "DEFAULT_CATEGORY",
              itemID: item.productCode,
              toppingList: "",
              toppingPrice: "0",
              itemQty: item.quantity.toString(),
              itemPrice: item.price.toString(),
              totalPrice: (item.price * item.quantity).toFixed(2),
              sizeID: item.sizeID,
              specialInstruction: item.remarks ?? "",
              itemName: item.name,
              promoID: "",
              promoDetailID: "",
            }));

            // Voucher items (if any)
            const voucherItems = orderData.voucherType
              ? [
                  {
                    menuGroup: "VOUCHER",
                    itemID: orderData.voucher?.voucherDetailsId ?? "",
                    itemQty: "1",
                    itemPrice: orderData.voucherDiscount.toString(),
                    sizeID: "0",
                    specialInstruction: orderData.voucherType || "",
                    itemName: orderData.voucherType || "",
                  },
                ]
              : [];

            let sessionID;
            if (process.env.NEXT_PUBLIC_DEV_IP110 == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV0";
            } else if (process.env.NEXT_PUBLIC_DEV_IP183 == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV1";
            } else if (process.env.NEXT_PUBLIC_DEV_IP102 == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV2";
            } else if (process.env.NEXT_PUBLIC_DEV_IP121 == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV3";
            } else if (process.env.NEXT_PUBLIC_DEV_IP171 == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV4";
            } else if (process.env.NEXT_PUBLIC_DEV_IP == "true") {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}` + "_DEV5";
            } else {
              sessionID = `${activeTab.toUpperCase()}_${Date.now()}`;
            }

            //  const currentDate = new Date().toISOString().replace("T", " ").slice(0, 23);
            const formattedDateTime = format(new Date(), "yyyy-MM-dd HH:mm:ss");
            let estimatedDeliveryPickUpTime = "";

            const currentTime = new Date();
            let name = "";
            let newOrderType = "";
            let differentTime = 0;

            differentTime =
              (selectedDateTime?.getTime() ?? 0) - currentTime.getTime();
            const formattedTime = convertMillisecondsToMinutes(differentTime);

            const storeDeliveryEstimatedTime =
              deliveryOutlet?.storeDeliveryEstimated ?? 0;

            const storePickupEstimatedTime =
              selectedDeliveryOutlet?.storePickUpEstimated ?? 0;

            if (activeTab === "pickup") {
              if (!profile?.accName) {
                setShowEnterNameDialog(true);
                return;
              }
              name = profile?.accName ?? "User";

              // if (
              //   // selectedDateTime &&
              //   // selectedDateTime.getTime() >= new Date().getTime()
              //   tempTime !== "asap"
              // ) {
              //   if (formattedTime < storePickupEstimatedTime) {
              //     setShowTimeUnavailableDialog(true);
              //     return;
              //   }

              //   estimatedDeliveryPickUpTime = format(
              //     selectedDateTime,
              //     "yyyy-MM-dd HH:mm:ss",
              //   );

              //   newOrderType = "PICKUP TIMED";
              // } else {
              //   estimatedDeliveryPickUpTime = format(
              //     currentTime,
              //     "yyyy-MM-dd HH:mm:ss",
              //   );

              //   newOrderType = "PICKUP NOW";
              if (isFutureTime && selectedDateTime) {
                if (formattedTime < storePickupEstimatedTime) {
                  setShowTimeUnavailableDialog(true);
                  return;
                }

                estimatedDeliveryPickUpTime = format(
                  selectedDateTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "PICKUP TIMED";
              } else if (hasExceededBufferTime) {
                if (displayTime === "") {
                  return toast.error(translate("SelectNewTime"));
                }
                estimatedDeliveryPickUpTime = format(
                  currentTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "PICKUP NOW";
              }
              // else if (wayBeforeStartTime && !isFutureTime && !hasPastStartTime) {
              //   estimatedDeliveryPickUpTime = format(
              //     todayDlpuStartTime,
              //     "yyyy-MM-dd HH:mm:ss",
              //   );

              //   newOrderType = "PICKUP TIMED";
              // }
              else {
                if (displayTime === "") {
                  return toast.error(translate("SelectNewTime"));
                }
                estimatedDeliveryPickUpTime = format(
                  currentTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "PICKUP NOW";
              }
            } else {
              if (!selectedDeliveryAddress) {
                return toast.error(translate("DeliveryAddressEmpty"));
              }
              name = selectedDeliveryAddress?.person;

              if (isFutureTime && selectedDateTime) {
                if (formattedTime < storeDeliveryEstimatedTime) {
                  setShowTimeUnavailableDialog(true);
                  return;
                }

                estimatedDeliveryPickUpTime = format(
                  selectedDateTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "DELIVERY TIMED";
                // }
                // else if (wayBeforeStartTime && !isFutureTime && !hasPastStartTime) {
                //   estimatedDeliveryPickUpTime = format(
                //     todayDlpuStartTime,
                //     "yyyy-MM-dd HH:mm:ss",
                //   );

                //   newOrderType = "DELIVERY TIMED";
              } else if (hasExceededBufferTime) {
                if (displayTime === "") {
                  return toast.error(translate("SelectNewTime"));
                }
                estimatedDeliveryPickUpTime = format(
                  currentTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "DELIVERY NOW";
              } else {
                if (formattedTime < storeDeliveryEstimatedTime) {
                  setShowTimeUnavailableDialog(true);
                  return;
                }

                estimatedDeliveryPickUpTime = format(
                  selectedDateTime ?? currentTime,
                  "yyyy-MM-dd HH:mm:ss",
                );

                newOrderType = "DELIVERY TIMED";
              }
            }

            const orderPayload = {
              session: {
                orderDate: formattedDateTime,
                storeID:
                  orderType === "delivery"
                    ? deliveryStoreId
                    : selectedPickupOutlet?.id ?? "",
                sessionID: sessionID,
                orderType: newOrderType, // activeTab.toUpperCase(),
                userName: name,
                phoneNumber: phoneNumber ?? "", // You might want to get this from user input or context
                userEmail: profile?.acc_email ?? "",
                accID: account ?? "",
                storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
                orderNote: note || "",
              },
              request: {
                items: orderItems,
              },
              serviceTax: {
                tax_1: serviceTax.toFixed(2),
                tax_2: "0", // If you have a second tax, add it here
              },
              total: {
                subTotal: parseFloat(subtotal.toFixed(2)),
                grandTotal: parseFloat(grandTotal.toFixed(2)),
              },
              delivery: {
                deliveryFees: parseFloat(deliveryFee.toFixed(2)),
                deliveryTax: 0,
                dlpuDateTime: estimatedDeliveryPickUpTime, // Add delivery tax if applicable
              },
              cultery: {
                isCultery: cutlery, // Set "Y" when checked, "N" when unchecked
              },
              voucher: {
                voucherList: selectedVouchers ?? [],
              },
              addressInfo: {
                orderAddress: selectedDeliveryAddress?.address ?? "",
                orderPostcode: selectedDeliveryAddress?.postcode ?? "",
                orderLatitude: selectedDeliveryAddress?.lat?.toString() ?? "",
                orderLongitude: selectedDeliveryAddress?.lon?.toString() ?? "",
              },
              payment: {
                payment: {
                  paymentType: "MP-WALLET",
                },
              },
            };
            sessionStorage.setItem(
              "orderPayload",
              JSON.stringify(orderPayload),
            );
            setShowPaymentSheet(true);
          }}
        ></div>

        {/* Payment Method */}
        <div
          className="flex flex-row justify-between items-center bg-white py-5 px-6 mt-3 cursor-pointer"
          onClick={() => setShowPaymentSheet(true)}
        >
          <div className="flex items-center">
            <img
              src="/images/CartCoinBag.png"
              alt="Payment icon"
              className="w-6 h-6 mr-4"
            />
            <div className="flex flex-col">
              <span className="font-bold text-lg text-primary">
                {translate("PaymentMethod")}
              </span>
              <span className="text-tertiary-foreground text-base">
                {paymentMethod ?? "Fiuu Pay"}
              </span>
            </div>
          </div>
          <div className="flex items-center">
            <ChevronRight className="text-primary" />
          </div>
        </div>

        {/* Order Details */}
        <div className="flex flex-col bg-white py-4 px-6 mt-3 text-primary">
          <div className="space-y-2 text-base">
            <div className="flex justify-between">
              <span>{translate("Subtotal")} (incl. SST)</span>
              <span>RM {calculateSubtotal().toFixed(2)}</span>
            </div>
            <div className="flex justify-between">
              <span>SST @ {storeTax?.tax_1}%</span>
              <span>
                RM {calculateServiceTax(calculateSubtotal()).toFixed(2)}
              </span>
            </div>
            <div className="flex justify-between">
              <span>{translate("Discount")}</span>
              <span>- RM {orderData.voucherDiscount.toFixed(2)}</span>
            </div>
            <div className="flex justify-between">
              <span>{translate("DeliveryFee")}</span>
              <span>RM {orderData.deliveryFees.toFixed(2)}</span>
            </div>
          </div>

          {/* Total */}
          <div className="flex justify-between items-center mt-4 pt-4 border-t font-semibold text-xl">
            <span>{translate("GrandTotal")}</span>
            <span>RM {calculateGrandTotal().toFixed(2)}</span>
          </div>
          <div className="text-green-600 mt-2 flex flex-row justify-between">
            <p className="text-primary text-base">
              {translate("PointsEarned")}
            </p>
            <span className="font-bold text-xl">
              +{calculatePointsEarned(calculateGrandTotal())}
            </span>
          </div>
          {/* Checkout Button */}
          <div className="flex justify-center items-end pb-6 mt-8 flex-grow">
            <Button
              className="w-full h-14 mt-6 rounded-full text-primary bg-secondary border border-secondary"
              onClick={handlePlaceOrder}
              disabled={isPending || cart.length === 0 || !selectedDateTime}
            >
              {isPending ? translate("PlacingOrder") : translate("PlaceOrder")}
            </Button>
          </div>
        </div>
      </div>
      {/* <div style={{ display: "none" }}>
        <DateTimePicker
          value={selectedTime}
          onChange={(value) => {
            setSelectedTime(value);
            setSelectedDateTime(value);
          }}
        />
      </div> */}
    </div>
  );
}

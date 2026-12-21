/* eslint-disable @typescript-eslint/no-floating-promises */
"use client";
import React, { useEffect, useState, useRef, useCallback } from "react";
import styles from "@/app/styles/Order.module.css";
import { api } from "@/trpc/react";
import { useParams, useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
// import EmailReceipt from "@/app/history/EmailReceipt";
import { useAppContext } from "@/app/context/AppContext";
import { type MenuItemProps } from "@/models/menuItemModel";
import { useTheme } from "@/app/context/ThemeContext";
import { PickupOrDelivery } from "@/app/home/PickupOrDelivery";
import { toast } from "sonner";
import { ChevronLeft, InfoIcon, PhoneIcon, Info, Clock } from "lucide-react";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/ui/collapsible";
import ErrorPage from "@/components/layout/ErrorPage";
import { format, sub } from "date-fns";
import Cookies from "js-cookie";
import { DateTimePicker } from "@/app/menu/DateTimePicker";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { TranslationKey } from "@/app/context/LanguageContext/LanguageLabel";
import { useSearchParams } from "next/navigation";
import { v4 as uuid } from "uuid";

import LoadingAnimation from "@/components/loadingAnimation";
import { PWAInstallBanner } from "@/components/ui/PWAInstallBanner";
import { Toast } from "@/components/ui/toast";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import SelectOutletSheet from "@/app/home/SelectOutletSheet";

interface Coordinates {
  lat: number;
  lng: number;
}

interface ReorderListResponse {
  reorderList: ReorderItem[];
}

type OrderSummaryResponse = {
  displayID: string;
  orderID: string;
  sessionID: string;
  date: string;
  time: string;
  scheduledTime: string;
  status: string;
  restaurant: string;
  restaurantAddr: string;
  storeInfo: {
    storeLat: number;
    storeLon: number;
    storeID: string;
    storePhoneNo: string;
  };
  opsStart: string;
  opsEnd: string;
  items: GetOrderItem[];
  imageDisplay: string;
  subtotal: string;
  serviceTax: string;
  customerName: string;
  customerContact: string;
  customerEmail: string;
  // specialInstruction: string;
  // variantInformation: string;
  vouchers: Array<{
    voucherAmount: string;
    voucherID: string;
    voucherName: string;
  }>;
  discounts: Array<{
    discountAmount: string;
    discountID: string;
    discountName: string;
  }>;
  deliveries: Array<{
    deliveryFees: string;
    deliveryAddr: string;
    deliveryLat: number;
    deliveryLon: number;
    dlDate: string;
    dlTime: string;
    puDate: string;
    puTime: string;
  }>;
  grandTotal: string;
  pointsEarned: number;
  orderStatus: string;
  payment: Array<{
    paymentTime: string;
    paymentMethod: string;
    paymentState: string;
  }>;
  orderRemarks: string;
  orderType: string;
  isRating: boolean;
  ratingEligibility?: {
    canRate: boolean;
    hasRated: boolean;
    ratedAt: string | null;
    daysRemainingToRate: number | null;
    message: string;
  };
  eInvoiceUrl: string | null;
  isCultery: string;
  roundingApplicable: string;
  roundingAdjustment: string;
  isBulkOrder: boolean;
};

interface ReorderItem {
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
}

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

type ItemPackaging = {
  id: string;
  productCode: string;
  sizeID: string;
  menuGroup: string;
  unitPrice: number;
  toppingPrice: number;
  toppingNames?: string;
  quantity: number;
  itemProductCode: string;
  remarks: string;
  sizeName: string;
  name: string;
  packagingSizeID: string;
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

type DeliveryOrderStatus =
  | "Submitted"
  | "Preparing"
  | "DriverPicked"
  | "Delivered";
type PickupOrderStatus = "Submitted" | "InProgress" | "ReadyForPickup";

const DELIVERY_STEPS = [
  {
    id: 1,
    label: "Submitted",
    defaultImage: "/images/GrayDoc.svg",
    completedImage: "/images/YellowDoc.svg",
  },
  {
    id: 2,
    label: "Driver Found",
    defaultImage: "/images/GrayMotor.svg",
    completedImage: "/images/YellowMotor.png",
  },
  {
    id: 3,
    label: "Preparing",
    defaultImage: "/images/GrayPot.svg",
    completedImage: "/images/YellowPot.svg",
  },
  {
    id: 4,
    label: "DriverPicked",
    defaultImage: "/images/GrayMotor.svg",
    completedImage: "/images/YellowMotor.png",
  },
  {
    id: 5,
    label: "Delivered",
    defaultImage: "/images/GrayTick.svg",
    completedImage: "/images/YellowTick.svg",
  },
];

const PICKUP_STEPS = [
  {
    id: 1,
    label: "Submitted",
    defaultImage: "/images/GrayDoc.svg",
    completedImage: "/images/YellowDoc.svg",
  },
  {
    id: 2,
    label: "InProgress",
    defaultImage: "/images/GrayPot.svg",
    completedImage: "/images/YellowPot.svg",
  },
  {
    id: 3,
    label: "ReadyForPickup",
    defaultImage: "/images/GrayTick.svg",
    completedImage: "/images/YellowTick.svg",
  },
];

const DL_STATUS_MAP = {
  Submitted: 1,
  Preparing: 2,
  DriverPicked: 3,
  Delivered: 4,

  OP: 0,
  ALLOCATING: 1, //allocating rider
  PENDING_PICKUP: 2, //rider found
  FL: 1, //failed to submit order to store
  PS: 1, // rider found but order not sent to the store yet
  ML: 2, //preparing
  PICKING_UP: 3,
  PENDING_DROP_OFF: 4,
  IN_DELIVERY: 4, // DELIVERING
  COMPLETED: 5, // COMPLETED
  CANCELLED: 6,
};

const PK_STATUS_MAP = {
  Submitted: 1,
  InProgress: 2,
  ReadyForPickup: 3,

  SO: 0, //sending order
  FL: 1, //failed to submit order to store
  PS: 1,
  OP: 1, // ORDERPLACED
  ML: 2, // PREPARING
  IO: 2, // COOKING
  PK: 3, // PACKING
  DL: 3, // READY TO PICK UP
  CP: 3, //completed
  CL: 4,
};

type Step = {
  id: number;
  label: string;
  defaultImage: string;
  completedImage: string;
};

type ProgressBarProps = {
  steps: Step[];
  currentProgress: number;
  orderType?: string;
};

type GetOrderItem = {
  itemCategory: string;
  itemDesc: string;
  groupID: string;
  groupName: string;
  itemID: string;
  itemImage: string;
  itemKey: string;
  name: string;
  price: number;
  itemCode: string;
  itemQuantity: number;
  sizeID: string;
  sizeName: string;
  tierNo: number;
  itemType: string;
  remarks: string;
  productGroupName: string;
  value: string;
  rating: string;
  itemSize: string;
  id: string;
  productCode: string;
  category: string;
  quantity: number;
  desc: string;
  image: string;
  type: string;
  itemIDSub: string;
  toppings: string;
  toppingNames: string;
  toppingsPrice: number;
  totalPrice: number;
  sequence?: number;
  meal: {
    itemID: string;
    itemIDSub: string;
    name: string;
    toppings: string;
    toppingNames: string;
    toppingsPrice: number;
    totalPrice: number;
    itemQuantity: number;
  } | null;
};

type OrderSummary = {
  orderID: string;
  sessionID: string;
  date: string;
  time: string;
  scheduledTime: string;
  status: string;
  restaurant: string;
  restaurantAddr: string;
  storeInfo: {
    storeLat: number;
    storeLon: number;
    storeID: string;
    storePhoneNo: number;
  };
  opsStart: string;
  opsEnd: string;
  items: GetOrderItem[];
  imageDisplay: string;
  subtotal: string;
  serviceTax: string;
  customerName: string;
  customerContact: string;
  customerEmail: string;
  // specialInstruction: string;
  // variantInformation: string;
  vouchers: Array<{
    voucherAmount: string;
    voucherID: string;
    voucherName: string;
  }>;
  discounts: Array<{
    discountAmount: string;
    discountID: string;
    discountName: string;
  }>;
  deliveries: Array<{
    deliveryFees: string;
    deliveryAddr: string;
    deliveryLat: number;
    deliveryLon: number;
    dlDate: string;
    dlTime: string;
    puDate: string;
    puTime: string;
  }>;
  grandTotal: string;
  pointsEarned: number;
  orderStatus: string;
  payment: Array<{
    paymentTime: string;
    paymentMethod: string;
    paymentState: string;
  }>;
  orderRemarks: string;
  orderType: string;
  isRating: boolean;
};

type OrderSummaryProps = {
  sessionId: string;
};

const OrderSummary: React.FC<OrderSummaryProps> = ({ sessionId }) => {
  const router = useRouter();
  const { translate } = useTranslation();
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const {
    orderType,
    setOrderType,
    setSelectedDeliveryAddress,
    setSelectedPickupOutlet,
    setSelectedDateTime,
    setStoreId,
    setItemPackaging,
    setOrderTypeMenuPricing,
    setCart,
    selectedDateTime,
    setSelectedVouchers,
  } = useAppContext();
  const theme = useTheme();
  // const { voucherDiscount, deliveryFee } = useAppContext();
  const [isOpen, setIsOpen] = useState(false);
  const [isExpanded, setExpand] = useState(false);
  const account = Cookies.get("accountId");
  const [selectedTime, setSelectedTime] = useState(new Date());
  const [isOrderDone, setIsOrderDone] = useState(false);
  const [distance, setDistance] = useState(0);
  const [isReording, setIsReording] = useState(false);
  const [showPwaAfterFirstPayment, setShowPwaAfterFirstPayment] =
    useState(false);
  const [isSelectStoreDialogOpen, setIsSelectStoreDialogOpen] = useState(false);
  const [isSelectTimeDialogOpen, setIsSelectTimeDialogOpen] = useState(false);
  const [isSelectOutletOpen, setIsSelectOutletOpen] = useState(false);
  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [pendingReorderOrder, setPendingReorderOrder] =
    useState<OrderSummaryResponse | null>(null);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [storeName, setStoreName] = useState("");
  const utils = api.useUtils();
  const isReorderClickLockRef = useRef(false);
  const isReorderingRef = useRef(false);

  const {
    data: orderDetails,
    isLoading,
    error,
  } = api.post.getOrderSummary.useQuery(
    {
      sessionID: sessionId ?? "",
    },
    {
      refetchInterval: 30000,
    },
  );

  const { data: orderHistory } = api.post.getOrderList.useQuery(
    {
      accountID: account ?? "",
      orderType: "",
      orderStatus: "HISTORY",
      page: 1,
      pageSize: 10,
    },
    {
      enabled: !!account,
      staleTime: 30000,
    },
  );

  const eInvoiceUrl =
    orderDetails?.eInvoiceUrl ??
    orderHistory?.orderList.find((order) => order.sessionID === sessionId)
      ?.eInvoiceUrl ??
    null;

  const { refetch } = api.post.getReorder.useQuery<ReorderListResponse>(
    {
      sessionID: sessionId ?? "",
      storeId: orderDetails?.storeInfo?.storeID ?? "",
      orderDateTime: selectedDateTime
        ? new Date(selectedDateTime).toISOString()
        : new Date().toISOString(),
    },
    {
      enabled: false,
    },
  );

  const { data: paymentRequest } = api.get.getPaymentRequest.useQuery({
    sessionId: sessionId ?? "",
  });

  const paymentRequestUrl = paymentRequest?.paymentRequest ?? "";
  console.log("url", paymentRequestUrl);
  console.log("sessionID copy", sessionId);

  const { data: paymentStatus } = api.get.getPaymentStatus.useQuery({
    sessionId: sessionId ?? "",
  });

  const paymentSuccess = paymentStatus?.paymentStatus.status === "success";

  const { data: orderStatus, isLoading: isOrderStatusLoading } =
    api.get.getOrderStatus.useQuery(
      { sessionId: sessionId ?? "" },
      { refetchInterval: 10000 },
    );


  const { data: storeData, refetch: refetchStores } =
    api.get.getStoresNew.useQuery(
      { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
      { enabled: false },
    );

  console.log("orderDetails", orderDetails);

  useEffect(() => {
    const run = async () => {
      if (!orderDetails?.storeInfo) return;

      const storeLocation = {
        lat: orderDetails.storeInfo.storeLat,
        lng: orderDetails.storeInfo.storeLon,
      };

      try {
        const d = await getDistanceToStore(storeLocation);
        setDistance(d);
      } catch (error) {
        console.error("Failed to get distance:", error);
      }
    };

    run();
  }, [orderDetails?.storeInfo]);

  useEffect(() => {
    if (!paymentSuccess) return;

    const shouldShowPwa =
      sessionStorage.getItem("showPwaAfterFirstPayment") === "true";
    if (shouldShowPwa) {
      sessionStorage.removeItem("showPwaAfterFirstPayment");
      setShowPwaAfterFirstPayment(true);
    }
  }, [paymentSuccess]);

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

  if (isLoading || isOrderStatusLoading) {
    return <LoadingAnimation />;
  }

  if (error) {
    return (
      <div className="flex items-center justify-center min-h-screen">
        <div className="text-red-500">
          <ErrorPage
            type={"something-went-wrong"}
            onRetry={() => router.back()}
          />
        </div>
      </div>
    );
  }

  if (!orderDetails) {
    return (
      <div className="flex items-center justify-center min-h-screen">
        <div className="text-lg">{translate("NoOrderFound")}</div>
      </div>
    );
  }

  const typeOfOrder = orderDetails?.orderType
    ?.toUpperCase()
    .startsWith("PICKUP")
    ? "PICKUP"
    : orderDetails?.orderType?.toUpperCase().startsWith("DELIVERY")
      ? "DELIVERY"
      : orderDetails?.orderType; // Provide a fallback for `null` or `undefined`

  // const steps = typeOfOrder === "PICKUP" ? PICKUP_STEPS : DELIVERY_STEPS;
  const currentProgress =
    typeOfOrder === "PICKUP"
      ? PK_STATUS_MAP[orderStatus?.orderStatus as PickupOrderStatus] || 0
      : DL_STATUS_MAP[orderStatus?.orderStatus as DeliveryOrderStatus] || 0; //orderDetails?.orderStatus

  // const cStepp = CANCELLED_STEPS;
  // const cancelprogress =
  //   ORDER_CANCELLED_MAP[orderStatus?.orderStatus as CancelStatus];

  //determine whether it is last step to render the receipt
  const totalSteps =
    typeOfOrder === "PICKUP" ? PICKUP_STEPS.length : DELIVERY_STEPS.length;
  console.log(totalSteps, currentProgress, "Lorenzo");
  const lastStep = currentProgress === totalSteps;

  //helper function to format phone number
  // const formatPhoneNumber = (phoneNumber: string) => {
  //   if (!phoneNumber || phoneNumber.length < 10) {
  //     throw new Error("Invalid phone number");
  //   }

  //   const countryCode = phoneNumber.slice(0, 2); // "+60"
  //   const prefix = phoneNumber.slice(2, 4); // "11" for 6011, "14" otherwise
  //   const middle = phoneNumber.slice(4, -4); // "9669" or "966"
  //   const last = phoneNumber.slice(-4); // "3173"

  //   return `(+${countryCode}) ${prefix}-${middle}-${last}`;
  // };

  // const formattedContact = formatPhoneNumber(orderDetails.customerContact);

  // Helper function to format the date
  const getOrderIdParts = (orderId: string) => {
    const idx = orderId.indexOf("-");
    if (idx === -1) return null;
    return {
      prefix: orderId.slice(0, idx + 1),
      number: orderId.slice(idx + 1),
    };
  };

  const formatDate = (dateString: string): string => {
    if (!dateString) {
      return "-";
    }

    const date = new Date(dateString);

    const days = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
    const dayName = days[date.getDay()];
    const dayy = date.getDate();

    const suffix =
      dayy % 10 === 1 && dayy !== 11
        ? "st"
        : dayy % 10 === 2 && dayy !== 12
          ? "nd"
          : dayy % 10 === 3 && dayy !== 13
            ? "rd"
            : "th";

    // Format the date
    const day = date.getDate().toString(); // Add leading zero if needed
    const month = date.toLocaleString("en-US", { month: "short" }); // Get abbreviated month

    return `${dayName}, ${day}${suffix} ${month}`;
  };

  const formatTime = (timeString: string) => {
    console.log("timeString", timeString);

    if (!timeString) {
      throw new Error("Invalid. formatScheduledDate.");
    }

    const [hours, minutes] = timeString.split(":").map(Number);

    if (isNaN(hours) || isNaN(minutes)) {
      return "-";
    }

    const isPM = hours >= 12;

    const formattedHours = hours % 12 === 0 ? 12 : hours % 12;
    const formattedMinutes = minutes.toString().padStart(2, "0");
    const meridian = isPM ? "pm" : "am";

    return `${formattedHours}:${formattedMinutes}${meridian}`;
  };

  const formatOrderTypeLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In";
    if (prefix === "PICKUP") return "To Go";
    return prefix ?? "";
  };

  const isTimedOrder = (orderType?: string) =>
    orderType?.trim().toUpperCase().endsWith("TIMED") ?? false;

  const getOrderTypeAtLabel = (orderType?: string) => {
    const prefix = orderType?.trim().split(/\s+/)[0]?.toUpperCase();
    if (prefix === "EATIN") return "Eat In At";
    if (prefix === "PICKUP") return "To Go At";
    return "Order At";
  };

  const formattedTime = formatTime(
    orderDetails.deliveries[0].puTime !== ""
      ? orderDetails.deliveries[0].puTime
      : orderDetails.deliveries[0].dlTime,
  );

  const formatScheduledDate = (dateString: string): string => {
    if (!dateString) {
      throw new Error("Invalid. formatScheduledDate.");
    }

    // Ensure trimming of spaces
    dateString = dateString.trim();

    // Check if format is correct
    if (!/^\d{4}-\d{2}-\d{2}$/.test(dateString)) {
      throw new Error("Invalid date format in formatScheduledDate.");
    }

    // Convert YYYY-MM-DD to YYYY/MM/DD to avoid parsing issues
    const date = new Date(dateString.replace(/-/g, "/"));

    if (isNaN(date.getTime())) {
      throw new Error("Invalid date format in formatScheduledDate.");
    }

    const days = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];
    const dayName = days[date.getDay()];
    const dayy = date.getDate();

    const suffix =
      dayy % 10 === 1 && dayy !== 11
        ? "st"
        : dayy % 10 === 2 && dayy !== 12
          ? "nd"
          : dayy % 10 === 3 && dayy !== 13
            ? "rd"
            : "th";

    const month = date.toLocaleString("en-US", { month: "short" });

    return `${dayName}, ${dayy}${suffix} ${month}`;
  };

  const formatScheduledTime = (timeString: string) => {
    if (!timeString) {
      return "-";
    }

    const parts = timeString.split(" ");
    const timepart = parts.length > 1 ? parts[1] : parts[0]; // Use the first part if there's no space
    const [hours, minutes] = timepart.split(":").map(Number);

    if (isNaN(hours) || isNaN(minutes)) {
      throw new Error("Invalid time part formatScheduledTime.");
    }

    const isPM = hours >= 12;
    const formattedHours = hours % 12 === 0 ? 12 : hours % 12;
    const formattedMinutes = minutes.toString().padStart(2, "0");
    const meridian = isPM ? "pm" : "am";

    return `${formattedHours}:${formattedMinutes}${meridian}`;
  };

  const dateAndTimeDate =
    orderDetails.orderType === "PICKUP TIMED" ||
    orderDetails.orderType === "DELIVERY TIMED"
      ? formatScheduledDate(
          orderDetails.deliveries[0].dlDate ||
            orderDetails.deliveries[0].puDate ||
            "",
        )
      : formatDate(orderDetails.date);
  const dateAndTimeTime =
    orderDetails.orderType === "PICKUP TIMED" ||
    orderDetails.orderType === "DELIVERY TIMED"
      ? formatScheduledTime(orderDetails.scheduledTime)
      : formatTime(orderDetails.time);

  const formatOperationTime = (dateTimeString: string) => {
    // Extract hours, minutes, and seconds from the time part
    const [hours, minutes] = dateTimeString.split(":").map(Number);

    if (isNaN(hours) || isNaN(minutes)) {
      throw new Error("Invalid time values in time part.");
    }

    // Determine AM/PM
    const isPM = hours >= 12;

    // Format hours and minutes
    const formattedHours = hours % 12 === 0 ? 12 : hours % 12;
    const formattedMinutes = minutes.toString().padStart(2, "0");
    const meridian = isPM ? "pm" : "am";

    // Return formatted time
    return `${formattedHours}:${formattedMinutes}${meridian}`;
  };

  const formattedStartTime = formatOperationTime(orderDetails.opsStart);
  const formattedCloseTime = formatOperationTime(orderDetails.opsEnd);

  //total item
  const totalItem = orderDetails.items.reduce((total, item) => {
    return total + Number(item.itemQuantity); // Convert itemquantity(string) to a number and add it to the total
  }, 0);

  //see more datetime function order and payment time
  const formatOrderDate = (dateString: string | undefined | null): string => {
    if (!dateString) {
      return "Invalid dateString format.";
    }

    const [year, month, day] = dateString.split("-");

    return `${day}-${month}-${year}`;
  };

  const formatOrderTime = (timeString: string | undefined | null): string => {
    if (!timeString) {
      return "Invalid dateString format.";
    }

    const [hour, minute] = timeString.split(":");

    return `${hour}:${minute}`;
  };

  const formatPaymentDateTime = (
    dateTimeString: string | undefined | null,
  ): string => {
    if (!dateTimeString) {
      return "Invalid dateTimeString format.";
    }

    const [datePart, timePart] = dateTimeString.split(" ");

    if (!datePart || !timePart) {
      return "Invalid dateTimeString format.";
    }

    const [hours, minutes] = timePart.split(":");

    if (!hours || !minutes) {
      return "Invalid time format.";
    }

    let year, month, day;

    if (datePart.includes("/")) {
      [month, day, year] = datePart.split("/");
    } else if (datePart.includes("-")) {
      [year, month, day] = datePart.split("-");
    } else {
      return "Invalid date format.";
    }

    return `${day}-${month}-${year} ${hours}:${minutes}`;
  };

  const orderDate = formatOrderDate(orderDetails.date);
  const orderTime = formatOrderTime(orderDetails.time);
  const paymentDateTime = formatPaymentDateTime(
    orderDetails.payment[0].paymentTime,
  );

  //determine operation status(open or close)
  const operationStatus = (openHr: string, closeHr: string): string => {
    const [openHour, openMinute] = openHr.split(":").map(Number);
    const [closeHour, closeMinute] = closeHr.split(":").map(Number);

    const now = new Date();

    // Create Date objects for opening and closing times, considering today's date
    const openingTime = new Date();
    openingTime.setHours(openHour, openMinute, 0, 0);

    const closingTime = new Date();
    closingTime.setHours(closeHour, closeMinute, 0, 0);

    // Ensure closing time is after opening time (handles cases like 11 PM - 3 AM)
    if (closingTime < openingTime) {
      closingTime.setDate(closingTime.getDate() + 1);
    }

    return now >= openingTime && now <= closingTime ? "Open" : "Close";
  };

  const optStatusNow = operationStatus(
    orderDetails.opsStart,
    orderDetails.opsEnd,
  );

  const checkOrderType = () => {
    setShowDeliverySheet(true);
  };

  const storeLocation = {
    lat: orderDetails.storeInfo.storeLat,
    lng: orderDetails.storeInfo.storeLon,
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
      Math.sin(dLat / 2) ** 2 +
      Math.cos((lat1 * Math.PI) / 180) *
        Math.cos((lat2 * Math.PI) / 180) *
        Math.sin(dLon / 2) ** 2;

    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  };

  const getDistanceToStore = (store: { lat: number; lng: number }) => {
    return new Promise<number>((resolve, reject) => {
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const distance = calculateDistance(
            pos.coords.latitude,
            pos.coords.longitude,
            store.lat,
            store.lng,
          );

          resolve(distance);
        },
        reject,
        {
          enableHighAccuracy: true,
          timeout: 10000,
        },
      );
    });
  };

  // Handle the "Reorder" button click
  const handleReorder = async () => {
    if (isReorderClickLockRef.current) return;
    isReorderClickLockRef.current = true;

    setIsReording(true);
    const { data } = await refetchStores();
    const stores = data?.store ?? [];
    const orderTypes =
      orderDetails.orderType.toLowerCase() === "pickup" ? "to-go" : "eat-in";
    setStoreName(orderDetails.restaurant);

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
        setPendingReorderOrder(orderDetails);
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
      handleReorderItem(orderDetails);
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
          handleReorderItem(orderDetails);
        },
        (error) => {
          fallbackToOrderStore();
        },
      );
    } else {
      fallbackToOrderStore();
    }
  };

  const handleReorderItem = async (order: OrderSummaryResponse) => {
    if (isReorderingRef.current) return;
    isReorderingRef.current = true;
    setIsReording(true);

    try {
      const result = await utils.post.getReorder.fetch({
        sessionID: order.sessionID,
        storeId: order.storeInfo.storeID ?? "",
        orderDateTime: selectedDateTime
          ? new Date(selectedDateTime).toISOString()
          : new Date().toISOString(),
      });

      if (!result.reorderList) return;

      const reorderItems: MenuItemProps[] = [];
      const packagingList: ItemPackaging[] = [];

      result.reorderList
        .filter((item) => item.productType !== "PROMO")
        .forEach((item, index) => {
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
      router.push("/checkout");
      toast.success(translate("ReorderSuccessful"));
    } finally {
      isReorderingRef.current = false;
      setIsReording(false);
    }
  };

  const handleOutletSelect = (order: OrderSummaryResponse | null) => {
    setIsSelectOutletOpen(false);
    console.log(order, "Hello");
    if (order) {
      setSelectedVouchers([]);
      handleReorderItem(order);
      setPendingReorderOrder(null); // clear after use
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

  const formatPhoneForTel = (phone: string) => phone.replace(/[^+\d]/g, "");

  const handleRateOrder = (order: OrderSummaryResponse) => {
    router.push(
      `/orders/rate?orderId=${order.orderID}&sessionId=${order.sessionID}`,
    );
  };

  const handleEInvoice = (url: string) => {
    window.open(url, "_blank", "noopener,noreferrer");
  };

  return (
    <div className="min-h-screen mx-auto w-full max-w-md px-4 overflow-y-auto overflow-x-hidden select-none">
      {showPwaAfterFirstPayment && paymentSuccess && (
        <PWAInstallBanner showImmediately paymentPrompt />
      )}
      {isReording && (
        <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-6" />
      )}
      <div className="flex flex-col">
        <div className="flex flex-col">
          <ChevronLeft
            className="w-7 h-7 text-primary-foreground relative top-5"
            onClick={() => router.push("/orders")}
          />
          {orderDetails.orderStatus === "CL" ? (
            <div className="flex flex-col pt-6">
              <h1 className="orderId-text text-center">
                #
                {getOrderIdParts(orderDetails.displayID ?? "") ? (
                  <>
                    <span className="text-tertiary">
                      {getOrderIdParts(orderDetails.displayID ?? "")?.prefix}
                    </span>
                    <span className="text-tertiary-foreground">
                      {getOrderIdParts(orderDetails.displayID ?? "")?.number}
                    </span>
                  </>
                ) : (
                  <span className="text-tertiary-foreground">
                    {orderDetails.displayID ?? ""}
                  </span>
                )}
              </h1>
              <p className="got-your-order-text text-center">
                Order Cancelled
              </p>
            </div>
          ) : (
            <div className="flex flex-col pt-6">
              <h1 className="orderId-text text-center">
                #
                {getOrderIdParts(orderDetails.displayID ?? "") ? (
                  <>
                    <span className="text-tertiary">
                      {getOrderIdParts(orderDetails.displayID ?? "")?.prefix}
                    </span>
                    <span className="text-tertiary-foreground">
                      {getOrderIdParts(orderDetails.displayID ?? "")?.number}
                    </span>
                  </>
                ) : (
                  <span className="text-tertiary-foreground">
                    {orderDetails.displayID ?? ""}
                  </span>
                )}
              </h1>
              <p className="got-your-order-text text-center">
                {orderStatus?.orderStatus === "CP"
                  ? "Enjoy your meal!"
                  : translate("WeGotYourOrder")}
              </p>
              <p className="text-size-14 text-center pb-4 pt-2">
                {orderStatus?.orderStatus === "CP"
                  ? "How was your Subway experience today?"
                  : translate("ShowThisCodeAtCounter")}
              </p>

              {orderStatus?.orderStatus === "CP" ? (
                <div className="flex justify-center mx-auto gap-2 w-full">
                  <Button
                    variant={"white"}
                    className="flex-1 min-w-0 text-base font-bold rounded-full bg-neutral-100 text-primary-foreground px-2 py-6 sm:py-6 text-center whitespace-nowrap"
                    onClick={() => handleRateOrder(orderDetails)}
                  >
                    {(orderHistory?.orderList.find(
                      (order) => order.sessionID === sessionId,
                    ) as { ratingEligibility?: { hasRated: boolean } } | undefined)
                      ?.ratingEligibility?.hasRated
                      ? translate("ViewRate")
                      : translate("Rate")}
                  </Button>
                  {eInvoiceUrl && (
                    <Button
                      variant={"white"}
                      className="flex-1 min-w-0 text-base font-bold rounded-full bg-neutral-100 text-primary-foreground px-2 py-6 sm:py-6 text-center whitespace-nowrap"
                      onClick={() => handleEInvoice(eInvoiceUrl)}
                    >
                      {translate("EInvoice")}
                    </Button>
                  )}
                  <Button
                    variant={"default"}
                    className="flex-1 min-w-0 text-base font-bold rounded-full px-2 py-6 sm:py-6 text-center whitespace-nowrap"
                    onClick={() => handleReorder()}
                  >
                    {translate("Reorder")}
                  </Button>
                </div>
              ) : (
                <div className="flex flex-col bg-tertiary-foreground py-2 rounded-full items-center justify-center gap-1">
                  <div className="flex flex-row items-center justify-center gap-2">
                    <Info className="w-5 h-5 text-primary-foreground" />
                    <p className="estimated-ready-time-text text-center">
                      {translate("EstimatedReadyTime")}
                    </p>
                  </div>
                  <p className="text-size-18-bold">
                    {orderDetails.deliveryDT && orderDetails.deliveryDT !== "-"
                      ? formatTo12Hour(orderDetails.deliveryDT)
                      : " Calculating..."}
                  </p>
                </div>
              )}
            </div>
          )}
        </div>
      </div>
      <div className="flex flex-col py-4">
        <p className="order-summary-store-name pb-2">
          {orderDetails.restaurant}
        </p>
        <div className="flex flex-row justify-between gap-2">
          <div className="flex flex-row gap-2">
            {distance != null && distance >= 0.01 && (
              <div className="bg-[#E2F2E8] rounded-3xl p-2">
                <p className="store-distance-text">
                  {distance.toFixed(2)} KM away
                </p>
              </div>
            )}
          </div>
        </div>
        <div className="flex flex-row justify-between py-2 items-center">
          <div className="flex flex-row gap-2">
            <Clock className="h-5 w-5 text-primary-foreground" />
            <p className="store-operating-time-text">
              {formatTime(orderDetails.opsStart)} -{" "}
              {formatTime(orderDetails.opsEnd)}
            </p>
          </div>
          {orderDetails.storeInfo.storePhoneNo && (
            <div className="flex flex-row">
              <img
                src={theme.data?.mobileIcon}
                alt="Mobile Icon"
                className="w-5 h-5"
              />
              <a
                href={`tel:${formatPhoneForTel(orderDetails.storeInfo.storePhoneNo)}`}
                className="store-phone-number-text"
              >
                {orderDetails.storeInfo.storePhoneNo}
              </a>
            </div>
          )}
        </div>
        <p className="text-size-14">{orderDetails.restaurantAddr}</p>

        <div className="border-b border-gray-200 w-full py-2" />

        <div className="py-3">
          <div className="flex flex-row items-start justify-between gap-2">
            <h1 className="estimated-ready-time-text leading-none">Order Submitted</h1>
            <div className="bg-secondary-foreground rounded-3xl py-1.5 px-3">
              <p className="text-center text-base font-semibold text-primary">
                {formatOrderTypeLabel(orderDetails.orderType)}
              </p>
            </div>
          </div>
          <div className="flex flex-row gap-3">
            <p className="order-date-time-text">
              {formatDate(
                orderDetails.payment
                  ?.find((payment) => payment.paymentState === "success")
                  ?.paymentTime?.split(" ")[0] ?? orderDetails.date,
              )}
            </p>
            <p className="order-date-time-text">|</p>
            <p className="order-date-time-text">
              {formatTime(
                orderDetails.payment
                  ?.find((payment) => payment.paymentState === "success")
                  ?.paymentTime?.split(" ")[1] ?? orderDetails.time,
              )}
            </p>
          </div>
          {isTimedOrder(orderDetails.orderType) && (
            <div className="pt-3">
              <h1 className="estimated-ready-time-text">
                {getOrderTypeAtLabel(orderDetails.orderType)}
              </h1>
              <div className="flex flex-row gap-3">
                <p className="order-date-time-text">
                  {formatDate(orderDetails.deliveries?.[0]?.puDate ?? "")}
                </p>
                <p className="order-date-time-text">|</p>
                <p className="order-date-time-text">
                  {formatTime(orderDetails.deliveries?.[0]?.puTime ?? "")}
                </p>
              </div>
            </div>
          )}
        </div>

        <div className="border-b border-gray-200 w-full pb-2" />

        {orderDetails.items
          .filter(
            (item) =>
              !(
                item.meal === null &&
                orderDetails.items.some(
                  (i) => i.meal?.itemIDSub === item.itemIDSub,
                )
              ),
          )
          .map((item, index) => {
            const hasMeal = item.meal !== null && item.meal !== undefined;
            const itemTotal: number = item.totalPrice ?? 0;
            const mealTotal: number = hasMeal
              ? (item.meal?.totalPrice ?? 0)
              : 0;
            console.log(itemTotal, mealTotal, "Shuhua");
            const combinedTotal = itemTotal + mealTotal;

            return (
              <div key={index}>
                <div className="flex items-center gap-2 mt-1">
                  <h1 className="product-name-text">{item.name}</h1>
                  {hasMeal && (
                    <span className="bg-[#E2F2E8] text-primary-foreground text-xs font-semibold px-2 py-0.5 rounded-full">
                      Combo
                    </span>
                  )}
                </div>

                {/* Main item toppings */}
                {item.toppingNames && (
                  <div className="topping-details-text">
                    {item.toppingNames.split(",").map((topping, idx) => (
                      <div key={idx}>{topping.trim()}</div>
                    ))}
                  </div>
                )}

                {/* Meal section - displayed with its own toppings */}
                {hasMeal && item.meal && (
                  <div className="ml-4 pl-4 border-l-2 border-gray-200/50 mt-2 mb-2">
                    <p className="text-sm font-medium text-primary-foreground/80">
                      {item.meal.name}
                    </p>
                    {item.meal.toppingNames && (
                      <div className="topping-details-text text-xs text-primary-foreground/60">
                        {item.meal.toppingNames
                          .split(",")
                          .map(
                            (
                              topping: string,
                              idx: React.Key | null | undefined,
                            ) => (
                              <div key={idx}>{topping.trim()}</div>
                            ),
                          )}
                      </div>
                    )}
                  </div>
                )}

                {/* Quantity and Price */}
                <div className="flex flex-row justify-between py-2">
                  <p className="product-quantity-text">x{item.itemQuantity}</p>
                  <p className="product-quantity-text">
                    {theme.data?.currency}
                    {combinedTotal.toFixed(2)}
                  </p>
                </div>

                <div className="border-b border-gray-200 w-full py-1" />
              </div>
            );
          })}

        <div className="flex flex-col gap-2 py-4">
          <div className="flex flex-row justify-between">
            <p className="order-price-text">{translate("Amount")}</p>
            <p className="order-price-text">
              {theme.data?.currency}
              {orderDetails.subtotalBeforeDiscount}
            </p>
          </div>
          {orderDetails.discounts.length > 0 && (
            <div className="flex flex-row justify-between">
              <p className="order-price-text">{translate("Discount")}</p>
              <p className="discount-amount">
                -{theme.data?.currency}
                {orderDetails.discounts
                  .reduce((sum, d) => sum + (Number(d.discountAmount) || 0), 0)
                  .toFixed(2)}
              </p>
            </div>
          )}
        </div>
        <div className="border-b-2 border-gray-200 w-full py-1" />
        <div className="flex flex-col gap-2 py-2">
          <div className="flex flex-row justify-between">
            <p className="order-price-text">{translate("Subtotal")}</p>
            <p className="order-price-text">
              {theme.data?.currency}
              {orderDetails.subtotal}
            </p>
          </div>
          {orderDetails.vouchers.length > 0 && (
            <div className="flex flex-row justify-between">
              <p className="order-price-text">{translate("Cash")}</p>
              <p className="discount-amount">
                -{theme.data?.currency}
                {orderDetails?.vouchers[0].voucherAmount ?? 0}
              </p>
            </div>
          )}
          {orderDetails && (orderDetails?.tax1Amount ?? 0) > 0 && (
            <div className="flex flex-row justify-between">
              {orderDetails && orderDetails?.tax1Applicable === "Y" && (
                <p className="order-price-text">
                  Service tax ({orderDetails.tax1Amount}%)
                </p>
              )}
              {orderDetails &&
                orderDetails?.tax1Applicable === "Y" &&
                orderDetails?.tax1Amount > 0 && (
                  <p className="order-price-text">
                    {theme.data?.currency}
                    {orderDetails.serviceTax}
                  </p>
                )}
            </div>
          )}

          {orderDetails.roundingApplicable !== "N" && (
            <div className="flex flex-row justify-between">
              <p className="order-price-text">
                {translate("RoundingAdjustment")}
              </p>
              <p className="order-price-text">
                {theme.data?.currency}
                {orderDetails.roundingAdjustment}
              </p>
            </div>
          )}
        </div>
        <div className="border-b-2 border-gray-200 w-full py-1" />
        <div className="flex flex-col gap-2 py-4">
          <div className="flex flex-row justify-between">
            <p className="grand-total-text">{translate("GrandTotal")}</p>
            <p className="grand-total-amount">
              {theme.data?.currency}
              {orderDetails.grandTotal}
            </p>
          </div>
          <div className="flex flex-row justify-between">
            <div className=" flex flex-row items-center gap-2">
              <img src={theme.data?.navInactiveProfileIcon} alt="logo" />
              <p className="footertext">{translate("SubwayPointsEarned")}</p>
            </div>
            <p className="discount-amount">
              {orderDetails.pointsEarned} {translate("Points")}
            </p>
          </div>
        </div>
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
};
export default OrderSummary;

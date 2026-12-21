"use client";

import React, { useState, useEffect } from "react";
import styles from "@/app/styles/Order.module.css";
import { Button } from "@/components/ui/button";
import { DeliveryStatus } from "./OrderStatus";
import { cn } from "@/lib/utils";
import { useAppContext } from "@/app/context/AppContext";
import { type MenuItemProps } from "@/models/menuItemModel";
import { PickupOrDelivery } from "@/app/home/PickupOrDelivery";
import { useRouter } from "next/navigation";
// import { toZonedTime, format } from "date-fns-tz";
import { api } from "@/trpc/react";
// import { SessionProvider } from "next-auth/react";
import CartSheet from "../menu/CartSheet";
import { useSearchParams } from "next/navigation";
import { toast } from "sonner";
import { format } from "date-fns";
import { DateTimePicker } from "../menu/DateTimePicker";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { v4 as uuid } from "uuid";
import { InfoIcon } from "lucide-react";
// import { getTodayStoreHours } from "@/lib/operationTimeUtils";

export interface ISVGProps extends React.SVGProps<SVGSVGElement> {
  size?: number;
  className?: string;
}

interface OrderItemProps {
  id: string;
  date: string;
  time: string;
  status: string;
  sessionID: string;
  type: string;
  storeID?: string;
  restaurant?: string;
  point?: number;
  total?: number;
  isReorderable?: boolean;
  totalQty?: number;
  subtotal?: string;
  serviceTax?: string;
  voucherDiscount?: string;
  grandTotal?: string;
  pointsEarned?: number;
  deliveryAddress?: string;
  deliveryPostCode?: string;
  deliveryLat?: string;
  deliveryLon?: string;
  isBulkOrder?: boolean;
}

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

interface ReorderListResponse {
  reorderList: ReorderItem[];
}

interface Address {
  addressID: string;
  address: string;
  addressName: string;
  lat: number;
  lon: number;
  person: string;
  phone: string;
  addressUnitBlock: string;
  countryCode: string;
  defaul_address?: boolean;
  postcode: string;
}

interface Coordinates {
  lat: number;
  lng: number;
}

const OrderItem: React.FC<OrderItemProps & { autoOpen?: boolean }> = ({
  sessionID,
  id,
  restaurant,
  total,
  point,
  pointsEarned,
  date,
  time,
  status,
  isReorderable,
  storeID,
  type,
  deliveryAddress,
  totalQty,
  isBulkOrder,
  autoOpen = false, // Default to false
}) => {
  const [isSheetOpen, setIsSheetOpen] = useState(autoOpen);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const router = useRouter();
  const { setCart } = useAppContext();
  const searchParams = useSearchParams();
  const openSheet = searchParams.get("openSheet");
  const sessionIdFromQuery = searchParams.get("sessionID");
  const {
    orderType,
    setOrderType,
    setOrderTypeMenuPricing,
    setSelectedDeliveryAddress,
    setSelectedPickupOutlet,
    selectedPickupOutlet,
    setSelectedDateTime,
    setItemPackaging,
    setStoreId,
  } = useAppContext();
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();

  // const {
  //   data: reorderItem,
  //   refetch,
  //   isLoading: isReorderItemLoading,
  // } = api.post.getReorder.useQuery<ReorderListResponse>(
  //   {
  //     sessionID: sessionID,
  //   },
  //   {
  //     enabled: false,
  //   },
  // );

  const { data: accountAddress } = api.loyalty.getLoyaltyAddress.useQuery({
    accID: account ?? "",
  });

  const { data: pickupStoreData, refetch: refetchPickupStore } =
    api.get.getPickupStore.useQuery(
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
  const { data: paymentStatus } = api.get.getPaymentStatus.useQuery({
    sessionId: sessionID ?? "",
  });

  const [timeLeft, setTimeLeft] = useState<number>(0);

  const addMinutesToDateTime = (
    dateTimeString: string,
    minutesToAdd: number,
  ): Date => {
    if (!dateTimeString) {
      return new Date(); //need to modify
    }
    // Convert to Date object
    const [datePart, timePart] = dateTimeString.split(" ");
    const [month, day, year] = datePart.split("/").map(Number);
    const [hours, minutes, seconds] = timePart.split(":").map(Number);

    const dateTime = new Date(year, month - 1, day, hours, minutes, seconds);

    // Add specified minutes
    dateTime.setMinutes(dateTime.getMinutes() + minutesToAdd);

    return dateTime;
  };

  const payBefore = addMinutesToDateTime(
    paymentStatus?.paymentStatus.last_update ?? "",
    15,
  );

  useEffect(() => {
    const payBeforeTime = new Date(payBefore).getTime(); // Convert payBefore to timestamp
    const now = new Date().getTime();

    // Check the initial remaining time
    const initialRemainingTime = Math.max(
      0,
      Math.floor((payBeforeTime - now) / 1000),
    );
    setTimeLeft(initialRemainingTime);

    const countdownInterval = setInterval(() => {
      setTimeLeft((prevTime) => {
        if (prevTime <= 1) {
          clearInterval(countdownInterval); // Stop interval when time is up
          return 0; // Ensure timeLeft doesn't go negative
        }
        return prevTime - 1;
      });
    }, 1000);

    return () => clearInterval(countdownInterval); // Cleanup interval on unmount
  }, [payBefore]);

  const safeTimeLeft = Number(timeLeft) || 0;

  const minutes = Math.floor(safeTimeLeft / 60);
  const seconds = safeTimeLeft % 60;

  const displayMinutes =
    safeTimeLeft === 0 ? "" : minutes < 10 ? `0${minutes}` : minutes.toString();

  const displaySeconds =
    safeTimeLeft === 0 ? "" : seconds < 10 ? `0${seconds}` : seconds.toString();

  //to here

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

  useEffect(() => {
    // Open sheet only if `openSheet` is true and the sessionID matches
    if (openSheet === "true" && sessionIdFromQuery === sessionID) {
      setIsSheetOpen(true);
    }
  }, [openSheet, sessionIdFromQuery, sessionID]);

  const handleViewClick = () => {
    setIsSheetOpen(true);
  };

  const handleCloseSheet = () => {
    setIsSheetOpen(false);
  };

  const statusMap: Record<string, { displayText: string; style: string }> = {
    Completed: {
      displayText: translate("Completed"),
      style: styles.completedStatus,
    },
    Cancelled: {
      displayText: translate("Cancelled"),
      style: styles.cancelledStatus,
    },
    ToPay: { displayText: translate("ToPay"), style: styles.cancelledStatus },
    InProgress: {
      displayText: translate("InProgress"),
      style: styles.inProgressStatus,
    },
  };

  const getStatusInfo = (status: string) => {
    return (
      statusMap[status] || { displayText: status, style: styles.defaultStatus }
    ); // Fallback for unknown status
  };

  // const handleReorder = async () => {
  //   if (type.toLowerCase().includes("delivery")) {
  //     const addresses = accountAddress?.account ?? [];
  //     if (addresses.length >= 1) {
  //       const existingDeliveryAddressIndex = addresses.findIndex((address) => {
  //         return address.address === deliveryAddress;
  //       });

  //       if (existingDeliveryAddressIndex !== -1) {
  //         const existingDeliveryAddress = [...addresses];
  //         const savedDeliveryAddress: Address = {
  //           addressID:
  //             existingDeliveryAddress[existingDeliveryAddressIndex].addressID,
  //           address:
  //             existingDeliveryAddress[existingDeliveryAddressIndex].address,
  //           addressName:
  //             existingDeliveryAddress[existingDeliveryAddressIndex].addressName,
  //           postcode:
  //             existingDeliveryAddress[existingDeliveryAddressIndex]?.postcode ??
  //             "",
  //           lat: existingDeliveryAddress[existingDeliveryAddressIndex].lat,
  //           lon: existingDeliveryAddress[existingDeliveryAddressIndex].lon,
  //           person:
  //             existingDeliveryAddress[existingDeliveryAddressIndex].person,
  //           phone: existingDeliveryAddress[existingDeliveryAddressIndex].phone,
  //           addressUnitBlock:
  //             existingDeliveryAddress[existingDeliveryAddressIndex]
  //               .addressUnitBlock,
  //           countryCode:
  //             existingDeliveryAddress[existingDeliveryAddressIndex].countryCode,
  //         };
  //         setSelectedDeliveryAddress(savedDeliveryAddress);
  //         setSelectedPickupOutlet(null);
  //         setOrderType("delivery");
  //         setOrderTypeMenuPricing("delivery");
  //       } else {
  //         toast.error(translate("SelectedAddressDeleted"));
  //         setSelectedDeliveryAddress(null);
  //         setOrderType("delivery");
  //         setOrderTypeMenuPricing("delivery");
  //       }
  //     } else {
  //       toast.error(translate("SelectedAddressDeleted"));
  //       setSelectedDeliveryAddress(null);
  //       setOrderType("delivery");
  //       setOrderTypeMenuPricing("delivery");
  //     }
  //   } else if (type.toLowerCase().includes("pickup")) {
  //     const { data } = await refetchPickupStore();
  //     const stores = data?.store ?? [];
  //     console.log("Malaysia stores", stores);
  //     if (stores.length > 1) {
  //       const pickupAddressIndex = stores.findIndex((store) => {
  //         return store.storeID === storeID;
  //       });

  //       if (pickupAddressIndex !== -1) {
  //         const existingStore = [...stores];

  //         const currentTime = new Date();
  //         const storeStartTime = new Date(currentTime);
  //         const storeEndTime = new Date(currentTime);

  //         // const todayHours = getTodayStoreHours(existingStore[pickupAddressIndex]);

  //         // const extractStartTime = todayHours.startTime;

  //         // const extractEndTime = todayHours.endTime;

  //         // Set hours and minutes for operation start and end
  //         const [startHours, startMinutes] = existingStore[
  //           pickupAddressIndex
  //         ].storeOperationStart
  //           .split(":")
  //           .map(Number);
  //         const [endHours, endMinutes] = existingStore[
  //           pickupAddressIndex
  //         ].storeOperationEnd
  //           .split(":")
  //           .map(Number);

  //         storeStartTime.setHours(startHours, startMinutes, 0, 0);
  //         storeEndTime.setHours(endHours, endMinutes, 0, 0);

  //         // Determine if the store is open based on current time and status
  //         const isOpenNow =
  //           currentTime >= storeStartTime && currentTime <= storeEndTime;

  //         if (existingStore[pickupAddressIndex].storeStatus === "N") {
  //           toast.error(translate("StoreCurrentlyClosed"));
  //           setOrderType("pickup");
  //           setOrderTypeMenuPricing("pickup");
  //           setSelectedPickupOutlet(null);
  //         } else if (existingStore[pickupAddressIndex].storeStatus === "A") {
  //           if (navigator.geolocation) {
  //             navigator.geolocation.getCurrentPosition(
  //               (position) => {
  //                 const userPos: Coordinates = {
  //                   lat: position.coords.latitude,
  //                   lng: position.coords.longitude,
  //                 };
  //                 const distance = calculateDistance(
  //                   userPos.lat,
  //                   userPos.lng,
  //                   existingStore[pickupAddressIndex].storeLat,
  //                   existingStore[pickupAddressIndex].storeLon,
  //                 );
  //                 // setSelectedPickupOutlet({
  //                 //   id: existingStore[pickupAddressIndex].storeID,
  //                 //   name: existingStore[pickupAddressIndex].storeName,
  //                 //   address: existingStore[pickupAddressIndex].storeAddress,
  //                 //   hours: `${existingStore[pickupAddressIndex].storeOperationStart} - ${existingStore[pickupAddressIndex].storeOperationEnd}`,
  //                 //   isOpen: isOpenNow,
  //                 //   image:
  //                 //     process.env.NEXT_PUBLIC_PRODUCT_IMAGE_BUCKET +
  //                 //     existingStore[pickupAddressIndex].storeImage,
  //                 //   phone: existingStore[pickupAddressIndex].storePhone,
  //                 //   distance: distance ? `${distance} km` : null,
  //                 //   lat: existingStore[pickupAddressIndex].storeLat,
  //                 //   lng: existingStore[pickupAddressIndex].storeLon,
  //                 //   storePickUpStart:
  //                 //     existingStore[pickupAddressIndex].storePickUpStart,
  //                 //   storePickUpEnd:
  //                 //     existingStore[pickupAddressIndex].storePickUpEnd,
  //                 //   storeDeliveryStart:
  //                 //     existingStore[pickupAddressIndex].storeDeliveryStart,
  //                 //   storeDeliveryEnd:
  //                 //     existingStore[pickupAddressIndex].storeDeliveryEnd,
  //                 //   storePickUpInterval:
  //                 //     existingStore[pickupAddressIndex].storePickUpInterval,
  //                 //   storeDeliveryInterval:
  //                 //     existingStore[pickupAddressIndex].storeDeliveryInterval,
  //                 //   storeTypeOrderPeriod:
  //                 //     existingStore[pickupAddressIndex].storeTypeOrderPeriod,
  //                 //   storeTypeCustInterval_Mins:
  //                 //     existingStore[pickupAddressIndex]
  //                 //       .storeTypeCustInterval_Mins,
  //                 //   storePickUpEstimated:
  //                 //     existingStore[pickupAddressIndex].storePickUpEstimated,
  //                 //   storeDeliveryEstimated:
  //                 //     existingStore[pickupAddressIndex].storeDeliveryEstimated,
  //                 //   storeOperationStart:
  //                 //     existingStore[pickupAddressIndex].storeOperationStart,
  //                 //   storeWeekendMon:
  //                 //     existingStore[pickupAddressIndex].storeWeekendMon,
  //                 //   storeWeekendTue:
  //                 //     existingStore[pickupAddressIndex].storeWeekendTue,
  //                 //   storeWeekendWed:
  //                 //     existingStore[pickupAddressIndex].storeWeekendWed,
  //                 //   storeWeekendThu:
  //                 //     existingStore[pickupAddressIndex].storeWeekendThu,
  //                 //   storeWeekendFri:
  //                 //     existingStore[pickupAddressIndex].storeWeekendFri,
  //                 //   storeWeekendSat:
  //                 //     existingStore[pickupAddressIndex].storeWeekendSat,
  //                 //   storeWeekendSun:
  //                 //     existingStore[pickupAddressIndex].storeWeekendSun,
  //                 //   storeDeliveryFirstInterval:
  //                 //     existingStore[pickupAddressIndex]
  //                 //       .storeDeliveryFirstInterval,
  //                 //   storePickUpFirstInterval:
  //                 //     existingStore[pickupAddressIndex]
  //                 //       .storePickUpFirstInterval,
  //                 // });
  //                 console.log("selectedPickupOutlet", selectedPickupOutlet);
  //                 setOrderType("pickup");
  //                 setOrderTypeMenuPricing("pickup");
  //                 setSelectedDeliveryAddress(null);
  //               },
  //               (error) => {
  //                 console.error("Error getting location:", error);
  //                 toast.error(translate("EnableLocationForBetterExperience"));
  //                 setOrderType("pickup");
  //                 setOrderTypeMenuPricing("pickup");
  //                 setSelectedPickupOutlet(null);
  //               },
  //             );
  //           }
  //         }
  //       } else {
  //         toast.error(translate("StoreNoLongerInOperation"));
  //         setOrderType("pickup");
  //         setOrderTypeMenuPricing("pickup");
  //         setSelectedPickupOutlet(null);
  //       }
  //     } else {
  //       toast.error(translate("NoStoreNearby"));
  //       setOrderType("pickup");
  //       setOrderTypeMenuPricing("pickup");
  //       setSelectedPickupOutlet(null);
  //     }
  //   }
  //   let estimatedDeliveryPickUpTime = "";
  //   const currentTime = new Date();
  //   estimatedDeliveryPickUpTime = format(currentTime, "yyyy-MM-dd HH:mm:ss");
  //   const date = new Date(estimatedDeliveryPickUpTime);
  //   setSelectedDateTime(date);

  //   const result = await refetch(); // 👈 get fresh data here
  //   if (result.data?.reorderList) {
  //     const unavailableItem = result.data.reorderList.find(
  //       (item) => item.type === "UNAVAILABLE",
  //     );

  //     console.log(result.data.reorderList, "reorder");

  //     const reorderItems: MenuItemProps[] = [];
  //     const packagingList: ItemPackaging[] = [];

  //     result.data.reorderList
  //       .filter((item) => item.type !== "UNAVAILABLE")
  //       .forEach((item, index) => {
  //         const id = uuid(); // generate per item
  //         const prices =
  //           (item.packaging?.takeawayPrice ?? 0) +
  //           (item.price ? item.price : (item.totalPrice ?? 0)) +
  //           item.toppingPrice;

  //         // main cart item
  //         const menuItem: MenuItemProps = {
  //           id, // <-- unique id
  //           image: item.image,
  //           name: item.name,
  //           productCode: item.productCode,
  //           productType: item.productType,
  //           rating: item.category,
  //           productID: item.productID,
  //           price: item.price,
  //           category: item.categoryID.toString(),
  //           sizeID: item.sizeID,
  //           sizeName: item.sizeName,
  //           quantity: item.itemQty,
  //           desc: item.desc,
  //           type: item.type,
  //           tierNo: item.tierNo,
  //           groupName: item.groupName,
  //           remarks: item.itemRemark ?? "",
  //           histOrderQty: item.histOrderQty,
  //           fullPrice: prices,
  //           packaging: item.packaging,
  //           toppingList: item.topping,
  //           toppingPrice: item.toppingPrice,
  //           toppingName: item.toppingNames,
  //         };

  //         reorderItems.push(menuItem);

  //         // related packaging (tie with same id)
  //         if (result.data.reorderList[index].packaging) {
  //           packagingList.push({
  //             id, // <-- same as menuItem.id
  //             productCode: item.packaging?.takeawayCode ?? "",
  //             sizeID: item.sizeID,
  //             menuGroup: item.packaging?.takeawayType ?? "",
  //             unitPrice: item.packaging?.takeawayPrice ?? 0,
  //             toppingPrice: 0,
  //             quantity: item.itemQty, // match item.quantity
  //             itemProductCode: item.productCode,
  //             remarks: item.itemRemark ?? "",
  //             sizeName: item.sizeName ?? "",
  //             name: item.packaging?.takeawayName ?? "",
  //             packagingSizeID: item.packaging?.takeawaySizeId ?? "",
  //             toppingNames: item.toppingNames ?? "",
  //           });
  //         }
  //       });

  //     if (unavailableItem) {
  //       toast.error(
  //         translate("ItemNotAvailableForReorder").replace(
  //           "{name}",
  //           unavailableItem.name,
  //         ),
  //       );
  //     }

  //     console.log(packagingList, "Lorenzo");
  //     console.log(reorderItems, "Karina");

  //     setCart(reorderItems);
  //     setItemPackaging(packagingList);
  //   }
  // };

  // const { data: paymentRequest } = api.get.getPaymentRequest.useQuery(
  //   {
  //     sessionId: sessionID,
  //   },
  //   // {
  //   //   refetchInterval: 5000,
  //   // },
  // );

  // const paymentRequestUrl = paymentRequest?.paymentRequest as string;

  const formatDate = (dateString: string): string => {
    const date = new Date(dateString);

    // Format the date
    const year = date.getFullYear();
    const month = (date.getMonth() + 1).toString().padStart(2, "0"); // Add leading zero if needed
    const day = date.getDate().toString().padStart(2, "0"); // Add leading zero if needed

    return `${year}-${month}-${day}`;
  };

  const formattedDate = formatDate(date);

  const formatTime = (dateTimeString?: string | null) => {
    if (!dateTimeString || typeof dateTimeString !== "string") {
      return "Invalid Time";
    }

    // Extract hours, minutes, and seconds from the time part
    const [hours, minutes] = dateTimeString.split(":").map(Number);

    if (isNaN(hours) || isNaN(minutes)) {
      throw new Error("Invalid time values in time part.");
    }

    // Determine AM/PM
    const isPM = hours >= 12;

    // for 24 hour .padStart(2,"0");
    // const formattedHours = (hours % 12 === 0 ? 12 : hours % 12).toString().padStart(2, "0");
    const formattedHours = hours % 12 === 0 ? 12 : hours % 12;
    const formattedMinutes = minutes.toString().padStart(2, "0");
    const meridian = isPM ? "pm" : "am";

    // Return formatted time
    return `${formattedHours}:${formattedMinutes}${meridian}`;
  };

  const formattedTime = formatTime(time);
  const [selectedTime, setSelectedTime] = useState(new Date());

  return (
    <article
      className={cn(
        "cardBorder flex overflow-hidden rounded-xl mb-5 justify-center items-center",
        {
          "p-6": isReorderable,
        },
      )}
    >
      <div className="flex flex-col w-full max-w-md">
        <div className="flex flex-col w-full">
          <div className="flex justify-between items-center w-full">
            <h2 className="text-primary text-base font-bold">
              {translate("OrderID")}#: {id}
            </h2>
            <span className={cn("text-sm", getStatusInfo(status).style)}>
              {getStatusInfo(status).displayText}
            </span>
          </div>
          <div className="flex justify-between items-center w-full mt-2">
            <h2 className={styles.darkGreyTextColor}>
              {formattedDate} | {formattedTime}
            </h2>

            {type?.includes("TIMED") && (
              <div className="flex items-center bg-orange-100 rounded-full px-3 py-1 w-fit ">
                <div className="w-3 h-3 bg-orange-500 rounded-full mr-3"></div>
                <span className="text-orange-800 font-semibold text-sm tracking-wide">
                  {translate("Scheduled")}
                </span>
              </div>
            )}
          </div>

          <hr className="divider mt-2 max-w-full border-so " />

          <div className="flex flex-col mt-2 w-full font-medium">
            <p className="text-primary text-base">{restaurant}</p>
          </div>

          <div className="flex justify-between items-center w-full">
            <p className={cn("mt-1 text-sm", styles.darkGreyTextColor)}>
              x{totalQty} {translate("Items")}
            </p>
            <p className="mt-1 font-bold text-primary">
              {translate("Total")}: {total?.toFixed(2)}
            </p>
          </div>

          <div className="flex justify-end w-full">
            <p
              className={cn(
                "mt-1 text-sm",
                status === "Cancelled" ? styles.errorColor : styles.pointColor,
              )}
            >
              {status === "Cancelled"
                ? `-${pointsEarned} points`
                : `+${pointsEarned} points`}
            </p>
          </div>
        </div>

        <div className="flex justify-center mx-auto gap-2.5 mt-3.5 w-full">
          {/* {isReorderable && status === "InProgress" && (
            <CartSheet isReorderItemLoading={isReorderItemLoading}>
              <Button
                variant={"default"}
                className="h-[50px] w-full text-sm font-semibold rounded-full"
                onClick={handleReorder}
              >
                {translate("Reorder")}
              </Button>
            </CartSheet>
          )} */}
          {status === "ToPay" && isReorderable && (
            <Button
              variant={"default"}
              className="h-[50px] w-full text-sm font-semibold rounded-full"
              // onClick={() => router.push(paymentRequestUrl)}
              onClick={handleViewClick}
            >
              {translate("PayNow")}
              {displayMinutes && displaySeconds
                ? `${displayMinutes}:${displaySeconds}`
                : ""}
            </Button>
          )}
          {/* {status === "Completed" && isReorderable && (
            <CartSheet>
              <Button
                variant={"default"}
                className="h-[50px] w-full text-sm font-semibold rounded-full"
                onClick={handleReorder}
              >
                {translate("Reorder")}
              </Button>
            </CartSheet>
          )} */}
          {/* {status === "Cancelled" && isReorderable && (
            <CartSheet>
              <Button
                variant={"secondary"}
                className="bg-secondary h-[50px] w-full text-sm text-primary font-semibold rounded-full"
                onClick={handleReorder}
              >
                {translate("Reorder")}
              </Button>
            </CartSheet>
          )} */}
          {isReorderable && (
            <Button
              variant={"link"}
              className="border border-primary bg-white h-[50px] w-full text-sm text-primary font-semibold rounded-full"
              onClick={handleViewClick}
            >
              {translate("View")}
            </Button>
          )}
          <DeliveryStatus
            isOpen={isSheetOpen}
            onClose={handleCloseSheet}
            sessionID={sessionID}
          />
        </div>

        <PickupOrDelivery
          isOpen={showDeliverySheet}
          onClose={() => setShowDeliverySheet(false)}
        />

        <div className="flex items-center mt-3.5">
          {status === "Cancelled" &&
            isReorderable &&
            paymentStatus?.paymentStatus.status === "success" && (
              <>
                <img
                  src="/images/exclamation_mark_icon.svg"
                  alt="Exclamation mark"
                  className="w-6 h-6 mr-2"
                />
                <span
                  className={cn("text-sm font-semibold", styles.errorColor)}
                >
                  RM{total?.toFixed(2)} {translate("HasBeenRefunded")}
                </span>
              </>
            )}
        </div>

        <div className="flex items-center mt-3.5">
          {type.toLowerCase().includes("delivery") && isBulkOrder === true && (
            <>
              <div className="w-6 h-6 bg-orange-300 rounded-full flex items-center justify-center">
                <InfoIcon className="text-white font-semibold text-sm" />
              </div>
              <span className="text-yellow-500 pl-2 text-sm">
                {translate("ThisIsABulkOrder")}
              </span>
            </>
          )}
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
    </article>
  );
};

export default OrderItem;

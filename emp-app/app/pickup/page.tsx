"use client";

import React, {
  useState,
  useRef,
  useEffect,
  useMemo,
  useCallback,
} from "react";
import { cn } from "@/lib/utils";
import { MapPin, Store, Plus, Search } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Footer } from "@/components/ui/Navbar";
import { DateTimePicker } from "../menu/DateTimePicker";
import { type FoodCategory, type FoodItem } from "../menu/constants";
import { api } from "@/trpc/react";
import MenuItemDetails from "@/app/menudetail/MenuDetails";
import { useAppContext } from "@/app/context/AppContext";
import CartSheet from "@/app/menu/CartSheet";
import {
  useParams,
  useSearchParams,
  useRouter,
  usePathname,
} from "next/navigation";
import { type APIResponseFlags } from "@/models/menuItemModel";
import { useTheme } from "@/app/context/ThemeContext";
import { toast } from "sonner";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
import { PickupOrDelivery } from "@/app/home/PickupOrDelivery";
import { SelectOutletSheet } from "@/app/cart/SelectOutletSheet";
import { SelectAddressSheet } from "@/app/cart/SelectAddressSheet";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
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

export interface ISVGProps extends React.SVGProps<SVGSVGElement> {
  size?: number;
  className?: string;
}

const Header: React.FC = () => {
  const router = useRouter();
  const { selectedDeliveryAddress } = useAppContext();
  const {
    selectedPickupOutlet,
    setSelectedDateTime,
    setCart,
    setSelectedVouchers,
    setVoucherDiscount,
  } = useAppContext();
  const { orderType, setOrderType } = useAppContext();
  const [selectedTime, setSelectedTime] = useState(new Date());
  const { selectedDeliveryOutlet } = useAppContext();
  const { dateTimePickerRef } = useAppContext();
  const { translate } = useTranslation();
  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);
  const [showOutletSheet, setShowOutletSheet] = useState(false);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);

  // if (!orderType) {
  //   console.log("show sheeet");
  //   setShowPickupDeliverySheet(true);
  // } else {
  //   if (orderType === "pickup") {
  //     if (selectedPickupOutlet == null) {
  //       console.log("show sheeet pickup");
  //       router.push("/home/pickup_outlet");
  //     }
  //   } else if (orderType === "delivery") {
  //     if (selectedDeliveryAddress == null) {
  //       console.log("show sheeet pickup");
  //       router.push("/home/address");
  //     }
  //   } else {
  //     setShowPickupDeliverySheet(true);
  //   }
  // }
  // Use useEffect to handle initial order type and routing logic
  useEffect(() => {
    if (!orderType) {
      console.log("show sheet in header");
      setShowPickupDeliverySheet(true);
    }

    console.log("order type here", orderType);

    if (orderType === "pickup") {
      if (selectedPickupOutlet == null) {
        router.push("/home/pickup_outlet");
      }
    } else if (orderType === "delivery") {
      if (selectedDeliveryAddress == null) {
        router.push("/home/address");
      }
    }
  }, [orderType, selectedPickupOutlet, selectedDeliveryAddress, router]);

  let storeHours = "";

  if (orderType === "pickup") {
    storeHours = convertTo12HourFormat(selectedPickupOutlet?.hours ?? "");
  } else {
    storeHours = convertTo12HourFormat(selectedDeliveryOutlet?.hours ?? "");
  }
  const selectedDateString =
    dateTimePickerRef.current?.getAttribute("data-selected-date");
  let defaultSelectedDate = new Date();
  if (selectedDateString) {
    defaultSelectedDate = new Date(selectedDateString);
  }
  console.log("defaultSelectedDate", defaultSelectedDate);

  const DeliveryButton = ({ type }: { type: string }) => {
    const [isShowDialog, setIsShowDialog] = useState(false);

    const handleOnClick = () => {
      setOrderType(type);
      setCart([]);
      setSelectedVouchers([]);
      setVoucherDiscount(0);
      console.log("now is order type", orderType);
      if (type === "delivery" && selectedDeliveryAddress == null) {
        router.push("/home/address");
      }
      if (type === "pickup" && selectedPickupOutlet == null) {
        router.push("/home/pickup_outlet");
      }
    };

    const handleChecking = () => {
      if (type !== orderType) {
        setIsShowDialog(true);
      } else {
        return;
      }
    };

    return (
      <>
        <Button
          className={cn(
            "rounded-full px-4 py-1",
            orderType === type
              ? "bg-primary text-secondary"
              : "bg-transparent text-primary/30 hover:bg-transparent",
          )}
          onClick={handleChecking}
        >
          {translate(
            (type.charAt(0).toUpperCase() + type.slice(1)) as
              | "Delivery"
              | "Pickup",
          )}
        </Button>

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
              {translate("ChangeOrderTypeDesc")} {type}?
            </div>
            <div className="text-primary mx-auto text-center">
              Your cart will be cleared.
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
                onClick={handleOnClick}
              >
                Yes
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </>
    );
  };

  return (
    <header className="bg-secondary p-4 space-y-4 shadow-md z-20">
      <div className="flex items-center justify-between bg-white text-primary rounded-full mb-4 h-12">
        <div
          className="flex cursor-pointer items-center text-sm pl-2.5 min-w-0 py-2 flex-1 mr-2"
          onClick={() =>
            orderType === "delivery"
              ? router.push("/home/address")
              : router.push("/home/pickup_outlet")
          }
        >
          <MapPin
            style={{ width: 22, height: 22 }}
            className="mr-2 flex-shrink-0 mt-0.5"
          />
          <span className="break-words line-clamp-2 leading-tight select-none">
            {orderType === "pickup"
              ? selectedPickupOutlet?.name || translate("SelectOutlet")
              : selectedDeliveryAddress?.address || translate("SelectAddress")}
          </span>
        </div>
        <div className="flex bg-tertiary border border-primary rounded-full p-1 flex-shrink-0">
          {(() => {
            // Get the current outlet based on order type
            const currentOutlet =
              orderType === "delivery"
                ? selectedDeliveryOutlet
                : selectedPickupOutlet;
            const serviceType = currentOutlet?.serviceType?.toLowerCase() ?? "";
            console.log("ServiceType:", serviceType);

            // If serviceType is null/undefined, show both by default
            const showDelivery =
              serviceType === "" || serviceType.includes("delivery");
            const showPickup =
              serviceType === "" || serviceType.includes("pickup");

            console.log("Show delivery:", showDelivery);
            console.log("Show pickup:", showPickup);

            return (
              <>
                {showDelivery &&
                  process.env.NEXT_PUBLIC_EMP_REF_URL !==
                    "https://emp.cmg.com.my" && (
                    <DeliveryButton type="delivery" />
                  )}
                {showPickup && <DeliveryButton type="pickup" />}
              </>
            );
          })()}
        </div>
      </div>
      <div className="flex items-center justify-between">
        <div className="flex items-center bg-white text-primary text-sm rounded-lg p-2.5 mr-3 w-full min-w-0 h-12">
          <Store
            style={{ width: 22, height: 22 }}
            className="mr-2 flex-shrink-0 mt-0.5"
          />
          <span className="break-words line-clamp-2 leading-tight">
            {translate("OpenBusiness")} {":"} {storeHours}
          </span>
        </div>
        <div
          className={`flex-shrink-0 h-12 ${
            (!selectedDeliveryOutlet && orderType === "delivery") ||
            (!selectedPickupOutlet && orderType === "pickup") ||
            !orderType
              ? "cursor-not-allowed"
              : ""
          }`}
          onClick={() => {
            if (!orderType) {
              toast.error(translate("SelectValidOrderType"));
              return;
            }
            if (orderType === "delivery") {
              if (!selectedDeliveryOutlet) {
                toast.error(translate("SelectDeliveryOutlet"));
                return;
              }
              // Pass delivery shop data to date time picker
              dateTimePickerRef.current?.setAttribute(
                "shop-data",
                JSON.stringify(selectedDeliveryOutlet),
              );
            } else if (orderType === "pickup") {
              if (!selectedPickupOutlet) {
                toast.error(translate("SelectPickupOutlet"));
                return;
              }
              // Pass outlet shop data to date time picker
              dateTimePickerRef.current?.setAttribute(
                "shop-data",
                JSON.stringify(selectedPickupOutlet),
              );
            }
            dateTimePickerRef.current?.click();
            // Pass active tab to check whether current tab is pick up or delivery
            dateTimePickerRef.current?.setAttribute("from-menu", "true");
            dateTimePickerRef.current?.setAttribute(
              "active-tab",
              orderType || "",
            );
          }}
        >
          {/* <DateTimePicker
            value={defaultSelectedDate}
            onChange={(value) => {
              // setSelectedTime(value);
              setSelectedDateTime(value);
            }}
            disabled={
              !orderType ||
              (orderType === "delivery" && !selectedDeliveryOutlet) ||
              (orderType === "pickup" && !selectedPickupOutlet)
            }
          /> */}
        </div>
      </div>
      {/* <PickupOrDelivery
        isOpen={showPickupDeliverySheet}
        onClose={() => setShowPickupDeliverySheet(false)}
      /> */}
      <SelectOutletSheet
        open={showOutletSheet}
        onClose={() => {
          setShowOutletSheet(false);
          // router.push("/menu/pickup");
          router.push("/pickup"); // temporary change to this route
        }}
      />
      <SelectAddressSheet
        open={showDeliverySheet}
        onClose={() => {
          setShowDeliverySheet(false);
          router.push("/menu/delivery");
        }}
      />
    </header>
  );
};
const Navigation: React.FC<{
  categories: FoodCategory[];
  activeCategory: string;
  onCategoryClick: (category: string) => void;
}> = ({ categories, activeCategory, onCategoryClick }) => {
  const navRef = useRef<HTMLDivElement>(null);
  const buttonRefs = useRef<Record<string, HTMLButtonElement | null>>({});

  useEffect(() => {
    if (navRef.current && buttonRefs.current[activeCategory]) {
      const navContainer = navRef.current;
      const activeButton = buttonRefs.current[activeCategory];

      const containerRect = navContainer.getBoundingClientRect();
      const buttonRect = activeButton.getBoundingClientRect();

      const buttonTop = buttonRect.top - containerRect.top;
      const buttonBottom = buttonRect.bottom - containerRect.top;

      if (buttonTop < 0 || buttonBottom > containerRect.height) {
        const scrollPosition =
          activeButton.offsetTop -
          containerRect.height / 2 +
          buttonRect.height / 2;

        navContainer.scrollTo({
          top: Math.max(0, scrollPosition),
          behavior: "smooth",
        });
      }
    }
  }, [activeCategory]);

  return (
    <nav className="w-1/5 bg-primary-foreground pb-24 overflow-hidden">
      <div
        ref={navRef}
        className="h-full overflow-y-auto overflow-x-hidden scrollbar-hide"
        style={{ scrollbarWidth: "none" }}
      >
        {categories.map((category, index) => (
          <Button
            variant="secondary"
            ref={(el) => {
              buttonRefs.current[category.id] = el;
            }}
            key={category.id}
            onClick={() => onCategoryClick(category.id)}
            className={cn(
              "flex flex-col items-center justify-center w-full h-28 font-semibold gap-1.5",
              "transition-all duration-300 ease-in-out border-none",
              "relative bg-primary-foreground rounded-none", // bg-primary-foreground
              "before:absolute before:inset-0 before:content-[''] before:transition-all before:duration-300",
              activeCategory === category.id
                ? [
                    "text-primary before:bg-tertiary", // before:border before:border-primary
                    //"before:shadow-[4px_0_8px_0_rgba(0,0,0,0.3)]", // Updated shadow
                    // index === 0
                    //   ? "before:rounded-br-3xl"
                    //   : "before:rounded-r-3xl",
                  ]
                : "text-primary/30 before:opacity-0",
            )}
          >
            <div className="relative size-12">
              <img
                src={
                  activeCategory === category.id
                    ? category.imageActive
                    : category.imageInactive
                }
                alt={category.name}
                className="object-contain size-12"
              />
            </div>
            <span className="text-[11px] z-10 break-words whitespace-normal text-center leading-tight">
              {(category.name || "")
                .split(" ")
                .map(
                  (word) =>
                    word.charAt(0).toUpperCase() + word.slice(1).toLowerCase(),
                )
                .join(" ")}
            </span>
          </Button>
        ))}
      </div>
    </nav>
  );
};

const FoodItemComponent: React.FC<{
  item: FoodItem;
  onSelect: (item: FoodItem) => void;
}> = ({ item, onSelect }) => {
  const [isMenuItemDetailsOpen, setIsMenuItemDetailsOpen] = useState(false);
  const { cart, orderType } = useAppContext();
  const [imageError, setImageError] = useState(false);
  const { translate } = useTranslation();

  // // Find all matching flags for the current item
  // const matchingFlags =
  //   item.flags?.filter((flag) => flag.productCode === item.id) || [];
  // console.log(item);
  const currentItemInCart = cart.find(
    (cartItem) => cartItem.groupName === item.name,
  );
  // if (item.type === "GROUP" && currentItemInCart) {
  //   // console.log(item);
  //   console.log(currentItemInCart);
  //   console.log({
  //     categoryID: currentItemInCart?.category || "",
  //     orderType: orderType || "pickup",
  //     priceTier: currentItemInCart?.tierNo || 0,
  //     groupName: currentItemInCart?.groupName || "",
  //     storeid: "11111",
  //   });
  // }
  // const groupProductsData = { products: [] };
  // const { data: groupProductsData } = api.post.getGroupProducts.useQuery(
  //   {
  //     categoryID: currentItemInCart?.category || "",
  //     orderType: orderType || "pickup",
  //     priceTier: currentItemInCart?.tierNo || 0,
  //     groupName: currentItemInCart?.groupName || "",
  //     storeid: "11111",
  //   },
  //   {
  //     enabled: item.type === "GROUP" && !!currentItemInCart,
  //   }
  // );
  // if (item.type === "GROUP" && currentItemInCart) {
  //   // console.log(item);
  //   console.log(groupProductsData);
  // }

  const matchingFlags = item.flags ?? [];
  // Calculate the total quantity of this item in cart
  const cartQuantity = React.useMemo(() => {
    return cart.reduce((total, cartItem) => {
      if (cartItem.type === "GROUP") {
        if (currentItemInCart?.groupName === cartItem.groupName) {
          return total + cartItem.quantity;
          // return total;
        }
        return total;
      }
      if (cartItem.id === item.id) {
        return total + cartItem.quantity;
      }
      return total;
    }, 0);
  }, [cart, item.id]);

  // Create an enhanced item with multiple flags data
  // const enhancedItem = {
  //   ...item,
  //   flags: (flagsData?.filter((flag) => flag.productCode === item.id) || []).map((flag) => ({
  //     flagName: flag.flagName,
  //     flagProp: flag.flagProp,
  //     flagImage: flag.flagImage,
  //   })),
  // };

  // const isBlocked = React.useMemo(() => {
  //   const blockedItem = blockList.find(
  //     (blocked) =>
  //       blocked.productCode === item.productCode && blocked.active === 0,
  //   );
  //   return !!blockedItem;
  // }, [item.productCode, blockList]);

  const { data: timeControlData } = api.get.getMenuTimeControlProducts.useQuery(
    {
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      orderType: orderType?.toUpperCase() ?? "",
    },
    {
      enabled: true,
    },
  );

  const menuAvailableHourIsEnded = React.useMemo(() => {
    // Access the array from the returned object
    const timeControl = timeControlData?.menuTimeControlProducts?.find(
      (timeControlItem) => timeControlItem.productCode === item.id,
    );

    if (!timeControl) {
      return false; // No time control = item is available
    }

    const currentTime = new Date().toLocaleTimeString("en-GB", {
      hour12: false,
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
    });

    const isWithinTimeWindow =
      currentTime >= timeControl.validStartNow &&
      currentTime <= timeControl.validEndNow;

    return !isWithinTimeWindow;
  }, [item.id, timeControlData]);

  const handleAddToCart = () => {
    if (item.isNotBlock === "A" && !menuAvailableHourIsEnded) {
      onSelect(item);
      setIsMenuItemDetailsOpen(true);
    }
  };

  const handleImageError = () => {
    setImageError(true);
  };

  // Get the flags to display (first 3)
  const displayFlags = matchingFlags.slice(0, 3);
  const isUnavailable = menuAvailableHourIsEnded || item.isNotBlock === "I";
  const unavailableClasses = isUnavailable ? "opacity-50" : "";

  return (
    <>
      <div
        className={cn(
          "flex mb-4 rounded-2xl overflow-hidden border-gray-200 border  min-h-[120px]",
          isUnavailable ? "opacity-60" : "cursor-pointer",
        )}
        onClick={
          item.isNotBlock === "I" || menuAvailableHourIsEnded
            ? undefined
            : handleAddToCart
        }
      >
        <div className="relative flex-shrink-0">
          {/* Flag container with fixed positioning */}
          <div className="absolute ml-3 top-0.5 z-20 flex gap-1">
            {displayFlags.map((flag, index) => (
              <div
                key={`${flag.flagName}-${index}`}
                className="flex items-center justify-center rounded-full w-5 h-5 bg-white"
                style={{
                  boxShadow: `0 0 0 1px ${flag.flagProp}`,
                }}
              >
                <img
                  src={flag.flagImage}
                  alt={flag.flagName}
                  className="w-5 h-4 rounded-full object-contain"
                />
              </div>
            ))}
          </div>
          <div
            className={`w-24 h-full flex flex-col items-center justify-center ${
              item.isNotBlock === "I" || menuAvailableHourIsEnded
                ? unavailableClasses
                : ""
            }`}
          >
            <img
              src={
                !item.image || imageError
                  ? ""
                  : item.image
              }
              alt={item.name}
              className={
                !item.image || imageError
                  ? "w-full h-full object-cover"
                  : "w-28 h-full object-cover"
              }
              onError={handleImageError}
            />
            {/* {(!item.image || imageError) && (
                <p className="text-primary text-center text-[10px]">
                    Image not <br /> available
                </p>
            )} */}
          </div>
        </div>
        <div className="flex-1 px-2 py-2 relative bg-gray-100/70 flex flex-col justify-between">
          <div className="flex-1">
            <div className="flex justify-between items-start">
              <div className="flex flex-col w-full">
                {cartQuantity > 0 && (
                  <div className="flex justify-end mb-2">
                    <div
                      className={`bg-emerald-600/70 text-white rounded-full size-5 flex items-center justify-center text-sm ${unavailableClasses}`}
                    >
                      {cartQuantity}
                    </div>
                  </div>
                )}
                <h3
                  className={`font-semibold mb-1 leading-none text-primary text-sm ${unavailableClasses}`}
                >
                  {item.name}
                </h3>
                <p
                  className={`text-tertiary-foreground text-lg font-bold ${unavailableClasses}`}
                >
                  RM {item.price.toFixed(2)}
                </p>

                {/* Status messages keep their original destructive color */}
                {item.isNotBlock === "I" && (
                  <span className="flex justify-end text-destructive-foreground text-xs mt-4">
                    {translate("OutOfStock")}
                  </span>
                )}
                {menuAvailableHourIsEnded && (
                  <span className="flex justify-end text-destructive-foreground text-xs mt-4 font-medium">
                    {translate("UnavailableAtThisHour")}
                  </span>
                )}
              </div>
            </div>
          </div>

          {!isUnavailable && (
            <div className="flex justify-end mt-auto pt-2">
              <Button className="rounded-full size-7 p-0 flex-shrink-0">
                <Plus
                  style={{ width: "20", height: "20" }}
                  className="text-white w-5 h-5"
                />
              </Button>
            </div>
          )}
        </div>
      </div>
    </>
  );
};

export default function Page() {
  const router = useRouter();
  const [activeCategory, setActiveCategory] = useState("appetizer");
  const params = useParams();
  const initialOrderType = params.method as string | null;
  // const [orderType, setOrderType] = useState<string | null>(initialOrderType);
  const categoryRefs = useRef<Record<string, HTMLDivElement | null>>({});
  const isManualScrollRef = useRef(false);
  const mainContentRef = useRef<HTMLElement | null>(null);
  const [selectedMenu, setSelectedMenu] = useState<FoodItem>();
  const {
    storeId,
    orderType,
    selectedDeliveryAddress,
    selectedPickupOutlet,
    orderTypeMenuPricing,
    selectedDateTime,
  } = useAppContext();
  console.log("Store is a shabi:", storeId);
  const theme = useTheme();

  const { translate } = useTranslation();
  const lang = Cookies.get("lang") || "EN";
  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);

  // useEffect(() => {
  //   if (!orderType) {
  //     console.log("show sheet in page");
  //     setShowPickupDeliverySheet(true);
  //   }

  //   if (orderType === "pickup") {
  //     if (selectedPickupOutlet == null) {
  //       router.push("/home/pickup_outlet");
  //     }
  //   } else if (orderType === "delivery") {
  //     if (selectedDeliveryAddress == null) {
  //       router.push("/home/address");
  //     }
  //   }
  // }, [orderType, selectedPickupOutlet, selectedDeliveryAddress, router]);

  // Manage sheets with memoized state to prevent unnecessary re-renders
  const [sheets, setSheets] = useState({
    pickupDelivery: !orderType,
    outlet: orderType === "pickup" && !selectedPickupOutlet,
    address: orderType === "delivery" && !selectedDeliveryAddress,
  });

  // Memoize sheet state updates to prevent infinite loops
  useEffect(() => {
    const newSheets = {
      pickupDelivery: !orderType,
      outlet: orderType === "pickup" && !selectedPickupOutlet,
      address: orderType === "delivery" && !selectedDeliveryAddress,
    };

    // Only update if there's an actual change
    const hasChanges = Object.keys(newSheets).some(
      (key) =>
        sheets[key as keyof typeof sheets] !==
        newSheets[key as keyof typeof sheets],
    );

    if (hasChanges) {
      setSheets(newSheets);
    }
  }, [orderType, selectedPickupOutlet, selectedDeliveryAddress]);
  console.log(orderType, "orderType in page");
  // Fetch categories and block list
  const { data: categoriesData, isLoading: isCategoriesLoading } =
    api.get.getAllCateogories.useQuery(
      {
        storeid: storeId ?? "",
        lang: lang.toUpperCase(),
        orderType: orderTypeMenuPricing?.toUpperCase() ?? "TAKEAWAY",
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        orderDateTime: selectedDateTime
          ? new Date(selectedDateTime).toISOString()
          : new Date().toISOString(),
      },
      {
        enabled: true,
      },
    );
  console.log(orderType, "orderType in page");
  //storeId:11111
  console.log("categoriesData1111:", categoriesData);

  //storeId:11111
  const sortedCategories = useMemo(() => {
    return categoriesData?.categories
      ? [...categoriesData.categories].sort(
          (a, b) => a.categorySeq - b.categorySeq,
        )
      : [];
  }, [categoriesData?.categories]);

  console.log("Sorted Categories:", sortedCategories);
  useEffect(() => {
    const observerOptions = {
      root: mainContentRef.current,
      rootMargin: "-50% 0px",
      threshold: 0,
    };

    const handleIntersect = (entries: IntersectionObserverEntry[]) => {
      if (!isManualScrollRef.current) {
        const visibleEntry = entries.find((entry) => entry.isIntersecting);
        if (visibleEntry) {
          const categoryId = visibleEntry.target.id;
          setActiveCategory(categoryId);
        }
      }
    };

    const observer = new IntersectionObserver(handleIntersect, observerOptions);

    // Observe all category sections
    Object.values(categoryRefs.current).forEach((ref) => {
      if (ref) {
        observer.observe(ref);
      }
    });

    return () => {
      observer.disconnect();
    };
  }, [sortedCategories]); // Recreate observer when categories change
  // const handleCategoryClick = (category: string) => {
  //   setSearchTerm("");
  //   if (searchInputRef.current) {
  //     searchInputRef.current.value = "";
  //   }
  //   setActiveCategory(category);
  //   isManualScrollRef.current = true;
  //   const targetElement = categoryRefs.current[category];
  //   // if (targetElement) {
  //   //   targetElement.scrollIntoView({ behavior: "smooth", block: "start" });
  //   //   setTimeout(() => {
  //   //     isManualScrollRef.current = false;
  //   //   }, 1000);
  //   // }

  //   if (targetElement && mainContentRef.current) {
  //     const mainContent = mainContentRef.current;
  //     const searchBarHeight = 72; // Adjust this value based on your search bar's actual height (header + padding)

  //     const elementPosition = targetElement.offsetTop;
  //     const offsetPosition = elementPosition - searchBarHeight;

  //     mainContent.scrollTo({
  //       top: offsetPosition,
  //       behavior: "smooth",
  //     });
  //   }
  // };

  const [isManualScroll, setIsManualScroll] = useState(false);
  const scrollTimeoutRef = useRef<NodeJS.Timeout | null>(null);

  const handleCategoryClick = (categoryId: string) => {
    setSearchTerm("");
    if (searchInputRef.current) {
      searchInputRef.current.value = "";
    }
    setActiveCategory(categoryId);
    setIsManualScroll(true); // Disable auto-switching temporarily

    const element = categoryRefs.current[categoryId];
    if (element && mainContentRef.current) {
      const mainContent = mainContentRef.current;
      const searchBar = mainContent.querySelector(".sticky");
      const searchBarHeight = searchBar?.getBoundingClientRect().height || 72;

      const elementPosition = element.offsetTop;
      const offsetPosition = elementPosition - searchBarHeight;

      mainContent.scrollTo({
        top: offsetPosition,
        behavior: "smooth",
      });
    }

    // Re-enable auto-switching after scroll completes
    if (scrollTimeoutRef.current) {
      clearTimeout(scrollTimeoutRef.current);
    }
    scrollTimeoutRef.current = setTimeout(() => {
      setIsManualScroll(false);
    }, 1000); // Adjust timing as needed
  };

  useEffect(() => {
    const handleScroll = () => {
      if (isManualScroll) return; // Skip auto-switching during manual scroll

      const mainContent = mainContentRef.current;
      if (!mainContent) return;

      const searchBar = mainContent.querySelector(".sticky");
      const searchBarHeight = searchBar?.getBoundingClientRect().height || 72;
      const scrollPosition = mainContent.scrollTop + searchBarHeight + 50; // Add small offset

      // Find which category is currently in view
      for (const category of sortedCategories) {
        const element = categoryRefs.current[category.categoryId];
        if (element) {
          const elementTop = element.offsetTop;
          const elementBottom = elementTop + element.offsetHeight;

          if (scrollPosition >= elementTop && scrollPosition < elementBottom) {
            setActiveCategory(category.categoryId);
            break;
          }
        }
      }
    };

    const mainContent = mainContentRef.current;
    if (mainContent) {
      mainContent.addEventListener("scroll", handleScroll);
      return () => mainContent.removeEventListener("scroll", handleScroll);
    }
  }, [isManualScroll, sortedCategories]);

  // Cleanup timeout on unmount
  useEffect(() => {
    return () => {
      if (scrollTimeoutRef.current) {
        clearTimeout(scrollTimeoutRef.current);
      }
    };
  }, []);

  const [pendingOrderId, setPendingOrderId] = useState<string | null>(null);
  const { refetch: refetchOrderStatus } = api.post.getOrderSummary.useQuery(
    {
      sessionID: pendingOrderId ?? "",
    },
    {
      enabled: !!pendingOrderId, // Only run when we have a pending order ID
      refetchInterval: pendingOrderId ? 3000 : false, // Check every 3 seconds
    },
  );

  // Function to check payment status and redirect if needed
  const checkPaymentStatus = useCallback(
    (sessionId: string) => {
      const pollStatus = async () => {
        try {
          const { data } = await refetchOrderStatus();

          if (data?.payment?.[0]?.paymentState === "pending") {
            localStorage.removeItem("pendingPaymentOrder");
            setPendingOrderId(null);
            router.push(`/payment/PaymentFail?sessionID=${sessionId}`);
            return;
          }

          // If successful
          if (data?.payment?.[0]?.paymentState === "success") {
            localStorage.removeItem("pendingPaymentOrder");
            setPendingOrderId(null);
            //  resetAllAppContext();
            return;
          }

          // Continue checking after 3 seconds
          setTimeout(pollStatus, 3000);
        } catch (error) {
          console.error("Error checking payment:", error);
          localStorage.removeItem("pendingPaymentOrder");
          router.push(`/payment/PaymentFail?sessionID=${sessionId}`);
        }
      };

      setTimeout(pollStatus, 2000);
    },
    [refetchOrderStatus, router],
  );

  useEffect(() => {
    const pendingOrder = localStorage.getItem("pendingPaymentOrder");
    if (pendingOrder && !pendingOrderId) {
      setPendingOrderId(pendingOrder);
      checkPaymentStatus(pendingOrder);
    }
  }, [pendingOrderId, checkPaymentStatus]);

  const { cart, setCart } = useAppContext();
  const itemCount = cart.reduce((acc, item) => acc + item.quantity, 0);
  const [searchTerm, setSearchTerm] = useState<string>("");
  const searchInputRef = useRef<HTMLInputElement | null>(null);

  const searchParams = useSearchParams();
  const productName = searchParams.get("productName");
  console.log("pn:", productName);
  const pathname = usePathname();

  useEffect(() => {
    if (
      (pathname === "/pickup" || pathname === "/menu/delivery") && // /menu/pickup
      productName
    ) {
      setSearchTerm(productName.toLowerCase());
      if (searchInputRef.current) {
        searchInputRef.current.value = productName;
      }
    } else {
      console.log("Search Term Cleared");
      setSearchTerm("");
      if (searchInputRef.current) {
        searchInputRef.current.value = "";
      }
    }
  }, [pathname, productName]);

  useEffect(() => {
    const handlePopState = () => {
      if (selectedMenu) {
        setSelectedMenu(undefined);
      }
    };

    if (selectedMenu) {
      setTimeout(() => {
        // Push a state object without changing URL
        window.history.pushState({ sheet: true }, "", window.location.href);
      }, 50); // small delay helps Safari register it
    }

    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [selectedMenu]);

  // Get flags data using the API
  const { data: flagsData, isLoading: isFlagsLoading } =
    api.post.getFlags.useQuery({
      storeId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    }) as APIResponseFlags;

  return (
    <>
      {(isCategoriesLoading || isFlagsLoading) && (
        <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-8" />
      )}
      <div className="flex flex-col mx-auto w-full h-screen bg-gray-100 max-w-md overflow-hidden">
        <Header />
        <div className="flex flex-1 overflow-hidden relative">
          <div className="absolute inset-0 bg-cover bg-center z-0" />
          <div className="flex flex- w-full relative z-10">
            <Navigation
              categories={
                sortedCategories
                  .filter((category) => category.products.length > 0)
                  .map((category) => ({
                    id: category.categoryId,
                    name:
                      category.categoryDisplayName !== ""
                        ? category.categoryDisplayName
                        : category.categoryName,
                    imageActive: category.categoryImageActive,
                    imageInactive: category.categoryImageInactive,
                    categorySeq: category.categorySeq,
                  })) || []
              }
              activeCategory={activeCategory}
              onCategoryClick={handleCategoryClick}
            />
            <main
              ref={mainContentRef}
              className="flex-1 px-4 pb-36 overflow-y-auto bg-white bg-opacity-80"
              style={{
                scrollbarWidth: "none",
                backgroundImage: "url(/images/menubackground.png)",
              }}
            >
              <div className="sticky top-0 z-30 mb-4 -mx-4 px-4 pt-4 pb-3 bg-white">
                <div className="relative flex items-center">
                  <input
                    ref={searchInputRef}
                    type="text"
                    placeholder={translate("Search")}
                    onChange={(e) =>
                      setSearchTerm(e.target.value.toLowerCase())
                    }
                    className="w-full px-4 py-2 pl-10 rounded-xl border border-gray-200 focus:outline-none focus:ring-0 focus:ring-none text-primary"
                  />
                  <Search className="absolute left-3 text-gray-600" size={20} />
                </div>
              </div>

              <div>
                {sortedCategories.map((category) => {
                  const filteredProducts = category.products.filter((item) =>
                    item.name.toLowerCase().includes(searchTerm),
                  );

                  return filteredProducts.length > 0 ? (
                    <div
                      className="flex flex-col text-primary"
                      key={category.categoryId}
                      id={category.categoryId}
                      ref={(el) => {
                        categoryRefs.current[category.categoryId] = el;
                      }}
                    >
                      <h2 className="text-2xl font-bold mb-4 font-secondary">
                        {category.categoryDisplayName ||
                          category.categoryName
                            .split(" ")
                            .map(
                              (word) =>
                                word.charAt(0).toUpperCase() +
                                word.slice(1).toLowerCase(),
                            )
                            .join(" ")}
                      </h2>

                      {filteredProducts.map((item, productIndex) => {
                        const enhancedItem = {
                          ...item,
                          flags: (
                            flagsData?.filter(
                              (flag) => flag.productCode === item.id,
                            ) || []
                          ).map((flag) => ({
                            flagName: flag.flagName,
                            flagProp: flag.flagProp,
                            flagImage: flag.flagImage,
                          })),
                        };

                        return (
                          <FoodItemComponent
                            key={`${category.categoryId}-${enhancedItem.id}-${productIndex}`}
                            item={enhancedItem}
                            onSelect={setSelectedMenu}
                          />
                        );
                      })}
                    </div>
                  ) : null;
                })}
              </div>
            </main>
          </div>

          <div className="fixed bottom-0 w-full max-w-md z-20">
            {/* <CartSheet>
              <Button className="shadow-lg shadow-primary/70 bg-primary text-secondary rounded-full w-14 h-14 flex items-center justify-center absolute bottom-28 right-4">
                <img
                  loading="lazy"
                  src={theme.data?.cartIcon ?? "/images/CartBasket.svg"}
                  alt="Cart"
                  className="w-8 h-8"
                />
                {itemCount > 0 && (
                  <span className="absolute -top-2 -right-2 bg-red-500 text-white rounded-full h-6 w-6 flex items-center justify-center text-sm font-bold">
                    {itemCount}
                  </span>
                )}
              </Button>
            </CartSheet> */}
            <Footer activePage={translate("Pickup")} />
          </div>
          <PickupOrDelivery
            isOpen={showPickupDeliverySheet}
            onClose={() => setShowPickupDeliverySheet(false)}
          />
          {/* <SelectOutletSheet
          open={showOutletSheet}
          onClose={() => {
            setShowOutletSheet(false);
            router.push("/menu/pickup");
          }}
        />
        <SelectAddressSheet
          open={showDeliverySheet}
          onClose={() => {
            setShowDeliverySheet(false);
            router.push("/menu/delivery");
          }}
        /> */}
        </div>

        {/* <MenuItemDetails
          isOpen={!!selectedMenu}
          onOpenChange={() => setSelectedMenu(undefined)}
          item={selectedMenu}
        ></MenuItemDetails> */}
      </div>
    </>
  );
}

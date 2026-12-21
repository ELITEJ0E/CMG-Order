"use client";

import {
  useState,
  useRef,
  useEffect,
  useLayoutEffect,
  useCallback,
  useContext,
} from "react";
import { useRouter } from "next/navigation";
import { cn } from "@/lib/utils";
import SubNavBar from "@/app/SubNavBar";
import CartSheet from "@/app/menu/CartSheet";
import OutletSheet from "@/app/home/SelectOutletSheet";
import { MapScriptPreloader } from "@/app/map/MapProvider";
import { DateTimePicker } from "../DateTimePicker";
import AddedToBagSheet from "@/app/menu/AddedToBagSheet";
import { usePathname } from "next/navigation";
import Cookies from "js-cookie";
import { useAppContext } from "@/app/context/AppContext";
import type { ComboMealData } from "@/app/context/AppContext";
import { format } from "date-fns";
import { api } from "@/trpc/react";
import { ThemeContext, useTheme } from "@/app/context/ThemeContext";
import { MealOptionSheet } from "@/app/menu/MealOptionSheet";
import { motion } from "framer-motion";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import React from "react";
import LoadingAnimation from "@/components/loadingAnimation";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { trackPageView, trackEvent } from "@/lib/analytics-init";
import { ChevronUp } from "lucide-react";
import { toast } from "sonner";
import { Toast } from "@/components/ui/toast";
import { type MenuItemProps } from "@/models/menuItemModel";
import { v4 as uuid } from "uuid";
import { env } from "process";

type DiningMode = "eat-in" | "to-go";

interface Outlet {
  id: number;
  name: string;
  address: string;
  hours: string;
  phone: string;
  isOpen: boolean;
  distance?: string;
  lat?: number;
  lng?: number;
  image?: string;
}

export interface MenuItem {
  image: string;
  id: string;
  price: number;
  name: string;
  category: string;
  categoryID?: number;
  desc: string;
  sizeID: string;
  sizeCode: string;
  sizeName: string;
  type: string;
  tierNo: number;
  storeBrand: string;
  productCode: string;
  rating: string;
  isNotBlock: string;
  histOrderQty: number;
  packaging: Packaging;
  productWeight: number;
  campaign: Campaign;
  badge?: string;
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

type Coordinates = {
  lat: number;
  lng: number;
};

type ReorderListResponse = {
  reorderList: ReorderItem[];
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

interface PendingCartItem {
  menuItem: MenuItem;
  quantity: number;
  bread: string;
  secondBread: string;
  cheeseOption: string;
  vegetables: string[];
  vegetableDetails: Record<string, string>;
  sauces: string[];
  drink: string;
  snacks: string[];
  snackDetails: Record<string, number>;
  remarks: string;
  sizeId?: string;
  toppingPrice?: number;
  toppingSelections?: Record<
    string,
    {
      selectedIds: string[];
      subtitles: Record<string, string>;
    }
  >;
  mealData?: {
    mealName: string;
    mealPrice: number;
    mealToppingList: string;
    mealToppingPrice: number;
    mealDrink: string;
    mealDrinkCode: string;
    mealSnackNames: string[];
    mealSelections?: Record<
      string,
      {
        selectedIds: string[];
        subtitles: Record<string, string>;
      }
    >;
  };
  fullPrice?: number;
}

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

type Store = {
  storeId: string;
  storeCode: string;
  storeBrand: string;
  storeName: string;
  storeName2: string;
  storeAddress: string;
  postcode: string;
  storePhoneNo: string | null;
  storeTel: string;
  storeFax: string;
  storeEmail: string;
  storeLat: string;
  storeLon: string;
  storeImage: string | null;
  storeTierNo: string;
  recipeTierNo: string;
  storeType: string;
  storeActive: string;
  isBusy: string;
  operationStart: string;
  operationEnd: string;
  serviceHours: string;
  tax1Applicable: string;
  tax2Applicable: string;
  tax1: number | null;
  tax2: number | null;
  taxType: string;
  currencyCode: string;
  currencySymbol: string;
  serviceType: string;
  isCultery: string;
  isDisplay: number;
  storeTypeDeliveryOpsStart: string;
  storeTypeDeliveryOpsEnd: string;
  storeTypePickUpOpsStart: string;
  storeTypePickUpOpsEnd: string;
  storeTypePickUpInterval_Mins: number;
  storeTypePickUpFirstInterval_Mins: number;
  storeTypeDeliveryInterval_Mins: number;
  storeTypeDeliveryFirstInterval_Mins: number;
  storeTypePickUpEstimated_Mins: number;
  storeTypeDeliveryEstimated_Mins: number;
  storeTypeOrderPeriod_Days: number;
  storeTypeCustInterval_Mins: number;
  storePickupTimeSlot: string;
  storeDeliveryTimeSlot: string;
  storeReservationTimeSlot: string;
  storeReservationTimeFrame: number;
  storeReservationCapacity: number;
  storeReservationFirstInterval: string;
  storeReservationInterval: number;
  storeReservationGracePeriod: number;
  createdBy: string;
  createdStamp: string;
  modifiedBy: string;
  modifiedStamp: string;
  dataStamp: string;
};

const authCookies = Cookies.get("accountId");

// const RECENT_ORDERS: RecentOrder[] = [
//   {
//     id: "ro1",
//     outletName: "Recent Orders",
//     itemName: "6-Inch Italian B.M.T.",
//     itemCount: 6,
//   },
// ];
function SearchBar({
  value,
  onChange,
  onClear,
  onEnterPress,
  placeholder,
  resultCount,
  highlightIndex,
  searchBarRef,
}: {
  value: string;
  onChange: (value: string) => void;
  onClear: () => void;
  onEnterPress: () => void;
  placeholder: string;
  resultCount?: number;
  highlightIndex?: number;
  searchBarRef: React.RefObject<HTMLDivElement | null>;
}) {
  const inputRef = useRef<HTMLInputElement>(null);

  return (
    <div
      ref={searchBarRef}
      className="sticky top-0 z-30 px-3 py-2 bg-primary border-b border-gray-100 shadow-sm"
    >
      <div className="relative flex items-center h-11 border border-tertiary rounded-full bg-gray-50">
        <svg
          className="absolute left-3 text-primary-foreground/50"
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
        >
          <circle cx="11" cy="11" r="8" />
          <path d="m21 21-4.3-4.3" />
        </svg>
        <input
          ref={inputRef}
          type="text"
          placeholder={placeholder}
          className="w-full h-full pl-10 pr-20 text-[16px] text-primary-foreground placeholder-primary-foreground/50 rounded-full focus:outline-none focus:ring-2 focus:ring-tertiary bg-transparent"
          value={value}
          onChange={(e) => onChange(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              inputRef.current?.blur();
              onEnterPress();
            }
          }}
        />
        <div className="absolute right-1 flex items-center gap-1">
          {value && resultCount !== undefined && (
            <span className="text-xs text-primary-foreground/50 font-medium px-1">
              {highlightIndex !== undefined && resultCount
                ? `${highlightIndex + 1}/${resultCount}`
                : `${resultCount} ${resultCount === 1 ? "item" : "items"}`}
            </span>
          )}
          {value && (
            <button
              onClick={onClear}
              className="p-1.5 text-primary-foreground/50 hover:text-primary-foreground"
            >
              <svg
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
              >
                <path d="M18 6 6 18" />
                <path d="m6 6 12 12" />
              </svg>
            </button>
          )}
        </div>
      </div>
    </div>
  );
}

function MenuCard({
  item,
  onClick,
  isInCart,
  quantity,
  isHighlighted,
}: {
  item: MenuItem;
  onClick: () => void;
  isInCart: boolean;
  quantity: number;
  isHighlighted?: boolean;
}) {
  const theme = useContext(ThemeContext);
  const [imgError, setImgError] = useState(false);
  const isOutOfStock = item.isNotBlock === "A" ? false : true;
  const { translate } = useTranslation();

  const defaultImage = `${process.env.NEXT_PUBLIC_PRODUCT_IMAGE_BUCKET}ItemDefaultImage.svg`;

  console.log(defaultImage, "defaultImage");

  return (
    <div
      onClick={isOutOfStock ? undefined : onClick}
      className={cn(
        "cursor-pointer active:scale-95 transition-transform relative",
        isOutOfStock && "cursor-not-allowed opacity-60",
        isHighlighted && "ring-2 ring-tertiary ring-offset-2",
      )}
    >
      <div className="relative w-full overflow-hidden rounded-xl">
        <div className="aspect-square">
          {item.image && !imgError ? (
            <img
              src={item.image}
              alt={item.name}
              className={cn(
                "w-full h-full object-cover",
                isOutOfStock && "opacity-50",
              )}
              onError={() => setImgError(true)}
            />
          ) : (
            <img
              src={defaultImage}
              alt={item.name}
              className={cn(
                "w-full h-full object-cover",
                isOutOfStock && "opacity-50",
              )}
            />
          )}
        </div>
        {item.badge && !isOutOfStock && (
          <span
            className="absolute top-2 right-2 px-2.5 py-0.5 text-xs font-extrabold rounded-full z-10"
            style={{ background: "#009A44", color: "white", fontSize: 11 }}
          >
            {item.badge}
          </span>
        )}

        {isOutOfStock && (
          <div className="absolute bottom-0 left-0 right-0 bg-primary-foreground py-0.5 text-center rounded-b-xl">
            <span className="text-primary text-xs font-medium">
              Out of Stock
            </span>
          </div>
        )}
        {isInCart && !isOutOfStock && authCookies && (
          <div className="absolute bottom-2 right-2 bg-primary rounded-full min-w-[24px] h-6 px-1.5 flex items-center justify-center border border-tertiary-foreground shadow-sm">
            <span className="text-tertiary font-bold text-sm">{quantity}</span>
          </div>
        )}
      </div>
      <div className="mt-2 px-1 py-2 rounded-lg bg-gradient-to-b from-primary to-gray-50">
        <h3
          className={cn(
            "font-bold text-primary-foreground leading-tight text-sm",
            isOutOfStock && "text-primary-foreground/60",
          )}
        >
          {item.name}
        </h3>
        <p
          className={cn(
            "text-gray-800 font-normal mt-0.5 text-sm",
            isOutOfStock && "text-gray-500",
          )}
        >
          {theme.data?.currency}{" "}
          {item.campaign?.overridePrice ? (
            <>
              <span className="line-through text-primary-foreground mr-1">
                {item.price.toFixed(2)}
              </span>
              <span className="font-normal text-primary-foreground">
                {item.campaign.overridePrice.toFixed(2)}
              </span>
            </>
          ) : (
            item.price.toFixed(2)
          )}
        </p>
      </div>
    </div>
  );
}

function TopNavBar({
  diningMode,
  setDiningMode,
  displayTime,
  selectedOutlet,
  onDateTimeClick,
  onOutletClick,
  setOrderType,
  onDiningModeChange,
}: {
  diningMode: DiningMode;
  setDiningMode: (mode: DiningMode) => void;
  displayTime: string;
  selectedOutlet: Outlet | null;
  onDateTimeClick: () => void;
  onOutletClick: () => void;
  setOrderType: (type: string) => void;
  onDiningModeChange: (mode: DiningMode) => void;
}) {
  const { translate } = useTranslation();
  const outletViewportRef = useRef<HTMLSpanElement | null>(null);
  const outletTextRef = useRef<HTMLSpanElement | null>(null);
  const outletNameMeasureRef = useRef<HTMLSpanElement | null>(null);
  const [outletTextWidth, setOutletTextWidth] = useState(0);
  const [outletOverflowDistance, setOutletOverflowDistance] = useState(0);
  const outletMarqueeGap = 32;

  const measureOutletText = useCallback(() => {
    const viewport = outletViewportRef.current;
    const text = outletNameMeasureRef.current;
    if (!viewport || !text) return;

    setOutletTextWidth(text.offsetWidth);
    setOutletOverflowDistance(
      Math.max(0, text.offsetWidth - viewport.clientWidth),
    );
  }, []);

  useLayoutEffect(() => {
    measureOutletText();
  }, [measureOutletText, selectedOutlet?.name]);

  useEffect(() => {
    const viewport = outletViewportRef.current;
    if (!viewport) return;

    const observer = new ResizeObserver(measureOutletText);
    observer.observe(viewport);
    return () => observer.disconnect();
  }, [measureOutletText]);

  const outletName = selectedOutlet?.name ?? translate("SelectOutlet");

  return (
    <header className="flex-shrink-0 flex items-center px-4 py-3 gap-3 bg-tertiary">
      <div className="flex items-center rounded-full p-1 gap-1 flex-shrink-0 bg-primary relative">
        {(["eat-in", "to-go"] as const).map((mode) => (
          <button
            key={mode}
            onClick={() => onDiningModeChange(mode)}
            className={cn(
              "relative z-10 px-4 py-1.5 rounded-full text-sm font-bold transition-colors duration-200",
              diningMode === mode
                ? mode === "eat-in"
                  ? "text-primary"
                  : "text-primary-foreground"
                : "text-primary-foreground/60 hover:text-primary-foreground/80",
            )}
          >
            {mode === "eat-in" ? translate("EatIn") : translate("ToGo")}
            {diningMode === mode && (
              <motion.div
                layoutId="dining-pill"
                className={cn(
                  "absolute inset-0 rounded-full -z-10",
                  mode === "eat-in" ? "bg-tertiary" : "bg-tertiary-foreground",
                )}
                transition={{ type: "spring", stiffness: 500, damping: 40 }}
              />
            )}
          </button>
        ))}
      </div>

      <div className="flex-1 flex flex-col min-w-0">
        <button className="text-left" onClick={onDateTimeClick}>
          <span className="text-primary/80 text-xs">
            {diningMode === "eat-in" ? (
              <>
                {translate("EatIn")}{" "}
                <span className="font-bold underline text-primary">
                  {displayTime}
                </span>{" "}
                {translate("At")}
              </>
            ) : (
              <>
                {translate("ToGo")}{" "}
                <span className="font-bold underline text-primary">
                  {displayTime}
                </span>{" "}
                {translate("At")}
              </>
            )}
          </span>
        </button>
        <button
          className="flex items-center gap-1.5 mt-0.5 min-w-0"
          onClick={onOutletClick}
          aria-label={outletName}
          title={outletName}
        >
          <span
            ref={outletViewportRef}
            className="flex-1 min-w-0 overflow-hidden whitespace-nowrap text-left"
          >
            <span
              ref={outletNameMeasureRef}
              aria-hidden="true"
              className="pointer-events-none absolute whitespace-nowrap text-primary font-bold text-base opacity-0"
            >
              {outletName}
            </span>
            <motion.span
              ref={outletTextRef}
              key={outletName}
              className="inline-flex whitespace-nowrap text-primary font-bold text-base"
              animate={
                outletOverflowDistance > 0
                  ? { x: [0, -(outletTextWidth + outletMarqueeGap)] }
                  : { x: 0 }
              }
              transition={
                outletOverflowDistance > 0
                  ? {
                      duration: Math.max(
                        4,
                        (outletTextWidth + outletMarqueeGap) / 32,
                      ),
                      repeat: Infinity,
                      repeatType: "loop",
                      repeatDelay: 0.5,
                      ease: "linear",
                    }
                  : { duration: 0 }
              }
            >
              <span>{outletName}</span>
              {outletOverflowDistance > 0 && (
                <span aria-hidden="true" className="ml-8">
                  {outletName}
                </span>
              )}
            </motion.span>
          </span>
          <svg
            width="16"
            height="16"
            viewBox="0 0 16 16"
            fill="none"
            className="flex-shrink-0"
          >
            <path
              d="M11 2.5L13.5 5L5.5 13H3V10.5L11 2.5Z"
              stroke="primary"
              strokeWidth="1.4"
              strokeLinejoin="round"
            />
            <path
              d="M9.5 4L12 6.5"
              stroke="primary"
              strokeWidth="1.4"
              strokeLinecap="round"
            />
          </svg>
        </button>
      </div>
    </header>
  );
}

function CategorySidebar({
  categories,
  selectedCategory,
  onCategoryClick,
  sidebarRef,
  isLoading,
}: {
  categories: string[];
  selectedCategory: string;
  onCategoryClick: (cat: string) => void;
  sidebarRef: React.RefObject<HTMLDivElement | null>;
  isLoading?: boolean;
}) {
  return (
    <div
      ref={sidebarRef}
      className="flex-shrink-0 overflow-y-auto bg-gray-50 border-r border-gray-100"
      style={{
        scrollbarWidth: "none",
        paddingTop: 0,
        paddingBottom: 80,
        width: "100px",
        minWidth: "90px",
        maxWidth: "110px",
      }}
    >
      {isLoading ? (
        <div className="flex flex-col gap-1 py-2">
          {Array.from({ length: 12 }).map((_, i) => (
            <div key={i} className="w-full flex justify-center py-3.5">
              <div
                className="h-3 rounded-full bg-gray-200 animate-pulse"
                style={{
                  width: `${65 + Math.floor(Math.random() * 20)}%`,
                  animationDelay: `${i * 100}ms`,
                }}
              />
            </div>
          ))}
        </div>
      ) : (
        categories.map((cat) => {
          const isActive = selectedCategory === cat;
          return (
            <button
              key={cat}
              onClick={() => onCategoryClick(cat)}
              className={cn(
                "w-full text-center px-2 py-3.5 text-xs font-normal transition-colors leading-tight break-words",
                isActive
                  ? "text-tertiary font-bold bg-primary border-r-2 border-tertiary"
                  : "text-primary-foreground/50 hover:bg-gray-100",
              )}
            >
              {cat}
            </button>
          );
        })
      )}
    </div>
  );
}

function HeroBanner() {
  const theme = useTheme();
  const bannerImage = theme?.data?.promoBannerImage?.trim() ?? "";
  if (!bannerImage) return null;
  return (
    <div className="w-full">
      <img
        src={bannerImage}
        alt="Promotion banner"
        className="block h-auto w-full"
      />
    </div>
  );
}

function CategorySection({
  category,
  items,
  getItemQuantity,
  onItemClick,
  categoryRefs,
  highlightedItemCode,
}: {
  category: string;
  items: MenuItem[];
  getItemQuantity: (id: string) => number;
  onItemClick: (item: MenuItem) => void;
  categoryRefs: React.MutableRefObject<Record<string, HTMLDivElement | null>>;
  highlightedItemCode?: string | null;
}) {
  return (
    <div
      key={category}
      ref={(el) => {
        categoryRefs.current[category] = el;
      }}
      className="mb-6 px-3"
    >
      <div className="mb-3 pt-2">
        <span className="inline-block px-5 py-2 rounded-full bg-tertiary text-primary font-extrabold text-sm uppercase tracking-wide">
          {category}
        </span>
      </div>
      <div className="grid grid-cols-2 gap-3">
        {items.map((item) => {
          const quantity = getItemQuantity(item.id);
          return (
            <MenuCard
              key={item.id}
              item={item}
              onClick={() => onItemClick(item)}
              isInCart={quantity > 0}
              quantity={quantity}
              isHighlighted={highlightedItemCode === item.productCode}
            />
          );
        })}
      </div>
    </div>
  );
}

function CheckoutButton({
  total,
  onClick,
}: {
  total: number;
  onClick: () => void;
}) {
  const { translate } = useTranslation();

  return (
    <div className="absolute bottom-20 left-0 right-0 z-40 flex justify-center px-4 pointer-events-none">
      <div className="w-full max-w-[calc(100%-100px)] ml-[100px] pointer-events-auto">
        <button
          onClick={onClick}
          className="w-full py-3 px-4 sm:px-6 rounded-full font-bold text-primary-foreground text-base sm:text-lg flex items-center justify-center gap-2 active:scale-95 transition-all shadow-lg whitespace-nowrap"
          style={{ background: "#F5C518", border: "2px solid #F5C518" }}
        >
          {translate("Checkout")} ·
          <span className="font-extrabold text-primary-foreground">
            RM {total.toFixed(2)}
          </span>
        </button>
      </div>
    </div>
  );
}

function BottomNav() {
  return (
    <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
      <SubNavBar activePage="Menu" />
    </div>
  );
}

const trackCategoryClick = (
  categoryName: string,
  position: number,
  diningMode: string,
) => {
  trackEvent("category_click", {
    category_name: categoryName,
    category_position: position,
    dining_mode: diningMode,
  });
};

const trackMenuItemClick = (
  item: MenuItem,
  diningMode: string,
  selectedOutlet: string,
) => {
  trackEvent("menu_item_click", {
    item_name: item.name,
    item_id: item.id,
    item_category: item.category,
    item_price: item.price,
    has_promotion: !!item.campaign?.overridePrice,
    promotion_price: item.campaign?.overridePrice || 0,
    promotion_type: item.campaign?.type || "none",
    badge: item.badge ?? "none",
    dining_mode: diningMode,
    outlet: selectedOutlet,
  });
};

const trackDiningModeChange = (
  from: string,
  to: string,
  cartCleared: boolean,
) => {
  trackEvent("dining_mode_change", {
    from_mode: from,
    to_mode: to,
    cart_cleared: cartCleared,
  });
};

const trackCartOpen = (itemCount: number, cartTotal: number) => {
  trackEvent("cart_open", {
    item_count: itemCount,
    cart_total: cartTotal,
  });
};

const trackOutletSheetOpen = () => {
  trackEvent("outlet_sheet_open");
};

const trackDateTimePickerOpen = () => {
  trackEvent("datetime_picker_open");
};

const trackAddedToBag = (itemName: string, totalPrice: number) => {
  trackEvent("added_to_bag_view", {
    item_name: itemName,
    total_price: totalPrice,
  });
};

export default function SubwayMenuPage() {
  const router = useRouter();
  // const searchParams = useSearchParams();
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const utils = api.useUtils();
  const [diningMode, setDiningMode] = useState<DiningMode>("to-go");
  const pendingDiningModeRef = useRef<DiningMode | null>(null);
  const [selectedCategory, setSelectedCategory] = useState("What's New");
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const [isChoiceSheetOpen, setIsChoiceSheetOpen] = useState(false);
  const [selectedChoiceItem, setSelectedChoiceItem] = useState<MenuItem | null>(
    null,
  );
  const [pendingUpselling, setPendingUpselling] = useState<
    ComboMealData[] | null
  >(null);
  const {
    selectedPickupOutlet,
    setOrderType: setAppOrderType,
    orderType,
    cart,
    setCart,
    selectedDateTime,
    setSelectedDateTime,
    setComboMealsDataCache,
    setOrderType,
    setSelectedPickupOutlet,
    setStoreId,
    setOrderTypeMenuPricing,
    setSelectedVouchers,
    setItemPackaging,
    isPickupOutletValid,
  } = useAppContext();

  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [isChangeOrderTypeDialogOpen, setIsChangeOrderTypeDialogOpen] =
    useState(false);
  const [isReording, setIsReording] = useState(false);
  const [isSelectStoreDialogOpen, setIsSelectStoreDialogOpen] = useState(false);
  const [isSelectTimeDialogOpen, setIsSelectTimeDialogOpen] = useState(false);
  const [pendingReorderOrder, setPendingReorderOrder] =
    useState<RecentOrder | null>(null);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [storeName, setStoreName] = useState("");

  useEffect(() => {
    trackPageView(window.location.pathname, "Menu Page");

    trackEvent("menu_page_view", {
      dining_mode: diningMode,
      outlet: selectedPickupOutlet?.name ?? "none",
      cart_items_count: cart.length,
    });
  }, []);

  useEffect(() => {
    if (selectedPickupOutlet?.isOpen === false && !selectedDateTime) {
      setSelectedDateTime(null);
    }
  }, [selectedPickupOutlet?.isOpen, selectedDateTime]);

  // If the stored selectedDateTime has already passed, reset to null
  useEffect(() => {
    if (selectedDateTime && new Date(selectedDateTime).getTime() < Date.now()) {
      setSelectedDateTime(null);
    }
  }, [selectedDateTime]);

  const getSelectedDate = useCallback(() => {
    if (!selectedDateTime) {
      return translate("Today");
    }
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
    if (!selectedDateTime) {
      return "NOW";
    }
    const dt = new Date(selectedDateTime);
    const now = new Date();
    if (
      dt.toDateString() === now.toDateString() &&
      dt.getTime() < now.getTime()
    ) {
      return "NOW";
    }
    const hours = dt.getHours();
    const minutes = dt.getMinutes();
    const ampm = hours >= 12 ? "PM" : "AM";
    const displayHour = hours > 12 ? hours - 12 : hours === 0 ? 12 : hours;
    return `${displayHour}:${String(minutes).padStart(2, "0")} ${ampm}`;
  }, [selectedDateTime]);

  const getDisplayTime = useCallback(() => {
    if (!selectedDateTime) {
      return `${translate("Today")}, NOW`;
    }
    const dt = new Date(selectedDateTime);
    const now = new Date();
    if (
      dt.toDateString() === now.toDateString() &&
      dt.getTime() < now.getTime()
    ) {
      return `${translate("Today")}, NOW`;
    }
    return `${getSelectedDate()}, ${getSelectedTime()}`;
  }, [selectedDateTime, getSelectedDate, getSelectedTime, translate]);

  const selectedOutlet: Outlet | null = selectedPickupOutlet
    ? {
        id: Number(selectedPickupOutlet.id),
        name: selectedPickupOutlet.name ?? "",
        address: selectedPickupOutlet.address ?? "",
        hours: selectedPickupOutlet.hours ?? "",
        phone: selectedPickupOutlet.phone ?? "",
        isOpen: selectedPickupOutlet.isOpen ?? false,
        distance: selectedPickupOutlet.distance ?? undefined,
        lat: selectedPickupOutlet.lat ?? 0,
        lng: selectedPickupOutlet.lng ?? 0,
        image: selectedPickupOutlet.image ?? undefined,
      }
    : null;
  const [isAddedToBagOpen, setIsAddedToBagOpen] = useState(false);
  const [lastAddedItem, setLastAddedItem] = useState<{
    name: string;
    image?: string;
    customizations: {
      bread?: string;
      vegetables?: string[];
      sauce?: string;
      drink?: string;
      snacks?: string[];
      specialRequest?: string;
      mealUpgrade?: string;
    };
    totalPrice: number;
  } | null>(null);

  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const storeId = selectedOutlet?.id?.toString() ?? "";
  const categoryRefs = useRef<Record<string, HTMLDivElement | null>>({});
  const mainScrollRef = useRef<HTMLDivElement | null>(null);
  const sidebarRef = useRef<HTMLDivElement | null>(null);
  const searchBarRef = useRef<HTMLDivElement | null>(null);
  const isOrderSubmitting = useRef(false);

  const saveMenuScrollPosition = useCallback(() => {
    if (mainScrollRef.current) {
      sessionStorage.setItem(
        "menuScrollPosition",
        mainScrollRef.current.scrollTop.toString(),
      );
      sessionStorage.setItem("menuActiveCategory", selectedCategory);
    }

    if (sidebarRef.current) {
      sessionStorage.setItem(
        "menuSidebarScrollPosition",
        sidebarRef.current.scrollTop.toString(),
      );
    }
  }, [selectedCategory]);

  const programmaticScrollTargetRef = useRef<string | null>(null);

  const getCategoryScrollOffset = useCallback(
    () => (searchBarRef.current?.offsetHeight ?? 60) + 70,
    [],
  );

  const pathname = usePathname();
  const [tempOrderType, setTempOrderType] = useState("");

  const [searchQuery, setSearchQuery] = useState("");
  const [isSearching, setIsSearching] = useState(false);
  const [highlightedResultIndex, setHighlightedResultIndex] = useState(-1);
  const [showScrollTop, setShowScrollTop] = useState(false);
  const isReorderClickLockRef = useRef(false); // NEW — guards the outer handleReorder entry point
  const isReorderingRef = useRef(false);

  const referenceOrderDateTime = React.useMemo(() => {
    const getMalaysiaISOString = (date: Date) => {
      // shift the UTC time forward by 8 hours, then strip the Z since this is now MYT wall-clock time
      const malaysiaTime = new Date(date.getTime() + 8 * 60 * 60 * 1000);
      return malaysiaTime.toISOString().replace("Z", "");
    };

    if (selectedDateTime) {
      return getMalaysiaISOString(new Date(selectedDateTime));
    }

    const now = new Date();
    now.setSeconds(0, 0);
    now.setMinutes(Math.floor(now.getMinutes() / 5) * 5);

    return getMalaysiaISOString(now);
  }, [selectedDateTime]);

  const {
    data: categoriesData,
    isLoading: isMenuLoading,
    isFetching: isMenuFetching,
  } =
    api.get.getAllCateogories.useQuery(
      {
        storeid: storeId,
        lang: "EN",
        orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
        storeBrand: storeBrand,
        orderDateTime: referenceOrderDateTime,
      },
      {
        enabled: !!storeBrand && !!storeId && !!orderType,
        staleTime: 1000 * 60 * 10,
        gcTime: 1000 * 60 * 30,
      },
    );

  const { data: timeControlData } = api.get.getMenuTimeControlProducts.useQuery(
    {
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      orderType: diningMode === "eat-in" ? "EATIN" : "PICKUP",
    },
    {
      enabled: !!orderType && !!process.env.NEXT_PUBLIC_BRAND_ID,
      staleTime: 1000 * 60 * 5, // 5 min
      gcTime: 1000 * 60 * 15, // 15 min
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
        enabled: true,
      },
    );

  const getReferenceTime = useCallback((): string => {
    const dateToCheck = selectedDateTime ?? new Date();
    return dateToCheck.toLocaleTimeString("en-GB", {
      hour12: false,
      hour: "2-digit",
      minute: "2-digit",
      timeZone: "Asia/Kuala_Lumpur",
    });
  }, [selectedDateTime]);

  const isProductAvailableAtTime = useCallback(
    (productCode: string): boolean => {
      if (!timeControlData?.menuTimeControlProducts) return true;

      const timeControls = timeControlData.menuTimeControlProducts.filter(
        (tc) => tc.productCode === productCode,
      );

      if (timeControls.length === 0) return true;

      const referenceTime = getReferenceTime();

      return timeControls.some(
        (tc) =>
          referenceTime >= tc.validStartNow && referenceTime <= tc.validEndNow,
      );
    },
    [timeControlData, getReferenceTime],
  );

  const sortedCategories = React.useMemo(() => {
    return (categoriesData?.categories ?? [])
      .filter((cat) => cat.products?.length)
      .sort((a, b) => (a.categorySeq ?? 0) - (b.categorySeq ?? 0));
  }, [categoriesData]);

  const allMenuItems: Record<string, MenuItem[]> = React.useMemo(() => {
    const items: Record<string, MenuItem[]> = {};
    sortedCategories.forEach((cat) => {
      const catName = cat.categoryDisplayName || cat.categoryName;
      const catID = Number(cat.categoryId);
      items[catName] = [...(cat.products ?? [])]
        .sort((a, b) => (a.productSeq ?? 999) - (b.productSeq ?? 999))
        .map((p) => ({
          image: p.image,
          id: p.id,
          price: p.price,
          name: p.name,
          category: catName,
          categoryID: catID,
          desc: p.desc,
          sizeID: p.sizeID,
          sizeName: p.sizeName,
          type: p.type,
          tierNo: p.tierNo,
          storeBrand: p.storeBrand,
          productCode: p.productCode,
          rating: p.rating,
          isNotBlock: p.isNotBlock,
          histOrderQty: p.histOrderQty,
          packaging: p.packaging,
          productWeight: p.productWeight,
          sizeCode: p.sizeCode,
          campaign: p.campaign,
        }));
    });
    return items;
  }, [sortedCategories]);

  const allCategoryNames = React.useMemo(() => {
    return sortedCategories.map(
      (cat) => cat.categoryDisplayName || cat.categoryName,
    );
  }, [sortedCategories]);

  const displayCategories = React.useMemo(() => {
    return allCategoryNames.filter((catName) => {
      const items = allMenuItems[catName] || [];
      if (items.length === 0) return false;
      return items.some((item) => isProductAvailableAtTime(item.productCode));
    });
  }, [allCategoryNames, allMenuItems, isProductAvailableAtTime]);

  useEffect(() => {
    const handleOrderSubmitting = () => {
      isOrderSubmitting.current = true;
      // Also clear scroll positions immediately
      sessionStorage.removeItem("menuScrollPosition");
      sessionStorage.removeItem("menuActiveCategory");
      sessionStorage.removeItem("menuSidebarScrollPosition");
    };

    window.addEventListener("orderSubmitting", handleOrderSubmitting);
    return () =>
      window.removeEventListener("orderSubmitting", handleOrderSubmitting);
  }, []);

  useEffect(() => {
    if (
      !isMenuLoading &&
      !isMenuFetching &&
      displayCategories.length > 0 &&
      mainScrollRef.current
    ) {
      const savedCategory = sessionStorage.getItem("menuActiveCategory");
      const savedScrollPosition = sessionStorage.getItem("menuScrollPosition");
      const savedSidebarScrollPosition = sessionStorage.getItem(
        "menuSidebarScrollPosition",
      );

      if (savedCategory || savedScrollPosition) {
        requestAnimationFrame(() => {
          const savedCategoryIsAvailable = Boolean(
            savedCategory && displayCategories.includes(savedCategory),
          );

          if (savedCategory && savedCategoryIsAvailable) {
            setSelectedCategory(savedCategory);
          }

          if (savedScrollPosition !== null && mainScrollRef.current) {
            mainScrollRef.current.scrollTop = parseInt(savedScrollPosition, 10);
          } else if (savedCategoryIsAvailable && savedCategory) {
            const el = categoryRefs.current[savedCategory];
            if (el && mainScrollRef.current) {
              el.scrollIntoView({ block: "start", behavior: "instant" });
            }
          }

          if (savedSidebarScrollPosition && sidebarRef.current) {
            sidebarRef.current.scrollTop = parseInt(
              savedSidebarScrollPosition,
              10,
            );
          }

          sessionStorage.removeItem("menuScrollPosition");
          sessionStorage.removeItem("menuActiveCategory");
          sessionStorage.removeItem("menuSidebarScrollPosition");
        });
      }
    }
  }, [isMenuLoading, isMenuFetching, displayCategories]);

  const displayItems = React.useMemo(() => {
    const filtered: Record<string, MenuItem[]> = {};
    Object.entries(allMenuItems).forEach(([catName, items]) => {
      const availableItems = items.filter((item) =>
        isProductAvailableAtTime(item.productCode),
      );
      if (availableItems.length > 0) {
        filtered[catName] = availableItems;
      }
    });
    return filtered;
  }, [allMenuItems, isProductAvailableAtTime]);

  const searchedItems = React.useMemo(() => {
    if (!searchQuery.trim()) return displayItems;

    // Split query into individual keywords (split by spaces)
    const normalizeSearchText = (value: string) =>
      value
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, " ")
        .trim();
    const keywords = normalizeSearchText(searchQuery).split(/\s+/).filter(Boolean);

    const filtered: Record<string, MenuItem[]> = {};

    Object.entries(displayItems).forEach(([catName, items]) => {
      const matchingItems = items.filter((item) => {
        const nameWords = normalizeSearchText(`${item.name} ${catName}`).split(/\s+/);
        // Match item and category names, including partial words. Excluding
        // descriptions prevents bundled ingredients from adding unrelated hits.
        return keywords.every((keyword) =>
          nameWords.some((word) => word.includes(keyword)),
        );
      });

      if (matchingItems.length > 0) {
        filtered[catName] = matchingItems;
      }
    });

    return filtered;
  }, [displayItems, searchQuery]);

  const totalSearchResults = React.useMemo(() => {
    if (!searchQuery.trim()) return undefined;
    return Object.values(searchedItems).reduce(
      (total, items) => total + items.length,
      0,
    );
  }, [searchedItems, searchQuery]);

  const searchedCategories = React.useMemo(() => {
    return displayCategories.filter((cat) => {
      return (searchedItems[cat]?.length ?? 0) > 0;
    });
  }, [displayCategories, searchedItems]);

  // Flatten all search results into a single ordered list for Enter-key cycling
  const flatSearchResults = React.useMemo(() => {
    if (!searchQuery.trim()) return [];
    const results: { category: string; item: MenuItem }[] = [];
    for (const cat of searchedCategories) {
      const items = searchedItems[cat] || [];
      for (const item of items) {
        results.push({ category: cat, item });
      }
    }
    return results;
  }, [searchQuery, searchedCategories, searchedItems]);

  const handleSearchEnter = useCallback(() => {
    if (flatSearchResults.length === 0) return;

    const nextIndex =
      highlightedResultIndex + 1 >= flatSearchResults.length
        ? 0
        : highlightedResultIndex + 1;
    setHighlightedResultIndex(nextIndex);

    const target = flatSearchResults[nextIndex];
    if (target) {
      const el = categoryRefs.current[target.category];
      if (el) {
        el.scrollIntoView({ behavior: "instant", block: "start" });
      }
    }
  }, [flatSearchResults, highlightedResultIndex]);

  const highlightedItemCode = React.useMemo(() => {
    if (
      highlightedResultIndex < 0 ||
      highlightedResultIndex >= flatSearchResults.length
    )
      return null;
    return flatSearchResults[highlightedResultIndex].item.productCode;
  }, [highlightedResultIndex, flatSearchResults]);

  // Reset highlight index when search query changes
  useEffect(() => {
    setHighlightedResultIndex(-1);
  }, [searchQuery]);

  // Scroll-to-top button visibility
  useEffect(() => {
    const handleScroll = () => {
      if (mainScrollRef.current) {
        const { scrollTop, scrollHeight, clientHeight } = mainScrollRef.current;
        const scrollableDistance = scrollHeight - clientHeight;
        if (scrollableDistance > 0) {
          const scrollPercentage = scrollTop / scrollableDistance;
          setShowScrollTop(scrollPercentage > 0.5);
        } else {
          setShowScrollTop(false);
        }
      }
    };

    const container = mainScrollRef.current;
    if (container) {
      container.addEventListener("scroll", handleScroll);
      handleScroll();
    }
    return () => {
      if (container) container.removeEventListener("scroll", handleScroll);
    };
  }, [searchedItems, searchedCategories]);

  const scrollToTop = () => {
    if (!mainScrollRef.current) return;

    mainScrollRef.current.scrollTo({ top: 0, behavior: "smooth" });

    if (displayCategories.length > 0) {
      setSelectedCategory(displayCategories[0]);
    }
    if (sidebarRef.current) {
      sidebarRef.current.scrollTo({ top: 0, behavior: "smooth" });
    }
  };

  const handleOrderTypeChange = () => {
    trackDiningModeChange(diningMode, tempOrderType, cart.length > 0);
    const nextDiningMode = tempOrderType as DiningMode;
    pendingDiningModeRef.current = nextDiningMode;
    setDiningMode(nextDiningMode);
    setAppOrderType(nextDiningMode);
    setIsChangeOrderTypeDialogOpen(false);

    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(() => {
        window.setTimeout(() => {
          router.replace(`/menu/${nextDiningMode}`, {
            scroll: false,
          });
        }, 220);
      });
    });
  };

  const handleDiningModeChange = (mode: DiningMode) => {
    if (diningMode === mode) return;

    setTempOrderType(mode);
    setIsChangeOrderTypeDialogOpen(true);
  };

  const hasInitializedRef = useRef(false);

  useEffect(() => {
    const handleBeforeNavigate = () => {
      if (isOrderSubmitting.current) return;

      if (mainScrollRef.current) {
        const scrollTop = mainScrollRef.current.scrollTop;
        sessionStorage.setItem("menuScrollPosition", scrollTop.toString());
        sessionStorage.setItem("menuActiveCategory", selectedCategory);
      }

      if (sidebarRef.current) {
        sessionStorage.setItem(
          "menuSidebarScrollPosition",
          sidebarRef.current.scrollTop.toString(),
        );
      }
    };

    window.addEventListener("beforeunload", handleBeforeNavigate);

    return () => {
      window.removeEventListener("beforeunload", handleBeforeNavigate);
    };
  }, [selectedCategory]);

  useEffect(() => {
    if (hasInitializedRef.current) return;

    hasInitializedRef.current = true;
  }, []);

  useEffect(() => {
    if (
      displayCategories.length > 0 &&
      !displayCategories.includes(selectedCategory)
    ) {
      setSelectedCategory(displayCategories[0] ?? "What's New");
    }
  }, [displayCategories, selectedCategory]);

  useEffect(() => {
    const promoItemId = sessionStorage.getItem("promoItemId");
    if (promoItemId) return;

    if (!isPickupOutletValid()) {
      setSelectedPickupOutlet(null);
      setIsOutletSheetOpen(true);
    }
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
          console.log("Location permission granted");
        },
        (error) => {
          console.log("Location permission denied or error:", error.message);
          sessionStorage.setItem("locationRequested", "true");
        },
        { enableHighAccuracy: false, timeout: 5000, maximumAge: 300000 },
      );
    }
  }, []);

  useEffect(() => {
    const promoMenuLinkId = sessionStorage.getItem("promoMenuLinkId");
    if (
      !promoMenuLinkId ||
      isMenuLoading ||
      !categoriesData ||
      Object.keys(allMenuItems).length === 0
    ) {
      return;
    }

    const matchingItem = Object.values(allMenuItems)
      .flat()
      .find(
        (item) =>
          item.id === promoMenuLinkId || item.productCode === promoMenuLinkId,
      );
    const matchingCategory = sortedCategories.find(
      (category) => String(category.categoryId) === promoMenuLinkId,
    );

    sessionStorage.removeItem("promoMenuLinkId");

    if (matchingItem) {
      sessionStorage.setItem("promoItemId", promoMenuLinkId);
    } else if (matchingCategory) {
      sessionStorage.setItem("promoCategoryId", promoMenuLinkId);
    }
  }, [allMenuItems, categoriesData, isMenuLoading, sortedCategories]);

  useEffect(() => {
    const promoCategoryId = sessionStorage.getItem("promoCategoryId");
    if (
      promoCategoryId &&
      !isMenuLoading &&
      displayCategories.length > 0 &&
      mainScrollRef.current
    ) {
      const timer = setTimeout(() => {
        const category = sortedCategories.find(
          (cat) => String(cat.categoryId) === promoCategoryId,
        );
        const categoryName = category
          ? category.categoryDisplayName || category.categoryName
          : undefined;

        if (categoryName && displayCategories.includes(categoryName)) {
          sessionStorage.removeItem("promoCategoryId");
          setSelectedCategory(categoryName);

          const el = categoryRefs.current[categoryName];
          if (el && mainScrollRef.current) {
            programmaticScrollTargetRef.current = categoryName;
            mainScrollRef.current.scrollTo({
              top: Math.max(0, el.offsetTop - getCategoryScrollOffset()),
              behavior: "smooth",
            });
          }
        }
      }, 0);

      return () => clearTimeout(timer);
    }
  }, [
    displayCategories,
    getCategoryScrollOffset,
    isMenuLoading,
    sortedCategories,
  ]);

  useEffect(() => {
    const promoItemId = sessionStorage.getItem("promoItemId");
    if (
      promoItemId &&
      !isMenuLoading &&
      categoriesData &&
      Object.keys(allMenuItems).length > 0 &&
      Object.values(allMenuItems).some((arr) => arr.length > 0)
    ) {
      const timer = setTimeout(() => {
        sessionStorage.removeItem("promoItemId");

        let foundItem: MenuItem | null = null;
        for (const catItems of Object.values(allMenuItems)) {
          const item = catItems.find(
            (i) => i.id === promoItemId || i.productCode === promoItemId,
          );
          if (item) {
            foundItem = item;
            break;
          }
        }

        if (foundItem) {
          if (foundItem.isNotBlock === "I") {
            return;
          }
          sessionStorage.setItem("selectedMenuItem", JSON.stringify(foundItem));
          router.push(`/menudetail?item=${promoItemId}`);
        }
        // else {
        //   toast.warning(
        //     translate("PromoItemNotFound") ||
        //       "This promotional item currently not available",
        //     { duration: 5000 },
        //   );
        // }
      }, 500);

      return () => clearTimeout(timer);
    }
  }, [isMenuLoading, allMenuItems, categoriesData, router, translate]);

  const cartTotal = cart.reduce((sum, item) => {
    const itemPrice =
      item.campaign?.overridePrice != null
        ? item.campaign.overridePrice
        : (item.price ?? 0);
    const extras =
      (item.toppingPrice ?? 0) +  
      (item.mealPrice ?? 0) +
      (item.mealToppingPrice ?? 0);

    return sum + (itemPrice + extras) * (item.quantity || 0);
  }, 0);

  const getItemQuantity = useCallback(
    (menuItemId: string) => {
      return cart
        .filter(
          (item) =>
            item.menuItemId === menuItemId ||
            item.productID === menuItemId ||
            item.productCode === menuItemId,
        )
        .reduce((sum, item) => sum + (item.quantity || 0), 0);
    },
    [cart],
  );

  useEffect(() => {
    const routeDiningMode = pathname.endsWith("/eat-in")
      ? "eat-in"
      : pathname.endsWith("/to-go")
        ? "to-go"
        : null;

    if (!routeDiningMode || routeDiningMode === diningMode) return;

    if (pendingDiningModeRef.current) {
      if (pendingDiningModeRef.current === routeDiningMode) {
        pendingDiningModeRef.current = null;
      }
      return;
    }

    setDiningMode(routeDiningMode);
    if (orderType !== routeDiningMode) {
      setAppOrderType(routeDiningMode);
    }
  }, [pathname, diningMode, orderType, setAppOrderType]);

  useEffect(() => {
    const handler = () => router.push("/checkout");
    window.addEventListener("openCartSheet", handler);
    return () => window.removeEventListener("openCartSheet", handler);
  }, []);

  useEffect(() => {
    const el = mainScrollRef.current;
    if (!el) return;

    const handleScrollEnd = () => {
      programmaticScrollTargetRef.current = null;
    };

    // Modern browsers
    el.addEventListener("scrollend", handleScrollEnd);

    // Fallback timeout for browsers that lack 'scrollend' support
    let fallbackTimeout: NodeJS.Timeout;
    const originalScrollTo = el.scrollTo.bind(el);
    el.scrollTo = (...args: any[]) => {
      originalScrollTo(...args);
      clearTimeout(fallbackTimeout);
      fallbackTimeout = setTimeout(handleScrollEnd, 1500);
    };

    return () => {
      el.removeEventListener("scrollend", handleScrollEnd);
      clearTimeout(fallbackTimeout);
      // Restore original scrollTo (optional, good practice)
      el.scrollTo = originalScrollTo;
    };
  }, []);

  const handleOpenDateTimePicker = useCallback(() => {
    trackDateTimePickerOpen();
    setTimeout(() => {
      setIsDateTimePickerOpen(true);
    }, 100);
  }, []);

  const handleCategoryClick = useCallback(
    (cat: string) => {
      const position = displayCategories.indexOf(cat) + 1;
      trackCategoryClick(cat, position, diningMode);

      // Immediately update the sidebar highlight
      setSelectedCategory(cat);
      programmaticScrollTargetRef.current = cat;

      const el = categoryRefs.current[cat];
      if (el && mainScrollRef.current) {
        const elementPosition = el.offsetTop;
        const offsetPosition = elementPosition - getCategoryScrollOffset();

        mainScrollRef.current.scrollTo({
          top: offsetPosition,
          behavior: "smooth",
        });
      }
    },
    [displayCategories, diningMode, getCategoryScrollOffset],
  );

  useEffect(() => {
    const el = mainScrollRef.current;
    if (!el) return;

    let ticking = false;

    const handler = () => {
      if (programmaticScrollTargetRef.current) return;
      if (ticking) return;
      ticking = true;

      requestAnimationFrame(() => {
        ticking = false;

        const st = el.scrollTop + getCategoryScrollOffset();
        let foundCategory = "";
        for (const cat of displayCategories) {
          const ref = categoryRefs.current[cat];
          if (ref) {
            const top = ref.offsetTop;
            const bottom = top + ref.offsetHeight;
            if (st >= top && st < bottom) {
              foundCategory = cat;
              break;
            }
          }
        }
        if (foundCategory && foundCategory !== selectedCategory) {
          setSelectedCategory(foundCategory);

          // Auto-scroll sidebar to keep highlighted category at the top
          const sidebar = sidebarRef.current;
          if (sidebar) {
            const categoryButtons = sidebar.querySelectorAll("button");
            const categoryIndex = displayCategories.indexOf(foundCategory);
            if (categoryIndex >= 0 && categoryButtons[categoryIndex]) {
              const button = categoryButtons[
                categoryIndex
              ] as HTMLButtonElement;

              sidebar.scrollTo({
                top: button.offsetTop - 70,
                behavior: "instant",
              });
            }
          }
        }
      });
    };

    el.addEventListener("scroll", handler, { passive: true });
    return () => el.removeEventListener("scroll", handler);
  }, [displayCategories, getCategoryScrollOffset, selectedCategory]);

  useEffect(() => {
    const el = sidebarRef.current;
    if (!el || !selectedCategory) return;

    const categoryButtons = el.querySelectorAll("button");
    const categoryIndex = displayCategories.indexOf(selectedCategory);
    if (categoryIndex >= 0 && categoryButtons[categoryIndex]) {
      const button = categoryButtons[categoryIndex] as HTMLButtonElement;
      el.scrollTo({
        top: button.offsetTop - 70,
        behavior: "instant",
      });
    }
  }, [selectedCategory, displayCategories, sidebarRef]);

  useEffect(() => {
    const pending = sessionStorage.getItem("pendingCartItems");
    if (pending) {
      try {
        const items = JSON.parse(pending);
        sessionStorage.removeItem("pendingCartItems");

        if (sessionStorage.getItem("showAddedToBag") === "true") {
          sessionStorage.removeItem("showAddedToBag");
          const last = items[items.length - 1];
          if (last) {
            // Calculate the correct total price
            let totalPrice = 0;
            if (last.fullPrice !== undefined) {
              totalPrice = last.fullPrice;
            } else {
              const basePrice =
                last.menuItem.campaign?.overridePrice ?? last.menuItem.price;
              const toppingPrice = last.toppingPrice || 0;
              const mealPrice = last.mealData?.mealPrice || 0;
              totalPrice = basePrice + toppingPrice + mealPrice;
            }

            const finalTotal = totalPrice * last.quantity;

            setLastAddedItem({
              name: last.menuItem.name,
              image: last.menuItem.image,
              customizations: {
                bread: last.bread,
                vegetables: last.vegetables,
                sauce: Array.isArray(last.sauces)
                  ? last.sauces.join(", ")
                  : last.sauces,
                drink: last.drink,
                snacks: last.snacks,
                specialRequest: last.remarks,
                mealUpgrade: last.mealData?.mealName,
              },
              totalPrice: finalTotal,
            });

            // Track added to bag
            trackAddedToBag(last.menuItem.name, finalTotal);

            setTimeout(() => setIsAddedToBagOpen(true), 150);
          }
        }
      } catch {
        sessionStorage.removeItem("pendingCartItems");
        sessionStorage.removeItem("showAddedToBag");
      }
    }
    if (sessionStorage.getItem("openCartAfterNav") === "true") {
      sessionStorage.removeItem("openCartAfterNav");
      setTimeout(() => router.push("/checkout"), 300);
    }
  }, []);

  const hasNoOutlet = !selectedPickupOutlet?.id;

  useEffect(() => {
    if (hasNoOutlet) {
      setIsOutletSheetOpen(true);
    }
  }, [hasNoOutlet]);

  const handleItemClick = (item: MenuItem) => {
    if (item.isNotBlock !== "A") return;

    trackMenuItemClick(item, diningMode, selectedOutlet?.name || "unknown");

    if (!authCookies) {
      const currentPath = window.location.pathname + window.location.search;
      sessionStorage.setItem("redirectAfterLogin", currentPath);
    }

    if (mainScrollRef.current) {
      sessionStorage.setItem(
        "menuScrollPosition",
        mainScrollRef.current.scrollTop.toString(),
      );
      sessionStorage.setItem("menuActiveCategory", selectedCategory);
    }

    if (sidebarRef.current) {
      sessionStorage.setItem(
        "menuSidebarScrollPosition",
        sidebarRef.current.scrollTop.toString(),
      );
    }

    setSelectedChoiceItem(item);
    sessionStorage.setItem("selectedMenuItem", JSON.stringify(item));

    const productId = item.productCode || item.id;

    const toppingOrderType = orderType === "eat-in" ? "EATIN" : "PICKUP";
    let toppingTime: string;
    if (selectedDateTime) {
      const d = new Date(selectedDateTime);
      const hours = d.getHours().toString().padStart(2, "0");
      const minutes = d.getMinutes().toString().padStart(2, "0");
      toppingTime = `${hours}:${minutes}`;
    } else {
      const now = new Date();
      const roundedMinutes = Math.floor(now.getMinutes() / 5) * 5;
      toppingTime = `${now.getHours().toString().padStart(2, "0")}:${roundedMinutes.toString().padStart(2, "0")}`;
    }
    if (storeId && item.id) {
      utils.get.getProductTopping.prefetch({
        productID: item.id,
        storeID: storeId,
        orderType: toppingOrderType,
        storeBrand,
        toppingDateTime: toppingTime,
      });
    }

    const upsellEntry = (categoriesData?.upselling ?? []).find(
      (u) => u.productId === productId,
    );

    if (upsellEntry && upsellEntry.meals.length > 0) {
      const hasOverridePrice = !!item.campaign?.overridePrice;

      // Try SOTD first for campaign override items, fall back to regular (null) meals
      const filteredMeals = upsellEntry.meals.filter((m) =>
        hasOverridePrice ? m.mapType === "SOTD" : m.mapType === null,
      );

      // If campaign override item has no SOTD, fall back to null mapType meals
      const mealsToUse =
        filteredMeals.length > 0
          ? filteredMeals
          : hasOverridePrice
            ? upsellEntry.meals.filter((m) => m.mapType === null)
            : [];

      if (mealsToUse.length > 0) {
        const payload: ComboMealData[] = [
          {
            productId: upsellEntry.productId,
            productName: upsellEntry.productName,
            productGroupId: upsellEntry.productGroupId,
            productGroupName: upsellEntry.productGroupName,
            optionName: upsellEntry.optionName,
            optionSubName: upsellEntry.optionSubName,
            meals: mealsToUse.map((m) => ({
              mealId: m.mealId,
              mealName: m.mealName,
              mealCategory: m.mealCategory,
              mealPrice: m.mealPrice,
            })),
          },
        ];
        setPendingUpselling(payload);
        setIsChoiceSheetOpen(true);
        return;
      }
    }

    setComboMealsDataCache(null);
    setPendingUpselling(null);
    router.push(`/menudetail?item=${item.id}&mode=ala-carte`);
  };

  const handleMealSheetClose = () => {
    setIsChoiceSheetOpen(false);
    setPendingUpselling(null);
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
        isReorderClickLockRef.current = false;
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
            .map((store: Store) => {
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

  function RecentOrdersSection({
    order,
  }: {
    order: RecentOrder | undefined | null;
  }) {
    const itemQty = (order?.totalQty ?? 0) - 1;
    return (
      <div className="px-3 mb-6 mt-3">
        <div className="bg-gray-50 rounded-xl p-4">
          <div className="flex items-center">
            <h1 className="text-xs font-medium text-primary-foreground mb-1">
              Recent Orders
            </h1>
          </div>
          <div className="flex items-center justify-between">
            <div className="flex-1">
              <p className="text-primary-foreground font-bold text-base mb-0.5">
                {order?.restaurant}
              </p>
              <p className="text-primary-foreground text-sm">
                {order?.firstItemName}
                {itemQty > 0 && ` + ${itemQty} ${translate("Items")}`}
              </p>
            </div>
            <button
              className="px-5 py-2 rounded-full bg-tertiary text-primary text-sm font-bold whitespace-nowrap ml-3"
              onClick={() => handleReorder(order ?? null)}
            >
              Reorder
            </button>
          </div>
        </div>
      </div>
    );
  }

  const handleOutletSelect = (order: RecentOrder | null) => {
    setIsOutletSheetOpen(false);

    if (order) {
      setSelectedVouchers([]);
      handleReorderItem(order);
      setPendingReorderOrder(null); // clear after use
    } else {
      router.push(`/menu/${orderType}`);
    }
  };

  return (
    <>
      <MapScriptPreloader />
      {(isMenuLoading || isReording) && (
        <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-8 select-none" />
      )}
      <div className="relative flex flex-col mx-auto w-full max-w-md h-dvh bg-primary overflow-hidden select-none">
        <TopNavBar
          diningMode={diningMode}
          setDiningMode={setDiningMode}
          displayTime={getDisplayTime()}
          selectedOutlet={selectedOutlet}
          onDateTimeClick={handleOpenDateTimePicker}
          onOutletClick={() => {
            trackOutletSheetOpen();
            saveMenuScrollPosition();
            setIsOutletSheetOpen(true);
          }}
          setOrderType={(type) => {
            if (type === "eat-in") {
              setDiningMode("eat-in");
              setAppOrderType("eat-in");
            } else if (type === "to-go") {
              setDiningMode("to-go");
              setAppOrderType("to-go");
            }
          }}
          onDiningModeChange={handleDiningModeChange}
        />

        <div className="flex flex-1 overflow-hidden">
          <CategorySidebar
            categories={displayCategories}
            selectedCategory={selectedCategory}
            onCategoryClick={handleCategoryClick}
            sidebarRef={sidebarRef}
            isLoading={isMenuLoading && displayCategories.length === 0}
          />

          <div
            ref={mainScrollRef}
            className="flex-1 overflow-y-auto bg-primary"
            style={{ scrollbarWidth: "none", paddingBottom: 100 }}
          >
            <HeroBanner />
            <SearchBar
              searchBarRef={searchBarRef}
              value={searchQuery}
              onChange={(value) => {
                setSearchQuery(value);
                setIsSearching(!!value);
              }}
              onClear={() => {
                (document.activeElement as HTMLElement | null)?.blur();
                setSearchQuery("");
                setIsSearching(false);
              }}
              onEnterPress={handleSearchEnter}
              placeholder={translate("SearchMenu") || "Search menu items..."}
              resultCount={isSearching ? totalSearchResults : undefined}
              highlightIndex={
                isSearching && highlightedResultIndex >= 0
                  ? highlightedResultIndex
                  : undefined
              }
            />

            {recentOrder?.recentOrder && (
              <RecentOrdersSection order={recentOrder?.recentOrder} />
            )}

            {(isSearching ? searchedCategories : displayCategories).map(
              (cat) => {
                const items =
                  (isSearching ? searchedItems : displayItems)[cat] || [];
                if (items.length === 0) return null;
                return (
                  <CategorySection
                    key={cat}
                    category={cat}
                    items={items}
                    getItemQuantity={getItemQuantity}
                    onItemClick={handleItemClick}
                    categoryRefs={categoryRefs}
                    highlightedItemCode={highlightedItemCode}
                  />
                );
              },
            )}
            {isSearching && searchedCategories.length === 0 && (
              <div className="flex flex-col items-center justify-center py-16 px-4">
                <img
                  src={theme.data?.pointIcon}
                  alt="No items found"
                  className="w-16 h-16 object-contain"
                />
                <p className="text-primary-foreground/50 text-sm text-center">
                  {translate("NoItemsFound") || "No menu items found"}
                </p>
              </div>
            )}
          </div>
        </div>

        <BottomNav />

        {cart.length > 0 && (
          <CheckoutButton
            total={cartTotal}
            onClick={() => {
              trackCartOpen(cart.length, cartTotal);
              router.push("/checkout");
            }}
          />
        )}

        <button
          onClick={scrollToTop}
          className={cn(
            "fixed bottom-28 z-40 w-11 h-11 rounded-full bg-tertiary hover:bg-tertiary/90 flex items-center justify-center transition-all duration-300 active:scale-95 shadow-lg border-2 border-white/20",
            showScrollTop
              ? "opacity-100 translate-y-0 pointer-events-auto"
              : "opacity-0 translate-y-4 pointer-events-none",
          )}
          style={{
            right: "max(16px, calc((100% - 448px) / 2 + 16px))",
          }}
          aria-label="Scroll to top"
        >
          <ChevronUp className="w-5 h-5 text-primary" strokeWidth={2.5} />
        </button>

        <OutletSheet
          isOpen={isOutletSheetOpen}
          onClose={() => setIsOutletSheetOpen(false)}
          onSelectOutlet={() => handleOutletSelect(pendingReorderOrder)}
          title="Find a Subway"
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
        <MealOptionSheet
          isOpen={isChoiceSheetOpen}
          onClose={handleMealSheetClose}
          item={selectedChoiceItem!}
          comboMeals={pendingUpselling}
        />
        <AddedToBagSheet
          isOpen={isAddedToBagOpen}
          onClose={() => setIsAddedToBagOpen(false)}
          itemName={lastAddedItem?.name ?? ""}
          itemImage={lastAddedItem?.image}
          customizations={lastAddedItem?.customizations ?? {}}
          totalPrice={lastAddedItem?.totalPrice ?? 0}
          onViewBag={() => {
            setIsAddedToBagOpen(false);
            setTimeout(() => router.push("/checkout"), 350);
          }}
          onContinueShopping={() => setIsAddedToBagOpen(false)}
        />
      </div>

      <Dialog
        open={isChangeOrderTypeDialogOpen}
        onOpenChange={setIsChangeOrderTypeDialogOpen}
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
          <div className="text-primary-foreground mx-auto text-center font-bold text-xl">
            {tempOrderType?.toLowerCase() === "eat-in"
              ? "Would you like to change your order to Eat In?"
              : "Would you like to change your order to To Go?"}
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="flex-1 h-12 rounded-full bg-primary text-base text-primary-foreground border border-secondary font-bold transition-colors"
              onClick={() => {
                trackEvent("home_order_type_change_cancelled");
                setDiningMode(orderType as DiningMode);
                setIsChangeOrderTypeDialogOpen(false);
              }}
            >
              {orderType === "eat-in" ? "Keep Eat In" : "Keep To Go"}
            </Button>
            <Button
              className="flex-1 h-12 rounded-full bg-tertiary-foreground text-base text-primary-foreground hover:bg-tertiary-foreground/90 transition-colors"
              onClick={() => handleOrderTypeChange()}
            >
              {tempOrderType?.toLowerCase() === "eat-in"
                ? "Change to Eat In"
                : "Change to To Go"}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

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
                setIsOutletSheetOpen(true); // then open the picker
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
                setIsOutletSheetOpen(true);
              }}
            >
              Okay
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

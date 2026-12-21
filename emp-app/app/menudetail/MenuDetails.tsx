"use client";

import { useEffect, useState, useCallback, useMemo, useRef } from "react";
import { cn } from "@/lib/utils";
import {
  ChevronLeft,
  Plus,
  Minus,
  TriangleAlert,
  ChevronUp,
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import Cookies from "js-cookie";
import { useRouter, useSearchParams } from "next/navigation";
import { motion, AnimatePresence } from "framer-motion";
import type { CartItem } from "@/app/context/CartContext";
import {
  useAppContext,
  type RawToppingApi,
  type MenuToppingItem as ToppingItem,
  type ToppingGroup,
  type GroupSelection,
} from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { useTheme } from "@/app/context/ThemeContext";
import { RefreshCw, Coffee } from "lucide-react";
import { toast } from "sonner";
import { ComboMealData, type MenuItemProps } from "@/models/menuItemModel";
import { useTranslation } from "../context/LanguageContext/useTranslation";
// import { WelcomeSheet } from "../home/WelcomeSheet";
import { getBuyItems, isBogoStillValid } from "@/lib/voucherRules";
import { voucherRequirements } from "@/lib/voucherFlow";

interface MenuItem {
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
  productId?: string;
  campaign?: Campaign;
  fullPrice?: number;
  normalPrice?: number;
}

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

type MealOption = {
  id: string;
  name: string;
  price: number;
  image?: string;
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

type GroupReconstructState = {
  selectedIds: string[];
  subtitles: Record<string, "STANDARD" | "EXTRA">;
};

const ToppingSkeleton = () => (
  <div className="grid grid-cols-3 gap-1 mt-3">
    {Array.from({ length: 6 }).map((_, index) => (
      <div
        key={index}
        className="flex flex-col items-center rounded-2xl border-2 border-gray-200 p-2 bg-primary"
      >
        <div className="relative w-full aspect-square max-w-[90px] mx-auto mb-2 rounded-xl overflow-hidden bg-gray-200 animate-pulse" />
        <div className="h-4 w-20 bg-gray-200 rounded animate-pulse mb-1" />
        <div className="h-3 w-16 bg-gray-200 rounded animate-pulse" />
      </div>
    ))}
  </div>
);

const MealSkeleton = () => (
  <div className="mt-3 flex items-center gap-3 rounded-2xl border-2 border-gray-200 p-3 bg-primary">
    <div className="w-12 h-14 rounded-xl overflow-hidden bg-gray-200 animate-pulse flex-shrink-0" />
    <div className="flex-1 min-w-0">
      <div className="h-4 w-32 bg-gray-200 rounded animate-pulse mb-2" />
      <div className="h-3 w-24 bg-gray-200 rounded animate-pulse" />
    </div>
    <div className="w-5 h-5 rounded-full bg-gray-200 animate-pulse" />
  </div>
);

const MealToppingsSkeleton = () => (
  <div className="mt-4">
    <div className="space-y-4">
      {/* Drink section skeleton */}
      <div>
        <div className="mb-2">
          <div className="flex items-center justify-between">
            <div className="h-4 w-32 bg-gray-200 rounded animate-pulse" />
          </div>
          <div className="h-3 w-16 bg-gray-200 rounded animate-pulse mt-1" />
        </div>
        <div className="flex flex-col gap-1 mt-2">
          {[1, 2, 3, 4, 5, 6].map((i) => (
            <div
              key={i}
              className="flex items-center justify-between w-full h-[50px] px-3 rounded-lg border border-gray-200 bg-primary animate-pulse"
            >
              <div className="flex items-center gap-3 flex-1">
                <div className="w-8 h-8 rounded-lg bg-gray-200" />
                <div className="flex flex-col flex-1">
                  <div className="h-4 w-32 bg-gray-200 rounded" />
                  <div className="h-3 w-16 bg-gray-200 rounded mt-1" />
                </div>
              </div>
              <div className="w-7 h-7 rounded-full bg-gray-200" />
            </div>
          ))}
        </div>
      </div>

      {/* Other toppings skeleton */}
      <div>
        <div className="mb-2">
          <div className="h-4 w-32 bg-gray-200 rounded animate-pulse" />
          <div className="h-3 w-16 bg-gray-200 rounded animate-pulse mt-1" />
        </div>
        <div className="grid grid-cols-3 gap-1">
          {[1, 2, 3].map((i) => (
            <div
              key={i}
              className="flex flex-col items-center rounded-2xl border-2 border-gray-200 p-2 bg-primary"
            >
              <div className="relative w-full aspect-square max-w-[90px] mx-auto mb-2 rounded-xl overflow-hidden bg-gray-200 animate-pulse" />
              <div className="h-4 w-20 bg-gray-200 rounded animate-pulse mb-1" />
              <div className="h-3 w-16 bg-gray-200 rounded animate-pulse" />
            </div>
          ))}
        </div>
      </div>
    </div>
  </div>
);

interface MenuDetailsProps {
  item: MenuItem | null;
  isOpen: boolean;
  onClose: () => void;
  onAddToCart: (
    item: MenuItem,
    normalPrice: number,
    toppingPrice: number,
    quantity: number,
    bread: string,
    secondBread: string,
    cheeseOption: string,
    vegetables: string[],
    vegetableDetails: Record<string, string>,
    sauces: string[],
    drink: string,
    snacks: string[],
    snackDetails: Record<string, number>,
    remarks: string,
    sizeId?: string,
    toppingSelections?: Record<
      string,
      {
        selectedIds: string[];
        subtitles: Record<string, string>;
      }
    >,
    toppingName?: string,
    mealData?: {
      mealName: string;
      mealPrice: number;
      mealToppingList: string;
      mealToppingPrice: number;
      mealDrink: string;
      mealDrinkCode: string;
      mealSnackNames: string[];
      mealSelections: Record<
        string,
        {
          selectedIds: string[];
          subtitles: Record<string, string>;
        }
      >;
      mealId?: string;
    },
    baseToppingList?: ToppingItem[],
    additionalToppingList?: ToppingItem[],
    comboMealsData?: ComboMealData[],
  ) => void | Promise<void>;
  onOpenCartSheet?: () => void;
  initialMode?: "ala-carte" | "meal";
  initialValues?: Partial<CartItem>;
  editingItemId?: string;
  initialComboMealsData?: ComboMealResponse[] | null;
  initialSelectedComboMeal?: {
    combo: ComboMealResponse;
    meal: {
      mealId: string;
      mealName: string;
      mealCategory: string;
      mealPrice: number;
    };
  } | null;
  onEditItem?: (
    item: MenuItem,
    normalPrice: number,
    toppingPrice: number,
    quantity: number,
    bread: string,
    secondBread: string,
    cheeseOption: string,
    vegetables: string[],
    vegetableDetails: Record<string, string>,
    sauces: string[],
    drink: string,
    snacks: string[],
    snackDetails: Record<string, number>,
    remarks: string,
    price: number,
    sizeId?: string,
    id?: string,
    toppingSelections?: Record<
      string,
      {
        selectedIds: string[];
        subtitles: Record<string, string>;
      }
    >,
    toppingName?: string,
    mealData?: {
      mealName: string;
      mealPrice: number;
      mealToppingList: string;
      mealToppingPrice: number;
      mealDrink: string;
      mealDrinkCode: string;
      mealSnackNames: string[];
      mealSelections: Record<
        string,
        {
          selectedIds: string[];
          subtitles: Record<string, string>;
        }
      >;
      mealId?: string;
    },
    baseToppingList?: ToppingItem[],
    additionalToppingList?: ToppingItem[],
    comboMealsData?: ComboMealData[],
  ) => void;
}

const AnimatedSection = ({
  isOpen,
  children,
}: {
  isOpen: boolean;
  children: React.ReactNode;
}) => (
  <AnimatePresence initial={false}>
    {isOpen && (
      <motion.div
        initial={{ height: 0, opacity: 0 }}
        animate={{ height: "auto", opacity: 1 }}
        exit={{ height: 0, opacity: 0 }}
        transition={{ duration: 0.3, ease: "easeInOut" }}
        style={{ overflow: "hidden" }}
      >
        {children}
      </motion.div>
    )}
  </AnimatePresence>
);

export default function MenuDetails({
  item,
  isOpen,
  onClose,
  onAddToCart,
  initialMode,
  initialValues,
  editingItemId,
  initialComboMealsData,
  initialSelectedComboMeal,
  onEditItem,
}: MenuDetailsProps) {
  const authCookies = Cookies.get("accountId");
  const { translate } = useTranslation();
  const router = useRouter();
  const searchParams = useSearchParams();
  const theme = useTheme();
  const utils = api.useUtils();
  const itemId = searchParams.get("item");
  const editId = searchParams.get("editId");

  // const [isWelcomeOpen, setIsWelcomeOpen] = useState(false);

  const {
    cart: actualCart,
    voucherDraft,
    storeId,
    orderType,
    selectedDateTime,
    setCart,
    itemPackaging,
    setItemPackaging,
    selectedVouchers,
    setSelectedVouchers,
    setVoucherDiscount,
    selectedPickupOutlet = null,
  } = useAppContext();
  const isBundleFlow = searchParams.get("bundle") === "1";
  const isVoucherFlow = searchParams.get("voucher") === "1" && !isBundleFlow;
  const [isApplyingBundle, setIsApplyingBundle] = useState(false);
  const bundleApplyingRef = useRef(false);
  const isVoucherFreeItem = isVoucherFlow && searchParams.get("free") === "1";
  const cart = isVoucherFlow ? voucherDraft?.items ?? [] : actualCart;
  const requiredQuantity = voucherDraft ? voucherRequirements(voucherDraft.voucher).total : Infinity;
  const otherQuantity = cart.reduce((sum, row) => sum + (row.id === editId ? 0 : row.quantity), 0);
  const maxVoucherQuantity = isVoucherFlow ? Math.max(1, requiredQuantity - otherQuantity) : Infinity;
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

  const [quantity, setQuantity] = useState(1);
  const [selectedStyle, setSelectedStyle] = useState("");
  const [selectedSecondBread, setSelectedSecondBread] = useState("");
  const [selectedCheeseOption, setSelectedCheeseOption] = useState("");
  const [selectedVegetables, setSelectedVegetables] = useState<string[]>([]);
  const [vegetableSubtitles, setVegetableSubtitles] = useState<
    Record<string, string>
  >({});
  const [selectedSauces, setSelectedSauces] = useState<string[]>([]);
  const [mealUpgrade, setMealUpgrade] = useState("");
  const [isMealOptionsExpanded, setIsMealOptionsExpanded] = useState(false);
  const [selectedDrink, setSelectedDrink] = useState("");
  const [selectedSnacks, setSelectedSnacks] = useState<string[]>([]);
  const [snackQuantities, setSnackQuantities] = useState<
    Record<string, number>
  >({});

  const [comboMealOptions, setComboMealOptions] = useState<MealOption[]>([]);
  const [comboMealsData, setComboMealsData] = useState<
    ComboMealResponse[] | null
  >(null);

  const [selectedComboMeal, setSelectedComboMeal] = useState<{
    combo: ComboMealResponse;
    meal: {
      mealId: string;
      mealName: string;
      mealCategory: string;
      mealPrice: number;
    };
  } | null>(null);

  const [specialRequest, setSpecialRequest] = useState("");
  const [isAlaCarte, setIsAlaCarte] = useState(false);
  const [validationError, setValidationError] = useState<string | null>(null);
  const [isErrorVisible, setIsErrorVisible] = useState(false);

  const [itemPrice, setItemPrice] = useState(0);
  const [quantities, setQuantities] = useState(0);
  const [remarks, setRemarks] = useState("");
  const [initialized, setInitialized] = useState(false);
  const toppingPriceRef = useRef(0);
  const normalPriceRef = useRef(0);
  const [mealGroupSelections, setMealGroupSelections] =
    useState<GroupSelection>({});

  const [groupSelections, setGroupSelections] = useState<GroupSelection>({});
  const [imgError, setImgError] = useState(false);
  const groupRefs = useRef<Record<string, HTMLDivElement | null>>({});

  const [showScrollTop, setShowScrollTop] = useState(false);
  const scrollContainerRef = useRef<HTMLDivElement>(null);
  const mealSectionRef = useRef<HTMLDivElement | null>(null);
  const completedGroupsRef = useRef<Set<string>>(new Set());
  const mealCompletedGroupsRef = useRef<Set<string>>(new Set());

  const closingRef = useRef(false);
  const errorTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const vegetablesSectionRef = useRef<HTMLDivElement | null>(null);
  const prevEditingItemIdRef = useRef<string | undefined>(undefined);
  const pendingToppingListRef = useRef<string | null>(null);
  const pendingMealSnackNamesRef = useRef<string[] | null>(null);
  const cartRef = useRef(cart);
  const isBusy = selectedPickupOutlet?.isBusy === "Y" ? true : false;
  cartRef.current = cart;

  const malaysiaTime = useMemo(() => {
    if (selectedDateTime) {
      const d = new Date(selectedDateTime);
      const hours = d.getHours().toString().padStart(2, "0");
      const minutes = d.getMinutes().toString().padStart(2, "0");
      return `${hours}:${minutes}`;
    } else {
      const now = new Date();
      // Round to 5-minute intervals for better tRPC query cache hits
      const roundedMinutes = Math.floor(now.getMinutes() / 5) * 5;
      return `${now.getHours().toString().padStart(2, "0")}:${roundedMinutes.toString().padStart(2, "0")}`;
    }
  }, [selectedDateTime]);

  const toppingQueryOptions = useMemo(
    () => ({
      productID: item?.id ?? "",
      storeID: storeId ?? "",
      orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
      storeBrand,
      toppingDateTime: malaysiaTime,
    }),
    [item?.id, storeId, orderType, storeBrand, malaysiaTime],
  );

  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    {
      accID: authCookies ?? "",
      brandId: storeBrand,
    },
    {
      enabled: !!authCookies,
    },
  );

  // Same simple useEffect as home page
  // useEffect(() => {
  //   if (authCookies && accData?.account?.isNewMember) {
  //     setIsWelcomeOpen(true);
  //   }
  // }, [authCookies, accData]);

  // Simple close handler
  // const handleWelcomeClose = () => {
  //   setIsWelcomeOpen(false);
  // };

  const {
    data: toppingsData,
    isLoading: isLoadTopping,
    isFetching,
  } = api.get.getProductTopping.useQuery(toppingQueryOptions, {
    enabled: isOpen && !!item?.id && !!storeId,
    refetchOnMount: true,
    refetchOnWindowFocus: true,
  });

  const mealProductId = selectedComboMeal?.meal?.mealId;

  const mealToppingQueryOptions = useMemo(
    () => ({
      productID: mealProductId ?? "",
      storeID: storeId ?? "",
      orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
      storeBrand,
      toppingDateTime: malaysiaTime,
    }),
    [mealProductId, storeId, orderType, storeBrand, malaysiaTime],
  );

  const {
    data: mealToppingsRaw,
    isLoading: isLoadingMealToppingsQuery,
    isFetching: isFetchingMealToppings,
  } = api.get.getProductTopping.useQuery(mealToppingQueryOptions, {
    enabled: isOpen && !!mealProductId && !!storeId && !isAlaCarte,
    refetchOnMount: true,
  });

  const shouldShowSkeleton = (isLoadTopping || isFetching) && !toppingsData;
  const shouldShowMealOnlySkeleton =
    (isLoadingMealToppingsQuery || isFetchingMealToppings) &&
    !shouldShowSkeleton;

  const referenceOrderDateTime = useMemo(() => {
    if (selectedDateTime) {
      return new Date(selectedDateTime).toISOString();
    }
    const now = new Date();
    now.setSeconds(0, 0);
    now.setMinutes(Math.floor(now.getMinutes() / 5) * 5);
    return now.toISOString();
  }, [selectedDateTime]);

  const { data: categoriesData } = api.get.getAllCateogories.useQuery(
    {
      storeid: storeId ?? "",
      lang: "EN",
      orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
      storeBrand,
      orderDateTime: referenceOrderDateTime,
    },
    {
      enabled: !!storeBrand && !!storeId && !!orderType,
      refetchOnMount: true,
      refetchOnWindowFocus: true,
    },
  );

  const upsellComboMeals = useMemo((): ComboMealResponse[] | null => {
    if (!item) return null;
    const productId = item.productCode || item.id;
    const upsellEntry = (categoriesData?.upselling ?? []).find(
      (u) => u.productId === productId,
    );
    if (!upsellEntry || upsellEntry.meals.length === 0) return null;

    const hasOverridePrice = !!item.campaign?.overridePrice;
    const filteredMeals = upsellEntry.meals.filter((m) =>
      hasOverridePrice ? m.mapType === "SOTD" : m.mapType === null,
    );
    const mealsToUse =
      filteredMeals.length > 0
        ? filteredMeals
        : hasOverridePrice
          ? upsellEntry.meals.filter((m) => m.mapType === null)
          : [];

    if (mealsToUse.length === 0) return null;

    return [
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
  }, [categoriesData, item]);

  useEffect(() => {
    // Override the meal list from upselling based on campaign null/ true,
    // displays null selections/ or "SOTD" selections
    if (!upsellComboMeals || upsellComboMeals.length === 0) return;

    setComboMealsData(upsellComboMeals);
    setComboMealOptions(
      upsellComboMeals.flatMap((combo) =>
        combo.meals.map((meal) => ({
          id: meal.mealId,
          name: meal.mealName,
          price: meal.mealPrice,
          image: theme?.data?.pointIcon,
        })),
      ),
    );
  }, [upsellComboMeals, theme?.data?.pointIcon]);

  useEffect(() => {
    const handlePopState = () => {
      if (closingRef.current) return;
      closingRef.current = true;
    };

    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, []);

  const scrollToTop = () => {
    if (scrollContainerRef.current) {
      scrollContainerRef.current.scrollTo({
        top: 0,
        behavior: "smooth",
      });
    }
  };

  useEffect(() => {
    if (isOpen) {
      const cameFromLogin = sessionStorage.getItem("redirectAfterLogin");
      const hasSavedSelections = sessionStorage.getItem(
        "guestToppingSelections",
      );

      if (!editingItemId) {
        setQuantity(1);
        setSelectedStyle("");
        setSelectedSecondBread("");
        setSelectedCheeseOption("");
        setSelectedVegetables([]);
        setVegetableSubtitles({});
        setSelectedSauces([]);
        setSelectedDrink("");
        setSelectedSnacks([]);
        setSnackQuantities({});
        setSpecialRequest("");
      }

      // When editing a DIFFERENT item (sequential redirect), clear previous item's selections
      // so restoreFromInitialValues can run (it's guarded by groupSelections being empty)
      if (
        editingItemId &&
        prevEditingItemIdRef.current !== undefined &&
        prevEditingItemIdRef.current !== editingItemId
      ) {
        setGroupSelections({});
        setMealGroupSelections({});
      }
      if (editingItemId) {
        prevEditingItemIdRef.current = editingItemId;
      }

      setValidationError(null);
      setIsErrorVisible(false);
      closingRef.current = false;

      const editingHasMealData =
        editingItemId &&
        (initialValues?.mealName ||
          initialValues?.mealData ||
          initialValues?.meal);

      // Prefer the SOTD/null-filtered upselling list over the (possibly
      // unfiltered) list a reordered item carried on its comboMealsData. The
      // upsell query is already warm in the tRPC cache from the menu page, so
      // this is synchronous on first render — no reload needed for the filter
      // to take effect, and saves write the filtered list back to the item.
      const mealSource = upsellComboMeals ?? initialComboMealsData;

      if (editingItemId && !editingHasMealData) {
        // Editing a non-meal item — still populate meal upselling data so user can
        // switch to a meal option, but keep ala-carte mode with no meal selected
        setSelectedComboMeal(null);
        if (mealSource) {
          setComboMealsData(mealSource);
          const mealOptions = mealSource.flatMap((combo) =>
            combo.meals.map((meal) => ({
              id: meal.mealId,
              name: meal.mealName,
              price: meal.mealPrice,
              image: theme?.data?.pointIcon,
            })),
          );
          setComboMealOptions(mealOptions);
        } else {
          setComboMealOptions([]);
          setComboMealsData(null);
        }
      } else if (!editingItemId || editingHasMealData) {
        // New item or editing a meal item
        if (mealSource) {
          setComboMealsData(mealSource);
          const mealOptions = mealSource.flatMap((combo) =>
            combo.meals.map((meal) => ({
              id: meal.mealId,
              name: meal.mealName,
              price: meal.mealPrice,
              image: theme?.data?.pointIcon,
            })),
          );
          setComboMealOptions(mealOptions);
        }
      }

      if (editingItemId) {
        if (editingHasMealData) {
          console.log("  Editing meal mode - restoring meal data");
          setIsAlaCarte(false);
          setMealUpgrade("");

          if (initialSelectedComboMeal) {
            setSelectedComboMeal(initialSelectedComboMeal);
          }
        } else {
          console.log("  Editing ala-carte mode");
          setIsAlaCarte(true);
          setMealUpgrade("");
          setSelectedComboMeal(null);
        }
      } else if (initialMode === "meal" && !editingItemId) {
        console.log("  Setting meal mode");
        setIsAlaCarte(false);
        setMealUpgrade("");

        if (initialSelectedComboMeal) {
          setSelectedComboMeal(initialSelectedComboMeal);
        }
      } else if (!editingItemId && !(cameFromLogin && authCookies)) {
        // Skip the ala-carte default when we just returned from login — the
        // restore effect re-applies the guest's saved meal/ala-carte mode.
        console.log("  Setting ala-carte mode");
        setIsAlaCarte(true);
        setMealUpgrade("");
        setSelectedComboMeal(null);
      }

      // Don't reset groupSelections if coming from login with saved selections
      if (!cameFromLogin || !hasSavedSelections) {
        // Only reset groupSelections if NOT in edit mode
        if (!editingItemId) {
          setGroupSelections({});
        }
      }

      // Handle initialMode overrides (for editing or direct navigation)
      if (!cameFromLogin || !hasSavedSelections) {
        if (initialValues && editingItemId) {
        } else if (initialMode === "ala-carte" && !editingItemId) {
          setIsAlaCarte(true);
          setSelectedComboMeal(null);
        } else if (initialMode === "meal" && !editingItemId) {
          setIsAlaCarte(false);
          if (initialSelectedComboMeal) {
            setSelectedComboMeal(initialSelectedComboMeal);
          }
        }
      }
    }
    return () => {
      if (errorTimeoutRef.current) clearTimeout(errorTimeoutRef.current);
    };
  }, [
    isOpen,
    initialMode,
    initialValues,
    editingItemId,
    initialComboMealsData,
    initialSelectedComboMeal,
    theme?.data?.pointIcon,
  ]);

  useEffect(() => {
    if (!itemId || !editId || initialized) return;
    const menuItem = cart.find((item) => item.id === editId);
    if (!menuItem) return;
    setItemPrice((menuItem.fullPrice ?? 0) * (menuItem.quantity ?? 1));
    setQuantities(menuItem.quantity ?? 1);
    setRemarks(menuItem.remarks ?? "");
    setInitialized(true);
  }, [editId, initialized, cart, itemId]);

  useEffect(() => {
    if (!editingItemId) {
      setSelectedSnacks([]);
      setSnackQuantities({});
    }
  }, [mealUpgrade, editingItemId]);

  // Process toppings
  const groupedToppings = useMemo((): ToppingGroup[] => {
    const toppings = (toppingsData as unknown as { toppings?: RawToppingApi[] })
      ?.toppings;
    if (!toppings) return [];

    // Don't filter out blocked toppings, keep them all
    const allToppings = toppings;

    if (allToppings.length === 0) return [];

    const groups = new Map<
      number,
      {
        toppings: (ToppingItem & { modifierSequence: number })[];
        selectionRangeMax: number;
        selectionRangeMin: number;
        hasMandatory: boolean;
        modifierGroupSequence: number;
        displayName: string;
      }
    >();

    allToppings.forEach((t) => {
      const groupKey = t.modifierGroupSequence ?? 999;

      if (!groups.has(groupKey)) {
        groups.set(groupKey, {
          toppings: [],
          selectionRangeMax: t.selectionRangeMax ?? 99,
          selectionRangeMin: t.selectionRangeMin ?? 0,
          hasMandatory: false,
          modifierGroupSequence: groupKey,
          displayName: t.ingredientGroupName ?? `Group ${groupKey}`,
        });
      }

      const group = groups.get(groupKey)!;
      const isBase =
        t.baseTopping === true ||
        t.baseTopping === "Y" ||
        t.baseTopping === "y";
      const ingredientSizeID = t.ingredientSizeID ?? "";

      const optionKey = t.ingredientCode
        ? `${t.ingredientCode}_${t.ingredientGroup ?? t.ingredientGroupName ?? "unknown"}`
        : `${t.ingredientName ?? t.ingredientCode ?? "unknown"}_${ingredientSizeID}_${t.ingredientGroup ?? t.ingredientGroupName ?? "unknown"}`;

      // Determine if the topping is blocked
      const isBlocked =
        t.isBlocked === true ||
        t.availableStatus === "N" ||
        t.availableStatus === "Inactive";

      const toppingItem: ToppingItem & { modifierSequence: number } = {
        ingredientId: t.ingredientId,
        optionKey,
        ingredientName: t.ingredientName ?? "",
        ingredientCode: t.ingredientCode ?? "",
        ingredientSizeID,
        ingredientType: t.ingredientType ?? "",
        ingredientGroup: t.ingredientGroup ?? "",
        ingredientGroupName: t.ingredientGroupName ?? "",
        unitPrice: t.unitPrice ?? 0,
        baseTopping: isBase,
        isCondi: t.isCondi ?? false,
        selectionRangeMin: t.selectionRangeMin ?? 0,
        selectionRangeMax: t.selectionRangeMax ?? 99,
        availableStatus: t.availableStatus ?? "",
        subtitle: isBase ? "BASE" : "STANDARD",
        isExtraChoice: t.isExtraChoice ?? false,
        modifierSequence: t.modifierSequence ?? 999,
        startTime: t.startTime,
        endTime: t.endTime,
        isBlocked: isBlocked, // Set based on availability
        image: t.image ?? "",
      };

      if (isBase) group.hasMandatory = true;
      group.toppings.push(toppingItem);
    });

    const result: (ToppingGroup & { modifierGroupSequence: number })[] = [];
    groups.forEach((groupData) => {
      const sortedToppings = [...groupData.toppings].sort(
        (a, b) => a.modifierSequence - b.modifierSequence,
      );

      const blockedCount = sortedToppings.filter((t) => t.isBlocked).length;
      const isAutoGrouped =
        groupData.selectionRangeMin === groupData.selectionRangeMax &&
        groupData.selectionRangeMin > 0 &&
        groupData.selectionRangeMin === sortedToppings.length;
      const adjustedMax = isAutoGrouped
        ? Math.max(0, groupData.selectionRangeMax - blockedCount)
        : groupData.selectionRangeMax;
      const adjustedMin = isAutoGrouped
        ? Math.min(groupData.selectionRangeMin, adjustedMax)
        : groupData.selectionRangeMin;

      const hasAvailableBaseToppings = sortedToppings.some(
        (t) => t.baseTopping && !t.isBlocked,
      );

      result.push({
        groupName: groupData.modifierGroupSequence.toString(),
        displayName: groupData.displayName,
        description:
          adjustedMin === 0
            ? adjustedMax === 0
              ? "Optional"
              : `Pick up to ${adjustedMax} · (Optional)`
            : adjustedMin === adjustedMax
              ? `Pick ${adjustedMin}`
              : `Pick up to ${adjustedMax}`,
        selectionRangeMax: adjustedMax,
        selectionRangeMin: adjustedMin,
        toppings: sortedToppings,
        hasMandatory: groupData.hasMandatory && hasAvailableBaseToppings,
        modifierGroupSequence: groupData.modifierGroupSequence,
      });
    });

    result.sort((a, b) => a.modifierGroupSequence - b.modifierGroupSequence);

    return result;
  }, [toppingsData]);

  /* TEMP: Cheese-keyword dimming/disable for "Extras" is commented out.
  const cheeseGroupName = useMemo(
    () =>
      groupedToppings.find((g) =>
        (g.displayName || "").toLowerCase().includes("cheese"),
      )?.groupName ?? "",
    [groupedToppings],
  );

  const extrasGroupName = useMemo(
    () =>
      groupedToppings.find(
        (g) => (g.displayName || "").toLowerCase() === "extras",
      )?.groupName ?? "",
    [groupedToppings],
  );
  */

  const groupedMealToppings = useMemo((): ToppingGroup[] => {
    const toppings = (
      mealToppingsRaw as unknown as { toppings?: RawToppingApi[] }
    )?.toppings;
    if (!toppings) return [];

    const allToppings = toppings;

    if (allToppings.length === 0) return [];

    const groups = new Map<
      string,
      {
        toppings: (ToppingItem & { modifierSequence: number })[];
        selectionRangeMax: number;
        selectionRangeMin: number;
        hasMandatory: boolean;
        modifierGroupSequence: number;
        displayName: string;
        hasUnavailableItems: boolean;
      }
    >();

    allToppings.forEach((t) => {
      const groupKey = t.ingredientGroup ?? t.ingredientGroupName ?? "Options";
      if (!groups.has(groupKey)) {
        groups.set(groupKey, {
          toppings: [],
          selectionRangeMax: t.selectionRangeMax ?? 99,
          selectionRangeMin: t.selectionRangeMin ?? 0,
          hasMandatory: false,
          modifierGroupSequence: t.modifierGroupSequence ?? 999,
          displayName: t.ingredientGroupName ?? groupKey,
          hasUnavailableItems: false,
        });
      }
      const group = groups.get(groupKey)!;
      const isBase =
        t.baseTopping === true ||
        t.baseTopping === "Y" ||
        t.baseTopping === "y";
      const ingredientSizeID = t.ingredientSizeID ?? "";

      const optionKey = t.ingredientCode
        ? `${t.ingredientCode}_${t.ingredientGroup ?? t.ingredientGroupName ?? "unknown"}`
        : `${t.ingredientName ?? t.ingredientCode ?? "unknown"}_${ingredientSizeID}_${t.ingredientGroup ?? t.ingredientGroupName ?? "unknown"}`;

      const isBlocked =
        t.isBlocked === true ||
        t.availableStatus === "N" ||
        t.availableStatus === "Inactive";

      const toppingItem: ToppingItem & { modifierSequence: number } = {
        ingredientId: t.ingredientId,
        optionKey,
        ingredientName: t.ingredientName ?? "",
        ingredientCode: t.ingredientCode ?? "",
        ingredientSizeID,
        ingredientType: t.ingredientType ?? "",
        ingredientGroup: t.ingredientGroup ?? "",
        ingredientGroupName: t.ingredientGroupName ?? "",
        unitPrice: t.unitPrice ?? 0,
        baseTopping: isBase,
        isCondi: t.isCondi ?? false,
        selectionRangeMin: t.selectionRangeMin ?? 0,
        selectionRangeMax: t.selectionRangeMax ?? 99,
        availableStatus: t.availableStatus ?? "",
        subtitle: isBase ? "BASE" : "STANDARD",
        isExtraChoice: t.isExtraChoice ?? false,
        modifierSequence: t.modifierSequence ?? 999,
        startTime: t.startTime,
        endTime: t.endTime,
        isBlocked: isBlocked,
        image: t.image ?? "",
      };

      if (isBase) group.hasMandatory = true;
      if (isBlocked) group.hasUnavailableItems = true;
      group.toppings.push(toppingItem);
    });

    const result: (ToppingGroup & {
      modifierGroupSequence: number;
      hasUnavailableItems: boolean;
    })[] = [];
    groups.forEach((groupData, groupKey) => {
      const sortedToppings = [...groupData.toppings].sort(
        (a, b) => a.modifierSequence - b.modifierSequence,
      );

      // Only reduce max when min === max === arrayLength (auto-select-all case, e.g. vegetables)
      const blockedCount = sortedToppings.filter((t) => t.isBlocked).length;
      const isAutoGrouped =
        groupData.selectionRangeMin === groupData.selectionRangeMax &&
        groupData.selectionRangeMin > 0 &&
        groupData.selectionRangeMin === sortedToppings.length;
      const adjustedMax = isAutoGrouped
        ? Math.max(0, groupData.selectionRangeMax - blockedCount)
        : groupData.selectionRangeMax;
      const adjustedMin = isAutoGrouped
        ? Math.min(groupData.selectionRangeMin, adjustedMax)
        : groupData.selectionRangeMin;

      // hasMandatory should only be true if there are unblocked base toppings
      const hasAvailableBaseToppings = sortedToppings.some(
        (t) => t.baseTopping && !t.isBlocked,
      );

      result.push({
        groupName: groupData.displayName,
        displayName: groupData.displayName,
        description:
          adjustedMin === 0
            ? adjustedMax === 0
              ? "Optional"
              : `Pick up to ${adjustedMax} · Optional`
            : adjustedMin === adjustedMax
              ? `Pick ${adjustedMin}`
              : `Pick up to ${adjustedMax}`,
        selectionRangeMax: adjustedMax,
        selectionRangeMin: adjustedMin,
        toppings: sortedToppings,
        hasMandatory: groupData.hasMandatory && hasAvailableBaseToppings,
        modifierGroupSequence: groupData.modifierGroupSequence,
        hasUnavailableItems: groupData.hasUnavailableItems,
      });
    });

    result.sort((a, b) => a.modifierGroupSequence - b.modifierGroupSequence);

    return result;
  }, [mealToppingsRaw]);

  useEffect(() => {
    if (groupedMealToppings.length === 0) return;

    // Find ALL drink groups
    const allDrinkGroups = groupedMealToppings.filter((group) =>
      group.toppings.some(
        (t) =>
          t.ingredientGroupName === "Choose Your Drink" ||
          t.ingredientGroupName?.toLowerCase().includes("drink") ||
          t.ingredientGroupName?.toLowerCase().includes("beverage"),
      ),
    );

    if (allDrinkGroups.length === 0) {
      if (selectedDrink) setSelectedDrink("");
      return;
    }

    // Check if current selection is valid (not blocked and exists in ANY drink group)
    const isValid = selectedDrink
      ? allDrinkGroups.some((group) =>
          group.toppings.some(
            (t) =>
              (t.ingredientCode === selectedDrink ||
                t.optionKey === selectedDrink) &&
              !t.isBlocked,
          ),
        )
      : false;

    if (!isValid && selectedDrink) {
      setSelectedDrink("");
    }
  }, [groupedMealToppings, selectedDrink]);

  useEffect(() => {
    if (groupedMealToppings.length === 0) return;

    // Get all available snack option keys (not blocked)
    const availableSnackKeys = new Set<string>();
    groupedMealToppings.forEach((group) => {
      const isDrinkGroup = group.toppings.some(
        (t) =>
          t.ingredientGroupName === "Choose Your Drink" ||
          t.ingredientGroupName?.toLowerCase().includes("drink") ||
          t.ingredientGroupName?.toLowerCase().includes("beverage"),
      );
      if (!isDrinkGroup) {
        group.toppings.forEach((t) => {
          if (!t.isBlocked) {
            availableSnackKeys.add(t.optionKey);
          }
        });
      }
    });

    // Remove any snack quantities that are no longer available
    const updatedSnackQuantities: Record<string, number> = {};
    let hasChanges = false;
    Object.entries(snackQuantities).forEach(([key, qty]) => {
      if (availableSnackKeys.has(key)) {
        updatedSnackQuantities[key] = qty;
      } else {
        hasChanges = true;
      }
    });

    if (hasChanges) {
      setSnackQuantities(updatedSnackQuantities);
      // Also update selectedSnacks to match
      const updatedSelectedSnacks = Object.keys(updatedSnackQuantities);
      setSelectedSnacks(updatedSelectedSnacks);
    }
  }, [groupedMealToppings, snackQuantities]);

  // Clean up blocked items from meal group selections
  useEffect(() => {
    if (groupedMealToppings.length === 0) return;
    if (Object.keys(mealGroupSelections).length === 0) return;

    const updatedMealGroupSelections: GroupSelection = {};
    let hasChanges = false;

    Object.entries(mealGroupSelections).forEach(([groupName, selection]) => {
      const matchingGroup = groupedMealToppings.find(
        (g) => g.groupName === groupName || g.displayName === groupName,
      );

      if (!matchingGroup) {
        // Group no longer exists — remove it
        hasChanges = true;
        return;
      }

      const newSelectedIds = selection.selectedIds.filter((id) => {
        const topping = matchingGroup.toppings.find((t) => t.optionKey === id);
        const isBlocked =
          topping?.isBlocked === true ||
          topping?.availableStatus === "N" ||
          topping?.availableStatus === "Inactive";

        if (isBlocked) {
          hasChanges = true;
          return false;
        }
        return true;
      });

      if (newSelectedIds.length === selection.selectedIds.length) {
        // No changes for this group — keep original
        updatedMealGroupSelections[groupName] = selection;
      } else {
        // Filter out subtitles for removed items
        const newSubtitles = { ...selection.subtitles };
        selection.selectedIds.forEach((id) => {
          if (!newSelectedIds.includes(id)) {
            delete newSubtitles[id];
          }
        });
        updatedMealGroupSelections[groupName] = {
          selectedIds: newSelectedIds,
          subtitles: newSubtitles,
        };
      }
    });

    if (hasChanges) {
      setMealGroupSelections(updatedMealGroupSelections);
    }
  }, [groupedMealToppings, mealGroupSelections]);

  // Clean up blocked items from main topping group selections (for edit mode)
  useEffect(() => {
    if (groupedToppings.length === 0) return;
    if (Object.keys(groupSelections).length === 0) return;

    const updatedGroupSelections: GroupSelection = {};
    let hasChanges = false;

    Object.entries(groupSelections).forEach(([groupName, selection]) => {
      const matchingGroup = groupedToppings.find(
        (g) => g.groupName === groupName,
      );

      if (!matchingGroup) {
        hasChanges = true;
        return;
      }

      const newSelectedIds = selection.selectedIds.filter((id) => {
        const topping = matchingGroup.toppings.find((t) => t.optionKey === id);
        const isBlocked =
          topping?.isBlocked === true ||
          topping?.availableStatus === "N" ||
          topping?.availableStatus === "Inactive";

        if (isBlocked) {
          hasChanges = true;
          return false;
        }
        return true;
      });

      if (newSelectedIds.length === selection.selectedIds.length) {
        updatedGroupSelections[groupName] = selection;
      } else {
        const newSubtitles = { ...selection.subtitles };
        selection.selectedIds.forEach((id) => {
          if (!newSelectedIds.includes(id)) {
            delete newSubtitles[id];
          }
        });
        updatedGroupSelections[groupName] = {
          selectedIds: newSelectedIds,
          subtitles: newSubtitles,
        };
      }
    });

    if (hasChanges) {
      setGroupSelections(updatedGroupSelections);
    }
  }, [groupedToppings, groupSelections]);

  const restoreFromInitialValues = useCallback(() => {
    if (!editingItemId || !initialValues) return;

    const values = initialValues as Record<string, any>;

    const stateSetters: Record<string, (value: any) => void> = {
      quantity: setQuantity,
      selectedStyle: setSelectedStyle,
      selectedSecondBread: setSelectedSecondBread,
      selectedCheeseOption: setSelectedCheeseOption,
      selectedVegetables: setSelectedVegetables,
      vegetableSubtitles: setVegetableSubtitles,
      selectedSauces: (val: string | string[]) => {
        if (Array.isArray(val)) {
          setSelectedSauces(val);
        } else if (typeof val === "string") {
          setSelectedSauces(val.split(", ").filter(Boolean));
        }
      },
      selectedDrink: setSelectedDrink,
      selectedSnacks: setSelectedSnacks,
      snackQuantities: setSnackQuantities,
      specialRequest: setSpecialRequest,
      itemPrice: setItemPrice,
      remarks: setRemarks,
      isAlaCarte: setIsAlaCarte,
      mealGroupSelections: setMealGroupSelections,
    };

    const fieldMapping: Record<string, string> = {
      bread: "selectedStyle",
      secondBread: "selectedSecondBread",
      cheeseOption: "selectedCheeseOption",
      vegetables: "selectedVegetables",
      vegetableDetails: "vegetableSubtitles",
      sauce: "selectedSauces",
      snacks: "selectedSnacks",
      snackDetails: "snackQuantities",
      specialRequest: "specialRequest",
      remarks: "remarks",
      price: "itemPrice",
      isAlaCarte: "isAlaCarte",
      mealGroupSelections: "mealGroupSelections",
    };

    Object.keys(values).forEach((key) => {
      const value = values[key];
      if (value === undefined || value === null) return;

      const stateKey = fieldMapping[key] || key;

      if (stateSetters[stateKey]) {
        stateSetters[stateKey](value);
      }

      // Handle topping selections
      if (key === "toppingSelections" && value) {
        setGroupSelections(value as GroupSelection);
      }

      if (key === "topping" && value && typeof value === "object") {
        if (value.toppingSelections) {
          setGroupSelections(value.toppingSelections);
        }
        if (value.toppingList && typeof value.toppingList === "string") {
          pendingToppingListRef.current = value.toppingList;
        }
      }

      if (key === "toppingList" && typeof value === "string") {
        if (!pendingToppingListRef.current) {
          pendingToppingListRef.current = value;
        }
      }

      if ((key === "mealData" || key === "meal") && value) {
        const mealData = value as {
          mealName?: string;
          mealPrice?: number;
          mealToppingList?: string;
          mealToppingPrice?: number;
          mealDrink?: string;
          mealDrinkCode?: string;
          mealSnackNames?: string[];
          mealSelections?: Record<
            string,
            {
              selectedIds: string[];
              subtitles: Record<string, string>;
            }
          >;
        };

        // Restore meal selections
        if (mealData.mealSelections) {
          setMealGroupSelections(mealData.mealSelections as GroupSelection);
        }

        // Restore drink selection (skip if blocked)
        if (mealData.mealDrinkCode) {
          const isBlockedDrink =
            groupedMealToppings.length > 0 &&
            !groupedMealToppings.some((group) =>
              group.toppings.some(
                (t) =>
                  t.ingredientCode === mealData.mealDrinkCode && !t.isBlocked,
              ),
            );
          if (!isBlockedDrink) {
            setSelectedDrink(mealData.mealDrinkCode);
          }
        }

        // Restore snack selections
        if (mealData.mealSnackNames && mealData.mealSnackNames.length > 0) {
          if (groupedMealToppings.length > 0) {
            const snackMap: Record<string, number> = {};
            // Get all snack groups in order
            const snackGroups = groupedMealToppings.filter((group) => {
              const isDrinkGroup = group.toppings.some(
                (t) =>
                  t.ingredientGroupName === "Choose Your Drink" ||
                  t.ingredientGroupName?.toLowerCase().includes("drink") ||
                  t.ingredientGroupName?.toLowerCase().includes("beverage"),
              );
              return !isDrinkGroup;
            });

            // For each snack name, find the matching group in order
            mealData.mealSnackNames.forEach((name: string, index: number) => {
              // Use the index to determine which group to look in
              const groupIndex = Math.min(index, snackGroups.length - 1);
              const targetGroup = snackGroups[groupIndex];

              if (targetGroup) {
                const topping = targetGroup.toppings.find(
                  (t) => t.ingredientName === name || t.optionKey === name,
                );
                if (topping) {
                  // Skip blocked toppings
                  const isBlocked =
                    topping.isBlocked === true ||
                    topping.availableStatus === "N" ||
                    topping.availableStatus === "Inactive";
                  if (isBlocked) return;

                  const fullKey = topping.optionKey;
                  snackMap[fullKey] = (snackMap[fullKey] || 0) + 1;
                  return;
                }
              }

              // Fallback: search all groups
              let found = false;
              for (const group of groupedMealToppings) {
                const isDrinkGroup = group.toppings.some(
                  (t) =>
                    t.ingredientGroupName === "Choose Your Drink" ||
                    t.ingredientGroupName?.toLowerCase().includes("drink") ||
                    t.ingredientGroupName?.toLowerCase().includes("beverage"),
                );
                if (isDrinkGroup) continue;

                const topping = group.toppings.find(
                  (t) => t.ingredientName === name,
                );
                if (topping) {
                  // Skip blocked toppings
                  const isBlocked =
                    topping.isBlocked === true ||
                    topping.availableStatus === "N" ||
                    topping.availableStatus === "Inactive";
                  if (isBlocked) return;

                  const fullKey = topping.optionKey;
                  snackMap[fullKey] = (snackMap[fullKey] || 0) + 1;
                  found = true;
                  break;
                }
              }
              if (!found) {
                snackMap[name] = (snackMap[name] || 0) + 1;
              }
            });
            setSnackQuantities(snackMap);
          } else {
            pendingMealSnackNamesRef.current = mealData.mealSnackNames;
          }
        }

        setIsAlaCarte(false);
      }

      if (key === "mealName" && value && comboMealsData) {
        const mealName = value as string;
        for (const combo of comboMealsData) {
          const meal = combo.meals.find((m) => m.mealName === mealName);
          if (meal) {
            const comboMeal = {
              combo: combo,
              meal: meal,
            };
            setSelectedComboMeal(comboMeal);
            setIsAlaCarte(false);
            break;
          }
        }
      }
    });

    if (values.topping && typeof values.topping === "object") {
      if (values.topping.toppingSelections) {
        setGroupSelections(values.topping.toppingSelections);
      }
    }
  }, [editingItemId, initialValues, comboMealsData, groupedMealToppings]);

  useEffect(() => {
    const pendingSnackNames = pendingMealSnackNamesRef.current;
    if (pendingSnackNames && groupedMealToppings.length > 0) {
      try {
        const snackNames = pendingSnackNames;
        const snackMap: Record<string, number> = {};
        snackNames.forEach((name: string) => {
          let found = false;
          for (const group of groupedMealToppings) {
            const isDrinkGroup = group.toppings.some(
              (t) =>
                t.ingredientGroupName === "Choose Your Drink" ||
                t.ingredientGroupName?.toLowerCase().includes("drink") ||
                t.ingredientGroupName?.toLowerCase().includes("beverage"),
            );

            if (isDrinkGroup) continue;

            const topping = group.toppings.find(
              (t) => t.ingredientName === name,
            );
            if (topping) {
              const fullKey = topping.optionKey;
              snackMap[fullKey] = (snackMap[fullKey] || 0) + 1;
              found = true;
              break;
            }
          }
          if (!found) {
            snackMap[name] = (snackMap[name] || 0) + 1;
          }
        });
        if (Object.keys(snackMap).length > 0) {
          setSnackQuantities(snackMap);
        }
        pendingMealSnackNamesRef.current = null;
      } catch (e) {
        console.error("Failed to restore pending meal snack names:", e);
      }
    }
  }, [groupedMealToppings]);

  useEffect(() => {
    const handleScroll = () => {
      if (scrollContainerRef.current) {
        const { scrollTop, scrollHeight, clientHeight } =
          scrollContainerRef.current;
        const scrollableDistance = scrollHeight - clientHeight;

        if (scrollableDistance > 0) {
          const scrollPercentage = scrollTop / scrollableDistance;
          setShowScrollTop(scrollPercentage > 0.1);
        } else {
          setShowScrollTop(false);
        }
      }
    };

    const container = scrollContainerRef.current;
    if (container) {
      container.addEventListener("scroll", handleScroll);
      handleScroll();
    }

    return () => {
      if (container) container.removeEventListener("scroll", handleScroll);
    };
  }, [groupedToppings, groupedMealToppings]); // re-run when long lists mount/change

  useEffect(() => {
    if (editingItemId && initialValues && groupedToppings.length > 0) {
      const hasMealData =
        !!initialValues.mealData ||
        !!initialValues.meal ||
        !!initialValues.mealName;
      if (!hasMealData || comboMealsData !== null) {
        if (Object.keys(groupSelections).length === 0) {
          restoreFromInitialValues();
        }
      }
    }
  }, [
    groupedToppings,
    editingItemId,
    initialValues,
    restoreFromInitialValues,
    groupSelections,
    comboMealsData,
  ]);
  useEffect(() => {
    const pendingList = pendingToppingListRef.current;
    if (
      pendingList &&
      groupedToppings.length > 0 &&
      Object.keys(groupSelections).length === 0
    ) {
      const toppingsFromList = pendingList
        .split(",")
        .filter(Boolean)
        .map((t) => {
          const [code, qty] = t.split(":");
          return { code, qty: parseInt(qty) || 1 };
        });

      const groupState = new Map<string, GroupReconstructState>(
        groupedToppings.map((g) => [
          g.groupName,
          { selectedIds: [], subtitles: {} },
        ]),
      );

      // 👇 outer loop = entries IN toppingList ORDER (preserves user's actual choice order)
      toppingsFromList.forEach((entry) => {
        for (const group of groupedToppings) {
          const state = groupState.get(group.groupName)!;
          const maxSelect = group.selectionRangeMax ?? 99;
          if (state.selectedIds.length >= maxSelect) continue; // group full, try next group

          const topping = group.toppings.find(
            (t) => t.ingredientCode === entry.code,
          );
          if (topping && !state.selectedIds.includes(topping.optionKey)) {
            state.selectedIds.push(topping.optionKey);
            state.subtitles[topping.optionKey] =
              entry.qty === 2 ? "EXTRA" : "STANDARD";
            break; // assign to first eligible group only, move to next entry
          }
        }
      });

      const reconstructedSelections: GroupSelection = {};
      groupState.forEach((state, groupName) => {
        if (state.selectedIds.length > 0) {
          reconstructedSelections[groupName] = state;
        }
      });

      if (Object.keys(reconstructedSelections).length > 0) {
        setGroupSelections(reconstructedSelections);
        pendingToppingListRef.current = null;
      }
    }
  }, [groupedToppings, groupSelections]);

  const roundPrice = (n: number): number => Math.round(n * 100) / 100;

  const totalPrice = useMemo(() => {
    const qty = editId ? quantities : quantity;
    const hasCampaignVoucher = !isVoucherFlow && (
      !editId ? true : !selectedVouchers?.some((voucher) => voucher.isCampaign !== true)
    );

    const effectivePrice =
      hasCampaignVoucher && item?.campaign?.overridePrice != null
        ? item.campaign.overridePrice
        : (item?.price ?? 0);
    const basePrice = roundPrice(effectivePrice);
    console.log("basePrice:", basePrice);
    let toppingPrice = 0;
    let normalPrice = 0;

    groupedToppings.forEach((group, groupIndex) => {
      const selection = groupSelections[group.groupName];
      if (selection) {
        group.toppings.forEach((topping) => {
          if (topping.isBlocked) return;
          if (selection.selectedIds.includes(topping.optionKey)) {
            const subtitle =
              selection.subtitles[topping.optionKey] ?? "STANDARD";
            const multiplier = subtitle === "EXTRA" ? 2 : 1;
            const price = (topping.unitPrice ?? 0) * multiplier;

            if (groupIndex === 0 && (item?.price ?? 0) <= 0) {
              normalPrice = roundPrice(normalPrice + price);
              toppingPrice = roundPrice(toppingPrice + price);
            } else {
              toppingPrice = roundPrice(toppingPrice + price);
            }
          }
        });
      }
    });

    let mealUpgradePrice = 0;

    if (!isAlaCarte && selectedComboMeal) {
      mealUpgradePrice = roundPrice(
        mealUpgradePrice + (selectedComboMeal.meal.mealPrice || 0),
      );

      if (selectedDrink) {
        const drinkTopping = groupedMealToppings
          .flatMap((group) => group.toppings)
          .find((t) => t.ingredientCode === selectedDrink);
        if (drinkTopping && !drinkTopping.isBlocked) {
          mealUpgradePrice = roundPrice(
            mealUpgradePrice + (drinkTopping.unitPrice || 0),
          );
        }
      }

      Object.entries(snackQuantities).forEach(([snackKey, qty]) => {
        const snackTopping = groupedMealToppings
          .flatMap((group) => group.toppings)
          .find((t) => t.optionKey === snackKey);
        if (snackTopping && !snackTopping.isBlocked) {
          mealUpgradePrice = roundPrice(
            mealUpgradePrice + (snackTopping.unitPrice || 0) * qty,
          );
        }
      });

      Object.values(mealGroupSelections).forEach((group) => {
        group.selectedIds.forEach((id) => {
          const subtitle = group.subtitles[id];
          const qty = subtitle === "EXTRA" ? 2 : 1;
          const topping = groupedMealToppings
            .flatMap((g) => g.toppings)
            .find((t) => t.optionKey === id);
          if (topping && !topping.isBlocked) {
            mealUpgradePrice = roundPrice(
              mealUpgradePrice + (topping.unitPrice || 0) * qty,
            );
          }
        });
      });
    }

    toppingPriceRef.current = roundPrice(toppingPrice);
    normalPriceRef.current = roundPrice(normalPrice);

    console.log(item, item?.normalPrice, "Lorenzo");

    const adjustedToppingPrice =
      item?.normalPrice === 0
        ? roundPrice(toppingPrice - basePrice)
        : roundPrice(toppingPrice);

    return roundPrice(
      (basePrice + adjustedToppingPrice + roundPrice(mealUpgradePrice)) * qty,
    );
  }, [
    item,
    isVoucherFlow,
    quantity,
    quantities,
    groupedToppings,
    groupSelections,
    editId,
    selectedComboMeal,
    isAlaCarte,
    selectedDrink,
    snackQuantities,
    mealGroupSelections,
    groupedMealToppings,
    selectedVouchers, // NEW — hasCampaignVoucher reads this; without it as a
    // dependency, totalPrice never recomputes when a campaign voucher is
    // seeded/removed elsewhere, leaving basePrice stuck on the stale value.
  ]);

  const isAutoSelectGroup = useCallback((group: ToppingGroup) => {
    const availableToppings = group.toppings.filter((t) => !t.isBlocked).length;
    return (
      group.selectionRangeMin === group.selectionRangeMax &&
      group.selectionRangeMin > 0 &&
      group.selectionRangeMin === availableToppings
    );
  }, []);

  useEffect(() => {
    const hasSavedGuestSelections = sessionStorage.getItem(
      "guestToppingSelections",
    );

    if (
      groupedToppings.length > 0 &&
      Object.keys(groupSelections).length === 0 &&
      !hasSavedGuestSelections
    ) {
      if (
        !editingItemId ||
        (!initialValues?.toppingSelections &&
          !(initialValues as any)?.toppingList)
      ) {
        const initialSelections: GroupSelection = {};
        groupedToppings.forEach((group) => {
          const selectedIds: string[] = [];
          const subtitles: Record<string, "STANDARD" | "EXTRA"> = {};

          if (isAutoSelectGroup(group)) {
            group.toppings.forEach((topping) => {
              if (!topping.isBlocked) {
                selectedIds.push(topping.optionKey);
                subtitles[topping.optionKey] = "STANDARD";
              }
            });
          } else {
            group.toppings.forEach((topping) => {
              if (topping.baseTopping && !topping.isBlocked) {
                selectedIds.push(topping.optionKey);
                subtitles[topping.optionKey] = "STANDARD";
              }
            });
          }
          initialSelections[group.groupName] = { selectedIds, subtitles };
        });
        setGroupSelections(initialSelections);
      } else if (
        editingItemId &&
        !initialValues?.toppingSelections &&
        (initialValues as any)?.toppingList
      ) {
        const toppingListStr = (initialValues as any).toppingList as string;
        const toppingsFromList = toppingListStr
          .split(",")
          .filter(Boolean)
          .map((t) => {
            const [code, qty] = t.split(":");
            return { code, qty: parseInt(qty) || 1 };
          });

        const groupState = new Map<string, GroupReconstructState>(
          groupedToppings.map((g) => [
            g.groupName,
            { selectedIds: [], subtitles: {} },
          ]),
        );

        toppingsFromList.forEach((entry) => {
          for (const group of groupedToppings) {
            const state = groupState.get(group.groupName)!;
            const maxSelect = group.selectionRangeMax ?? 99;
            if (state.selectedIds.length >= maxSelect) continue;

            const topping = group.toppings.find(
              (t) => t.ingredientCode === entry.code,
            );
            if (topping && !state.selectedIds.includes(topping.optionKey)) {
              state.selectedIds.push(topping.optionKey);
              state.subtitles[topping.optionKey] =
                entry.qty === 2 ? "EXTRA" : "STANDARD";
              break;
            }
          }
        });

        const reconstructedSelections: GroupSelection = {};
        groupState.forEach((state, groupName) => {
          if (state.selectedIds.length > 0) {
            reconstructedSelections[groupName] = state;
          }
        });

        setGroupSelections(reconstructedSelections);
      }
    }
  }, [
    groupedToppings,
    groupSelections,
    editingItemId,
    initialValues,
    isAutoSelectGroup,
  ]);

  const toggleToppingSelection = useCallback(
    (groupName: string, topping: ToppingItem) => {
      const currentGroup = groupedToppings.find(
        (g) => g.groupName === groupName,
      );

      if (topping.isBlocked) return;

      setGroupSelections((prev) => {
        const groupSelection = prev[groupName] ?? {
          selectedIds: [],
          subtitles: {},
        };
        const isSelected = groupSelection.selectedIds.includes(
          topping.optionKey,
        );
        let newSelectedIds = [...groupSelection.selectedIds];
        let newSubtitles = { ...groupSelection.subtitles };

        const isSingleSelect = currentGroup?.selectionRangeMax === 1;
        const maxSlots = currentGroup?.selectionRangeMax ?? 99;

        const getSlotsUsed = (
          ids: string[],
          subtitles: Record<string, string>,
        ): number => {
          return ids.reduce((total, id) => {
            return total + (subtitles[id] === "EXTRA" ? 2 : 1);
          }, 0);
        };

        if (isSelected) {
          if (topping.baseTopping) {
            showValidationError(
              "This <strong>required</strong> topping cannot be removed",
            );
            return prev;
          }
          newSelectedIds = newSelectedIds.filter(
            (id) => id !== topping.optionKey,
          );
          delete newSubtitles[topping.optionKey];
        } else {
          const ingredientName = topping.ingredientName.toLowerCase();
          const isAllTopping = /\ball\b/.test(ingredientName);
          const isNoTopping = /\bno\b/.test(ingredientName);

          if (isAllTopping || isNoTopping) {
            newSelectedIds = [topping.optionKey];
            newSubtitles = { [topping.optionKey]: "STANDARD" };
          } else if (isSingleSelect) {
            newSelectedIds = [topping.optionKey];
            newSubtitles = { [topping.optionKey]: "STANDARD" };
          } else {
            if (currentGroup) {
              const allOrNoToppings = currentGroup.toppings.filter((t) => {
                const name = t.ingredientName.toLowerCase();
                return /\ball\b/.test(name) || /\bno\b/.test(name);
              });

              allOrNoToppings.forEach((t) => {
                newSelectedIds = newSelectedIds.filter(
                  (id) => id !== t.optionKey,
                );
                delete newSubtitles[t.optionKey];
              });
            }

            const tempIds = [...newSelectedIds, topping.optionKey];
            const tempSubtitles = {
              ...newSubtitles,
              [topping.optionKey]: "STANDARD",
            };

            if (getSlotsUsed(tempIds, tempSubtitles) > maxSlots) {
              return prev;
            }

            newSelectedIds.push(topping.optionKey);
            newSubtitles[topping.optionKey] = "STANDARD";
          }
        }

        return {
          ...prev,
          [groupName]: { selectedIds: newSelectedIds, subtitles: newSubtitles },
        };
      });
    },
    [groupedToppings, isAutoSelectGroup],
  );

  const toggleMealToppingSelection = useCallback(
    (groupName: string, topping: ToppingItem, group: ToppingGroup) => {
      setMealGroupSelections((prev) => {
        const groupSelection = prev[groupName] ?? {
          selectedIds: [],
          subtitles: {},
        };
        const isSelected = groupSelection.selectedIds.includes(
          topping.optionKey,
        );

        const currentCount = groupSelection.selectedIds.length;

        if (isSelected) {
          const newSelectedIds = groupSelection.selectedIds.filter(
            (id) => id !== topping.optionKey,
          );
          const newSubtitles: Record<string, "STANDARD" | "EXTRA"> = {
            ...groupSelection.subtitles,
          };
          delete newSubtitles[topping.optionKey];
          return {
            ...prev,
            [groupName]: {
              selectedIds: newSelectedIds,
              subtitles: newSubtitles,
            },
          };
        }

        const newSelectedIds = [
          ...groupSelection.selectedIds,
          topping.optionKey,
        ];
        const newSubtitles: Record<string, "STANDARD" | "EXTRA"> = {
          ...groupSelection.subtitles,
          [topping.optionKey]: "STANDARD",
        };

        return {
          ...prev,
          [groupName]: {
            selectedIds: newSelectedIds,
            subtitles: newSubtitles,
          },
        };
      });
    },
    [],
  );

  const calculateSlotsUsed = useCallback(
    (groupName: string): number => {
      const selection = groupSelections[groupName];
      if (!selection) return 0;
      return selection.selectedIds.reduce((total, id) => {
        return total + (selection.subtitles[id] === "EXTRA" ? 2 : 1);
      }, 0);
    },
    [groupSelections],
  );

  const hasSpecialToppingSelected = useCallback(
    (groupName: string): boolean => {
      const selection = groupSelections[groupName];
      if (!selection) return false;

      const group = groupedToppings.find((g) => g.groupName === groupName);
      if (!group) return false;

      return selection.selectedIds.some((id) => {
        const topping = group.toppings.find((t) => t.optionKey === id);
        if (!topping) return false;
        const name = topping.ingredientName.toLowerCase();
        return /\bno\b/.test(name) || /\ball\b/.test(name);
      });
    },
    [groupedToppings, groupSelections],
  );

  useEffect(() => {
    if (groupedToppings.length === 0 || editingItemId) return;

    // Get all groups that have a max selection limit (selectionRangeMax > 0)
    // AND are not auto-select groups (where min === max)
    const trackedGroups = groupedToppings.filter(
      (group) => group.selectionRangeMax > 0 && !isAutoSelectGroup(group),
    );

    if (trackedGroups.length === 0) return;

    // Check which groups are complete (reached max OR has "No"/"All" selected)
    const completedGroups: string[] = [];

    for (const group of trackedGroups) {
      const slotsUsed = calculateSlotsUsed(group.groupName);
      const hasSpecial = hasSpecialToppingSelected(group.groupName);

      // A group is considered "complete" when:
      // 1. It reaches the max, OR
      // 2. It has a "No" or "All" topping selected
      let isComplete = false;

      if (slotsUsed >= group.selectionRangeMax || hasSpecial) {
        isComplete = true;
      }

      if (isComplete) {
        completedGroups.push(group.groupName);
      }
    }

    // Find newly completed groups (not in the ref)
    const newlyCompleted = completedGroups.filter(
      (name) => !completedGroupsRef.current.has(name),
    );

    // If there are newly completed groups, find the next incomplete group
    if (newlyCompleted.length > 0) {
      // Add all completed groups to the ref
      completedGroups.forEach((name) => completedGroupsRef.current.add(name));

      // Find the last completed group index
      let lastCompletedIndex = -1;
      for (let i = 0; i < groupedToppings.length; i++) {
        const group = groupedToppings[i];
        if (completedGroups.includes(group.groupName)) {
          lastCompletedIndex = i;
        }
      }

      // Find the next group after the last completed one that is not yet complete
      let nextGroupIndex = -1;
      for (let i = lastCompletedIndex + 1; i < groupedToppings.length; i++) {
        const group = groupedToppings[i];
        // Check if this group has a max limit
        if (group.selectionRangeMax > 0 && !isAutoSelectGroup(group)) {
          // Check if this group is already completed
          if (!completedGroups.includes(group.groupName)) {
            nextGroupIndex = i;
            break;
          }
        }
      }

      // Scroll to the next incomplete group
      if (nextGroupIndex > -1) {
        const nextGroup = groupedToppings[nextGroupIndex];
        const targetRef = groupRefs.current[nextGroup.groupName];

        if (targetRef) {
          setTimeout(() => {
            targetRef.scrollIntoView({ behavior: "smooth", block: "start" });
          }, 400);
        }
      }
    }
  }, [
    groupedToppings,
    groupSelections,
    calculateSlotsUsed,
    editingItemId,
    isAutoSelectGroup,
    hasSpecialToppingSelected,
  ]);

  useEffect(() => {
    if (
      groupedMealToppings.length === 0 ||
      editingItemId ||
      !selectedComboMeal ||
      isAlaCarte
    )
      return;

    // Get all meal groups that have a max selection limit (selectionRangeMax > 0)
    const trackedMealGroups = groupedMealToppings.filter(
      (group) => group.selectionRangeMax > 0,
    );

    if (trackedMealGroups.length === 0) return;

    // Check which meal groups are complete (reached max)
    const completedMealGroups: string[] = [];

    for (const group of trackedMealGroups) {
      const isDrinkGroup = group.toppings.some(
        (t) =>
          t.ingredientGroupName === "Choose Your Drink" ||
          t.ingredientGroupName?.toLowerCase().includes("drink") ||
          t.ingredientGroupName?.toLowerCase().includes("beverage"),
      );

      let totalSelected = 0;
      if (isDrinkGroup) {
        totalSelected = selectedDrink ? 1 : 0;
      } else {
        totalSelected = Object.keys(snackQuantities)
          .filter((key) => group.toppings.some((t) => t.optionKey === key))
          .reduce((sum, key) => sum + (snackQuantities[key] || 0), 0);
      }

      // Check if "No" or "All" topping is selected in this meal group
      const hasSpecial = group.toppings.some((topping) => {
        const name = topping.ingredientName.toLowerCase();
        return (
          (/\bno\b/.test(name) || /\ball\b/.test(name)) &&
          snackQuantities[topping.optionKey] > 0
        );
      });

      let isComplete = false;
      if (totalSelected >= group.selectionRangeMax || hasSpecial) {
        isComplete = true;
      }

      if (isComplete) {
        completedMealGroups.push(group.groupName);
      }
    }

    // Find newly completed meal groups
    const newlyCompleted = completedMealGroups.filter(
      (name) => !mealCompletedGroupsRef.current.has(name),
    );

    if (newlyCompleted.length > 0) {
      completedMealGroups.forEach((name) =>
        mealCompletedGroupsRef.current.add(name),
      );

      // Find the last completed group index
      let lastCompletedIndex = -1;
      for (let i = 0; i < groupedMealToppings.length; i++) {
        const group = groupedMealToppings[i];
        if (completedMealGroups.includes(group.groupName)) {
          lastCompletedIndex = i;
        }
      }

      // Find the next group after the last completed one
      let nextGroupIndex = -1;
      for (
        let i = lastCompletedIndex + 1;
        i < groupedMealToppings.length;
        i++
      ) {
        const group = groupedMealToppings[i];
        if (!completedMealGroups.includes(group.groupName)) {
          nextGroupIndex = i;
          break;
        }
      }

      // Scroll to the next incomplete meal group
      if (nextGroupIndex > -1) {
        const nextGroup = groupedMealToppings[nextGroupIndex];
        const mealSection = mealSectionRef.current;

        if (mealSection) {
          const groupElements = mealSection.querySelectorAll(".meal-group");
          let targetElement: Element | null = null;

          for (const el of groupElements) {
            const header = el.querySelector("h5");
            if (header?.textContent?.includes(nextGroup.groupName)) {
              targetElement = el;
              break;
            }
          }

          if (targetElement) {
            setTimeout(() => {
              targetElement.scrollIntoView({
                behavior: "smooth",
                block: "start",
              });
            }, 400);
          }
        }
      }
    }
  }, [
    groupedMealToppings,
    snackQuantities,
    selectedDrink,
    selectedComboMeal,
    isAlaCarte,
    editingItemId,
  ]);

  /* TEMP: Cheese-keyword dimming/disable for "Extras" is commented out.
  useEffect(() => {
    if (!cheeseGroupName || !extrasGroupName) return;

    const cheeseGroupSelection = groupSelections[cheeseGroupName];
    if (!cheeseGroupSelection) return;

    const isWithoutCheese = cheeseGroupSelection.selectedIds.some((id) => {
      const cheeseTopping = groupedToppings
        .find((g) => g.groupName === cheeseGroupName)
        ?.toppings.find((t) => t.optionKey === id);
      return cheeseTopping?.ingredientName.toLowerCase().includes("without");
    });

    if (isWithoutCheese) {
      const extrasSelection = groupSelections[extrasGroupName];
      if (extrasSelection && extrasSelection.selectedIds.length > 0) {
        const cheeseKeywords = ["cheese", "mozzarella"];
        const cheeseExtrasSelected = extrasSelection.selectedIds.filter(
          (id) => {
            const topping = groupedToppings
              .find((g) => g.groupName === extrasGroupName)
              ?.toppings.find((t) => t.optionKey === id);
            const name = topping?.ingredientName.toLowerCase() ?? "";
            return cheeseKeywords.some((kw) => name.includes(kw));
          },
        );

        if (cheeseExtrasSelected.length > 0) {
          setGroupSelections((prev) => {
            const extras = prev[extrasGroupName];
            if (!extras) return prev;
            const newExtras = {
              selectedIds: [...extras.selectedIds],
              subtitles: { ...extras.subtitles },
            };
            newExtras.selectedIds = newExtras.selectedIds.filter(
              (id) => !cheeseExtrasSelected.includes(id),
            );
            cheeseExtrasSelected.forEach((id) => {
              delete newExtras.subtitles[id];
            });
            return { ...prev, [extrasGroupName]: newExtras };
          });
        }
      }
    }
  }, [groupSelections, cheeseGroupName, extrasGroupName, groupedToppings]);
  */

  const validateSelection = useCallback((): {
    valid: boolean;
    firstInvalidGroupName: string | null;
    minRequired: number;
  } => {
    for (const group of groupedToppings) {
      const selection = groupSelections[group.groupName];
      const selectedCount = selection?.selectedIds.length ?? 0;

      if (group.hasMandatory) {
        if (!selection || selectedCount === 0)
          return {
            valid: false,
            firstInvalidGroupName: group.groupName,
            minRequired: 1,
          };
        if (
          !group.toppings.some(
            (t) => t.baseTopping && selection.selectedIds.includes(t.optionKey),
          )
        )
          return {
            valid: false,
            firstInvalidGroupName: group.groupName,
            minRequired: 1,
          };
      }

      const slotsUsed = calculateSlotsUsed(group.groupName);
      if (group.selectionRangeMin > 0 && slotsUsed < group.selectionRangeMin) {
        return {
          valid: false,
          firstInvalidGroupName: group.groupName,
          minRequired: group.selectionRangeMin,
        };
      }
    }
    return { valid: true, firstInvalidGroupName: null, minRequired: 0 };
  }, [groupedToppings, groupSelections, calculateSlotsUsed]);

  const validateMealSelection = useCallback((): {
    valid: boolean;
    firstInvalidGroupName: string | null;
    minRequired: number;
  } => {
    if (isAlaCarte || !selectedComboMeal) {
      return { valid: true, firstInvalidGroupName: null, minRequired: 0 };
    }

    // Debug logging
    console.log("[validateMealSelection] Checking drink selection:", {
      selectedDrink,
      groupedMealToppingsLength: groupedMealToppings.length,
    });

    for (const group of groupedMealToppings) {
      const isDrinkGroup = group.toppings.some(
        (t) =>
          t.ingredientGroupName === "Choose Your Drink" ||
          t.ingredientGroupName?.toLowerCase().includes("drink") ||
          t.ingredientGroupName?.toLowerCase().includes("beverage"),
      );

      if (isDrinkGroup) {
        // Check if ANY drink is selected by checking selectedDrink against the group
        // Also check if the selectedDrink matches by ingredientCode OR optionKey for flexibility
        const hasDrinkSelected = selectedDrink
          ? group.toppings.some(
              (t) =>
                (t.ingredientCode === selectedDrink ||
                  t.optionKey === selectedDrink) &&
                !t.isBlocked,
            )
          : false;

        console.log("[validateMealSelection] Drink group validation:", {
          hasDrinkSelected,
          selectedDrink,
          groupHasMandatory: group.hasMandatory,
          selectionRangeMin: group.selectionRangeMin,
          availableToppings: group.toppings
            .filter((t) => !t.isBlocked)
            .map((t) => ({
              ingredientCode: t.ingredientCode,
              optionKey: t.optionKey,
              ingredientName: t.ingredientName,
            })),
        });

        if (group.hasMandatory && !hasDrinkSelected) {
          return {
            valid: false,
            firstInvalidGroupName: "Choose Your Drink",
            minRequired: 1,
          };
        }

        if (group.selectionRangeMin > 0 && !hasDrinkSelected) {
          return {
            valid: false,
            firstInvalidGroupName: "Choose Your Drink",
            minRequired: group.selectionRangeMin,
          };
        }
        continue;
      }

      const selectedCount = Object.keys(snackQuantities)
        .filter((key) => group.toppings.some((t) => t.optionKey === key))
        .reduce((sum, key) => sum + (snackQuantities[key] || 0), 0);

      if (group.hasMandatory) {
        const hasBaseSelected = group.toppings.some(
          (t) => t.baseTopping && snackQuantities[t.optionKey] > 0,
        );
        if (!hasBaseSelected) {
          return {
            valid: false,
            firstInvalidGroupName: group.groupName,
            minRequired: 1,
          };
        }
      }

      if (
        group.selectionRangeMin > 0 &&
        selectedCount < group.selectionRangeMin
      ) {
        return {
          valid: false,
          firstInvalidGroupName: group.groupName,
          minRequired: group.selectionRangeMin,
        };
      }
    }

    return { valid: true, firstInvalidGroupName: null, minRequired: 0 };
  }, [
    isAlaCarte,
    selectedComboMeal,
    groupedMealToppings,
    selectedDrink,
    snackQuantities,
  ]);

  const showValidationError = (
    message: string,
    sectionRef?: HTMLDivElement | null,
  ) => {
    setValidationError(message);
    setIsErrorVisible(true);
    if (errorTimeoutRef.current) clearTimeout(errorTimeoutRef.current);
    errorTimeoutRef.current = setTimeout(() => {
      setIsErrorVisible(false);
      setTimeout(() => setValidationError(null), 300);
    }, 5000);
    if (sectionRef)
      setTimeout(() => {
        sectionRef.scrollIntoView({ behavior: "smooth", block: "center" });
      }, 100);
  };

  const handleClose = useCallback(() => {
    if (closingRef.current) return;
    closingRef.current = true;

    const menuPath = `/menu/${orderType ?? "to-go"}`;
    if (isVoucherFlow) router.back();
    else router.replace(menuPath);
  }, [router, orderType, isVoucherFlow]);

  useEffect(() => {
    const cameFromLogin = sessionStorage.getItem("redirectAfterLogin");
    if (cameFromLogin && isOpen && authCookies) {
      // Restore the guest's full selection state after login. The saved keys are
      // removed inside the rAF callback (rather than synchronously) so the
      // auto-select effect — which runs BEFORE this effect on mount — still sees
      // them and skips populating default selections. The rAF also guarantees
      // this runs after the isOpen effect's resets.
      requestAnimationFrame(() => {
        const savedSelections = sessionStorage.getItem(
          "guestToppingSelections",
        );
        if (savedSelections) {
          try {
            setGroupSelections(JSON.parse(savedSelections) as GroupSelection);
          } catch (error) {
            console.error("Failed to restore topping selections:", error);
          }
          sessionStorage.removeItem("guestToppingSelections");
        }

        const savedQuantity = sessionStorage.getItem("guestQuantity");
        if (savedQuantity) {
          const qty = parseInt(savedQuantity, 10) || 1;
          setQuantity(qty);
          sessionStorage.removeItem("guestQuantity");
        }

        // Restore the "Make it a Meal" selection together with its drink, snacks
        const savedMealState = sessionStorage.getItem("guestMealState");
        if (savedMealState) {
          try {
            const parsed = JSON.parse(savedMealState) as {
              isAlaCarte?: boolean;
              selectedComboMeal?: NonNullable<typeof selectedComboMeal>;
              mealGroupSelections?: GroupSelection;
              selectedDrink?: string;
              snackQuantities?: Record<string, number>;
              selectedSnacks?: string[];
            };
            if (typeof parsed.isAlaCarte === "boolean") {
              setIsAlaCarte(parsed.isAlaCarte);
            }
            setSelectedComboMeal(parsed.selectedComboMeal ?? null);
            if (parsed.mealGroupSelections) {
              setMealGroupSelections(parsed.mealGroupSelections);
            }
            if (parsed.selectedDrink) {
              setSelectedDrink(parsed.selectedDrink);
            }
            if (parsed.snackQuantities) {
              setSnackQuantities(parsed.snackQuantities);
            }
            if (parsed.selectedSnacks) {
              setSelectedSnacks(parsed.selectedSnacks);
            }
          } catch (error) {
            console.error("Failed to restore meal state:", error);
          }
          sessionStorage.removeItem("guestMealState");
        }
      });

      // Remove the redirect flag after restoration
      sessionStorage.removeItem("redirectAfterLogin");
    }
  }, [isOpen, authCookies]);

  const handleDecreaseQuantity = () => {
    if (itemId && editId) {
      setQuantities((prev) => Math.max(prev - 1, isVoucherFlow ? 1 : 0));
    } else {
      setQuantity((prev) => Math.max(prev - 1, 1));
    }
  };

  const handleIncreaseQuantity = () => {
    if (itemId && editId) setQuantities((prev) => Math.min(prev + 1, Math.max(prev, maxVoucherQuantity)));
    else setQuantity((prev) => Math.min(prev + 1, maxVoucherQuantity));
  };

  const syncVouchersAfterCartChange = (updatedCart: MenuItemProps[]) => {
    if (!selectedVouchers || selectedVouchers.length === 0) return;

    // Cart is empty → clear everything
    if (updatedCart.length === 0) {
      setSelectedVouchers([]);
      setVoucherDiscount(0);
      return;
    }

    const removeIdx = new Set<number>();
    let removedBogo = false;

    selectedVouchers.forEach((voucher, i) => {
      // ── Campaign (SOTD): tied to one product ──
      if (voucher.isCampaign) {
        const stillExists = updatedCart.some((item) =>
          voucher.discountMenuItemCodes?.includes(item.productCode),
        );
        if (!stillExists) removeIdx.add(i);
        return;
      }

      // ── Free item voucher: needs its trigger item AND the free item ──
      if (voucher.voucherType?.toLowerCase() === "free item") {
        const triggerExists = getBuyItems(voucher, updatedCart).length > 0;
        const freeItemExists = updatedCart.some(
          (item) => item.id === voucher.id,
        );
        if (!triggerExists || !freeItemExists) removeIdx.add(i);
        return;
      }

      // ── Buy One Free One ──
      if (voucher.isBuyOneGetOne) {
        if (!isBogoStillValid(voucher, updatedCart)) {
          removeIdx.add(i);
          removedBogo = true;
        }
        return;
      }

      // ── All products: only removed when the cart is empty (handled above) ──
      if (voucher.isAllMenuItem) return;

      // ── Product / category, included / excluded ──
      if (getBuyItems(voucher, updatedCart).length === 0) {
        removeIdx.add(i);
      }
    });

    // Free item vouchers: if the trigger is gone, remove the free item from the cart too
    let finalCart = updatedCart;
    selectedVouchers.forEach((voucher, i) => {
      if (
        removeIdx.has(i) &&
        voucher.voucherType?.toLowerCase() === "free item" &&
        getBuyItems(voucher, updatedCart).length === 0
      ) {
        finalCart = finalCart.filter((item) => item.id !== voucher.id);
      }
    });
    if (finalCart !== updatedCart) setCart(finalCart);

    if (removedBogo) {
      toast.info("Not enough items in your cart for this voucher");
    }

    // Keep remaining vouchers, trimming discount codes to items still in the cart
    const workingVouchers = selectedVouchers
      .filter((_, i) => !removeIdx.has(i))
      .map((voucher) => {
        if (
          voucher.isAllMenuItem ||
          voucher.isBuyOneGetOne ||
          voucher.isCampaign
        ) {
          return voucher; // BOGO codes are recomputed on the checkout page
        }

        const codes = voucher.discountMenuItemCodes ?? [];
        const remaining = codes.filter((code) =>
          finalCart.some((item) => item.productCode === code),
        );
        return remaining.length === codes.length
          ? voucher
          : { ...voucher, discountMenuItemCodes: remaining };
      });

    if (finalCart.length === 0) {
      setSelectedVouchers([]);
      setVoucherDiscount(0);
      return;
    }

    // ── Re-add campaign (SOTD) vouchers for campaign items still in the cart ──
    const hasCampaignVoucher = workingVouchers.some(
      (v) => v.isCampaign === true,
    );
    const newlyAddedVouchers: typeof workingVouchers = [];

    if (hasCampaignVoucher) {
      finalCart.forEach((item) => {
        const campaign = item.campaign;
        if (!campaign) return;

        const alreadyHasVoucher = workingVouchers.some(
          (v) => v.isCampaign && v.itemID === campaign.id.toString(),
        );
        if (alreadyHasVoucher) return;

        const discountPrice = item.price - (campaign.overridePrice ?? 0);

        newlyAddedVouchers.push({
          promoCode:  campaign.id.toString(),
          menuGroup: "DISCOUNT",
          itemID: campaign.id.toString(),
          itemName: campaign.campaignName ?? "",
          itemQty: "",
          itemPrice: "",
          sizeID: "0",
          specialInstruction: "",
          minSpendingAmount: 0,
          voucherCode: "",
          discountMenuItemCodes: [item.productCode],
          menuId: "",
          voucherTypes: "",
          campaignId: "",
          voucherType: "cash",
          isAllMenuItem: false,
          menuItemCodes: [],
          applyQuantity: item.quantity ?? 0,
          maxCapped: 0,
          discountAmount: discountPrice ?? 0,
          discountPercentage: 0,
          quantity: 0,
          isLowestPrice: false,
          isCampaign: true,
          valueType: "absolute",
          type: campaign.type,
          isStackable: campaign.isStackable,
          priority: campaign.priority,
        } as (typeof workingVouchers)[number]);
      });
    }

    setSelectedVouchers([...workingVouchers, ...newlyAddedVouchers]);
  };

  const handleAddToCart = useCallback(async () => {
    if (bundleApplyingRef.current) return;
    if (!item || closingRef.current) return;

    if (quantities === 0 && editId && !isVoucherFlow) {
      const updatedCart = cart.filter((c) => c.id !== editId);
      const updatedItemPackaging = itemPackaging.filter(
        (pkg) => pkg.id !== editId,
      );

      setCart(updatedCart);
      setItemPackaging(updatedItemPackaging);
      syncVouchersAfterCartChange(updatedCart);
    }

    const validation = validateSelection();
    if (!validation.valid) {
      const groupName = validation.firstInvalidGroupName;
      if (groupName) {
        const group = groupedToppings.find((g) => g.groupName === groupName);
        const min = validation.minRequired;
        if (group) {
          const displayName = group.displayName || groupName;
          showValidationError(
            min > 0
              ? `Please select at least <strong>${min}</strong> option(s) from <strong>${displayName}</strong>`
              : `Please select the <strong>required</strong> toppings from <strong>${displayName}</strong> to continue`,
          );
          const targetRef =
            groupRefs.current[groupName] ?? vegetablesSectionRef.current;
          if (targetRef)
            setTimeout(() => {
              targetRef.scrollIntoView({ behavior: "smooth", block: "start" });
            }, 150);
        }
      }
      return;
    }

    // Validate meal toppings if a meal is selected
    const mealValidation = validateMealSelection();
    if (!mealValidation.valid) {
      const groupName = mealValidation.firstInvalidGroupName;
      const min = mealValidation.minRequired;
      if (groupName) {
        const group = groupedMealToppings.find(
          (g) => g.groupName === groupName,
        );
        const displayName = group?.displayName || groupName;
        showValidationError(
          min > 0
            ? `Please select at least <strong>${min}</strong> option(s) from <strong>${displayName}</strong>`
            : `Please select the <strong>required</strong> toppings from <strong>${displayName}</strong> to continue`,
        );

        setTimeout(() => {
          const mealSection = mealSectionRef.current;
          if (mealSection) {
            const groupElements = mealSection.querySelectorAll(".meal-group");
            let targetElement: Element | null = null;

            for (const el of groupElements) {
              const header = el.querySelector("h5");
              if (header?.textContent?.includes(displayName)) {
                targetElement = el;
                break;
              }
            }

            if (!targetElement) {
              const allText = mealSection.querySelectorAll("*");
              for (const el of allText) {
                if (
                  el.textContent?.includes(displayName) &&
                  el.closest(".meal-group")
                ) {
                  targetElement = el.closest(".meal-group");
                  break;
                }
              }
            }

            if (targetElement) {
              targetElement.scrollIntoView({
                behavior: "smooth",
                block: "start",
              });
            } else {
              mealSection.scrollIntoView({
                behavior: "smooth",
                block: "start",
              });
            }
          }
        }, 150);
      }
      return;
    }

    const allSelectedIds: string[] = [];
    const allSubtitles: Record<string, string> = {};
    const optionKeyToName: Record<string, string> = {};

    groupedToppings.forEach((group) => {
      group.toppings.forEach((t) => {
        optionKeyToName[t.optionKey] = t.ingredientName;
      });
    });

    Object.values(groupSelections).forEach((gs) => {
      gs.selectedIds.forEach((optionKey) => {
        const name = optionKeyToName[optionKey] ?? optionKey;
        const uniqueKey = `${name}_${allSelectedIds.filter((id) => id === name).length}`;
        allSelectedIds.push(name);
        allSubtitles[name] = gs.subtitles[optionKey] ?? "STANDARD";
      });
    });

    const toppingList = Object.values(groupSelections ?? {})
      .flatMap((group) =>
        group.selectedIds.map((id) => {
          const subtitle = group.subtitles[id];
          const qty = subtitle === "EXTRA" ? 2 : 1;
          return `${id}:${qty}`;
        }),
      )
      .join(",");

    // Generate toppingName from the actual ingredient names
    const toppingName = Object.values(groupSelections ?? {})
      .flatMap((group) =>
        group.selectedIds.map((optionKey) => {
          const code = optionKey.split("_")[0] || optionKey;
          const name = optionKeyToName[optionKey] ?? code;
          const subtitle = group.subtitles[optionKey];
          const qty = subtitle === "EXTRA" ? "x2" : "";
          return `${code}:${name}${qty ? ` ${qty}` : ""}`;
        }),
      )
      .join(", ");

    const getDrinkName = (drinkCode: string): string => {
      if (!drinkCode) return "";
      for (const group of groupedMealToppings) {
        for (const topping of group.toppings) {
          if (topping.ingredientCode === drinkCode) {
            return topping.ingredientName;
          }
        }
      }
      return drinkCode;
    };

    const getSnackNames = (
      snackQuantities: Record<string, number>,
    ): string[] => {
      const names: string[] = [];
      const snackKeys = Object.keys(snackQuantities);

      if (snackKeys.length === 0) return [];

      for (const key of snackKeys) {
        let found = false;
        for (const group of groupedMealToppings) {
          const isDrinkGroup =
            group.groupName.toLowerCase().includes("drink") ||
            group.groupName.toLowerCase().includes("beverage");

          if (!isDrinkGroup) {
            const topping = group.toppings.find((t) => t.optionKey === key);
            if (topping) {
              names.push(topping.ingredientName);
              found = true;
              break;
            }
          }
        }
        if (!found) {
          names.push(key);
        }
      }

      return names;
    };

    const drinkName = getDrinkName(selectedDrink);
    const snackNames = getSnackNames(snackQuantities);
    const snackDetails = snackQuantities;

    let mealToppingList = "";
    let mealToppingPrice = 0;
    let mealItemName = "";
    let mealItemPrice = 0;

    if (!isAlaCarte && selectedComboMeal) {
      const mealToppings = [];

      mealItemPrice = selectedComboMeal.meal.mealPrice || 0;

      if (selectedDrink) {
        const drinkCode = selectedDrink.split("_")[0] || selectedDrink;
        mealToppings.push(`${drinkCode}:1`);
        const drinkTopping = groupedMealToppings
          .flatMap((group) => group.toppings)
          .find(
            (t) =>
              t.ingredientCode === selectedDrink ||
              t.optionKey === selectedDrink,
          );
        if (drinkTopping) {
          const price = drinkTopping.unitPrice || 0;
          mealToppingPrice += price;
        }
      }

      // Add snack prices
      Object.entries(snackQuantities).forEach(([snackKey, qty]) => {
        const snackTopping = groupedMealToppings
          .flatMap((group) => group.toppings)
          .find(
            (t) =>
              t.optionKey === snackKey ||
              t.ingredientCode === snackKey.split("_")[0],
          );
        if (snackTopping) {
          const price = (snackTopping.unitPrice || 0) * qty;
          mealToppingPrice += price;
          mealItemPrice += price;
          for (let i = 0; i < qty; i++) {
            // Use only the ingredientCode
            mealToppings.push(`${snackTopping.ingredientCode}:1`);
          }
        }
      });

      Object.values(mealGroupSelections).forEach((group) => {
        group.selectedIds.forEach((id) => {
          const subtitle = group.subtitles[id];
          const qty = subtitle === "EXTRA" ? 2 : 1;
          // Use only the ingredientCode (not the full optionKey with modifier group)
          // so the API receives the correct format (e.g., "6501003:1" not "6501003_MODIFIERGROUP-900004:1")
          const topping = groupedMealToppings
            .flatMap((g) => g.toppings)
            .find((t) => t.optionKey === id);
          if (topping) {
            mealToppings.push(`${topping.ingredientCode}:${qty}`);
            const price = (topping.unitPrice || 0) * qty;
            mealToppingPrice += price;
            mealItemPrice += price;
          }
        });
      });

      mealToppingList = mealToppings.join(",");
      mealItemName = selectedComboMeal.meal.mealName;
    }

    const finalSnacks: string[] = [];
    Object.entries(snackQuantities).forEach(([snackId, qty]) => {
      for (let i = 0; i < qty; i++) finalSnacks.push(snackId);
    });

    closingRef.current = true;

    const allToppingItems = [
      ...groupedToppings.flatMap((g) => g.toppings),
      ...(!isAlaCarte ? groupedMealToppings.flatMap((g) => g.toppings) : []),
    ];

    const baseToppingList: ToppingItem[] = [];
    const additionalToppingList: ToppingItem[] = [];

    // Use groupSelections to determine which toppings are selected
    Object.entries(groupSelections).forEach(([groupName, selection]) => {
      if (!selection?.selectedIds?.length) return;

      selection.selectedIds.forEach((id) => {
        const topping = allToppingItems.find((t) => t.optionKey === id);
        if (topping) {
          if (topping.baseTopping) {
            baseToppingList.push(topping);
          } else {
            additionalToppingList.push(topping);
          }
        }
      });
    });

    if (!isAlaCarte && selectedComboMeal) {
      Object.entries(mealGroupSelections).forEach(([groupName, selection]) => {
        if (!selection?.selectedIds?.length) return;

        selection.selectedIds.forEach((id) => {
          const topping = allToppingItems.find((t) => t.optionKey === id);
          if (
            topping &&
            !baseToppingList.some((bt) => bt.optionKey === id) &&
            !additionalToppingList.some((at) => at.optionKey === id)
          ) {
            if (topping.baseTopping) {
              baseToppingList.push(topping);
            } else {
              additionalToppingList.push(topping);
            }
          }
        });
      });
    }

    const currentQty = editId ? quantities : quantity;
    if (itemId && onEditItem && currentQty === 0) {
      onEditItem(
        item,
        0,
        0,
        0,
        selectedStyle,
        selectedSecondBread,
        selectedCheeseOption,
        [],
        {},
        [],
        "",
        [],
        {},
        remarks,
        0,
        item.sizeID,
        editId ?? "",
        {},
        "",
        undefined,
        [],
        [],
      );
      return;
    }

    if (itemId && onEditItem) {
      onEditItem(
        item,
        normalPriceRef.current,
        toppingPriceRef.current,
        quantities,
        selectedStyle,
        selectedSecondBread,
        selectedCheeseOption,
        allSelectedIds,
        allSubtitles,
        selectedSauces,
        drinkName,
        snackNames,
        isAlaCarte ? snackQuantities : {},
        remarks,
        itemPrice,
        item.sizeID,
        editId ?? "",
        groupSelections,
        toppingName,
        // Pass meal data if in meal mode
        !isAlaCarte && selectedComboMeal
          ? {
              mealName: mealItemName,
              mealPrice: mealItemPrice,
              mealToppingList: mealToppingList,
              mealToppingPrice: mealToppingPrice,
              mealDrink: drinkName,
              mealDrinkCode: selectedDrink,
              mealSnackNames: snackNames,
              mealSelections: mealGroupSelections,
              mealId: selectedComboMeal.meal.mealId,
            }
          : undefined,
        baseToppingList,
        additionalToppingList,
        comboMealsData ?? undefined,
      );
    } else {
      if (isBundleFlow) {
        bundleApplyingRef.current = true;
        setIsApplyingBundle(true);
      }
      try {
      await onAddToCart(
        item,
        normalPriceRef.current,
        toppingPriceRef.current,
        quantity,
        selectedStyle,
        selectedSecondBread,
        selectedCheeseOption,
        allSelectedIds,
        allSubtitles,
        selectedSauces,
        drinkName,
        snackNames,
        snackDetails,
        specialRequest,
        item.sizeID,
        groupSelections,
        toppingName,
        // Pass meal data if in meal mode
        !isAlaCarte && selectedComboMeal
          ? {
              mealName: mealItemName,
              mealPrice: mealItemPrice,
              mealToppingList: mealToppingList,
              mealToppingPrice: mealToppingPrice,
              mealDrink: drinkName,
              mealDrinkCode: selectedDrink,
              mealSnackNames: snackNames,
              mealSelections: mealGroupSelections,
              mealId: selectedComboMeal.meal.mealId,
            }
          : undefined,
        baseToppingList,
        additionalToppingList,
        comboMealsData ?? undefined,
      );
      } catch (error) {
        const message = error instanceof Error ? error.message : "Unable to apply voucher. Please try again.";
        showValidationError(message.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;"));
        return;
      } finally {
        bundleApplyingRef.current = false;
        setIsApplyingBundle(false);
      }
      if (isBundleFlow) return;
      // Navigate to the menu page directly rather than router.back(), which can
      // land on the login/signup page after the post-login redirect flow.
      if (isVoucherFlow) router.back();
      else router.replace(`/menu/${orderType ?? "to-go"}`);
    }
  }, [
    item,
    isVoucherFlow,
    isBundleFlow,
    validateSelection,
    validateMealSelection,
    groupedToppings,
    groupSelections,
    snackQuantities,
    itemId,
    onEditItem,
    quantities,
    selectedStyle,
    selectedSecondBread,
    selectedCheeseOption,
    selectedSauces,
    isAlaCarte,
    selectedDrink,
    remarks,
    itemPrice,
    editId,
    router,
    orderType,
    onAddToCart,
    quantity,
    specialRequest,
    groupedMealToppings,
    mealGroupSelections,
    selectedComboMeal,
  ]);

  if (!item || !isOpen) return null;

  const defaultImage = `${process.env.NEXT_PUBLIC_PRODUCT_IMAGE_BUCKET}ItemDefaultImage.svg`;

  return (
    <div className="fixed inset-0 z-50 bg-primary select-none">
      <div className="mx-auto w-full max-w-md h-full">
        <div className="flex flex-col h-full">
          <div
            ref={scrollContainerRef}
            className="flex-1 overflow-y-auto scrollbar-hide pb-12"
          >
            {item.image && !imgError ? (
              <div className="relative w-full mb-4 bg-gray-100">
                <img
                  src={item.image}
                  alt={item.name}
                  className="w-full h-auto"
                  onError={() => setImgError(true)}
                />
                <button
                  onClick={handleClose}
                  className="absolute top-3 left-3 w-9 h-9 rounded-full bg-tertiary hover:bg-tertiary/90 flex items-center justify-center transition-all active:scale-95 shadow-lg z-10"
                >
                  <ChevronLeft className="h-5 w-5 text-primary" />
                </button>
              </div>
            ) : (
              <div className="relative w-full mb-4 bg-gray-100">
                <img
                  src={defaultImage}
                  alt={item.name}
                  className="w-full h-auto"
                />
                <button
                  onClick={handleClose}
                  className="absolute top-3 left-3 w-9 h-9 rounded-full bg-tertiary hover:bg-tertiary/90 flex items-center justify-center transition-all active:scale-95 shadow-lg z-10"
                >
                  <ChevronLeft className="h-5 w-5 text-primary" />
                </button>
              </div>
            )}
            <div className="px-5">
              <h2 className="text-2xl font-bold text-primary-foreground">
                {item.name}
              </h2>
              <p className="text-primary-foreground/60 text-sm mt-1">
                {item.desc}
              </p>
            </div>

            <div className="px-4 mt-6">
              {shouldShowSkeleton ? (
                <>
                  {/* Main toppings skeleton */}
                  <div ref={vegetablesSectionRef} className="mt-2">
                    <ToppingSkeleton />
                  </div>

                  {/* Meal section skeleton - only show if combo options exist */}
                  {comboMealOptions.length > 0 && (
                    <div className="mt-6 border-t border-gray-100 pt-5">
                      <div className="mb-4">
                        <div className="h-6 w-40 bg-gray-200 rounded animate-pulse" />
                      </div>

                      {!isAlaCarte && selectedComboMeal && (
                        <div className="mt-3 flex items-center gap-3 rounded-2xl border-2 border-gray-200 p-3 bg-primary animate-pulse">
                          <div className="w-12 h-14 rounded-xl bg-gray-200 flex-shrink-0" />
                          <div className="flex-1 min-w-0">
                            <div className="h-4 w-32 bg-gray-200 rounded mb-2" />
                            <div className="h-3 w-24 bg-gray-200 rounded" />
                          </div>
                          <div className="w-5 h-5 rounded-full bg-gray-200" />
                        </div>
                      )}

                      {isAlaCarte && !selectedComboMeal && (
                        <div className="mt-3 mb-4">
                          <div className="grid grid-cols-2 gap-2">
                            {[1, 2].map((i) => (
                              <div
                                key={i}
                                className="flex items-center gap-2 rounded-2xl border-2 border-gray-200 p-2 bg-primary animate-pulse h-20"
                              >
                                <div className="w-10 h-12 rounded-xl bg-gray-200 flex-shrink-0" />
                                <div className="flex-1 min-w-0">
                                  <div className="h-4 w-20 bg-gray-200 rounded mb-1" />
                                  <div className="h-3 w-16 bg-gray-200 rounded" />
                                </div>
                              </div>
                            ))}
                          </div>
                        </div>
                      )}

                      {!isAlaCarte && selectedComboMeal && (
                        <MealToppingsSkeleton />
                      )}
                    </div>
                  )}
                </>
              ) : (
                <>
                  {/* Main toppings - loaded */}
                  {groupedToppings.length > 0 && (
                    <div ref={vegetablesSectionRef} className="mt-2">
                      {groupedToppings.map((group, groupIndex) => {
                        const groupSelection = groupSelections[
                          group.groupName
                        ] ?? {
                          selectedIds: [],
                          subtitles: {},
                        };
                        const isAutoGroup = isAutoSelectGroup(group);
                        const selectionCount =
                          groupSelection.selectedIds.length;

                        return (
                          <div
                            key={`${group.groupName}-${groupIndex}`}
                            ref={(el) => {
                              groupRefs.current[group.groupName] = el;
                            }}
                            className="mb-6"
                          >
                            <div className="mb-3">
                              <div className="flex items-center justify-between">
                                <h3 className="text-primary-foreground font-semibold text-base">
                                  {group.displayName || group.groupName}
                                  {group.hasMandatory && (
                                    <span className="text-red-500 ml-1">*</span>
                                  )}
                                </h3>
                                {isAutoGroup &&
                                  selectionCount < group.selectionRangeMin && (
                                    <span className="text-xs font-semibold text-red-500 bg-red-50 px-2 py-0.5 rounded-full flex items-center gap-1">
                                      <TriangleAlert className="w-3 h-3" />
                                      Pick {group.selectionRangeMin}
                                    </span>
                                  )}
                              </div>
                              <p className="text-xs text-primary-foreground/60 mt-0.5">
                                {group.description}
                              </p>
                            </div>
                            <div className="grid grid-cols-3 gap-1">
                              {group.toppings.map((topping) => {
                                const currentSlots = calculateSlotsUsed(
                                  group.groupName,
                                );
                                const ingredientName =
                                  topping.ingredientName.toLowerCase();
                                const isAllOrNo =
                                  /\ball\b/.test(ingredientName) ||
                                  /\bno\b/.test(ingredientName);
                                const isAlreadySelected =
                                  groupSelection.selectedIds.includes(
                                    topping.optionKey,
                                  );

                                // TEMP: Cheese-keyword dimming/disable for "Extras" is commented out.
                                // const cheeseGroupSelection = cheeseGroupName
                                //   ? groupSelections[cheeseGroupName]
                                //   : undefined;
                                // const isWithoutCheese =
                                //   cheeseGroupSelection?.selectedIds.some(
                                //     (id) => {
                                //       const cheeseTopping = groupedToppings
                                //         .find(
                                //           (g) =>
                                //             g.groupName === cheeseGroupName,
                                //         )
                                //         ?.toppings.find(
                                //           (t) => t.optionKey === id,
                                //         );
                                //       return cheeseTopping?.ingredientName
                                //         .toLowerCase()
                                //         .includes("without");
                                //     },
                                //   );
                                //
                                // const isCheeseTopping =
                                //   ingredientName.includes("cheese") ||
                                //   ingredientName.includes("mozzarella");
                                // const isBlockedByCheeseChoice =
                                //   isWithoutCheese &&
                                //   isCheeseTopping &&
                                //   extrasGroupName !== "" &&
                                //   group.groupName === extrasGroupName;

                                const breadGroups = groupedToppings.filter(
                                  (g) => {
                                    const name = (
                                      g.displayName || ""
                                    ).toLowerCase();
                                    return (
                                      name.includes("bread") ||
                                      name.includes("style")
                                    );
                                  },
                                );
                                const firstBreadGroupName =
                                  breadGroups[0]?.groupName ?? "";
                                const secondBreadGroupName =
                                  breadGroups[1]?.groupName ?? "";

                                const isBreadGroup =
                                  group.groupName === firstBreadGroupName ||
                                  group.groupName === secondBreadGroupName;

                                let isBlockedByBreadChoice = false;

                                if (isBreadGroup) {
                                  const otherGroupName =
                                    group.groupName === firstBreadGroupName
                                      ? secondBreadGroupName
                                      : firstBreadGroupName;

                                  if (otherGroupName) {
                                    const otherSelection =
                                      groupSelections[otherGroupName];
                                    const otherSelectedId =
                                      otherSelection?.selectedIds[0];

                                    if (otherSelectedId) {
                                      const otherTopping = groupedToppings
                                        .find(
                                          (g) => g.groupName === otherGroupName,
                                        )
                                        ?.toppings.find(
                                          (t) =>
                                            t.optionKey === otherSelectedId,
                                        );

                                      isBlockedByBreadChoice =
                                        otherTopping?.ingredientCode ===
                                        topping.ingredientCode;
                                    }
                                  }
                                }

                                const canSelectThis =
                                  !isAlreadySelected &&
                                  /* TEMP: Cheese-keyword dimming/disable for "Extras" is commented out.
                                  !isBlockedByCheeseChoice && */
                                  !isBlockedByBreadChoice &&
                                  (isAllOrNo ||
                                    currentSlots + 1 <=
                                      group.selectionRangeMax);

                                return (
                                  <VegetableCard
                                    key={topping.optionKey}
                                    topping={topping}
                                    isSelected={isAlreadySelected}
                                    onToggle={() =>
                                      toggleToppingSelection(
                                        group.groupName,
                                        topping,
                                      )
                                    }
                                    currentSubtitle={
                                      groupSelection.subtitles[
                                        topping.optionKey
                                      ] ?? "STANDARD"
                                    }
                                    onUpdateSubtitle={() => {
                                      const key = topping.optionKey;
                                      const current =
                                        groupSelection.subtitles[key] ??
                                        "STANDARD";
                                      const newValue =
                                        current === "STANDARD"
                                          ? "EXTRA"
                                          : "STANDARD";

                                      if (newValue === "EXTRA") {
                                        const getSlots = (
                                          subtitles: Record<string, string>,
                                        ): number => {
                                          return Object.entries(
                                            subtitles,
                                          ).reduce((total, [id, sub]) => {
                                            return (
                                              total + (sub === "EXTRA" ? 2 : 1)
                                            );
                                          }, 0);
                                        };

                                        const tempSubtitles = {
                                          ...groupSelection.subtitles,
                                          [key]: newValue,
                                        };
                                        if (
                                          getSlots(tempSubtitles) >
                                          group.selectionRangeMax
                                        ) {
                                          return;
                                        }
                                      }

                                      setGroupSelections((prev) => ({
                                        ...prev,
                                        [group.groupName]: {
                                          ...groupSelection,
                                          subtitles: {
                                            ...groupSelection.subtitles,
                                            [key]: newValue,
                                          },
                                        },
                                      }));
                                    }}
                                    canSelect={canSelectThis}
                                    isAutoSelectGroup={isAutoGroup}
                                  />
                                );
                              })}
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  )}

                  {/* === MEAL SECTION === */}
                  {comboMealOptions.length > 0 &&
                    (isAlaCarte || selectedComboMeal) && (
                      <div
                        ref={mealSectionRef}
                        className="mt-6 border-t border-gray-100 pt-5 meal-toppings-section"
                      >
                        {/* Header */}
                        <div className="flex items-center justify-between">
                          <div className="flex-1">
                            <h3 className="font-bold text-primary-foreground text-lg">
                              Make It a Meal?
                            </h3>
                          </div>
                          {selectedComboMeal && (
                            <button
                              onClick={() =>
                                setIsMealOptionsExpanded(!isMealOptionsExpanded)
                              }
                              className="flex items-center gap-1.5 text-sm text-tertiary hover:text-tertiary/80 font-medium transition-colors"
                            >
                              <RefreshCw
                                className={cn(
                                  "w-4 h-4 transition-transform duration-300",
                                  isMealOptionsExpanded ? "rotate-180" : "",
                                )}
                              />
                              Change
                            </button>
                          )}
                        </div>

                        {shouldShowMealOnlySkeleton ? (
                          <>
                            {selectedComboMeal !== null && (
                              <div className="mt-3 flex items-center gap-3 rounded-2xl border-2 border-gray-200 p-3 bg-primary animate-pulse">
                                <div className="w-12 h-14 rounded-xl bg-gray-200 flex-shrink-0" />
                                <div className="flex-1 min-w-0">
                                  <div className="h-4 w-32 bg-gray-200 rounded mb-2" />
                                  <div className="h-3 w-24 bg-gray-200 rounded" />
                                </div>
                                <div className="w-5 h-5 rounded-full bg-gray-200" />
                              </div>
                            )}
                            <MealToppingsSkeleton />
                          </>
                        ) : (
                          <>
                            {/* Current selected meal card */}
                            {selectedComboMeal !== null && (
                              <div className="mt-3 flex items-center gap-3 rounded-2xl border-2 border-tertiary bg-tertiary/5 p-3">
                                <div className="w-12 h-14 rounded-xl overflow-hidden bg-gray-50 flex-shrink-0">
                                  {theme.data?.pointIcon ? (
                                    <img
                                      src={theme.data.pointIcon}
                                      alt={selectedComboMeal.meal.mealName}
                                      className="w-full h-full object-contain"
                                    />
                                  ) : (
                                    <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary/20 to-tertiary/10"></div>
                                  )}
                                </div>
                                <div className="flex-1 min-w-0">
                                  <h4 className="font-medium text-primary-foreground text-sm">
                                    {selectedComboMeal.meal.mealName}
                                  </h4>
                                  {selectedComboMeal.meal.mealPrice > 0 && (
                                    <span className="text-[10px] font-medium text-primary bg-tertiary rounded-full px-1.5 py-0.5 inline-block mt-0.5">
                                      ADD ONLY + RM{" "}
                                      {selectedComboMeal.meal.mealPrice.toFixed(
                                        2,
                                      )}
                                    </span>
                                  )}
                                </div>
                                <div className="flex-shrink-0">
                                  <div className="w-5 h-5 bg-tertiary rounded-full flex items-center justify-center">
                                    <svg
                                      className="w-3 h-3 text-primary"
                                      fill="none"
                                      viewBox="0 0 24 24"
                                      stroke="currentColor"
                                      strokeWidth={3}
                                    >
                                      <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M5 13l4 4L19 7"
                                      />
                                    </svg>
                                  </div>
                                </div>
                              </div>
                            )}

                            {/* Meal Options */}
                            <div className="mt-3 mb-4">
                              {isAlaCarte && !selectedComboMeal ? (
                                <div>
                                  <p className="text-xs text-primary-foreground/60 mb-2">
                                    Select a meal option to upgrade:
                                  </p>
                                  <div className="grid grid-cols-2 gap-2">
                                    {comboMealOptions.map((meal) => {
                                      const isSelected =
                                        (selectedComboMeal as any)?.meal
                                          ?.mealId === meal.id;

                                      return (
                                        <button
                                          key={meal.id}
                                          onClick={() => {
                                            const comboData =
                                              comboMealsData?.find((combo) =>
                                                combo.meals.some(
                                                  (m) => m.mealId === meal.id,
                                                ),
                                              );
                                            if (comboData) {
                                              const mealData =
                                                comboData.meals.find(
                                                  (m) => m.mealId === meal.id,
                                                );
                                              if (mealData) {
                                                // clear all previous meal selections
                                                setMealGroupSelections({});
                                                setSelectedDrink("");
                                                setSnackQuantities({});
                                                setSelectedSnacks([]);

                                                const updatedComboMeal = {
                                                  combo: comboData,
                                                  meal: mealData,
                                                };
                                                setSelectedComboMeal(
                                                  updatedComboMeal,
                                                );

                                                setIsAlaCarte(false);
                                                setIsMealOptionsExpanded(false);
                                              }
                                            }
                                          }}
                                          className={cn(
                                            "group relative flex items-center gap-2 rounded-2xl border-2 p-2 transition-all duration-200 text-left w-full",
                                            "hover:shadow-md active:scale-95",
                                            "h-20",
                                            isSelected
                                              ? "border-tertiary bg-tertiary/5"
                                              : "border-gray-200 bg-primary hover:border-gray-300",
                                          )}
                                        >
                                          {isSelected && (
                                            <div className="absolute top-1 right-1 w-5 h-5 bg-tertiary rounded-full flex items-center justify-center z-10">
                                              <svg
                                                className="w-3 h-3 text-primary"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth={3}
                                              >
                                                <path
                                                  strokeLinecap="round"
                                                  strokeLinejoin="round"
                                                  d="M5 13l4 4L19 7"
                                                />
                                              </svg>
                                            </div>
                                          )}
                                          <div className="w-10 h-12 rounded-xl overflow-hidden bg-gray-50 flex-shrink-0">
                                            {theme.data?.pointIcon ? (
                                              <img
                                                src={theme.data.pointIcon}
                                                alt={meal.name}
                                                className="w-full h-full object-contain"
                                              />
                                            ) : (
                                              <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary/20 to-tertiary/10">
                                                <Coffee className="w-4 h-4 text-tertiary" />
                                              </div>
                                            )}
                                          </div>
                                          <div className="flex-1 min-w-0">
                                            <h4 className="font-medium text-primary-foreground text-xs wrap">
                                              {meal.name}
                                            </h4>
                                            {meal.price > 0 && (
                                              <span className="text-[9px] font-medium text-primary bg-tertiary rounded-full px-1.5 py-0.5 inline-block mt-0.5">
                                                +RM {meal.price.toFixed(2)}
                                              </span>
                                            )}
                                          </div>
                                        </button>
                                      );
                                    })}
                                  </div>
                                </div>
                              ) : (
                                <AnimatePresence initial={false}>
                                  {isMealOptionsExpanded && (
                                    <motion.div
                                      initial={{ height: 0, opacity: 0 }}
                                      animate={{ height: "auto", opacity: 1 }}
                                      exit={{ height: 0, opacity: 0 }}
                                      transition={{
                                        duration: 0.3,
                                        ease: "easeInOut",
                                      }}
                                      style={{ overflow: "hidden" }}
                                    >
                                      <div className="pt-3 border-t border-gray-100">
                                        <p className="text-xs text-primary-foreground/60 mb-2">
                                          Select a different meal option:
                                        </p>
                                        <div className="grid grid-cols-2 gap-2">
                                          {comboMealOptions.map((meal) => {
                                            const isSelected =
                                              selectedComboMeal?.meal
                                                ?.mealId === meal.id;

                                            return (
                                              <button
                                                key={meal.id}
                                                onClick={() => {
                                                  const comboData =
                                                    comboMealsData?.find(
                                                      (combo) =>
                                                        combo.meals.some(
                                                          (m) =>
                                                            m.mealId ===
                                                            meal.id,
                                                        ),
                                                    );
                                                  if (comboData) {
                                                    const mealData =
                                                      comboData.meals.find(
                                                        (m) =>
                                                          m.mealId === meal.id,
                                                      );
                                                    if (mealData) {
                                                      // CLEAR all previous meal selections
                                                      setMealGroupSelections(
                                                        {},
                                                      );
                                                      setSelectedDrink("");
                                                      setSnackQuantities({});
                                                      setSelectedSnacks([]);

                                                      const updatedComboMeal = {
                                                        combo: comboData,
                                                        meal: mealData,
                                                      };
                                                      setSelectedComboMeal(
                                                        updatedComboMeal,
                                                      );

                                                      setIsMealOptionsExpanded(
                                                        false,
                                                      );
                                                    }
                                                  }
                                                }}
                                                className={cn(
                                                  "group relative flex items-center gap-2 rounded-2xl border-2 p-2 transition-all duration-200 text-left w-full",
                                                  "hover:shadow-md active:scale-95",
                                                  "h-20",
                                                  isSelected
                                                    ? "border-tertiary bg-tertiary/5"
                                                    : "border-gray-200 bg-primary hover:border-gray-300",
                                                )}
                                              >
                                                {isSelected && (
                                                  <div className="absolute top-1 right-1 w-5 h-5 bg-tertiary rounded-full flex items-center justify-center z-10">
                                                    <svg
                                                      className="w-3 h-3 text-primary"
                                                      fill="none"
                                                      viewBox="0 0 24 24"
                                                      stroke="currentColor"
                                                      strokeWidth={3}
                                                    >
                                                      <path
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                        d="M5 13l4 4L19 7"
                                                      />
                                                    </svg>
                                                  </div>
                                                )}
                                                <div className="w-10 h-12 rounded-xl overflow-hidden bg-gray-50 flex-shrink-0">
                                                  {theme.data?.pointIcon ? (
                                                    <img
                                                      src={theme.data.pointIcon}
                                                      alt={meal.name}
                                                      className="w-full h-full object-contain"
                                                    />
                                                  ) : (
                                                    <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary/20 to-tertiary/10">
                                                      <Coffee className="w-4 h-4 text-tertiary" />
                                                    </div>
                                                  )}
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                  <h4 className="font-medium text-primary-foreground text-xs wrap">
                                                    {meal.name}
                                                  </h4>
                                                  {meal.price > 0 && (
                                                    <span className="text-[9px] font-medium text-primary bg-tertiary rounded-full px-1.5 py-0.5 inline-block mt-0.5">
                                                      +RM{" "}
                                                      {meal.price.toFixed(2)}
                                                    </span>
                                                  )}
                                                </div>
                                              </button>
                                            );
                                          })}
                                          <button
                                            onClick={() => {
                                              setSelectedComboMeal(null);
                                              setIsAlaCarte(true);
                                              setIsMealOptionsExpanded(false);
                                              setMealGroupSelections({});
                                              setSelectedDrink("");
                                              setSnackQuantities({});
                                              setSelectedSnacks([]);
                                              setMealUpgrade("");
                                            }}
                                            className="col-span-2 w-full flex items-center justify-center gap-2 rounded-2xl bg-gray-100 hover:bg-gray-200 p-3 transition-all duration-200 active:scale-95 h-12 border border-gray-200"
                                          >
                                            <span className="text-sm font-medium text-gray-700">
                                              A La Carte
                                            </span>
                                          </button>
                                        </div>
                                      </div>
                                    </motion.div>
                                  )}
                                </AnimatePresence>
                              )}
                            </div>

                            {/* Meal Toppings Section */}
                            {selectedComboMeal &&
                              groupedMealToppings.length > 0 && (
                                <div className="mt-4">
                                  <div className="space-y-4">
                                    {groupedMealToppings.map(
                                      (group, groupIndex) => {
                                        const isDrinkGroup =
                                          group.toppings.some(
                                            (t) =>
                                              t.ingredientGroupName ===
                                                "Choose Your Drink" ||
                                              t.ingredientGroupName
                                                ?.toLowerCase()
                                                .includes("drink") ||
                                              t.ingredientGroupName
                                                ?.toLowerCase()
                                                .includes("beverage"),
                                          );

                                        const totalSelected = isDrinkGroup
                                          ? 0
                                          : Object.keys(snackQuantities)
                                              .filter((key) =>
                                                group.toppings.some(
                                                  (t) => t.optionKey === key,
                                                ),
                                              )
                                              .reduce(
                                                (sum, key) =>
                                                  sum +
                                                  (snackQuantities[key] || 0),
                                                0,
                                              );

                                        const isMaxReached =
                                          !isDrinkGroup &&
                                          totalSelected >=
                                            group.selectionRangeMax;

                                        return (
                                          <div
                                            key={`meal-${group.groupName}-${groupIndex}`}
                                            className="meal-group"
                                          >
                                            <div className="mb-2">
                                              <div className="flex items-center justify-between">
                                                <h5 className="text-sm font-semibold text-primary-foreground">
                                                  {isDrinkGroup
                                                    ? "Choose Your Drink"
                                                    : group.groupName}
                                                  {group.hasMandatory && (
                                                    <span className="text-red-500 ml-1">
                                                      *
                                                    </span>
                                                  )}
                                                </h5>
                                              </div>
                                              <p className="text-xs text-primary-foreground/60">
                                                {group.description}
                                              </p>
                                            </div>

                                            {isDrinkGroup ? (
                                              <div className="flex flex-col gap-1 mt-2">
                                                {group.toppings.map(
                                                  (topping) => {
                                                    const hasPrice =
                                                      topping.unitPrice > 0;
                                                    const isSelected =
                                                      selectedDrink ===
                                                      topping.ingredientCode;
                                                    const isAvailable =
                                                      !topping.isBlocked;

                                                    return (
                                                      <button
                                                        key={topping.optionKey}
                                                        onClick={() => {
                                                          if (isAvailable) {
                                                            setSelectedDrink(
                                                              isSelected
                                                                ? ""
                                                                : topping.ingredientCode,
                                                            );
                                                          }
                                                        }}
                                                        className={cn(
                                                          "flex items-center justify-between w-full h-[50px] px-3 text-left transition-all rounded-lg",
                                                          "hover:bg-gray-50/50",
                                                          isSelected &&
                                                            isAvailable
                                                            ? "bg-gray-50/70"
                                                            : "",
                                                          !isAvailable &&
                                                            "opacity-50 cursor-not-allowed grayscale",
                                                        )}
                                                        disabled={!isAvailable}
                                                      >
                                                        <div className="flex items-center gap-3 flex-1 min-w-0">
                                                          <div className="w-8 h-8 rounded-lg overflow-hidden bg-gray-50 flex-shrink-0">
                                                            {topping.image ? (
                                                              <img
                                                                src={
                                                                  topping.image
                                                                }
                                                                alt={
                                                                  topping.ingredientName
                                                                }
                                                                className="w-full h-full object-cover"
                                                              />
                                                            ) : theme.data
                                                                ?.pointIcon ? (
                                                              <img
                                                                src={
                                                                  theme.data
                                                                    .pointIcon
                                                                }
                                                                alt={
                                                                  topping.ingredientName
                                                                }
                                                                className="w-full h-full object-cover"
                                                              />
                                                            ) : (
                                                              <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary/20 to-tertiary/10">
                                                                <span className="text-xs font-bold text-tertiary/40">
                                                                  {topping.ingredientName
                                                                    .charAt(0)
                                                                    .toUpperCase()}
                                                                </span>
                                                              </div>
                                                            )}
                                                          </div>
                                                          <div className="flex flex-col flex-1 min-w-0">
                                                            <div className="flex items-center gap-2">
                                                              <span
                                                                className={cn(
                                                                  "text-sm font-medium truncate leading-tight",
                                                                  isSelected &&
                                                                    isAvailable
                                                                    ? "text-primary-foreground"
                                                                    : "text-primary-foreground/80",
                                                                  !isAvailable &&
                                                                    "line-through",
                                                                )}
                                                              >
                                                                {
                                                                  topping.ingredientName
                                                                }
                                                              </span>
                                                              {!isAvailable && (
                                                                <span className="text-xs font-bold px-1.5 py-0.5 rounded-full bg-gray-500 text-white flex-shrink-0">
                                                                  Unavailable
                                                                </span>
                                                              )}
                                                            </div>
                                                            <div className="flex items-center gap-2">
                                                              {hasPrice &&
                                                                isAvailable && (
                                                                  <span className="text-xs font-medium text-tertiary leading-tight">
                                                                    +RM{" "}
                                                                    {topping.unitPrice.toFixed(
                                                                      2,
                                                                    )}
                                                                  </span>
                                                                )}
                                                            </div>
                                                          </div>
                                                        </div>
                                                        <div className="flex-shrink-0 ml-2">
                                                          <div
                                                            className={cn(
                                                              "h-7 w-7 rounded-full border-2 flex items-center justify-center transition-all",
                                                              isSelected &&
                                                                isAvailable
                                                                ? "border-tertiary bg-tertiary"
                                                                : "border-gray-300 bg-white",
                                                              !isAvailable &&
                                                                "opacity-50",
                                                            )}
                                                          >
                                                            {isSelected &&
                                                              isAvailable && (
                                                                <svg
                                                                  className="w-4 h-4 text-primary"
                                                                  fill="none"
                                                                  viewBox="0 0 24 24"
                                                                  stroke="currentColor"
                                                                  strokeWidth={
                                                                    3
                                                                  }
                                                                >
                                                                  <path
                                                                    strokeLinecap="round"
                                                                    strokeLinejoin="round"
                                                                    d="M5 13l4 4L19 7"
                                                                  />
                                                                </svg>
                                                              )}
                                                          </div>
                                                        </div>
                                                      </button>
                                                    );
                                                  },
                                                )}
                                              </div>
                                            ) : (
                                              <div className="grid grid-cols-3 gap-1">
                                                {group.toppings.map(
                                                  (topping) => {
                                                    const snackKey =
                                                      topping.optionKey;
                                                    const currentQty =
                                                      snackQuantities[
                                                        snackKey
                                                      ] || 0;
                                                    const isSelected =
                                                      currentQty > 0;
                                                    const canSelect =
                                                      !isSelected &&
                                                      !isMaxReached;

                                                    return (
                                                      <VegetableCard
                                                        key={topping.optionKey}
                                                        topping={topping}
                                                        isSelected={isSelected}
                                                        onToggle={() => {
                                                          if (isSelected) {
                                                            setSnackQuantities(
                                                              (prev) => {
                                                                const newQty = {
                                                                  ...prev,
                                                                };
                                                                delete newQty[
                                                                  snackKey
                                                                ];
                                                                return newQty;
                                                              },
                                                            );
                                                            setSelectedSnacks(
                                                              (prev) =>
                                                                prev.filter(
                                                                  (id) =>
                                                                    id !==
                                                                    snackKey,
                                                                ),
                                                            );
                                                          } else {
                                                            if (!isMaxReached) {
                                                              setSnackQuantities(
                                                                (prev) => ({
                                                                  ...prev,
                                                                  [snackKey]: 1,
                                                                }),
                                                              );
                                                              setSelectedSnacks(
                                                                (prev) => [
                                                                  ...prev,
                                                                  snackKey,
                                                                ],
                                                              );
                                                            }
                                                          }
                                                        }}
                                                        currentSubtitle="STANDARD"
                                                        onUpdateSubtitle={() => {
                                                          if (!isMaxReached) {
                                                            const newQty =
                                                              currentQty + 1;
                                                            setSnackQuantities(
                                                              (prev) => ({
                                                                ...prev,
                                                                [snackKey]:
                                                                  newQty,
                                                              }),
                                                            );
                                                          }
                                                        }}
                                                        canSelect={canSelect}
                                                        isAutoSelectGroup={
                                                          false
                                                        }
                                                      />
                                                    );
                                                  },
                                                )}
                                              </div>
                                            )}
                                          </div>
                                        );
                                      },
                                    )}
                                  </div>
                                </div>
                              )}
                          </>
                        )}
                      </div>
                    )}
                </>
              )}
            </div>
          </div>

          <div
            className={cn(
              "transition-all duration-300 ease-in-out overflow-hidden flex-shrink-0",
              isErrorVisible && validationError
                ? "max-h-16 opacity-100"
                : "max-h-0 opacity-0",
            )}
          >
            {validationError && (
              <div
                className="bg-red-500 text-primary text-sm font-medium px-4 py-3 text-center"
                dangerouslySetInnerHTML={{ __html: validationError }}
              />
            )}
          </div>

          <div className="relative w-full max-w-md mx-auto">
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
          </div>

          <div className="sticky bottom-0 flex-shrink-0 px-4 sm:px-5 py-3 sm:py-4 border-t border-gray-100 bg-primary shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)]">
            <div className="flex items-center gap-3 h-full">
              {!(isVoucherFreeItem || isBundleFlow) && <div className="w-[40%] flex items-center justify-center border-2 border-gray-200 rounded-full h-12">
                <button
                  onClick={handleDecreaseQuantity}
                  className="flex-1 flex items-center justify-center text-primary-foreground/70 font-bold text-lg hover:bg-gray-50 transition-colors rounded-l-full"
                  disabled={shouldShowSkeleton || isLoadTopping || isFetching}
                >
                  <Minus className="w-3 h-3 sm:w-4 sm:h-4 text-primary-foreground/70" />
                </button>
                <span className="flex-1 text-center font-bold text-primary-foreground text-sm sm:text-base">
                  {editId ? quantities : quantity}
                </span>
                <button
                  onClick={handleIncreaseQuantity}
                  className="flex-1 flex items-center justify-center text-primary-foreground/70 font-bold text-lg hover:bg-gray-50 transition-colors rounded-r-full"
                  disabled={shouldShowSkeleton || isLoadTopping || isFetching}
                >
                  <Plus className="w-3 h-3 sm:w-4 sm:h-4 text-primary-foreground/70" />
                </button>
              </div>}
              <Button
                variant={quantities === 0 && editId ? "destructive" : "default"}
                className={cn(
                  "h-12 rounded-full font-bold text-sm sm:text-base flex items-center justify-center gap-2 transition-all shadow-md",
                  isVoucherFreeItem || isBundleFlow ? "w-full" : "w-[60%]",
                  shouldShowSkeleton || isLoadTopping || isFetching || isBusy || isApplyingBundle
                    ? "opacity-50 cursor-not-allowed"
                    : "active:scale-95",
                )}
                onClick={handleAddToCart}
                disabled={
                  shouldShowSkeleton || isLoadTopping || isFetching || isBusy || isApplyingBundle
                }
              >
                {quantities === 0 && editId
                  ? "Remove"
                  : `${isVoucherFlow ? (editId ? "Update" : "+ Cart") : "+ Cart"} ${theme.data?.currency ?? ""} ${(totalPrice ?? 0).toFixed(2)}`}
              </Button>
            </div>
          </div>
        </div>
      </div>
      {/* <WelcomeSheet isOpen={isWelcomeOpen} onClose={handleWelcomeClose} /> */}
    </div>
  );
}

const VegetableCard = ({
  topping,
  isSelected,
  onToggle,
  currentSubtitle,
  onUpdateSubtitle,
  canSelect,
  isAutoSelectGroup,
}: {
  topping: ToppingItem;
  isSelected: boolean;
  onToggle: () => void;
  currentSubtitle?: "STANDARD" | "EXTRA";
  onUpdateSubtitle?: () => void;
  canSelect: boolean;
  isAutoSelectGroup?: boolean;
}) => {
  const isToppingAvailable = useMemo(() => {
    // Blocked or inactive toppings are not available
    if (topping.isBlocked) return false;
    if (
      topping.availableStatus === "N" ||
      topping.availableStatus === "Inactive"
    ) {
      return false;
    }
    return true;
  }, [topping.isBlocked, topping.availableStatus]);

  const isDisabled = !isToppingAvailable || !canSelect;

  const words = topping.ingredientName.split(" ");

  return (
    <div
      onClick={
        isToppingAvailable && (canSelect || isSelected) ? onToggle : undefined
      }
      className={cn(
        "group relative flex flex-col items-center rounded-2xl border-2 p-2 transition-all duration-200 h-full select-none",
        isSelected && isToppingAvailable
          ? "border-tertiary cursor-pointer hover:shadow-md active:scale-95"
          : isToppingAvailable && canSelect
            ? "border-gray-200 bg-primary cursor-pointer hover:shadow-md hover:border-gray-300 active:scale-95"
            : "border-gray-200 bg-gray-100 opacity-40 cursor-not-allowed pointer-events-none",
        !isToppingAvailable && "filter grayscale opacity-50",
      )}
    >
      {/* Show "Required" badge for base toppings */}
      {topping.baseTopping && (
        <div className="absolute top-2 right-2 z-10">
          <span className="text-[9px] font-bold px-1.5 py-0.5 rounded-full bg-red-100 text-red-600">
            Required
          </span>
        </div>
      )}

      {!isToppingAvailable && (
        <div className="absolute top-2 right-2 z-10">
          <span className="text-xs font-semibold px-1.5 py-0.5 rounded-full bg-gray-500 text-white">
            Unavailable
          </span>
        </div>
      )}

      {isSelected && isToppingAvailable && (
        <div className="absolute top-2 left-2 w-5 h-5 rounded-full bg-tertiary flex items-center justify-center z-10">
          <svg
            className="w-3 h-3 text-primary"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
          >
            <path
              strokeLinecap="round"
              strokeLinejoin="round"
              strokeWidth={3}
              d="M5 13l4 4L19 7"
            />
          </svg>
        </div>
      )}
      <div className="relative w-full aspect-square max-w-[90px] mx-auto mb-2 rounded-xl overflow-hidden bg-gray-50">
        {topping.availableStatus !== "N" &&
        topping.availableStatus !== "Inactive" ? (
          topping.image ? (
            <img
              src={topping.image}
              alt={topping.ingredientName}
              className={cn(
                "w-full h-full object-cover",
                !isToppingAvailable && "opacity-50",
              )}
            />
          ) : (
            <div
              className={cn(
                "w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary/20 to-tertiary/10",
                !isToppingAvailable && "opacity-50",
              )}
            >
              <span className="text-2xl font-bold text-tertiary/40">
                {topping.ingredientName.charAt(0).toUpperCase()}
              </span>
            </div>
          )
        ) : (
          <div className="w-full h-full flex items-center justify-center bg-gray-200">
            <span className="text-xs text-gray-400">Unavailable</span>
          </div>
        )}
      </div>

      <div className="w-full px-1 text-center flex flex-wrap justify-center">
        {words.map((word, index) => (
          <span
            key={index}
            className="text-sm font-semibold text-primary-foreground select-none leading-tight whitespace-nowrap"
            style={{
              display: "inline-block",
            }}
          >
            {word}
            {index < words.length - 1 && (
              <span style={{ display: "inline-block", width: "0.25rem" }}>
                &nbsp;
              </span>
            )}
          </span>
        ))}
      </div>

      {topping.unitPrice > 0 && (
        <span className="text-xs font-bold text-tertiary mt-0.5 select-none">
          +RM {topping.unitPrice.toFixed(2)}
        </span>
      )}
      {isSelected &&
        isToppingAvailable &&
        !isAutoSelectGroup &&
        topping.isExtraChoice === true &&
        !/\ball\b/.test(topping.ingredientName.toLowerCase()) &&
        !/\bno\b/.test(topping.ingredientName.toLowerCase()) &&
        currentSubtitle &&
        onUpdateSubtitle && (
          <div className="w-full mt-1" style={{ minHeight: "46px" }}>
            <div className="flex flex-col items-center gap-1">
              <span
                className={cn(
                  "text-[10px] font-bold px-2 py-0.5 rounded-full border select-none",
                  currentSubtitle === "STANDARD"
                    ? "text-tertiary bg-tertiary/10 border-tertiary/10"
                    : "text-primary bg-tertiary border-none",
                )}
              >
                {currentSubtitle}
              </span>
              <div className="w-full grid grid-cols-2 gap-2">
                <button
                  onClick={(e) => {
                    e.stopPropagation();
                    onUpdateSubtitle();
                  }}
                  className={cn(
                    "h-5 rounded-md flex items-center justify-center transition-all cursor-pointer",
                    currentSubtitle === "STANDARD"
                      ? "bg-gray-200 cursor-not-allowed"
                      : "bg-gray-100 hover:bg-gray-200",
                  )}
                  disabled={currentSubtitle === "STANDARD"}
                >
                  <Minus className="w-3 h-3 text-primary-foreground/70" />
                </button>
                <button
                  onClick={(e) => {
                    e.stopPropagation();
                    onUpdateSubtitle();
                  }}
                  className={cn(
                    "h-5 rounded-md flex items-center justify-center transition-all cursor-pointer",
                    currentSubtitle === "EXTRA"
                      ? "bg-gray-200 cursor-not-allowed"
                      : "bg-gray-100 hover:bg-gray-200",
                  )}
                  disabled={currentSubtitle === "EXTRA"}
                >
                  <Plus className="w-3 h-3 text-primary-foreground/70" />
                </button>
              </div>
            </div>
          </div>
        )}
    </div>
  );
};

"use client";

import { voucherCartRows } from "@/lib/voucherCartRows";

import {
  useContext,
  useEffect,
  useState,
  useCallback,
  useRef,
  useMemo,
} from "react";
import { cn } from "@/lib/utils";
import { ChevronLeft, Plus, ChevronRight, Minus, X } from "lucide-react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { useRouter, usePathname } from "next/navigation";
import SelectOutletSheet from "../home/SelectOutletSheet";
import { MenuItemProps } from "@/models/menuItemModel";
import { ThemeContext } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";
import RewardsSheet from "@/app/menu/RewardsSheet";
import QuantityLimitSheet from "@/app/menu/QuantityLimitSheet";
import { DateTimePicker } from "@/app/menu/DateTimePicker";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { toast } from "sonner";
import { format } from "date-fns";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import LoadingAnimation from "@/components/loadingAnimation";
import ItemUnavailableSheet from "@/app/menu/ItemUnavailable";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import OutletSheet from "@/app/home/SelectOutletSheet";
import React from "react";
import { WelcomeSheet } from "../home/WelcomeSheet";
import {
  getBuyItems,
  getFreeItems,
  sumQty,
  hasFreeRuleFor,
  isBogoStillValid,
  bogoFreeUnitCount,
  computeBogoDiscount,
  bogoDiscountProductQuantity,
  findLowestPriceTarget,
} from "@/lib/voucherRules";

type TaxCalculationResponse = {
  subTotal: string;
  subTotalBeforeDiscount: string;
  toppingPrice: string;
  tax1: string;
  tax2: string;
  deliveryFee: string;
  deliveryTax: string;
  voucher: string;
  discount: string;
  grandTotalBeforeRounding: string;
  roundingAdjustment: string;
  grandTotal: string;
  pointEarned: number;
  discountItems: DiscountItems[];
};

type DiscountItems = {
  rewardId: string;
  productUuid: string;
  productCode: string;
  sizeID: string;
  quantityApplied: number;
  discountApplied: number;
};

type ItemUnavailable = {
  id: string;
  productCode: string;
  image: string;
  name: string;
  reason: string;
  toppingNames?: string[];
  toppingCodes?: string[];
  hasDrinkOrSnack?: boolean;
};

type SelectedVouchers = {
  id?: string;
  menuGroup: string;
  itemID: string;
  itemName: string;
  itemQty: string;
  itemPrice: string;
  sizeID: string;
  specialInstruction: string;
  promoCode: string;
  minSpendingAmount: number;
  voucherCode: string;
  discountMenuItemCodes?: string[];
  voucherTypes: string;
  voucherType: string;
  campaignId: string;
  menuId?: string;
  isAllMenuItem?: boolean;
  menuItemCodes?: string[];
  maxCapped?: number;
  applyQuantity?: number;
  discountAmount?: number;
  /** Configured RM amount of an absolute voucher; never overwritten by order-tax results. */
  absoluteAmount?: number;
  discountPercentage?: number;
  quantity?: number;
  isLowestPrice?: boolean;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  isCampaign?: boolean;
  isBundleable?: boolean;
  valueType?: string;
  includeToppingPrice?: boolean;
  rewardType?: string;
  isBuyOneGetOne?: boolean;
  type?: string;
  isStackable?: string;
  priority?: number;
  storeList?: string[];
  expiredAt?: Date;
  orderType?: string[];
  actualApplyQuantity?: number;
  menuCategoryId?: number[];
  productType?: string;
  applicableProductType?: string;
  freeProductType?: string | null;
  freeMenuItemCodes?: string[] | null;
  freeMenuCategoryId?: Array<string | number> | null;
  fixedPrice?: number;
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

type Topping = {
  ingredientId: string;
  ingredientType: string;
  ingredientName: string;
  ingredientCode: string;
  productID: string;
  ingredientSizeCode: string;
  ingredientGroup: string;
  unitPrice: number;
  maxToppingCount: string;
  baseTopping: string;
  isExtraChoice: string;
  ingredientGroupName: string;
  modifierGroupSequence: number;
  modifierSequence: number;
  isBlocked: boolean;
  image: string;
};

const MAX_QUANTITY = 20;

type VoucherFailure = "minimum-spend" | "eligible-items";

/** Value of the units a BOGO voucher makes free (same pick as computeBogoDiscount). */
function bogoFreeUnitsValue(
  voucher: SelectedVouchers,
  cart: MenuItemProps[],
): number {
  const usable = cart.filter(
    (item) => !item.isBlocked && (item.quantity ?? 0) > 0,
  );
  const freeUnitCount = bogoFreeUnitCount(voucher, usable);
  if (freeUnitCount <= 0) return 0;
  const candidates = hasFreeRuleFor(voucher)
    ? getFreeItems(voucher, usable)
    : getBuyItems(voucher, usable);
  return candidates
    .flatMap((item) =>
      Array.from(
        { length: item.quantity ?? 1 },
        () =>
          (item.price ?? 0) +
          (voucher.includeToppingPrice ? (item.toppingPrice ?? 0) : 0),
      ),
    )
    .sort((a, b) => a - b)
    .slice(0, freeUnitCount)
    .reduce((sum, value) => sum + value, 0);
}

function getVoucherFailure(
  voucher: SelectedVouchers,
  cart: MenuItemProps[],
): VoucherFailure | null {
  if (voucher.isCampaign) return null;
  const eligibleCart = cart.filter((item) => !item.isBlocked);
  if (eligibleCart.length === 0) return "eligible-items";

  const orderSubtotal = eligibleCart.reduce((sum, item) => {
    const itemTotal =
      (item.price ?? 0) +
      (item.toppingPrice ?? 0) +
      (item.mealPrice ?? 0) +
      (item.mealToppingPrice ?? 0);
    return sum + itemTotal * (item.quantity ?? 1);
  }, 0);
  const minimumSpend = Number(voucher.minSpendingAmount) || 0;
  // The free unit(s) of a BOGO / Buy X Free Y voucher do not count toward
  // the voucher's own minimum spend.
  const spendSubtotal = voucher.isBuyOneGetOne
    ? orderSubtotal - bogoFreeUnitsValue(voucher, eligibleCart)
    : orderSubtotal;

  if (minimumSpend > 0 && spendSubtotal < minimumSpend) {
    return "minimum-spend";
  }

  if (voucher.isBuyOneGetOne && !isBogoStillValid(voucher, eligibleCart)) {
    return "eligible-items";
  }

  if (voucher.voucherType?.toLowerCase() === "free item") {
    const hasTriggerItem = getBuyItems(voucher, eligibleCart).length > 0;
    const hasFreeItem = eligibleCart.some((item) => item.id === voucher.id);
    if (!hasTriggerItem || !hasFreeItem) return "eligible-items";
  }

  if (
    !voucher.isAllMenuItem &&
    !voucher.isBuyOneGetOne &&
    voucher.voucherType?.toLowerCase() !== "free item" &&
    getBuyItems(voucher, eligibleCart).length === 0
  ) {
    return "eligible-items";
  }

  return null;
}

/** Campaign (SOTD) override-price discounts for every campaign item in the cart. */
function buildCampaignVouchers(cart: MenuItemProps[]): SelectedVouchers[] {
  const campaignVouchers: SelectedVouchers[] = [];
  cart.forEach((item) => {
    if (item.isBlocked) return;
    const campaign = item.campaign as Campaign | undefined;
    if (!campaign) return;
    const discountPrice = (item.price ?? 0) - (campaign.overridePrice ?? 0);
    campaignVouchers.push({
      promoCode: "",
      menuGroup: "DISCOUNT",
      itemID: campaign.id?.toString() ?? "",
      itemName: campaign.campaignName ?? "",
      itemQty: "",
      itemPrice: "",
      sizeID: "0",
      specialInstruction: "",
      minSpendingAmount: 0,
      voucherCode: campaign.id?.toString() ?? "",
      discountMenuItemCodes: [item.productCode],
      menuId: item.productID ?? "",
      voucherTypes: "",
      campaignId: "",
      voucherType: "cash",
      isAllMenuItem: false,
      menuItemCodes: [],
      applyQuantity: item.quantity ?? 0,
      maxCapped: 0,
      discountAmount: discountPrice > 0 ? discountPrice : 0,
      discountPercentage: 0,
      quantity: 0,
      isLowestPrice: false,
      isCampaign: true,
      valueType: "absolute",
      type: campaign.type,
      isStackable: campaign.isStackable,
      priority: campaign.priority,
    } as SelectedVouchers);
  });
  return campaignVouchers;
}

/**
 * Vouchers that actually apply to the cart. Selecting a voucher removes the
 * campaign vouchers; when that voucher stops applying (e.g. its eligible item
 * was removed) the campaign override price comes back until the voucher is
 * valid again.
 */
function resolveApplicableVouchers(
  vouchers: SelectedVouchers[],
  cart: MenuItemProps[],
): SelectedVouchers[] {
  const applicable = vouchers.filter(
    (voucher) => getVoucherFailure(voucher, cart) === null,
  );
  const hasActiveVoucher = applicable.some((v) => !v.isCampaign);
  const hasCampaign = applicable.some((v) => v.isCampaign);
  if (hasActiveVoucher || hasCampaign) return applicable;
  return [...applicable, ...buildCampaignVouchers(cart)];
}

function voucherKey(voucher: SelectedVouchers) {
  return `${voucher.menuGroup}:${voucher.promoCode || voucher.itemID}`;
}

export default function CheckoutPage() {
  const authCookies = Cookies.get("accountId");
  const router = useRouter();
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const [isRewardsSheetOpen, setIsRewardsSheetOpen] = useState(false);
  const [availableVoucherCount, setAvailableVoucherCount] = useState(0);
  const [isRewardsClosing, setIsRewardsClosing] = useState(false);
  const [isLimitSheetOpen, setIsLimitSheetOpen] = useState(false);
  const [itemUnavailableSheetOpen, setItemUnavailableSheetOpen] =
    useState(false);
  const [confirmationSheetOpen, setConfirmationSheetOpen] = useState(false);
  const [isAddressExpanded, setIsAddressExpanded] = useState(false);
  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isWaiting, setIsWaiting] = useState(false);
  const [isTimeWarningOpen, setIsTimeWarningOpen] = useState(false);
  const theme = useContext(ThemeContext);

  const rewardsTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const [taxData, setTaxData] = useState<TaxCalculationResponse | null>(null);
  const [discountAmount, setDiscountAmount] = useState("");
  const [cashAmount, setCashAmount] = useState("");
  const { translate } = useTranslation();
  const [isCompleted, setIsCompleted] = useState(false);
  const [itemUnavailable, setItemUnavailable] = useState<ItemUnavailable[]>([]);
  const [isCheckingAvailability, setIsCheckingAvailability] = useState(false);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [isSotdRemovedDialogOpen, setIsSotdRemovedDialogOpen] = useState(false);
  const [isVoucherCannotApplyOpen, setIsVoucherCannotApplyOpen] =
    useState(false);
  const [isVoucherNotAppliedOpen, setIsVoucherNotAppliedOpen] = useState(false);
  const [roundingAdjustment, setRoundingAdjustment] = useState("");

  const [isWelcomeOpen, setIsWelcomeOpen] = useState(false);

  // instant lock (prevents double click BEFORE React updates)
  const submitLockRef = useRef(false);
  const orderSubmittedRef = useRef(false);
  const cartScrollRef = useRef<HTMLDivElement>(null);
  const pathname = usePathname();

  const utils = api.useUtils();
  const pricesRecalculatedForStoreRef = useRef<string | null>(null);
  // True while the store-change effect is re-pricing the cart.
  const [isRefreshingPrices, setIsRefreshingPrices] = useState(false);
  // Cart items removed by the unavailable-items sheet. If a late update writes
  // an older cart back, these are filtered out again.
  const removedUnavailableIdsRef = useRef<Set<string>>(new Set());
  const previouslyInvalidVoucherKeysRef = useRef<Set<string>>(new Set());

  const {
    cart,
    setCart,
    orderType,
    selectedDateTime,
    setSelectedDateTime,
    dateTimePickerRef,
    selectedPickupOutlet,
    setSelectedPickupOutlet,
    storeId,
    setStoreId,
    rewardType,
    setSubTotal,
    phoneNumber,
    setVoucherDiscount,
    voucherDiscount,
    selectedVouchers,
    setSelectedVouchers,
    deliveryFee,
    itemPackaging,
    setItemPackaging,
    resetAllAppContext,
    setOrderType,
    setOrderTypeMenuPricing,
    startPaymentTimer,
    mealDataForOrder,
    setMealDataForOrder,
  } = useAppContext();

  const invalidVoucherEntries = useMemo(
    () =>
      (selectedVouchers ?? [])
        .map((voucher) => ({
          voucher,
          failure: getVoucherFailure(voucher, cart),
        }))
        .filter(
          (
            entry,
          ): entry is { voucher: SelectedVouchers; failure: VoucherFailure } =>
            entry.failure !== null,
        ),
    [cart, selectedVouchers],
  );
  const applicableVouchers = useMemo(
    () => resolveApplicableVouchers(selectedVouchers ?? [], cart),
    [cart, selectedVouchers],
  );
  const invalidNonCampaignVoucherEntries = useMemo(
    () =>
      invalidVoucherEntries.filter(
        ({ voucher }) => voucher.isCampaign !== true,
      ),
    [invalidVoucherEntries],
  );

  const cartChangeInvalidatesVoucher = (
    previousCart: MenuItemProps[],
    nextCart: MenuItemProps[],
  ) =>
    (selectedVouchers ?? []).some(
      (voucher) =>
        getVoucherFailure(voucher, previousCart) === null &&
        getVoucherFailure(voucher, nextCart) !== null,
    );

  useEffect(() => {
    const invalidKeys = new Set(
      invalidVoucherEntries.map(({ voucher }) => voucherKey(voucher)),
    );
    const newlyInvalid = [...invalidKeys].some(
      (key) => !previouslyInvalidVoucherKeysRef.current.has(key),
    );

    previouslyInvalidVoucherKeysRef.current = invalidKeys;
    if (newlyInvalid) setIsVoucherCannotApplyOpen(true);
  }, [invalidVoucherEntries]);

  const isBusy = selectedPickupOutlet?.isBusy === "Y" ? true : false;

  const normalizeOrderType = (type: string | null | undefined): string =>
    (type ?? "").toLowerCase().replace(/-/g, "");

  const displayOrderType =
    orderType?.toLowerCase() === "eat-in" ? "Eat In" : "To Go";

  // Recalculate cart item prices when storeId changes

  useEffect(() => {
    if (!storeId || cart.length === 0) return;

    const uniqueProductCodes = [
      ...new Set(cart.map((item) => item.productCode).filter(Boolean)),
    ] as string[];
    if (uniqueProductCodes.length === 0) return;

    let cancelled = false;

    // Only fold "first topping price" when the category price is 0 on an
    // ACTUAL store change — not on every re-run of this effect (which also
    // fires on orderType/selectedDateTime changes).
    const isStoreChange = pricesRecalculatedForStoreRef.current !== storeId;

    setIsRefreshingPrices(true);
    (async () => {
      // 1️⃣ fetch fresh product-level prices for this store first
      const shiftedOrderDateTime = selectedDateTime
        ? new Date(new Date(selectedDateTime).getTime() + 8 * 60 * 60 * 1000)
            .toISOString()
            .replace("Z", "")
        : new Date(new Date().getTime() + 8 * 60 * 60 * 1000)
            .toISOString()
            .replace("Z", "");

      const menu = await utils.get.getAllCateogories.fetch({
        storeid: storeId ?? "",
        lang: "EN",
        orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        orderDateTime: shiftedOrderDateTime,
      });
      if (cancelled) return;

      const menuList = menu?.categories ?? [];
      const allProducts = menuList.flatMap((category) => category.products);
      const productByCode = new Map(allProducts.map((p) => [p.productCode, p]));

      // 2️⃣ fetch fresh topping prices, same as before
      const toppingDataMap: Record<string, unknown> = {};
      for (const productCode of uniqueProductCodes) {
        try {
          const data = await utils.get.getProductTopping.fetch({
            productID: productCode,
            storeID: storeId,
            orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
            storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
            toppingDateTime: selectedDateTime
              ? new Date(selectedDateTime).toISOString()
              : new Date().toISOString(),
          });
          if (cancelled) return;
          toppingDataMap[productCode] = data;
        } catch (e) {
          console.error("Failed to refetch topping pricing:", productCode, e);
        }
      }

      if (cancelled) return;

      type PriceInfo = {
        price: number;
        overridePrice?: number;
        hasCampaign: boolean;
        campaign?: {
          id: number;
          type?: string;
          campaignName?: string;
          overridePrice: number;
          isStackable?: string;
          priority?: number;
        };
        quantity: number;
      };

      const updatedPriceByProductCode: Record<string, PriceInfo> = {};

      // 3️⃣ build newCart using the FRESH base price
      const newCart = cart.map((item) => {
        if (!item.productCode) return item;

        const latestProduct = productByCode.get(item.productCode);
        const categoryPriceIsZero = latestProduct?.price === 0;

        const data = toppingDataMap[item.productCode];
        let newToppingPrice = item.toppingPrice ?? 0;
        let firstToppingBasePrice = 0; // first topping's unitPrice — becomes `price` itself when category price is 0

        const toppingsArr = (data as { toppings?: Topping[] })?.toppings;
        const toppingListStr =
          item.topping?.toppingList ?? item.toppingList ?? "";

        if (
          toppingsArr &&
          Array.isArray(toppingsArr) &&
          toppingsArr.length > 0 &&
          toppingListStr
        ) {
          const entries = toppingListStr.split(",").filter(Boolean);
          newToppingPrice = 0;

          entries.forEach((entry, index) => {
            const [ingredientCode, qtyStr] = entry.split(":");
            if (!ingredientCode) return;
            const qty = parseInt(qtyStr || "1", 10);

            const topping = toppingsArr.find(
              (t) => t.ingredientCode === ingredientCode,
            );

            if (topping) {
              const isBlocked = topping.isBlocked === true;

              if (!isBlocked && categoryPriceIsZero) {
                if (index === 0) {
                  firstToppingBasePrice += (topping.unitPrice ?? 0) * qty;
                } else {
                  newToppingPrice += (topping.unitPrice ?? 0) * qty;
                }
              } else if (!isBlocked && !categoryPriceIsZero) {
                newToppingPrice += (topping.unitPrice ?? 0) * qty;
              }
            }
          });
        }

        // NEW: decide `price`
        // - category price is non-zero → always use that fresh category price
        // - category price is zero AND this is an actual store change →
        //   use the first topping's unitPrice as the price
        // - category price is zero but NOT a store change (e.g. only
        //   orderType/selectedDateTime changed) → keep the item's existing
        //   price as-is, so we don't recompute/compound on every re-run
        let newPrice: number;
        if (!categoryPriceIsZero) {
          newPrice = latestProduct?.price ?? 0;
        } else if (isStoreChange) {
          newPrice = Math.round(firstToppingBasePrice * 100) / 100;
        } else {
          newPrice = item.price;
        }

        const newFullPrice =
          Math.round(
            (newPrice +
              newToppingPrice +
              (item.mealPrice ?? 0) +
              (item.mealToppingPrice ?? 0)) *
              100,
          ) / 100;

        const lastestCampaign = latestProduct?.campaign;

        updatedPriceByProductCode[item.productCode] = {
          price: newPrice,
          overridePrice: lastestCampaign?.overridePrice,
          hasCampaign: !!lastestCampaign,
          campaign: lastestCampaign,
          quantity: item.quantity ?? 0,
        };

        return {
          ...item,
          price: newPrice,
          toppingPrice: newToppingPrice,
          fullPrice: newFullPrice,
          topping: {
            ...(item.topping ?? ({} as Record<string, unknown>)),
            toppingPrice: newToppingPrice,
          },
          campaign: lastestCampaign,
          normalPrice: latestProduct?.price ?? 0,
        } as MenuItemProps;
      });

      if (cancelled) return;

      pricesRecalculatedForStoreRef.current = storeId;

      // 4️⃣ commit cart FIRST
      // `newCart` was built from the cart as it was when this effect started.
      // While the fetches above were running, the user may have changed the
      // cart (e.g. "Remove & Continue" on the unavailable-items sheet), so
      // merge the fresh prices into the LATEST cart instead of replacing it:
      // removed items stay removed and edited items keep their edits.
      const snapshotById = new Map(cart.map((item) => [item.id, item]));
      const repricedById = new Map(newCart.map((item) => [item.id, item]));
      setCart((latest) =>
        latest.map((current) => {
          const repriced = repricedById.get(current.id);
          const snapshot = snapshotById.get(current.id);
          // Added after this effect started → nothing to reprice.
          if (!repriced || !snapshot) return current;
          // Unchanged since the snapshot → take the repriced item as-is.
          if (current === snapshot) return repriced;

          // Changed meanwhile (e.g. unavailable toppings removed): keep the
          // current item and only apply the new base price / campaign.
          const sameToppings =
            (current.topping?.toppingList ?? current.toppingList ?? "") ===
            (snapshot.topping?.toppingList ?? snapshot.toppingList ?? "");
          const toppingPrice = sameToppings
            ? repriced.toppingPrice
            : (current.toppingPrice ?? 0);
          return {
            ...current,
            price: repriced.price,
            toppingPrice,
            fullPrice:
              Math.round(
                (repriced.price +
                  (toppingPrice ?? 0) +
                  (current.mealPrice ?? 0) +
                  (current.mealToppingPrice ?? 0)) *
                  100,
              ) / 100,
            topping: {
              ...(current.topping ?? ({} as Record<string, unknown>)),
              toppingPrice,
            },
            campaign: repriced.campaign,
            normalPrice: repriced.normalPrice,
          } as MenuItemProps;
        }),
      );

      // 5️⃣ Compute everything SYNCHRONOUSLY using the current selectedVouchers value directly
      const referenceDate = selectedDateTime
        ? new Date(selectedDateTime)
        : new Date();

      const currentVouchers = selectedVouchers ?? [];

      let expiredVoucherRemoved = false;
      let storeInvalidVoucherRemoved = false;
      let campaignInvalidVoucherRemoved = false;
      let orderTypeInvalidVoucherRemoved = false;
      let campaignVoucherAdded = false;

      const afterExpiryFilter = currentVouchers.filter((voucher) => {
        if (!voucher.expiredAt) return true;
        const expiredAtDate = new Date(voucher.expiredAt);
        const isExpired = referenceDate > expiredAtDate;
        if (isExpired) {
          expiredVoucherRemoved = true;
          return false;
        }
        return true;
      });

      const afterStoreFilter = afterExpiryFilter.filter((voucher) => {
        const storeList = voucher.storeList ?? [];
        if (storeList.length === 0) return true;

        const isStoreValid = selectedPickupOutlet?.id
          ? storeList.includes(selectedPickupOutlet.id)
          : false;

        if (!isStoreValid) {
          storeInvalidVoucherRemoved = true;
          return false;
        }
        return true;
      });

      const afterCampaignFilter = afterStoreFilter.filter((voucher) => {
        if (!voucher.isCampaign) return true;

        const matchedCodes = (voucher.discountMenuItemCodes ?? []).filter(
          (code) => updatedPriceByProductCode[code],
        );

        if (matchedCodes.length === 0) return true;

        const stillHasCampaign = matchedCodes.some(
          (code) => updatedPriceByProductCode[code].hasCampaign,
        );

        if (!stillHasCampaign) {
          campaignInvalidVoucherRemoved = true;
          return false;
        }
        return true;
      });

      const currentOrderTypeNormalized = normalizeOrderType(
        orderType === "eat-in" ? "eat-in" : "pickup",
      );

      const afterOrderTypeFilter = afterCampaignFilter.filter((voucher) => {
        const allowedTypes = voucher.orderType;
        if (!allowedTypes || allowedTypes.length === 0) return true;

        const normalizedAllowed = allowedTypes.map((t) =>
          normalizeOrderType(t),
        );
        const isAllowed = normalizedAllowed.includes(
          currentOrderTypeNormalized,
        );

        if (!isAllowed) {
          orderTypeInvalidVoucherRemoved = true;
          return false;
        }
        return true;
      });

      const newlyAddedVouchers: typeof afterOrderTypeFilter = [];

      const hasCampaign = currentVouchers.some(
        (voucher) => voucher.isCampaign === true,
      );

      if (hasCampaign) {
        Object.entries(updatedPriceByProductCode).forEach(
          ([productCode, info]) => {
            if (!info.hasCampaign || !info.campaign) return;

            const alreadyHasVoucher = afterOrderTypeFilter.some(
              (voucher) =>
                voucher.isCampaign &&
                voucher.itemID === info.campaign!.id.toString(),
            );

            if (alreadyHasVoucher) return;

            const discountPrice =
              info.price - (info.campaign.overridePrice ?? 0);

            const newVoucher = {
              promoCode: "",
              menuGroup: "DISCOUNT",
              itemID: info.campaign.id.toString(),
              itemName: info.campaign.campaignName ?? "",
              itemQty: "",
              itemPrice: "",
              sizeID: "0",
              specialInstruction: "",
              minSpendingAmount: 0,
              voucherCode: info.campaign.id.toString(),
              discountMenuItemCodes: [productCode],
              menuId: "",
              voucherTypes: "",
              campaignId: "",
              voucherType: "cash",
              isAllMenuItem: false,
              menuItemCodes: [],
              applyQuantity: info.quantity ?? 0,
              maxCapped: 0,
              discountAmount: discountPrice ?? 0,
              discountPercentage: 0,
              quantity: 0,
              isLowestPrice: false,
              isCampaign: true,
              valueType: "absolute",
              type: info.campaign.type,
              isStackable: info.campaign.isStackable,
              priority: info.campaign.priority,
            };

            newlyAddedVouchers.push(newVoucher as any);
            campaignVoucherAdded = true;
          },
        );
      }

      if (expiredVoucherRemoved && !cancelled) {
        toast.info(
          "The selected order date time has passed the validate date of this voucher",
        );
      }

      if (storeInvalidVoucherRemoved && !cancelled) {
        toast.info("The selected store cannot apply for this voucher");
      }

      if (campaignInvalidVoucherRemoved && !cancelled) {
        toast.info(
          "This promotion is no longer available at the selected date/time",
        );
      }

      if (orderTypeInvalidVoucherRemoved && !cancelled) {
        toast.info("This voucher cannot be applied to the selected order type");
      }

      if (campaignVoucherAdded && !cancelled) {
        toast.info("A promotion has been applied to your order");
      }

      const withNewVouchers = [...afterOrderTypeFilter, ...newlyAddedVouchers];

      const finalVouchers = withNewVouchers.map((voucher) => {
        const matchedCodes = (voucher.discountMenuItemCodes ?? []).filter(
          (code) => updatedPriceByProductCode[code],
        );

        if (matchedCodes.length === 0) return voucher;

        let newDiscountAmount = 0;
        matchedCodes.forEach((code) => {
          const info = updatedPriceByProductCode[code];
          if (info.overridePrice !== undefined && info.overridePrice !== null) {
            newDiscountAmount += info.price - info.overridePrice;
          }
        });

        newDiscountAmount = Math.round(newDiscountAmount * 100) / 100;

        return newDiscountAmount !== voucher.discountAmount
          ? { ...voucher, discountAmount: newDiscountAmount }
          : voucher;
      });

      if (!cancelled) {
        setSelectedVouchers(finalVouchers);
      }
    })()
      .catch((err) => {
        console.error("Error refreshing cart prices on store switch:", err);
      })
      .finally(() => {
        // A cancelled run is replaced by a newer one that keeps the flag on.
        if (!cancelled) setIsRefreshingPrices(false);
      });

    return () => {
      cancelled = true;
      setIsRefreshingPrices(false);
    };
  }, [storeId, orderType, selectedDateTime]);

  // Safety net: keep items removed by the unavailable-items sheet out of the
  // cart even if an in-flight update writes an older cart back.
  useEffect(() => {
    const removed = removedUnavailableIdsRef.current;
    if (removed.size === 0) return;
    if (cart.some((item) => removed.has(item.id))) {
      setCart((latest) => latest.filter((item) => !removed.has(item.id)));
    }
  }, [cart]);

  const account = Cookies.get("accountId");
  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    { enabled: !!account },
  );

  const clearSessionStorage = () => {
    const keysToRemove = [
      "pendingCartItems",
      "showAddedToBag",
      "redirectAfterLogin",
      "guestMenuItemSelections",
      "guestToppingSelections",
      "guestMealState",
      "guestQuantity",
      "hasGuestSelections",
      "pendingGroupSelections",
      "promoItemId",
      "promoMenuLinkId",
      "selectedMenuItem",
      "selectedMealOption",
      "openCartAfterNav",
      "menuScrollPosition",
      "menuActiveCategory",
      "menuSidebarScrollPosition",
    ];

    keysToRemove.forEach((key) => {
      sessionStorage.removeItem(key);
    });
  };

  const { data: tierData, refetch: refetchTierData } =
    api.loyalty.getTierDetails.useQuery(
      {
        rateTier: accData?.account.accTier ?? "",
        brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      },
      {
        enabled: !!accData?.account?.accTier,
      },
    );

  const { data: pointData, refetch: refetchPointData } =
    api.loyalty.getLoyaltyPointsRate.useQuery(
      {
        configId: "POINT",
        brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      },
      {
        enabled: !!account,
      },
    );

  const { refetch: refetchMenuBlocklist } = api.get.getMenuBlocklist.useQuery(
    {
      storeId: storeId ?? "",
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    },
    {
      enabled: false,
    },
  );

  const { refetch: refetchMenuTimeControl } =
    api.get.getMenuTimeControlProducts.useQuery(
      {
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        orderType: orderType?.toUpperCase() === "EATIN" ? "EATIN" : "PICKUP",
      },

      {
        enabled: false,
      },
    );

  const { mutate: submitOrder, isPending } = api.post.submitOrder.useMutation({
    onSuccess: (data) => {
      setIsSubmitting(false);
      submitLockRef.current = false;

      if (data.response === "OK") {
        orderSubmittedRef.current = true;
        toast.success("Order placed successfully!");

        setConfirmationSheetOpen(false);

        window.dispatchEvent(new CustomEvent("orderSubmitting"));

        clearSessionStorage();

        if (data.result?.url) {
          const submittedOrderType = orderType;
          resetAllAppContext();
          if (submittedOrderType) {
            setOrderType(submittedOrderType);
            setOrderTypeMenuPricing(submittedOrderType);
          }
          sessionStorage.setItem("sessionId", data.result.sessionID);
          // Insert the order confirmation page into the browser history before
          // redirecting to the payment gateway.
          if (data.result.sessionID) {
            sessionStorage.setItem("showPwaAfterFirstPayment", "true");
            window.history.pushState(
              { fromCheckout: true },
              "",
              `/cart/confirmation/${data.result.sessionID}`,
            );
          }
          window.location.href = data.result.url;
        } else {
          setCart([]);
          setItemPackaging([]);
          setSelectedVouchers([]);
          setVoucherDiscount(0);
          if (data.result.sessionID) {
            sessionStorage.setItem("showPwaAfterFirstPayment", "true");
            startPaymentTimer(data.result.sessionID);
            router.push(`/cart/confirmation/${data.result.sessionID}`);
          } else {
            router.push("/orders");
          }
        }
      } else {
        toast.error("Failed to place order");
      }
    },

    onError: (error) => {
      setIsSubmitting(false);
      submitLockRef.current = false;
      console.error("Error submitting order:", error);
      toast.error("Failed to place order. Please try again.");
    },
  });

  // The payload of the most recent order-tax request. Responses for any older
  // request (e.g. one started before the cart changed) are ignored so they
  // can't overwrite the payment details with a stale cart.
  const latestTaxRequestRef = useRef<unknown>(null);

  const { mutate: calculateOrderTax, isPending: isCalculatingTax } =
    api.post.calculateOrderTax.useMutation({
      onSuccess: async (data, variables) => {
        if (orderSubmittedRef.current) return;
        if (variables !== latestTaxRequestRef.current) return; // stale response
        if (data.response === "OK") {
          await refetchPointData();
          // The cart may have changed while the points were refetching.
          if (variables !== latestTaxRequestRef.current) return;
          setTaxData(data.result);
          setSubTotal(Number(data.result.subTotal));
          setRoundingAdjustment(data.result.roundingApplicable);

          if (
            data.result.voucher !== "0.00" &&
            data.result.discount !== "0.00"
          ) {
            setCashAmount(data.result.voucher);
            setDiscountAmount(data.result.discount);
            setVoucherDiscount(Number(data.result.discount));
          } else if (
            data.result.voucher !== "0.00" &&
            data.result.discount === "0.00"
          ) {
            setCashAmount(data.result.voucher);
            setDiscountAmount("0.00");
            setVoucherDiscount(0);
          } else if (
            data.result.voucher === "0.00" &&
            data.result.discount !== "0.00"
          ) {
            setDiscountAmount(data.result.discount);
            setVoucherDiscount(Number(data.result.discount));
          } else {
            setCashAmount("0.00");
            setDiscountAmount("0.00");
            setVoucherDiscount(0);
          }

          const discountItems = data.result.discountItems;

          setSelectedVouchers((prevVouchers) => {
            if (!prevVouchers) return prevVouchers;

            let anyChanged = false;
            const next = prevVouchers.map((voucher) => {
              // NEW: filter (not find) — collect ALL discountItems entries for this
              // voucher, since one voucher can apply across multiple cart line items.
              const matchedDiscounts = discountItems.filter(
                (item) =>
                  item.rewardId === (voucher.promoCode || voucher.itemID) &&
                  voucher.isCampaign !== true,
              );

              if (matchedDiscounts.length > 0) {
                // NEW: sum discountApplied across every matched line item
                const newAmount = matchedDiscounts.reduce(
                  (sum, item) => sum + (Number(item.discountApplied) || 0),
                  0,
                );

                if (newAmount === voucher.discountAmount) return voucher; // unchanged reference
                anyChanged = true;
                return { ...voucher, discountAmount: newAmount };
              }

              return voucher;
            });

            return anyChanged ? next : prevVouchers;
          });

          setIsWaiting(false);
        } else {
          setDiscountAmount(data.result.discount);
          setIsWaiting(false);
        }
      },

      onError: (error, variables) => {
        if (variables !== latestTaxRequestRef.current) return; // stale request
        setIsWaiting(false);
        if (orderSubmittedRef.current) return;
        if (document.visibilityState === "hidden") return;
        console.error("Error calculating order:", error);
        toast.error(translate("ErrorCalculatingOrder"));
        setIsWaiting(false);
      },
    });

  const totalPointsEarn = taxData?.pointEarned;

  const selectedVoucherIds = useMemo(
    () =>
      selectedVouchers
        ?.map((v) => v.promoCode || v.itemID)
        .sort()
        .join(","),
    [selectedVouchers],
  );

  // Whether the campaign override price is shown (includes the fallback when
  // the selected voucher no longer applies).
  const hasCampaignVoucher = useMemo(
    () => applicableVouchers.some((voucher) => voucher.isCampaign === true),
    [applicableVouchers],
  );

  // Only the user's own selection drives the "SOTD removed" dialog, so the
  // fallback switching off when the voucher becomes valid again doesn't
  // reopen it.
  const hasSelectedCampaignVoucher = useMemo(
    () =>
      (selectedVouchers ?? []).some((voucher) => voucher.isCampaign === true),
    [selectedVouchers],
  );

  const prevHadCampaignRef = useRef(hasSelectedCampaignVoucher);
  const hadVoucherBeforeRewardsRef = useRef(false);

  const openRewardsSheet = () => {
    hadVoucherBeforeRewardsRef.current = (selectedVouchers ?? []).some(
      (v) => !v.isCampaign,
    );
    setIsRewardsSheetOpen(true);
  };

  useEffect(() => {
    const hadCampaign = prevHadCampaignRef.current;
    prevHadCampaignRef.current = hasSelectedCampaignVoucher;

    // Only react to true → false
    if (!hadCampaign || hasSelectedCampaignVoucher) return;

    const cartHasCampaignItem = cart.some(
      (item) => item.campaign?.overridePrice,
    );
    const hasRegularVoucher = (selectedVouchers ?? []).some(
      (v) => !v.isCampaign,
    );

    if (
      cartHasCampaignItem &&
      hasRegularVoucher &&
      !hadVoucherBeforeRewardsRef.current
    ) {
      setIsSotdRemovedDialogOpen(true);
    }
  }, [hasSelectedCampaignVoucher]);

  // A removed bundle voucher takes its bundle item out of the cart with it —
  // the item only exists because the voucher added it. The user confirms the
  // removal in a dialog; Cancel restores the voucher (the item was never
  // touched until Continue).
  const prevAppliedBundleRef = useRef<SelectedVouchers | null>(null);
  const [pendingBundleRemoval, setPendingBundleRemoval] =
    useState<SelectedVouchers | null>(null);
  useEffect(() => {
    const bundleVoucher = (selectedVouchers ?? []).find(
      (voucher) => voucher.isBundleable === true,
    );
    const prev = prevAppliedBundleRef.current;
    prevAppliedBundleRef.current = bundleVoucher ?? null;

    if (bundleVoucher) {
      // A bundle voucher is (still) applied — any leftover confirm flag from
      // an earlier switch attempt is stale.
      sessionStorage.removeItem("bundleRemovalConfirmed");
      return;
    }
    if (!prev) return;
    // The RewardsSheet's Update Voucher? dialog already confirmed this
    // removal — take the bundle items out without asking again.
    if (sessionStorage.getItem("bundleRemovalConfirmed") === "1") {
      sessionStorage.removeItem("bundleRemovalConfirmed");
      removeBundleCartItems(prev);
      return;
    }
    setPendingBundleRemoval(prev);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedVouchers]);

  const removeBundleCartItems = (voucher: SelectedVouchers) => {
    const codes = voucher.menuItemCodes ?? [];
    const removedIds = new Set(
      cart
        .filter((item) => codes.includes(item.productCode))
        .map((item) => item.id),
    );
    if (removedIds.size === 0) return;
    setCart(cart.filter((item) => !removedIds.has(item.id)));
    setItemPackaging(itemPackaging.filter((pkg) => !removedIds.has(pkg.id)));
  };

  const confirmBundleRemoval = () => {
    const voucher = pendingBundleRemoval;
    setPendingBundleRemoval(null);
    if (!voucher) return;
    removeBundleCartItems(voucher);
  };

  const cancelBundleRemoval = () => {
    const voucher = pendingBundleRemoval;
    setPendingBundleRemoval(null);
    if (!voucher) return;
    prevAppliedBundleRef.current = voucher;
    setSelectedVouchers((prevVouchers) =>
      (prevVouchers ?? []).some((v) => v.isBundleable === true)
        ? prevVouchers
        : [...(prevVouchers ?? []), voucher],
    );
  };

  useEffect(() => {
    return () => {
      if (rewardsTimeoutRef.current) {
        clearTimeout(rewardsTimeoutRef.current);
      }
    };
  }, []);

  useEffect(() => {
    if (cart.length > 0) orderSubmittedRef.current = false;
  }, [cart]);

  useEffect(() => {
    // ── Branch A: nothing selected — try to seed campaign vouchers ──
    if (!selectedVouchers || selectedVouchers.length === 0) {
      if (!cart || cart.length === 0) {
        setDiscountAmount("");
        setVoucherDiscount(0);
        calculateAll([], []); // clears taxData and ignores any in-flight response
        return;
      }

      const campaignVouchers = buildCampaignVouchers(cart);

      if (campaignVouchers.length > 0) {
        setSelectedVouchers(campaignVouchers);
        return;
      }

      setDiscountAmount("");
      setVoucherDiscount(0);
      calculateAll([]);
      return;
    }

    // ── Branch B: settle BOGO/isLowestPrice recompute or removal ──
    const updated = selectedVouchers.flatMap((voucher) => {
      if (!voucher.isLowestPrice && !voucher.isBuyOneGetOne) {
        return [voucher];
      }

      // Keep the selected voucher visible while its cart requirements are unmet.
      if (voucher.isBuyOneGetOne && !isBogoStillValid(voucher, cart)) {
        return [voucher];
      }

      if (voucher.isLowestPrice && !voucher.isBuyOneGetOne) {
        const lowest = findLowestPriceTarget(voucher, cart);
        if (!lowest) return [voucher];
        const newCodes = [lowest.target.productCode];
        const currentCodes = voucher.discountMenuItemCodes ?? [];
        const unchanged =
          currentCodes.length === newCodes.length &&
          currentCodes.every((code, i) => code === newCodes[i]);
        return unchanged
          ? [voucher]
          : [{ ...voucher, discountMenuItemCodes: newCodes }];
      }

      // ── Which units get the discount ──
      const {
        applyQuantity,
        purchaseQuantity,
        freeQuantity,
        discountMenuItemCodes: newCodes,
      } = computeBogoDiscount(voucher, cart);

      const currentCodes = voucher.discountMenuItemCodes ?? [];
      const unchanged =
        (voucher.applyQuantity ?? 0) === applyQuantity &&
        (voucher.purchaseQuantity ?? 0) === purchaseQuantity &&
        (voucher.freeQuantity ?? 0) === freeQuantity &&
        currentCodes.length === newCodes.length &&
        currentCodes.every((code, i) => code === newCodes[i]);

      return unchanged
        ? [voucher]
        : [
            {
              ...voucher,
              applyQuantity,
              purchaseQuantity,
              freeQuantity,
              discountMenuItemCodes: newCodes,
            },
          ];
    });

    const hasChanged =
      updated.length !== selectedVouchers.length ||
      updated.some((voucher, idx) => voucher !== selectedVouchers[idx]);

    setDiscountAmount("");

    if (hasChanged) {
      setSelectedVouchers(updated);
      setVoucherDiscount(recalcVoucherDiscount(updated));
      return;
    }

    setVoucherDiscount(0);
    calculateAll(updated);
  }, [cart, selectedVouchers]);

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

  const calculateAll = (
    vouchersOverride?: SelectedVouchers[],
    cartOverride?: MenuItemProps[],
  ) => {
    const cartToUse = cartOverride ?? cart; // NEW — never read `cart` directly below
    const vouchersToUse = resolveApplicableVouchers(
      vouchersOverride ?? selectedVouchers ?? [],
      cartToUse,
    );

    if (orderSubmittedRef.current || cartToUse.length === 0) {
      // Drop any in-flight request so its response can't refill the totals.
      latestTaxRequestRef.current = null;
      setIsWaiting(false);
      if (cartToUse.length === 0) setTaxData(null); // clear old totals
      return;
    }

    setIsWaiting(true);

    const resolvedVouchers = vouchersToUse.map((v) => {
      if (v.isCampaign) return v;
      // Absolute vouchers calculate from the configured amount, not from
      // discountAmount (which holds the last order-tax result and may be 0).
      const absoluteAmount = v.absoluteAmount ?? v.discountAmount ?? 0;

      if (v.isBuyOneGetOne)
        return {
          ...v,
          ...computeBogoDiscount(
            v.valueType?.toLowerCase() === "absolute"
              ? { ...v, discountAmount: absoluteAmount }
              : v,
            cartToUse,
          ),
        };

      const valueType = v.valueType?.toLowerCase();
      const isFixed = valueType === "fixed";
      const isAbsolute = valueType === "absolute";
      const isLowest = v.isLowestPrice === true;
      if (!isFixed && !isAbsolute && !isLowest) return v;

      // cheapest eligible item in the CURRENT cart
      const lowest = findLowestPriceTarget(v, cartToUse);
      if (!lowest) return v;
      const { target, unitPrice, units } = lowest;

      return {
        ...v,
        discountMenuItemCodes: [target.productCode],
        applyQuantity: units,
        // Fixed values represent the target item price. Absolute values represent
        // the amount to leave on the item, so the displayed discount is price - value.
        ...((isFixed || isAbsolute) && {
          discountAmount:
            Math.round(
              Math.max(unitPrice - (isFixed ? (v.fixedPrice ?? 0) : absoluteAmount), 0) * units * 100,
            ) / 100,
        }),
      };
    });

    const storeID = selectedPickupOutlet?.id ?? "";

    const items = [
      ...cartToUse
        .filter((item) => !item.isBlocked)
        .map((item) => ({
          productUuid: item.id,
          productCode: item.productCode,
          sizeID: String(item.sizeID),
          menuGroup: item.category,
          unitPrice: item.price,
          toppingPrice:
            (item.toppingPrice ?? 0) +
            (item.mealToppingPrice ?? 0) +
            (item.mealPrice ?? 0),
          quantity: item.quantity || 1,
        })),
      ...(itemPackaging ?? []).map((p) => ({
        productUuid: p.id,
        productCode: p.productCode,
        sizeID: p.sizeID,
        menuGroup: p.menuGroup,
        unitPrice: p.unitPrice,
        toppingPrice: p.toppingPrice,
        quantity: p.quantity,
      })),
    ].sort((a, b) => a.unitPrice - b.unitPrice);

    const submitVouchers =
      resolvedVouchers.length > 0 // ← changed
        ? resolvedVouchers // ← changed
            .filter((v) => v.menuGroup?.toLowerCase() === "voucher")
            .map((v) => ({
              rewardId: v.promoCode ? v.promoCode : v.itemID,
              voucherAmount: v.discountAmount ?? 0,
              voucherProductCode: v.discountMenuItemCodes ?? [],
            }))
        : [{ voucherAmount: 0, voucherProductCode: [] }];

    const submitDiscounts = resolvedVouchers // ← changed
      .filter((v) => v.menuGroup?.toLowerCase() === "discount")
      .map((v) => ({
        rewardId: v.promoCode ? v.promoCode : v.itemID,
        discountAmount: Number(v.discountAmount ?? 0),
        discountProductCode: v.discountMenuItemCodes ?? [],
        discountPercentage: v.discountPercentage ?? 0,
        discountProductQuantity: bogoDiscountProductQuantity(v),
        maxDiscountAmount: Number(v.maxCapped ?? 0),
        withToppingPrice: v.includeToppingPrice ? true : false,
        ruleType: v.type ?? "",
        stackable: v.isStackable ?? "",
        priority: v.priority ?? 0,
      }));

    const taxCalculation = {
      items: items.map((item) => ({
        ...item,
        unitPrice: Number(item.unitPrice.toFixed(2)),
        toppingPrice: Number(item.toppingPrice?.toFixed(2)),
      })),
      submitVouchers:
        submitVouchers.length > 0
          ? submitVouchers
          : [{ voucherAmount: 0, voucherProductCode: [] }],
      submitDiscounts:
        submitDiscounts.length > 0
          ? submitDiscounts
          : [
              {
                rewardId: "",
                discountProductCode: [],
                discountAmount: 0,
                discountPercentage: 0,
                discountProductQuantity: 0,
                maxDiscountAmount: 0,
                withToppingPrice: false,
                ruleType: "",
                stackable: "",
                priority: 0,
              },
            ],
      deliveryFee: Number(deliveryFee.toFixed(2)),
      deliveryTax: 0,
      storeID,
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      accountId: account ?? "",
      orderType: orderType ?? "",
    };

    latestTaxRequestRef.current = taxCalculation;
    calculateOrderTax(taxCalculation);
  };

  const recalcVoucherDiscount = (vouchers: SelectedVouchers[] | null) => {
    if (!vouchers || vouchers.length === 0) {
      return 0;
    }

    // Example: sum of all discount values
    let total = 0;

    for (const v of vouchers) {
      if (getVoucherFailure(v, cart) !== null) continue;
      if (v.itemPrice) {
        total += Number(v.itemPrice);
      }
    }

    return total;
  };

  const handleRemove = (
    index: number,
    quantityToRemove = cart[index].quantity,
  ) => {
    const removedItem = cart[index];

    let updatedCart = cart.flatMap((item, i) =>
      i !== index
        ? [item]
        : item.quantity > quantityToRemove
          ? [{ ...item, quantity: item.quantity - quantityToRemove }]
          : [],
    );
    if (cartChangeInvalidatesVoucher(cart, updatedCart)) {
      setIsVoucherCannotApplyOpen(true);
    }
    const updatedItemPackaging = itemPackaging.flatMap((pkg) =>
      pkg.id !== removedItem.id
        ? [pkg]
        : removedItem.quantity > quantityToRemove
          ? [{ ...pkg, quantity: Math.max(0, pkg.quantity - quantityToRemove) }]
          : [],
    );

    setCart(updatedCart);
    setItemPackaging(updatedItemPackaging);

    if (updatedCart.length === 0) {
      setVoucherDiscount(0);
      setDiscountAmount("");
      calculateAll([], updatedCart);
      return;
    }

    if (!selectedVouchers || selectedVouchers.length === 0) {
      return;
    }

    const removeIdx = new Set<number>();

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
        if (!triggerExists) {
          updatedCart = updatedCart.filter((item) => item.id !== voucher.id);
        }
        return;
      }

      // ── Buy One Free One ──
      if (voucher.isBuyOneGetOne) {
        // Keep the voucher selected; calculateAll excludes it until the cart
        // once again satisfies the buy/free item rules.
        return;
      }

      // ── All products: only removed when the cart is empty (handled above) ──
      if (voucher.isAllMenuItem) return;

      // ── Product / category, included / excluded ──
    });
    setCart(updatedCart);

    // Keep the remaining vouchers, trimming discount codes to items still in the cart
    const workingVouchers = selectedVouchers
      .filter((_, i) => !removeIdx.has(i))
      .map((voucher) => {
        if (
          voucher.isAllMenuItem ||
          voucher.isBuyOneGetOne ||
          voucher.isCampaign
        ) {
          return voucher; // BOGO codes are recomputed by the useEffect
        }

        const codes = voucher.discountMenuItemCodes ?? [];
        const remaining = codes.filter((code) =>
          updatedCart.some((item) => item.productCode === code),
        );
        return remaining.length === codes.length
          ? voucher
          : { ...voucher, discountMenuItemCodes: remaining };
      });

    if (updatedCart.length === 0) {
      setVoucherDiscount(0);
      calculateAll([], updatedCart);
      return;
    }

    // ── Re-add campaign (SOTD) vouchers for campaign items still in the cart ──
    const hasCampaignVoucher = workingVouchers.some(
      (v) => v.isCampaign === true,
    );
    const newlyAddedVouchers: SelectedVouchers[] = [];

    if (hasCampaignVoucher) {
      updatedCart.forEach((item) => {
        const campaign = item.campaign;
        if (!campaign) return;

        const alreadyHasVoucher = workingVouchers.some(
          (v) => v.isCampaign && v.itemID === campaign.id.toString(),
        );
        if (alreadyHasVoucher) return;

        const discountPrice = item.price - (campaign.overridePrice ?? 0);

        newlyAddedVouchers.push({
          promoCode: "",
          menuGroup: "DISCOUNT",
          itemID: campaign.id.toString(),
          itemName: campaign.campaignName ?? "",
          itemQty: "",
          itemPrice: "",
          sizeID: "0",
          specialInstruction: "",
          minSpendingAmount: 0,
          voucherCode: campaign.id.toString(),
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
        } as SelectedVouchers);
      });
    }

    if (newlyAddedVouchers.length > 0) {
      toast.info("A promotion has been applied to your order");
    }

    const finalVouchers = [...workingVouchers, ...newlyAddedVouchers];

    setSelectedVouchers(finalVouchers);
    setVoucherDiscount(recalcVoucherDiscount(finalVouchers));
  };

  const handleClose = useCallback(() => {
    router.push(`/menu/${orderType}`);
  }, [router, orderType]);

  const handleRewardsClose = useCallback(() => {
    setIsRewardsClosing(true);

    if (rewardsTimeoutRef.current) {
      clearTimeout(rewardsTimeoutRef.current);
    }

    rewardsTimeoutRef.current = setTimeout(() => {
      setIsRewardsSheetOpen(false);
      setIsRewardsClosing(false);
      rewardsTimeoutRef.current = null;
    }, 300);
  }, []);

  const handleLimitSheetClose = useCallback(() => {
    setIsLimitSheetOpen(false);
  }, []);

  const handleItemUnavailableSheetClose = useCallback(() => {
    setItemUnavailableSheetOpen(false);
  }, []);

  const openOutletSheet = useCallback(() => {
    window.history.pushState({ sheet: "selectOutlet" }, "");
    setIsOutletSheetOpen(true);
  }, []);

  const syncCampaignQuantity = (
    vouchers: SelectedVouchers[] | null,
    updatedCart: MenuItemProps[],
    campaignId: number,
  ) => {
    if (!vouchers) return vouchers;

    return vouchers.map((voucher) => {
      if (!voucher.isCampaign || voucher.itemID !== campaignId.toString()) {
        return voucher;
      }

      const codes = voucher.discountMenuItemCodes ?? [];
      const qty = updatedCart
        .filter((item) => codes.includes(item.productCode))
        .reduce((sum, item) => sum + (item.quantity ?? 0), 0);

      return qty === voucher.applyQuantity
        ? voucher
        : { ...voucher, applyQuantity: qty };
    });
  };

  const handleQuantityIncrease = (
    itemId: string,
    currentQuantity: number,
    campaignId: number,
  ) => {
    if (currentQuantity >= MAX_QUANTITY) {
      setIsLimitSheetOpen(true);
      window.history.pushState({ sheet: "quantityLimit" }, "");
      return;
    }

    const updatedCart = cart.map((item) =>
      item.id === itemId ? { ...item, quantity: currentQuantity + 1 } : item,
    );

    setCart(updatedCart);

    // Campaign quantity only. BOGO is re-checked by the useEffect on every cart change.
    setSelectedVouchers((prev) =>
      syncCampaignQuantity(prev, updatedCart, campaignId),
    );
  };

  useEffect(() => {
    const updateStoreStatus = () => {
      setSelectedPickupOutlet((prev) => {
        if (!prev?.storeOperationStart || !prev?.storeOperationEnd) return prev;

        const now = new Date();
        const currentMinutes = now.getHours() * 60 + now.getMinutes();

        const { start, end } = getOperatingHoursForDate(now);
        const [startH, startM] = start.split(":").map(Number);
        const [endH, endM] = end.split(":").map(Number);
        const startMinutes = startH * 60 + startM;
        const endMinutes = endH * 60 + endM;

        let isCurrentlyOpen: boolean;
        if (endMinutes <= startMinutes) {
          isCurrentlyOpen =
            currentMinutes >= startMinutes || currentMinutes <= endMinutes;
        } else {
          isCurrentlyOpen =
            currentMinutes >= startMinutes && currentMinutes <= endMinutes;
        }

        if (prev.isOpen !== isCurrentlyOpen) {
          return { ...prev, isOpen: isCurrentlyOpen };
        }
        return prev;
      });
    };

    updateStoreStatus();

    const interval = setInterval(updateStoreStatus, 5000);

    setIsCheckingAvailability(true);
    checkUnavailableItems();

    return () => {
      clearInterval(interval);
    };
  }, [selectedDateTime, selectedPickupOutlet]);

  useEffect(() => {
    const handlePopState = () => {
      if (confirmationSheetOpen) {
        setConfirmationSheetOpen(false);
        return;
      }

      if (isLimitSheetOpen) {
        setIsLimitSheetOpen(false);
        return;
      }

      if (isOutletSheetOpen) {
        setIsOutletSheetOpen(false);
        return;
      }

      if (isRewardsSheetOpen) {
        handleRewardsClose();
        return;
      }
    };

    window.addEventListener("popstate", handlePopState);

    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
    };
  }, [
    confirmationSheetOpen,
    isOutletSheetOpen,
    isRewardsSheetOpen,
    isLimitSheetOpen,
    handleClose,
    handleRewardsClose,
  ]);

  useEffect(() => {
    if (isRewardsSheetOpen) {
      window.history.pushState({ sheet: "rewards" }, "");
    }
  }, [isRewardsSheetOpen]);

  useEffect(() => {
    if (authCookies && accData?.account?.isNewMember === true) {
      console.log("Welcome", accData);
      setIsWelcomeOpen(true);
    }
  }, [authCookies, accData]);

  const handleQuantityDecrease = (
    itemId: string,
    currentQuantity: number,
    campaignId: number,
  ) => {
    if (currentQuantity <= 1) return;

    const updatedCart = cart.map((item) =>
      item.id === itemId ? { ...item, quantity: currentQuantity - 1 } : item,
    );

    if (cartChangeInvalidatesVoucher(cart, updatedCart)) {
      setIsVoucherCannotApplyOpen(true);
    }

    setCart(updatedCart);

    setSelectedVouchers((prev) =>
      syncCampaignQuantity(prev, updatedCart, campaignId),
    );
  };

  const getIsASAP = useCallback((): boolean => {
    if (!selectedDateTime) return true;
    const storedDate = new Date(selectedDateTime);
    const now = new Date();
    const isToday = storedDate.toDateString() === now.toDateString();
    const isPast = storedDate.getTime() < now.getTime();
    return isToday && isPast;
  }, [selectedDateTime]);

  const getOperatingHoursForDate = useCallback(
    (date: Date): { start: string; end: string } => {
      const serviceHoursStr = selectedPickupOutlet?.serviceHours;
      const storeOpStart = selectedPickupOutlet?.storeOperationStart || "08:30";
      const storeOpEnd = selectedPickupOutlet?.storeOperationEnd || "22:00";

      if (!serviceHoursStr) {
        return { start: storeOpStart, end: storeOpEnd };
      }

      try {
        const serviceHours = JSON.parse(serviceHoursStr) as Record<
          string,
          string
        >;

        const dayNames = [
          "Sunday",
          "Monday",
          "Tuesday",
          "Wednesday",
          "Thursday",
          "Friday",
          "Saturday",
        ];
        const dayName = dayNames[date.getDay()];

        // Check for public holiday (PH)
        const hoursString =
          serviceHours[dayName] ||
          serviceHours.PH ||
          `${storeOpStart} - ${storeOpEnd}`;

        const [start, end] = hoursString.split(" - ").map((s) => s.trim());

        return {
          start: start || storeOpStart,
          end: end || storeOpEnd,
        };
      } catch {
        return { start: storeOpStart, end: storeOpEnd };
      }
    },
    [selectedPickupOutlet],
  );

  const isOutletCurrentlyOpen = useCallback((): boolean => {
    if (
      !selectedPickupOutlet?.storeOperationStart ||
      !selectedPickupOutlet?.storeOperationEnd
    )
      return true;

    const now = new Date();
    const currentMinutes = now.getHours() * 60 + now.getMinutes();

    const { start, end } = getOperatingHoursForDate(now);
    const [startH, startM] = start.split(":").map(Number);
    const [endH, endM] = end.split(":").map(Number);
    const startMinutes = startH * 60 + startM;
    const endMinutes = endH * 60 + endM;

    if (endMinutes <= startMinutes) {
      return currentMinutes >= startMinutes || currentMinutes <= endMinutes;
    }
    return currentMinutes >= startMinutes && currentMinutes <= endMinutes;
  }, [
    selectedPickupOutlet?.storeOperationStart,
    selectedPickupOutlet?.storeOperationEnd,
    getOperatingHoursForDate,
  ]);

  const isASAP = getIsASAP();
  const isTodayOrASAP =
    isASAP ||
    new Date(selectedDateTime || Date.now()).toDateString() ===
      new Date().toDateString();
  const isOutletClosed = !isOutletCurrentlyOpen() && isASAP;

  const formatDateTime = (date: Date): string => {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")} ${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}:${String(date.getSeconds()).padStart(2, "0")}`;
  };

  const formatDateTimeLocal = (date: Date): string => {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")} ${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}:${String(date.getSeconds()).padStart(2, "0")}`;
  };

  function formatTo12Hour(dateInput: string | Date): string {
    const date =
      typeof dateInput === "string" ? new Date(dateInput) : dateInput;

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, "0");
    const day = String(date.getDate()).padStart(2, "0");

    const hour = date.getHours();
    const minute = String(date.getMinutes()).padStart(2, "0");

    const period = hour >= 12 ? "pm" : "am";
    let hour12 = hour % 12;
    if (hour12 === 0) hour12 = 12;
    const formattedHour = String(hour12).padStart(2, "0");

    return `${year}-${month}-${day} ${formattedHour}:${minute}${period}`;
  }

  const checkUnavailableItems = async (): Promise<ItemUnavailable[]> => {
    try {
      const [menuBlock, timeControl, menu] = await Promise.all([
        utils.get.getMenuBlocklist.fetch({
          storeId: storeId ?? "",
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        }),
        utils.get.getMenuTimeControlProducts.fetch({
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
          orderType: orderType?.toUpperCase() === "EATIN" ? "EATIN" : "PICKUP",
        }),
        utils.get.getAllCateogories.fetch({
          storeid: storeId ?? "",
          lang: "EN",
          orderType: orderType === "eat-in" ? "EATIN" : "PICKUP",
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
          orderDateTime: selectedDateTime
            ? new Date(
                new Date(selectedDateTime).getTime() + 8 * 60 * 60 * 1000,
              )
                .toISOString()
                .replace("Z", "")
            : new Date(new Date().getTime() + 8 * 60 * 60 * 1000)
                .toISOString()
                .replace("Z", ""),
        }),
      ]);

      const blocklist = menuBlock?.blocklist ?? [];
      const menuTimeControlProducts =
        timeControl?.menuTimeControlProducts ?? [];
      const menuList = menu?.categories ?? [];

      const toppingBlocklist = menuBlock?.blocklist ?? [];

      const unavailableItems: ItemUnavailable[] = [];

      const currentTime = new Date(
        selectedDateTime ?? new Date(),
      ).toLocaleTimeString("en-GB", {
        hour12: false,
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "Asia/Kuala_Lumpur",
      });

      const availableProductCodes = new Set(
        menuList.flatMap((menu) => menu.products.map((p) => p.productCode)),
      );

      cart.forEach((cartItem) => {
        const isBlocked = blocklist.some(
          (item) =>
            item.productCode === cartItem.productCode && item.active === 0,
        );

        const toppingEntries = (cartItem.toppingName ?? "")
          .split(",")
          .map((entry) => entry.trim())
          .filter(Boolean)
          .map((entry) => {
            const [code, ...nameParts] = entry.split(":");
            return { code: code.trim(), name: nameParts.join(":").trim() };
          });

        const blockedToppings = toppingEntries.filter((t) =>
          toppingBlocklist.some((item) => item.productCode === t.code),
        );

        const blockedDrinkCodes: string[] = [];
        if (
          cartItem.mealDrinkCode &&
          toppingBlocklist.some(
            (item) => item.productCode === cartItem.mealDrinkCode,
          )
        ) {
          blockedDrinkCodes.push(cartItem.mealDrinkCode);
        }

        const blockedSnackCodes: string[] = [];
        if (cartItem.snackDetails) {
          Object.keys(cartItem.snackDetails).forEach((optionKey) => {
            const snackCode = optionKey.split("_")[0];
            if (
              snackCode &&
              toppingBlocklist.some((item) => item.productCode === snackCode)
            ) {
              blockedSnackCodes.push(snackCode);
            }
          });
        }

        const allBlockedCodes = [
          ...blockedToppings.map((t) => t.code),
          ...blockedDrinkCodes,
          ...blockedSnackCodes,
        ];

        const blockedDrinkNames =
          cartItem.mealDrinkCode &&
          blockedDrinkCodes.includes(cartItem.mealDrinkCode)
            ? [cartItem.mealDrink ?? "Drink"]
            : [];

        const blockedSnackNames: string[] = [];
        if (blockedSnackCodes.length > 0 && cartItem.snackDetails) {
          const snackOptions = Object.entries(cartItem.snackDetails);
          blockedSnackCodes.forEach((code) => {
            const match = snackOptions.find(
              ([key]) => key.split("_")[0] === code,
            );
            if (match) {
              const snackIndex = snackOptions.indexOf(match);
              const names = cartItem.mealSnackNames ?? [];
              if (snackIndex < names.length) {
                blockedSnackNames.push(names[snackIndex]);
              } else {
                blockedSnackNames.push(code);
              }
            } else {
              blockedSnackNames.push(code);
            }
          });
        }

        const allBlockedNames = [
          ...blockedToppings.map((t) => t.name),
          ...blockedDrinkNames,
          ...blockedSnackNames,
        ];

        const isToppingBlocked = allBlockedCodes.length > 0;

        const productTimeSlots = menuTimeControlProducts.filter(
          (item) => item.productCode === cartItem.productCode,
        );

        const isTimeAllowed =
          productTimeSlots.length === 0 ||
          productTimeSlots.some(
            (item) =>
              currentTime >= item.validStartNow &&
              currentTime <= item.validEndNow,
          );

        const isTimeBlocked = !isTimeAllowed;
        const existsInMenu = availableProductCodes.has(cartItem.productCode);

        if (!existsInMenu || isBlocked || isTimeBlocked || isToppingBlocked) {
          let reason = "";
          if (!existsInMenu) reason = "Item Unavailable";
          else if (isBlocked) reason = "Out of stock";
          else if (isToppingBlocked) reason = "Topping unavailable";
          else if (isTimeBlocked) reason = "Item not available at this time";

          unavailableItems.push({
            id: cartItem.id,
            image: cartItem.image,
            productCode: cartItem.productCode,
            name: cartItem.name,
            toppingNames: isToppingBlocked ? allBlockedNames : undefined,
            toppingCodes: isToppingBlocked ? allBlockedCodes : undefined,
            reason,
            hasDrinkOrSnack:
              blockedDrinkCodes.length > 0 || blockedSnackCodes.length > 0,
          });
        }
      });

      console.log("Unavailable items:", unavailableItems);
      if (unavailableItems.length > 0) {
        setItemUnavailable(unavailableItems);
        setItemUnavailableSheetOpen(true);
      }

      return unavailableItems;
    } finally {
      setIsCheckingAvailability(false);
    }
  };

  // const handlePlaceOrder = async (forceNow = false) => {
  //   if (submitLockRef.current || isCompleted) return;

  //   submitLockRef.current = true;
  //   setIsSubmitting(true);

  //   try {
  //     const fail = (message: string, isTimePicker: boolean) => {
  //       toast.error(message);
  //       submitLockRef.current = false;
  //       setIsSubmitting(false);
  //       if (isTimePicker) setIsDateTimePickerOpen(true);
  //       return true;
  //     };

  //     if (!selectedPickupOutlet) {
  //       return fail(translate("PleaseSelectOutlet"), false);
  //     }

  //     if (cart.length === 0) {
  //       return fail(translate("CartEmpty"), false);
  //     }

  //     const availabilityPromise = checkUnavailableItems();
  //     const validationErrors: string[] = [];

  //     if (isASAP) {
  //       // ASAP orders: block if the store is closed right now
  //       if (!isOutletCurrentlyOpen()) {
  //         validationErrors.push(
  //           "This outlet is currently closed. Please select another outlet or choose a future time.",
  //         );
  //       }
  //     } else {
  //       if (
  //         selectedPickupOutlet.storeOperationStart &&
  //         selectedPickupOutlet.storeOperationEnd
  //       ) {
  //         const pickup = new Date(selectedDateTime!);
  //         const { start, end } = getOperatingHoursForDate(pickup);
  //         const toTimeMinutes = (t: string) => {
  //           const [h, m] = t.split(":").map(Number);
  //           return h * 60 + m;
  //         };
  //         const pickupMinutes = pickup.getHours() * 60 + pickup.getMinutes();
  //         const startMinutes = toTimeMinutes(start);
  //         const endMinutes = toTimeMinutes(end);

  //         if (pickupMinutes < startMinutes || pickupMinutes > endMinutes) {
  //           validationErrors.push(
  //             "Selected time is outside this outlet's operating hours. Please choose another time.",
  //           );
  //         }
  //       }
  //     }

  //     if (selectedDateTime && !isASAP) {
  //       const now = new Date();
  //       const pickupDate = new Date(selectedDateTime);

  //       if (pickupDate.getTime() < now.getTime()) {
  //         validationErrors.push(
  //           "Selected time has passed. Please choose a new time.",
  //         );
  //       }
  //     }

  //     const unavailableItems = await availabilityPromise;

  //     if (validationErrors.length > 0) {
  //       toast.error(validationErrors[0]);
  //       submitLockRef.current = false;
  //       setIsSubmitting(false);
  //       return;
  //     }

  //     if (unavailableItems.length > 0) {
  //       submitLockRef.current = false;
  //       setIsSubmitting(false);
  //       return;
  //     }

  //     submitTheOrder();
  //   } catch (error) {
  //     toast.error(translate("ErrorPlacingOrder"));
  //     submitLockRef.current = false;
  //     setIsSubmitting(false);
  //   }
  // };

  const submitTheOrder = () => {
    setIsTimeWarningOpen(false);

    const currentDateTime = new Date();
    const orderDate = formatDateTimeLocal(currentDateTime);

    const isASAPNow = (() => {
      if (!selectedDateTime) return true;
      const storedDate = new Date(selectedDateTime);
      const now = new Date();
      const isToday = storedDate.toDateString() === now.toDateString();
      const isPast = storedDate.getTime() < now.getTime();
      return isToday && isPast;
    })();

    const dlpuDateTime = isASAPNow
      ? formatDateTime(new Date())
      : formatDateTime(new Date(selectedDateTime ?? Date.now()));

    const cleanedPhoneNumber = accData?.account?.accPhone?.replace(/\D/g, "");

    // ── Vouchers ──
    const voucherList = applicableVouchers
      ?.filter((v) => v.menuGroup?.toLowerCase() === "voucher")
      .map((v) => ({
        menuGroup: v.menuGroup,
        itemID: v.itemID,
        itemName: v.itemName,
        itemQty: "1",
        itemPrice: v.itemPrice,
        sizeID: v.sizeID,
        specialInstruction: v.specialInstruction,
        promoCode: v.promoCode,
        voucherCode: v.voucherCode,
        discountAmount: v.discountAmount,
        campaignId: v.campaignId,
        voucherType: v.valueType === "absolute" ? "CASH" : "PERCENTAGE",
        itemCode: v.voucherCode,
        applicableProductId: v.discountMenuItemCodes ?? [],
      }));

    // ── Discounts ──
    const discountList = applicableVouchers
      ?.filter((v) => v.menuGroup?.toLowerCase() === "discount")
      .filter(
        (v) => v.campaignId || v.promoCode || v.voucherCode || v.isCampaign,
      )
      .map((v) => ({
        menuGroup: v.menuGroup,
        itemID: v.itemID,
        itemName: v.itemName,
        itemQty: v.isCampaign ? (v.applyQuantity ?? 0).toString() : "1",
        itemPrice: (v.discountAmount ?? 0).toFixed(2),
        sizeID: v.sizeID,
        specialInstruction: v.specialInstruction,
        promoCode: v.promoCode,
        voucherCode: v.voucherCode,
        discountAmount: v.isCampaign ? "0" : v.discountAmount,
        campaignId: v.campaignId,
        voucherType: v.valueType === "absolute" ? "CASH" : "PERCENTAGE",
        isValidated: v.isCampaign ? false : true,
        itemCode: v.voucherCode,
        applicableProductId: v.discountMenuItemCodes ?? [],
      }));

    // ── Order items: item → its PROMO meal → its packaging ──
    type MealData = {
      mealName?: string;
      mealPrice?: number;
      mealToppingList?: string;
      mealToppingPrice?: number;
      mealId?: string;
    };

    let mealGroupNumber = 0;

    const orderItems = cart.flatMap((item) => {
      if (item.category === "PROMO") return [];

      const hasMeal = !!(item.mealData ?? item.mealName);
      const baseItemIDSub = item.itemIDSub ?? item.productCode ?? "";

      const isStandaloneMeal =
        !!item.category?.toLowerCase().includes("meal") && hasMeal;
      const isComboParent = hasMeal && !isStandaloneMeal;

      // one group number per cart line that has a meal
      const groupId = hasMeal ? `${baseItemIDSub}_${++mealGroupNumber}` : "";

      // 1️⃣ the item itself
      const mainItem = {
        menuGroup: item.category || "",
        itemID: item.productCode || "",
        itemIDSub: isComboParent ? groupId : "",
        itemName: item.name || "",
        toppingList: item.topping?.toppingList
          ? item.topping.toppingList
          : (item.toppingList ?? ""),
        toppingPrice: item.topping?.toppingPrice
          ? item.topping.toppingPrice.toFixed(2)
          : (item.toppingPrice?.toFixed(2) ?? "0.00"),
        itemQty: item.quantity.toString(),
        itemPrice: item.price?.toFixed(2),
        totalPrice: (
          (item.price + (item.toppingPrice ?? 0)) *
          item.quantity
        ).toFixed(2),
        sizeID: item.sizeID || "STD",
        weightGram: (item.productWeight ?? 0) * item.quantity,
        specialInstruction: item.remarks ?? "",
        promoID: "",
        promoDetailID: "",
      };

      // 2️⃣ its PROMO meal, right after it
      const mealRows = [];
      if (hasMeal) {
        const meal: MealData = (item.mealData as MealData) ?? {
          mealName: item.mealName,
          mealPrice: item.mealPrice,
          mealToppingList: item.mealToppingList,
          mealToppingPrice: item.mealToppingPrice,
          mealId: (item as { mealId?: string }).mealId,
        };

        mealRows.push({
          menuGroup: "PROMO",
          itemID: meal.mealId || "",
          itemIDSub: groupId,
          itemName: meal.mealName || "",
          toppingList: meal.mealToppingList || "",
          toppingPrice: (meal.mealToppingPrice || 0).toFixed(2),
          itemQty: item.quantity?.toString() || "1",
          itemPrice: (meal.mealPrice || 0).toFixed(2),
          totalPrice: (
            ((meal.mealPrice || 0) + (meal.mealToppingPrice || 0)) *
            item.quantity
          ).toFixed(2),
          sizeID: item.sizeID || "70",
          weightGram: (item.productWeight || 0) * (item.quantity || 1),
          specialInstruction: "",
          promoID: "",
          promoDetailID: "",
          promoItems: [],
          crustCode: "",
          crustName: "",
          sizeCode: "",
          rewardID: "",
        });
      }

      // 3️⃣ its packaging
      const relatedPackaging = itemPackaging
        .filter((packaging) => packaging.id === item.id)
        .map((packaging) => ({
          menuGroup: packaging.menuGroup || "",
          itemID: packaging.productCode || "",
          itemIDSub: "",
          itemName: packaging.name ?? "",
          toppingList: "",
          toppingPrice: "0",
          itemQty: packaging.quantity.toString(),
          itemPrice: packaging.unitPrice?.toString() || "0",
          totalPrice: ((packaging.unitPrice || 0) * packaging.quantity).toFixed(
            2,
          ),
          sizeID: packaging.packagingSizeID ?? "STD",
          weightGram: 0,
          specialInstruction: "",
          promoID: "",
          promoDetailID: "",
        }));

      return [mainItem, ...mealRows, ...relatedPackaging];
    });

    // ── Order type: ASAP → "NOW", scheduled → "TIMED" ──
    const orderTypeForSubmit =
      orderType === "eat-in"
        ? isASAPNow
          ? "EATIN NOW"
          : "EATIN TIMED"
        : isASAPNow
          ? "PICKUP NOW"
          : "PICKUP TIMED";

    const submitBody = {
      session: {
        orderDate,
        tableNo: "",
        storeID: selectedPickupOutlet?.id ?? "",
        sessionID: `${process.env.NEXT_PUBLIC_BRAND_ID}_${Date.now()}`,
        orderType: orderTypeForSubmit,
        userName: accData?.account?.accName ?? translate("Guest"),
        phoneNumber: cleanedPhoneNumber ?? "",
        userEmail: accData?.account?.acc_email ?? "",
        accID: account ?? "",
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        orderNote: "",
        isBulkOrder: "N",
        source: "",
      },
      request: { items: orderItems },
      serviceTax: {
        tax_1: taxData?.tax1 ?? "0.00",
        tax_2: taxData?.tax2 ?? "0.00",
      },
      total: {
        subTotal: Number(Number(taxData?.subTotal ?? 0).toFixed(2)),
        grandTotal: Number(Number(taxData?.grandTotal ?? 0).toFixed(2)),
      },
      delivery: {
        deliveryFees: 0,
        deliveryTax: 0,
        dlpuDateTime,
      },
      cultery: { isCultery: "N" },
      voucher: { voucherList: voucherList ?? [] },
      discount: { discountList: discountList ?? [] },
      addressInfo: {
        orderAddress: "",
        orderPostcode: "",
        orderLatitude: "",
        orderLongitude: "",
      },
      payment: {
        paymentType: "PAYMENT-GATEWAY",
        channel: "",
        currency: theme.data?.currency ?? "RM",
        guestCheckOut: "",
      },
    };

    console.log("Request Body to API:", JSON.stringify(submitBody, null, 2));
    submitOrder(submitBody); // ← uncomment when you're done testing
  };

  const handleSwitchingStores = () => {
    setConfirmationSheetOpen(false);
    setIsOutletSheetOpen(true);
  };

  const handlePayNow = () => {
    if (submitLockRef.current || isCompleted) return;

    if (!selectedPickupOutlet) {
      toast.error(translate("PleaseSelectOutlet"));
      return;
    }

    if (cart.length === 0) {
      toast.error(translate("CartEmpty"));
      return;
    }

    if (invalidVoucherEntries.length > 0) {
      setIsVoucherNotAppliedOpen(true);
      return;
    }

    window.history.pushState({ sheet: "confirmation" }, "");
    setConfirmationSheetOpen(true);
  };

  const handlePayWithoutVoucher = () => {
    setIsVoucherNotAppliedOpen(false);
    window.history.pushState({ sheet: "confirmation" }, "");
    setConfirmationSheetOpen(true);
  };

  const handleConfirmPlaceOrder = async () => {
    if (submitLockRef.current || isCompleted) return;

    submitLockRef.current = true;
    setIsSubmitting(true);

    try {
      const storeListResponse = await utils.get.getStoresNew.fetch({
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        // include whatever other params your store list query needs
      });

      console.log("Store List Response:", storeListResponse);

      const stores = storeListResponse.store ?? []; // adjust key based on actual response shape
      const currentStore = stores.find(
        (s) => s.storeId === selectedPickupOutlet?.id,
      );

      if (currentStore?.isBusy === "Y") {
        toast.info(
          "This store currently is in high traffic, please try again later or select other store",
        );
        submitLockRef.current = false;
        setIsSubmitting(false);
        return;
      } else if (!currentStore) {
        submitLockRef.current = false;
        setIsSubmitting(false);
        setIsStoreAvailable(true);
        return;
      }

      const unavailableItems = await checkUnavailableItems();

      if (unavailableItems.length > 0) {
        submitLockRef.current = false;
        setIsSubmitting(false);
        return;
      }

      submitTheOrder();
    } catch (error) {
      console.error("Error during confirm:", error);
      toast.error(translate("ErrorPlacingOrder"));
      submitLockRef.current = false;
      setIsSubmitting(false);
    }
  };

  const isLoading = isCheckingAvailability || isCalculatingTax || isPending;

  const handleLoginClick = () => {
    sessionStorage.setItem("redirectPage", "checkout");
    router.push("/signup");
  };

  const handleWelcomeClose = () => {
    setIsWelcomeOpen(false);
  };

  return (
    <>
      <div className="min-h-screen w-full max-w-md mx-auto bg-gray-100 select-none">
        <div className="flex flex-col min-h-screen">
          <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center">
            <button onClick={handleClose}>
              <ChevronLeft className="h-6 w-6 text-primary" />
            </button>
            <h1 className="flex-1 text-center text-lg font-bold text-primary select-none">
              {translate("Checkout")}
            </h1>
            <div className="w-6" />
          </div>

          <div
            ref={cartScrollRef}
            className="flex-1 overflow-y-auto scrollbar-hide p-4"
          >
            {isLoading && (
              <LoadingAnimation className="fixed inset-0 flex items-center justify-center z-50 translate-x-6" />
            )}
            <div className="bg-primary rounded-2xl border border-gray-200 mb-4 overflow-hidden">
              <div className="px-4 py-4 flex justify-between items-center">
                <div>
                  <p className="text-sm font-bold text-primary-foreground">
                    {translate("OrderDetails")}
                  </p>
                </div>
                <button
                  onClick={() => setIsDateTimePickerOpen(true)}
                  className="flex items-center hover:opacity-80 transition-opacity"
                >
                  {!selectedDateTime ||
                  (new Date(selectedDateTime).toDateString() ===
                    new Date().toDateString() &&
                    new Date(selectedDateTime).getTime() <
                      new Date().getTime()) ? (
                    <span className="font-semibold text-xs border border-tertiary rounded-full px-3 py-1">
                      <span className="text-tertiary">{getSelectedDate()}</span>
                      <span className="text-tertiary-foreground">, NOW</span>
                    </span>
                  ) : (
                    <span className="font-semibold text-xs border border-tertiary rounded-full px-3 py-1">
                      <span className="text-tertiary">{getSelectedDate()}</span>
                      <span className="text-tertiary-foreground">
                        , {getSelectedTime()}
                      </span>
                    </span>
                  )}
                </button>
              </div>
              <div className="px-4 py-4">
                <div className="flex items-center justify-between mb-2">
                  <span className="text-primary-foreground font-semibold text-base">
                    {selectedPickupOutlet?.name ?? translate("SelectOutlet")}
                  </span>
                  <button
                    onClick={openOutletSheet}
                    className="text-tertiary text-sm font-semibold"
                  >
                    {translate("Change")}
                  </button>
                </div>
                <div className="flex items-center gap-2 mb-3">
                  <span
                    className={`text-xs font-semibold px-2 py-0.5 rounded-full ${
                      selectedPickupOutlet?.storeActive === "N"
                        ? "bg-red-100 text-red-800"
                        : selectedPickupOutlet?.isBusy === "Y"
                          ? "bg-tertiary-foreground text-primary-foreground"
                          : selectedPickupOutlet?.isOpen
                            ? "bg-green-100 text-tertiary"
                            : "bg-red-100 text-red-800"
                    }`}
                  >
                    {selectedPickupOutlet?.storeActive === "N"
                      ? "Unavailable"
                      : selectedPickupOutlet?.isBusy === "Y"
                        ? "Busy"
                        : selectedPickupOutlet?.isOpen
                          ? translate("OpenBusiness")
                          : translate("CloseBusiness")}
                  </span>
                  <span className="text-xs text-primary-foreground/50">
                    {selectedPickupOutlet?.hours ?? ""}
                  </span>
                </div>
                <p className="text-xs text-primary-foreground/50 leading-relaxed">
                  {selectedPickupOutlet?.address ?? ""}
                </p>
                <div className="flex items-center gap-2 mt-2">
                  {selectedPickupOutlet?.phone && (
                    <a
                      href={`tel:${selectedPickupOutlet.phone.replace(/\s+/g, "")}`}
                      className="text-xs text-primary-foreground/50 inline-flex items-center gap-1.5 underline underline-offset-2 hover:text-tertiary transition-colors"
                    >
                      <img
                        src={theme.data?.phoneCallIcon}
                        alt="Phone Icon"
                        className="w-4 h-4 object-contain"
                      />
                      <span>{selectedPickupOutlet.phone}</span>
                    </a>
                  )}
                  <span className="bg-secondary-foreground rounded-3xl px-2 py-0.5 text-center text-xs font-semibold text-primary">
                    {displayOrderType}
                  </span>
                </div>
              </div>
            </div>

            <div className="bg-primary rounded-2xl border border-gray-200 overflow-hidden mb-4">
              <div className="px-4 py-4">
                <div className="flex items-center justify-between">
                  <span className="text-primary-foreground font-bold text-sm">
                    {translate("YourBag")}
                  </span>
                  <button
                    onClick={handleClose}
                    className="text-tertiary text-sm font-semibold"
                  >
                    {translate("AddItems")}
                  </button>
                </div>
              </div>

              <div className="border-t border-gray-200"></div>

              {cart.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-8 p-4">
                  <div className="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mb-3">
                    <img
                      src={theme?.data?.pointIcon}
                      className="w-1/2 h-1/2 object-cover"
                      alt="Empty cart"
                    />
                  </div>
                  <p className="text-primary-foreground/50 text-center text-sm">
                    {translate("BagEmpty")}
                  </p>
                  <button
                    onClick={handleClose}
                    className="mt-4 px-6 py-2 rounded-full text-sm font-bold bg-tertiary text-primary"
                  >
                    {translate("BrowseMenu")}
                  </button>
                </div>
              ) : (
                <>
                  <div className="divide-y divide-gray-100">
                    <div className="divide-y divide-gray-100">
                      {voucherCartRows(cart, applicableVouchers).map(
                        ({ item, index, discounted, saving, canAdjustQuantity }) => {
                          const customizationLines: string[] = [];

                          const hasMealData = item.mealData || item.mealName;
                          const mealName =
                            item.mealData?.mealName || item.mealName || "";

                          if (item.bread) customizationLines.push(item.bread);
                          if (item.secondBread)
                            customizationLines.push(item.secondBread);
                          if (item.cheeseOption)
                            customizationLines.push(item.cheeseOption);

                          const toppingQtyByCode: Record<string, number> = {};
                          (item.toppingList ?? item.topping?.toppingList ?? "")
                            .split(",")
                            .filter(Boolean)
                            .forEach((entry) => {
                              const [code, qtyStr] = entry.split(":");
                              if (code)
                                toppingQtyByCode[code.trim()] =
                                  parseInt(qtyStr, 10) || 1;
                            });

                          const codeByName: Record<string, string> = {};
                          const toppingPriceByCode: Record<string, number> = {};
                          [
                            ...(item.topping?.baseToppingList ?? []),
                            ...(item.topping?.additionalToppingList ?? []),
                          ].forEach((topping) => {
                            toppingPriceByCode[topping.ingredientCode] =
                              Number(topping.unitPrice) || 0;
                          });
                          (item.toppingName ?? item.topping?.toppingName ?? "")
                            .split(",")
                            .filter(Boolean)
                            .forEach((entry) => {
                              const idx = entry.indexOf(":");
                              if (idx < 0) return;
                              const code = entry.slice(0, idx).trim();
                              let name = entry.slice(idx + 1).trim();
                              name = name.replace(/\s*x\d+$/i, "");
                              codeByName[name] = code;
                            });

                          const formatWithQty = (name: string) => {
                            const code = codeByName[name];
                            const qty = code
                              ? (toppingQtyByCode[code] ?? 1)
                              : 1;
                            const price = code ? toppingPriceByCode[code] ?? 0 : 0;
                            return `${qty}x ${name}${price > 0 ? ` (+${price.toFixed(2)})` : ""}`;
                          };

                          if (item.vegetables && item.vegetables.length > 0) {
                            item.vegetables.forEach((veg) =>
                              customizationLines.push(formatWithQty(veg)),
                            );
                          }

                          if (item.sauce) customizationLines.push(item.sauce);

                          if (!hasMealData && item.drink) {
                            customizationLines.push(item.drink);
                          }

                          if (
                            !hasMealData &&
                            item.snacks &&
                            item.snacks.length > 0
                          ) {
                            item.snacks.forEach((snack) =>
                              customizationLines.push(snack),
                            );
                          }

                          if (hasMealData) {
                            const mealData = item.mealData || {
                              mealName: item.mealName,
                              mealDrink: item.mealDrink,
                              mealSnackNames: item.mealSnackNames,
                            };
                            if (mealData.mealDrink) {
                              customizationLines.push(mealData.mealDrink);
                            }
                            if (
                              mealData.mealSnackNames &&
                              mealData.mealSnackNames.length > 0
                            ) {
                              mealData.mealSnackNames.forEach((snack) => {
                                customizationLines.push(snack);
                              });
                            }
                          }

                          // fallback stays for items with NO vegetables/bread/etc. at all, but with toppingName present
                          const toppingNameFallbackLines =
                            customizationLines.length === 0 && item.toppingName
                              ? (() => {
                                  const listEntries = (
                                    item.toppingList ??
                                    item.topping?.toppingList ??
                                    ""
                                  )
                                    .split(",")
                                    .filter(Boolean)
                                    .map((entry) => {
                                      const [code, qtyStr] = entry.split(":");
                                      return {
                                        code: code?.trim(),
                                        qty: parseInt(qtyStr, 10) || 1,
                                      };
                                    });

                                  const nameEntries = item.toppingName
                                    .split(",")
                                    .filter(Boolean)
                                    .map((entry) => {
                                      const idx = entry.indexOf(":");
                                      const code =
                                        idx >= 0
                                          ? entry.slice(0, idx).trim()
                                          : "";
                                      let name =
                                        idx >= 0
                                          ? entry.slice(idx + 1).trim()
                                          : entry.trim();
                                      name = name.replace(/\s*x\d+$/i, "");
                                      return { code, name };
                                    });

                                  return listEntries
                                    .map(({ code, qty }) => {
                                      const match = nameEntries.find(
                                        (n) => n.code === code,
                                      );
                                      const name = match?.name ?? code;
                                      const price = code ? toppingPriceByCode[code] ?? 0 : 0;
                                      return `${qty}x ${name}${price > 0 ? ` (+${price.toFixed(2)})` : ""}`;
                                    })
                                    .filter(Boolean);
                                })()
                              : [];

                          const linesToRender =
                            customizationLines.length > 0
                              ? customizationLines
                              : toppingNameFallbackLines;

                          return (
                            <div
                              key={`${item.id}-${discounted ? "voucher" : "regular"}`}
                              className="p-4"
                            >
                              <div className="flex gap-3">
                                <div className="w-16 h-16 rounded-xl bg-gray-100 overflow-hidden flex-shrink-0">
                                  {item.image ? (
                                    <img
                                      src={item.image}
                                      alt={item.name}
                                      className="w-full h-full object-cover"
                                    />
                                  ) : (
                                    <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-tertiary to-tertiary-foreground opacity-30">
                                      <img
                                        src={theme?.data?.pointIcon}
                                        alt="fallback"
                                        className="w-1/2 h-1/2 object-cover"
                                      />
                                    </div>
                                  )}
                                </div>
                                <div className="flex-1 min-w-0">
                                  <div className="flex items-start justify-between gap-2">
                                    <div className="flex-1 min-w-0">
                                      <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <h3 className="font-bold text-primary-foreground text-sm min-w-0 break-words">
                                          {item.name}
                                        </h3>
                                        {discounted && (
                                          <span className="inline-flex items-center gap-1 rounded-full bg-tertiary/10 px-2 py-0.5 text-xs font-bold text-tertiary">
                                            {theme?.data?.voucherIcon && (
                                              <svg aria-hidden="true" className="h-3.5 w-3.5 shrink-0 text-tertiary" viewBox="0 0 24 24">
                                                <defs><filter id={`checkout-voucher-icon-${index}`} colorInterpolationFilters="sRGB"><feFlood floodColor="currentColor" /><feComposite in2="SourceAlpha" operator="in" /></filter></defs>
                                                <image href={theme.data.voucherIcon} width="24" height="24" preserveAspectRatio="xMidYMid meet" filter={`url(#checkout-voucher-icon-${index})`} />
                                              </svg>
                                            )}
                                            Applied
                                          </span>
                                        )}
                                      </div>
                                      {/* Display selected combom meal */}
                                      {hasMealData && mealName && (
                                        <span className="inline-block mt-0.5 text-[10px] font-semibold text-tertiary bg-tertiary/10 px-2 py-0.5 rounded-full">
                                          {mealName}
                                        </span>
                                      )}
                                    </div>
                                    <div className="flex items-center gap-4 flex-shrink-0">
                                      <button
                                        onClick={() => {
                                          if (
                                            item.quantity !==
                                            cart[index].quantity
                                          ) {
                                            const remainderId = `${Date.now()}-${Math.random().toString(36).substring(2, 11)}`;
                                            const remainingQuantity =
                                              cart[index].quantity -
                                              item.quantity;
                                            setCart((previous) =>
                                              previous.flatMap((row) =>
                                                row.id !== item.id
                                                  ? [row]
                                                  : [
                                                      {
                                                        ...row,
                                                        quantity: item.quantity,
                                                      },
                                                      {
                                                        ...row,
                                                        id: remainderId,
                                                        quantity:
                                                          remainingQuantity,
                                                      },
                                                    ],
                                              ),
                                            );
                                            setItemPackaging((previous) =>
                                              previous.flatMap((pkg) =>
                                                pkg.id !== item.id
                                                  ? [pkg]
                                                  : [
                                                      {
                                                        ...pkg,
                                                        quantity: item.quantity,
                                                      },
                                                      {
                                                        ...pkg,
                                                        id: remainderId,
                                                        quantity:
                                                          remainingQuantity,
                                                      },
                                                    ],
                                              ),
                                            );
                                          }
                                          router.push(
                                            `/menudetail?item=${item.productCode}&edit=true&editId=${item.id}`,
                                          );
                                        }}
                                        className="text-tertiary text-xs font-semibold primaryspace-nowrap"
                                      >
                                        {translate("Edit")}
                                      </button>
                                      <button
                                        onClick={() =>
                                          handleRemove(index, item.quantity)
                                        }
                                        className="text-red-500 text-xs primaryspace-nowrap"
                                      >
                                        {translate("Remove")}
                                      </button>
                                    </div>
                                  </div>
                                  <div className="space-y-0.5 mt-1">
                                    {linesToRender.map((line, lineIndex) => (
                                      <p
                                        key={lineIndex}
                                        className="text-xs text-primary-foreground/50 break-words"
                                      >
                                        - {line}
                                      </p>
                                    ))}
                                    {item.remarks && (
                                      <p className="text-xs text-primary-foreground/50 italic break-words">
                                        {translate("Note")}: {item.remarks}
                                      </p>
                                    )}
                                  </div>
                                  <div className="mt-2 flex flex-col items-stretch gap-2">
                                    <div className="flex w-full flex-wrap items-center gap-x-2 gap-y-1">
                                      {discounted && saving > 0 ? (
                                        <span className="text-sm">
                                          <span className="mr-2 text-primary-foreground/50 line-through">
                                            {theme?.data?.currency}{" "}
                                            {(item.fullPrice ?? item.price ?? 0).toFixed(2)}
                                          </span>
                                          {(Math.max(0, (item.fullPrice ?? item.price ?? 0) - (item.toppingPrice ?? 0) - saving) + (item.toppingPrice ?? 0) > 0 || (item.toppingPrice ?? 0) <= 0) && (
                                            <span className="font-bold text-tertiary">
                                              {theme?.data?.currency}{" "}
                                              {(Math.max(0, (item.fullPrice ?? item.price ?? 0) - (item.toppingPrice ?? 0) - saving) + (item.toppingPrice ?? 0)).toFixed(2)}
                                            </span>
                                          )}
                                        </span>
                                      ) : discounted && isCalculatingTax ? (
                                        <></>
                                      ) : item.campaign?.overridePrice &&
                                        hasCampaignVoucher === true ? (
                                        <>
                                          {theme?.data?.currency}
                                          <span className="line-through font-bold text-primary-foreground text-sm">
                                            {(
                                              (item.price ?? 0) +
                                              (item.mealPrice ?? 0) +
                                              (item.toppingPrice ?? 0) +
                                              (item.mealToppingPrice ?? 0)
                                            ).toFixed(2)}
                                          </span>
                                          <span className="font-normal text-primary-foreground">
                                            {(
                                              item.campaign.overridePrice +
                                              (item.mealPrice ?? 0) +
                                              (item.toppingPrice ?? 0) +
                                              (item.mealToppingPrice ?? 0)
                                            ).toFixed(2)}
                                          </span>
                                        </>
                                      ) : (
                                        <span className="font-bold text-primary-foreground text-sm">
                                          {theme?.data?.currency}{" "}
                                          {(
                                            item.fullPrice ??
                                            item.price ??
                                            0
                                          ).toFixed(2)}
                                        </span>
                                      )}
                                    </div>
                                    {canAdjustQuantity && (
                                      <div className="flex h-9 self-end items-center gap-3 rounded-xl border border-primary-foreground/20 bg-[#f4f4f4] px-3">
                                        <button
                                          aria-label={`Decrease ${item.name}`}
                                          disabled={item.quantity <= 1}
                                          onClick={() =>
                                            handleQuantityDecrease(
                                              item.id,
                                              cart[index].quantity,
                                              item?.campaign?.id ?? 0,
                                            )
                                          }
                                          className="text-primary-foreground disabled:cursor-not-allowed disabled:text-gray-300 disabled:opacity-100"
                                        >
                                          <Minus className="h-4 w-4" />
                                        </button>
                                        <span className="min-w-3 text-center text-sm font-bold text-primary-foreground">
                                          {item.quantity}
                                        </span>
                                        <button
                                          aria-label={`Increase ${item.name}`}
                                          onClick={() =>
                                            handleQuantityIncrease(
                                              item.id,
                                              cart[index].quantity,
                                              item?.campaign?.id ?? 0,
                                            )
                                          }
                                          className="text-primary-foreground"
                                        >
                                          <Plus className="h-4 w-4" />
                                        </button>
                                      </div>
                                    )}
                                  </div>
                                </div>
                              </div>
                            </div>
                          );
                        },
                      )}
                    </div>
                  </div>
                  <div className="border-t border-gray-200"></div>
                  <div className="px-4 py-4">
                    <div className="flex items-center gap-2">
                      <img
                        src={theme?.data?.pointIcon}
                        alt="points"
                        className="w-4 h-4"
                      />
                      <p className="text-primary-foreground/60 text-sm">
                        {translate("YouWillReceive")}{" "}
                        <span className="text-tertiary font-semibold">
                          {taxData?.pointEarned} {translate("SubwayPoints")}
                        </span>{" "}
                        {translate("OnThisOrder")}!
                      </p>
                    </div>
                  </div>
                </>
              )}
            </div>

            <div className="bg-primary rounded-2xl border border-gray-200 overflow-hidden mb-4">
              <button
                onClick={openRewardsSheet}
                className="w-full flex items-center gap-3 p-3"
                style={{ minHeight: "68px" }}
              >
                <div className="w-12 h-12 rounded-xl bg-gray-100 overflow-hidden flex items-center justify-center">
                  <img
                    src={theme?.data?.pointIcon}
                    alt="rewards"
                    className="w-1/2 h-1/2 object-cover"
                  />
                </div>

                <div className="flex-1 text-left">
                  <span className="text-primary-foreground font-bold text-sm block">
                    {translate("Rewards")}
                  </span>
                  <span className="text-tertiary font-medium text-sm block">
                    {selectedVouchers &&
                    selectedVouchers.filter(
                      (voucher) => voucher.isCampaign !== true,
                    ).length > 0
                      ? selectedVouchers
                          .filter((voucher) => voucher.isCampaign !== true)
                          .map((voucher) => voucher.itemName)
                          .join(", ")
                      : `${availableVoucherCount} available ${translate("Vouchers")}`}{" "}
                  </span>
                  {invalidNonCampaignVoucherEntries.length > 0 && (
                    <p className="mt-1 text-xs font-medium text-red-500">
                      {invalidNonCampaignVoucherEntries.some(
                        ({ failure }) => failure === "minimum-spend",
                      )
                        ? "Voucher not applied. Add more items to use it."
                        : "Voucher not applied. Add eligible items to use it."}
                    </p>
                  )}
                </div>
                {selectedVouchers &&
                  selectedVouchers.filter(
                    (voucher) => voucher.isCampaign !== true,
                  ).length > 0 && (
                    <div className="bg-tertiary text-sm rounded-full flex items-center justify-center w-6 h-6 text-primary">
                      {
                        selectedVouchers.filter(
                          (voucher) => voucher.isCampaign !== true,
                        ).length
                      }
                    </div>
                  )}
                <ChevronRight className="h-4 w-4 text-primary-foreground flex-shrink-0" />
              </button>
            </div>

            <div className="overflow-hidden mb-4">
              <div className="px-4 py-2">
                <h3 className="text-lg font-bold text-primary-foreground mb-3">
                  {translate("PaymentDetails")}
                </h3>
                <div className="space-y-2">
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-primary-foreground/60">
                      {translate("Amount")}
                    </span>
                    <span className="text-sm text-primary-foreground">
                      {theme.data?.currency}{" "}
                      {taxData?.subTotalBeforeDiscount ?? "0.00"}
                    </span>
                  </div>
                  {(() => {
                    console.log(
                      "discountAmount value:",
                      discountAmount,
                      "type:",
                      typeof discountAmount,
                    );
                    console.log("voucherDiscount:", voucherDiscount);
                    console.log("isCalculatingTax:", isCalculatingTax);
                    return null;
                  })()}
                  {!isCalculatingTax &&
                    voucherDiscount > 0 &&
                    discountAmount &&
                    discountAmount != "0.00" && (
                      <div className="flex justify-between text-sm text-tertiary font-bold">
                        <span>{translate("Discount")}</span>
                        <span>
                          - {theme.data?.currency} {discountAmount ?? "0.00"}
                        </span>
                      </div>
                    )}
                  {/* {!isCalculatingTax &&
                  selectedVouchers?.some(
                    (voucher) =>
                      voucher.menuGroup === "DISCOUNT" &&
                      voucher.isCampaign === true,
                  ) &&
                  voucherDiscount > 0 && (
                    <div className="flex justify-between text-sm text-tertiary font-bold">
                      <span>{translate("Discount")}</span>
                      <span>
                        - {theme.data?.currency} {discountAmount ?? "0.00"}
                      </span>
                    </div>
                  )} */}
                  <div className="flex justify-between items-center border-t border-gray-200 pt-2">
                    <span className="text-sm text-primary-foreground/60">
                      {translate("Subtotal")}
                    </span>
                    <span className="text-sm text-primary-foreground">
                      {theme.data?.currency} {taxData?.subTotal ?? "0.00"}
                    </span>
                  </div>
                  {selectedPickupOutlet &&
                    (selectedPickupOutlet.tax1 ?? 0) > 0 && (
                      <div className="flex justify-between items-center">
                        {selectedPickupOutlet &&
                          selectedPickupOutlet?.tax1Applicable === "Y" && (
                            <span className="text-sm text-primary-foreground/60">
                              {translate("ServiceTax")} (
                              {selectedPickupOutlet.tax1}%)
                            </span>
                          )}
                        {selectedPickupOutlet &&
                          selectedPickupOutlet?.tax1Applicable === "Y" && (
                            <span className="text-sm text-primary-foreground">
                              {theme.data?.currency} {taxData?.tax1 ?? "0.00"}
                            </span>
                          )}
                      </div>
                    )}

                  {roundingAdjustment !== "N" && (
                    <div className="flex justify-between items-center">
                      <span className="text-sm text-primary-foreground/60">
                        {translate("RoundingAdjustment")}
                      </span>
                      <span className="text-sm text-primary-foreground">
                        {Number(taxData?.roundingAdjustment ?? 0) < 0
                          ? `- ${theme.data?.currency} ${Math.abs(
                              Number(taxData?.roundingAdjustment ?? 0),
                            ).toFixed(2)}`
                          : `${theme.data?.currency} ${Number(
                              taxData?.roundingAdjustment ?? 0,
                            ).toFixed(2)}`}
                      </span>
                    </div>
                  )}

                  {!isCalculatingTax &&
                    applicableVouchers.some(
                      (voucher) =>
                        voucher.menuGroup === "VOUCHER" && !voucher.isCampaign,
                    ) &&
                    voucherDiscount > 0 &&
                    cashAmount != "0.00" && (
                      <div className="flex justify-between text-sm text-tertiary font-bold">
                        <span>{translate("Cash")}</span>
                        <span>
                          - {theme.data?.currency} {cashAmount ?? "0.00"}
                        </span>
                      </div>
                    )}
                  <div className="flex justify-between items-center pt-2 border-t border-gray-200">
                    <span className="text-base font-bold text-primary-foreground">
                      {translate("GrandTotal")}
                    </span>
                    <span className="font-bold text-primary-foreground">
                      {theme.data?.currency} {taxData?.grandTotal ?? "0.00"}
                    </span>
                  </div>
                  <div className="flex justify-between items-center pt-1">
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
                    <span className="text-sm font-bold text-tertiary">
                      {totalPointsEarn ?? 0} {translate("Points")}
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {cart.length > 0 && (
            <div className="sticky bottom-0 flex-shrink-0 p-4 border-t border-gray-100 bg-primary shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)]">
              <div className="px-2 pb-2">
                <div className="flex items-center justify-between mb-2">
                  <span className="text-base font-bold text-primary-foreground">
                    {translate("GrandTotal")}
                  </span>
                  <span className="font-bold text-primary-foreground">
                    {theme.data?.currency} {taxData?.grandTotal ?? "0.00"}
                  </span>
                </div>
                <div className="flex items-center justify-between mb-3">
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
                  <span className="text-sm font-bold text-tertiary">
                    {totalPointsEarn} points
                  </span>
                </div>
                <div className="flex justify-between mb-3">
                  <div className="flex mr-2">
                    <img
                      src="/images/RedInfoIcon.svg"
                      alt="redInfoIcon"
                      className="w-[21px] h-[21px]"
                    />
                  </div>
                  <span className="text-xs font-normal text-[#DC2626] mt-[2px]">
                    {translate("CancellationNote")}
                  </span>
                </div>
              </div>
              <div className="px-4 pb-4">
                <Button
                  variant="default"
                  className="w-full py-7 rounded-full font-bold text-primary-foreground text-base flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md disabled:opacity-50 disabled:cursor-not-allowed"
                  onClick={() =>
                    authCookies ? handlePayNow() : handleLoginClick()
                  }
                  disabled={
                    isSubmitting ||
                    isPending ||
                    isOutletClosed ||
                    isLoading ||
                    isBusy
                  }
                >
                  {!account
                    ? "Sign in to order and start earning rewards"
                    : isSubmitting || isPending
                      ? translate("Processing")
                      : translate("PayNow")}
                </Button>
              </div>
            </div>
          )}
        </div>
      </div>
      <OutletSheet
        isOpen={isOutletSheetOpen}
        onClose={() => setIsOutletSheetOpen(false)}
        title="Find a Subway"
      />
      <RewardsSheet
        isOpen={isRewardsSheetOpen}
        onClose={() => setIsRewardsSheetOpen(false)}
        subtotal={Number(taxData?.subTotal ?? "")}
        onAvailableVoucherCount={setAvailableVoucherCount}
      />
      <QuantityLimitSheet
        isOpen={isLimitSheetOpen}
        onClose={handleLimitSheetClose}
      />
      <ItemUnavailableSheet
        isOpen={itemUnavailableSheetOpen}
        onClose={handleItemUnavailableSheetClose}
        itemUnavailable={itemUnavailable}
        isBusy={isRefreshingPrices || isCheckingAvailability}
        onItemsRemoved={(ids) =>
          ids.forEach((id) => removedUnavailableIdsRef.current.add(id))
        }
        onEditItem={(productCode, cartItemId) => {
          setItemUnavailableSheetOpen(false);
          router.push(
            `/menudetail?item=${productCode}&edit=true&editId=${cartItemId}`,
          );
        }}
      />
      <DateTimePicker
        isOpen={isDateTimePickerOpen}
        onClose={() => setIsDateTimePickerOpen(false)}
        selectedDate={getSelectedDate()}
        selectedTime={getSelectedTime()}
      />
      <WelcomeSheet isOpen={isWelcomeOpen} onClose={handleWelcomeClose} />
      <Dialog
        open={isVoucherCannotApplyOpen}
        onOpenChange={setIsVoucherCannotApplyOpen}
      >
        <DialogContent className="max-w-xs rounded-[32px] bg-primary p-6">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/GreenExclamationMark.svg"
                className="mx-auto h-36 w-36"
                alt="Voucher cannot be applied"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="mx-auto text-center text-xl font-bold text-primary-foreground">
            Voucher Cannot Be Applied
          </div>
          <p className="mx-auto mt-2 px-4 text-center text-sm text-primary-foreground">
            {invalidVoucherEntries[0]?.failure === "minimum-spend"
              ? "Your order doesn't meet the minimum spend requirement for this voucher. Add more items to your order to use it."
              : "Your order doesn't meet the eligible item requirements for this voucher. Add eligible items to your order to use it."}
          </p>
          <Button
            className="mt-4 h-12 w-full rounded-full"
            onClick={() => setIsVoucherCannotApplyOpen(false)}
          >
            OK
          </Button>
        </DialogContent>
      </Dialog>

      <Dialog
        open={isVoucherNotAppliedOpen}
        onOpenChange={setIsVoucherNotAppliedOpen}
      >
        <DialogContent className="max-w-xs rounded-[32px] bg-primary p-6">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/GreenExclamationMark.svg"
                className="mx-auto h-36 w-36"
                alt="Voucher not applied"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="mx-auto text-center text-xl font-bold text-primary-foreground">
            Voucher Not Applied
          </div>
          <p className="mx-auto mt-2 px-4 text-center text-sm text-primary-foreground">
            {invalidVoucherEntries[0]?.failure === "minimum-spend"
              ? "Your order doesn't meet the minimum spend requirement for this voucher. You can add more items or continue without the discount."
              : "Your order doesn't meet the eligible item requirements for this voucher. You can add eligible items or continue without the discount."}
          </p>
          <Button
            className="mt-4 h-12 w-full rounded-full"
            onClick={handlePayWithoutVoucher}
          >
            Pay Without Voucher
          </Button>
          <button
            type="button"
            className="mx-auto text-sm font-medium text-primary-foreground underline underline-offset-2"
            onClick={() => setIsVoucherNotAppliedOpen(false)}
          >
            Stay on Checkout
          </button>
        </DialogContent>
      </Dialog>
      {isTimeWarningOpen && (
        <div className="fixed inset-0 z-[80] flex items-center justify-center">
          <div
            className="fixed inset-0 bg-black/60"
            onClick={() => setIsTimeWarningOpen(false)}
          />
          <div className="relative bg-primary rounded-2xl p-6 mx-4 max-w-sm w-full shadow-xl z-10">
            <h3 className="text-lg font-bold text-primary-foreground mb-2">
              {translate("SelectedTimePassed")}
            </h3>
            <p className="text-sm text-primary-foreground/60 mb-6">
              {translate("SelectNewTime")}
            </p>
            <div className="flex gap-3">
              <button
                onClick={() => {
                  setIsTimeWarningOpen(false);
                  setIsDateTimePickerOpen(true);
                }}
                className="flex-1 py-3 rounded-full border-2 border-gray-300 text-primary-foreground font-semibold text-sm"
              >
                {translate("Reselect")}
              </button>
              <button
                onClick={() => handleConfirmPlaceOrder()}
                className="flex-1 py-3 rounded-full bg-tertiary text-primary font-bold text-sm"
              >
                {translate("OrderNow")}
              </button>
            </div>
          </div>
        </div>
      )}

      {(isSubmitting || isPending) && (
        <div className="fixed inset-0 z-[100] flex flex-col items-center justify-center gap-4 bg-black/40">
          <LoadingAnimation />
        </div>
      )}

      <Sheet
        open={confirmationSheetOpen}
        onOpenChange={(open) => {
          if (!open) {
            setConfirmationSheetOpen(false);
          }
        }}
      >
        <SheetContent
          side="bottom"
          className="w-full h-[560px] max-h-[75vh] max-w-[450px] mx-auto bg-primary rounded-t-[32px] px-6 pt-8 pb-6 flex flex-col select-none"
          style={{
            border: "none",
            boxShadow: "0 -10px 30px rgba(0, 0, 0, 0.15)",
          }}
        >
          <div className="flex flex-col items-center h-full">
            <button
              onClick={() => setConfirmationSheetOpen(false)}
              className="absolute top-4 right-4 p-2 hover:bg-gray-100 rounded-full transition-colors z-10"
            >
              <X className="w-5 h-5 text-gray-500" />
            </button>

            <div className="flex flex-col items-center justify-center flex-1 w-full py-2">
              <img
                src="/images/map.svg"
                alt="Map"
                className="w-40 h-32 object-contain mb-3"
              />

              <h2 className="text-xl font-bold text-primary-foreground text-center mb-3">
                Confirm your {displayOrderType} store
              </h2>

              <div
                className={`w-[325px] min-h-[89px] border border-tertiary rounded-xl px-4 py-3 flex flex-col transition-all duration-300 cursor-pointer hover:border-tertiary/70 ${
                  isAddressExpanded ? "h-auto" : ""
                }`}
                onClick={() => setIsAddressExpanded(!isAddressExpanded)}
              >
                <div className="flex flex-col w-full pointer-events-none">
                  <div className="flex items-start justify-between w-full gap-2">
                    <p className="text-lg font-bold text-primary-foreground flex-1 break-words">
                      {selectedPickupOutlet?.name}
                    </p>
                    {selectedPickupOutlet?.distance && (
                      <span className="bg-tertiary/20 text-primary-foreground text-xs font-semibold px-2 py-0.5 rounded-full whitespace-nowrap flex-shrink-0 mt-0.5">
                        {selectedPickupOutlet.distance}
                      </span>
                    )}
                  </div>
                </div>

                <div className="flex flex-col w-full mt-1 pointer-events-none">
                  <p
                    className={`text-sm text-primary-foreground text-left leading-relaxed ${
                      isAddressExpanded ? "" : "line-clamp-1"
                    }`}
                  >
                    {selectedPickupOutlet?.address}
                  </p>
                </div>
              </div>
            </div>

            <div className="w-full space-y-3 mt-auto pb-1">
              <Button
                className="w-full py-6 rounded-full bg-tertiary-foreground text-primary-foreground font-bold text-xl hover:bg-tertiary-foreground/90 transition-colors shadow-sm"
                onClick={handleConfirmPlaceOrder}
                disabled={isSubmitting || isPending}
              >
                {isSubmitting || isPending
                  ? translate("Processing")
                  : "Confirm and Pay"}
              </Button>

              <button
                onClick={() => {
                  setConfirmationSheetOpen(false);
                  setIsOutletSheetOpen(true);
                  window.history.pushState({ sheet: "selectOutlet" }, "");
                }}
                className="w-full text-center text-primary-foreground text-base font-medium hover:text-primary-foreground/60 transition-colors underline underline-offset-2"
              >
                Switching Stores
              </button>
            </div>
          </div>
        </SheetContent>
      </Sheet>

      <Dialog
        open={isSotdRemovedDialogOpen}
        onOpenChange={setIsSotdRemovedDialogOpen}
      >
        <DialogContent className="max-w-xs bg-primary rounded-[32px] p-6">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/GreenExclamationMark.svg"
                className="w-36 h-w-36 mx-auto"
                alt="SOTD removed"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary-foreground mx-auto text-center font-bold text-xl">
            Everyday Subsaver removed
          </div>
          <div className="text-primary-foreground mx-auto text-center text-sm mt-2 px-4">
            Your Everyday Subsaver has been removed as a voucher has been
            applied to your order.
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              variant="default"
              className="w-full h-12 rounded-full"
              onClick={() => setIsSotdRemovedDialogOpen(false)}
            >
              Okay
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog
        open={pendingBundleRemoval !== null}
        onOpenChange={(open) => {
          if (!open) cancelBundleRemoval();
        }}
      >
        <DialogContent className="max-w-xs bg-primary rounded-[32px] p-6 select-none">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/ErrorExclamationMark.svg"
                className="w-auto h-auto mx-auto"
                alt="Update Voucher"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
            Update Voucher?
          </div>
          <div className="text-primary-foreground mx-auto text-center text-sm mt-1 px-2">
            Your{" "}
            {pendingBundleRemoval?.itemName || "bundle voucher"} selection will
            be taken out of your bag.
          </div>
          <Button
            variant="default"
            className="mt-4 w-full h-12 rounded-full font-bold transition-all duration-150 hover:scale-[1.02] hover:shadow-md active:scale-95"
            onClick={confirmBundleRemoval}
          >
            Continue
          </Button>
          <button
            onClick={cancelBundleRemoval}
            className="mx-auto mt-1 text-sm font-semibold text-primary-foreground underline underline-offset-2 transition-opacity duration-150 hover:opacity-60"
          >
            Cancel
          </button>
        </DialogContent>
      </Dialog>

      <Dialog open={isStoreAvailable} onOpenChange={setIsStoreAvailable}>
        <DialogContent className="max-w-xs bg-primary rounded-[32px]">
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
            <div>{selectedPickupOutlet?.name ?? ""}</div>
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

"use client";

import {
  useContext,
  useEffect,
  useState,
  useCallback,
  useRef,
  useMemo,
} from "react";
import { cn } from "@/lib/utils";
import { ChevronLeft, Plus, ChevronRight, Minus } from "lucide-react";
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
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import OutletSheet from "@/app/home/SelectOutletSheet";
import React from "react";

interface CartSheetProps {
  isOpen: boolean;
  onClose: () => void;
}

type CartItem = {
  productCode: string;
  price: number;
  quantity?: number;
  campaign?: unknown;
};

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
};

const MAX_QUANTITY = 20;

export default function CartSheet({ isOpen, onClose }: CartSheetProps) {
  const router = useRouter();
  const [isClosing, setIsClosing] = useState(false);
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const [isRewardsSheetOpen, setIsRewardsSheetOpen] = useState(false);
  const [availableVoucherCount, setAvailableVoucherCount] = useState(0);
  const [isRewardsClosing, setIsRewardsClosing] = useState(false);
  const [isLimitSheetOpen, setIsLimitSheetOpen] = useState(false);
  const [itemUnavailableSheetOpen, setItemUnavailableSheetOpen] =
    useState(false);
  const [confirmationDialogOpen, setConfirmationDialogOpen] = useState(false);
  const [isDateTimePickerOpen, setIsDateTimePickerOpen] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isWaiting, setIsWaiting] = useState(false);
  const [isTimeWarningOpen, setIsTimeWarningOpen] = useState(false);
  const theme = useContext(ThemeContext);

  const closingRef = useRef(false);
  const closeTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const rewardsTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const hasPushedCartStateRef = useRef(false);
  const [taxData, setTaxData] = useState<TaxCalculationResponse | null>(null);
  const [discountAmount, setDiscountAmount] = useState("");
  const [cashAmount, setCashAmount] = useState("");
  const { translate } = useTranslation();
  const [isCompleted, setIsCompleted] = useState(false);
  const [itemUnavailable, setItemUnavailable] = useState<ItemUnavailable[]>([]);
  const [isCheckingAvailability, setIsCheckingAvailability] = useState(false);
  const [isStoreAvailable, setIsStoreAvailable] = useState(false);
  const [roundingAdjustment, setRoundingAdjustment] = useState("");

  // instant lock (prevents double click BEFORE React updates)
  const submitLockRef = useRef(false);
  const cartScrollRef = useRef<HTMLDivElement>(null);
  const pathname = usePathname();

  const utils = api.useUtils();
  const pricesRecalculatedForStoreRef = useRef<string | null>(null);
  const changeButtonRef = useRef<HTMLButtonElement>(null);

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
    startPaymentTimer,
    mealDataForOrder,
    setMealDataForOrder,
  } = useAppContext();

  const isBusy = selectedPickupOutlet?.isBusy === "Y" ? true : false;

  // Recalculate cart item prices when storeId changes
  useEffect(() => {
    if (!storeId || cart.length === 0) return;

    const uniqueProductCodes = [
      ...new Set(cart.map((item) => item.productCode).filter(Boolean)),
    ] as string[];
    if (uniqueProductCodes.length === 0) return;

    let cancelled = false;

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
        quantity: number; // 👈 NEW — needed to rebuild applyQuantity when re-adding a voucher
      };

      const updatedPriceByProductCode: Record<string, PriceInfo> = {};

      // 3️⃣ build newCart using the FRESH base price (falls back to old price if not found)
      const newCart = cart.map((item) => {
        if (!item.productCode) return item;

        const latestProduct = productByCode.get(item.productCode);
        const freshPrice = latestProduct?.price ?? item.price;

        const data = toppingDataMap[item.productCode];
        let newToppingPrice = item.toppingPrice ?? 0;

        const toppingsArr = (data as { toppings?: unknown[] })?.toppings;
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

          for (const entry of entries) {
            const [ingredientCode, qtyStr] = entry.split(":");
            if (!ingredientCode) continue;
            const qty = parseInt(qtyStr || "1", 10);

            const topping = (
              toppingsArr as {
                ingredientCode?: string;
                unitPrice?: number;
                isBlocked?: boolean;
                availableStatus?: string;
              }[]
            ).find((t) => t.ingredientCode === ingredientCode);
            if (topping) {
              const isBlocked =
                topping.isBlocked === true ||
                topping.availableStatus === "N" ||
                topping.availableStatus === "Inactive";
              if (!isBlocked) {
                newToppingPrice += (topping.unitPrice ?? 0) * qty;
              }
            }
          }
        }

        const newFullPrice =
          Math.round(
            (freshPrice +
              (item.mealPrice ?? 0) +
              newToppingPrice +
              (item.mealToppingPrice ?? 0)) *
              100,
          ) / 100;

        const lastestCampaign = latestProduct?.campaign;

        updatedPriceByProductCode[item.productCode] = {
          price: freshPrice,
          overridePrice: lastestCampaign?.overridePrice,
          hasCampaign: !!lastestCampaign,
          campaign: lastestCampaign,
          quantity: item.quantity ?? 0,
        };

        return {
          ...item,
          price: freshPrice,
          toppingPrice: newToppingPrice,
          fullPrice: newFullPrice,
          topping: {
            ...(item.topping ?? ({} as Record<string, unknown>)),
            toppingPrice: newToppingPrice,
          },
          campaign: lastestCampaign,
        } as MenuItemProps;
      });

      if (cancelled) return;

      pricesRecalculatedForStoreRef.current = storeId;

      // 4️⃣ commit cart FIRST
      setCart(newCart);

      // 5️⃣ Compute everything SYNCHRONOUSLY using the current selectedVouchers value directly
      const referenceDate = selectedDateTime
        ? new Date(selectedDateTime)
        : new Date();

      const currentVouchers = selectedVouchers ?? [];

      let expiredVoucherRemoved = false;
      let storeInvalidVoucherRemoved = false;
      let campaignInvalidVoucherRemoved = false;
      let campaignVoucherAdded = false; // 👈 NEW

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

      // remove campaign-driven vouchers whose matched product(s) lost their campaign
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

      // 👇 NEW — auto-add a campaign voucher for any cart item that NOW has a campaign
      // but doesn't already have a matching voucher in the list
      const newlyAddedVouchers: typeof afterCampaignFilter = [];

      const hasBuyOneFreeOneVoucher = currentVouchers.some(
        (voucher) => voucher.isBuyOneGetOne === true,
      );

      if (!hasBuyOneFreeOneVoucher) {
        Object.entries(updatedPriceByProductCode).forEach(
          ([productCode, info]) => {
            if (!info.hasCampaign || !info.campaign) return;

            const alreadyHasVoucher = afterCampaignFilter.some(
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
              voucherCode: "",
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

      // 👇 toasts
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

      if (campaignVoucherAdded && !cancelled) {
        toast.info("A promotion has been applied to your order");
      }

      const withNewVouchers = [...afterCampaignFilter, ...newlyAddedVouchers];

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
    })().catch((err) => {
      console.error("Error refreshing cart prices on store switch:", err);
    });

    return () => {
      cancelled = true;
    };
  }, [storeId, orderType, selectedDateTime, isOpen]);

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
        toast.success("Order placed successfully!");

        window.dispatchEvent(new CustomEvent("orderSubmitting"));

        clearSessionStorage();

        if (data.result?.url) {
          resetAllAppContext();
          sessionStorage.setItem("sessionId", data.result.sessionID);
          // Insert the order confirmation page into the browser history before
          // redirecting to the payment gateway.
          if (data.result.sessionID) {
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
            startPaymentTimer(data.result.sessionID);
          }
          router.push("/orders");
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

  const { mutate: calculateOrderTax, isPending: isCalculatingTax } =
    api.post.calculateOrderTax.useMutation({
      onSuccess: async (data) => {
        if (data.response === "OK") {
          await refetchPointData();
          setTaxData(data.result);
          setSubTotal(Number(data.result.subTotal));
          setRoundingAdjustment(data.result.roundingApplicable);

          if (
            data.result.voucher !== "0.00" &&
            data.result.discount !== "0.00"
          ) {
            setCashAmount(data.result.voucher);
            setDiscountAmount(data.result.discount);
            setVoucherDiscount(Number(data.result.voucher));
          } else if (
            data.result.voucher !== "0.00" &&
            data.result.discount === "0.00"
          ) {
            setCashAmount(data.result.voucher);
            setVoucherDiscount(Number(data.result.voucher));
          } else if (
            data.result.voucher === "0.00" &&
            data.result.discount !== "0.00"
          ) {
            setDiscountAmount(data.result.discount);
            setVoucherDiscount(Number(data.result.discount));
          }

          const subTotalBeforeDiscount = Number(
            data.result.subTotalBeforeDiscount,
          );

          if (subTotalBeforeDiscount > 0) {
            setSelectedVouchers((prev) => {
              if (!prev) return prev;

              const filtered = prev.filter((v) => {
                const minSpend = Number(v.minSpendingAmount) || 0;
                return subTotalBeforeDiscount >= minSpend;
              });

              if (filtered.length === prev.length) {
                return prev;
              }

              return filtered;
            });
          }

          const discountItems = data.result.discountItems;

          setSelectedVouchers((prevVouchers) =>
            prevVouchers
              ? prevVouchers.map((voucher) => {
                  const matchedDiscount = discountItems.find(
                    (item) =>
                      item.rewardId === (voucher.promoCode || voucher.itemID) &&
                      voucher.isCampaign !== true,
                  );

                  if (matchedDiscount) {
                    return {
                      ...voucher,
                      discountAmount:
                        Number(matchedDiscount.discountApplied) || 0,
                    };
                  }

                  return voucher;
                })
              : prevVouchers,
          );

          setIsWaiting(false);
        } else {
          setDiscountAmount(data.result.discount);
          setIsWaiting(false);
        }
      },

      onError: (error) => {
        console.error("Error calculating order:", error);
        toast.error(translate("ErrorCalculatingOrder"));
        setIsWaiting(false);
      },
    });

  const totalPointsEarn = Math.floor(
    (tierData?.configConversionRate ?? 1) *
      (taxData?.pointEarned ?? 0) *
      (pointData?.pointSystemConfig?.conversionRate ?? 1),
  );

  const selectedVoucherIds = useMemo(
    () =>
      selectedVouchers
        ?.map((v) => v.promoCode || v.itemID)
        .sort()
        .join(","),
    [selectedVouchers],
  );

  const hasBuyOneFreeOneVoucher = useMemo(
    () =>
      (selectedVouchers ?? []).some(
        (voucher) => voucher.isBuyOneGetOne === true,
      ),
    [selectedVouchers],
  );

  useEffect(() => {
    setDiscountAmount("");
    setVoucherDiscount(0);
    // calculateAll();
  }, [cart, selectedVoucherIds]);

  useEffect(() => {
    return () => {
      if (closeTimeoutRef.current) {
        clearTimeout(closeTimeoutRef.current);
      }
      if (rewardsTimeoutRef.current) {
        clearTimeout(rewardsTimeoutRef.current);
      }
    };
  }, []);

  useEffect(() => {
    if (!selectedVouchers) return;

    const bogoVouchers = selectedVouchers.filter(
      (voucher) => voucher.isBuyOneGetOne === true,
    );

    if (bogoVouchers.length === 0) return;

    const updated = selectedVouchers.map((voucher) => {
      if (voucher.isBuyOneGetOne !== true) return voucher;

      const matchingItems = cart.filter((item) =>
        voucher.menuItemCodes?.includes(item.productCode),
      );

      if (matchingItems.length === 0) return voucher;

      if (voucher.isLowestPrice) {
        const totalMatchingQty = matchingItems.reduce(
          (sum, item) => sum + (item.quantity ?? 0),
          0,
        );

        // Not enough matching quantity for a BOGO pair — leave codes as-is
        // (removal, if required, should be handled by your quantity-check logic elsewhere)
        if (totalMatchingQty < 2) return voucher;

        // Exclude campaign items from being selected as a discounted unit
        const nonCampaignItems = matchingItems.filter(
          (item) => !item?.campaign,
        );

        if (nonCampaignItems.length === 0) return voucher;

        // Expand into individual priced units so quantity > 1 lines are ranked correctly
        const expandedUnits = nonCampaignItems.flatMap((item) =>
          Array.from({ length: item.quantity ?? 1 }, () => ({
            productCode: item.productCode,
            unitPrice: item.price ?? 0,
          })),
        );

        const discountedUnitCount = Math.floor(totalMatchingQty / 2);

        const sortedUnits = [...expandedUnits].sort(
          (a, b) => a.unitPrice - b.unitPrice,
        );

        const newCodes = sortedUnits
          .slice(0, discountedUnitCount)
          .map((unit) => unit.productCode);

        const currentCodes = voucher.discountMenuItemCodes ?? [];

        // Only produce a new object if the codes actually changed
        const codesUnchanged =
          currentCodes.length === newCodes.length &&
          currentCodes.every((code, i) => code === newCodes[i]);

        if (codesUnchanged) {
          return voucher; // unchanged, keep same reference
        }

        return {
          ...voucher,
          applyQuantity: discountedUnitCount,
          discountMenuItemCodes: newCodes,
        };
      }

      return voucher;
    });

    // Skip the state update entirely if nothing in the array actually changed
    const hasChanged = updated.some(
      (voucher, idx) => voucher !== selectedVouchers[idx],
    );

    if (!hasChanged) return;

    setSelectedVouchers(updated);
    const newDiscount = recalcVoucherDiscount(updated);
    setVoucherDiscount(newDiscount);
  }, [cart, selectedVouchers]);

  useEffect(() => {
    if (selectedPickupOutlet?.isOpen === false) {
      const isASAP =
        !selectedDateTime ||
        (new Date(selectedDateTime).toDateString() ===
          new Date().toDateString() &&
          new Date(selectedDateTime).getTime() < new Date().getTime());

      if (isASAP) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const [hours, minutes] = (
          selectedPickupOutlet?.storeOperationStart || "10:00"
        )
          .split(":")
          .map(Number);
        tomorrow.setHours(hours, minutes, 0, 0);
        setSelectedDateTime(tomorrow);
      }
    }
  }, [selectedPickupOutlet?.isOpen, selectedPickupOutlet?.storeOperationStart]);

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

  // const calculateAll = () => {
  //   setIsWaiting(true);
  //   const storeID = selectedPickupOutlet?.id ?? "";

  //   // Transform cart items into tax calculation items
  //   const items = [
  //     ...cart
  //       .filter((item) => !item.isBlocked)
  //       .map((item) => {
  //         const totalPrice = item.price;
  //         const totalToppingPrice =
  //           (item.toppingPrice ?? 0) +
  //           (item.mealToppingPrice ?? 0) +
  //           (item.mealPrice ?? 0);
  //         return {
  //           productUuid: item.id,
  //           productCode: item.productCode,
  //           sizeID: String(item.sizeID),
  //           menuGroup: item.category,
  //           unitPrice: totalPrice,
  //           toppingPrice: totalToppingPrice,
  //           quantity: item.quantity || 1,
  //         };
  //       }),
  //     ...(itemPackaging ?? []).map((p) => ({
  //       productUuid: p.id,
  //       productCode: p.productCode,
  //       sizeID: p.sizeID,
  //       menuGroup: p.menuGroup,
  //       unitPrice: p.unitPrice,
  //       toppingPrice: p.toppingPrice,
  //       quantity: p.quantity,
  //     })),
  //   ].sort((a, b) => a.unitPrice - b.unitPrice);

  //   const submitVouchers =
  //     (selectedVouchers?.length ?? 0) > 0
  //       ? selectedVouchers!
  //           .filter((v) => {
  //             const type = v.menuGroup?.toLowerCase();
  //             return type === "voucher";
  //           })
  //           .map((v) => ({
  //             rewardId: v.promoCode ? v.promoCode : v.itemID,
  //             voucherAmount: v.discountAmount ?? 0,
  //             voucherProductCode: v.discountMenuItemCodes ?? [],
  //           }))
  //       : [{ voucherAmount: 0, voucherProductCode: [] }];

  //   const submitDiscounts = (selectedVouchers ?? [])
  //     .filter((v) => v.menuGroup?.toLowerCase() === "discount")
  //     .map((v) => ({
  //       rewardId: v.promoCode ? v.promoCode : v.itemID,
  //       discountAmount: Number(v.discountAmount ?? 0),
  //       discountProductCode: v.discountMenuItemCodes ?? [],
  //       discountPercentage: v.discountPercentage ?? 0,
  //       discountProductQuantity: v.applyQuantity ?? 0,
  //       maxDiscountAmount: Number(v.maxCapped ?? 0),
  //       withToppingPrice: v.discountAmount ?? false,
  //       ruleType: v.type ?? "",
  //       stackable: v.isStackable ?? "",
  //       priority: v.priority ?? 0,
  //     }));

  //   const taxCalculation = {
  //     items: items.map((item) => ({
  //       ...item,
  //       unitPrice: Number(item.unitPrice.toFixed(2)),
  //       toppingPrice: Number(item.toppingPrice?.toFixed(2)),
  //     })),
  //     submitVouchers:
  //       submitVouchers.length > 0
  //         ? submitVouchers
  //         : [{ voucherAmount: 0, voucherProductCode: [] }],

  //     submitDiscounts:
  //       submitDiscounts.length > 0
  //         ? submitDiscounts
  //         : [
  //             {
  //               rewardId: "",
  //               discountProductCode: [],
  //               discountAmount: 0,
  //               discountPercentage: 0,
  //               discountProductQuantity: 0,
  //               maxDiscountAmount: 0,
  //               withToppingPrice: false,
  //               ruleType: "",
  //               stackable: "",
  //               priority: 0,
  //             },
  //           ],
  //     deliveryFee: Number(deliveryFee.toFixed(2)),
  //     deliveryTax: 0,
  //     storeID,
  //     storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  //     accountId: account ?? "",
  //     orderType: orderType ?? "",
  //   };

  //   calculateOrderTax(taxCalculation);
  // };

  const recalcVoucherDiscount = (vouchers: SelectedVouchers[] | null) => {
    if (!vouchers || vouchers.length === 0) {
      return 0;
    }

    // Example: sum of all discount values
    let total = 0;

    for (const v of vouchers) {
      if (v.itemPrice) {
        total += Number(v.itemPrice);
      }
    }

    return total;
  };

  const handleRemove = (index: number) => {
    // Get the item being removed
    const removedItem = cart[index];

    // Update cart by index
    let updatedCart = cart.filter((_, i) => i !== index);

    // Filter out itemPackaging entries that match by productCode, remarks, and sizeName
    const updatedItemPackaging = itemPackaging.filter(
      (pkg) => pkg.id !== removedItem.id,
    );

    setCart(updatedCart);
    setItemPackaging(updatedItemPackaging);

    if (selectedVouchers && selectedVouchers.length > 0) {
      let voucherToRemove: number | null = null;
      const bogoCodeUpdates: {
        index: number;
        codes: string[];
        applyQuantity: number;
      }[] = [];

      for (let i = 0; i < selectedVouchers.length; i++) {
        const voucher = selectedVouchers[i];

        // ---------------------------------------------------------
        // CASE 1: Voucher tied to a single menuCode (simple case)
        // ---------------------------------------------------------
        if (
          voucher.isBuyOneGetOne !== true &&
          (voucher.menuItemCodes?.length === 1 ||
            voucher.discountMenuItemCodes?.length === 1)
        ) {
          const stillExists = updatedCart.some((item) =>
            voucher.discountMenuItemCodes?.includes(item.productCode),
          );

          if (!stillExists) {
            voucherToRemove = i;
          }

          continue;
        }

        // ---------------------------------------------------------
        // CASE 2: Voucher tied to multiple items (menuItemCodes[])
        // ---------------------------------------------------------
        if (
          voucher.isAllMenuItem === false &&
          Array.isArray(voucher.menuItemCodes) &&
          voucher.isBuyOneGetOne !== true
        ) {
          const stillExists = updatedCart.some((item) =>
            voucher.menuItemCodes?.includes(item.productCode),
          );

          if (!stillExists && voucher.discountMenuItemCodes?.length === 0) {
            voucherToRemove = i;
          }

          continue;
        }

        // ---------------------------------------------------------
        // CASE 3: Voucher applies to ALL menu items
        // Remove voucher only if cart is empty
        // ---------------------------------------------------------
        if (voucher.isAllMenuItem === true) {
          if (updatedCart.length === 0) {
            voucherToRemove = i;
          }
          continue;
        }

        // ---------------------------------------------------------
        // CASE 4: Fallback – voucher has no product restrictions
        // Remove only if cart is empty
        // ---------------------------------------------------------
        if (updatedCart.length === 0) {
          voucherToRemove = i;
        }

        // Case 5: Free Item Vouchers
        if (voucher.voucherType.toLowerCase() == "free item") {
          const triggerExists = updatedCart.some((item) =>
            voucher.menuItemCodes?.includes(item.productCode),
          );

          const freeItemExists = updatedCart.some(
            (item) => item.id === voucher.id,
          );

          if (!freeItemExists && triggerExists) {
            voucherToRemove = i;
            continue;
          }

          if (!triggerExists) {
            voucherToRemove = i;
            continue;
          }

          continue;
        }

        // Case 6: Buy one get one voucher
        if (voucher.isBuyOneGetOne === true) {
          const matchingItems = updatedCart.filter((item) =>
            voucher.menuItemCodes?.includes(item.productCode),
          );

          const totalMatchingQty = matchingItems.reduce(
            (sum, item) => sum + (item.quantity ?? 0),
            0,
          );

          if (totalMatchingQty < 2) {
            voucherToRemove = i;
            continue;
          }

          if (voucher.isLowestPrice && totalMatchingQty > 1) {
            // Exclude campaign items from being picked as a discounted unit
            const nonCampaignItems = matchingItems.filter(
              (item) => !item?.campaign,
            );

            if (nonCampaignItems.length > 0) {
              // Expand into individual priced units so quantity > 1 lines are ranked correctly
              const expandedUnits = nonCampaignItems.flatMap((item) =>
                Array.from({ length: item.quantity ?? 1 }, () => ({
                  productCode: item.productCode,
                  unitPrice: item.price ?? 0,
                })),
              );

              const discountedUnitCount = Math.floor(totalMatchingQty / 2);

              const sortedUnits = [...expandedUnits].sort(
                (a, b) => a.unitPrice - b.unitPrice,
              );

              const codes = sortedUnits
                .slice(0, discountedUnitCount)
                .map((unit) => unit.productCode);

              bogoCodeUpdates.push({
                index: i,
                codes,
                applyQuantity: discountedUnitCount,
              });
            }
          }

          continue;
        }
      }

      // ----------------------------------------
      // Compute the voucher list AFTER removal / BOGO code updates,
      // synchronously (so we can run the campaign auto-add pass after it).
      // ----------------------------------------
      let workingVouchers = selectedVouchers;

      if (voucherToRemove !== null) {
        const voucher = selectedVouchers[voucherToRemove];

        if (
          voucher.voucherType.toLowerCase() == "free item" &&
          !updatedCart.some((item) =>
            voucher.menuItemCodes?.includes(item.productCode),
          )
        ) {
          updatedCart = updatedCart.filter((item) => item.id !== voucher.id);
          setCart(updatedCart);
        }

        if (voucher.isBuyOneGetOne === true) {
          // BOGO vouchers: Case 6 already determined the quantity
          // requirement failed, so remove it outright instead of
          // running it through the generic discountMenuItemCodes filter.
          workingVouchers = selectedVouchers.filter(
            (_, idx) => idx !== voucherToRemove,
          );
        } else {
          workingVouchers = selectedVouchers
            .map((voucher, idx) => {
              if (idx !== voucherToRemove) return voucher;

              const discountCodes = Array.isArray(voucher.discountMenuItemCodes)
                ? voucher.discountMenuItemCodes
                : voucher.discountMenuItemCodes
                  ? [voucher.discountMenuItemCodes]
                  : [];

              const remainingCodes =
                discountCodes.filter((code) =>
                  updatedCart.some((item) => item.productCode === code),
                ) ?? [];

              return {
                ...voucher,
                discountMenuItemCodes: remainingCodes,
              };
            })
            .filter((voucher) => {
              if (voucher.isAllMenuItem) return true;
              return (voucher.discountMenuItemCodes?.length ?? 0) > 0;
            });
        }
      } else if (bogoCodeUpdates.length > 0) {
        workingVouchers = selectedVouchers.map((voucher, idx) => {
          const match = bogoCodeUpdates.find((u) => u.index === idx);
          if (!match) return voucher;

          return {
            ...voucher,
            discountMenuItemCodes: match.codes,
            applyQuantity: match.applyQuantity,
          };
        });
      }

      // ----------------------------------------
      // Cart is now empty — clear everything and bail out
      // ----------------------------------------
      if (updatedCart.length === 0) {
        setSelectedVouchers([]);
        setVoucherDiscount(0);
        return;
      }

      // ----------------------------------------
      // NEW: auto-add campaign (SOTD) vouchers if the remaining cart still
      // has campaign items, but no BOGO voucher survived the removal.
      // ----------------------------------------
      const hasBogoVoucherRemaining = workingVouchers.some(
        (voucher) => voucher.isBuyOneGetOne === true,
      );

      const newlyAddedVouchers: typeof workingVouchers = [];

      if (!hasBogoVoucherRemaining) {
        updatedCart.forEach((item) => {
          const campaign = item.campaign;
          if (!campaign) return;

          const alreadyHasVoucher = workingVouchers.some(
            (voucher) =>
              voucher.isCampaign && voucher.itemID === campaign.id.toString(),
          );

          if (alreadyHasVoucher) return;

          const discountPrice = item.price - (campaign.overridePrice ?? 0);

          const newVoucher = {
            promoCode: "",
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
          };

          newlyAddedVouchers.push(newVoucher as any);
        });
      }

      if (newlyAddedVouchers.length > 0) {
        toast.info("A promotion has been applied to your order");
      }

      const finalVouchers = [...workingVouchers, ...newlyAddedVouchers];

      setSelectedVouchers(finalVouchers);
      const newDiscount = recalcVoucherDiscount(finalVouchers);
      setVoucherDiscount(newDiscount);
    }
  };

  const handleClose = useCallback(() => {
    if (pathname.startsWith("/menu")) {
      if (closingRef.current) return;

      closingRef.current = true;
      setIsClosing(true);

      if (closeTimeoutRef.current) {
        clearTimeout(closeTimeoutRef.current);
      }

      closeTimeoutRef.current = setTimeout(() => {
        onClose();
        setIsClosing(false);
        closingRef.current = false;
        closeTimeoutRef.current = null;
      }, 300);
    } else {
      if (closingRef.current) return;

      closingRef.current = true;
      setIsClosing(true);

      if (closeTimeoutRef.current) {
        clearTimeout(closeTimeoutRef.current);
      }

      closeTimeoutRef.current = setTimeout(() => {
        onClose();
        setIsClosing(false);
        closingRef.current = false;
        closeTimeoutRef.current = null;
      }, 300);
      router.push(`/menu/${orderType}`);
    }
  }, [onClose]);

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

    const newQty = currentQuantity + 1;

    const updatedCart = cart.map((item) => {
      if (item.id === itemId) {
        return { ...item, quantity: newQty };
      }
      return item;
    });

    setCart(updatedCart);

    // Find the item being increased so we can recompute applyQuantity
    // from its actual productCode across the whole cart, rather than
    // just incrementing the voucher's stored value by 1.
    const changedItem = updatedCart.find((item) => item.id === itemId);

    setSelectedVouchers((prevVouchers) => {
      if (!prevVouchers) return prevVouchers;

      // Step 1: recompute applyQuantity for the campaign voucher based on
      // the actual matching item quantity currently in the cart.
      let updated = prevVouchers.map((voucher) => {
        if (voucher.itemID !== campaignId.toString()) return voucher;

        const matchingCartQty = updatedCart
          .filter((item) => voucher.menuItemCodes?.includes(item.productCode))
          .reduce((sum, item) => sum + (item.quantity ?? 0), 0);

        return { ...voucher, applyQuantity: matchingCartQty };
      });

      // Step 2: recompute BOGO discount codes against the updated cart
      // (increasing quantity can change which items are the lowest-priced pair)
      const bogoVoucher = updated.find(
        (voucher) => voucher.isBuyOneGetOne === true,
      );

      if (bogoVoucher) {
        const matchingItems = updatedCart.filter((item) =>
          bogoVoucher.menuItemCodes?.includes(item.productCode),
        );

        const totalMatchingQty = matchingItems.reduce(
          (sum, item) => sum + (item.quantity ?? 0),
          0,
        );

        if (totalMatchingQty < 2) {
          // No longer enough matching quantity — drop the BOGO voucher entirely
          updated = updated.filter(
            (voucher) => voucher.isBuyOneGetOne !== true,
          );
        } else if (bogoVoucher.isLowestPrice) {
          const codes = computeBogoDiscountCodes(
            matchingItems,
            totalMatchingQty,
          );
          const discountedUnitCount = Math.floor(totalMatchingQty / 2);

          updated = updated.map((voucher) =>
            voucher.isBuyOneGetOne === true
              ? {
                  ...voucher,
                  discountMenuItemCodes: codes,
                  applyQuantity: discountedUnitCount,
                }
              : voucher,
          );
        }
      }

      return updated;
    });
  };

  function isTimePassed(timeString: string): boolean {
    const [hours, minutes] = timeString.split(":").map(Number);

    const now = new Date();
    const targetTime = new Date();
    targetTime.setHours(hours, minutes, 0, 0);

    return now.getTime() >= targetTime.getTime();
  }

  useEffect(() => {
    if (!isOpen) {
      hasPushedCartStateRef.current = false;
      setIsWaiting(false);
      return;
    }

    if (!hasPushedCartStateRef.current) {
      window.history.pushState({ sheet: "cart" }, "");
      hasPushedCartStateRef.current = true;
    }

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
  }, [isOpen, selectedDateTime, selectedPickupOutlet]);

  useEffect(() => {
    if (isOpen) {
      closingRef.current = false;
      setIsClosing(false);
      document.body.style.overflow = "hidden";
    } else {
      document.body.style.overflow = "";
    }

    const handlePopState = () => {
      if (!isOpen) return;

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

      if (!closingRef.current) {
        handleClose();
      }
    };

    window.addEventListener("popstate", handlePopState);

    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
    };
  }, [
    isOpen,
    isOutletSheetOpen,
    isRewardsSheetOpen,
    isLimitSheetOpen,
    handleClose,
    handleRewardsClose,
  ]);

  useEffect(() => {
    if (isRewardsSheetOpen) {
      document.body.style.overflow = "hidden";
      window.history.pushState({ sheet: "rewards" }, "");
    }
  }, [isRewardsSheetOpen]);

  const handleQuantityDecrease = (
    itemId: string,
    currentQuantity: number,
    campaignId: number,
  ) => {
    const newQty = Math.max(1, currentQuantity - 1);
    if (currentQuantity > 1) {
      const updatedCart = cart.map((item) => {
        if (item.id === itemId) {
          return { ...item, quantity: newQty };
        }
        return item;
      });

      setCart(updatedCart);

      setSelectedVouchers((prevVouchers) => {
        if (!prevVouchers) return prevVouchers;

        // Step 1: recompute applyQuantity for the campaign voucher based on
        // ALL matching items in the cart (voucher.menuItemCodes).
        let updated = prevVouchers.map((voucher) => {
          if (voucher.itemID !== campaignId.toString()) return voucher;

          const matchingCartQty = updatedCart
            .filter((item) => voucher.menuItemCodes?.includes(item.productCode))
            .reduce((sum, item) => sum + (item.quantity ?? 0), 0);

          return { ...voucher, applyQuantity: matchingCartQty };
        });

        // Step 2: recompute BOGO discount codes AND applyQuantity
        // against the updated cart. BOGO vouchers (rewardType: code-based)
        // typically have itemID: "" so Step 1 never matches/updates them —
        // this branch handles applyQuantity for BOGO vouchers specifically.
        const bogoVoucher = updated.find(
          (voucher) => voucher.isBuyOneGetOne === true,
        );

        if (bogoVoucher) {
          const matchingItems = updatedCart.filter((item) =>
            bogoVoucher.menuItemCodes?.includes(item.productCode),
          );

          const totalMatchingQty = matchingItems.reduce(
            (sum, item) => sum + (item.quantity ?? 0),
            0,
          );

          if (totalMatchingQty < 2) {
            // No longer enough matching quantity — drop the BOGO voucher entirely
            updated = updated.filter(
              (voucher) => voucher.isBuyOneGetOne !== true,
            );
          } else if (bogoVoucher.isLowestPrice) {
            const codes = computeBogoDiscountCodes(
              matchingItems,
              totalMatchingQty,
            );
            const discountedUnitCount = Math.floor(totalMatchingQty / 2);

            updated = updated.map((voucher) =>
              voucher.isBuyOneGetOne === true
                ? {
                    ...voucher,
                    discountMenuItemCodes: codes,
                    applyQuantity: discountedUnitCount,
                  }
                : voucher,
            );
          }
        }

        return updated;
      });
    }
  };

  function computeBogoDiscountCodes(
    matchingItems: CartItem[],
    totalMatchingQty: number,
  ): string[] {
    const nonCampaignItems = matchingItems.filter((item) => !item?.campaign);
    if (nonCampaignItems.length === 0) return [];

    const expandedUnits = nonCampaignItems.flatMap((item) =>
      Array.from({ length: item.quantity ?? 1 }, () => ({
        productCode: item.productCode,
        unitPrice: item.price ?? 0,
      })),
    );

    const discountedUnitCount = Math.floor(totalMatchingQty / 2);

    const sortedUnits = [...expandedUnits].sort(
      (a, b) => a.unitPrice - b.unitPrice,
    );

    return sortedUnits
      .slice(0, discountedUnitCount)
      .map((unit) => unit.productCode);
  }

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

    let dlpuDateTime: string;
    if (isASAPNow) {
      dlpuDateTime = formatDateTime(new Date());
    } else {
      dlpuDateTime = formatDateTime(new Date(selectedDateTime ?? Date.now()));
    }

    const cleanedPhoneNumber = accData?.account?.accPhone?.replace(/\D/g, "");

    const voucherList = selectedVouchers
      ?.filter((v) => {
        const type = v.menuGroup?.toLowerCase();
        return type === "voucher";
      })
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

    const discountList = selectedVouchers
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

    console.log("discountList", discountList);

    const mealCounter: Record<string, number> = {};
    const processedParents: Record<string, boolean> = {};

    // Build order items from cart
    const orderItems = cart.flatMap((item) => {
      if (item.category === "PROMO") return [];

      const hasMeal = !!(item.mealData ?? item.mealName);
      const baseItemIDSub = item.itemIDSub ?? item.productCode ?? "";

      const isStandaloneMeal =
        item.category?.toLowerCase().includes("meal") && hasMeal;
      const isComboParent = hasMeal && !isStandaloneMeal;

      let groupId = "";

      if (isComboParent) {
        if (!mealCounter[baseItemIDSub]) {
          const nextGroupNumber = Object.keys(mealCounter).length + 1;
          mealCounter[baseItemIDSub] = nextGroupNumber;
        }
        groupId = `${baseItemIDSub}_${mealCounter[baseItemIDSub]}`;
        processedParents[baseItemIDSub] = true;
      } else {
        if (hasMeal && isStandaloneMeal) {
          if (!mealCounter[baseItemIDSub]) {
            const nextGroupNumber = Object.keys(mealCounter).length + 1;
            mealCounter[baseItemIDSub] = nextGroupNumber;
          }
          processedParents[baseItemIDSub] = true;
        }
      }

      const mainItem = {
        menuGroup: item.category || "",
        itemID: item.productCode || "",
        itemIDSub: groupId,
        itemName: item.name || "",
        toppingList: item.topping?.toppingList
          ? item.topping?.toppingList
          : (item.toppingList ?? ""),
        toppingPrice: item.topping?.toppingPrice
          ? item.topping?.toppingPrice.toFixed(2)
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

      return [mainItem, ...relatedPackaging];
    });

    cart.forEach((item) => {
      if (item.category === "PROMO") return;

      const hasMealData = item.mealData || item.mealName;
      if (hasMealData) {
        const mealData = (item.mealData as {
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
        }) || {
          mealName: item.mealName,
          mealPrice: item.mealPrice,
          mealToppingList: item.mealToppingList,
          mealToppingPrice: item.mealToppingPrice,
          mealDrink: item.mealDrink,
          mealDrinkCode: item.mealDrinkCode,
          mealSnackNames: item.mealSnackNames,
          mealSelections: item.mealSelections,
          mealId: (item as any).mealId,
        };

        const parentProductCode = item.productCode ?? item.menuItemId ?? "";

        // Only create PROMO item if this meal has a group ID
        if (mealCounter[parentProductCode]) {
          const groupId = `${parentProductCode}_${mealCounter[parentProductCode]}`;

          const mealItem = {
            menuGroup: "PROMO",
            itemID: mealData?.mealId || "",
            itemIDSub: groupId,
            itemName: mealData?.mealName || "",
            toppingList: mealData?.mealToppingList || "",
            toppingPrice: (mealData?.mealToppingPrice || 0).toFixed(2),
            itemQty: item.quantity?.toString() || "1",
            itemPrice: (mealData?.mealPrice || 0).toFixed(2),
            totalPrice: (
              ((mealData?.mealPrice || 0) + (mealData?.mealToppingPrice || 0)) *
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
          };
          orderItems.push(mealItem);
        }
      }
    });

    // Determine order type: ASAP -> "PICKUP NOW", future scheduled -> "PICKUP TIMED"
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
        orderDate: orderDate,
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
        dlpuDateTime: dlpuDateTime,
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
    submitOrder(submitBody);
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

    setConfirmationDialogOpen(true);
  };

  const handleConfirmPlaceOrder = async () => {
    if (submitLockRef.current || isCompleted) return;

    submitLockRef.current = true;
    setIsSubmitting(true);
    setConfirmationDialogOpen(false);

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

  const handleChangeOrderDetails = () => {
    setConfirmationDialogOpen(false);
    setTimeout(() => {
      if (cartScrollRef.current) {
        cartScrollRef.current.scrollTo({ top: 0, behavior: "smooth" });
      }
      setTimeout(() => {
        if (changeButtonRef.current) {
          const button = changeButtonRef.current;
          button.focus();

          button.classList.add(
            "ring-2",
            "ring-tertiary",
            "ring-offset-2",
            "transition-all",
            "duration-300",
          );
          button.style.borderRadius = "9999px";

          setTimeout(() => {
            if (changeButtonRef.current) {
              button.classList.remove(
                "ring-2",
                "ring-tertiary",
                "ring-offset-2",
              );
              setTimeout(() => {
                if (changeButtonRef.current) {
                  button.style.borderRadius = "";
                }
              }, 300);
            }
          }, 1500);
        }
      }, 400);
    }, 100);
  };

  const isLoading = isCheckingAvailability || isCalculatingTax || isPending;

  return (
    <>
      <div
        className={cn(
          "fixed inset-0 bg-black/60 z-40 transition-opacity duration-300",
          isOpen && !isClosing
            ? "opacity-100 pointer-events-auto"
            : "opacity-0 pointer-events-none",
        )}
        onClick={handleClose}
      />

      <div
        className={cn(
          "fixed right-0 top-0 h-full w-full max-w-md bg-gray-100 shadow-xl z-50 transition-transform duration-300 ease-out",
          isOpen && !isClosing ? "translate-x-0" : "translate-x-full",
        )}
      >
        <div className="flex flex-col h-full">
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
                    ref={changeButtonRef}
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
                          : isOpen
                            ? "bg-green-100 text-green-800"
                            : "bg-red-100 text-red-800"
                    }`}
                  >
                    {selectedPickupOutlet?.storeActive === "N"
                      ? "Unavailable"
                      : selectedPickupOutlet?.isBusy === "Y"
                        ? "Busy"
                        : isOpen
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
                {selectedPickupOutlet?.phone && (
                  <a
                    href={`tel:${selectedPickupOutlet.phone.replace(/\s+/g, "")}`}
                    className="text-xs text-primary-foreground/50 mt-2 inline-flex items-center gap-1.5 underline underline-offset-2 hover:text-tertiary transition-colors"
                  >
                    <img
                      src={theme.data?.phoneCallIcon}
                      alt="Phone Icon"
                      className="w-4 h-4 object-contain"
                    />
                    <span>{selectedPickupOutlet.phone}</span>
                  </a>
                )}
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
                      {cart.map((item, index) => {
                        const customizationLines: string[] = [];

                        const hasMealData = item.mealData || item.mealName;
                        const mealName =
                          item.mealData?.mealName || item.mealName || "";

                        if (item.bread) customizationLines.push(item.bread);
                        if (item.secondBread)
                          customizationLines.push(item.secondBread);
                        if (item.cheeseOption)
                          customizationLines.push(item.cheeseOption);

                        // 👇 Build a code -> qty lookup from toppingList once, reused below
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

                        // 👇 Build a name -> code lookup from toppingName, so we can find qty for each vegetable name
                        const codeByName: Record<string, string> = {};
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
                          const qty = code ? (toppingQtyByCode[code] ?? 1) : 1;
                          return `${qty}x ${name}`;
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
                                    return `${qty}x ${name}`;
                                  })
                                  .filter(Boolean);
                              })()
                            : [];

                        const linesToRender =
                          customizationLines.length > 0
                            ? customizationLines
                            : toppingNameFallbackLines;

                        return (
                          <div key={item.id} className="p-4">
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
                                    <h3 className="font-bold text-primary-foreground text-sm flex-1 min-w-0 break-words">
                                      {item.name}
                                    </h3>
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
                                        router.push(
                                          `/menudetail?item=${item.productCode}&edit=true&editId=${item.id}`,
                                        );
                                      }}
                                      className="text-tertiary text-xs font-semibold whitespace-nowrap"
                                    >
                                      {translate("Edit")}
                                    </button>
                                    <button
                                      onClick={() => handleRemove(index)}
                                      className="text-red-500 text-xs whitespace-nowrap"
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
                                <div className="flex items-center justify-between mt-2">
                                  <div className="flex items-center gap-2">
                                    <span className="text-xs text-primary-foreground/50">
                                      {item.quantity} x
                                    </span>
                                    {item.campaign?.overridePrice &&
                                    hasBuyOneFreeOneVoucher === false ? (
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
                                  <div className="flex items-center gap-1">
                                    <button
                                      onClick={() =>
                                        handleQuantityDecrease(
                                          item.id,
                                          item.quantity,
                                          item?.campaign?.id ?? 0,
                                        )
                                      }
                                      className="w-6 h-6 rounded-full bg-gray-200 flex items-center justify-center hover:bg-gray-300 transition-colors"
                                    >
                                      <Minus className="w-3 h-3 text-primary-foreground/70" />
                                    </button>
                                    <span className="text-sm font-bold text-primary-foreground w-5 text-center">
                                      {item.quantity}
                                    </span>
                                    <button
                                      onClick={() =>
                                        handleQuantityIncrease(
                                          item.id,
                                          item.quantity,
                                          item?.campaign?.id ?? 0,
                                        )
                                      }
                                      className="w-6 h-6 rounded-full bg-gray-200 flex items-center justify-center hover:bg-gray-300 transition-colors"
                                    >
                                      <Plus className="w-3 h-3 text-primary-foreground/70" />
                                    </button>
                                  </div>
                                </div>
                              </div>
                            </div>
                          </div>
                        );
                      })}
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
                onClick={() => setIsRewardsSheetOpen(true)}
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
                  <span className="text-primary-foreground/60 text-xs">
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
                </div>
                {selectedVouchers &&
                  selectedVouchers.filter(
                    (voucher) => voucher.isCampaign !== true,
                  ).length > 0 && (
                    <div className="bg-tertiary rounded-full flex items-center justify-center w-6 h-6 text-white">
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
                      {taxData?.subTotalBeforeDiscount ?? ""}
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
                      {theme.data?.currency} {taxData?.subTotal}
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
                              {theme.data?.currency} {taxData?.tax1}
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
                    selectedVouchers?.some(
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
                      {totalPointsEarn} {translate("Points")}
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
              </div>
              <div className="px-4 pb-4">
                <Button
                  variant="default"
                  className="w-full py-7 rounded-full font-bold text-primary-foreground text-base flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md disabled:opacity-50 disabled:cursor-not-allowed"
                  onClick={() => handlePayNow()}
                  disabled={
                    isSubmitting ||
                    isPending ||
                    isOutletClosed ||
                    isLoading ||
                    isBusy
                  }
                >
                  {isSubmitting || isPending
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

      <Dialog
        open={confirmationDialogOpen}
        onOpenChange={setConfirmationDialogOpen}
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
            <div>Pickup Store:</div>
            <div>{selectedPickupOutlet?.name ?? ""}</div>
          </div>
          <div className="text-primary-foreground mx-auto text-center font-normal text-base">
            Please confirm your pickup store before we send this to the store.
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="w-full h-12 rounded-full text-primary-foreground bg-primary border border-secondary"
              onClick={() => handleChangeOrderDetails()}
            >
              Change
            </Button>
            <Button
              className="w-full h-12 rounded-full text- border-tertiary-foreground font-bold"
              onClick={() => handleConfirmPlaceOrder()}
            >
              Confirm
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

"use client";

import { useEffect, useState, useCallback, useRef, useContext } from "react";
import { cn } from "@/lib/utils";
import { Check, ChevronLeft, ChevronRight, Trash2 } from "lucide-react";
import { useAppContext } from "../context/AppContext";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { toast } from "sonner";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogHeader,
  DialogClose,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { ThemeContext } from "@/app/context/ThemeContext";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";
import {
  createVoucherDraft,
  storeVoucherCartItems,
  type FlowVoucher,
} from "@/lib/voucherFlow";
import { useRouter } from "next/navigation";

interface RewardsSheetProps {
  isOpen: boolean;
  onClose: () => void;
  subtotal: number;
  onAvailableVoucherCount?: (count: number) => void;
}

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
  isBuyOneGetOne?: boolean;
  freeProductType?: string | null;
  freeMenuItemCodes?: string[] | null;
  freeMenuCategoryId?: Array<string | number> | null;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  voucherType: string;
  campaignId: string;
  menuId?: string;
  isAllMenuItem?: boolean;
  menuItemCodes?: string[];
  maxCapped?: number;
  applyQuantity?: number;
  discountAmount?: number;
  discountPercentage?: number;
  quantity?: number;
  isLowestPrice?: boolean;
  isCampaign?: boolean;
  valueType?: string;
  storeList?: string[];
  expiredAt?: Date;
  orderType?: string[];
  actualApplyQuantity?: number;
  fixedPrice?: number;
};

type CodeBasedVoucher = {
  voucherId: string;
  voucherName: string;
  valueType: string;
  voucherValue: number;
  voucherType: string;
  discountPercentage: number;
};

type StoreVoucher = {
  id: string;
  voucherDetailsId: string;
  value: number;
  deliveryFee: number;
  expiredAt: string;
  imageUrlVoucher: string;
  isAllMenuItem: boolean;
  isAllStore: boolean;
  isMenuItem: boolean;
  orderType: string[];
  name: string;
  valueType: string;
  menuItemCodes: string[];
  maxCapped: number;
  minSpendingAmount: number;
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  voucherValidityStore: VoucherValidityStore[];
  termAndCondition: string[];
  howToRedeem: string[];
  campaignId?: string;
  voucherTypes: string;
  isBuyOneGetOne?: boolean;
  freeProductType?: string | null;
  freeMenuItemCodes?: string[] | null;
  freeMenuCategoryId?: Array<string | number> | null;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  rewardCatalogue?: {
    catalogueCategory?: {
      type?: string;
    };
  };
  isEligible?: boolean;
  isBundleable?: boolean;
};

function VoucherCardSkeleton() {
  return (
    <div className="overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm">
      <div className="flex min-h-[150px] items-stretch">
        <Skeleton className="min-h-[150px] w-[40%] shrink-0 rounded-none" />
        <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-4">
          <div className="space-y-2">
            <Skeleton className="h-4 w-full rounded-md" />
            <Skeleton className="h-4 w-4/5 rounded-md" />
            <Skeleton className="h-4 w-2/3 rounded-md" />
          </div>
          <Skeleton className="ml-auto h-4 w-20 rounded-md" />
        </div>
      </div>
    </div>
  );
}

type VoucherValidityStore = {
  uponRedemptionDays?: number;
  includeValidTime?: boolean;
  validityEndAt?: string;
  validityStartAt?: string;
  storeId: string[];
  storeName?: string;
};

export default function RewardsSheet({
  isOpen,
  onClose,
  subtotal,
  onAvailableVoucherCount,
}: RewardsSheetProps) {
  const { translate } = useTranslation();
  const router = useRouter();
  const [isClosing, setIsClosing] = useState(false);
  const closingRef = useRef(false);
  const closeTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const account = Cookies.get("accountId");
  const theme = useContext(ThemeContext);
  const {
    storeId,
    setVoucherDraft,
    cart,
    orderType,
    voucherDiscount,
    deliveryFee,
    deliveryDistance,
    setVoucherDiscount,
    setVoucherAmount,
    selectedVouchers,
    setSelectedVouchers,
    setValueType,
    setRewardType,
    setMaxCapped,
    setMenuItemCodes,
    selectedPickupOutlet,
    selectedDateTime,
  } = useAppContext();

  const [selectVoucherId, setSelectVoucherId] = useState("");
  const [expandedVoucherId, setExpandedVoucherId] = useState("");
  const [voucherCode, setVoucherCode] = useState("");
  const [promoCodes, setPromoCode] = useState("");
  const [isSuccessDialogOpen, setIsSuccessDialogOpen] = useState(false);
  const [isFailedDialogOpen, setIsFailedDialogOpen] = useState(false);
  const [isChangeVoucherDialogOpen, setIsChangeVoucherDialogOpen] =
    useState(false);
  const [failedMessage, setFailedMessage] = useState("");
  const [failedMessageTitle, setFailedMessageTitle] = useState("");
  const [onCodeBasedVoucher, setOnCodeBasedVoucher] = useState(false);
  const [dialogVoucher, setDialogVoucher] = useState<{
    discount: number;
    valueType: string;
  }>({
    discount: 0,
    valueType: "",
  });
  const [valueTypes, setValueTypes] = useState("");
  const [codeBasedVoucher, setCodeBasedVoucher] = useState<CodeBasedVoucher[]>(
    [],
  );
  const orderTypes = orderType?.toLowerCase() === "to-go" ? "pickup" : "eatin";
  const storeIds = selectedPickupOutlet?.id ?? storeId ?? "";

  const isReady = !!account && !!storeIds && !!orderTypes;

  const checkVoucherLockRef = useRef(false);
  const initialVoucherSkeletonKeyRef = useRef<string | null>(null);
  const initialVoucherSkeletonTimerRef = useRef<NodeJS.Timeout | null>(null);
  const [showInitialVoucherSkeleton, setShowInitialVoucherSkeleton] =
    useState(false);
  const voucherQueryKey = `${account ?? ""}:${storeIds ?? ""}:${orderTypes ?? ""}`;

  const {
    data: voucherResponse,
    refetch: refetchStoreVouchers,
    isFetching: isFetchingVouchers,
  } = api.post.getStoreVouchers.useQuery(
    {
      accountId: account ?? "",
      storeId: storeIds ?? "",
      orderType: orderTypes ?? "",
      subtotal: subtotal ?? 0,
      grandTotal: (subtotal ?? 0) + (deliveryFee ?? 0),
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      lang: "en",
      cartItems: storeVoucherCartItems(cart),
    },
    {
      enabled: isReady,
      staleTime: 0,
      refetchOnMount: false,
      refetchOnWindowFocus: false,
      refetchOnReconnect: false,
    },
  );

  const voucherList = voucherResponse?.vouchers ?? [];

  useEffect(() => {
    if (isOpen && isReady) {
      void refetchStoreVouchers();
    }
  }, [isOpen, isReady]);

  useEffect(() => {
    if (
      !isOpen ||
      !isReady ||
      initialVoucherSkeletonKeyRef.current === voucherQueryKey
    ) {
      return;
    }

    initialVoucherSkeletonKeyRef.current = voucherQueryKey;
    setShowInitialVoucherSkeleton(true);
    initialVoucherSkeletonTimerRef.current = setTimeout(() => {
      setShowInitialVoucherSkeleton(false);
      initialVoucherSkeletonTimerRef.current = null;
    }, 1000);
  }, [isOpen, isReady, voucherQueryKey]);

  useEffect(
    () => () => {
      if (initialVoucherSkeletonTimerRef.current) {
        clearTimeout(initialVoucherSkeletonTimerRef.current);
      }
    },
    [],
  );

  // Free-list BOGO rewards need the missing free item added through the
  // voucher flow, even when the API's current-cart eligibility flag is true.
  const needsVoucherCartSetup = (voucher: StoreVoucher) => {
    if (!voucher.isBuyOneGetOne) return false;
    const hasFreeRule =
      voucher.freeProductType === "category"
        ? (voucher.freeMenuCategoryId?.length ?? 0) > 0
        : (voucher.freeMenuItemCodes?.length ?? 0) > 0;
    if (!hasFreeRule) return false;
    return !cart.some((item) => {
      if (voucher.freeProductType === "category") {
        return (voucher.freeMenuCategoryId ?? []).map(Number).includes(Number(item.categoryID));
      }
      return (voucher.freeMenuItemCodes ?? []).map(String).includes(String(item.productCode));
    });
  };
  const eligibleVouchers = voucherList.filter(
    (voucher) => voucher.isEligible === true && !needsVoucherCartSetup(voucher),
  );
  const ineligibleVouchers = voucherList.filter(
    (voucher) => voucher.isEligible !== true || needsVoucherCartSetup(voucher),
  );

  const shouldShowVoucherSkeleton =
    isOpen &&
    (showInitialVoucherSkeleton ||
      (isFetchingVouchers && eligibleVouchers.length === 0));

  useEffect(() => {
    onAvailableVoucherCount?.(eligibleVouchers.length);
  }, [onAvailableVoucherCount, eligibleVouchers.length]);

  const selectVoucher = api.post.selectVoucher.useMutation({
    onSuccess: (data) => {
      if (data.vouchers?.success === true) {
        let discount = 0;

        if (data.vouchers.discountAmount) {
          discount = Number(data.vouchers.discountAmount);
        } else if (data.vouchers.discountAmount) {
          discount = Number(data.vouchers.discountAmount);
        }

        discount = Math.round(discount * 100) / 100;

        let rewardId = "";
        let voucherDetailId = "";

        if (data.vouchers?.rewardType?.toLowerCase() === "code-based") {
          rewardId = data.vouchers.id ?? "";
        } else {
          voucherDetailId = data.vouchers.rewardId ?? "";
        }

        let valueTypes = "";
        if (data.vouchers?.voucherType?.toLowerCase() === "discount") {
          valueTypes = "DISCOUNT";
        } else {
          valueTypes = "VOUCHER";
        }

        let discountAmounts = 0;
        let discountPercentages = 0;
        let fixedPrices = Number(data.vouchers.fixedPrice ?? 0) || 0;

        // Each valueType prefers `value`, falling back to its own field when 0.
        if (data.vouchers?.valueType?.toLowerCase() === "absolute") {
          discountAmounts =
            Number(data.vouchers.value ?? 0) ||
            Number(data.vouchers.discountAmount ?? 0) ||
            0;
        } else if (data.vouchers?.valueType?.toLowerCase() === "fixed") {
          fixedPrices = Number(data.vouchers.value ?? 0) || fixedPrices;
        } else if (data.vouchers?.valueType?.toLowerCase() === "percentage") {
          // Prefer `value`; fall back to discountPercentage when value is 0.
          discountPercentages =
            Number(data.vouchers.value ?? 0) ||
            Number(data.vouchers.discountPercentage ?? 0) ||
            0;
        }

        const selectedVoucher = {
          promoCode: rewardId ?? "",
          menuGroup: valueTypes,
          itemID: voucherDetailId ?? "",
          itemName: data.vouchers.name ?? "",
          itemQty: (data.vouchers.quantity ?? 0).toString(),
          itemPrice: discount.toString() ?? "0",
          sizeID: "0",
          specialInstruction: "",
          minSpendingAmount: data.vouchers.minSpendingAmount ?? 0,
          voucherCode: data.vouchers.rewardCode ?? "",
          discountMenuItemCodes:
            data.vouchers.discountMenuItemCodes ??
            data.vouchers.menuItemCodes ??
            [],
          menuId: data.vouchers.menuId ?? "",
          voucherTypes: data.vouchers.voucherTypes ?? "",
          campaignId: data.vouchers.campaignId ?? "",
          voucherType: data.vouchers.voucherType ?? "",
          isAllMenuItem: data.vouchers.isAllMenuItem ?? false,
          menuItemCodes: data.vouchers.menuItemCodes ?? [],
          applyQuantity: data.vouchers.applyQuantity ?? 0,
          maxCapped: data.vouchers.maxCapped ?? 0,
          discountAmount: discountAmounts,
          discountPercentage: discountPercentages,
          fixedPrice: fixedPrices,
          absoluteAmount: discountAmounts,
          quantity: data.vouchers.quantity ?? 0,
          isLowestPrice: data.vouchers.isLowestPrice ?? false,
          valueType: data.vouchers.valueType ?? "",
          rewardType: data.vouchers.rewardType ?? "",
          includeToppingPrice: data.vouchers.includeToppingPrice ?? false,
          isBuyOneGetOne: data.vouchers.isBuyOneGetOne ?? false,
          type: "",
          isStackable: "N",
          priority: 99,
          storeList: data.vouchers.storeList ?? [],
          expiredAt: data.vouchers.expiredAt ?? new Date(),
          orderType: data.vouchers.orderType ?? [],
          actualApplyQuantity: data.vouchers.actualApplyQuantity ?? 0,
          productType: data.vouchers.productType ?? "",
          applicableProductType: data.vouchers.applicableProductType ?? "",
          menuCategoryId: data.vouchers.menuCategoryId ?? [],
          freeProductType: data.vouchers.freeProductType ?? "",
          freeMenuItemCodes: data.vouchers.freeMenuItemCodes ?? [],
          freeMenuCategoryId: data.vouchers.freeMenuCategoryId ?? [],
          purchaseQuantity: Number(data.vouchers.purchaseQuantity ?? 0),
          freeQuantity: Number(data.vouchers.freeQuantity ?? 0),
        };

        const baseList = (selectedVouchers ?? []).filter(
          (v) => v.isCampaign !== true,
        );

        const index = baseList.findIndex(
          (item) => item.campaignId === selectedVoucher.campaignId,
        );

        const isEmpty = baseList.length === 0;
        const isSameCampaign = index !== -1;
        const valueType = data.vouchers?.valueType?.toLowerCase() ?? "";

        const discounts = data.vouchers.discountAmount
          ? Number(data.vouchers.discountAmount)
          : Number(data.vouchers.discountPercentage);

        if (isEmpty) {
          if (valueType === "absolute") {
            setVoucherDiscount(discounts);
          } else if (valueType === "percentage") {
            setVoucherAmount(discounts);
          }
          setRewardType(data.vouchers.rewardType ?? "");
          toast.success(data.vouchers.message ?? "Voucher applied");
          setSelectedVouchers([selectedVoucher]);
          if (selectedVoucher.promoCode) {
            setDialogVoucher({
              discount: discount,
              valueType: valueTypes,
            });
            setSelectVoucherId("");
            setVoucherCode("");
            setPromoCode("");
            setIsSuccessDialogOpen(true);
          }
        } else if (isSameCampaign) {
          if (valueType === "absolute") {
            setVoucherDiscount(discounts);
          } else if (valueType === "percentage") {
            setVoucherAmount(discounts);
          }

          setRewardType(data.vouchers.rewardType ?? "");
          toast.success(data.vouchers.message ?? "Voucher applied");

          setSelectedVouchers((prev: SelectedVouchers[] | null) => {
            const list = prev ?? [];

            const isDuplicate = (v: SelectedVouchers) =>
              v.promoCode === selectedVoucher.promoCode &&
              v.voucherCode === selectedVoucher.voucherCode;

            const alreadyExists = list.some(isDuplicate);

            if (alreadyExists) {
              return list.map((v) => (isDuplicate(v) ? selectedVoucher : v));
            }

            return [...list, selectedVoucher];
          });
          if (selectedVoucher.promoCode) {
            setDialogVoucher({
              discount: discount,
              valueType: valueTypes,
            });
            setSelectVoucherId("");
            setVoucherCode("");
            setPromoCode("");
            setIsSuccessDialogOpen(true);
          }
        } else {
          if (!isSameCampaign) {
            toast.info(
              "Voucher are required to have the same campaign. Please select another voucher.",
            );
            setVoucherDiscount(0);
            setSelectVoucherId("");
          } else if (data.vouchers?.message) {
            toast.info(data.vouchers.message);
            setVoucherDiscount(0);
            setSelectVoucherId("");
          } else {
            toast.info(data.vouchers.message);
            setVoucherDiscount(0);
            setSelectVoucherId("");
          }
        }
      } else {
        toast.error(data.vouchers.message);
        setVoucherCode("");
        setVoucherDiscount(0);
        setSelectVoucherId("");
      }
    },
  });

  const applyPromoCode = api.post.applyPromoCode.useMutation({
    onSuccess: (data) => {
      if (data.reward?.success === true) {
        const promoCode = data?.reward?.rewardId ?? "";
        const valueType = data?.reward?.valueType ?? "";
        const isBuyOneGetOne = data?.reward?.isBuyOneGetOne ?? false;

        setPromoCode(promoCode);
        setValueTypes(valueType);
        handleApplyRewardAndClose(promoCode, isBuyOneGetOne);
      } else {
        setFailedMessageTitle(data.error ?? "");
        setFailedMessage(data.message ?? "");
        setIsFailedDialogOpen(true);
      }
    },
    onError: (error) => {
      console.error("Failed to apply promo code:", error);
    },
  });

  const handlePromoCodeApply = (onDone?: () => void) => {
    if (!voucherCode.trim()) {
      onDone?.();
      return;
    }

    const subTotals = cart.reduce(
      (total, item) =>
        item.isBlocked
          ? total
          : total + (item.fullPrice ?? 0) * (item.quantity || 1),
      0,
    );

    const menuCode = cart.map((item) => item.productCode);
    applyPromoCode.mutate(
      {
        rewardCode: voucherCode,
        menuCode: menuCode,
        subtotal: subTotals ?? 0,
        accountId: account ?? "",
        storeId: storeId ?? "",
      },
      {
        onSettled: () => onDone?.(),
      },
    );
  };

  const handleRemovePromoCode = (voucherId: string) => {
    setSelectedVouchers((prev) =>
      prev
        ? prev.filter(
            (v) =>
              !(v.rewardType === "code-based" && v.promoCode === voucherId),
          )
        : prev,
    );
    toast.success("Voucher has been removed.");
    setCodeBasedVoucher((prev) =>
      prev
        ? prev.filter(
            (v) =>
              !(v.voucherType === "code-based" && v.voucherId === voucherId),
          )
        : prev,
    );
  };

  useEffect(() => {
    if (!selectedVouchers || selectedVouchers.length === 0) {
      setSelectVoucherId("");
      return;
    }
    if (voucherResponse?.vouchers && voucherResponse.vouchers.length > 0) {
      const matchedStoreVouchers = voucherList.filter((v) =>
        selectedVouchers.some((sv) => sv.itemID === v.id),
      );
      if (matchedStoreVouchers.length > 0) {
        setSelectVoucherId(matchedStoreVouchers[0].id ?? "");
      }
    }
  }, [selectedVouchers, voucherList, voucherResponse?.vouchers]);

  useEffect(() => {
    return () => {
      if (closeTimeoutRef.current) {
        clearTimeout(closeTimeoutRef.current);
      }
    };
  }, []);

  useEffect(() => {
    if (isOpen) {
      closingRef.current = false;
      setIsClosing(false);
      document.body.style.overflow = "hidden";
      window.history.pushState({ sheet: "rewards" }, "");
    } else {
      document.body.style.overflow = "";
    }

    const handlePopState = (event: PopStateEvent) => {
      if (isOpen && !closingRef.current) {
        event.preventDefault();
        handleClose();
      }
    };

    window.addEventListener("popstate", handlePopState);
    return () => {
      document.body.style.overflow = "";
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen]);

  useEffect(() => {
    const selectedCodeBased = selectedVouchers?.find(
      (v) => v.rewardType === "code-based",
    );

    if (selectedCodeBased) {
      const discountAmount = selectedCodeBased.discountAmount ?? 0;
      const discountPercentage = selectedCodeBased.discountPercentage ?? 0;

      setCodeBasedVoucher([
        {
          voucherId: selectedCodeBased.promoCode ?? "",
          voucherName: selectedCodeBased.itemName ?? "",
          valueType: selectedCodeBased.valueType ?? "",
          voucherValue:
            discountAmount > 0 ? discountAmount : discountPercentage,
          voucherType: selectedCodeBased.rewardType ?? "",
          discountPercentage: selectedCodeBased.discountPercentage ?? 0,
        },
      ]);
      setOnCodeBasedVoucher(true);
    } else {
      setCodeBasedVoucher([]);
      setOnCodeBasedVoucher(false);
    }
  }, [selectedVouchers, isOpen]);

  const handleClose = useCallback(() => {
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
  }, [onClose]);

  const handleVoucherChecking = (promoCode: string) => {

    if ((selectedVouchers ?? []).some((v) => v.isBundleable === true)) {
      sessionStorage.setItem("bundleRemovalConfirmed", "1");
    }
    if (voucherCode) {
      setIsChangeVoucherDialogOpen(false);
      handlePromoCodeApply();
    } else if (selectVoucherId) {
      setIsChangeVoucherDialogOpen(false);
      handleApplyRewardAndClose(promoCode);
    }
  };

  const handleCheckVoucher = (promoCode: string) => {
    if (checkVoucherLockRef.current) return;
    checkVoucherLockRef.current = true;

    const appliedIds = (selectedVouchers ?? [])
      .filter((v) => v.isCampaign !== true)
      .map((v) => v.promoCode || v.itemID);
    const isSelectedVoucherApplied =
      !!selectVoucherId && appliedIds.includes(selectVoucherId);
    const isCodeBasedVoucher =
      selectedVouchers?.find((v) => v.rewardType === "code-based") ?? false;

    if (promoCode === "" && selectVoucherId === "" && isCodeBasedVoucher) {
      handleClose();
      checkVoucherLockRef.current = false;
    } else if (promoCode === "" && selectVoucherId === "") {
      setSelectedVouchers((prev) =>
        prev!.filter((voucher) => voucher.voucherType === "free item"),
      );
      handleClose();
      checkVoucherLockRef.current = false;
    } else if (promoCode === "" && isSelectedVoucherApplied) {
      handleClose();
      checkVoucherLockRef.current = false;
    } else if (appliedIds.length > 0) {
      setIsChangeVoucherDialogOpen(true);
      checkVoucherLockRef.current = false;
    } else if (promoCode) {
      handlePromoCodeApply(() => {
        checkVoucherLockRef.current = false;
      });
    } else if (selectVoucherId) {
      handleApplyRewardAndClose(promoCode, undefined, () => {
        checkVoucherLockRef.current = false;
      });
    } else {
      handleClose();
      checkVoucherLockRef.current = false;
    }
  };

  const handleApplyRewardAndClose = (
    promoCode: string,
    isBuyOneGetOne?: boolean,
    onDone?: () => void,
  ) => {
    setIsChangeVoucherDialogOpen(false);
    if (selectedVouchers && selectedVouchers?.length > 0) {
      setSelectedVouchers((prev) =>
        prev!.filter(
          (voucher) =>
            voucher.voucherType === "free item" || voucher.isCampaign === true,
        ),
      );
      setCodeBasedVoucher([]);
    }

    const menuItemList = cart.map((item) => ({
      categoryId: item.categoryID,
      menuId: item.id,
      menuCode: item.productCode,
      quantity: item.quantity,
      price: item.price,
      packageFee: item.packaging?.takeawayPrice ?? 0,
      toppingFee:
        (item.toppingPrice ?? 0) +
        (item.mealPrice ?? 0) +
        (item.mealToppingPrice ?? 0),
      campaignType: item.campaign ? "sotd" : "",
    }));

    const computedSubtotal = menuItemList.reduce(
      (sum, item) => sum + (item.price + item.toppingFee) * item.quantity,
      0,
    );

    if (selectVoucherId || promoCode) {
      selectVoucher.mutate(
        {
          promoCode: promoCode ?? "",
          accountId: account ?? "",
          menuItems: menuItemList,
          storeId: storeId ?? "",
          subtotal: computedSubtotal,
          actualDeliveryFee: deliveryFee ?? 0,
          actualDistance: deliveryDistance ?? 0,
          voucherDetailsId: selectVoucherId ?? "",
          orderDate: selectedDateTime
            ? new Date(new Date(selectedDateTime).getTime())
            : new Date(new Date().getTime()),
          isBuyOneGetOne: isBuyOneGetOne ?? false,
        },
        {
          onSettled: () => onDone?.(),
        },
      );

      handleClose();
    } else {
      handleClose();
      onDone?.();
    }
  };

  const handleSelectVoucher = (id: string) => {
    if (selectVoucherId === id) {
      setSelectVoucherId("");
    } else {
      setSelectVoucherId(id);
      setOnCodeBasedVoucher(false);
    }
  };

  function startBundleVoucher(voucher: FlowVoucher) {
    sessionStorage.setItem(
      "bundleVoucher",
      JSON.stringify({
        voucherId: voucher.voucherDetailsId || voucher.id,
        voucherData: voucher,
      }),
    );
    onClose();
    router.push(
      `/menudetail?item=${encodeURIComponent(
        voucher.menuItemCodes?.[0] ?? "",
      )}&voucher=1&bundle=1`,
    );
  }

  function startVoucherSelection(voucher: FlowVoucher) {
    if (voucher.isBundleable && voucher.menuItemCodes?.length) {
      startBundleVoucher(voucher);
      return;
    }
    setVoucherDraft(
      createVoucherDraft(voucher, cart, storeIds ?? "", orderType ?? "to-go"),
    );
    onClose();
    router.push("/rewards/use-voucher");
  }

  const renderVoucherCard = (voucher: StoreVoucher, isEligible: boolean) => {
    const isSelected = selectVoucherId === voucher.id;
    const isApplied = (selectedVouchers ?? []).some(
      (selectedVoucher) =>
        selectedVoucher.promoCode === voucher.id ||
        selectedVoucher.itemID === voucher.id ||
        selectedVoucher.itemID === voucher.voucherDetailsId,
    );
    return (
      <Accordion
        key={voucher.id}
        type="single"
        collapsible
        value={expandedVoucherId === voucher.id ? "voucher" : ""}
        onValueChange={(value) => setExpandedVoucherId(value ? voucher.id : "")}
        className={cn(
          "overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm",
          isSelected ? "border-2 border-tertiary" : "border-[#DEDEDE]",
        )}
      >
        <AccordionItem value="voucher" className="relative border-0">
          <div className="relative z-0 flex min-h-[150px] items-stretch">
            <button
              type="button"
              aria-pressed={isSelected || isApplied}
              onClick={() => {
                if (
                  isEligible &&
                  voucher.isBundleable &&
                  voucher.menuItemCodes?.length &&
                  !isApplied
                ) {
                  startBundleVoucher(voucher);
                  return;
                }
                handleSelectVoucher(voucher.id);
              }}
              className="flex min-h-[150px] min-w-0 flex-1 items-stretch text-left"
            >
              <div className="relative flex w-[40%] shrink-0 items-center justify-center overflow-hidden bg-tertiary">
                <img
                  src={voucher.imageUrlVoucher || theme?.data?.pointIcon}
                  alt=""
                  className="h-full min-h-[150px] w-full object-cover"
                />
              </div>

              <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-4 pb-12 pr-4">
                <span className="line-clamp-3 break-words text-base font-bold leading-tight text-primary-foreground">
                  {voucher.name}
                </span>
              </div>
            </button>

            <AccordionTrigger className="absolute bottom-0 right-0 z-0 w-auto justify-end gap-2 px-5 py-4 text-sm font-semibold text-primary-foreground hover:no-underline [&>svg]:h-4 [&>svg]:w-4 [&>svg]:text-tertiary">
              {translate("ViewTnC")}
            </AccordionTrigger>
          </div>

          {isSelected && (
            <span
              aria-label="Selected"
              className="absolute right-3 top-3 z-10 flex h-6 w-6 items-center justify-center rounded-full bg-tertiary text-primary"
            >
              <Check className="h-3.5 w-3.5" strokeWidth={3} />
            </span>
          )}

          <AccordionContent className="border-t border-[#DEDEDE]">
            <div className="space-y-4 px-4 pb-4 pt-3 text-primary-foreground">
              <section>
                <h4 className="text-base font-bold">Applicable Restaurant</h4>
                <p className="mt-1 text-sm">
                  {voucher.isAllStore
                    ? "All"
                    : voucher.voucherValidityStore?.[0]?.storeName ||
                      "Participating restaurants"}
                </p>
              </section>
              <section>
                <h4 className="text-base font-bold">How to Redeem</h4>
                <p className="mt-1 text-sm">
                  {voucher.minSpendingAmount > 0
                    ? `Spend at least RM ${Number(voucher.minSpendingAmount).toFixed(2)} to use this voucher.`
                    : voucher.menuItemCodes?.length
                      ? `Choose from ${voucher.menuItemCodes.length} eligible menu item${voucher.menuItemCodes.length === 1 ? "" : "s"}.`
                      : "Apply this voucher to your order."}
                </p>
              </section>
              <section>
                <h4 className="text-base font-bold">Terms and Conditions</h4>
                <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">
                  {(voucher.termAndCondition ?? []).map((term, index) => (
                    <li key={`${voucher.id}-term-${index}`}>{term}</li>
                  ))}
                </ul>
              </section>
            </div>
          </AccordionContent>

          {!isEligible && (
            <button
              type="button"
              onClick={() => startVoucherSelection(voucher)}
              className="flex w-full items-center justify-between gap-3 bg-tertiary-foreground px-4 py-3 text-left"
            >
              <span className="text-sm font-medium text-primary-foreground">
                Update your cart to use this voucher.
              </span>
              <ChevronRight className="h-6 w-6 shrink-0 text-primary-foreground" />
            </button>
          )}
        </AccordionItem>
      </Accordion>
    );
  };

  const renderCodeBasedCard = (reward: CodeBasedVoucher) => (
    <div
      className={cn(
        "overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm",
        onCodeBasedVoucher
          ? "border-2 border-tertiary"
          : "border border-[#DEDEDE]",
      )}
    >
      <div className="flex min-h-[150px] items-stretch">
        <div className="relative flex w-[40%] shrink-0 items-center justify-center overflow-hidden bg-tertiary">
          <img
            src={theme?.data?.pointIcon}
            alt=""
            className="h-full min-h-[150px] w-full object-cover"
          />
        </div>

        <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-3">
          <span className="line-clamp-3 text-base font-bold leading-tight text-primary-foreground">
            {reward.voucherName}
          </span>
          <div className="flex justify-end">
            <button
              className="flex h-9 w-9 items-center justify-center rounded-full bg-tertiary text-primary transition-colors hover:bg-tertiary/90"
              onClick={() => handleRemovePromoCode(reward.voucherId)}
              aria-label={translate("Remove")}
            >
              <Trash2 className="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>
    </div>
  );

  return (
    <>
      <div
        className={cn(
          "fixed inset-0 bg-primary-frtext-primary-foreground/60 z-50 transition-opacity duration-300",
          isOpen && !isClosing
            ? "opacity-100 pointer-events-auto"
            : "opacity-0 pointer-events-none",
        )}
        onClick={handleClose}
      />

      <div
        className={cn(
          "fixed right-0 top-0 z-50 h-full w-full max-w-md bg-primary shadow-xl transition-transform duration-300 ease-out isolate",
          isOpen && !isClosing ? "translate-x-0" : "translate-x-full",
        )}
      >
        <div className="flex flex-col h-full overflow-y-auto scrollbar-hide">
          <div className="sticky top-0 z-10 flex items-center bg-tertiary px-4 py-4">
            <button onClick={handleClose} className="mr-3" aria-label="Back">
              <ChevronLeft className="h-6 w-6 text-primary" />
            </button>
            <h1 className="flex-1 text-center text-[17px] font-bold text-primary">
              {translate("MyRewards")}
            </h1>
            <div className="w-6" />
          </div>

          <div className="bg-primary px-4 pt-5 pb-4">
            <div className="flex items-center gap-3">
              <input
                type="text"
                placeholder={translate("EnterPromoCode")}
                className="h-12 flex-1 min-w-0 rounded-full border border-[#E1E3E7] bg-primary px-5 text-base text-primary-foreground placeholder:text-primary-foreground/50 focus:outline-none focus:ring-2 focus:ring-tertiary"
                value={voucherCode}
                onChange={(e) => setVoucherCode(e.target.value)}
              />
              <Button
                variant="tertiary"
                className="flex-shrink-0 rounded-full px-6 py-6 font-bold text-base flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md disabled:opacity-50 disabled:cursor-not-allowed"
                onClick={() => handleCheckVoucher(voucherCode)}
                disabled={!voucherCode.trim()}
              >
                {translate("Apply")}
              </Button>
            </div>
          </div>

          <div className="flex-1 px-4 pb-24 pt-4">
            {codeBasedVoucher.length === 0 ? (
              <div className="space-y-6">
                <section className="space-y-3">
                  <h3 className="text-xs font-normal text-primary-foreground">
                    Available rewards
                  </h3>
                  {shouldShowVoucherSkeleton ? (
                    <div className="space-y-3">
                      <VoucherCardSkeleton />
                      <VoucherCardSkeleton />
                      <VoucherCardSkeleton />
                      <VoucherCardSkeleton />
                      <VoucherCardSkeleton />
                    </div>
                  ) : eligibleVouchers.length === 0 ? (
                    <p className="text-sm text-primary-foreground/60">
                      No vouchers can be applied to this cart yet.
                    </p>
                  ) : (
                    eligibleVouchers.map((voucher) =>
                      renderVoucherCard(voucher, true),
                    )
                  )}
                </section>

                {ineligibleVouchers.length > 0 && (
                  <section className="space-y-3">
                    <h3 className="text-xs font-normal text-primary-foreground">
                      Other rewards
                    </h3>
                    {ineligibleVouchers.map((voucher) =>
                      renderVoucherCard(voucher, false),
                    )}
                  </section>
                )}
              </div>
            ) : (
              <div className="space-y-6">
                <section className="space-y-3">
                  <h3 className="text-xs font-normal text-primary-foreground">
                    Applied Code Based Voucher
                  </h3>
                  {codeBasedVoucher.map((reward, index) => (
                    <div key={index}>{renderCodeBasedCard(reward)}</div>
                  ))}
                </section>

                <section className="space-y-3">
                  <h3 className="text-xs font-normal text-primary-foreground">
                    Available rewards
                  </h3>
                  {eligibleVouchers.length === 0 ? (
                    <p className="text-sm text-primary-foreground/60">
                      No vouchers can be applied to this cart yet.
                    </p>
                  ) : (
                    eligibleVouchers.map((voucher) =>
                      renderVoucherCard(voucher, true),
                    )
                  )}
                </section>

                {ineligibleVouchers.length > 0 && (
                  <section className="space-y-3">
                    <h3 className="text-xs font-normal text-primary-foreground">
                      Other rewards
                    </h3>
                    {ineligibleVouchers.map((voucher) =>
                      renderVoucherCard(voucher, false),
                    )}
                  </section>
                )}
              </div>
            )}
          </div>

          <div className="sticky bottom-0 border-t border-[#E1E1E1] bg-primary px-4 py-4 z-10">
            <Button
              variant="default"
              className="w-full py-7 rounded-full font-bold text-primary-foreground text-base flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md disabled:opacity-50 disabled:cursor-not-allowed"
              onClick={() => handleCheckVoucher("")}
            >
              {translate("Apply")}
            </Button>
          </div>
        </div>
      </div>

      <Dialog open={isSuccessDialogOpen} onOpenChange={setIsSuccessDialogOpen}>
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
          <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
            {translate("RedeemedSuccessfully")}
          </div>
          <div className="text-primary-foreground mx-auto text-center">
            {translate("VoucherApplied")}
          </div>
          <div className="flex flex-row justify-center items-end flex-grow">
            <DialogClose asChild>
              <Button
                className="w-full h-12 rounded-full text-secondary-foreground bg-primary border border-secondary"
                onClick={() => {
                  setIsSuccessDialogOpen(false);
                }}
              >
                {translate("ViewCart")}
              </Button>
            </DialogClose>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={isFailedDialogOpen} onOpenChange={setIsFailedDialogOpen}>
        <DialogContent className="max-w-xs bg-primary rounded-[32px]">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/ErrorExclamationMark.svg"
                className="w-auto h-auto mx-auto"
                alt="ErrorExclamationMark"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
            {failedMessageTitle}
          </div>
          <div className="text-primary-foreground mx-auto text-center">
            {failedMessage}
          </div>
        </DialogContent>
      </Dialog>

      <Dialog
        open={isChangeVoucherDialogOpen}
        onOpenChange={setIsChangeVoucherDialogOpen}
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
          {selectedVouchers?.some((voucher) => voucher.isBundleable === true) && (
            <div className="text-primary-foreground mx-auto text-center text-sm mt-1 px-2">
              Your{" "}
              {selectedVouchers.find((voucher) => voucher.isBundleable === true)
                ?.itemName || "bundle voucher"}{" "}
              selection will be taken out of your bag.
            </div>
          )}
          <Button
            variant="default"
            className="mt-4 w-full h-12 rounded-full font-bold transition-all duration-150 hover:scale-[1.02] hover:shadow-md active:scale-95"
            onClick={() => handleVoucherChecking("")}
          >
            Continue
          </Button>
          <button
            onClick={() => setIsChangeVoucherDialogOpen(false)}
            className="mx-auto mt-1 text-sm font-semibold text-primary-foreground underline underline-offset-2 transition-opacity duration-150 hover:opacity-60"
          >
            Cancel
          </button>
        </DialogContent>
      </Dialog>
    </>
  );
}

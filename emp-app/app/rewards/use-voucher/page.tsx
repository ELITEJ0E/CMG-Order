"use client";

import { useEffect, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { ChevronLeft, Minus, Plus, Check, X } from "lucide-react";
import Cookies from "js-cookie";
import { useAppContext } from "@/app/context/AppContext";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import {
  createVoucherDraft,
  eligibleVoucherItems,
  mergeVoucherDraft,
  rebaseVoucherDraft,
  voucherEligibility,
  voucherFreeQuantities,
  voucherId,
  voucherMenuItems,
  voucherMinSpendSubtotal,
  voucherRule,
} from "@/lib/voucherFlow";
import {
  getBuyItems,
  getFreeItems,
  hasFreeRuleFor,
  isPurchaseAndFreeItem,
  lowestPriceItemIds,
} from "@/lib/voucherRules";
import { toSelectedVoucher } from "@/lib/selectedVoucher";
import OutletSheet from "@/app/home/SelectOutletSheet";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";
import type { MenuItemProps } from "@/models/menuItemModel";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { Sheet, SheetContent, SheetTitle, SheetDescription } from "@/components/ui/sheet";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { FlowVoucher } from "@/lib/voucherFlow";

function voucherImageUrl(
  voucher?: Pick<FlowVoucher, "imageUrlOrder" | "imageUrlVoucher">,
) {
  const imagePath = voucher?.imageUrlOrder ?? voucher?.imageUrlVoucher;
  if (!imagePath) return null;
  if (/^https?:\/\//i.test(imagePath)) return imagePath;

  const bucket = process.env.NEXT_PUBLIC_REWARD_BUCKET?.replace(/\/$/, "");
  return bucket ? `${bucket}/${imagePath.replace(/^\//, "")}` : imagePath;
}

function readableSelection(value: unknown): string {
  if (typeof value === "string" || typeof value === "number")
    return String(value).trim();
  if (Array.isArray(value))
    return value.map(readableSelection).filter(Boolean).join(", ");
  if (value && typeof value === "object") {
    const selection = value as Record<string, unknown>;
    for (const key of ["ingredientName", "name", "label", "title", "value"])
      if (selection[key] !== undefined)
        return readableSelection(selection[key]);
  }
  return "";
}

function getToppingNames(item: MenuItemProps): string {
  const qtyByCode = new Map<string, number>();
  (item.toppingList ?? item.topping?.toppingList ?? "")
    .split(",")
    .filter(Boolean)
    .forEach((entry) => {
      const [code, quantity] = entry.split(":");
      if (code) qtyByCode.set(code.trim(), Number.parseInt(quantity, 10) || 1);
    });

  const toppingByCode = new Map(
    [
      ...(item.topping?.baseToppingList ?? []),
      ...(item.topping?.additionalToppingList ?? []),
    ].map((topping) => [topping.ingredientCode, topping]),
  );
  const names = (item.toppingName ?? item.topping?.toppingName ?? "")
    .split(",")
    .filter(Boolean)
    .map((entry) => {
      const separator = entry.indexOf(":");
      const code = separator >= 0 ? entry.slice(0, separator).trim() : "";
      const name = (separator >= 0 ? entry.slice(separator + 1) : entry)
        .trim()
        .replace(/\s*x\d+$/i, "");
      const topping = toppingByCode.get(code);
      const quantity = qtyByCode.get(code) ?? 1;
      const price = Number(topping?.unitPrice ?? 0);
      return `${quantity}x ${name}${price > 0 ? ` (+${price.toFixed(2)})` : ""}`;
    });
  return names.join("\n");
}

function VoucherCardSkeleton() {
  return (
    <div className="relative overflow-hidden rounded-2xl border border-[#dedede] bg-primary p-4">
      <div className="flex items-center gap-3">
        <Skeleton className="h-16 w-16 shrink-0 rounded-xl" />
        <div className="flex-1 space-y-2">
          <Skeleton className="h-4 w-3/4 rounded-md" />
          <Skeleton className="h-3 w-1/2 rounded-md" />
        </div>
        <Skeleton className="h-5 w-5 shrink-0 rounded-full" />
      </div>
      <div className="mt-4">
        <Skeleton className="h-3 w-24 rounded-md" />
      </div>
    </div>
  );
}

function MenuItemSkeleton() {
  return (
    <div className="flex w-full items-center gap-3 border-b border-[#dedede] px-4 py-4 last:border-b-0">
      <Skeleton className="h-12 w-12 shrink-0 rounded-lg" />
      <div className="flex-1 space-y-2">
        <Skeleton className="h-4 w-3/4 rounded-md" />
        <Skeleton className="h-3 w-1/3 rounded-md" />
      </div>
      <Skeleton className="h-8 w-8 shrink-0 rounded-full" />
    </div>
  );
}

export default function UseVoucher() {
  const defaultImage = `${process.env.NEXT_PUBLIC_PRODUCT_IMAGE_BUCKET}ItemDefaultImage.svg`;
  const router = useRouter();
  const theme = useTheme();
  const {
    voucherDraft: storedDraft,
    setVoucherDraft,
    cart,
    setCart,
    selectedPickupOutlet,
    orderType,
    setOrderType,
    selectedDateTime,
    deliveryFee,
    deliveryDistance,
    setSelectedVouchers,
    setVoucherDiscount,
    setVoucherAmount,
    setRewardType,
    setValueType,
    setMaxCapped,
    setMenuItemCodes,
    setComboMealsDataCache,
    setPendingMenuMode,
    setPendingSelectedComboMeal,
    isPickupOutletValid,
  } = useAppContext();
  const draft = storedDraft ? rebaseVoucherDraft(storedDraft, cart) : null;
  useEffect(() => {
    if (draft !== storedDraft) {
      setVoucherDraft((previous) => previous === storedDraft ? draft : previous);
    }
  }, [draft, storedDraft, setVoucherDraft]);
  const [error, setError] = useState("");
  const [menuCategoryFilter, setMenuCategoryFilter] = useState<number | "all">(
    "all",
  );
  const [showOutlet, setShowOutlet] = useState(false);
  const [showFreeItemSheet, setShowFreeItemSheet] = useState(false);
  const [showDiscardDialog, setShowDiscardDialog] = useState(false);
  useEffect(() => {
    // Hardware/gesture back closes the open sheet instead of leaving the page.
    // The real back press still consumes history — expected, since closing
    // here happens as part of the navigation that back press already started.
    const onPopState = () => setShowFreeItemSheet(false);
    window.addEventListener("popstate", onPopState);
    return () => window.removeEventListener("popstate", onPopState);
  }, []);
  const showVouchers = false;
  const [busy, setBusy] = useState(false);
  const [voucherImageFailed, setVoucherImageFailed] = useState(false);
  const [isVoucherDetailsExpanded, setIsVoucherDetailsExpanded] =
    useState(false);
  const committing = useRef(false);
  const scrollerRef = useRef<HTMLDivElement | null>(null);
  const chipBarRef = useRef<HTMLDivElement | null>(null);
  const [chipsPinned, setChipsPinned] = useState(false);
  const latestCart = useRef(cart);
  latestCart.current = cart;
  const active = useRef(true);
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);
  const account = Cookies.get("accountId") ?? "";
  const storeId = selectedPickupOutlet?.id ?? "";
  const selectedOrderType = orderType ?? "to-go";

  useEffect(() => {
    if (!isPickupOutletValid()) setShowOutlet(true);
  }, [isPickupOutletValid]);
  const selectedVoucherImage = voucherImageUrl(draft?.voucher);
  useEffect(() => {
    setVoucherImageFailed(false);
  }, [selectedVoucherImage]);
  const date = selectedDateTime ? new Date(selectedDateTime) : new Date();
  const [menuDate] = useState(() => new Date().toISOString());
  const orderDateTime = new Date(
    new Date(selectedDateTime ?? menuDate).getTime() + 8 * 60 * 60 * 1000,
  )
    .toISOString()
    .replace("Z", "");
  const options = { storeId, orderType: selectedOrderType, date };
  const selection = api.post.selectVoucher.useMutation();
  const menu = api.get.getAllCateogories.useQuery(
    {
      storeid: storeId,
      lang: "EN",
      orderType: selectedOrderType === "eat-in" ? "EATIN" : "PICKUP",
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      orderDateTime,
    },
    { enabled: isPickupOutletValid(), staleTime: 60_000, refetchOnWindowFocus: false },
  );
  const timeControls = api.get.getMenuTimeControlProducts.useQuery(
    {
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      orderType: selectedOrderType === "eat-in" ? "EATIN" : "PICKUP",
    },
    { enabled: !!storeId, refetchOnWindowFocus: false },
  );
  const voucherDetails = api.get.getVoucherDetails.useQuery(
    { voucherId: draft ? voucherId(draft.voucher) : "" },
    {
      enabled: !!account && !!draft && !!voucherId(draft.voucher),
      refetchOnWindowFocus: false,
    },
  );
  const currentStoreVoucher = voucherDetails.data?.success
    ? (voucherDetails.data as unknown as FlowVoucher)
    : undefined;
  const voucherOptions = currentStoreVoucher ? [currentStoreVoucher] : [];
  const rulesUpdating =
    !!draft &&
    !!currentStoreVoucher &&
    JSON.stringify({ ...draft.voucher, ...currentStoreVoucher }) !==
      JSON.stringify(draft.voucher);
  // Store-specific data can include newer rules than the Rewards card response.
  useEffect(() => {
    if (!draft || !currentStoreVoucher) return;
    const current = currentStoreVoucher;
    if (!current) return;
    const voucher = voucherRule({ ...draft.voucher, ...current });
    if (JSON.stringify(voucher) !== JSON.stringify(draft.voucher)) {
      setVoucherDraft((previous) => {
        if (!previous) return null;
        const newlyEligible = eligibleVoucherItems(voucher, cart).filter(
          (item) =>
            !previous.originalItems.some((original) => original.id === item.id),
        );
        return {
          ...previous,
          voucher,
          items: [
            ...eligibleVoucherItems(voucher, previous.items),
            ...structuredClone(newlyEligible),
          ],
          originalItems: [
            ...eligibleVoucherItems(voucher, previous.originalItems),
            ...structuredClone(newlyEligible),
          ],
        };
      });
    }
  }, [currentStoreVoucher, draft, cart, setVoucherDraft]);
  const products = (menu.data?.categories ?? []).flatMap((category) =>
    category.products.map((product) => ({
      ...product,
      category: category.categoryDisplayName || category.categoryName,
      categoryID: Number(category.categoryId),
    })),
  );
  const referenceTime = date.toLocaleTimeString("en-GB", {
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
    timeZone: "Asia/Kuala_Lumpur",
  });
  const availableProducts = products.filter((product) => {
    const controls =
      timeControls.data?.menuTimeControlProducts.filter(
        (control) => control.productCode === product.productCode,
      ) ?? [];
    return (
      product.isNotBlock === "A" &&
      (!controls.length ||
        controls.some(
          (control) =>
            referenceTime >= control.validStartNow &&
            referenceTime <= control.validEndNow,
        ))
    );
  });

  useEffect(() => {
    // Clearing draft after a successful apply must not trigger the fallback
    // history navigation before checkout navigation completes.
    if (!draft && !showVouchers && !committing.current) router.back();
  }, [draft, showVouchers, router]);

  // Rebase only when the ordering context changes; additions never touch the real cart.
  useEffect(() => {
    if (draft && !orderType) setOrderType(draft.orderType);
    if (
      draft &&
      storeId &&
      (draft.storeId !== storeId || draft.orderType !== selectedOrderType)
    ) {
      setVoucherDraft(
        createVoucherDraft(draft.voucher, cart, storeId, selectedOrderType),
      );
      setError("");
    }
  }, [
    draft,
    storeId,
    selectedOrderType,
    orderType,
    setOrderType,
    cart,
    setVoucherDraft,
  ]);

  const merged = draft ? mergeVoucherDraft(draft, cart) : cart;
  const status = draft
    ? voucherEligibility(draft.voucher, merged, options)
    : null;

  const discountedItemIds = draft
    ? lowestPriceItemIds(draft.voucher, merged)
    : null;
  const selectedItems = draft
    ? discountedItemIds
      ? draft.items.filter((item) => discountedItemIds.has(String(item.id)))
      : draft.items
    : [];
  const freeRule =
    draft && hasFreeRuleFor(draft.voucher) ? draft.voucher : null;
  const freeQuantities = draft
    ? voucherFreeQuantities(draft.voucher, merged)
    : new Map<string, number>();

  const visibleItems = selectedItems.flatMap((item) => {
    const freeQuantity = freeQuantities.get(item.id) ?? 0;
    const paidRow = { ...item, isFreeItem: false };
    if (!freeQuantity) return [paidRow];
    const freeRow = { ...item, quantity: freeQuantity, isFreeItem: true };
    return item.quantity > freeQuantity
      ? [freeRow, { ...paidRow, quantity: item.quantity - freeQuantity }]
      : [freeRow];
  });
  const selectedFreeQuantity = selectedItems.reduce(
    (sum, item) => sum + (freeQuantities.get(item.id) ?? 0),
    0,
  );
  const hasRequiredFreeSelections =
    !freeRule || selectedFreeQuantity >= (status?.required.free ?? 1);

    const minSpendAmount = Number(draft?.voucher.minSpendingAmount) || 0;
  const minSpendRemaining = Math.max(
    0,
    minSpendAmount - (status?.subtotal ?? 0),
  );
  const minSpendUnmet = minSpendAmount > 0 && minSpendRemaining > 0;
  const normalizedFreeCategoryIds = (draft?.voucher.freeMenuCategoryId ?? [])
    .map(Number)
    .sort((a, b) => a - b);
  const normalizedPurchaseCategoryIds = (draft?.voucher.menuCategoryId ?? [])
    .map(Number)
    .sort((a, b) => a - b);
  const usesSharedCategoryChooser =
    draft?.voucher.productType?.toLowerCase() === "category" &&
    normalizedFreeCategoryIds.length > 0 &&
    normalizedFreeCategoryIds.length === normalizedPurchaseCategoryIds.length &&
    normalizedFreeCategoryIds.every(
      (categoryId, index) => categoryId === normalizedPurchaseCategoryIds[index],
    );
  const distinctFreeProducts = freeRule
    ? [
        ...new Map(
          getFreeItems(freeRule, availableProducts)
            .filter(
              (product) =>
                !usesSharedCategoryChooser ||
                !isPurchaseAndFreeItem(freeRule, product),
            )
            .map((product) => [
              product.productCode,
              product,
            ]),
        ).values(),
      ]
    : [];
  const missingFreeItems =
    !hasRequiredFreeSelections && !usesSharedCategoryChooser
      ? distinctFreeProducts
      : [];

  const usesFreeItemSheet =
    freeRule !== null &&
    distinctFreeProducts.length > 0 &&
    !usesSharedCategoryChooser &&
    (freeRule.freeMenuItemCodes?.length ?? 0) !== 1;
  const missingFreeQuantity = Math.max(0, (status?.required.free ?? 0) - selectedFreeQuantity);
  const itemsForVoucherCount = selectedItems.length;
  const itemsNeeded = Math.max(
    0,
    freeRule
      ? Math.max(
          (status?.required.buy ?? 1) - (status?.buyQuantity ?? 0),
          distinctFreeProducts.length && !usesSharedCategoryChooser
            ? 0
            : (status?.required.free ?? 1) - selectedFreeQuantity,
          (status?.required.total ?? 2) - (status?.quantity ?? 0) -
            (distinctFreeProducts.length && !usesSharedCategoryChooser
              ? missingFreeQuantity
              : 0),
        )
      : (status?.required.total ?? 1) - (status?.quantity ?? 0),
  );
  const blockers =
    status?.reasons.filter(
      (reason) =>
        !reason.startsWith("Choose ") && !reason.startsWith("Minimum spend"),
    ) ?? [];
  const candidates = draft
    ? freeRule
      ? [
          ...getBuyItems(draft.voucher, availableProducts),
          ...getFreeItems(draft.voucher, availableProducts),
        ]
      : eligibleVoucherItems(draft.voucher, availableProducts)
    : [];
  const purchaseCandidates = draft && freeRule
    ? getBuyItems(draft.voucher, availableProducts)
    : candidates;
  const uniqueCandidates = [
    ...new Map(
      candidates.map((product) => [product.productCode, product]),
    ).values(),
  ];

  const groupByCategory =
    !!draft &&
    draft.voucher.productType?.toLowerCase() === "category";
  const freeCategoryIds = (draft?.voucher.freeMenuCategoryId ?? [])
    .map(Number)
    .filter(Number.isFinite);
  const purchaseCategoryIds = (draft?.voucher.menuCategoryId ?? [])
    .map(Number)
    .filter(Number.isFinite);
  const categorySelectionCandidates =
    groupByCategory
      ? availableProducts.filter((item) => {
            const isConfiguredCategory = purchaseCategoryIds.includes(
              Number(item.categoryID),
            );
            return draft?.voucher.applicableProductType?.toLowerCase() ===
              "excluded"
              ? !isConfiguredCategory
              : isConfiguredCategory;
          })
      : uniqueCandidates;
  const candidateCategories = [
    ...new Map(
      categorySelectionCandidates
        .filter((item) => item.categoryID !== undefined)
        .map((item) => {
          const id = Number(item.categoryID);
          return [id, { id, name: item.category ?? String(id) }];
        }),
    ).values(),
  ];
  const categoryFilter =
     candidateCategories.some((category) => category.id === menuCategoryFilter)
      ? menuCategoryFilter
      : "all";
  const filteredCandidates =
    categoryFilter === "all"
      ? categorySelectionCandidates
      : categorySelectionCandidates.filter(
          (item) => Number(item.categoryID) === categoryFilter,
        );
  const currency = theme?.data?.currency ?? "RM";
  const voucherValue = Number(draft?.voucher.value ?? 0);
  const voucherValueType = draft?.voucher.valueType?.toLowerCase();
  const freeSelectionBadge =
    voucherValueType === "percentage" && voucherValue < 100
      ? `${voucherValue}% OFF`
      : (voucherValueType === "absolute" || voucherValueType === "fixed") &&
          voucherValue > 0
        ? `${currency} ${voucherValue} OFF`
        : "FREE";
  const draftVoucherId = draft ? voucherId(draft.voucher) : "";

  useEffect(() => {
    setMenuCategoryFilter("all");
  }, [draftVoucherId]);

  // Flip the category bar to full-bleed while it is pinned under the header.
  useEffect(() => {
    const scroller = scrollerRef.current;
    if (!scroller) return;
    let raf = 0;
    const update = () => {
      raf = 0;
      const bar = chipBarRef.current;
      if (!bar) return;
      setChipsPinned(bar.getBoundingClientRect().top <= 0.5);
    };
    const onScroll = () => {
      if (!raf) raf = requestAnimationFrame(update);
    };
    scroller.addEventListener("scroll", onScroll, { passive: true });
    update();
    return () => {
      scroller.removeEventListener("scroll", onScroll);
      if (raf) cancelAnimationFrame(raf);
    };
  }, []);
  // Loading flags
  const isLoadingVouchers = voucherDetails.isLoading;
  const isLoadingMenu = menu.isLoading || timeControls.isLoading || !storeId;
  const isLoadingItemsList =
    voucherDetails.isFetching || rulesUpdating || busy;

  async function confirm() {
    if (
      !draft ||
      committing.current ||
      rulesUpdating ||
      !storeId ||
      !account ||
      !status?.eligible ||
      !hasRequiredFreeSelections ||
      draft.storeId !== storeId ||
      draft.orderType !== selectedOrderType
    )
      return;
    committing.current = true;
    setBusy(true);
    setError("");
    const cartSnapshot = JSON.stringify(cart);
    try {
      const finalCart = mergeVoucherDraft(draft, cart);
      const result = await selection.mutateAsync({
        accountId: account,
        storeId,
        voucherDetailsId: voucherId(draft.voucher),
        menuItems: voucherMenuItems(finalCart),
        subtotal: voucherMinSpendSubtotal(draft.voucher, finalCart),
        actualDeliveryFee: deliveryFee ?? 0,
        actualDistance: deliveryDistance ?? 0,
        orderDate: date,
        isBuyOneGetOne: draft.voucher.isBuyOneGetOne ?? false,
      });
      if (!result.vouchers.success)
        throw new Error(
          result.vouchers.message || "This voucher cannot be applied yet.",
        );
      if (!active.current) return;
      if (JSON.stringify(latestCart.current) !== cartSnapshot)
        throw new Error(
          "Your cart changed while validating. Please review and try again.",
        );

      // Validate response has required fields
      if (!result.vouchers || typeof result.vouchers !== "object") {
        console.error("Invalid voucher response:", result);
        throw new Error("Server returned invalid voucher data. Please try again.");
      }

      const applied = toSelectedVoucher(result.vouchers, draft.voucher);
      setCart(finalCart);
      setSelectedVouchers([applied]);
      setVoucherDiscount(applied.discountAmount);
      setVoucherAmount(applied.discountPercentage);
      setRewardType(applied.rewardType ?? "");
      setValueType(applied.valueType ?? "");
      setMaxCapped(applied.maxCapped ?? 0);
      setMenuItemCodes(applied.menuItemCodes ?? []);
      setVoucherDraft(null);
      setBusy(false);
      // Keep commit lock set until route navigation unmounts this page. This
      // prevents the draft-cleared fallback effect from calling router.back().
      // Let checkout restore this flow when user presses back, without changing
      // auth redirect behavior for other ways of entering checkout.
      router.push("/checkout");
    } catch (cause) {
      setError(
        cause instanceof Error
          ? cause.message
          : "Unable to apply voucher. Please try again.",
      );
      committing.current = false;
      setBusy(false);
    }
  }

  function openItem(item: { id?: string; productCode: string }, edit = false, isFree = false, replacement?: MenuItemProps) {
    if (busy) return;
    setShowFreeItemSheet(false);
    sessionStorage.setItem("selectedMenuItem", JSON.stringify(item));
    setComboMealsDataCache(null);
    setPendingMenuMode("ala-carte");
    setPendingSelectedComboMeal(null);
    const url = `/menudetail?item=${encodeURIComponent(item.productCode)}&voucher=1&mode=ala-carte${isFree ? "&free=1" : ""}${edit && item.id ? `&edit=true&editId=${encodeURIComponent(item.id)}` : ""}${replacement ? `&replaceFreeId=${encodeURIComponent(replacement.id)}&replaceFreeQuantity=${replacement.quantity}` : ""}`;
    router.push(url);
  }

  function changeQuantity(item: MenuItemProps, delta: number) {
    if (busy || !draft) return;
    const minimum = draft.originalItems.some(
      (original) => original.id === item.id,
    )
      ? 1
      : 0;
    if (item.quantity + delta < minimum || (delta > 0 && status?.eligible))
      return;
    setVoucherDraft(
      (previous) =>
        previous && {
          ...previous,
          items: previous.items
            .map((row) =>
              row.id === item.id
                ? { ...row, quantity: row.quantity + delta }
                : row,
            )
            .filter((row) => row.quantity > 0),
        },
    );
  }

  const draftHasChanges = (() => {
    if (!draft) return false;
    const byId = (a: MenuItemProps, b: MenuItemProps) =>
      String(a.id).localeCompare(String(b.id));
    return (
      JSON.stringify([...draft.items].sort(byId)) !==
      JSON.stringify([...draft.originalItems].sort(byId))
    );
  })();

  if (!draft && !showVouchers) return null;

  return (
    <main className="mx-auto flex h-dvh max-w-md flex-col overflow-hidden bg-[#f5f5f5] text-primary-foreground select-none">
      <header className="z-20 flex shrink-0 items-center bg-primary px-4 pb-4 pt-[calc(env(safe-area-inset-top)+1rem)]  ">
        <button
          aria-label="Back to rewards"
          className="rounded-full p-2 text-primary-foreground"
          disabled={busy}
          onClick={() => {
            if (draftHasChanges) setShowDiscardDialog(true);
            else window.history.back();
          }}
        >
          <ChevronLeft className="h-6 w-6" />
        </button>
        <h1 className="flex-1 text-center text-lg font-bold">
          {showVouchers ? "Available vouchers" : "Use Voucher"}
        </h1>
        <span className="w-9" />
      </header>
      <div
        ref={scrollerRef}
        className="voucher-scroll flex-1 overflow-y-auto px-6 pb-6"
      >
        {showVouchers ? (
          <div className="space-y-3 pt-5">
            {isLoadingVouchers && (
              <>
                <VoucherCardSkeleton />
                <VoucherCardSkeleton />
                <VoucherCardSkeleton />
                <VoucherCardSkeleton />
              </>
            )}
            {voucherDetails.isError && (
              <p role="alert" className="text-sm">
                Unable to load vouchers.{" "}
                <button
                  className="underline"
                  onClick={() => void voucherDetails.refetch()}
                >
                  Try again
                </button>
              </p>
            )}
            {!isLoadingVouchers &&
              voucherOptions.map((voucher) => (
                <div
                  key={voucherId(voucher)}
                  className="relative select-none overflow-hidden rounded-2xl border border-[#dedede] bg-primary"
                >
                  <button
                    className="flex w-full items-center gap-3 p-4 text-left after:absolute after:inset-0 "
                    onClick={() => {
                      setVoucherDraft(
                        createVoucherDraft(
                          voucher,
                          cart,
                          storeId,
                          selectedOrderType,
                        ),
                      );
                      setError("");
                      window.history.pushState(
                        null,
                        "",
                        "/rewards/use-voucher?view=items",
                      );
                    }}
                  >
                    {voucherImageUrl(voucher) && (
                      <img
                        src={voucherImageUrl(voucher) ?? undefined}
                        alt=""
                        className="h-16 w-16 rounded-xl object-cover"
                      />
                    )}
                    <span className="flex-1 font-bold">{voucher.name}</span>
                    <Plus className="h-5 w-5 text-tertiary" />
                  </button>
                  <Accordion
                    type="single"
                    collapsible
                    className="relative z-10 px-4 pb-3"
                  >
                    <AccordionItem value="terms" className="border-0">
                      <AccordionTrigger className="py-2 text-xs font-semibold text-tertiary">
                        View T&amp;Cs
                      </AccordionTrigger>
                      <AccordionContent className="select-text">
                        <ul className="list-disc space-y-2 pl-4 text-sm">
                          {(voucher.termAndCondition ?? []).map(
                            (term, index) => (
                              <li key={index}>{term}</li>
                            ),
                          )}
                        </ul>
                      </AccordionContent>
                    </AccordionItem>
                  </Accordion>
                </div>
              ))}
            {!isLoadingVouchers &&
              !voucherDetails.isError &&
              !voucherOptions.length && (
                <p>No vouchers available at this outlet.</p>
              )}
          </div>
        ) : (
          <>
            <Accordion
              type="single"
              collapsible
              value={isVoucherDetailsExpanded ? "voucher-details" : ""}
              onValueChange={(value) =>
                setIsVoucherDetailsExpanded(value === "voucher-details")
              }
              className="my-3 overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm"
            >
              <AccordionItem value="voucher-details" className="border-0">
                <AccordionTrigger className="min-h-[112px] items-stretch p-0 text-left hover:no-underline [&>svg]:mb-3 [&>svg]:mr-3 [&>svg]:h-5 [&>svg]:w-5 [&>svg]:self-end [&>svg]:text-tertiary">
                  <div className="flex w-[36%] shrink-0 items-center justify-center overflow-hidden bg-tertiary">
                    {selectedVoucherImage && !voucherImageFailed ? (
                      <img
                        src={selectedVoucherImage}
                        alt=""
                        className="h-full min-h-[112px] w-full object-cover"
                        onError={() => setVoucherImageFailed(true)}
                      />
                    ) : (
                      <img
                        src={theme?.data?.pointIcon}
                        alt=""
                        className="h-full w-full object-cover"
                      />
                    )}
                  </div>
                  <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-3">
                    <h2 className="line-clamp-3 text-base font-bold leading-tight">
                      {draft?.voucher.name}
                    </h2>
                    <span className="mt-2 flex items-center justify-end text-sm font-semibold">
                      View T&amp;Cs
                    </span>
                  </div>
                </AccordionTrigger>{" "}
                <AccordionContent className="border-t border-[#d8d8d8] select-text">
                  {draft && (
                    <div className="space-y-4 px-4 pb-4 pt-3">
                      <section>
                        <h3 className="text-base font-bold">
                          Applicable Restaurant
                        </h3>
                        <p className="mt-1 text-sm">
                          {draft.voucher.isAllStore
                            ? "All"
                            : draft.voucher.voucherValidityStore?.[0]
                                ?.storeName || "Participating restaurants"}
                        </p>
                      </section>
                      {(() => {
                        const rawInstructions = draft.voucher.howToRedeem;
                        const instructions = Array.isArray(rawInstructions)
                          ? rawInstructions.filter((line) => line.trim())
                          : typeof rawInstructions === "string" && rawInstructions.trim()
                            ? [rawInstructions.trim()]
                            : [];
                        const terms = (draft.voucher.termAndCondition ?? []).filter(
                          (term) => term.trim(),
                        );

                        return (
                          <>
                            {instructions.length > 0 && (
                              <section>
                                <h3 className="text-base font-bold">How to Redeem</h3>
                                {instructions.length === 1 ? (
                                  <p className="mt-1 text-sm">{instructions[0]}</p>
                                ) : (
                                  <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">
                                    {instructions.map((instruction, index) => (
                                      <li key={`${voucherId(draft.voucher)}-redeem-${index}`}>
                                        {instruction}
                                      </li>
                                    ))}
                                  </ul>
                                )}
                              </section>
                            )}
                            {terms.length > 0 && (
                              <section>
                                <h3 className="text-base font-bold">
                                  Terms and Conditions
                                </h3>
                                <ul className="mt-1 list-disc space-y-1 pl-5 text-sm">
                                  {terms.map((term, index) => (
                                    <li key={`${voucherId(draft.voucher)}-${index}`}>
                                      {term}
                                    </li>
                                  ))}
                                </ul>
                              </section>
                            )}
                          </>
                        );
                      })()}
                    </div>
                  )}
                </AccordionContent>
              </AccordionItem>
            </Accordion>

            {!storeId && (
              <button
                className="mb-4 text-left text-xs font-semibold text-tertiary"
                disabled={busy}
                onClick={() => setShowOutlet(true)}
              >
                Select an outlet to see available items
              </button>
            )}

            {(visibleItems.length > 0 || missingFreeItems.length > 0) && (
              <Accordion
                type="single"
                collapsible
                defaultValue="items"
                className="mb-5 overflow-hidden rounded-2xl bg-primary shadow-sm"
              >
                <AccordionItem value="items" className="border-0">
                  <AccordionTrigger className="px-4 py-3 text-left text-sm font-bold hover:no-underline [&>svg]:h-4 [&>svg]:w-4 [&>svg]:text-tertiary">
                    <span>Items for This Voucher ({itemsForVoucherCount})</span>
                  </AccordionTrigger>
                  <AccordionContent className="border-t border-[#dedede] pb-0 [&>div]:pb-0">
                    <div>
                      {usesFreeItemSheet && missingFreeItems.length > 0 && (
                        <button type="button" disabled={busy || isLoadingMenu} onClick={() => setShowFreeItemSheet(true)} className="flex w-full items-center gap-3 border-b border-[#dedede] px-4 py-3 text-left disabled:opacity-50">
                          <img src={defaultImage} alt="" className="h-14 w-14 shrink-0 object-contain" />
                          <span className="flex-1 text-sm font-bold text-tertiary underline underline-offset-2">
                            Select item
                          </span>
                          <span className="rounded-full bg-tertiary/10 px-3 py-1 text-xs font-bold text-tertiary">
                            {freeSelectionBadge}
                          </span>
                        </button>
                      )}
                      {!usesFreeItemSheet && missingFreeItems.map((product) => (
                        <article key={`pending-${product.productCode}`} className="flex items-center gap-3 border-b border-[#dedede] px-4 py-3 last:border-b-0">
                          <img src={product.image || defaultImage} onError={(event) => { if (event.currentTarget.getAttribute("src") !== defaultImage) event.currentTarget.src = defaultImage; }} alt="" className="h-12 w-12 shrink-0 rounded-lg object-cover" />
                          <div className="min-w-0 flex-1">
                            <h3 className="text-sm font-bold leading-tight">{product.name}</h3>
                            <button type="button" disabled={busy} onClick={() => openItem(product, false, true)} className="mt-1 text-xs font-semibold text-tertiary underline underline-offset-2 disabled:opacity-50">
                              Select variations
                            </button>
                          </div>
                          <span className="shrink-0 rounded-full bg-tertiary/10 px-3 py-1 text-xs font-bold uppercase text-tertiary">FREE</span>
                        </article>
                      ))}
                      {visibleItems.map((item) => {
                        const isFreeItem = item.isFreeItem === true;
                        const originalPrice = item.price;
                        const toppingPrice = item.toppingPrice ?? 0;
                        const voucherValue = Number(draft?.voucher.value ?? 0);
                        const valueType = draft?.voucher.valueType?.toLowerCase();
                        const freeItemDisplayPrice = Math.max(
                          0,
                          valueType === "fixed"
                            ? voucherValue
                            : valueType === "percentage"
                              ? originalPrice * (1 - voucherValue / 100)
                              : valueType === "absolute"
                                ? originalPrice - voucherValue
                                : 0,
                        );
                        const isActuallyFree = isFreeItem && freeItemDisplayPrice <= 0;
                        const isSeparateFreeSelection = !!freeRule &&
                          getFreeItems(freeRule, [item]).length > 0 &&
                          !usesSharedCategoryChooser;
                        const toppingLines = getToppingNames(item);

                          const showQuantityControls = isFreeItem
                            ? !!freeRule && isPurchaseAndFreeItem(freeRule, item)
                            : true;
                        // Split display rows still edit the original cart row.
                        const sourceItem = draft?.items.find(
                          (row) => row.id === item.id,
                        ) ?? item;

                        return (
                          <article
                            key={`${item.id}-${isFreeItem ? "free" : "paid"}`}
                            className="flex items-start gap-3 border-b border-[#dedede] px-4 py-3 last:border-b-0"
                          >
                            <img
                              src={item.image || defaultImage}
                              onError={(event) => { if (event.currentTarget.getAttribute("src") !== defaultImage) event.currentTarget.src = defaultImage; }}
                              alt=""
                              className="h-12 w-12 shrink-0 rounded-lg object-cover"
                            />

                            <div className="min-w-0 flex-1">
                              <div className="flex items-start gap-2">
                                <div className="min-w-0 flex-1">
                                  <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="text-sm font-bold leading-tight">
                                      {item.name}
                                    </h3>
                                    {isFreeItem && (
                                      <span className="rounded-full bg-tertiary/10 px-3 py-1 text-xs font-bold uppercase text-tertiary">
                                        {isActuallyFree
                                          ? "FREE"
                                          : valueType === "percentage"
                                            ? `${voucherValue}% OFF`
                                            : `${currency}${voucherValue} OFF`}
                                      </span>
                                    )}
                                  </div>
                                  <p className="mt-1 min-w-0 whitespace-pre-line break-words [overflow-wrap:anywhere] text-xs leading-5 text-primary-foreground/60">
                                    {[
                                      readableSelection(item.bread),
                                      readableSelection(item.secondBread),
                                      readableSelection(item.cheeseOption),
                                      toppingLines,
                                      !toppingLines && readableSelection(item.vegetables),
                                      !toppingLines && readableSelection(item.sauce),
                                      readableSelection(
                                        item.drink || item.mealDrink,
                                      ),
                                      readableSelection(
                                        item.snacks?.length
                                          ? item.snacks
                                          : item.cookies?.length
                                            ? item.cookies
                                            : item.mealSnackNames,
                                      ),
                                      readableSelection(item.mealName),
                                      readableSelection(item.remarks),
                                    ]
                                      .filter(Boolean)
                                      .join("\n")}
                                  </p>
                                </div>

                                <button
                                  disabled={busy}
                                  onClick={() => isSeparateFreeSelection && usesFreeItemSheet
                                    ? setShowFreeItemSheet(true)
                                    : openItem(sourceItem, true, isSeparateFreeSelection)}
                                  className="shrink-0 text-xs font-bold underline underline-offset-2"
                                >
                                  Edit
                                </button>
                              </div>

                              <div className="mt-2 flex items-center justify-between gap-3">
                                <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                  {isFreeItem ? (
                                    <>
                                      <p className="whitespace-nowrap text-sm text-primary-foreground/50 line-through">
                                        {currency} {(originalPrice + toppingPrice).toFixed(2)}
                                      </p>
                                      {(freeItemDisplayPrice + toppingPrice > 0 || toppingPrice <= 0) && (
                                        <p className="whitespace-nowrap text-sm font-semibold text-tertiary">
                                          {currency} {(freeItemDisplayPrice + toppingPrice).toFixed(2)}
                                        </p>
                                      )}
                                    </>
                                  ) : (
                                    <p className="text-sm font-bold text-primary-foreground">
                                      {currency} {(originalPrice + toppingPrice).toFixed(2)}
                                    </p>
                                  )}
                                </div>
                                {showQuantityControls && (
                                  <div className="flex h-9 items-center gap-3 rounded-xl border border-primary-foreground/20 bg-[#f4f4f4] px-3">
                                    <button
                                      aria-label={`Decrease ${item.name}`}
                                      disabled={
                                        busy ||
                                        (sourceItem.quantity <= 1 &&
                                          (draft?.originalItems.some(
                                            (original) => original.id === item.id,
                                          ) ?? false))
                                      }
                                      onClick={() => changeQuantity(sourceItem, -1)}
                                      className="text-primary-foreground disabled:cursor-not-allowed disabled:text-gray-300 disabled:opacity-100"
                                    >
                                      <Minus className="h-4 w-4" />
                                    </button>
                                    <span className="min-w-3 text-center text-sm font-bold">
                                      {item.quantity}
                                    </span>
                                    <button
                                      aria-label={`Increase ${item.name}`}
                                      disabled={busy || (status?.eligible && !isFreeItem)}
                                      onClick={() => changeQuantity(sourceItem, 1)}
                                      className="text-primary-foreground disabled:opacity-50"
                                    >
                                      <Plus className="h-4 w-4" />
                                    </button>
                                  </div>
                                )}
                              </div>
                            </div>
                          </article>
                        );
                      })}
                    </div>
                  </AccordionContent>
                </AccordionItem>
              </Accordion>
            )}

            <section className="mb-5 rounded-2xl bg-primary shadow-sm">
              {isLoadingMenu ? (
                <>
                  <div className="border-b border-[#dedede] px-4 py-3">
                    <Skeleton className="h-4 w-2/3 rounded-md" />
                  </div>
                  <MenuItemSkeleton />
                  <MenuItemSkeleton />
                  <MenuItemSkeleton />
                  <MenuItemSkeleton />
                </>
              ) : (
                <>
                  <h2 className="border-b border-[#dedede] px-4 py-3 text-sm font-bold">
                    {status?.eligible ? (
                      "You're all set!"
                    ) : minSpendUnmet ? (
                      <>
                        Add{" "}
                        <span className="text-tertiary">
                          {currency}
                          {minSpendRemaining.toFixed(2)}
                        </span>{" "}
                        more to use this voucher
                      </>
                    ) : itemsNeeded > 0 ? (
                      <>
                        Choose{" "}
                        <span className="text-tertiary">
                          {itemsNeeded} {itemsNeeded === 1 ? "item" : "items"}
                        </span>{" "}
                        from this menu
                      </>
                    ) : (
                      missingFreeQuantity > 0 ? "You've added enough items!" : "This voucher can't be used yet"
                    )}
                  </h2>
                  {!status?.eligible && blockers.length > 0 && (
                    <ul className="space-y-1 px-4 pb-3 text-xs text-primary-foreground/60">
                      {blockers.map((reason) => (
                        <li key={reason}>{reason}</li>
                      ))}
                    </ul>
                  )}
                  {status?.eligible && (
                    <p className="flex items-center gap-2 px-4 py-3 text-sm font-semibold text-tertiary">
                      <Check className="h-4 w-4" />
                      Voucher requirements met
                    </p>
                  )}
                  {menu.isError && (
                    <p role="alert" className="px-4 py-3 text-sm text-red-700">
                      Unable to load items.{" "}
                      <button onClick={() => void menu.refetch()}>
                        Try again
                      </button>
                    </p>
                  )}
                  {groupByCategory && candidateCategories.length > 1 && (
                    <div
                      ref={chipBarRef}
                      className={`voucher-scroll sticky top-0 z-10 flex gap-2 overflow-x-auto border-b border-[#dedede] bg-primary px-4 py-3 shadow-md ${
                        chipsPinned ? "-mx-6" : ""
                      }`}
                    >
                      {(
                        [
                          { id: "all" as const, name: "All" },
                          ...candidateCategories,
                        ] as { id: number | "all"; name: string }[]
                      ).map((chip) => (
                        <button
                          key={String(chip.id)}
                          type="button"
                          onClick={() => setMenuCategoryFilter(chip.id)}
                          aria-pressed={categoryFilter === chip.id}
                          className={`shrink-0 whitespace-nowrap rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors ${
                            categoryFilter === chip.id
                              ? "border-tertiary bg-tertiary text-primary"
                              : "border-[#dedede] bg-primary text-primary-foreground"
                          }`}
                        >
                          {chip.name}
                        </button>
                      ))}
                    </div>
                  )}
                  <div>
                    {filteredCandidates.map((item) => (
                      <button
                        key={item.productCode}
                        disabled={
                          busy ||
                          status?.eligible ||
                          timeControls.isLoading ||
                          timeControls.isError
                        }
                        onClick={() => openItem(item)}
                        className="flex w-full items-center gap-3 border-b border-[#dedede] px-4 py-4 text-left last:border-b-0 disabled:opacity-40"
                      >
                        <img
                          src={item.image || defaultImage}
                          onError={(event) => { if (event.currentTarget.getAttribute("src") !== defaultImage) event.currentTarget.src = defaultImage; }}
                          alt=""
                          className="h-12 w-12 shrink-0 object-cover"
                        />
                        <span className="flex-1">
                          <span className="block text-sm font-bold">
                            {item.name}
                          </span>
                          <span className="block text-sm">
                            {currency} {item.price.toFixed(2)}
                          </span>
                          {draft && !draft.voucher.isBuyOneGetOne && (
                            <span className="block text-xs font-semibold text-tertiary">
                              {currency} {Math.max(
                                0,
                                draft.voucher.valueType?.toLowerCase() === "percentage"
                                  ? (item.price * voucherValue) / 100
                                  : item.price - voucherValue,
                              ).toFixed(2)} discount
                            </span>
                          )}
                        </span>
                        <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tertiary text-primary shadow-sm transition-transform duration-150 ease-out hover:scale-105 active:scale-90">
                          <Plus className="h-4 w-4" />
                        </span>
                      </button>
                    ))}
                  </div>
                  {!menu.isLoading &&
                    !menu.isError &&
                    storeId &&
                    !filteredCandidates.length && (
                      <p className="px-4 py-3 text-sm text-primary-foreground/60">
                        No applicable items are currently available at this
                        outlet.
                      </p>
                    )}
                </>
              )}
            </section>
          </>
        )}
      </div>
      {!showVouchers && (
        <footer className="z-10 shrink-0 border-t border-[#e1e1e1] bg-primary px-8 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-3">
          {error && (
            <p
              aria-live="polite"
              className="mb-3 text-center text-xs text-red-700"
            >
              {error}
            </p>
          )}
          <Button
            variant="default"
            disabled={
              busy ||
              !status?.eligible ||
              !hasRequiredFreeSelections ||
              !storeId ||
              !account ||
              !draft ||
              draft.storeId !== storeId
            }
            onClick={() => void confirm()}
            className="h-[52px] w-full rounded-full px-5 text-lg font-bold transition-opacity disabled:bg-tertiary-foreground/40 disabled:text-primary-foreground/40"
          >
            {busy ? "Applying voucher…" : "Continue to Checkout"}
          </Button>
        </footer>
      )}
      <Sheet open={usesFreeItemSheet && showFreeItemSheet} onOpenChange={setShowFreeItemSheet}>
        <SheetContent side="bottom" showCloseButton={false} className="mx-auto flex max-h-[70dvh] max-w-md flex-col rounded-t-[32px] bg-primary p-0 text-primary-foreground select-none">
          <div className="relative shrink-0 px-6 py-5">
            <SheetTitle className="text-center text-xl font-bold text-primary-foreground">Select Item</SheetTitle>
            <SheetDescription className="sr-only">Choose a free item for this voucher, then select its variations.</SheetDescription>
            <button type="button" aria-label="Close free item selection" onClick={() => setShowFreeItemSheet(false)} className="absolute right-5 top-5 rounded-full p-1"><X className="h-5 w-5" /></button>
          </div>
          <div className="voucher-scroll overflow-y-auto px-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]">
            {distinctFreeProducts.map((product) => {
              const selected = selectedItems.find((item) => item.productCode === product.productCode);
              const replacementSource = hasRequiredFreeSelections && freeRule
                ? selectedItems.find((item) => (freeQuantities.get(item.id) ?? 0) > 0 && !isPurchaseAndFreeItem(freeRule, item))
                : undefined;
              const replacement = replacementSource
                ? { ...replacementSource, quantity: freeQuantities.get(replacementSource.id) ?? 1 }
                : undefined;
              return (
                <button key={product.productCode} type="button" disabled={busy} onClick={() => selected ? openItem(draft?.items.find((item) => item.id === selected.id) ?? selected, true, true) : openItem(product, false, true, replacement)} className="flex w-full items-center gap-4 border-b border-primary-foreground/15 py-4 text-left disabled:opacity-40">
                  <img src={product.image || defaultImage} onError={(event) => { if (event.currentTarget.getAttribute("src") !== defaultImage) event.currentTarget.src = defaultImage; }} alt="" className="h-14 w-14 shrink-0 object-contain" />
                  <span className="flex-1 text-sm">
                    <span className="block">{product.name}</span>
                    <span className="block">{currency} {product.price.toFixed(2)}</span>
                  </span>
                  {selected ? <span className="text-sm font-bold text-tertiary">Edit</span> : <span className="h-6 w-6 shrink-0 rounded-full border border-primary-foreground/20" />}
                </button>
              );
            })}
          </div>
        </SheetContent>
      </Sheet>
      <OutletSheet
        isOpen={showOutlet}
        onClose={() => setShowOutlet(false)}
        propOrderType={selectedOrderType}
      />
      <Dialog open={showDiscardDialog} onOpenChange={setShowDiscardDialog}>
        <DialogContent className="max-w-xs rounded-full p-8 bg-primary text-center shadow-lg select-none">
          <DialogHeader className="items-center text-center">
            <DialogTitle className="text-xl font-bold text-primary-foreground">
              Discard Changes?
            </DialogTitle>
          </DialogHeader>
          <p className="mx-auto -mt-3 px-2 text-center text-sm text-primary-foreground">
            All changes made on this page will be discarded, and the voucher
            will not be applied.
          </p>
          <Button
            className="mt-2 h-12 w-full rounded-full text-lg- font-bold"
            onClick={() => {
              setShowDiscardDialog(false);
              setVoucherDraft(null);
            }}
          >
            Discard Changes
          </Button>
          <button
            type="button"
            className="mx-auto text-sm font-medium text-primary-foreground underline underline-offset-2"
            onClick={() => setShowDiscardDialog(false)}
          >
            Keep Editing
          </button>
        </DialogContent>
      </Dialog>
      <style jsx>{`
        .voucher-scroll {
          scrollbar-width: none;
          -ms-overflow-style: none;
        }
        .voucher-scroll::-webkit-scrollbar {
          display: none;
        }
      `}</style>
    </main>
  );
}

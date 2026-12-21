"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, useCallback, useMemo, useRef } from "react";
import MenuDetails from "./MenuDetails";
import { type CartItem } from "@/app/context/CartContext";
import { ComboMealData, useAppContext } from "../context/AppContext";
import { MenuItemProps } from "@/models/menuItemModel";
import { api } from "@/trpc/react";

import Cookies from "js-cookie";
import { toSelectedVoucher } from "@/lib/selectedVoucher";
import {
  voucherId,
  voucherMenuItems,
  type FlowVoucher,
} from "@/lib/voucherFlow";

const roundPrice = (n: number): number => Math.round(n * 100) / 100;

interface MenuItem {
  sizeCode: string;
  image: string;
  id: string;
  price: number;
  name: string;
  category: string;
  categoryID?: number;
  desc: string;
  sizeID: string;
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
  badge?: string;
  productId?: string;
  toppingList?: string;
  campaign?: Campaign;
  fullPrice?: number;
  normalPrice?: number;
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

export default function Page() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const [item, setItem] = useState<MenuItem | null>(null);
  const [mode, setMode] = useState<"ala-carte" | "meal" | null>(null);
  const [editingItemId, setEditingItemId] = useState<string | undefined>(
    undefined,
  );
  const [initialValues, setInitialValues] = useState<
    Partial<CartItem> | undefined
  >(undefined);
  const {
    selectedVouchers,
    setSelectedVouchers,
    cart: actualCart,
    setCart: setActualCart,
    voucherDraft,
    setVoucherDraft,
    setMealDataForOrder,
    pendingBlockedItems,
    setPendingBlockedItems,
    comboMealsDataCache,
    pendingMenuMode,
    pendingSelectedComboMeal,
    setPendingMenuMode,
    setPendingSelectedComboMeal,
    storeId,
    orderType,
    selectedPickupOutlet,
    selectedDateTime,
    deliveryFee,
    deliveryDistance,
    setVoucherDiscount,
    setVoucherAmount,
    setRewardType,
    setValueType,
    setMaxCapped,
    setMenuItemCodes,
  } = useAppContext();
  const isVoucherFlow =
    searchParams.get("voucher") === "1" && searchParams.get("bundle") !== "1";
  const isFreeItem = searchParams.get("free") === "1";
  const isBundleFlow = searchParams.get("bundle") === "1";
  const bundleSelection = api.post.selectVoucher.useMutation();
  const latestCart = useRef(actualCart);
  latestCart.current = actualCart;
  const replaceFreeId = searchParams.get("replaceFreeId");
  const replaceFreeQuantity =
    Number(searchParams.get("replaceFreeQuantity")) || 1;
  const cart = isVoucherFlow ? (voucherDraft?.items ?? []) : actualCart;
  const setCart: React.Dispatch<React.SetStateAction<MenuItemProps[]>> =
    useCallback(
      (update) => {
        if (isVoucherFlow) {
          setVoucherDraft(
            (previous) =>
              previous && {
                ...previous,
                items:
                  typeof update === "function"
                    ? update(previous.items)
                    : update,
              },
          );
        } else setActualCart(update);
      },
      [isVoucherFlow, setVoucherDraft, setActualCart],
    );
  const editParam = searchParams.get("edit") === "true";
  const editIdParam = searchParams.get("editId");

  const urlMode = searchParams.get("mode") as "ala-carte" | "meal" | null;

  useEffect(() => {
    const itemId = searchParams.get("item");
    const editParam = searchParams.get("edit") === "true";
    const editIdParam = searchParams.get("editId");

    if (editParam && editIdParam) {
      const editingItem = cart.find((item) => item.id === editIdParam);
      if (editingItem) {
        setEditingItemId(editIdParam);
        setInitialValues(editingItem as unknown as Partial<CartItem>);

        const storedComboMealsData = editingItem.comboMealsData ?? null;

        if (editingItem.mealName || editingItem.mealData) {
          const mealName =
            editingItem.mealName || editingItem.mealData?.mealName;

          if (comboMealsDataCache && mealName) {
            for (const combo of comboMealsDataCache) {
              const meal = combo.meals.find((m) => m.mealName === mealName);
              if (meal) {
                const comboMeal = {
                  combo: combo,
                  meal: meal,
                };
                setPendingSelectedComboMeal(comboMeal);
                setPendingMenuMode("meal");
                break;
              }
            }
          }

          setMode("meal");
        }

        const reconstructedItem: MenuItem = {
          id: editingItem.productCode ?? itemId ?? "",
          image: editingItem.image ?? "",
          price: editingItem.price,
          name: editingItem.name,
          category: editingItem.category ?? "",
          desc: editingItem.desc ?? "",
          sizeID: editingItem.sizeID ?? "",
          sizeName: editingItem.sizeName ?? "",
          type: editingItem.type,
          tierNo: editingItem.tierNo ?? 0,
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
          productCode: editingItem.productCode,
          rating: editingItem.rating,
          isNotBlock: editingItem.isBlocked === false ? "A" : "B",
          histOrderQty: editingItem.histOrderQty ?? 0,
          toppingList: editingItem.toppingList ?? "",
          packaging: editingItem.packaging ?? {
            takeawayName: "",
            takeawayPrice: 0,
            takeawayCode: "",
            takeawayType: "",
            takeawaySizeId: "",
          },
          productWeight: editingItem.productWeight ?? 0,
          badge: "",
          productId: editingItem.productID || editingItem.menuItemId,
          sizeCode: "",
          campaign: editingItem.campaign,
          fullPrice: editingItem.fullPrice,
          normalPrice: editingItem.normalPrice,
        };
        setItem(reconstructedItem);
        return;
      }
    }

    if (itemId && !editParam) {
      const stored = sessionStorage.getItem("selectedMenuItem");
      if (stored) {
        try {
          const parsed = JSON.parse(stored) as MenuItem;
          if (parsed.id === itemId || parsed.productCode === itemId) {
            setItem(parsed);
            // Priority: URL mode > pendingMenuMode > default
            if (urlMode) {
              setMode(urlMode);
            } else if (pendingMenuMode) {
              setMode(pendingMenuMode);
              setPendingMenuMode(null);
            }
            return;
          }
        } catch {}
      }

      if (urlMode) {
        setMode(urlMode);
      } else if (pendingMenuMode) {
        setMode(pendingMenuMode);
        setPendingMenuMode(null);
      }

      setItem({
        id: itemId,
        productCode: itemId,
        image: "",
        price: 0,
        name: "",
        category: "",
        desc: "",
        sizeID: "",
        sizeName: "",
        type: "",
        tierNo: 0,
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        rating: "",
        isNotBlock: "A",
        histOrderQty: 0,
        packaging: {
          takeawayName: "",
          takeawayPrice: 0,
          takeawayCode: "",
          takeawayType: "",
          takeawaySizeId: "",
        },
        productWeight: 0,
        sizeCode: "",
      });
    }
  }, [
    searchParams,
    router,
    cart,
    urlMode,
    pendingMenuMode,
    comboMealsDataCache,
  ]);

  const utils = api.useUtils();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

  const initialComboMealsData = useMemo(() => {
    if (editParam && editIdParam) {
      const editingItem = cart.find((item) => item.id === editIdParam);
      return editingItem?.comboMealsData ?? null;
    }
    return comboMealsDataCache;
  }, [editParam, editIdParam, cart, comboMealsDataCache]);

  const initialSelectedComboMeal = useMemo(() => {
    if (editParam && editIdParam) {
      const editingItem = cart.find((item) => item.id === editIdParam);
      if (!editingItem?.comboMealsData || !editingItem.mealData) return null;

      const mealId = editingItem.mealData?.mealId;
      const mealName = editingItem.mealData?.mealName;

      for (const combo of editingItem.comboMealsData) {
        const meal = combo.meals.find(
          (m) =>
            (mealId && m.mealId === mealId) ??
            (!mealId && m.mealName === mealName),
        );
        if (meal) {
          return { combo, meal };
        }
      }
      return null;
    }
    return pendingSelectedComboMeal;
  }, [editParam, editIdParam, cart, pendingSelectedComboMeal]);

  useEffect(() => {
    const itemId = searchParams.get("item");
    if (!itemId || !storeId || !orderType) return;

    const now = new Date();
    const roundedMinutes = Math.floor(now.getMinutes() / 5) * 5;
    const toppingTime = `${now.getHours().toString().padStart(2, "0")}:${roundedMinutes.toString().padStart(2, "0")}`;
    const toppingOrderType = orderType === "eat-in" ? "EATIN" : "PICKUP";
    const toppingInput = {
      productID: itemId,
      storeID: storeId,
      orderType: toppingOrderType,
      storeBrand,
      toppingDateTime: toppingTime,
    };

    // Seed React Query cache from sessionStorage for instant restore on back-nav
    try {
      const cacheKey = `mdt_toppings_${itemId}`;
      const cached = sessionStorage.getItem(cacheKey);
      if (cached) {
        const parsed = JSON.parse(cached);
        if (Date.now() - parsed.timestamp < 1000 * 60 * 10) {
          utils.get.getProductTopping.setData(toppingInput, parsed.data);
        }
      }
    } catch {
      // ignore cache read errors
    }

    utils.get.getProductTopping.prefetch(toppingInput);
  }, [searchParams, storeId, orderType, storeBrand, utils]);

  const handleAddToCart = useCallback(
    async (
      menuItem: MenuItem,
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
        mealSelections?: Record<
          string,
          {
            selectedIds: string[];
            subtitles: Record<string, string>;
          }
        >;
        mealId?: string;
      },
      baseToppingList?: any[],
      additionalToppingList?: any[],
      comboMealsData?: ComboMealData[],
    ) => {
      const id = `${menuItem.id}-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;

      const toppingList = Object.values(toppingSelections ?? {})
        .flatMap((group) =>
          group.selectedIds.map((id) => {
            const subtitle = group.subtitles[id];
            const qty = subtitle === "EXTRA" ? 2 : 1;
            const ingredientCode = id.split("_")[0];
            return `${ingredientCode}:${qty}`;
          }),
        )
        .join(",");

      // Calculate total topping price including meal toppings
      const totalToppingPrice =
        normalPrice > 0
          ? (toppingPrice ?? 0) +
            (mealData?.mealToppingPrice ?? 0) -
            normalPrice
          : (toppingPrice ?? 0) + (mealData?.mealToppingPrice ?? 0);

      // Calculate full price
      const fullPrice =
        normalPrice > 0
          ? roundPrice(
              (isVoucherFlow
                ? normalPrice
                : (menuItem.campaign?.overridePrice ?? normalPrice)) +
                (mealData?.mealPrice ?? 0) +
                totalToppingPrice,
            )
          : roundPrice(
              (isVoucherFlow
                ? menuItem.price
                : (menuItem.campaign?.overridePrice ?? menuItem.price)) +
                (mealData?.mealPrice ?? 0) +
                totalToppingPrice,
            );

      const cartItems = new MenuItemProps(
        id,
        menuItem.image,
        menuItem.name,
        menuItem.category,
        menuItem.productCode,
        menuItem.type,
        menuItem.productId,
        menuItem.rating,
        menuItem.price === 0 ? normalPrice : menuItem.price,
        menuItem.category,
        menuItem.categoryID,
        menuItem.sizeID,
        menuItem.sizeName,
        quantity,
        [],
        menuItem.desc,
        menuItem.type,
        menuItem.tierNo,
        "",
        remarks,
        0,
        menuItem.packaging,
        fullPrice,
        menuItem.isNotBlock === "A" ? false : true,
        {
          toppingList: toppingList,
          baseToppingList: baseToppingList ?? [],
          additionalToppingList: additionalToppingList ?? [],
          toppingPrice: totalToppingPrice,
        },
        toppingList,
        toppingName,
        totalToppingPrice,
        menuItem.productWeight,
        menuItem.campaign,
        menuItem.price,
        isFreeItem,
        bread,
        secondBread,
        cheeseOption,
        vegetables,
        vegetableDetails,
        sauces.join(", "),
        drink,
        snacks,
        snacks,
        snackDetails,
        toppingSelections,
        menuItem.productCode,
        menuItem.id,
        menuItem.sizeCode,
        mealData
          ? {
              mealName: mealData.mealName,
              mealPrice: mealData.mealPrice,
              mealToppingList: mealData.mealToppingList,
              mealToppingPrice: mealData.mealToppingPrice,
              mealDrink: mealData.mealDrink,
              mealDrinkCode: mealData.mealDrinkCode,
              mealSnackNames: mealData.mealSnackNames,
              mealSelections: mealData.mealSelections ?? {},
              mealId: mealData.mealId,
            }
          : undefined,
        comboMealsData,
      );

      if (isVoucherFlow) {
        setVoucherDraft((previous) => {
          if (!previous) return previous;
          const replaced =
            isFreeItem && replaceFreeId
              ? previous.items.find((item) => item.id === replaceFreeId)
              : undefined;
          if (!replaced)
            return { ...previous, items: [...previous.items, cartItems] };
          const replacingQuantity = Math.min(
            replaced.quantity,
            Math.max(1, replaceFreeQuantity),
          );
          const replacement = { ...cartItems, quantity: replacingQuantity };
          return {
            ...previous,
            items:
              replaced.quantity === replacingQuantity
                ? previous.items.map((item) =>
                    item.id === replaced.id
                      ? { ...replacement, id: replaced.id }
                      : item,
                  )
                : [
                    ...previous.items.map((item) =>
                      item.id === replaced.id
                        ? {
                            ...item,
                            quantity: item.quantity - replacingQuantity,
                          }
                        : item,
                    ),
                    replacement,
                  ],
          };
        });
        return;
      }

      if (isBundleFlow) {
        const stored = sessionStorage.getItem("bundleVoucher");
        if (!stored)
          throw new Error(
            "Voucher session expired. Please select the voucher again.",
          );
        const { voucherData } = JSON.parse(stored) as {
          voucherData?: FlowVoucher;
        };
        if (
          !voucherData?.isBundleable ||
          !voucherId(voucherData) ||
          !voucherData.menuItemCodes?.includes(cartItems.productCode)
        ) {
          throw new Error(
            "This item does not match the selected bundle voucher.",
          );
        }
        // Bundle voucher allows only one of its item in the cart.
        if (
          actualCart.some((row) => row.productCode === cartItems.productCode)
        ) {
          throw new Error(
            "This bundle item is already in your cart and can only be added once.",
          );
        }
        const accountId = Cookies.get("accountId");
        const outletId = selectedPickupOutlet?.id;
        if (!accountId || !outletId)
          throw new Error(
            "Please sign in and select an outlet before applying this voucher.",
          );
        const snapshot = JSON.stringify(actualCart);
        const finalCart = [...actualCart, cartItems];
        const result = await bundleSelection.mutateAsync({
          accountId,
          storeId: outletId,
          voucherDetailsId: voucherId(voucherData),
          menuItems: voucherMenuItems(finalCart),
          subtotal: finalCart
            .filter((item) => !item.isBlocked)
            .reduce((sum, item) => sum + item.price * item.quantity, 0),
          actualDeliveryFee: deliveryFee ?? 0,
          actualDistance: deliveryDistance ?? 0,
          orderDate: selectedDateTime ? new Date(selectedDateTime) : new Date(),
          isBuyOneGetOne: voucherData.isBuyOneGetOne ?? false,
        });
        if (!result.vouchers.success)
          throw new Error(
            result.vouchers.message || "This voucher cannot be applied yet.",
          );
        if (JSON.stringify(latestCart.current) !== snapshot)
          throw new Error(
            "Your cart changed. Please try applying the voucher again.",
          );
        const applied = toSelectedVoucher(result.vouchers, voucherData);
        setActualCart(finalCart);
        setSelectedVouchers([{ ...applied, isBundleable: true }]);
        setVoucherDiscount(applied.discountAmount);
        setVoucherAmount(applied.discountPercentage);
        setRewardType(applied.rewardType ?? "");
        setValueType(applied.valueType ?? "");
        setMaxCapped(applied.maxCapped ?? 0);
        setMenuItemCodes(applied.menuItemCodes ?? []);
        sessionStorage.removeItem("bundleVoucher");
        router.replace("/checkout");
        return;
      }

      const appliedBundleVoucher = selectedVouchers?.find(
        (voucher) => voucher.isBundleable === true,
      );
      if (
        appliedBundleVoucher &&
        appliedBundleVoucher.menuItemCodes?.includes(menuItem.productCode) &&
        actualCart.some((row) => row.productCode === menuItem.productCode)
      ) {
        throw new Error(
          "This item is already in your cart with the bundle voucher and can only be added once.",
        );
      }

      console.log(cartItems, "Lorenzo");

      if (menuItem?.campaign) {
        const discountPrice =
          menuItem.price - (menuItem.campaign?.overridePrice ?? 0);
        const campaignId = menuItem.campaign.id.toString();
        const hasCampaignVoucher = selectedVouchers?.some(
          (voucher) => voucher.isCampaign === true,
        );

        if (hasCampaignVoucher) {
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
                      applyQuantity: (v.applyQuantity ?? 0) + (quantity ?? 0),
                    }
                  : v,
              );
            }

            const selectedVoucher = {
              promoCode: "",
              menuGroup: "DISCOUNT",
              itemID: campaignId,
              itemName: menuItem?.campaign?.campaignName ?? "",
              itemQty: "",
              itemPrice: "",
              sizeID: "0",
              specialInstruction: "",
              minSpendingAmount: 0,
              voucherCode: campaignId,
              discountMenuItemCodes: [menuItem.productCode ?? []],
              menuId: "",
              voucherTypes: "",
              campaignId: "",
              voucherType: "cash",
              isAllMenuItem: false,
              menuItemCodes: [],
              applyQuantity: quantity ?? 0,
              maxCapped: 0,
              discountAmount: discountPrice ?? 0,
              discountPercentage: 0,
              quantity: 0,
              isLowestPrice: false,
              isCampaign: true,
              valueType: "absolute",
              type: menuItem?.campaign?.type,
              isStackable: menuItem?.campaign?.isStackable,
              priority: menuItem?.campaign?.priority,
            };

            return [...(prevVouchers ?? []), selectedVoucher];
          });
        }
      }

      if (selectedVouchers) {
        setSelectedVouchers((prev) => {
          return prev
            ? prev.map((voucher) => {
                const targetProductCode = menuItem.productCode;
                const isMatch =
                  voucher.menuItemCodes?.includes(targetProductCode);
                if (!isMatch) return voucher;

                const discountCodes = voucher.discountMenuItemCodes ?? [];
                if (!discountCodes.includes(targetProductCode)) {
                  return {
                    ...voucher,
                    discountMenuItemCodes: [
                      ...discountCodes,
                      targetProductCode,
                    ],
                  };
                }
                return voucher;
              })
            : prev;
        });
      }

      // Find existing item with SAME productCode AND SAME toppingList AND SAME isFreeItem flag
      const existingItemIndex = cart.findIndex((item) => {
        if (item.productCode !== menuItem.productCode) return false;
        if (item.isFreeItem !== isFreeItem) return false;

        const existingToppingList = (item.toppingList ?? "")
          .split(",")
          .sort()
          .join(",");
        const newToppingList = toppingList.split(",").sort().join(",");

        const sameBread = (item.bread ?? "") === bread;
        const sameSecondBread = (item.secondBread ?? "") === secondBread;
        const sameCheese = (item.cheeseOption ?? "") === cheeseOption;
        const sameSauce = (item.sauce ?? "") === sauces.join(", ");
        const sameDrink = (item.drink ?? "") === drink;
        const sameRemarks = (item.remarks ?? "") === (remarks ?? "");

        return (
          existingToppingList === newToppingList &&
          sameBread &&
          sameSecondBread &&
          sameCheese &&
          sameSauce &&
          sameDrink &&
          sameRemarks
        );
      });

      if (existingItemIndex !== -1) {
        const updatedCart = [...cart];
        updatedCart[existingItemIndex] = {
          ...updatedCart[existingItemIndex],
          quantity: (updatedCart[existingItemIndex].quantity ?? 0) + quantity,
        };
        setCart(updatedCart);
      } else {
        setCart([...cart, cartItems]);
      }

      const cartItemForStorage = {
        menuItem,
        quantity,
        bread,
        secondBread,
        cheeseOption,
        vegetables,
        vegetableDetails,
        sauces,
        drink,
        snacks,
        snackDetails,
        remarks,
        mode,
        toppingSelections,
        toppingPrice: totalToppingPrice,
        mealData,
        fullPrice,
      };

      const existingItems = JSON.parse(
        sessionStorage.getItem("pendingCartItems") ?? "[]",
      ) as Array<typeof cartItemForStorage>;
      existingItems.push(cartItemForStorage);
      sessionStorage.setItem("pendingCartItems", JSON.stringify(existingItems));
      sessionStorage.setItem("showAddedToBag", "true");
    },
    [
      router,
      isVoucherFlow,
      isBundleFlow,
      actualCart,
      bundleSelection,
      selectedPickupOutlet,
      selectedDateTime,
      deliveryFee,
      deliveryDistance,
      setActualCart,
      setVoucherDiscount,
      setVoucherAmount,
      setRewardType,
      setValueType,
      setMaxCapped,
      setMenuItemCodes,
      isFreeItem,
      replaceFreeId,
      replaceFreeQuantity,
      setVoucherDraft,
      mode,
      selectedVouchers,
      cart,
      setCart,
      setSelectedVouchers,
      setMealDataForOrder,
    ],
  );

  const handleEditItem = useCallback(
    (
      menuItem: MenuItem,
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
      baseToppingList?: any[],
      additionalToppingList?: any[],
      comboMealsData?: ComboMealData[],
    ) => {
      if (!editParam || !editIdParam || !id) return;

      // If quantity is 0, remove the item from cart
      if (quantity === 0 && !isVoucherFlow) {
        setCart((prevCart) => prevCart.filter((item) => item.id !== id));
        setTimeout(() => {
          if (pendingBlockedItems.length > 0) {
            const nextItem = pendingBlockedItems[0];
            setPendingBlockedItems(
              (prev: Array<{ productCode: string; id: string }>) =>
                prev.slice(1),
            );
            router.push(
              `/menudetail?item=${nextItem.productCode}&edit=true&editId=${nextItem.id}`,
            );
          } else {
            sessionStorage.setItem("openCartAfterNav", "true");
            router.back();
          }
        }, 300);
        return;
      }

      const toppingList = Object.values(toppingSelections ?? {})
        .flatMap((group) =>
          group.selectedIds.map((id) => {
            const subtitle = group.subtitles[id];
            const qty = subtitle === "EXTRA" ? 2 : 1;
            const ingredientCode = id.split("_")[0];
            return `${ingredientCode}:${qty}`;
          }),
        )
        .join(",");

      setCart((prevCart) =>
        prevCart.map((item) => {
          if (item.id !== id) return item;

          const computedToppingPrice =
            item.normalPrice === 0
              ? toppingPrice - normalPrice
              : (toppingPrice ?? 0);

          const computedFullPrice = roundPrice(
            (isVoucherFlow
              ? menuItem.price
              : (menuItem.campaign?.overridePrice ?? menuItem.price)) +
              (mealData?.mealPrice ?? 0) +
              (toppingPrice ?? 0) +
              (mealData?.mealToppingPrice ?? 0),
          );

          const price = item.price === 0 ? normalPrice : item.price;

          const updatedItem = {
            ...item,
            quantity,
            remarks,
            bread,
            secondBread,
            cheeseOption,
            vegetables,
            vegetableDetails,
            sauce: sauces.join(", "),
            drink,
            cookies: snacks,
            snacks,
            snackDetails,
            toppingSelections,
            toppingList,
            toppingName,
            campaign: menuItem.campaign,
            toppingPrice: computedToppingPrice,
            fullPrice: roundPrice(computedFullPrice),
            price: price,
            topping: {
              toppingList: toppingList,
              baseToppingList:
                baseToppingList ?? item.topping?.baseToppingList ?? [],
              additionalToppingList:
                additionalToppingList ??
                item.topping?.additionalToppingList ??
                [],
              toppingPrice: toppingPrice ?? 0,
              toppingName: toppingName,
            },
            ...(mealData
              ? {
                  mealName: mealData.mealName,
                  mealPrice: mealData.mealPrice,
                  mealToppingList: mealData.mealToppingList,
                  mealToppingPrice: mealData.mealToppingPrice,
                  mealDrink: mealData.mealDrink,
                  mealDrinkCode: mealData.mealDrinkCode,
                  mealSnackNames: mealData.mealSnackNames,
                  mealSelections: mealData.mealSelections,
                  mealData: mealData,
                }
              : {
                  mealName: undefined,
                  mealPrice: 0,
                  mealToppingList: undefined,
                  mealToppingPrice: 0,
                  mealDrink: undefined,
                  mealDrinkCode: undefined,
                  mealSnackNames: [],
                  mealSelections: undefined,
                  mealData: undefined,
                }),
            comboMealsData: comboMealsData ?? item.comboMealsData,
          };
          return updatedItem;
        }),
      );

      if (isVoucherFlow) {
        router.back();
        return;
      }

      if (menuItem.campaign) {
        setSelectedVouchers((prevVouchers) => {
          if (!prevVouchers) return prevVouchers;
          const existingVoucher = prevVouchers.find(
            (v) => v.itemID === menuItem.campaign?.id.toString(),
          );
          if (existingVoucher) {
            return prevVouchers.map((v) =>
              v.itemID === menuItem.campaign?.id.toString()
                ? { ...v, applyQuantity: quantity }
                : v,
            );
          }
          return prevVouchers;
        });
      }

      setTimeout(() => {
        if (pendingBlockedItems.length > 0) {
          const nextItem = pendingBlockedItems[0];
          setPendingBlockedItems((prev) => prev.slice(1));
          router.push(
            `/menudetail?item=${nextItem.productCode}&edit=true&editId=${nextItem.id}`,
          );
        } else {
          sessionStorage.setItem("openCartAfterNav", "true");
          router.replace(`/menu/${orderType || "to-go"}`);
        }
      }, 300);
    },
    [
      editIdParam,
      editParam,
      isVoucherFlow,
      router,
      setCart,
      setSelectedVouchers,
      pendingBlockedItems,
      setPendingBlockedItems,
    ],
  );

  const handleClose = () => {
    router.back();
  };

  if (!item) {
    return (
      <div className="flex items-center justify-center h-screen bg-primary">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-tertiary"></div>
      </div>
    );
  }

  return (
    <div className="mx-auto w-full max-w-md h-screen bg-primary overflow-hidden">
      <MenuDetails
        key={editingItemId ?? item?.productCode ?? item?.id}
        item={item}
        isOpen={true}
        onClose={handleClose}
        onAddToCart={handleAddToCart}
        initialMode={mode ?? pendingMenuMode ?? undefined}
        initialValues={initialValues}
        editingItemId={editingItemId}
        onEditItem={editParam ? handleEditItem : undefined}
        initialComboMealsData={initialComboMealsData}
        initialSelectedComboMeal={initialSelectedComboMeal}
      />
    </div>
  );
}

"use client";

import { useEffect, useState, useCallback, useRef } from "react";
import { cn } from "@/lib/utils";
import { Loader2, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { useAppContext } from "@/app/context/AppContext";
import { type MenuItemProps, type ToppingList, type ToppingItem } from "@/models/menuItemModel";

type ItemUnavailable = {
  id: string;
  productCode: string;
  image: string;
  name: string;
  toppingNames?: string[];
  toppingCodes?: string[];
  reason: string;
  hasDrinkOrSnack?: boolean;
};

type ItemUnavailableSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  itemUnavailable: ItemUnavailable[];
  onEditItem?: (productCode: string, cartItemId: string) => void;
  /** True while the page is still re-pricing / checking the cart. The sheet
   *  can't be confirmed until it's false, so the removal isn't overwritten. */
  isBusy?: boolean;
  /** Cart item ids this sheet removed entirely. */
  onItemsRemoved?: (cartItemIds: string[]) => void;
};

export default function ItemUnavailableSheet({
  isOpen,
  onClose,
  itemUnavailable,
  onEditItem,
  isBusy = false,
  onItemsRemoved,
}: ItemUnavailableSheetProps) {
  const [isClosing, setIsClosing] = useState(false);
  const closingRef = useRef(false);
  const isBusyRef = useRef(isBusy);
  isBusyRef.current = isBusy;
  const closeTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  const { translate } = useTranslation();

  const { setCart, setPendingBlockedItems } = useAppContext();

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
      window.history.pushState({ sheet: "quantityLimit" }, "");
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

  function removeToppingsFromCartItem(
    cartItem: MenuItemProps,
    codesToRemove: string[],
  ): MenuItemProps {
    const codesSet = new Set(codesToRemove);

    const filterCodeQtyString = (str?: string) =>
      (str ?? "")
        .split(",")
        .map((s) => s.trim())
        .filter(Boolean)
        .filter((entry) => !codesSet.has(entry.split(":")[0].trim()))
        .join(",");

    const newToppingList = filterCodeQtyString(cartItem.toppingList);

    const toppingNameEntries = (cartItem.toppingName ?? "")
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean)
      .map((entry) => {
        const [code, ...nameParts] = entry.split(":");
        return { code: code.trim(), name: nameParts.join(":").trim() };
      });

    const remainingToppingNameEntries = toppingNameEntries.filter(
      (t) => !codesSet.has(t.code),
    );

    const removedNames = new Set(
      toppingNameEntries.filter((t) => codesSet.has(t.code)).map((t) => t.name),
    );

    const newToppingName = remainingToppingNameEntries
      .map((t) => `${t.code}:${t.name}`)
      .join(", ");

    const newVegetables = (cartItem.vegetables ?? []).filter(
      (name) => !removedNames.has(name),
    );

    const newVegetableDetails = { ...cartItem.vegetableDetails };
    removedNames.forEach((name) => {
      delete newVegetableDetails[name];
    });

    const newToppingSelections = Object.fromEntries(
      Object.entries(cartItem.toppingSelections ?? {}).map(
        ([groupName, group]) => {
          const newSelectedIds = group.selectedIds.filter(
            (id) => !codesSet.has(id.split("_")[0]),
          );
          const newSubtitles = Object.fromEntries(
            Object.entries(group.subtitles ?? {}).filter(
              ([id]) => !codesSet.has(id.split("_")[0]),
            ),
          );
          return [
            groupName,
            { selectedIds: newSelectedIds, subtitles: newSubtitles },
          ];
        },
      ),
    );

    // Filter the structured topping arrays by ingredientCode
    const newBaseToppingList = (cartItem.topping?.baseToppingList ?? []).filter(
      (t) => !codesSet.has(t.ingredientCode),
    );
    const newAdditionalToppingList = (
      cartItem.topping?.additionalToppingList ?? []
    ).filter((t) => !codesSet.has(t.ingredientCode));

    // Sum up unitPrice of removed toppings, to subtract from toppingPrice
    const removedItems = [
      ...(cartItem.topping?.baseToppingList ?? []),
      ...(cartItem.topping?.additionalToppingList ?? []),
    ].filter((t) => codesSet.has(t.ingredientCode));

    // Handle drink removal
    let newDrink = cartItem.mealDrink;
    let newDrinkCode = cartItem.mealDrinkCode;
    if (
      cartItem.mealDrinkCode &&
      codesSet.has(cartItem.mealDrinkCode)
    ) {
      // Look up drink unitPrice from topping lists
      const drinkItem = [
        ...(cartItem.topping?.baseToppingList ?? []),
        ...(cartItem.topping?.additionalToppingList ?? []),
      ].find((t) => t.ingredientCode === cartItem.mealDrinkCode);
      if (drinkItem) {
        removedItems.push(drinkItem);
      }
      newDrink = undefined;
      newDrinkCode = undefined;
    }

    // Handle snack removal
    const newSnackNames = cartItem.mealSnackNames
      ? [...cartItem.mealSnackNames]
      : [];
    const newSnackDetails = cartItem.snackDetails
      ? { ...cartItem.snackDetails }
      : {};
    if (cartItem.snackDetails && cartItem.mealSnackNames) {
      const snackOptions = Object.entries(cartItem.snackDetails);
      const removedSnackIndices: number[] = [];

      snackOptions.forEach(([optionKey, qty], index) => {
        const snackCode = optionKey.split("_")[0];
        if (codesSet.has(snackCode)) {
          // Look up snack unitPrice from topping lists
          const snackItem = [
            ...(cartItem.topping?.baseToppingList ?? []),
            ...(cartItem.topping?.additionalToppingList ?? []),
          ].find((t) => t.ingredientCode === snackCode);
          if (snackItem) {
            // Add unitPrice * quantity to removedItems
            for (let i = 0; i < (qty ?? 1); i++) {
              removedItems.push(snackItem);
            }
          }
          removedSnackIndices.push(index);
          delete newSnackDetails[optionKey];
        }
      });

      // Remove blocked snack names by index (reverse to preserve indices)
      removedSnackIndices.reverse().forEach((idx) => {
        newSnackNames.splice(idx, 1);
      });
    }

    const removedPrice = removedItems.reduce(
      (sum, t) => sum + (t.unitPrice ?? 0),
      0,
    );

    const newToppingPrice = Math.max(
      (cartItem.topping?.toppingPrice ?? cartItem.toppingPrice ?? 0) -
        removedPrice,
      0,
    );

    const newTopping: ToppingList = {
      toppingList: newToppingList,
      baseToppingList: newBaseToppingList,
      additionalToppingList: newAdditionalToppingList,
      toppingPrice: newToppingPrice,
      toppingName: newToppingName,
    };

    return {
      ...cartItem,
      toppingList: newToppingList,
      toppingName: newToppingName,
      toppingPrice: newToppingPrice,
      fullPrice: Math.max((cartItem.fullPrice ?? cartItem.price ?? 0) - removedPrice, 0),
      vegetables: newVegetables,
      vegetableDetails: newVegetableDetails,
      toppingSelections: newToppingSelections,
      topping: newTopping,
      mealDrink: newDrink,
      mealDrinkCode: newDrinkCode,
      mealSnackNames: newSnackNames,
      snackDetails: newSnackDetails,
    };
  }

  const handleClose = useCallback(() => {
    if (closingRef.current) return;
    // Wait for the page's cart checks to finish; confirming earlier lets a
    // late update write the old cart back.
    if (isBusyRef.current) return;

    closingRef.current = true;
    setIsClosing(true);

    if (closeTimeoutRef.current) {
      clearTimeout(closeTimeoutRef.current);
    }

    // Find ALL items with blocked toppings that need editing
    const allBlockedItems = itemUnavailable.filter(
      (item) =>
        item.reason === "Topping unavailable" &&
        item.toppingCodes &&
        item.toppingCodes.length > 0,
    );

    const firstBlockedItem = allBlockedItems[0];
    const remainingBlockedItems = allBlockedItems.slice(1).map((item) => ({
      productCode: item.productCode,
      id: item.id,
    }));

    setPendingBlockedItems(remainingBlockedItems);

    // Ids of cart items that are removed entirely (not just topping edits).
    const isToppingOnly = (item: ItemUnavailable) =>
      item.reason === "Topping unavailable" &&
      (item.toppingCodes?.length ?? 0) > 0;
    const removedProductCodes = new Set(
      itemUnavailable.filter((i) => !isToppingOnly(i)).map((i) => i.productCode),
    );

    // Process all items in the cart:
    // - Items with blocked toppings: keep intact so cart item is preserved for editing
    // - Items that are out of stock / time blocked: remove entire item
    setCart((cart) => {
      const removedIds = cart
        .filter((cartItem) => removedProductCodes.has(cartItem.productCode))
        .map((cartItem) => cartItem.id);
      if (removedIds.length > 0) onItemsRemoved?.(removedIds);
      return cart
        .map((cartItem) => {
          const unavailable = itemUnavailable.find(
            (item) => item.productCode === cartItem.productCode,
          );

          if (!unavailable) return cartItem; // untouched item stays as-is

          // If this item has blocked toppings and is still available (reason = Topping unavailable),
          // keep the cart item intact so MenuDetails can find it for editing
          if (
            unavailable.reason === "Topping unavailable" &&
            unavailable.toppingCodes &&
            unavailable.toppingCodes.length > 0
          ) {
            return removeToppingsFromCartItem(
              cartItem,
              unavailable.toppingCodes,
            );
          }

          // Otherwise the whole item is unavailable -> mark for removal
          return null;
        })
        .filter(
          (cartItem): cartItem is (typeof cart)[number] => cartItem !== null,
        );
    });

    if (firstBlockedItem && onEditItem) {
      // Navigate to MenuDetails to edit the first item with blocked toppings
      closeTimeoutRef.current = setTimeout(() => {
        onClose();
        setIsClosing(false);
        closingRef.current = false;
        closeTimeoutRef.current = null;
        onEditItem(firstBlockedItem.productCode, firstBlockedItem.id);
      }, 300);
    } else {
      closeTimeoutRef.current = setTimeout(() => {
        onClose();
        setIsClosing(false);
        closingRef.current = false;
        closeTimeoutRef.current = null;
      }, 300);
    }
  }, [
    onClose,
    itemUnavailable,
    setCart,
    onEditItem,
    setPendingBlockedItems,
    onItemsRemoved,
  ]);

  return (
    <>
      <div
        className={cn(
          "fixed inset-0 bg-black/60 z-[60] transition-opacity duration-300",
          isOpen && !isClosing
            ? "opacity-100 pointer-events-auto"
            : "opacity-0 pointer-events-none",
        )}
        onClick={handleClose}
      />

      <div
        className={cn(
          "fixed inset-x-0 bottom-0 mx-auto w-full max-w-md bg-primary rounded-t-3xl shadow-xl z-[61] transition-transform duration-300 ease-out",
          isOpen && !isClosing ? "translate-y-0" : "translate-y-full",
        )}
      >
        <div className="p-6">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-2xl font-bold text-primary-foreground">
              {translate("UpdateYourCart")}
            </h2>
            <button
              onClick={handleClose}
              className="text-primary-foreground/50 hover:text-primary-foreground transition-colors flex-shrink-0"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
          <p className="text-sm text-primary-foreground/60 mb-2">
            {translate("FollowItemCurrentlyUnavailable")}
          </p>

          {itemUnavailable.map((item, index) => (
            <div key={item.id} className="py-4">
              <div className="flex gap-3">
                <div className="w-16 h-16 rounded-xl bg-gray-100 overflow-hidden flex-shrink-0">
                  <img
                    src={item.image}
                    alt={item.name}
                    className="w-full h-full object-cover"
                  />
                </div>
                <div className="flex flex-col items-start gap-2">
                  <h3 className="font-bold text-primary-foreground text-sm">
                    {item.toppingNames && item.toppingNames.length > 0
                      ? item.toppingNames.join(", ")
                      : item.name}
                  </h3>
                  <p className="text-sm text-rose-600 font-normal">
                    {item.reason}
                  </p>
                </div>
              </div>
              {index < itemUnavailable.length - 1 && (
                <div className="border-t border-gray-200 mt-4" />
              )}
            </div>
          ))}
          <div className="text-center">
            <Button
              variant="default"
              onClick={handleClose}
              disabled={isBusy}
              className="w-full py-7 text-base rounded-full font-bold"
            >
              {isBusy ? (
                <Loader2 className="h-5 w-5 animate-spin" />
              ) : (
                translate("RemoveAndContinue")
              )}
            </Button>
          </div>
        </div>
      </div>
    </>
  );
}

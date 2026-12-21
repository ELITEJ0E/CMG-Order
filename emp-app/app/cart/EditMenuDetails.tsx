import { useState, useEffect, use } from "react";
import Image from "next/image";
import { Heart, NotepadText, Plus, Minus, ChevronLeft } from "lucide-react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useAppContext } from "../context/AppContext";
import {
  type APIResponseFlags,
  type MenuItemProps,
} from "@/models/menuItemModel";
import { api } from "@/trpc/react";
import { type FoodItem } from "../menu/constants";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { useParams } from "next/navigation";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { toast } from "sonner";
import { v4 as uuid } from "uuid";
import LoadingAnimation from "@/components/loadingAnimation";

interface MenuItemDetailsProps {
  isOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  item?: FoodItem;
}

interface CartItem extends FoodItem {
  quantity: number;
}

interface VariationOption {
  id: string;
  price: number;
  sizeId: string;
  name: string;
  label: string;
  productID: string;
  selected: boolean;
  productWeight: number;
}

interface SizeOption {
  id: string;
  label: string;
  selected: boolean;
}

interface Packaging {
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
  takeawaySizeId: string;
}

type ItemPackaging = {
  id: string;
  productCode: string;
  sizeID: string;
  menuGroup: string;
  toppingNames?: string;
  unitPrice: number;
  toppingPrice: number;
  quantity: number;
  itemProductCode: string;
  remarks: string;
  sizeName: string;
  name: string;
  packagingSizeID: string;
  topping?: ToppingList;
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

type ToppingList = {
  toppingList: string;
  baseToppingList: ToppingItem[];
  additionalToppingList: ToppingItem[];
  toppingPrice: number;
  toppingName?: string;
};

export default function EditMenuItemDetails({
  isOpen: propIsOpen,
  onOpenChange: propOnOpenChange,
  item: propItem,
}: MenuItemDetailsProps) {
  const [internalIsOpen, setInternalIsOpen] = useState(false);
  const [quantity, setQuantity] = useState(1);
  const [isLiked, setIsLiked] = useState(false);
  const [isAddedToCart, setIsAddedToCart] = useState(false);
  const { translate } = useTranslation();

  const isOpen = propIsOpen !== undefined ? propIsOpen : internalIsOpen;
  const {
    cart,
    setCart,
    orderType: contextOrderType,
    selectedPickupOutlet,
    selectedDeliveryOutlet,
    storeId, // Get the storeId from context
    setStoreId,
    selectedVouchers,
    setSelectedVouchers,
    itemPackaging,
    setItemPackaging,
    setVoucherAmount,
  } = useAppContext();
  const [selectedPackaging, setSelectedPackaging] = useState<Packaging | null>(
    null,
  );
  const onOpenChange = propOnOpenChange || setInternalIsOpen;
  const [remark, setRemarks] = useState("");
  const [selectedVariation, setSelectedVariation] =
    useState<VariationOption | null>(null);
  const [variations, setVariations] = useState<VariationOption[]>([]);
  const [sizes, setSizes] = useState<SizeOption[]>([]);
  const [selectedSizes, setSelectedSizes] = useState<SizeOption | null>(null);

  // Watch for changes in orderType and outlets
  useEffect(() => {
    const storeId =
      contextOrderType === "pickup"
        ? (selectedPickupOutlet?.id ?? null)
        : contextOrderType === "delivery"
          ? (selectedDeliveryOutlet?.id ?? null)
          : null;

    console.log("AppContext - Order Type Changed:", {
      contextOrderType,
      selectedPickupOutlet,
      selectedDeliveryOutlet,
      orderType,
      storeId,
    });

    setStoreId(storeId);
  }, [contextOrderType, selectedPickupOutlet, selectedDeliveryOutlet]);

  // Log whenever store ID changes
  useEffect(() => {
    console.log("AppContext - Store ID Updated:", storeId);
  }, [storeId]);

  //console.log("storeId for EditMenuDetails",storeId)
  // Fetch flags data
  const { data: flagsData } = api.post.getFlags.useQuery({
    storeId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  }) as APIResponseFlags;
  //storeId: "11111",
  // Find matching flag for the current item
  const matchingFlags =
    flagsData?.filter((flag) => flag.productCode === propItem?.productCode) ??
    [];
  const params = useParams();
  const initialOrderType = params.method as string | null;
  const [orderType] = useState<string | null>(initialOrderType);
  const [itemPrice, setItemPrice] = useState(0);
  const [selected, setSelected] = useState<string[]>([]);
  const [toppingSelection, setToppingSelection] = useState<ToppingItem[]>([]);
  const [baseSelection, setBaseSelection] = useState<ToppingItem[]>([]);
  const [toppingPrice, setToppingPrice] = useState(0);
  const [toppingList, setToppingList] = useState<string>("");
  const [toppingName, setToppingName] = useState("");
  const [baseToppingAmount, setBaseToppingAmount] = useState(0);

  const now = new Date();

  const malaysiaTime = now.toLocaleTimeString("en-MY", {
    timeZone: "Asia/Kuala_Lumpur",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false, // gives 24-hour format like "10:00"
  });

  //console.log("stre ID 2025",storeId)
  const { refetch: refetchGroupProducts, isLoading: isLoadingGroupProducts } =
    api.post.getGroupProducts.useQuery(
      {
        categoryID: propItem?.category ?? "",
        orderType: orderType ?? "pickup",
        priceTier: propItem?.tierNo ?? 0,
        groupName: propItem?.groupName ?? "",
        storeid: storeId ?? "",
      },
      {
        enabled: false,
      },
    );

  const {
    data: toppings,
    refetch: refetchToppings,
    isLoading: isLoadTopping,
  } = api.get.getProductTopping.useQuery(
    {
      productID: selectedVariation?.productID
        ? selectedVariation?.productID
        : (propItem?.productID ?? ""),
      storeID: storeId ?? "",
      orderType: (orderType ?? "pickup").toUpperCase(),
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      toppingDateTime: malaysiaTime,
    },
    {
      enabled: false,
    },
  );

  // const {
  //   data: toppings,
  //   refetch: refetchToppings,
  //   isLoading: isLoadTopping,
  // } = api.get.getProductTopping.useQuery(
  //   {
  //     productID: selectedVariation?.productID
  //       ? selectedVariation?.productID
  //       : propItem?.productID ?? "",
  //     storeID: storeId ?? "",
  //     orderType: (orderType ?? "pickup").toUpperCase(),
  //     storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  //     sizeID: selectedSizes?.id ? selectedSizes?.id : propItem?.sizeID ?? "",
  //   },
  //   {
  //     enabled: false,
  //   },
  // );

  function isSameTopping(topping1: ToppingItem, topping2: ToppingItem) {
    return (
      topping1.ingredientId === topping2.ingredientId &&
      topping1.ingredientType === topping2.ingredientType &&
      topping1.ingredientName === topping2.ingredientName &&
      topping1.ingredientCode === topping2.ingredientCode &&
      topping1.productID === topping2.productID &&
      topping1.ingredientSizeCode === topping2.ingredientSizeCode &&
      topping1.ingredientGroup === topping2.ingredientGroup &&
      topping1.unitPrice === topping2.unitPrice &&
      topping1.maxToppingCount === topping2.maxToppingCount &&
      topping1.baseTopping === topping2.baseTopping &&
      topping1.isSelected === topping2.isSelected
    );
  }

  function isSameToppingList(list1: ToppingItem[], list2: ToppingItem[]) {
    if (list1.length !== list2.length) return false;

    return list1.every((topping1) =>
      list2.some((topping2) => isSameTopping(topping1, topping2)),
    );
  }

  function uniqueToppingSets(lists: ToppingItem[][]) {
    const result: ToppingItem[][] = [];
    for (const list of lists) {
      if (!result.some((l) => isSameToppingList(l, list))) {
        result.push(list);
      }
    }
    return result;
  }

  // ✅ Normalize an item to avoid null/undefined issues during comparison
  function normalizeItem(item: ItemPackaging): ItemPackaging {
    return {
      ...item,
      remarks: item.remarks ?? "",
      packagingSizeID: item.packagingSizeID ?? "",
      topping: {
        additionalToppingList: item.topping?.additionalToppingList ?? [],
        baseToppingList: item.topping?.baseToppingList ?? [],
        toppingList: item.topping?.toppingList ?? "", // ensure default
        toppingPrice: item.topping?.toppingPrice ?? 0, // ensure default
      },
    };
  }

  // ✅ Compare two items deeply (including toppings)
  function isSameItemPackaging(a: ItemPackaging, b: ItemPackaging): boolean {
    const na = normalizeItem(a);
    const nb = normalizeItem(b);

    const same =
      na.productCode === nb.productCode &&
      na.itemProductCode === nb.itemProductCode &&
      na.sizeID === nb.sizeID &&
      na.remarks === nb.remarks &&
      na.packagingSizeID === nb.packagingSizeID &&
      na.toppingNames === nb.toppingNames;

    return same;
  }

  useEffect(() => {
    // console.log("storeIdforEditMenuDetails2",storeId)
    if (isOpen) {
      if (propItem?.toppingList) {
        void refetchToppings();
      }
      if (propItem?.type === "PRODUCT") {
        if (propItem?.sizeID && propItem?.sizeName) {
          // Check if the item has multiple sizes
          const sizeEntries = propItem.sizeName
            .split(",")
            .map((label, index) => ({
              id: propItem.sizeID.split(",")[index] ?? "",
              label: label.trim(),
              selected: index === 0, // First size selected by default
            }));
          setSizes(sizeEntries);

          const propAdditionalTopping =
            propItem.topping?.additionalToppingList ?? [];
          const propBaseTopping = propItem.topping?.baseToppingList ?? [];

          const baseCount = propBaseTopping.filter(
            (t) => t.baseTopping && t.unitPrice === 0,
          ).length;

          setBaseToppingAmount(baseCount);

          const additionalTopping = uniqueToppingSets(
            cart
              .map((item) => item.topping?.additionalToppingList ?? [])
              .filter((list) => isSameToppingList(list, propAdditionalTopping)),
          );

          const baseTopping = uniqueToppingSets(
            cart
              .map((item) => item.topping?.baseToppingList ?? [])
              .filter((list) => isSameToppingList(list, propBaseTopping)),
          );

          const toppingPrice = cart.reduce((sum, item) => {
            if (item.topping?.toppingPrice === propItem.topping?.toppingPrice) {
              return sum + (item.topping?.toppingPrice ?? 0);
            }
            return sum;
          }, 0);

          setToppingSelection(additionalTopping.flat());
          setBaseSelection(baseTopping.flat());
          setToppingPrice(toppingPrice);
          setToppingName(propItem.toppingName ?? "");
          setToppingList(propItem.toppingList ?? "");
        }
      } else if (propItem?.type === "GROUP") {
        refetchGroupProducts()
          .then(({ data }) => {
            if (data?.products) {
              const newVariations = data.products.map((item, idx) => ({
                id: item.productCode,
                label: item.name,
                price: item.price,
                sizeId: item.sizeID,
                selected: idx === 0,
                name: item.name,
                productID: item.productID,
                productWeight: item.productWeight,
              }));
              setVariations(newVariations);
              setSizes([
                ...Array.from(
                  new Set(
                    data.products.map(
                      (item: { sizeID: string }) => item.sizeID,
                    ),
                  ),
                ).map((uniqueSizeID, idx) => {
                  const item = data.products.find(
                    (product) => product.sizeID === uniqueSizeID,
                  );
                  return {
                    id: item?.sizeID ?? "",
                    label: item?.sizeName ?? "",
                    selected: idx === 0 ? true : false,
                  };
                }),
              ]);
            }
          })
          .catch((err) =>
            console.error("Failed to fetch group products:", err),
          );

        const propAdditionalTopping =
          propItem.topping?.additionalToppingList ?? [];
        const propBaseTopping = propItem.topping?.baseToppingList ?? [];

        const additionalTopping = uniqueToppingSets(
          cart
            .map((item) => item.topping?.additionalToppingList ?? [])
            .filter((list) => isSameToppingList(list, propAdditionalTopping)),
        );

        const baseTopping = uniqueToppingSets(
          cart
            .map((item) => item.topping?.baseToppingList ?? [])
            .filter((list) => isSameToppingList(list, propBaseTopping)),
        );

        const toppingPrice = cart.reduce((sum, item) => {
          if (item.topping?.toppingPrice === propItem.topping?.toppingPrice) {
            return sum + (item.topping?.toppingPrice ?? 0);
          }
          return sum;
        }, 0);

        setToppingSelection(additionalTopping.flat());
        setBaseSelection(baseTopping.flat());
        setToppingPrice(toppingPrice);
        setToppingName(propItem.topping?.toppingName ?? "");
        setToppingList(propItem.topping?.toppingList ?? "");
      }
    } else {
      if (!isOpen) {
        setQuantity(1);
        setIsLiked(false);
        setIsAddedToCart(false);
        setToppingPrice(0);
        setItemPrice(0);
        setVariations([]);
        setSelectedVariation(null);
        setSizes([]);
        setSelectedSizes(null);
        setRemarks("");
      }
    }
  }, [propItem, isOpen]);

  useEffect(() => {
    if (isOpen && propItem) {
      const existingItem = cart.find((item) => {
        if (propItem.toppingList) {
          if (propItem.type === "PRODUCT") {
            return (
              item.productCode === propItem.productCode &&
              item.remarks === propItem.remarks &&
              item.toppingList === propItem.toppingList
            );
          } else if (propItem.type === "GROUP") {
            return (
              item.productCode === propItem.productCode &&
              item.remarks === propItem.remarks &&
              item.sizeName === propItem.sizeName &&
              item.toppingList === propItem.toppingList
            );
          }
        } else {
          if (propItem.type === "PRODUCT") {
            return (
              item.productCode === propItem.productCode &&
              item.remarks === propItem.remarks &&
              item.topping?.toppingList === propItem.topping?.toppingList
            );
          } else if (propItem.type === "GROUP") {
            return (
              item.productCode === propItem.productCode &&
              item.remarks === propItem.remarks &&
              item.sizeName === propItem.sizeName &&
              item.topping?.toppingList === propItem.topping?.toppingList
            );
          }
        }
      });
      const existingVariations = variations.find(
        (item) => item.id === propItem.productCode,
      );
      const existingSize = sizes.find(
        (item) => item.label == propItem.sizeName,
      );

      if (existingItem) {
        setQuantity(existingItem.quantity || 1);
        setIsAddedToCart(false);
        if (selectedVariation === null) {
          setSelectedVariation(existingVariations ?? null);
        } else {
          setSelectedVariation(selectedVariation || null);
        }
        if (selectedSizes === null) {
          setSelectedSizes(existingSize ?? null);
        }
        if (propItem.remarks == remark || (propItem.remarks && remark === "")) {
          setRemarks(propItem.remarks || "");
        } else {
          setRemarks(remark || "");
        }
        if (existingItem.packaging) {
          setSelectedPackaging(existingItem.packaging);
        }
        // Reset this so we can update quantity
      } else {
        setQuantity(1);
      }
      setIsLiked(false);
    }
  }, [variations, sizes]);

  useEffect(() => {
    const itemPrice = selectedVariation?.price
      ? (selectedVariation?.price ?? 0)
      : (propItem?.price ?? 0);
    console.log(toppingPrice, itemPrice, "Ruka");
    setItemPrice((itemPrice + toppingPrice) * quantity);
  }, [propItem?.price, quantity, selectedVariation?.price, toppingPrice]);

  useEffect(() => {
    void refetchToppings();
  }, [refetchToppings, selectedVariation]);

  useEffect(() => {
    if (!isOpen) return; // only run when sheet is open
    if (!toppings || !propItem?.toppingList) return;

    const toppingName = propItem.toppingName
      ?.split(",")
      .map((name) => name.trim().toLowerCase());

    const normalized = toppings.toppings.map((t) => {
      const isInList = toppingName?.includes(t.ingredientName.toLowerCase());

      return {
        ...t,
        baseTopping: t.baseTopping === "Y",
        isSelected: isInList ? true : t.isSelected,
      };
    });

    console.log(propItem.toppingPrice, "Asa");

    setBaseSelection(normalized.filter((t) => t.unitPrice === 0));
    setToppingSelection(normalized.filter((t) => t.unitPrice !== 0));
    setToppingPrice(propItem?.toppingPrice ?? 0);
    setToppingList(propItem?.toppingList ?? "");
  }, [isOpen, propItem, toppings]);

  const handleVariationSelect = (variation: VariationOption) => {
    setSelectedVariation(variation);
    // Update the variations array to mark the selected variation
    setVariations(
      variations.map((v) => ({
        ...v,
        selected: true,
      })),
    );

    setSizes(
      sizes.map((s) => ({
        ...s,
        selected: true,
      })),
    );

    const matchSize = sizes.find((s) => s.id === variation.sizeId) ?? null;
    setSelectedSizes(matchSize);
    setItemPrice(variation.price);
  };

  const addToCart =
    (quantity: number) => (e: React.MouseEvent<HTMLButtonElement>) => {
      e.preventDefault();
      if (!propItem) return;

      if (baseSelection.length > 0) {
        if (baseSelection.every((t) => !t.isSelected)) {
          toast.error(translate("PleaseSelectChoice"));
          return;
        }
      }

      // If quantity is 0, remove the item from cart
      if (quantity === 0) {
        const updatedCart = cart.filter((item) => {
          if (propItem.type === "PRODUCT") {
            return !(
              item.productCode === propItem.productCode &&
              item.remarks === propItem.remarks &&
              item.sizeName === propItem.sizeName &&
              isSameToppingList(
                item.topping?.additionalToppingList ?? [],
                propItem.topping?.additionalToppingList ?? [],
              ) &&
              isSameToppingList(
                item.topping?.baseToppingList ?? [],
                propItem.topping?.baseToppingList ?? [],
              )
            );
          }
        });

        if (selectedVouchers) {
          const voucherItem = selectedVouchers.find(
            (item) =>
              !(item.discountMenuItemCodes ?? []).includes(
                propItem.productCode,
              ),
          );

          if (!voucherItem) {
            setSelectedVouchers([]);
            setVoucherAmount(0);
          }
        }

        setCart(updatedCart);
        setIsAddedToCart(true);

        if (itemPackaging) {
          const updatedPackaging = itemPackaging.filter((item) => {
            const isMatch =
              item.itemProductCode === propItem.productCode &&
              item.remarks === (remark ?? "") &&
              (propItem.type === "GROUP"
                ? item.sizeName === selectedSizes?.label
                : true);

            return !isMatch;
          });
          setItemPackaging(updatedPackaging);
        }

        setTimeout(() => {
          onOpenChange(false);
        }, 200);
        return;
      }

      const price = selectedVariation?.price
        ? (selectedVariation?.price ?? 0)
        : (propItem.price ?? 0);
      const fullPrice =
        price + (propItem.packaging?.takeawayPrice ?? 0) + toppingPrice;

      const toppings: ToppingList = {
        toppingList: toppingList,
        baseToppingList: baseSelection,
        additionalToppingList: toppingSelection,
        toppingPrice: toppingPrice,
        toppingName: toppingName,
      };

      const cartItem: MenuItemProps = {
        ...propItem,
        id: propItem.id,
        productType: propItem.productType ?? "",
        productCode: selectedVariation?.id ?? propItem.productCode,
        productID: selectedVariation?.productID ?? propItem.productID,
        quantity: quantity,
        rating: "",
        category: propItem.category,
        sizeName: selectedSizes?.label ?? "",
        sizeID: selectedSizes?.id ?? "",
        remarks: remark || "",
        groupName:
          propItem.type === "GROUP"
            ? `${propItem.groupName}`
            : `${propItem.groupName}`,
        name:
          propItem.type === "GROUP"
            ? `${selectedVariation?.name}`
            : propItem.name,
        price: selectedVariation?.price
          ? (selectedVariation?.price ?? 0)
          : (propItem.price ?? 0),
        fullPrice: fullPrice,
        topping: toppings,
        toppingName: toppingName,
        toppingPrice: toppingPrice,
        toppingList: toppingList,
        isFreeItem: false,
        productWeight: selectedVariation?.productWeight
          ? (selectedVariation?.productWeight ?? 0)
          : (propItem.productWeight ?? 0),
      };

      if (propItem.toppingList) {
        setCart((cart) => {
          const updatedCart = cart.filter((item) => {
            if (propItem.type === "PRODUCT") {
              return !(
                item.productCode === propItem.productCode &&
                item.remarks === propItem.remarks &&
                item.toppingList === propItem.toppingList
              );
            } else if (propItem.type === "GROUP") {
              return !(
                item.productCode === propItem.productCode &&
                item.remarks === propItem.remarks &&
                item.sizeName === propItem.sizeName &&
                item.toppingList === propItem.toppingList
              );
            }
            return true; // Default case for unmatched items
          });
          return updatedCart;
        });
      } else {
        setCart((cart) => {
          const updatedCart = cart.filter((item) => {
            if (propItem.type === "PRODUCT") {
              return !(
                item.productCode === propItem.productCode &&
                item.remarks === propItem.remarks &&
                isSameToppingList(
                  item.topping?.additionalToppingList ?? [],
                  propItem.topping?.additionalToppingList ?? [],
                ) &&
                isSameToppingList(
                  item.topping?.baseToppingList ?? [],
                  propItem.topping?.baseToppingList ?? [],
                )
              );
            } else if (propItem.type === "GROUP") {
              return !(
                item.productCode === propItem.productCode &&
                item.remarks === propItem.remarks &&
                item.sizeName === propItem.sizeName &&
                isSameToppingList(
                  item.topping?.additionalToppingList ?? [],
                  propItem.topping?.additionalToppingList ?? [],
                ) &&
                isSameToppingList(
                  item.topping?.baseToppingList ?? [],
                  propItem.topping?.baseToppingList ?? [],
                )
              );
            }
            return true; // Default case for unmatched items
          });
          return updatedCart;
        });
      }

      setIsAddedToCart(true); // Adjust logic as needed
      //const selectedSize = sizes.find((s) => s.selected);

      //Check if item already exists in cart
      setCart((prevCart) => {
        const existingItemIndex = prevCart.findIndex((item) => {
          if (propItem.toppingList) {
            if (propItem.type === "PRODUCT") {
              return (
                item.productCode === cartItem.productCode &&
                item.remarks === cartItem.remarks &&
                item.toppingList === cartItem.toppingList
              );
            } else if (propItem.type === "GROUP") {
              return (
                item.productCode === cartItem.productCode &&
                item.remarks === cartItem.remarks &&
                item.sizeName === cartItem.sizeName &&
                item.toppingList === cartItem.toppingList
              );
            }
            return false;
          } else {
            if (propItem.type === "PRODUCT") {
              return (
                item.productCode === cartItem.productCode &&
                item.remarks === cartItem.remarks &&
                item.toppingList === cartItem.toppingList
              );
            } else if (propItem.type === "GROUP") {
              return (
                item.productCode === cartItem.productCode &&
                item.remarks === cartItem.remarks &&
                item.sizeName === cartItem.sizeName &&
                isSameToppingList(
                  item.topping?.additionalToppingList ?? [],
                  cartItem.topping?.additionalToppingList ?? [],
                ) &&
                isSameToppingList(
                  item.topping?.baseToppingList ?? [],
                  cartItem.topping?.baseToppingList ?? [],
                )
              );
            }
            return false;
          }
        });

        console.log("Existing Item Index:", existingItemIndex);

        if (existingItemIndex !== -1) {
          // Update the quantity of the existing item
          const updatedCart = [...prevCart];
          updatedCart[existingItemIndex] = {
            ...updatedCart[existingItemIndex],
            quantity: (updatedCart[existingItemIndex].quantity || 0) + quantity,
          };
          console.log("Updated Cart (Quantity Increased):", updatedCart);
          return updatedCart;
        } else {
          // Add new item
          const newCart = [...prevCart, cartItem];
          console.log("Updated Cart (New Item Added):", newCart);
          return newCart;
        }
      });

      if (selectedPackaging) {
        if (selectedPackaging.takeawayPrice > 0) {
          const packagingItem: ItemPackaging = {
            id: propItem.id,
            productCode: selectedPackaging.takeawayCode,
            sizeID: selectedSizes?.id ?? "",
            menuGroup: selectedPackaging.takeawayType,
            unitPrice: selectedPackaging.takeawayPrice,
            toppingPrice: 0,
            quantity: quantity,
            itemProductCode: selectedVariation?.id ?? propItem.productCode,
            remarks: remark ?? "",
            sizeName: selectedSizes?.label ?? "",
            name: selectedPackaging.takeawayName,
            packagingSizeID: selectedPackaging.takeawaySizeId,
            topping: toppings,
            toppingNames: toppingName,
          };

          console.log("Cart after update:", itemPackaging);
          console.log("Packaging Item:", packagingItem);

          setItemPackaging((prev) => {
            const newItem = normalizeItem(packagingItem); // edited item (same id)

            // Step 1: update the item by id (direct replace, including quantity)
            let updated = prev.map((item) =>
              item.id === newItem.id ? { ...item, ...newItem } : item,
            );

            // Step 2: check if this edit made it identical to ANOTHER row (different id)
            const targetIndex = updated.findIndex((i) => i.id === newItem.id);

            const dupIndex = updated.findIndex(
              (item, idx) =>
                idx !== targetIndex && // must be a different row
                isSameItemPackaging(item, newItem),
            );

            if (dupIndex !== -1) {
              // ✅ merge: sum quantities
              updated[dupIndex] = {
                ...updated[dupIndex],
                quantity: updated[dupIndex].quantity + newItem.quantity,
              };

              // remove the edited row (since it merged into dupIndex)
              updated = updated.filter((_, idx) => idx !== targetIndex);
            }

            return updated;
          });
        }
        // if (itemPackaging) {
        //   const existingPackagingIndex = itemPackaging.findIndex((item) => {
        //     if (cartItem.type == "PRODUCT") {
        //       return (
        //         item.productCode === cartItem.productCode &&
        //         item.remarks === cartItem.remarks
        //       );
        //     } else if (cartItem.type === "GROUP") {
        //       return (
        //         item.productCode === cartItem.productCode &&
        //         item.remarks === cartItem.remarks &&
        //         item.sizeName === cartItem.sizeName
        //       );
        //     }
        //   });
        // }
      }

      setIsAddedToCart(true);

      // Close the modal after a timeout
      setTimeout(() => {
        onOpenChange(false);
      }, 200);
    };

  // for many than 1 baseTopping and also the unitPrice is 0
  const handleBaseSelection = (selected: ToppingItem, isChecked: boolean) => {
    // Update baseSelection
    setBaseSelection((prev) =>
      prev.map((item) =>
        item.ingredientCode === selected.ingredientCode
          ? { ...item, isSelected: isChecked } // set isSelected based on checkbox
          : item,
      ),
    );

    // Update topping names
    setToppingName((prev) => {
      const names = prev ? prev.split(", ") : [];

      if (isChecked) {
        // Add if not already there
        if (!names.includes(selected.ingredientName)) {
          names.push(selected.ingredientName);
        }
      } else {
        // Remove if unchecked
        const index = names.indexOf(selected.ingredientName);
        if (index >= 0) names.splice(index, 1);
      }

      return names.join(", ");
    });

    // Update topping list
    setToppingList((prev) => {
      const prevArr = prev ? prev.split(" ") : [];

      // Remove any previous entry for this topping
      const filteredArr = prevArr.filter(
        (t) => !t.endsWith(selected.ingredientCode),
      );

      // Add based on isChecked
      filteredArr.push(
        isChecked
          ? `+1${selected.ingredientCode}`
          : `-${selected.ingredientCode}`,
      );

      return filteredArr.join(" ");
    });
  };

  const handleBaseSelect = (selected: ToppingItem) => {
    setBaseSelection((prev) =>
      prev.map((item) => ({
        ...item,
        isSelected: item.ingredientCode === selected.ingredientCode, // true for selected, false for all others
      })),
    );

    // setSelectedBaseTopping((prev) =>
    //   prev.map((item) => ({
    //     ...item,
    //     isSelected: item.toppingId === selected.ingredientId,
    //   })),
    // );

    const group = selected.ingredientGroup;

    setToppingName((prev) => {
      const names = prev ? prev.split(", ") : [];

      // remove names belonging to the same group
      const filteredNames = names.filter((n) => {
        const item = baseSelection.find((i) => i.ingredientName === n);
        return item?.ingredientGroup !== group;
      });

      // add the new selected ingredientName
      filteredNames.push(selected.ingredientName);

      return filteredNames.join(", ");
    });

    setToppingList((prev) => {
      const updatedArr: string[] = [];

      // Find the base topping (the one marked as baseTopping: true)
      const base = baseSelection.find((i) => i.baseTopping);
      if (!base) return prev; // no base, keep previous

      if (selected.ingredientCode === base.ingredientCode) {
        // If user re-selects the base topping, only keep +1BASE
        updatedArr.push(`+1${base.ingredientCode}`);
      } else {
        // Otherwise, flip base to negative and add the new selection
        updatedArr.push(`-${base.ingredientCode}`);
        updatedArr.push(`+1${selected.ingredientCode}`);
      }

      return updatedArr.join(" ");
    });
  };

  const toggleTopping = (
    id: string,
    price: number,
    isChecked: boolean,
    code: string,
    name: string,
  ) => {
    if (isChecked) {
      setToppingPrice((p) => p + price);
      console.log("toggleTopping", toppingList);

      // setAdditionalToppingSelection((prev) =>
      //   prev
      //     .map((item) =>
      //       item.toppingId === id
      //         ? { ...item, isSelected: true } // update existing
      //         : item,
      //     )
      //     .concat(
      //       // if it doesn't exist, add it
      //       prev.some((item) => item.toppingId === id)
      //         ? []
      //         : [{ toppingId: id, isSelected: true }],
      //     ),
      // );

      setToppingList((prev) => {
        const newCode = `+1${code}`;
        // split safely into array by spaces instead of commas
        const arr = prev ? prev.split(" ") : [];

        if (!arr.includes(newCode)) {
          arr.push(newCode);
        }

        // return space-separated string
        return arr.join(" ");
      });

      console.log("Hina", toppingName);

      setToppingName((prev) => {
        const arr = prev ? prev.split(", ") : [];
        if (!arr.includes(name)) {
          arr.push(name);
        }
        return arr.join(", ");
      });

      setToppingSelection((prev) =>
        prev.map((item) =>
          item.ingredientCode === code
            ? { ...item, isSelected: isChecked }
            : item,
        ),
      );
    } else {
      setToppingPrice((p) => p - price);

      setToppingSelection((prev) =>
        prev.map((item) =>
          item.ingredientCode === code
            ? { ...item, isSelected: isChecked }
            : item,
        ),
      );

      setToppingList(
        (prev) =>
          prev
            .split(" ") // string → array
            .filter((c) => c !== `+1${code}`)
            .join(" "), // array → string
      );

      setToppingName((prev) =>
        prev
          .split(", ")
          .filter((n) => n !== name)
          .join(", "),
      );
    }
  };

  const incrementQuantity = () => setQuantity(quantity + 1);
  const decrementQuantity = () => setQuantity(Math.max(0, quantity - 1));
  const toggleLike = () => setIsLiked(!isLiked);

  const buttonText = (() => {
    if (quantity === 0) return translate("Remove");

    const existingItem = cart.find(
      (item) => item?.productCode === propItem?.productCode,
    );
    if (existingItem) {
      return translate("UpdateCart");
    }
    return isAddedToCart ? translate("AddedToCart") : translate("AddToCart");
  })();

  const image = propItem?.image?.trim() ?? "";
  const safeSrc = image || "";

  return (
    <>
      {!propIsOpen && !propOnOpenChange && (
        <Button onClick={() => setInternalIsOpen(true)}>
          {translate("OpenMenuItemDetails")}
        </Button>
      )}
      <Sheet open={isOpen} onOpenChange={onOpenChange}>
        <SheetContent
          side="right"
          className="w-full max-w-full sm:max-w-md p-0 overflow-hidden h-screen bg-white"
          style={{
            height: "100dvh",
          }}
        >
          <style>
            {`
            .hide-scrollbar::-webkit-scrollbar {
              display: none;
            }
            .hide-scrollbar {
              -ms-overflow-style: none;
              scrollbar-width: none;
              -webkit-overflow-scrolling: touch;
            }
            @media (max-width: 640px) {
              .sheet-mobile-container {
                width: 100vw;
                max-width: 100vw;
              }
            }
          `}
          </style>
          {isOpen && propItem && (
            <div className="flex flex-col h-full w-full max-w-full sm:max-w-md mx-auto sheet-mobile-container">
              <main className="flex-1 overflow-y-auto hide-scrollbar">
                <button
                  className="absolute top-4 left-4 z-10 w-8 h-8 cursor-pointer text-secondary/100"
                  onClick={() => onOpenChange(false)}
                >
                  <span className="absolute inset-0 rounded-full bg-primary opacity-15" />
                  <ChevronLeft className="relative w-6 h-6 left-1" />
                </button>
                <div className="h-1/2 min-h-[300px] relative">
                  <img
                    src={safeSrc}
                    alt={propItem.name ?? "menu image"}
                    className="absolute inset-0 w-full h-full object-cover"
                    loading="eager"
                    onError={(e) => {
                      e.currentTarget.src = "";
                    }}
                  />
                </div>

                <div className="flex flex-col mx-4 sm:mx-6 p-4 sm:p-5 -mt-28 relative bg-amber-200/80 rounded-2xl">
                  <div
                    onClick={toggleLike}
                    className="absolute top-2 right-2 p-3 rounded-full transition-colors bg-transparent focus-visible:ring-transparent hover:bg-transparent hover:ring-transparent"
                    aria-label={isLiked ? "Unlike" : "Like"}
                  >
                    <Heart
                      className={cn(
                        "h-6 w-6",
                        isLiked
                          ? "fill-red-500 text-red-500"
                          : "text-secondary",
                      )}
                    />
                  </div>
                  <div className="flex flex-wrap gap-1.5 mb-2 max-w-full">
                    {matchingFlags.map((flag, index) => (
                      <div
                        key={`${flag.flagName}-${index}`}
                        className="flex items-center gap-1.5 rounded-full px-3 py-0.5 mb-2"
                        style={{
                          backgroundColor: flag.flagProp,
                        }}
                      >
                        <img
                          className="h-6 w-6"
                          src={flag.flagImage}
                          alt={flag.flagName}
                        />
                        <span className="text-md font-medium text-white">
                          {flag.flagName}
                        </span>
                      </div>
                    ))}
                  </div>
                  <h1 className="text-2xl font-medium text-primary break-words">
                    {propItem.groupName ? propItem.groupName : propItem.name}
                  </h1>
                  <div className="text-3xl font-bold text-tertiary-foreground">
                    RM {propItem.price.toFixed(2)}
                  </div>
                  {(propItem.histOrderQty ?? 0) >= 100 && (
                    <div className="flex items-center text-sm">
                      <div className="relative w-4 h-4">
                        <Image
                          src="/images/OrderBag.svg"
                          alt=""
                          fill
                          className="object-contain"
                        />
                      </div>
                      <span className="text-primary ml-2">
                        {propItem.histOrderQty} {translate("Orders")}
                      </span>
                    </div>
                  )}
                </div>

                <div className="mx-4 sm:mx-6 pt-5">
                  <p className="text-primary font-normal text-opacity-80 break-words">
                    {propItem.desc}
                  </p>
                </div>

                <div className="relative">
                  {(isLoadingGroupProducts || isLoadTopping) && (
                    <LoadingAnimation className="absolute inset-0 flex items-center justify-center z-50" />
                  )}
                </div>

                {propItem.type === "GROUP" && (
                  <div className="mx-4 sm:mx-6 my-3">
                    <h2 className="text-primary font-bold">
                      {translate("Variation")}
                      <span className="mx-2 text-quaternary-foreground font-medium">
                        ({translate("PickOne")})
                      </span>
                    </h2>
                  </div>
                )}

                <div className="mx-4 sm:mx-6 space-y-4 my-4">
                  {variations.map((variation) => (
                    <div
                      key={variation.id}
                      onClick={() => handleVariationSelect(variation)}
                      className="flex items-center gap-3 w-full"
                    >
                      <RadioGroup>
                        <div className="">
                          <RadioGroupItem
                            value={variation.id.toString()}
                            checked={selectedVariation?.id === variation.id}
                            className={cn(
                              "flex items-center justify-center p-2 rounded-full",
                              selectedVariation?.id === variation.id
                                ? "text-quaternary-foreground border-quaternary-foreground"
                                : "text-gray-500 border-gray-500 transparent",
                            )}
                          />
                        </div>
                      </RadioGroup>
                      <span className="text-primary break-words">
                        {variation.label}
                      </span>
                    </div>
                  ))}
                </div>

                <>
                  {baseSelection.length > 0 && (
                    <div className="mx-4 sm:mx-6">
                      <h2 className="text-primary font-bold">
                        {translate("ChoiceSelection")}
                      </h2>
                    </div>
                  )}

                  <div className="mx-4 sm:mx-6 space-y-4 mt-4 mb-8">
                    {baseToppingAmount > 1 ? (
                      <div>
                        {baseSelection.map((baseSelection) => (
                          <label
                            key={baseSelection.ingredientCode}
                            className="flex items-center gap-3 w-full justify-between"
                          >
                            <div className="flex items-center gap-3 m-1">
                              <input
                                type="checkbox"
                                checked={baseSelection.isSelected}
                                onChange={(e) =>
                                  handleBaseSelection(
                                    baseSelection,
                                    e.target.checked,
                                  )
                                }
                                className={`
  w-4 h-4 border-2
  ${
    baseSelection.ingredientCode === baseSelection.ingredientCode
      ? "border-quaternary-foreground bg-quaternary-foreground"
      : "border-gray-500 bg-white"
  }
  transition-colors
`}
                              />
                              <span className="text-primary break-words">
                                {baseSelection.ingredientName}
                              </span>
                            </div>
                          </label>
                        ))}
                      </div>
                    ) : (
                      <div>
                        {baseSelection.map((selection) => (
                          <div
                            key={selection.ingredientCode}
                            className="flex items-center gap-3 w-full justify-between"
                            onClick={() => handleBaseSelect(selection)}
                          >
                            <div className="flex items-center gap-3">
                              <RadioGroup>
                                <div>
                                  <RadioGroupItem
                                    value={selection.ingredientCode}
                                    checked={selection.isSelected}
                                    className={cn(
                                      "flex items-center justify-center p-2 rounded-full",
                                      selection.isSelected
                                        ? "text-quaternary-foreground border-quaternary-foreground"
                                        : "text-gray-500 border-gray-500",
                                    )}
                                  />
                                </div>
                              </RadioGroup>
                              <span className="text-primary break-words">
                                {selection.ingredientName}
                              </span>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </>

                {toppingSelection.length > 0 && (
                  <>
                    <div className="mx-4 sm:mx-6">
                      <h2 className="text-primary font-bold">
                        {translate("ToppingSelection")}
                      </h2>
                    </div>
                    <div className="mx-4 sm:mx-6 space-y-4 mt-4 mb-8">
                      {toppingSelection.map((topping) => (
                        <label
                          key={topping.ingredientCode}
                          className="flex items-center gap-3 w-full justify-between"
                        >
                          <div className="flex items-center gap-3">
                            <input
                              type="checkbox"
                              checked={topping.isSelected}
                              onChange={(e) =>
                                toggleTopping(
                                  topping.ingredientId,
                                  topping.unitPrice,
                                  e.target.checked,
                                  topping.ingredientCode,
                                  topping.ingredientName,
                                )
                              }
                              className={`
                                  w-4 h-4 border-2
                                  ${
                                    selected.includes(topping.ingredientId)
                                      ? "border-quaternary-foreground bg-quaternary-foreground"
                                      : "border-gray-500 bg-white"
                                  }
                                  transition-colors
                                `}
                            />
                            <span className="text-primary break-words">
                              {topping.ingredientName}
                            </span>
                          </div>
                          <span className="text-secondary-foreground whitespace-nowrap">
                            + RM{topping.unitPrice.toFixed(2)}
                          </span>
                        </label>
                      ))}
                    </div>
                  </>
                )}

                {selectedPackaging &&
                  selectedPackaging.takeawayName !== "" &&
                  selectedPackaging.takeawayPrice !== 0 && (
                    <>
                      <div className="mx-4 sm:mx-6">
                        <h2 className="text-primary font-bold">
                          {translate("MerchantAppliedFees")}
                        </h2>
                      </div>

                      <div className="mx-4 sm:mx-6 space-y-4 mt-4 mb-8">
                        <div className="flex items-center gap-3 w-full justify-between">
                          <div className="flex items-center gap-3">
                            <RadioGroup>
                              <div>
                                <RadioGroupItem
                                  value={selectedPackaging.takeawayName ?? ""}
                                  checked={true}
                                  className={cn(
                                    "flex items-center justify-center p-2 rounded-full text-quaternary-foreground border-quaternary-foreground",
                                  )}
                                />
                              </div>
                            </RadioGroup>
                            <span className="text-primary break-words">
                              {selectedPackaging?.takeawayName}
                            </span>
                          </div>
                          <span className="text-secondary-foreground whitespace-nowrap">
                            + RM{selectedPackaging?.takeawayPrice.toFixed(2)}
                          </span>
                        </div>
                      </div>
                    </>
                  )}

                <div className="mx-4 sm:mx-6 mb-32">
                  <label
                    htmlFor="note"
                    className="text-sm font-bold text-primary flex flex-row gap-2 mb-2"
                  >
                    <NotepadText className="w-5 h-5" />
                    {translate("NoteToKitchen")}{" "}
                    <span className="font-normal text-quaternary-foreground">
                      ({translate("Optional")})
                    </span>
                  </label>
                  <textarea
                    id="note"
                    rows={1}
                    tabIndex={-1}
                    autoFocus={false}
                    value={remark}
                    placeholder={translate("PH_Note")}
                    onChange={(e) => setRemarks(e.target.value)}
                    className="mt-1 bg-gray-100 block w-full p-2.5 border border-gray-300 rounded-2xl focus:border-transparent focus:ring-transparent sm:text-sm text-primary focus:text-primary"
                  />
                </div>
              </main>
              <footer className="sticky bottom-0 z-50 p-4 sm:p-6 bg-tertiary flex items-center justify-between h-28 rounded-t-3xl w-full shadow-[0_-2px_16px_0_rgba(0,0,0,0.2)]">
                <div className="flex items-center bg-transparent">
                  <Button
                    variant={"secondary"}
                    onClick={decrementQuantity}
                    className="rounded-full size-10 p-0 border border-primary"
                    aria-label="Decrease quantity"
                    disabled={isAddedToCart}
                  >
                    <Minus style={{ width: "20", height: "20" }} />
                  </Button>
                  <span className="mx-4 text-xl text-primary">{quantity}</span>
                  <Button
                    variant={"secondary"}
                    onClick={incrementQuantity}
                    className="rounded-full size-10 p-0 border border-primary"
                    aria-label="Increase quantity"
                    disabled={isAddedToCart}
                  >
                    <Plus style={{ width: "20", height: "20" }} />
                  </Button>
                </div>
                <Button
                  variant={quantity === 0 ? "destructive" : "default"}
                  onClick={addToCart(quantity)}
                  className={cn(
                    "border border-primary text-lg font-medium flex-grow ml-4 sm:ml-8 py-7 rounded-full",
                    isAddedToCart
                      ? "opacity-50 cursor-not-allowed"
                      : "active:opacity-30",
                  )}
                  disabled={isAddedToCart}
                >
                  {buttonText}
                </Button>
              </footer>
            </div>
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

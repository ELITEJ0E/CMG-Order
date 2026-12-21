import { Suspense, useCallback, useEffect, useState } from "react";
import Image from "next/image";
import { Heart, NotepadText } from "lucide-react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useAppContext } from "../context/AppContext";
import { type FoodItem } from "../menu/constants";
import { RadioGroup, RadioGroupItem } from "@/components/ui/radio-group";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import { set } from "date-fns";

export interface ISVGProps extends React.SVGProps<SVGSVGElement> {
  size?: number;
  className?: string;
}

type Packaging = {
  takeawaySizeId: string;
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
};

type FreeItemProduct = {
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
  sizeName: string;
  desc: string;
  type: string;
  storeBrand: string;
  histOrderQty: number;
  packaging: Packaging;
  productWeight: number;
  rewardId: string;
  voucherType: string;
  rewardName: string;
  campaignId: string;
  menuItemCodes: string[];
};

type SelectedVouchers = {
  id: string;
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
  menuCode: string;
  voucherTypes: string;
  campaignId: string;
  voucherType: string;
  menuId: string;
  menuItemCodes: string[];
  discountMenuItemCodes: string[];
};

type Flag = {
  flagName: string;
  flagProp: string;
  flagImage: string;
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

type MenuItemProps = {
  id: string;
  image: string;
  name: string;
  groupName?: string;
  productCode: string;
  productType?: string;
  productID?: string;
  rating?: string;
  price: number;
  category: string;
  sizeID: string;
  sizeName: string;
  quantity?: number;
  flags?: Flag[];
  desc?: string;
  type: string;
  tierNo?: number;
  variation?: string;
  remarks?: string;
  histOrderQty?: number;
  packaging?: Packaging;
  fullPrice?: number;
  isBlocked?: boolean;
  topping?: ToppingList;
  toppingList?: string;
  toppingName?: string;
  toppingPrice?: number;
  productWeight?: number;
  isFreeItem?: boolean;
};

export const LoadingSpinner = ({
  size = 24,
  className,
  ...props
}: ISVGProps) => {
  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      width={size}
      height={size}
      {...props}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={cn("animate-spin", className)}
    >
      <path d="M21 12a9 9 0 1 1-6.219-8.56" />
    </svg>
  );
};
interface MenuItemDetailsProps {
  isOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  item?: FoodItem;
}
// type ToppingItem = {
//   ingredientId: string;
//   ingredientType: string;
//   ingredientName: string;
//   ingredientCode: string;
//   productID: string;
//   ingredientSizeCode: string;
//   ingredientGroup: string;
//   unitPrice: number;
//   maxToppingCount: string;
//   baseTopping: boolean;
//   isSelected: boolean;
// };

// type ToppingList = {
//   toppingList: string;
//   baseToppingList: ToppingItem[];
//   additionalToppingList: ToppingItem[];
//   toppingPrice: number;
//   toppingName?: string;
// };

export default function FreeItemDetails({
  isOpen: propIsOpen,
  onOpenChange: propOnOpenChange,
  item: propItem,
}: MenuItemDetailsProps) {
  const [internalIsOpen, setInternalIsOpen] = useState(false);
  const [quantity, setQuantity] = useState(1);
  const [isLiked, setIsLiked] = useState(false);
  const [isAddedToCart, setIsAddedToCart] = useState(false);
  const [freeItemImage, setFreeItemImage] = useState("");
  const [freeItemName, setFreeItemName] = useState("");
  const [selectedFreeItemId, setSelectedFreeItemId] = useState("");
  const [selectedFreeItem, setSelectedFreeItem] =
    useState<MenuItemProps | null>(null);
  const [selectedFreeItemRewardId, setSelectedFreeItemRewardId] = useState("");
  const [selectedFreeItemReward, setSelectedFreeItemReward] =
    useState<SelectedVouchers | null>(null);
  const [baseSelection, setBaseSelection] = useState<ToppingItem[]>([]);
  const [baseToppingAmount, setBaseToppingAmount] = useState(0);
  const [toppingName, setToppingName] = useState("");
  const [toppingList, setToppingList] = useState<string>("");
  const [productID, setProductID] = useState("");

  const { translate } = useTranslation();

  const isOpen = propIsOpen !== undefined ? propIsOpen : internalIsOpen;
  const {
    cart,
    setCart,
    freeItemList,
    setSelectedVouchers,
    storeId,
    orderType,
  } = useAppContext();

  const onOpenChange = propOnOpenChange ?? setInternalIsOpen;
  const [remark, setRemarks] = useState("");

  const now = new Date();

  const malaysiaTime = now.toLocaleTimeString("en-MY", {
    timeZone: "Asia/Kuala_Lumpur",
    hour: "2-digit",
    minute: "2-digit",
    hour12: false, // gives 24-hour format like "10:00"
  });

  //console.log("storeId for EditMenuDetails",storeId)
  // Fetch flags data
  // const { data: flagsData } = api.post.getFlags.useQuery({
  //   storeId: storeId ?? "",
  // }) as APIResponseFlags;
  //storeId: "11111",
  // Find matching flag for the current item
  // const matchingFlags =
  //   flagsData?.filter((flag) => flag.productCode === propItem?.productCode) ??
  //   [];

  console.log("propItem render log:", propItem);

  const {
    data: toppings,
    refetch: refetchToppings,
    isLoading: isLoadTopping,
  } = api.get.getProductTopping.useQuery(
    {
      productID: productID ?? "",
      storeID: storeId ?? "",
      orderType: (orderType ?? "pickup").toUpperCase(),
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
       toppingDateTime: malaysiaTime,
    },
    { enabled: productID ? true : false },
  );

  useEffect(() => {
    if (propItem) {
      setFreeItemImage(propItem.image);
      setFreeItemName(propItem.name);
      setSelectedFreeItemId(propItem.productID ?? "");
      setSelectedFreeItem(propItem);
      setProductID(propItem.productID ?? "");
    }
  }, [propItem]);

  useEffect(() => {
    const fetchToppings = async () => {
      await refetchToppings();
    };

    fetchToppings();
  }, [productID]);

  useEffect(() => {
    if (!toppings?.toppings) {
      setBaseToppingAmount(0);
      setBaseSelection([]);
      setToppingList("");
      setToppingName("");
      return;
    }

    // Normalize toppings
    const normalized = toppings.toppings.map((t) => ({
      ...t,
      baseTopping: t.baseTopping === "Y",
      isSelected: t.baseTopping === "Y" ? true : t.isSelected,
    }));

    const baseCount = normalized.filter(
      (t) => t.baseTopping && t.unitPrice === 0,
    ).length;
    setBaseToppingAmount(baseCount);

    // Split into base & paid groups
    const base = normalized.filter((t) => t.unitPrice === 0);

    setBaseSelection(base);

    const baseToppingName = base
      .filter((t) => t.isSelected)
      .map((t) => t.ingredientName)
      .join(", ");

    // Build topping list
    const newBaseList = base
      .filter((t) => t.isSelected)
      .map((t) => `+1${t.ingredientCode}`);

    setToppingList(newBaseList.join(" "));
    setToppingName(baseToppingName);
  }, [toppings]);

  const freeItemProducts = freeItemList?.flatMap((item) => item.products) ?? [];

  const addToCart = () => {
    console.log("Add to cart function called", propItem, selectedFreeItem);
    if (!propItem) return;
    if (!selectedFreeItem) return;

    setCart((prevCart) => {
      // Remove any existing item with the same id
      const filteredCart = prevCart.filter(
        (item) => item.id !== selectedFreeItem.id,
      );

      const toppings: ToppingList = {
        toppingList: toppingList,
        baseToppingList: baseSelection,
        additionalToppingList: [],
        toppingPrice: 0,
        toppingName: toppingName,
      };

      // Add the new selected item with the desired quantity
      const newItem = {
        ...selectedFreeItem,
        quantity,
        remarks: remark,
        groupName: selectedFreeItem.groupName ?? "",
        productType: selectedFreeItem.productType ?? "",
        rating: selectedFreeItem.rating ?? "",
        toppingList: toppingList,
        toppingName: toppingName,
        toppings: toppings,
      };

      const newCart = [...filteredCart, newItem];
      console.log("Updated Cart (Replaced Item):", newCart);
      return newCart;
    });

    setIsAddedToCart(true);

    setSelectedVouchers((prev) => {
      if (!selectedFreeItemReward) return prev ?? [];

      const list = prev ?? [];

      const index = list.findIndex(
        (item) => item.id === selectedFreeItemReward.id,
      );

      if (index !== -1) {
        const existing = list[index];

        if (
          existing.promoCode === selectedFreeItemReward.promoCode &&
          existing.discountMenuItemCodes ===
            selectedFreeItemReward.discountMenuItemCodes
        ) {
          return list;
        }

        //Different reward -> remove the old one, then add the new one
        const removed = list.filter((_, i) => i !== index);
        return [...removed, selectedFreeItemReward];
      }

      return [...list, selectedFreeItemReward];
    });

    // Close the modal after a timeout
    setTimeout(() => {
      onOpenChange(false);
    }, 200);
  };

  // const toggleTopping = (
  //   id: string,
  //   price: number,
  //   isChecked: boolean,
  //   code: string,
  //   name: string,
  // ) => {
  //   if (isChecked) {
  //     setToppingPrice((p) => p + price);
  //     console.log("toggleTopping", toppingList);

  //     // setAdditionalToppingSelection((prev) =>
  //     //   prev
  //     //     .map((item) =>
  //     //       item.toppingId === id
  //     //         ? { ...item, isSelected: true } // update existing
  //     //         : item,
  //     //     )
  //     //     .concat(
  //     //       // if it doesn't exist, add it
  //     //       prev.some((item) => item.toppingId === id)
  //     //         ? []
  //     //         : [{ toppingId: id, isSelected: true }],
  //     //     ),
  //     // );

  //     setToppingList((prev) => {
  //       const newCode = `+1${code}`;
  //       // split safely into array by spaces instead of commas
  //       const arr = prev ? prev.split(" ") : [];

  //       if (!arr.includes(newCode)) {
  //         arr.push(newCode);
  //       }

  //       // return space-separated string
  //       return arr.join(" ");
  //     });

  //     console.log("Hina", toppingName);

  //     setToppingName((prev) => {
  //       const arr = prev ? prev.split(", ") : [];
  //       if (!arr.includes(name)) {
  //         arr.push(name);
  //       }
  //       return arr.join(", ");
  //     });

  //     setToppingSelection((prev) =>
  //       prev.map((item) =>
  //         item.ingredientCode === code
  //           ? { ...item, isSelected: isChecked }
  //           : item,
  //       ),
  //     );
  //   } else {
  //     setToppingPrice((p) => p - price);

  //     setToppingSelection((prev) =>
  //       prev.map((item) =>
  //         item.ingredientCode === code
  //           ? { ...item, isSelected: isChecked }
  //           : item,
  //       ),
  //     );

  //     setToppingList(
  //       (prev) =>
  //         prev
  //           .split(" ") // string → array
  //           .filter((c) => c !== `+1${code}`)
  //           .join(" "), // array → string
  //     );

  //     setToppingName((prev) =>
  //       prev
  //         .split(", ")
  //         .filter((n) => n !== name)
  //         .join(", "),
  //     );
  //   }
  // };

  // const incrementQuantity = () => setQuantity(quantity + 1);
  // const decrementQuantity = () => setQuantity(Math.max(0, quantity - 1));
  const toggleLike = () => setIsLiked(!isLiked);

  const handleBaseSelection = useCallback(
    (selected: ToppingItem, isChecked: boolean) => {
      // Update baseSelection
      setBaseSelection((prev) =>
        prev.map((item) =>
          item.ingredientCode === selected.ingredientCode
            ? { ...item, isSelected: isChecked }
            : item,
        ),
      );

      // Update topping names
      setToppingName((prev) => {
        const names = prev ? prev.split(", ") : [];
        if (isChecked) {
          // Add if not already there
          if (!names.includes(selected.ingredientName))
            names.push(selected.ingredientName);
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
    },
    [],
  );

  const handleBaseSelect = useCallback(
    (selected: ToppingItem) => {
      setBaseSelection((prev) =>
        prev.map((item) => ({
          ...item,
          isSelected: item.ingredientCode === selected.ingredientCode,
        })),
      );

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
    },
    [baseSelection],
  );

  const handleFreeItemSelection = (freeItem: FreeItemProduct) => {
    setSelectedFreeItemId(freeItem.productID);

    const cartItem: MenuItemProps = {
      id: propItem?.id ?? "",
      image: freeItem.image ?? "",
      name: freeItem.name ?? "",
      groupName: freeItem.name ?? "",
      productCode: freeItem.productCode ?? "",
      productType: freeItem.productType ?? "",
      productID: freeItem.productID ?? "",
      rating: "",
      price: 0,
      category: freeItem.category ?? "",
      sizeID: freeItem.sizeID ?? "",
      sizeName: freeItem.sizeName ?? "",
      quantity: 1,
      flags: [],
      desc: freeItem.desc ?? "",
      type: freeItem.type ?? "",
      tierNo: freeItem.tierNo ?? "",
      variation: "",
      remarks: remark,
      histOrderQty: freeItem.histOrderQty ?? 0,
      packaging: freeItem.packaging ?? undefined,
      fullPrice: 0,
      isBlocked: false,
      topping: undefined,
      toppingList: "",
      toppingName: "",
      toppingPrice: 0,
      productWeight: freeItem.productWeight ?? 0,
      isFreeItem: true,
    };
    const selectedVoucher = {
      id: propItem?.id ?? "",
      promoCode: freeItem.rewardId ?? "",
      menuGroup: freeItem.voucherType ?? "",
      itemID: "",
      itemName: freeItem.rewardName ?? "",
      itemQty: "1",
      itemPrice: "0",
      sizeID: "0",
      specialInstruction: "",
      minSpendingAmount: 0,
      voucherCode: "",
      menuCode: freeItem.productCode ?? "",
      voucherTypes: freeItem.voucherType ?? "",
      campaignId: freeItem.campaignId ?? "",
      voucherType: freeItem.voucherType ?? "",
      menuId: freeItem.productID ?? "",
      menuItemCodes: freeItem.menuItemCodes ?? [],
      discountMenuItemCodes: [freeItem.productCode ?? ""],
    };
    setSelectedFreeItemRewardId(propItem?.id ?? "");
    setSelectedFreeItem(cartItem);
    setSelectedFreeItemReward(selectedVoucher);

    setFreeItemImage(freeItem.image ?? "");
    setFreeItemName(freeItem.name ?? "");
    setProductID(freeItem.productID ?? "");
  };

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
          className="mx-auto w-full sm:max-w-md p-0 overflow-y-auto h-screen"
        >
          <style>
            {`
            .hide-scrollbar::-webkit-scrollbar {
              display: none;
            }
            .hide-scrollbar {
              -ms-overflow-style: none;
              scrollbar-width: none;
            }
          `}
          </style>
          {isOpen && propItem && (
            <div className="flex flex-col h-full bg-white max-w-md mx-auto rounded-t-3xl">
              <main className="flex-1 overflow-y-auto hide-scrollbar">
                <div className="h-1/2 relative">
                  <Image
                    src={freeItemImage}
                    alt={freeItemName}
                    fill
                    className="object-cover"
                  />
                </div>

                <div className="flex flex-col mx-6 p-5 -mt-28 relative bg-amber-200/80 rounded-2xl">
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
                  {/* <div className="flex flex-wrap gap-1.5 mb-2 w-[300px] ">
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
                  </div> */}
                  <h1 className="text-2xl font-medium text-primary">
                    {freeItemName}
                  </h1>
                  <div className="text-3xl font-bold text-tertiary-foreground">
                    RM {0}
                  </div>
                  {/* {(propItem.histOrderQty ?? 0) >= 100 && (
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
                  )} */}
                </div>

                <div className="mx-6 pt-5">
                  <p className="text-primary font-normal text-opacity-80">
                    {propItem.desc}
                  </p>
                </div>
                <div className="mx-6 my-3">
                  <h2 className="text-primary font-bold">
                    {translate("FreeItemOption")}
                    <span className="mx-2 text-quaternary-foreground font-medium">
                      ({translate("PickOne")})
                    </span>
                  </h2>
                </div>

                <div>
                  {freeItemList === null ? (
                    <div className="flex justify-center items-center py-6">
                      <div className="loader spinner" />
                    </div>
                  ) : (
                    <div className="mx-6 space-y-4 my-4">
                      {freeItemProducts.map((freeItem) => (
                        <div
                          key={freeItem.productID}
                          onClick={() => handleFreeItemSelection(freeItem)}
                          className="flex items-center gap-3 w-full"
                        >
                          <RadioGroup>
                            <div className="">
                              <RadioGroupItem
                                value={freeItem.productID.toString()}
                                checked={
                                  selectedFreeItemId === freeItem.productID
                                }
                                className={cn(
                                  "flex items-center justify-center p-2 rounded-full",
                                  selectedFreeItemId === freeItem.productID
                                    ? "text-quaternary-foreground border-quaternary-foreground"
                                    : "text-gray-500 border-gray-500 transparent",
                                )}
                              />
                            </div>
                          </RadioGroup>
                          <span className="text-primary">{freeItem.name}</span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>

                <div>
                  {baseSelection.length > 0 && (
                    <div className="mx-6">
                      <h2 className="text-primary font-bold">
                        {translate("ChoiceSelection")}
                      </h2>
                    </div>
                  )}
                  <Suspense
                    fallback={
                      <div className="flex justify-center items-center h-32">
                        <LoadingSpinner size={32} className="text-primary" />
                      </div>
                    }
                  >
                    {isLoadTopping ? (
                      <div className="flex justify-center items-center h-32">
                        <LoadingSpinner size={32} className="text-primary" />
                      </div>
                    ) : (
                      <div className="mx-6 space-y-4 mt-4 mb-4">
                        {baseToppingAmount > 1
                          ? baseSelection.map((baseSelection) => (
                              <label
                                key={baseSelection.ingredientCode}
                                className="flex items-center gap-3 w-full justify-between"
                              >
                                <div className="flex items-center gap-3">
                                  <input
                                    type="checkbox"
                                    checked={baseSelection.isSelected}
                                    onChange={(e) =>
                                      handleBaseSelection(
                                        baseSelection,
                                        e.target.checked,
                                      )
                                    }
                                    className={cn(
                                      "w-4 h-4 border-2 transition-colors",
                                      baseSelection.isSelected
                                        ? "border-quaternary-foreground bg-quaternary-foreground"
                                        : "border-gray-500 bg-white",
                                    )}
                                  />
                                  <span className="text-primary">
                                    {baseSelection.ingredientName}
                                  </span>
                                </div>
                              </label>
                            ))
                          : baseSelection.map((selection) => (
                              <div
                                key={selection.ingredientCode}
                                className="flex items-center gap-3 w-full justify-between"
                                onClick={() => handleBaseSelect(selection)}
                              >
                                <div className="flex items-center gap-3 m-1">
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
                                  <span className="text-primary">
                                    {selection.ingredientName}
                                  </span>
                                </div>
                              </div>
                            ))}
                      </div>
                    )}
                  </Suspense>
                </div>

                <div className="mx-6 mb-60">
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
              <footer className="fixed bottom-0 z-50 p-6 bg-tertiary flex items-center justify-between h-28 rounded-t-3xl w-full max-w-md shadow-[0_-2px_16px_0_rgba(0,0,0,0.2)]">
                <Button
                  variant={quantity === 0 ? "destructive" : "default"}
                  onClick={addToCart}
                  className={cn(
                    "border border-primary text-lg font-medium flex-grow ml-4 py-7 rounded-full",
                  )}
                >
                  {"Update"}
                </Button>
              </footer>
            </div>
          )}
        </SheetContent>
      </Sheet>
    </>
  );
}

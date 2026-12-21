import React, { useState } from "react";
import Image from "next/image";
import { PickupOrDelivery } from "./PickupOrDelivery";
import { useRouter } from "next/navigation";
import { useAppContext } from "../context/AppContext";
import MenuItemDetails from "../menudetail/MenuDetails";
import { type FoodItem } from "../menu/constants";
import { type APIResponseFlags } from "@/models/menuItemModel";
import { api } from "@/trpc/react";
import { set } from "date-fns";
import { SelectOutletSheet } from "../cart/SelectOutletSheet";
import { SelectAddressSheet } from "../cart/SelectAddressSheet";

type FoodCardProps = {
  image: string;
  name: string;
  price: number;
  category: string;
  product: FoodItem;
};

export const FoodCard: React.FC<FoodCardProps> = ({ image, name, product }) => {
  const router = useRouter();
  const {
    cart,
    orderType,
    storeId,
    selectedPickupOutlet,
    selectedDeliveryAddress,
  } = useAppContext();
  const utils = api.useUtils();
  const [showOutletSheet, setShowOutletSheet] = useState(false);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const [productNameParam, setProductNameParam] = useState<string>("");

  const currentItemInCart = cart.find(
    (cartItem) => cartItem.groupName === product.name,
  );
  const cartQuantity = React.useMemo(() => {
    return cart.reduce((total, cartItem) => {
      if (cartItem.type === "GROUP") {
        if (currentItemInCart?.groupName === cartItem.groupName) {
          return total + cartItem.quantity;
          // return total;
        }
        return total;
      }
      if (cartItem.id === product.id) {
        return total + cartItem.quantity;
      }
      return total;
    }, 0);
  }, [cart, product.id]);

  const enhanceProductWithFlags = () => {
    return {
      ...product,
      flags: (
        flagsData?.filter((flag) => flag.productCode === product.id) || []
      ).map((flag) => ({
        flagName: flag.flagName,
        flagProp: flag.flagProp,
        flagImage: flag.flagImage,
      })),
    };
  };

  const navigateToProductDetails = (
    orderTypeParam: string,
    productNameParam: string,
  ) => {
    const enhancedItem = enhanceProductWithFlags();
    setSelectedMenu(enhancedItem);
    router.push(`/menu/${orderTypeParam}?${productNameParam}`);
  };

  const handleClick = () => {
    const params = new URLSearchParams();
    params.append("productName", product.name);
    setProductNameParam(params.toString());
    if (orderType == null) {
      setIsSheetOpen(true);
    } else {
      if (orderType === "pickup") {
        if (selectedPickupOutlet == null) {
          setShowOutletSheet(true);
        } else {
          navigateToProductDetails("pickup", params.toString());
        }
      } else if (orderType === "delivery") {
        if (selectedDeliveryAddress == null) {
          setShowDeliverySheet(true);
        } else {
          navigateToProductDetails("delivery", params.toString());
        }
      }
    }
  };
  const [imageError, setImageError] = useState(false);
  const [isSheetOpen, setIsSheetOpen] = useState(false);
  const [selectedMenu, setSelectedMenu] = useState<FoodItem>();

  const prefetchToppings = () => {
    if (!storeId || !orderType) return;
    const toppingOrderType = orderType === "eat-in" ? "EATIN" : "PICKUP";
    const now = new Date();
    const toppingTime = `${now.getHours().toString().padStart(2, "0")}:${now.getMinutes().toString().padStart(2, "0")}`;
    utils.get.getProductTopping.prefetch({
      productID: product.id,
      storeID: storeId,
      orderType: toppingOrderType,
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      toppingDateTime: toppingTime,
    });
  };

  // Fetch flags data
  const { data: flagsData } = api.post.getFlags.useQuery({
    storeId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  }) as APIResponseFlags;

  return (
    <div className="flex flex-col w-full rounded-2xl" onMouseEnter={prefetchToppings}>
      <div className="relative w-full h-40 rounded-2xl">
        {cartQuantity > 0 && (
          <div className="absolute -top-1 -right-1 z-10">
            <div className="bg-secondary text-white rounded-full size-5 flex items-center justify-center text-sm">
              {cartQuantity}
            </div>
          </div>
        )}
        <Image
          src={!image || imageError ? "" : image}
          alt={name}
          layout="fill"
          objectFit="cover"
          className="rounded-2xl"
          onError={() => setImageError(true)}
          onClick={handleClick}
        />
      </div>
      {/* Delivery/Pickup Sheet */}
      <PickupOrDelivery
        isOpen={isSheetOpen}
        onClose={() => {
          setIsSheetOpen(false);
        }}
        param={productNameParam}
      />
      <SelectOutletSheet
        open={showOutletSheet}
        onClose={() => {
          setShowOutletSheet(false);
        }}
        param={productNameParam}
      />
      <SelectAddressSheet
        open={showDeliverySheet}
        onClose={() => {
          setShowDeliverySheet(false);
        }}
        param={productNameParam}
      />
    </div>
  );
};

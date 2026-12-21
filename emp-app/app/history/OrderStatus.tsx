import React, { useEffect, useState } from "react";
import {
  Sheet,
  SheetContent,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { useTheme } from "../context/ThemeContext";
import { useAppContext } from "../context/AppContext";
// import { type MenuItemProps } from "@/models/menuItemModel";
import OrderSummary from "@/app/cart/confirmation/[orderId]/OrderSummary";
import { ChevronLeft } from "lucide-react";
import { useTranslation } from "../context/LanguageContext/useTranslation";
// import { cn } from "@/lib/utils";

// Update OrderStatus.tsx interface to remove currentProgress from props
interface DeliveryStatusProps {
  sessionID: string;
  isOpen: boolean;
  onClose: () => void;
  orderDetails?: {
    // id: string;
    // date: string;
    // time: string;
    // restaurant: string;
    // type?: "delivery" | "pickup";
    // progress?: number; // Add progress field
    // items?: {
    //   id: string;
    //   image: string;
    //   name: string;
    //   productCode: string;
    //   rating: string;
    //   price: number;
    //   category: string;
    //   sizeID: string;
    //   sizeName: string;
    //   itemQty: number;
    //   value?: string; // Make 'value' optional
    //   description: string;
    // }[];
    // subtotal: string;
    // serviceTax: string;
    // voucherDiscount: string;
    // deliveryFee: string;
    // grandTotal: string;
    // pointsEarned: number;
  };
}

export function DeliveryStatus({
  isOpen,
  onClose,
  //orderDetails,
  sessionID,
}: DeliveryStatusProps) {
  const router = useRouter();
  const { translate } = useTranslation();
  const theme = useTheme();
  const { setCart, orderType } = useAppContext();
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);

  console.log("session id final", sessionID);

  useEffect(() => {
    if (!isOpen) return;

    const onPopState = () => {
      onClose?.(); // ✅ notify parent if needed
    };

    window.history.pushState({ sheet: true }, "");
    window.addEventListener("popstate", onPopState);

    return () => {
      window.removeEventListener("popstate", onPopState);
    };
  }, [isOpen, onClose]);

  const handleReorder = () => {
    // if (orderDetails?.items) {
    //   const reorderItems: MenuItemProps[] = orderDetails.items.map(
    //     (item, index) => ({
    //       key: index,
    //       id: item.id,
    //       image: item.image ?? "/default-image.png", // Add a default image if not provided
    //       name: item.name,
    //       productCode: item.productCode,
    //       rating: item.rating,
    //       price: item.price,
    //       category: item.category,
    //       sizeID: item.sizeID,
    //       sizeName: item.sizeName,
    //       quantity: parseInt(item.value ?? "1"), // Default to 1 if value is not provided
    //       description: item.description,
    //       type: "",
    //       tierNo: 0,
    //       groupName: "",
    //       desc: "",
    //     }),
    //   );
    //   setCart(reorderItems);
    //   if (!orderType) {
    //     setShowDeliverySheet(true);
    //   } else {
    //     // Navigate to the appropriate page based on saved preference
    //     const targetUrl =
    //       orderType === "pickup" ? "/menu/pickup" : "/menu/delivery";
    //     router.push(targetUrl);
    //   }
    // }
  };

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="right"
        className="w-full p-0 bg-white overflow-auto"
        style={{ scrollbarWidth: "none" }}
      >
        <SheetTitle className="hidden">{translate("Delivery")}</SheetTitle>
        <div
          className="sticky top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between"
          onClick={() => router.push("/history")}
        >
          <SheetTrigger asChild>
            <ChevronLeft className="w-7 h-7" />
          </SheetTrigger>
          <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
            {translate("OrderDetails")}
          </h1>
        </div>
        <OrderSummary sessionId={sessionID} />
      </SheetContent>
    </Sheet>
  );
}

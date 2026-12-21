import { useAppContext } from "@/app/context/AppContext";
import { PickupOrDelivery } from "@/app/home/PickupOrDelivery";
import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";
import React from "react";

interface MenuNavButtonProps {
  children: React.ReactNode;
  variant?:
    | "default"
    | "destructive"
    | "outline"
    | "secondary"
    | "ghost"
    | "link";
  className?: string;
}

const MenuNavButton = ({
  children,
  variant = "link",
  className = "",
}: MenuNavButtonProps) => {
  const router = useRouter();
  const [showDeliverySheet, setShowDeliverySheet] = React.useState(false);
  const { orderType } = useAppContext();

  const handleNavigation = () => {
    if (!orderType) {
      setShowDeliverySheet(true);
    } else {
      // Navigate to the appropriate page based on saved preference
      const targetUrl =
        orderType === "pickup" ? "/pickup" : "/menu/delivery"; // /menu/pickup
      router.push(targetUrl);
    }
  };

  return (
    <>
      <Button
        variant={variant}
        className={className}
        onClick={handleNavigation}
      >
        {children}
      </Button>
      <PickupOrDelivery
        isOpen={showDeliverySheet}
        onClose={() => setShowDeliverySheet(false)}
      />
    </>
  );
};

export default MenuNavButton;

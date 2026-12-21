"use client";

import { SelectAddressSheet } from "@/app/cart/SelectAddressSheet";
import { SelectOutletSheet } from "@/app/cart/SelectOutletSheet";
import { useAppContext } from "@/app/context/AppContext";
import { TranslationKey } from "@/app/context/LanguageContext/LanguageLabel";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { useRouter } from "next/navigation";
import { InactiveAccountDialog } from "@/components/ui/InactiveAccountDialog";
import React, { useEffect, useState } from "react";
import LoadingAnimation from "../loadingAnimation";

interface footerProp {
  activePage: string;
}

const Footer: React.FC<footerProp> = ({ activePage }) => {
  const imageURL = process.env.NEXT_PUBLIC_NAV_ICON_BUCKET;
  const theme = useTheme();
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();
  const router = useRouter();

  // State for inactive account dialog
  const [showInactiveDialog, setShowInactiveDialog] = useState(false);
  const [errorMessage, setErrorMessage] = useState("");
  const [loading, setLoading] = useState(false);

  const {
    data: accData,
    // error,
    refetch,
  } = api.loyalty.getLoyaltyAcc.useQuery(
    {
      accID: account ?? "",
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    },
    {
      enabled: !!account,
    },
  );

  const profile = accData?.account;

  useEffect(() => {
    if (profile?.accountStatus) {
      const isActive = profile.accountStatus.toLowerCase() === "active";
      if (!isActive) {
        console.log("Account is inactive:", profile.accountStatus);
        setShowInactiveDialog(true);
        setErrorMessage(`Account status: ${profile.accountStatus}`);
      }
    }
  }, [profile]);

  // useEffect(() => {
  //   if (error) {
  //     console.log("Account API error:", error);
  //     setShowInactiveDialog(true);
  //     setErrorMessage(error instanceof Error ? error.message : "Unknown error");
  //   }
  // }, [error]);

  const initialFooterItems = [
    {
      name: translate("Home"),
      icon: theme.data?.navActiveHomeIcon,
      icon_inactive: theme.data?.navInactiveHomeIcon,
      active: false,
      path: "/home",
    },
    {
      name: translate("Menu"),
      icon: theme.data?.navActiveMenuIcon,
      icon_inactive: theme.data?.navInactiveMenuIcon,
      active: false,
      path: "/pickup",
    },
    {
      name: translate("Rewards"),
      icon: theme.data?.navActiveRewardsIcon,
      icon_inactive: theme.data?.navInactiveRewardsIcon,
      active: false,
      path: "/rewards",
    },
    {
      name: translate("History"),
      icon: theme.data?.navActiveOrderIcon,
      icon_inactive: theme.data?.navInactiveOrderIcon,
      active: false,
      path: "/history",
    },
    {
      name: translate("Profile"),
      icon: theme.data?.navActiveProfileIcon,
      icon_inactive: theme.data?.navInactiveProfileIcon,
      active: false,
      path: "/profile",
    },
  ];

  const [footerItems, setFooterItems] = useState(initialFooterItems);

  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const [showAddressSheet, setShowAddressSheet] = useState(false);
  const [showOutletSheet, setShowOutletSheet] = useState(false);
  const {
    orderType,
    setOrderType,
    setReturnUrl,
    selectedPickupOutlet,
    selectedDeliveryAddress,
  } = useAppContext();

  useEffect(() => {
    setFooterItems((prevItems) =>
      prevItems.map((item) =>
        item.name === activePage
          ? { ...item, active: true }
          : { ...item, active: false },
      ),
    );
  }, [activePage]);

  const verifyAccountStatus = () => {
    if (!account) return true;

    if (profile?.accountStatus) {
      const isActive = profile.accountStatus.toLowerCase() === "active";
      if (!isActive) {
        setShowInactiveDialog(true);
        return false;
      }
    }
    // if (error) {
    //   setShowInactiveDialog(true);
    //   return false;
    // }

    return true;
  };

  const handleSubmit = async (name: string, url: string) => {
    // Run account check on EVERY click
    if (!verifyAccountStatus()) {
      return; // Stop if account is inactive
    }

    // if (name === translate("Menu"))
    if (name === translate("Pickup")) {
      // New temporary logic: Always use pickup flow
      if (selectedPickupOutlet != null) {
        setOrderType("pickup");
        // router.push("/menu/pickup")
        router.push("/pickup"); // temporary change to this route
      } else {
        setLoading(false);
        setShowOutletSheet(true);
      }
      // if (!orderType) {
      //   setShowPickupDeliverySheet(true);
      // } else {
      //   if (orderType === "pickup") {
      //     if (selectedPickupOutlet != null) {
      //       router.push("/menu/pickup");
      //     } else {
      //       setShowOutletSheet(true);
      //     }
      //   } else if (orderType === "delivery") {
      //     if (selectedDeliveryAddress != null) {
      //       router.push("/menu/delivery");
      //     } else {
      //       setShowDeliverySheet(true);
      //     }
      //   } else {
      //     setShowPickupDeliverySheet(true);
      //   }
      // }
    } else {
      // setFooterItems((prevItems) =>
      //   prevItems.map((item) =>
      //     item.name === name
      //       ? { ...item, active: true }
      //       : { ...item, active: false },
      //   ),
      // );
      router.push(url);
    }
  };

  return (
    <>
      {loading && <LoadingAnimation />}
      <footer className="flex flex-col justify-center items-center px-6 pt-3 pb-4 w-full text-xs text-center whitespace-nowrap bg-white rounded-[16px_16px_0px_0px] shadow-[0px_-2px_16px_rgba(0,0,0,0.2)] text-[#103A3A]/45">
        <nav className="flex gap-2 items-start justify-between w-full">
          {footerItems.map((item) => (
            <button
              key={item.name}
              className={`flex flex-col font-primary text-primary-foreground items-center w-[59px] h-[50px] ${
                item.active ? "text-secondary-foreground" : ""
              }`}
              onClick={() => {
                setLoading(true);
                handleSubmit(translate(item.name as TranslationKey), item.path);
                setReturnUrl(item.path);
              }}
            >
              <div className="relative w-[34px] h-[34px]">
                <img
                  loading="lazy"
                  src={item.active ? item.icon : item.icon_inactive}
                  alt={item.name}
                  className="object-contain aspect-square w-[34px] h-[34px]"
                />
                {/* Red Dot */}
                {item.name === "PROFILE" && profile?.isComplete === false && (
                  <span className="absolute top-0 right-0 w-2 h-2 bg-red-500 rounded-full" />
                )}
              </div>
              <span
                className={`mt-2 text-xs ${item.active ? "font-extrabold" : "font-semibold"}`}
              >
                {item.name}
              </span>
            </button>
          ))}
        </nav>
      </footer>
      {/* need to enable back when have delivery flow */}
      {/* <PickupOrDelivery
      isOpen={showPickupDeliverySheet}
      onClose={() => setShowPickupDeliverySheet(false)}
    /> */}

      {/* Reusable Inactive Account Dialog */}
      <InactiveAccountDialog
        isOpen={showInactiveDialog}
        onClose={() => setShowInactiveDialog(false)}
        errorMessage={errorMessage}
      />

      <SelectOutletSheet
        open={showOutletSheet}
        onClose={() => {
          setShowOutletSheet(false);
          // router.push("/menu/pickup");
        }}
      />

      <SelectAddressSheet
        open={showDeliverySheet}
        onClose={() => {
          setShowDeliverySheet(false);
          // router.push("/menu/delivery");
        }}
      />
    </>
  );
};

export { Footer };

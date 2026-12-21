"use client";

import Image from "next/image";
import { useRouter, usePathname } from "next/navigation";
import React, { useState } from "react";
import { EatInOrToGo } from "@/app/home/EatInOrToGo";
import SelectOutletSheet from "@/app/home/SelectOutletSheet";
import { useTheme } from "./context/ThemeContext";
import Cookies from "js-cookie";
import { useAppContext } from "./context/AppContext";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

interface SubNavBarProps {
  activePage?: string;
}

export default function SubNavBar({ activePage = "Home" }: SubNavBarProps) {
  const router = useRouter();
  const theme = useTheme();
  const pathname = usePathname();
  const { translate } = useTranslation();
  const [isEatInOrToGoOpen, setIsEatInOrToGoOpen] = useState(false);
  const [isSelectOutletOpen, setIsSelectOutletOpen] = useState(false);
  const [selectedOrderType, setSelectedOrderType] = useState<
    "eat-in" | "to-go"
  >("to-go");
  const authCookies = Cookies.get("accountId");
  const { orderType, selectedPickupOutlet } = useAppContext();

  const handleMenuClick = () => {
    if (!orderType) {
      setIsEatInOrToGoOpen(true);
    } else if (orderType && !selectedPickupOutlet) {
      setIsSelectOutletOpen(true);
    } else {
      router.push(`/menu/${orderType}`);
    }
  };

  const handleEatInOrToGoClose = () => {
    setIsEatInOrToGoOpen(false);
  };

  const handleEatInOrToGoSelect = (orderType: "eat-in" | "to-go") => {
    setSelectedOrderType(orderType);
    setIsEatInOrToGoOpen(false);
    setTimeout(() => {
      setIsSelectOutletOpen(true);
    }, 300);
  };

  const handleSelectOutletClose = () => {
    setIsSelectOutletOpen(false);
  };

  const handleOutletSelected = () => {
    setIsSelectOutletOpen(false);
    setTimeout(() => {
      router.push(`/menu/${selectedOrderType}`);
    }, 300);
  };

  const navItems = [
    {
      label: translate("Home"),
      ActiveIcon: theme?.data?.navActiveHomeIcon ?? "/navIcons/homeActive.svg",
      InactiveIcon:
        theme?.data?.navInactiveHomeIcon ?? "/navIcons/homeInactive.svg",
      path: "/home",
      key: "Home",
    },
    {
      label: translate("Menu"),
      ActiveIcon: theme?.data?.navActiveMenuIcon ?? "/navIcons/menuActive.svg",
      InactiveIcon:
        theme?.data?.navInactiveMenuIcon ?? "/navIcons/menuInactive.svg",
      path: "/menu",
      key: "Menu",
    },
    {
      label: translate("REWARDS"),
      ActiveIcon:
        theme?.data?.navActiveRewardsIcon ?? "/navIcons/rewardsAcive.svg",
      InactiveIcon:
        theme?.data?.navInactiveRewardsIcon ?? "/navIcons/rewardsInactive.svg",
      path: authCookies ? "/rewards" : "/signup",
      key: "Rewards",
    },
    {
      label: translate("ORDERS"),
      ActiveIcon:
        theme?.data?.navActiveOrderIcon ?? "/navIcons/orderInactive.svg",
      InactiveIcon:
        theme?.data?.navInactiveOrderIcon ?? "/navIcons/orderInactive.svg",
      path: authCookies ? "/orders" : "/signup",
      key: "Order",
    },
    {
      label: translate("PROFILE"),
      ActiveIcon: theme?.data?.navActiveProfileIcon ?? "/navIcons/profile1.svg",
      InactiveIcon:
        theme?.data?.navInactiveProfileIcon ?? "/navIcons/profile1.svg",
      path: authCookies ? "/profile" : "/signup",
      key: "Profile",
    },
  ];

  return (
    <>
      <footer
        className="fixed left-0 right-0 bottom-0 max-w-md mx-auto bg-primary shadow-[0_-4px_10px_rgba(0,0,0,0.1)] z-50 select-none"
        style={{
          paddingBottom: "env(safe-area-inset-bottom)",
        }}
      >
        <nav className="flex items-center justify-around py-2">
          {navItems.map((item) => {
            const isActive = activePage === item.key;

            return (
              <button
                key={item.key}
                onClick={() => {
                  if (item.key === "Menu") {
                    handleMenuClick();
                  } else {
                    router.push(item.path);
                  }
                }}
                className="flex flex-col items-center py-1 px-3 transition-all active:scale-95"
              >
                <div className="w-7 h-7 mb-1">
                  <Image
                    src={isActive ? item.ActiveIcon : item.InactiveIcon}
                    alt={item.label}
                    width={28}
                    height={28}
                    className="object-contain"
                  />
                </div>
                <span
                  className={`text-[10px] font-semibold tracking-wider ${
                    isActive ? "text-tertiary" : "text-gray-500"
                  }`}
                >
                  {item.label}
                </span>
              </button>
            );
          })}
        </nav>
      </footer>

      <div
        className="h-16"
        style={{
          height: "calc(4rem + env(safe-area-inset-bottom))",
        }}
      />

      {isEatInOrToGoOpen && (
        <EatInOrToGo
          isOpen={isEatInOrToGoOpen}
          onClose={handleEatInOrToGoClose}
          onSelect={handleEatInOrToGoSelect}
        />
      )}

      {isSelectOutletOpen && (
        <SelectOutletSheet
          isOpen={isSelectOutletOpen}
          onClose={handleSelectOutletClose}
          onSelectOutlet={handleOutletSelected}
          propOrderType={selectedOrderType}
        />
      )}
    </>
  );
}

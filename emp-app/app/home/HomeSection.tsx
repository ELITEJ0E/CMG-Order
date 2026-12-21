"use client";

import { Fragment, useContext, useState, type ReactNode } from "react";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { ThemeContext } from "@/app/context/ThemeContext";
import { useAppContext } from "../context/AppContext";
import SelectOutletSheet from "./SelectOutletSheet";
import PromoBanners from "./PromoBanner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { trackEvent } from "@/lib/analytics-init";
import Cookies from "js-cookie";
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogTitle,
  // DialogTitle,
} from "@/components/ui/dialog";
import FeaturedBanner from "./FeaturedBanner";

type HomeSectionOption =
  | "Promotions"
  | "HeroBanner"
  | "OrderTypeBtns"
  | "MakeFirstOrder"
  | "RecommendedDeal";

interface SubwayHomeSectionsProps {
  sections?: HomeSectionOption[];
}

const trackOrderTypeSelect = (orderType: string, hasExistingOrder: boolean) => {
  trackEvent("home_order_type_select", {
    order_type: orderType,
    has_existing_order: hasExistingOrder,
    outlet_selected: false,
  });
};

const trackPromoBannerClick = (bannerIndex?: number, bannerTitle?: string) => {
  trackEvent("home_promo_banner_click", {
    banner_index: bannerIndex,
    banner_title: bannerTitle ?? "unknown",
  });
};

const trackOrderTypeChange = (
  from: string,
  to: string,
  cartCleared: boolean,
) => {
  trackEvent("home_order_type_change", {
    from_type: from,
    to_type: to,
    cart_cleared: cartCleared,
  });
};

const PromoBannerSkeleton = () => (
  <div className="relative">
    <div className="overflow-hidden rounded-3xl shadow-xl">
      <div className="flex -ml-3">
        <div className="relative flex-[0_0_100%] min-w-0 pl-3">
          <div className="relative w-full aspect-square rounded-3xl overflow-hidden bg-gray-200 animate-pulse">
            <div className="absolute inset-0 bg-gradient-to-r from-transparent via-white/20 to-transparent animate-shimmer" />
          </div>
        </div>
      </div>
    </div>
    <div className="absolute bottom-4 left-0 right-0">
      <div className="flex justify-center gap-2">
        {[0, 1, 2].map((i) => (
          <div
            key={i}
            className="w-2.5 h-2.5 rounded-full bg-gray-300 animate-pulse"
            style={{ animationDelay: `${i * 150}ms` }}
          />
        ))}
      </div>
    </div>
  </div>
);

const FeaturedBannerSkeleton = () => (
  <div className="relative w-full rounded-3xl overflow-hidden aspect-[16/9] bg-gray-200 animate-pulse">
    <div className="absolute inset-0 bg-gradient-to-r from-transparent via-white/20 to-transparent animate-shimmer" />
  </div>
);

export function SubwayHomeSections({
  sections = [
    "Promotions",
    "HeroBanner",
    "OrderTypeBtns",
    "MakeFirstOrder",
    "RecommendedDeal",
  ],
}: SubwayHomeSectionsProps) {
  const router = useRouter();
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const {
    orderType,
    setOrderType,
    setOrderTypeMenuPricing,
    orderTypeMenuPricing,
    selectedPickupOutlet,
    cart,
    setCart,
    setSelectedPickupOutlet,
    setSelectedVouchers,
  } = useAppContext();
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const [tempOrderType, setTempOrderType] = useState("");
  const [orderTypess, setOrderTypess] = useState("");
  const [isChangeOrderTypeDialogOpen, setIsChangeOrderTypeDialogOpen] =
    useState(false);

  const handleOutletSelect = () => {
    const selectedOrderType = orderTypeMenuPricing ?? orderType;

    if (!selectedOrderType) return;

    setOrderType(selectedOrderType);
    setOrderTypeMenuPricing(selectedOrderType);

    trackEvent("home_navigate_to_menu", {
      order_type: selectedOrderType,
      outlet_name: selectedPickupOutlet?.name ?? "unknown",
    });

    setIsOutletSheetOpen(false);
    setTimeout(() => {
      router.push(`/menu/${selectedOrderType}`);
    }, 300);
  };

  const handleOrderTypeSelect = (orderTypes: "eat-in" | "to-go") => {
    trackOrderTypeSelect(orderTypes, !!orderType);

    if (orderTypes === orderType && selectedPickupOutlet) {
      setOrderType(orderTypes);
      setOrderTypeMenuPricing(orderTypes);
      router.push(`/menu/${orderTypes}`);
    } else if (orderTypes !== orderType && orderType) {
      setTempOrderType(orderTypes === "eat-in" ? "EAT-IN" : "TO-GO");
      setOrderTypess(orderTypes);
      setIsChangeOrderTypeDialogOpen(true);
    } else {
      setOrderTypeMenuPricing(orderTypes);
      setOrderType(orderTypes);
      setIsOutletSheetOpen(true);
    }
  };

  const handleOrderTypeChange = () => {
    trackOrderTypeChange(orderType ?? "", orderTypess, cart.length > 0);

    setOrderType(orderTypess);
    setOrderTypeMenuPricing(orderTypess);
    setIsChangeOrderTypeDialogOpen(false);
    router.push(`/menu/${orderTypess}`);
  };

  const sectionItems: ReactNode[] = [];

  for (const section of sections) {
    switch (section) {
      case "Promotions":
        sectionItems.push(
          <section key="promotions">
            <div
              onClick={(e) => {
                const bannerElement = (e.target as HTMLElement).closest(
                  "[data-banner-index]",
                );
                if (bannerElement) {
                  const indexAttr =
                    bannerElement.getAttribute("data-banner-index");
                  if (indexAttr !== null) {
                    const index = parseInt(indexAttr, 10);
                    if (!isNaN(index)) {
                      trackPromoBannerClick(index);
                    }
                  }
                }
              }}
            >
              <PromoBanners banners={[]} fallback={<PromoBannerSkeleton />} />
            </div>
          </section>,
        );
        break;

      case "HeroBanner":
        sectionItems.push(
          <section key="hero" className="-mt-2 relative z-10">
            <div className="bg-gradient-to-br from-red-600 via-red-500 to-orange-500 rounded-3xl overflow-hidden shadow-xl">
              <div className="relative w-full aspect-square">
                <Image
                  src="https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/subway_home_banner.png"
                  alt="Golden Assam Fish"
                  fill
                  className="object-cover"
                  priority
                  sizes="(max-width: 768px) 100vw, 345px"
                />
              </div>
            </div>
          </section>,
        );
        break;

      case "OrderTypeBtns":
        sectionItems.push(
          <section key="ordertype" className="py-4">
            <div className="grid grid-cols-2 gap-2 sm:gap-2 w-full">
              <Button
                variant="quaternary"
                onClick={() => handleOrderTypeSelect("eat-in")}
                className="w-auto h-[100px] font-bold rounded-3xl flex flex-col items-center justify-center gap-2 border-transparent hover:border-tertiary border-2 transition-all"
              >
                <img
                  src={theme?.data?.deliveryIcon}
                  alt={translate("EatIn")}
                  className="w-10 h-10"
                />
                <span className="font-bold text-base">
                  {translate("EatIn")}
                </span>
              </Button>

              <Button
                variant="default"
                onClick={() => handleOrderTypeSelect("to-go")}
                className="w-auto h-[100px] font-bold rounded-3xl flex flex-col items-center justify-center gap-2 border-transparent hover:border-tertiary border-2 transition-all"
              >
                <img
                  src={theme?.data?.pickUpIcon}
                  alt={translate("ToGo")}
                  className="w-10 h-10"
                />
                <span className="font-bold text-base">{translate("ToGo")}</span>
              </Button>
            </div>
          </section>,
        );
        break;

      case "RecommendedDeal":
        sectionItems.push(
          <section key="recommended" className="py-6">
            <div className="flex items-center justify-between mb-4">
              <h2 className="text-lg sm:text-xl font-bold text-primary-foreground">
                {translate("RecommendedForYou")} 💚
              </h2>
            </div>

            <FeaturedBanner fallback={<FeaturedBannerSkeleton />} />
          </section>,
        );
        break;

      default:
        break;
    }
  }

  return (
    <>
      <div className="flex flex-col px-6">
        {sectionItems.map((item, idx) => (
          <Fragment key={`subway-section-${idx}`}>{item}</Fragment>
        ))}
      </div>
      <SelectOutletSheet
        isOpen={isOutletSheetOpen}
        onClose={() => setIsOutletSheetOpen(false)}
        onSelectOutlet={handleOutletSelect}
        propOrderType={orderTypeMenuPricing ?? undefined}
      />

      <Dialog
        open={isChangeOrderTypeDialogOpen}
        onOpenChange={setIsChangeOrderTypeDialogOpen}
      >
        <DialogContent className="max-w-xs bg-white rounded-[32px]">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/YellowExclamationMark.svg"
                className="w-auto h-auto mx-auto"
                alt="YellowExclamationMark"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary-foreground mx-auto text-center font-bold text-xl">
            {tempOrderType?.toLowerCase() === "eat-in"
              ? "Would you like to change your order to Eat In?"
              : "Would you like to change your order to To Go?"}
          </div>
          <div className="flex flex-row gap-3 mt-4">
            <Button
              className="flex-1 h-12 rounded-full bg-primary text-base text-primary-foreground border border-secondary font-bold transition-colors"
              onClick={() => {
                trackEvent("home_order_type_change_cancelled");
                setIsChangeOrderTypeDialogOpen(false);
              }}
            >
              {orderType === "eat-in" ? "Keep Eat In" : "Keep To Go"}
            </Button>
            <Button
              className="flex-1 h-12 rounded-full bg-tertiary-foreground text-base text-primary-foreground hover:bg-tertiary-foreground/90 transition-colors"
              onClick={() => handleOrderTypeChange()}
            >
              {tempOrderType?.toLowerCase() === "eat-in"
                ? "Change to Eat In"
                : "Change to To Go"}
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

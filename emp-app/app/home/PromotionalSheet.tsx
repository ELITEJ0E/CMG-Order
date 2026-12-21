"use client";
import React, { useState, useEffect, useCallback, useRef } from "react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { ChevronLeft } from "lucide-react";
import { EatInOrToGo } from "@/app/home/EatInOrToGo";
import SelectOutletSheet from "./SelectOutletSheet";
import { useRouter } from "next/navigation";
import { useAppContext } from "@/app/context/AppContext";
import type { Banner, PromoProducts } from "@/server/api/routers/promotion";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import {
  getOrderNowLabel,
  navigateToUrl,
  resolveCallToModule,
} from "./promoNavigation";

type PromoItem = {
  List?: {
    productName?: string;
  }[];
};

type PromotionalSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  bannerData: {
    banner: Banner;
    promo: PromoProducts;
  };
};

export const PromotionalSheet: React.FC<PromotionalSheetProps> = ({
  isOpen,
  onClose,
  bannerData,
}) => {
  const router = useRouter();
  const { translate } = useTranslation();
  const {
    orderType,
    selectedPickupOutlet,
    setOrderType,
    setOrderTypeMenuPricing,
  } = useAppContext();

  const [showEatInOrToGo, setShowEatInOrToGo] = useState(false);
  const [showSelectOutlet, setShowSelectOutlet] = useState(false);
  const [selectedOrderType, setSelectedOrderType] = useState<
    "eat-in" | "to-go"
  >("to-go");

  const [internalOpen, setInternalOpen] = useState(isOpen);

  const pushedRef = useRef(false);
  const showEatInOrToGoRef = useRef(false);
  const showSelectOutletRef = useRef(false);
  const isClosingChildRef = useRef(false);

  const { banner, promo } = bannerData;
  const promoDetails = promo?.promotionDetails as any;

  const closeWithAnimation = useCallback(() => {
    setInternalOpen(false);
    setTimeout(() => {
      onClose();
      pushedRef.current = false;
    }, 300);
  }, [onClose]);

  useEffect(() => {
    showEatInOrToGoRef.current = showEatInOrToGo;
  }, [showEatInOrToGo]);

  useEffect(() => {
    showSelectOutletRef.current = showSelectOutlet;
  }, [showSelectOutlet]);

  useEffect(() => {
    if (!internalOpen) return;
    if (!pushedRef.current) {
      window.history.pushState({ sheet: "promotional" }, "");
      pushedRef.current = true;
    }

    const onPopState = () => {
      if (isClosingChildRef.current) {
        isClosingChildRef.current = false;
        return;
      }

      if (showEatInOrToGoRef.current) {
        setShowEatInOrToGo(false);
        return;
      }
      if (showSelectOutletRef.current) {
        setShowSelectOutlet(false);
        return;
      }
      closeWithAnimation();
    };

    window.addEventListener("popstate", onPopState);
    return () => window.removeEventListener("popstate", onPopState);
  }, [internalOpen, closeWithAnimation]);

  const handleOpenChange = (open: boolean) => {
    if (isClosingChildRef.current) {
      isClosingChildRef.current = false;
      return;
    }
    if (!open && (showEatInOrToGoRef.current || showSelectOutletRef.current)) {
      return;
    }
    if (!open) {
      closeWithAnimation();
    } else {
      setInternalOpen(true);
      pushedRef.current = false;
    }
  };

  const clearMenuNavigationState = () => {
    sessionStorage.removeItem("promoItemId");
    sessionStorage.removeItem("promoCategoryId");
    sessionStorage.removeItem("promoMenuLinkId");
    sessionStorage.removeItem("menuScrollPosition");
    sessionStorage.removeItem("menuActiveCategory");
    sessionStorage.removeItem("menuSidebarScrollPosition");
  };

  const navigateToMenu = () => {
    if (orderType) {
      if (!selectedPickupOutlet) {
        setShowSelectOutlet(true);
        return;
      }
      closeWithAnimation();
      setTimeout(() => {
        router.push(`/menu/${orderType}`);
      }, 300);
    } else {
      setShowEatInOrToGo(true);
    }
  };

  const navigateToMenuCategory = (categoryId: string) => {
    clearMenuNavigationState();
    sessionStorage.setItem("promoCategoryId", categoryId);
    navigateToMenu();
  };

  const navigateToMenuLink = (linkId: string) => {
    clearMenuNavigationState();
    sessionStorage.setItem("promoMenuLinkId", linkId);
    navigateToMenu();
  };

  const navigateToMenuItem = (callToId: string) => {
    clearMenuNavigationState();
    sessionStorage.setItem("promoItemId", callToId);
    navigateToMenu();
  };

  const handleOrderNow = () => {
    const linkDestination = banner.linkDestination?.trim().toLowerCase();
    if (linkDestination === "menu" && banner.linkId) {
      navigateToMenuLink(banner.linkId);
      return;
    }

    if (linkDestination === "menu_category" && banner.linkId) {
      navigateToMenuCategory(banner.linkId);
      return;
    }

    const callToModule = banner.callToModule;
    const callToId = banner.callToId;

    const target = resolveCallToModule(callToModule, callToId);

    switch (target.type) {
      case "menu-item": {
        navigateToMenuItem(target.callToId);
        break;
      }
      case "custom-page": {
        closeWithAnimation();
        setTimeout(() => {
          navigateToUrl(router, target.url);
        }, 300);
        break;
      }
      case "rewards": {
        closeWithAnimation();
        setTimeout(() => {
          if (target.url) navigateToUrl(router, target.url);
          else router.push("/rewards");
        }, 300);
        break;
      }
      case "referral": {
        closeWithAnimation();
        setTimeout(() => {
          if (target.url) navigateToUrl(router, target.url);
          else router.push("/profile/invite_friends");
        }, 300);
        break;
      }
      case "unknown": {
        closeWithAnimation();
        setTimeout(() => {
          navigateToUrl(router, target.callToId);
        }, 300);
        break;
      }
      default: {
        if (orderType && !selectedPickupOutlet) {
          setShowSelectOutlet(true);
          return;
        }
        if (orderType && selectedPickupOutlet) {
          closeWithAnimation();
          setTimeout(() => {
            router.push(`/menu/${orderType}`);
          }, 300);
          return;
        }
        setShowEatInOrToGo(true);
        break;
      }
    }
  };

  const handleEatInOrToGoSelect = (orderType: "eat-in" | "to-go") => {
    setSelectedOrderType(orderType);
    setOrderType(orderType);
    setOrderTypeMenuPricing(orderType);
    isClosingChildRef.current = true;
    setShowEatInOrToGo(false);

    if (!selectedPickupOutlet) {
      setTimeout(() => {
        isClosingChildRef.current = false;
        setShowSelectOutlet(true);
      }, 400);
    } else {
      closeWithAnimation();
      setTimeout(() => {
        isClosingChildRef.current = false;
        router.push(`/menu/${orderType}`);
      }, 300);
    }
  };

  const handleEatInOrToGoClose = () => {
    isClosingChildRef.current = true;
    setShowEatInOrToGo(false);
    setTimeout(() => {
      isClosingChildRef.current = false;
    }, 300);
  };

  const handleSelectOutletClose = () => {
    isClosingChildRef.current = true;
    setShowSelectOutlet(false);
    setTimeout(() => {
      isClosingChildRef.current = false;
    }, 300);
  };

  const handleOutletSelected = () => {
    isClosingChildRef.current = true;
    setShowSelectOutlet(false);
    closeWithAnimation();
    setTimeout(() => {
      isClosingChildRef.current = false;
      const method = selectedOrderType || orderType || "to-go";
      router.push(`/menu/${method}`);
    }, 300);
  };

  const itemList: PromoItem[] = promoDetails?.ItemList || [];
  const productNames: string[] = Array.from(
    new Set(
      itemList.flatMap(
        (item) =>
          item.List?.map((listItem) => listItem.productName ?? "").filter(
            Boolean,
          ) || [],
      ) as string[],
    ),
  );

  const displayTitle =
    banner.title ||
    promoDetails?.PromoName ||
    promoDetails?.PromoName2 ||
    "Special Offer";

  const orderNowLabel =
    banner.callToButtonName?.trim() ||
    getOrderNowLabel(banner.callToModule) ||
    translate("OrderNow");

  return (
    <>
      <Sheet open={internalOpen} onOpenChange={handleOpenChange}>
        <SheetContent
          side="right"
          className="h-full p-0 bg-primary mx-auto w-full max-w-md overflow-hidden"
        >
          <div
            className="h-full overflow-y-auto"
            style={{ scrollbarWidth: "none" }}
          >
            <div className="w-full relative">
              <Button
                variant="ghost"
                size="icon"
                className="absolute rounded-full bg-primary/80 shadow-sm w-8 h-8 ml-4 mt-4 z-10 hover:bg-primary/60"
                onClick={() => handleOpenChange(false)}
              >
                <ChevronLeft className="w-5 h-5 text-primary-foreground" />
              </Button>
              <img
                src={banner.image}
                alt={displayTitle}
                className="w-full h-auto object-cover"
              />
            </div>

            <div className="bg-primary p-6 flex flex-col">
              <div
                className="font-bold text-primary-foreground text-xl"
                dangerouslySetInnerHTML={{ __html: displayTitle }}
              />

              {banner.description && (
                <div
                  className="mt-4 text-primary-foreground/80"
                  dangerouslySetInnerHTML={{ __html: banner.description }}
                />
              )}

              {productNames.length > 0 && (
                <div className="mt-6 space-y-3">
                  <h4 className="font-bold text-primary-foreground text-lg">
                    Included Items
                  </h4>
                  <div className="space-y-1">
                    {productNames.map((name, idx) => (
                      <p
                        key={idx}
                        className="text-primary-foreground/80 text-sm flex items-start gap-2"
                      >
                        <span>•</span>
                        <span>{name}</span>
                      </p>
                    ))}
                  </div>
                </div>
              )}

              {banner.termCondition && (
                <div className="mt-6 space-y-2 border-t pt-4 border-primary-foreground/10">
                  <h4 className="font-bold text-primary-foreground text-lg mb-4">
                    Terms and Conditions
                  </h4>
                  <div
                    className="text-primary-foreground/80"
                    dangerouslySetInnerHTML={{ __html: banner.termCondition }}
                  />
                </div>
              )}

              {banner.showPromoPeriod &&
                (promoDetails?.PromoStartDate || promoDetails?.PromoEndDate) && (
                <div className="mt-6 space-y-2 border-t pt-4 border-primary-foreground/10">
                  <h4 className="font-bold text-primary-foreground text-lg mb-2">
                    Promotion Period
                  </h4>
                  <p className="text-primary-foreground/80 text-sm">
                    {promoDetails.PromoStartDate &&
                      `From: ${new Date(promoDetails.PromoStartDate).toLocaleDateString()}`}
                    {promoDetails.PromoStartDate && promoDetails.PromoEndDate && " - "}
                    {promoDetails.PromoEndDate &&
                      `Until: ${new Date(promoDetails.PromoEndDate).toLocaleDateString()}`}
                  </p>
                </div>
              )}

              <div className="mt-8 pt-6 border-t border-primary-foreground/10">
                <Button
                  variant="default"
                  className="w-full rounded-full font-bold text-base py-6"
                  onClick={handleOrderNow}
                >
                  {orderNowLabel}
                </Button>
              </div>
            </div>
          </div>
        </SheetContent>
      </Sheet>

      <EatInOrToGo
        isOpen={showEatInOrToGo}
        onClose={handleEatInOrToGoClose}
        onSelect={handleEatInOrToGoSelect}
        manageHistory={false}
      />

      <SelectOutletSheet
        isOpen={showSelectOutlet}
        onClose={handleSelectOutletClose}
        onSelectOutlet={handleOutletSelected}
        propOrderType={selectedOrderType || orderType || ""}
        manageHistory={false}
      />
    </>
  );
};

export default PromotionalSheet;

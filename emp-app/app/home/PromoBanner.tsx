"use client";

import { useState } from "react";
import { PromotionalSheet } from "./PromotionalSheet";
import { api } from "@/trpc/react";
import type { Banner, PromoProducts } from "@/server/api/routers/promotion";
import { EmblaCarousel } from "./EmblaCarousel";
import { type EmblaOptionsType } from "embla-carousel";
import { useRouter } from "next/navigation";
import { useAppContext } from "../context/AppContext";
import { navigateToUrl } from "./promoNavigation";
import SelectOutletSheet from "./SelectOutletSheet";
import { EatInOrToGo } from "./EatInOrToGo";

interface PromoBanner {
  id: string;
  image: string;
  alt: string;
  link: string;
  title: string;
}

interface PromoBannersProps {
  banners?: PromoBanner[];
  fallback?: React.ReactNode;
}

type SlideType = {
  src: string;
  alt: string;
  title: string;
};

const OPTIONS: EmblaOptionsType = {
  loop: true,
  align: "start",
  slidesToScroll: 1,
};

export default function PromoBanners({
  banners = [],
  fallback,
}: PromoBannersProps) {
  const [isSheetOpen, setIsSheetOpen] = useState(false);
  const [selectedBannerData, setSelectedBannerData] = useState<{
    banner: Banner;
    promo: PromoProducts;
  } | null>(null);
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const [isEatInOrToGoOpen, setIsEatInOrToGoOpen] = useState(false);
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

  const router = useRouter();
  const {
    orderType,
    selectedPickupOutlet,
    setOrderType,
    setOrderTypeMenuPricing,
  } = useAppContext();

  const { data: carousels, isLoading } = api.promotion.getAllBanner.useQuery(
    {
      category: "carousel",
      storeBrand: storeBrand,
    },
    {
      enabled: !!storeBrand,
    },
  );

  if (isLoading && fallback) {
    return <>{fallback}</>;
  }

  const fetchedSlides: SlideType[] =
    carousels?.banners?.map(
      (item: { banner: Banner; promo: PromoProducts }) => ({
        src: item.banner.image,
        alt: item.promo?.promotionDetails?.PromoName || item.banner.title || "",
        title: item.banner.title || "",
      }),
    ) ?? [];

  const passedSlides: SlideType[] = banners.map((banner) => ({
    src: banner.image,
    alt: banner.alt,
    title: banner.title,
  }));

  const displaySlides = fetchedSlides.length > 0 ? fetchedSlides : passedSlides;

  const openPromoSheet = (matchedBanner: {
    banner: Banner;
    promo: PromoProducts;
  }) => {
    setSelectedBannerData(matchedBanner);
    setIsSheetOpen(true);
  };

  const navigateToMenu = () => {
    const method = orderType === "eat-in" ? "eat-in" : "to-go";

    if (orderType) {
      if (!selectedPickupOutlet) {
        setIsOutletSheetOpen(true);
        return;
      }
      router.push(`/menu/${method}`);
    } else {
      setIsEatInOrToGoOpen(true);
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

  const setMenuNavigationTarget = (
    key: "promoItemId" | "promoCategoryId" | "promoMenuLinkId",
    id: string,
  ) => {
    clearMenuNavigationState();
    sessionStorage.setItem(key, id);
    navigateToMenu();
  };

  const navigateToMenuItem = (callToId: string) => {
    setMenuNavigationTarget("promoItemId", callToId);
  };

  const navigateToMenuCategory = (categoryId: string) => {
    setMenuNavigationTarget("promoCategoryId", categoryId);
  };

  const navigateToMenuLink = (linkId: string) => {
    setMenuNavigationTarget("promoMenuLinkId", linkId);
  };

  const handleSlideClick = (slide: SlideType) => {
    const matchedBanner = carousels?.banners?.find(
      (item: { banner: Banner; promo: PromoProducts }) =>
        item.banner.image === slide.src,
    );

    if (!matchedBanner) return;

    const { banner } = matchedBanner;
    const { linkDestination, linkId } = banner;

    // Banner click by linkDestination; callToModule for Order Now button.
    switch (linkDestination) {
      case "custom_page":
        openPromoSheet(matchedBanner);
        break;
      case "menu":
        if (linkId) {
          navigateToMenuLink(linkId);
        } else {
          openPromoSheet(matchedBanner);
        }
        break;
      case "menu_category":
        if (linkId) {
          navigateToMenuCategory(linkId);
        } else {
          openPromoSheet(matchedBanner);
        }
        break;
      case "rewards":
        if (linkId) navigateToUrl(router, linkId);
        else router.push("/rewards");
        break;
      case "referral":
        if (linkId) navigateToUrl(router, linkId);
        else router.push("/profile/invite_friends");
        break;
      case "external_link":
        if (linkId) navigateToUrl(router, linkId);
        else openPromoSheet(matchedBanner);
        break;
      case "app_feature":
        if (linkId) navigateToUrl(router, linkId);
        else openPromoSheet(matchedBanner);
        break;
      default:
        openPromoSheet(matchedBanner);
        break;
    }
  };

  const handleOutletSelect = () => {
    setIsOutletSheetOpen(false);
    // After selecting outlet, navigate to the menu with the stored promoItemId
    const method = orderType === "eat-in" ? "eat-in" : "to-go";
    router.push(`/menu/${method}`);
  };

  const handleEatInOrToGoSelect = (selectedOrderType: "eat-in" | "to-go") => {
    setOrderType(selectedOrderType);
    setOrderTypeMenuPricing(selectedOrderType);
    setIsEatInOrToGoOpen(false);
    // After selecting order type, show outlet selection
    setIsOutletSheetOpen(true);
  };

  if (displaySlides.length === 0) return null;

  return (
    <>
      <EmblaCarousel
        slides={displaySlides}
        options={OPTIONS}
        onSlideClick={handleSlideClick}
      />

      {selectedBannerData && (
        <PromotionalSheet
          isOpen={isSheetOpen}
          onClose={() => {
            setIsSheetOpen(false);
            setSelectedBannerData(null);
          }}
          bannerData={selectedBannerData}
        />
      )}

      <SelectOutletSheet
        isOpen={isOutletSheetOpen}
        onClose={() => setIsOutletSheetOpen(false)}
        onSelectOutlet={handleOutletSelect}
        propOrderType={orderType ?? ""}
      />

      <EatInOrToGo
        isOpen={isEatInOrToGoOpen}
        onClose={() => setIsEatInOrToGoOpen(false)}
        onSelect={handleEatInOrToGoSelect}
      />
    </>
  );
}

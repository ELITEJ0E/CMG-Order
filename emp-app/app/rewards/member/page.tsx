"use client";

import React, { useState, useRef, useEffect } from "react";
import { useRouter } from "next/navigation";
import { type MembershipTier, PrivilegeCard } from "../member/PrivillageCard";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
// import { useTheme } from "@/app/context/ThemeContext";
import { ChevronLeft } from "lucide-react";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

const getGCPImageUrl = (imageName: string): string => {
  const bucket = process.env.NEXT_PUBLIC_LOYALTY_TIER_BUCKET;
  
  if (!bucket) {
    console.error("NEXT_PUBLIC_LOYALTY_TIER_BUCKET is not configured");
    return "";
  }
  
  const cleanBucket = bucket.replace(/\/+$/, "");
  const cleanImageName = imageName.replace(/^\/+/, "");
  
  return `${cleanBucket}/${cleanImageName}`;
};

const DEFAULT_IMAGES = {
  vipIcon: "vipIcon.svg",
  birthdayTreatIcon: "birthdayTreatIcon.svg", 
  tierPointsIcon: "tierPointsIcon.svg",
  defaultIcon: "goldTierIcon.svg",
} as const;

const getPrivilegeIconUrl = (
  imageUrl: string | null | undefined,
  title: string,
): string => {
  if (!imageUrl || imageUrl.trim() === "") {
    return getGCPImageUrl(DEFAULT_IMAGES.defaultIcon);
  }

  if (imageUrl.includes("storage.googleapis.com") || imageUrl.startsWith("https://")) {
    return imageUrl;
  }

  if (imageUrl.startsWith("/")) {
    const fileName = imageUrl.split("/").pop() ?? DEFAULT_IMAGES.defaultIcon;
    return getGCPImageUrl(fileName);
  }

  return getGCPImageUrl(imageUrl);
};

export default function Member() {
  const [activeTier, setActiveTier] = useState(0);
  const scrollRef = useRef<HTMLDivElement>(null);
  const router = useRouter();
  const { translate } = useTranslation();

  const getBgColor = (tierName: string) => {
    switch (tierName.toUpperCase()) {
      case "BRONZE TIER":
        return "bg-[#F5ECDF]";
      case "SILVER TIER":
        return "bg-[#EDEDED]";
      case "GOLD TIER":
        return "bg-[#F2E8D0]";
      default:
        return "bg-secondary";
    }
  };

  const handleScroll = () => {
    if (scrollRef.current) {
      const scrollPosition = scrollRef.current.scrollLeft;
      const pageWidth = scrollRef.current.offsetWidth;
      const newActiveTier = Math.round(scrollPosition / pageWidth);
      setActiveTier(newActiveTier);
    }
  };

  const handleTierClick = (index: number) => {
    setActiveTier(index);
    if (scrollRef.current) {
      scrollRef.current.scrollTo({
        left: index * scrollRef.current.offsetWidth,
        behavior: "smooth",
      });
    }
  };

  const { data: loyaltyMembershipTier } =
    api.loyalty.getLoyaltyMembership.useQuery(
      {
        brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        type: "MEMBER",
      },
      {
        enabled: true,
      },
    );

  const membershipData: MembershipTier[] =
    loyaltyMembershipTier
      ?.filter((membership) => membership.published === true)
      .sort((a, b) => a.configSequence - b.configSequence)
      .map((membership) => ({
        name: membership.configName.toUpperCase(),
        image: membership.configImgUrl 
          ? getPrivilegeIconUrl(membership.configImgUrl, "") 
          : getGCPImageUrl(DEFAULT_IMAGES.defaultIcon),
        privileges:
          membership.configBenefits.map((privilege) => ({
            icon: getPrivilegeIconUrl(
              privilege.imageUrl,
              privilege.privilegesName,
            ),
            title: privilege.privilegesName,
          })) ?? [],
      })) ?? [];

  useEffect(() => {
    const currentRef = scrollRef.current;
    if (currentRef) {
      currentRef.addEventListener("scroll", handleScroll);
      return () => currentRef.removeEventListener("scroll", handleScroll);
    }
  }, []);

  return (
    <div className="fixed inset-0 flex flex-col mx-auto w-full bg-white max-w-md">
      {/* Fixed background */}
      <div className="fixed top-16 left-0 right-0 max-w-md mx-auto">
        <div
          className={cn(
            "h-48 w-full rounded-b-[40px] transition-colors duration-300 -mt-2",
            getBgColor(membershipData[activeTier]?.name || ""),
          )}
        >
          <div className="h-20 bg-bg-flower bg-repeat bg-[length:auto_100%] opacity-25" />
        </div>
      </div>

      {/* Header */}
      <header className="bg-secondary text-primary py-4 px-6 flex items-center relative z-10 h-18 shadow-xl">
        <ChevronLeft
          className="w-7 h-7 cursor-pointer"
          onClick={() => router.back()}
        />
        <h1 className="text-xl font-bold items-center mx-auto pr-6 font-secondary">
          {translate("MembershipPrivileges")}
        </h1>
      </header>

      {/* Scrollable content */}
      <div
        ref={scrollRef}
        className="flex-1 overflow-x-auto overflow-y-hidden snap-x snap-mandatory scrollbar-hide relative z-10 touch-pan-x"
      >
        <div className="flex min-h-full">
          {membershipData.map((tier, index) => (
            <div
              key={tier.name}
              className={cn(
                "flex-shrink-0 w-full snap-center transition-all duration-300",
                index !== activeTier && "opacity-50",
              )}
            >
              <div className="mx-auto">
                <div className="bg-transparent p-6 mb-6 rounded-b-3xl max-w-md w-full flex items-center justify-center h-[162px] -ml-3 mt-3">
                  <img
                    src={tier.image}
                    alt={tier.name}
                    className="w-[86px] h-[100px] mr-4"
                    onError={(e) => {
                      const img = e.target as HTMLImageElement;
                      img.src = getGCPImageUrl(DEFAULT_IMAGES.defaultIcon);
                    }}
                  />
                  <div className="flex flex-col">
                    <h2 className="text-primary text-3xl font-bold font-secondary">
                      {tier.name}
                    </h2>
                    <p className="text-primary text-md">
                      {translate("MemberPrivileges")}
                    </p>
                  </div>
                </div>

                <div className="flex justify-center mb-6 space-x-2 p-0 pt-5">
                  {membershipData.map((_, idx) => (
                    <Button
                      variant="secondary"
                      key={idx}
                      onClick={() => handleTierClick(idx)}
                      className={cn(
                        "w-2 h-2 p-0 rounded-full min-w-0 border-none",
                        activeTier === idx ? "bg-amber-600/50" : "bg-gray-300",
                      )}
                    />
                  ))}
                </div>

                <div className="grid grid-cols-3 gap-x-[12px] mx-auto place-items-center">
                  {tier.privileges.map((privilege, i) => (
                    <PrivilegeCard
                      key={i}
                      {...privilege}
                      icon={privilege.icon}
                    />
                  ))}
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
"use client";

import { useEffect, useContext, useMemo } from "react";
import { ChevronLeft } from "lucide-react";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { ThemeContext } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";

interface MembershipPrivilegeSheetProps {
  isOpen: boolean;
  onClose: () => void;
}

interface MembershipTier {
  configID: string;
  configName: string;
  configUpgrade: number;
  configImgUrl: string;
  configBenefits: Array<{
    membershipPrivilegesId: string;
    privilegesName: string;
    imageUrl: string;
  }>;
}

const DEFAULT_IMAGES = {
  defaultIcon: "goldTierIcon.svg",
} as const;

const getGCPImageUrl = (imageName: string): string => {
  const bucket = process.env.NEXT_PUBLIC_LOYALTY_TIER_BUCKET;
  if (!bucket) return "";
  const cleanBucket = bucket.replace(/\/+$/, "");
  const cleanImageName = imageName.replace(/^\/+/, "");
  return `${cleanBucket}/${cleanImageName}`;
};

const getTierIconUrl = (imageUrl: string | null | undefined): string => {
  if (!imageUrl || imageUrl.trim() === "") {
    return getGCPImageUrl(DEFAULT_IMAGES.defaultIcon);
  }
  if (
    imageUrl.includes("storage.googleapis.com") ||
    imageUrl.startsWith("https://")
  ) {
    return imageUrl;
  }
  if (imageUrl.startsWith("/")) {
    const fileName = imageUrl.split("/").pop() ?? DEFAULT_IMAGES.defaultIcon;
    return getGCPImageUrl(fileName);
  }
  return getGCPImageUrl(imageUrl);
};

const getPrivilegeImageUrl = (imageUrl: string | null | undefined): string => {
  if (!imageUrl || imageUrl.trim() === "") {
    return "";
  }
  if (
    imageUrl.includes("storage.googleapis.com") ||
    imageUrl.startsWith("https://")
  ) {
    return imageUrl;
  }
  if (imageUrl.startsWith("/")) {
    const fileName = imageUrl.split("/").pop() ?? "";
    return getGCPImageUrl(fileName);
  }
  return getGCPImageUrl(imageUrl);
};

export default function MembershipPrivilegeSheet({
  isOpen,
  onClose,
}: MembershipPrivilegeSheetProps) {
  const theme = useContext(ThemeContext);
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const account = Cookies.get("accountId");

  const { data: tierData } = api.loyalty.getLoyaltyMembership.useQuery(
    { brand: storeBrand, type: "MEMBER" },
    { enabled: !!storeBrand && isOpen, staleTime: 1000 * 60 * 10 },
  ) as { data: MembershipTier[] | undefined };

  const { data: pointsResponse } = api.loyalty.getUserPoints.useQuery(
    { accID: account ?? "" },
    { enabled: !!account && isOpen, staleTime: 1000 * 60 * 2 },
  ) as { data: { points: { totalPoints: number } } | undefined };

  const accPoint = pointsResponse?.points?.totalPoints ?? 0;

  const tierInfo = useMemo(() => {
    if (!tierData?.length) {
      return {
        currentTier: "RISING STAR",
        currentTierImage:
          theme?.data?.membershipBronzeIcon ?? "/images/RewardBronze.svg",
        nextTier: null as string | null,
        pointsToNext: null as number | null,
        isHighest: true,
        benefits: [] as Array<{
          title: string;
          image: string;
          description: string;
        }>,
      };
    }

    const sortedTiers = [...tierData].sort(
      (a, b) => a.configUpgrade - b.configUpgrade,
    );
    const eligibleTiers = sortedTiers.filter(
      (tier) => accPoint >= tier.configUpgrade,
    );
    const currentTier =
      eligibleTiers[eligibleTiers.length - 1] ?? sortedTiers[0];
    const currentIndex = sortedTiers.findIndex(
      (t) => t.configID === currentTier.configID,
    );
    const isHighest = currentIndex === sortedTiers.length - 1;
    const nextTier = sortedTiers[currentIndex + 1] ?? null;

    const benefits = (currentTier.configBenefits ?? []).map((benefit) => ({
      title: benefit.privilegesName,
      image: getPrivilegeImageUrl(benefit.imageUrl),
      description: "T&C Applies",
    }));

    return {
      currentTier: currentTier.configName,
      currentTierImage: getTierIconUrl(currentTier.configImgUrl),
      nextTier: nextTier?.configName ?? null,
      pointsToNext: nextTier ? nextTier.configUpgrade - accPoint : null,
      isHighest,
      benefits,
    };
  }, [tierData, accPoint, theme]);

  const fallbackPrivileges = [
    {
      title: "Collect Points to redeem rewards",
      image:
        "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/collect-points.png",
      description: "",
    },
    {
      title: "RM20 Off Birthday Voucher on your birthday month",
      image:
        "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/rm20-off.png",
      description: "T&C Applies",
    },
    {
      title: "RM5 Off Welcome Voucher",
      image:
        "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/rm5-off.png",
      description: "T&C Applies",
    },
  ];

  const privileges =
    tierInfo.benefits.length > 0 ? tierInfo.benefits : fallbackPrivileges;

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => {
      onClose();
    };
    window.history.pushState({ sheet: "privileges" }, "");
    window.addEventListener("popstate", handlePopState);
    return () => {
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen, onClose]);

  const handleClose = () => {
    onClose();
  };

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="right"
        className="w-full max-w-md p-0 bg-primary mx-auto"
      >
        <div className="flex flex-col h-full select-none">
          <div className="sticky top-0 z-10 bg-tertiary px-4 py-4 flex items-center">
            <button onClick={handleClose} className="mr-4">
              <ChevronLeft className="h-6 w-6 text-primary" />
            </button>
            <SheetTitle className="flex-1 text-center text-lg font-bold text-primary">
              Membership privileges
            </SheetTitle>
            <div className="w-6" />
          </div>

          <div className="flex-1 overflow-y-auto p-4">
            {/* Current tier card */}
            <div className="bg-primary rounded-2xl p-5 shadow-sm mb-6 flex items-center gap-4">
              <div className="relative flex-shrink-0">
                <img
                  src={tierInfo.currentTierImage}
                  alt="Tier Badge"
                  className="w-28 h-28 rounded-full object-cover"
                />
              </div>
              <div className="flex-1">
                <h2 className="text-primary-foreground font-bold text-xl tracking-tight">
                  {tierInfo.currentTier}
                </h2>
                {!tierInfo.isHighest && tierInfo.pointsToNext != null && (
                  <p className="text-primary-foreground/70 text-sm mt-1">
                    Collect {tierInfo.pointsToNext.toLocaleString()} points to
                    reach{" "}
                    <span className="font-bold text-tertiary">
                      {tierInfo.nextTier}
                    </span>
                  </p>
                )}
                {tierInfo.isHighest && (
                  <p className="text-primary-foreground/70 text-sm mt-1">
                    You&apos;ve reached the highest tier!
                  </p>
                )}
              </div>
            </div>

            {/* Privileges list */}
            <h3 className="text-sm font-medium text-primary-foreground mb-3">
              Membership privileges
            </h3>
            <div className="space-y-3">
              {privileges.map((item, idx) => (
                <div
                  key={idx}
                  className="bg-primary rounded-xl p-4 border border-primary-foreground/10"
                  style={{ minHeight: "90px" }}
                >
                  <div className="flex gap-6 items-center h-full">
                    {item.image ? (
                      <div className="w-16 h-16 flex-shrink-0 overflow-hidden">
                        <img
                          src={item.image}
                          alt={item.title}
                          className="w-full h-full object-contain"
                        />
                      </div>
                    ) : null}
                    <div className="flex-1">
                      <p className="text-primary-foreground font-bold text-sm">
                        {item.title}
                      </p>
                      {item.description && (
                        <p className="text-primary-foreground/50 text-xs mt-1">
                          {item.description}
                        </p>
                      )}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
}

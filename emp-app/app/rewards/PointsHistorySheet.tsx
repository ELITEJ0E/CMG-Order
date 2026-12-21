"use client";

import { useEffect, useContext, useState, useMemo } from "react";
import { cn } from "@/lib/utils";
import { ChevronLeft, InfoIcon, X, Clock } from "lucide-react";
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet";
import { ThemeContext } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { format, parseISO } from "date-fns";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

interface PointsHistorySheetProps {
  isOpen: boolean;
  onClose: () => void;
}

type FilterType = "all" | "earned" | "spent";

interface PointHistoryItem {
  transId: string;
  transDate: string;
  exchangeType: string;
  loyaltyPointsCollected: number;
  loyaltyPointsRedeemed: number;
  loyaltyTransReference: string;
  loyaltyTier: string;
}

interface MembershipTier {
  configID: string;
  configName: string;
  configUpgrade: number;
  configImgUrl: string;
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

const formatDate = (dateString: string): string => {
  try {
    const date = parseISO(dateString);
    return format(date, "dd MMM yyyy");
  } catch {
    return "Invalid date";
  }
};

const formatDateTime = (dateString: string): string => {
  try {
    const date = parseISO(dateString);
    return format(date, "d MMM yyyy, HH:mm");
  } catch {
    return dateString;
  }
};

export default function PointsHistorySheet({
  isOpen,
  onClose,
}: PointsHistorySheetProps) {
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const account = Cookies.get("accountId");
  const [filter, setFilter] = useState<FilterType>("all");
  const [isFilterSheetOpen, setIsFilterSheetOpen] = useState(false);

  const { data: pointsHistory } = api.loyalty.getPointsHistory.useQuery(
    { accID: account ?? "" },
    { enabled: !!account && isOpen },
  );

  const { data: pointsResponse } = api.loyalty.getUserPoints.useQuery(
    { accID: account ?? "" },
    { enabled: !!account && isOpen, staleTime: 1000 * 60 * 2 },
  );

  const { data: expiry } = api.loyalty.getRewardExpiry.useQuery(
    { accID: account ?? "", brandId: storeBrand },
    { enabled: !!account && isOpen, staleTime: 1000 * 60 * 5 },
  );

  const { data: tierData } = api.loyalty.getLoyaltyMembership.useQuery(
    { brand: storeBrand, type: "MEMBER" },
    { enabled: !!storeBrand && isOpen, staleTime: 1000 * 60 * 10 },
  );

  const accPoint = pointsResponse?.points?.totalPoints ?? 0;
  const expiredPoints = expiry?.apiResponse?.expiringPoints ?? 0;
  const expiredDate = expiry?.apiResponse?.expiryDate ?? "";

  const tierInfo = useMemo(() => {
    const tiers = (tierData as MembershipTier[] | undefined) ?? [];
    if (!tiers.length) {
      return {
        currentTierImage:
          theme?.data?.membershipBronzeIcon ?? "/images/RewardBronze.svg",
        nextTier: null as string | null,
        pointsToNext: null as number | null,
        isHighest: true,
      };
    }
    const sortedTiers = [...tiers].sort(
      (a, b) => a.configUpgrade - b.configUpgrade,
    );
    const eligibleTiers = sortedTiers.filter(
      (tier) => accPoint >= tier.configUpgrade,
    );
    const current = eligibleTiers[eligibleTiers.length - 1] ?? sortedTiers[0];
    const currentIndex = sortedTiers.findIndex(
      (t) => t.configID === current.configID,
    );
    const isHighest = currentIndex === sortedTiers.length - 1;
    const nextTier = sortedTiers[currentIndex + 1] ?? null;
    return {
      currentTierImage: getTierIconUrl(current.configImgUrl),
      nextTier: nextTier?.configName ?? null,
      pointsToNext: nextTier ? nextTier.configUpgrade - accPoint : null,
      isHighest,
    };
  }, [tierData, accPoint, theme]);

  const allTransactions = useMemo(() => {
    const history = (pointsHistory as PointHistoryItem[] | undefined) ?? [];
    return history.map((item) => {
      const isPositive = item.loyaltyPointsCollected > 0;
      return {
        id: item.transId,
        date: formatDateTime(item.transDate),
        description:
          item.exchangeType || (isPositive ? "Points Earned" : "Points Spent"),
        points: isPositive
          ? item.loyaltyPointsCollected
          : item.loyaltyPointsRedeemed,
        isPositive,
      };
    });
  }, [pointsHistory]);

  const getFilteredTransactions = () => {
    switch (filter) {
      case "earned":
        return allTransactions.filter((t) => t.isPositive);
      case "spent":
        return allTransactions.filter((t) => !t.isPositive);
      default:
        return allTransactions;
    }
  };

  const groupTransactionsByMonth = () => {
    const filtered = getFilteredTransactions();

    const grouped: Record<
      string,
      { monthLabel: string; transactions: typeof filtered }
    > = {};

    filtered.forEach((transaction) => {
      const date = new Date(transaction.date);
      const monthKey = format(date, "yyyy-MM");
      const monthLabel = date.toLocaleString("default", {
        month: "long",
        year: "numeric",
      });

      if (!grouped[monthKey]) {
        grouped[monthKey] = { monthLabel, transactions: [] };
      }
      grouped[monthKey].transactions.push(transaction);
    });

    // Sort months in descending order (newest first)
    const sortedMonthKeys = Object.keys(grouped).sort((a, b) =>
      b.localeCompare(a),
    );

    return sortedMonthKeys.map((key) => {
      const group = grouped[key];
      if (!group) return { month: key, transactions: [] };

      const sortedTransactions = [...group.transactions].sort(
        (a, b) => new Date(b.date).getTime() - new Date(a.date).getTime(),
      );

      return {
        month: group.monthLabel,
        transactions: sortedTransactions,
      };
    });
  };

  const groupedTransactions = groupTransactionsByMonth();

  const filterOptions = [
    { id: "all", label: translate("All") },
    { id: "earned", label: translate("Earn") },
    { id: "spent", label: translate("Spent") },
  ];

  const progress =
    tierInfo.nextTier && tierInfo.pointsToNext != null
      ? Math.min(
          ((accPoint - (accPoint - tierInfo.pointsToNext)) /
            (accPoint +
              tierInfo.pointsToNext -
              (accPoint - tierInfo.pointsToNext))) *
            100,
          100,
        )
      : 100;

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => {
      onClose();
    };
    window.history.pushState({ sheet: "pointsHistory" }, "");
    window.addEventListener("popstate", handlePopState);
    return () => {
      window.removeEventListener("popstate", handlePopState);
    };
  }, [isOpen, onClose]);

  const handleClose = () => {
    onClose();
  };

  return (
    <>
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
                {translate("PointHistory")}
              </SheetTitle>
              <div className="w-6" />
            </div>

            <div className="flex-1 overflow-y-auto p-4">
              <div className="rounded-2xl p-2 mb-6">
                <div className="flex gap-2">
                  <div className="relative flex-shrink-0">
                    <img
                      src={tierInfo.currentTierImage}
                      alt="Tier Badge"
                      className="w-28 h-28 rounded-full object-cover"
                    />
                  </div>
                  <div className="flex-1">
                    <h2 className="text-tertiary font-bold text-2xl tracking-tight">
                      {accPoint.toLocaleString()} {translate("Points")}
                    </h2>
                    <div className="flex items-center gap-1.5 mt-1">
                      {expiredPoints > 0 && (
                        <div className="flex items-center gap-1.5 mt-1">
                          <Clock className="text-[#7A7E81] h-4 w-4" />
                          <p className="text-primary-foreground/50 text-xs">
                            {expiredPoints} {translate("PointsExpireBy")}{" "}
                            {expiredDate ? formatDate(expiredDate) : "N/A"}
                          </p>
                        </div>
                      )}
                    </div>
                    {!tierInfo.isHighest && tierInfo.pointsToNext != null && (
                      <div className="mt-3">
                        <div className="h-2 w-full bg-tertiary/20 rounded-full overflow-hidden">
                          <div
                            className="h-full rounded-full bg-gradient-to-r from-[#76D72F] to-tertiary"
                            style={{ width: `${Math.max(progress, 5)}%` }}
                          />
                        </div>
                        <div className="flex items-center gap-1.5 mt-2">
                          <img
                            src={theme?.data?.pointIcon}
                            alt="Point"
                            className="w-5 h-5"
                          />
                          <span className="text-primary-foreground text-sm font-medium">
                            {tierInfo.pointsToNext.toLocaleString()}{" "}
                            {translate("PointsTo")}{" "}
                            <span className="font-bold text-tertiary">
                              {tierInfo.nextTier}
                            </span>
                          </span>
                        </div>
                      </div>
                    )}
                    {/* {tierInfo.isHighest && (
                      <div className="mt-3">
                        <div className="h-2 w-full bg-tertiary/20 rounded-full overflow-hidden">
                          <div
                            className="h-full rounded-full bg-gradient-to-r from-[#76D72F] to-tertiary"
                            style={{ width: "100%" }}
                          />
                        </div>
                        <div className="flex items-center gap-1.5 mt-2">
                          <img
                            src={theme?.data?.pointIcon}
                            alt="Point"
                            className="w-5 h-5"
                          />
                          <span className="text-primary-foreground text-sm font-medium">
                            Highest tier reached!
                          </span>
                        </div>
                      </div>
                    )} */}
                  </div>
                </div>
              </div>

              <div className="flex justify-between items-center mb-2">
                <h3 className="text-sm font-semibold text-primary-foreground">
                  {translate("TransactionHistory")}
                </h3>
                <button
                  onClick={() => setIsFilterSheetOpen(true)}
                  className="p-1"
                >
                  <img
                    src="https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/filter_icon.svg"
                    alt="Filter Icon"
                  />
                </button>
              </div>

              {/* <p className="text-sm text-primary-foreground text-center font-medium border-none bg-primary-foreground/10 rounded-full py-3 mb-4">
                <InfoIcon className="w-5 h-5 inline-block mr-2" />
                {translate("PointsTransactionHistoryLimit")}
              </p> */}

              {groupedTransactions.map(({ month, transactions }) => (
                <div key={month} className="mb-6">
                  <h4 className="font-bold text-tertiary mb-3">{month}</h4>
                  <div className="space-y-3">
                    {transactions.map((transaction, tIdx) => (
                      <div key={transaction.id}>
                        <div className="flex justify-between items-start">
                          <div>
                            <div className="text-xs text-primary-foreground/50">
                              {transaction.date}
                            </div>
                            <div className="text-sm text-primary-foreground font-medium mt-0.5">
                              {transaction.description}
                            </div>
                          </div>
                          <span
                            className={cn(
                              "text-sm font-medium",
                              transaction.isPositive
                                ? "text-tertiary"
                                : "text-tertiary-foreground",
                            )}
                          >
                            {transaction.isPositive ? "+" : "-"}
                            {transaction.points} {translate("Points")}
                          </span>
                        </div>
                        {tIdx < transactions.length - 1 && (
                          <div className="border-b border-primary-foreground/10 mt-3" />
                        )}
                      </div>
                    ))}
                  </div>
                </div>
              ))}

              {getFilteredTransactions().length === 0 && (
                <div className="text-center py-8">
                  <p className="text-primary-foreground/50">
                    {translate("NoTransactionsFound")}
                  </p>
                </div>
              )}
            </div>
          </div>
        </SheetContent>
      </Sheet>

      <Sheet open={isFilterSheetOpen} onOpenChange={setIsFilterSheetOpen}>
        <SheetContent
          side="bottom"
          className="w-full max-w-md mx-auto rounded-t-3xl p-0 bg-primary"
        >
          <div className="flex flex-col h-full">
            <div className="sticky top-0 z-10 bg-primary px-4 py-4 flex items-center border-b border-primary">
              <button
                onClick={() => setIsFilterSheetOpen(false)}
                className="mr-4"
              >
                <X className="h-5 w-5 text-primary-foreground" />
              </button>
              <h2 className="flex-1 text-center text-lg font-bold text-primary-foreground">
                {translate("Filter")}
              </h2>
              <div className="w-6" />
            </div>
            <div className="flex-1 overflow-y-auto p-4">
              <div className="space-y-2">
                {filterOptions.map((option) => (
                  <button
                    key={option.id}
                    onClick={() => {
                      setFilter(option.id as FilterType);
                      setIsFilterSheetOpen(false);
                    }}
                    className={cn(
                      "w-full text-left px-4 py-3 rounded-xl transition-all",
                      filter === option.id
                        ? "bg-tertiary text-primary font-medium"
                        : "bg-gray-50 text-primary-foreground hover:bg-gray-100",
                    )}
                  >
                    {option.label}
                  </button>
                ))}
              </div>
            </div>
          </div>
        </SheetContent>
      </Sheet>
    </>
  );
}

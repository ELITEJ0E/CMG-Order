"use client";

import { useState, useContext, useRef, useEffect, useMemo } from "react";
import { ChevronRight, Info, X, Gift, Timer, Clock } from "lucide-react";
import { toast } from "sonner";
import SubNavBar from "@/app/SubNavBar";
import PointsHistorySheet from "./PointsHistorySheet";
import MembershipPrivilegeSheet from "./MemberPrivilegeSheet";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { cn } from "@/lib/utils";
import { ThemeContext } from "@/app/context/ThemeContext";
import { AnimatePresence, motion } from "framer-motion";
import { HistoryCard, OfferCard, RewardCard } from "./OfferCard";
import MissionSheet from "./MissionSheet";
import CheckinTermsSheet from "./CheckinTermsSheet";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { format, parseISO } from "date-fns";
import type {
  DailyCheckInProgram,
  StampProgram,
  StampProgressResponse,
} from "@/server/api/routers/loyalty";
import { useRouter, useSearchParams } from "next/navigation";
import { useAppContext } from "@/app/context/AppContext";
import { createVoucherDraft, type FlowVoucher } from "@/lib/voucherFlow";
import { EatInOrToGo } from "@/app/home/EatInOrToGo";
import OutletSheet from "@/app/home/SelectOutletSheet";

type TabType = "vouchers" | "rewards" | "history";
const REWARDS_RETURN_STATE_KEY = "rewardsVoucherReturnState";

type RewardsReturnState = {
  scrollTop: number;
  expandedVoucherId: string;
  activeTab: TabType;
};

interface CheckInDay {
  day: number;
  points: string;
  collected: boolean;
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

function VoucherCardSkeleton() {
  return (
    <div className="overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm">
      <div className="flex min-h-[150px] items-stretch">
        <Skeleton className="min-h-[150px] w-[40%] shrink-0 rounded-none" />
        <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-4">
          <div className="space-y-2">
            <Skeleton className="h-4 w-full rounded-md" />
            <Skeleton className="h-4 w-4/5 rounded-md" />
            <Skeleton className="h-4 w-2/3 rounded-md" />
          </div>
          <Skeleton className="ml-auto h-4 w-20 rounded-md" />
        </div>
      </div>
    </div>
  );
}

export default function RewardsPage() {
  const theme = useContext(ThemeContext);
  const { translate } = useTranslation();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const router = useRouter();
  const searchParams = useSearchParams();
  const tabs = searchParams.get("tabs");

  const account = Cookies.get("accountId");
  const {
    cart,
    orderType,
    selectedPickupOutlet,
    setVoucherDraft,
    setOrderType,
    setOrderTypeMenuPricing,
    isPickupOutletValid,
  } = useAppContext();

  const [activeTab, setActiveTab] = useState<TabType>("vouchers");
  const [expandedVoucherId, setExpandedVoucherId] = useState("");
  const [isPointsHistoryOpen, setIsPointsHistoryOpen] = useState(false);
  const [isPrivilegesOpen, setIsPrivilegesOpen] = useState(false);
  const [isAnimating, setIsAnimating] = useState(false);
  const [isFreeCookiesOpen, setIsFreeCookiesOpen] = useState(false);
  const [isCheckinTermsOpen, setIsCheckinTermsOpen] = useState(false);
  const [pendingVoucher, setPendingVoucher] = useState<FlowVoucher | null>(null);
  const [pendingOrderType, setPendingOrderType] = useState("");
  const [isOrderTypeSheetOpen, setIsOrderTypeSheetOpen] = useState(false);
  const [isOutletSheetOpen, setIsOutletSheetOpen] = useState(false);
  const rewardsScrollRef = useRef<HTMLDivElement>(null);
  const pendingRewardsRestoreRef = useRef<RewardsReturnState | null>(null);

  const { data: voucherResponse, isLoading: isVoucherLoading } =
    api.post.getVouchers.useQuery(
      { accountId: account ?? "", lang: "en" },
      {
        enabled: !!account,
        refetchOnMount: "always",
        staleTime: 0,
      },
    );

  const hasVoucher = voucherResponse?.vouchers?.length === 0;

  useEffect(() => {
    if (voucherResponse !== undefined) {
      console.log("[Rewards] My vouchers API response:", voucherResponse);
      console.log("[Rewards] My vouchers:", voucherResponse.vouchers ?? []);
    }
  }, [voucherResponse]);

  const { data: rewardResponse, isLoading: isRewardLoading } =
    api.post.getRewards.useQuery(
      { accountId: account ?? "", lang: "en" },
      {
        enabled: !!account,
        refetchOnMount: "always",
        staleTime: 0,
      },
    );

  const hasReward = rewardResponse?.rewards?.length === 0;

  const { data: historyResponse, isLoading: isHistoryLoading } =
    api.post.getHistory.useQuery(
      { accountId: account ?? "", lang: "en" },
      {
        enabled: !!account,
        refetchOnMount: "always",
        staleTime: 0,
      },
    );

  useEffect(() => {
    if (historyResponse !== undefined) {
      console.log("[Rewards] Voucher history API response:", historyResponse);
      console.log("[Rewards] Voucher history:", historyResponse.history ?? []);
    }
  }, [historyResponse]);

  const { data: stampData } = api.loyalty.getStamp.useQuery(
    { brandId: storeBrand },
    {
      enabled: !!storeBrand,
      refetchOnMount: "always",
      staleTime: 0,
    },
  ) as { data: { stamp: StampProgram[] } | undefined };

  const activeStampProgram = useMemo(() => {
    return stampData?.stamp?.find(
      (p) =>
        p.status?.toLowerCase() === "ongoing" && !p.isDeleted && p.published,
    );
  }, [stampData]);

  const { data: stampProgressData } = api.loyalty.getStampProgress.useQuery(
    {
      accID: account ?? "",
      id: activeStampProgram?.id ?? "",
      programBrand: activeStampProgram?.programBrand ?? storeBrand,
    },
    {
      enabled: !!account && !!activeStampProgram?.id,
      refetchOnMount: "always",
      staleTime: 0,
      retry: false,
    },
  ) as { data: { progress: StampProgressResponse } | undefined };

  const stampsNeeded =
    activeStampProgram?.stampSetting?.stampsRequiredForReward ?? 5;
  const stampsCollected =
    stampProgressData?.progress?.programRecord?.[0]?.currentStampCount ?? 0;

  const stampIcon = useMemo(() => {
    if (activeStampProgram?.stampDesigns?.useDefaultStampIcon) {
      return theme?.data?.pointIcon;
    }
    return null;
  }, [activeStampProgram, theme]);

  const showStampCard = activeStampProgram && stampsNeeded > 0;

  const { data: dailyCheckinData, isLoading: isDailyCheckinLoading } =
    api.loyalty.getDailyCheckin.useQuery(
      { brandId: storeBrand },
      {
        enabled: !!storeBrand,
        refetchOnMount: "always",
        staleTime: 0,
      },
    ) as {
      data: { checkin: DailyCheckInProgram[] } | undefined;
      isLoading: boolean;
    };

  const activeProgram = useMemo(() => {
    const program = dailyCheckinData?.checkin?.find(
      (p) =>
        p.status?.toLowerCase() === "ongoing" && !p.isDeleted && p.published,
    );

    if (!program) return undefined;

    return {
      ...program,
      checkinSettings: {
        ...program.checkinSettings,
        allowedSkipDays: program.checkinSettings.isAllowedSkipDays
          ? Math.max(0, program.checkinSettings.allowedSkipDays ?? 0)
          : 0,
      },
    };
  }, [dailyCheckinData]);

  const {
    data: progressData,
    refetch: refetchProgress,
    isLoading: isProgressLoading,
  } = api.loyalty.getDailyCheckinProgress.useQuery(
    {
      accID: account ?? "",
      id: activeProgram?.id ?? "",
      programBrand: activeProgram?.programBrand ?? "SUBWAY",
    },
    {
      enabled:
        !!account && !!activeProgram?.id && !!activeProgram?.programBrand,
      refetchOnMount: "always",
      staleTime: 0,
      retry: false,
    },
  );

  const { mutate: collectCheckinMutation, isPending: isCollecting } =
    api.loyalty.collectCheckin.useMutation({
      onSuccess: () => {
        refetchPoints();
        refetchExpiry();
        refetchProgress();
        toast.success(translate("CheckInSuccess"));
      },
      onError: (error) => {
        toast.error(error?.message ?? "Check-in failed");
      },
    });

  const handleCheckIn = () => {
    if (!account) {
      toast.error("Please login first");
      return;
    }
    if (hasCheckedIn) {
      toast.error("Already checked in today");
      return;
    }
    if (!activeProgram?.id) {
      toast.error("No active check-in program");
      return;
    }

    collectCheckinMutation({
      accountId: account,
      id: activeProgram.id,
      programBrand: activeProgram.programBrand,
    });
  };

  const { data: pointsResponse, refetch: refetchPoints } =
    api.loyalty.getUserPoints.useQuery(
      { accID: account ?? "" },
      {
        enabled: !!account,
        refetchOnMount: "always",
        staleTime: 0,
      },
    ) as {
      data: { points: { totalPoints: number } } | undefined;
      refetch: () => void;
    };

  const { data: expiry, refetch: refetchExpiry } =
    api.loyalty.getRewardExpiry.useQuery(
      { accID: account ?? "", brandId: storeBrand },
      {
        enabled: !!account,
        refetchOnMount: "always",
        staleTime: 0,
      },
    ) as {
      data:
        | { apiResponse: { expiringPoints: number; expiryDate: string } }
        | undefined;
      refetch: () => void;
    };

  const { data: tierData } = api.loyalty.getLoyaltyMembership.useQuery(
    { brand: storeBrand, type: "MEMBER" },
    {
      enabled: !!storeBrand,
      refetchOnMount: "always",
      staleTime: 0,
    },
  ) as { data: MembershipTier[] | undefined };

  const tierInfo = useMemo(() => {
    const accPoint = pointsResponse?.points?.totalPoints ?? 0;
    if (!tierData?.length) {
      return {
        currentTier: "RISING STAR ",
        currentTierImage:
          theme?.data?.membershipBronzeIcon ?? "/images/RewardBronze.svg",
        nextTier: null as string | null,
        pointsToNext: null as number | null,
        isHighest: true,
        currentTierPoints: 0,
        nextTierPoints: 0,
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

    return {
      currentTier: currentTier.configName,
      currentTierImage: getTierIconUrl(currentTier.configImgUrl),
      nextTier: nextTier?.configName ?? null,
      pointsToNext: nextTier ? nextTier.configUpgrade - accPoint : null,
      isHighest,
      currentTierPoints: currentTier.configUpgrade,
      nextTierPoints: nextTier?.configUpgrade ?? accPoint,
    };
  }, [pointsResponse, tierData, theme]);

  const expiredPoints = expiry?.apiResponse.expiringPoints ?? 0;
  const expiredDate = expiry?.apiResponse?.expiryDate ?? "";
  const formattedExpiredDate = expiredDate ? formatDate(expiredDate) : "";

  const accPoint = pointsResponse?.points?.totalPoints ?? 0;

  const isCheckinLoading =
    isDailyCheckinLoading || isProgressLoading || isCollecting;

  const hasCheckedIn = useMemo(() => {
    const programRecords = progressData?.progress?.programRecord ?? [];
    if (programRecords.length === 0) return false;

    const todayStr = new Date().toISOString().split("T")[0];

    return programRecords.some((record) => {
      const logs = record.checkInLog ?? [];
      return logs.some((log) => {
        if (!log.logTime) return false;
        const logDateStr = new Date(log.logTime).toISOString().split("T")[0];
        return logDateStr === todayStr;
      });
    });
  }, [progressData]);

  const streak = useMemo(() => {
    const programRecords = progressData?.progress?.programRecord ?? [];
    // Use the actual streak count from the API, not the total logs
    return programRecords[0]?.accLoginStreakCount ?? 0;
  }, [progressData]);

  const checkInDays = useMemo<CheckInDay[]>(() => {
    const prizes =
      activeProgram?.checkinSettings?.checkinPrizeSettings?.prizes ?? [];
    const maxDays = activeProgram?.checkinSettings?.maxConsecutiveDays ?? 7;
    const programRecords = progressData?.progress?.programRecord ?? [];

    // Get the current streak count from API
    const currentStreak = programRecords[0]?.accLoginStreakCount ?? 0;

    // Days within the current streak are "collected"
    return Array.from({ length: maxDays }).map((_, idx) => {
      const dayNum = idx + 1;
      const prize = prizes[idx];
      const collected = dayNum <= currentStreak;
      const pts = prize ? `+${prize.points}pt` : dayNum === 7 ? "+5pt" : "+1pt";
      return { day: dayNum, points: pts, collected };
    });
  }, [activeProgram, progressData]);

  useEffect(() => {
    console.log("Check-in state:", {
      hasCheckedIn,
      streak,
      checkInDays,
      progressData: progressData?.progress,
    });
  }, [hasCheckedIn, streak, checkInDays, progressData]);

  useEffect(() => {
    if (!tabs) return;
    setActiveTab(tabs as TabType);
    const params = new URLSearchParams(searchParams.toString());
    params.delete("tabs");
    router.replace(params.toString() ? `?${params}` : "/rewards", {
      scroll: false,
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tabs]);

  const useSmoothScroll = () => {
    const ref = useRef<HTMLDivElement>(null);
    const isDown = useRef(false);
    const startX = useRef(0);
    const scrollLeft = useRef(0);
    const hasMoved = useRef(false);
    const isMouseDrag = useRef(false);

    const onMouseDown = (e: React.MouseEvent) => {
      const slider = ref.current;
      if (!slider) return;
      isDown.current = true;
      isMouseDrag.current = true;
      hasMoved.current = false;
      startX.current = e.pageX - slider.offsetLeft;
      scrollLeft.current = slider.scrollLeft;
      slider.dataset.wasDragging = "";
      slider.classList.remove("snap-x", "snap-mandatory");
      slider.style.scrollSnapType = "none";
      e.preventDefault();
    };
    const onMouseLeave = () => {
      const slider = ref.current;
      if (!slider) return;
      isDown.current = false;
      if (isMouseDrag.current) {
        setTimeout(() => {
          if (slider) {
            slider.classList.add("snap-x", "snap-mandatory");
            slider.style.scrollSnapType = "x mandatory";
          }
        }, 50);
        isMouseDrag.current = false;
      }
    };
    const onMouseUp = () => {
      const slider = ref.current;
      if (!slider) return;
      isDown.current = false;
      if (isMouseDrag.current) {
        setTimeout(() => {
          if (slider) {
            slider.classList.add("snap-x", "snap-mandatory");
            slider.style.scrollSnapType = "x mandatory";
          }
        }, 50);
        isMouseDrag.current = false;
      }
    };
    const onMouseMove = (e: React.MouseEvent) => {
      if (!isDown.current || !isMouseDrag.current) return;
      const slider = ref.current;
      if (!slider) return;
      const x = e.pageX - slider.offsetLeft;
      const walk = x - startX.current;
      if (Math.abs(walk) > 5) {
        hasMoved.current = true;
        slider.dataset.wasDragging = "true";
      }
      slider.scrollLeft = scrollLeft.current - walk;
    };
    return { ref, onMouseDown, onMouseLeave, onMouseUp, onMouseMove };
  };

  const { ref: scrollContainerRef, ...mouseDragHandlers } = useSmoothScroll();

  useEffect(() => {
    const savedState = sessionStorage.getItem(REWARDS_RETURN_STATE_KEY);
    if (!savedState) return;

    try {
      const parsed = JSON.parse(savedState) as RewardsReturnState;
      if (
        typeof parsed.scrollTop !== "number" ||
        typeof parsed.expandedVoucherId !== "string" ||
        !["vouchers", "rewards", "history"].includes(parsed.activeTab)
      ) {
        sessionStorage.removeItem(REWARDS_RETURN_STATE_KEY);
        return;
      }
      pendingRewardsRestoreRef.current = parsed;
      setActiveTab(parsed.activeTab);
      setExpandedVoucherId(parsed.expandedVoucherId);
    } catch {
      sessionStorage.removeItem(REWARDS_RETURN_STATE_KEY);
    }
  }, []);

  useEffect(() => {
    const savedState = pendingRewardsRestoreRef.current;
    if (!savedState || isVoucherLoading) return;

    const timeout = window.setTimeout(() => {
      if (rewardsScrollRef.current) {
        rewardsScrollRef.current.scrollTop = savedState.scrollTop;
      }
      pendingRewardsRestoreRef.current = null;
      sessionStorage.removeItem(REWARDS_RETURN_STATE_KEY);
    }, 300);

    return () => window.clearTimeout(timeout);
  }, [voucherResponse, isVoucherLoading, activeTab]);

  const openVoucherFlow = (
    voucher: FlowVoucher,
    voucherOrderType: string,
    outletId?: string,
  ) => {
    // Handle bundleable vouchers - direct to menudetail
    if (voucher.isBundleable && voucher.menuItemCodes?.length) {
      sessionStorage.setItem(
        "bundleVoucher",
        JSON.stringify({
          voucherId: voucher.voucherDetailsId || voucher.id,
          voucherData: voucher,
        }),
      );
      const itemCode = voucher.menuItemCodes[0];
      router.push(
        `/menudetail?item=${encodeURIComponent(itemCode)}&voucher=1&bundle=1`,
      );
      setPendingVoucher(null);
      setIsOrderTypeSheetOpen(false);
      setIsOutletSheetOpen(false);
      return;
    }

    setVoucherDraft(
      createVoucherDraft(
        voucher,
        cart,
        outletId ?? selectedPickupOutlet?.id ?? "",
        voucherOrderType,
      ),
    );
    setPendingVoucher(null);
    setIsOrderTypeSheetOpen(false);
    setIsOutletSheetOpen(false);
    router.push("/rewards/use-voucher");
  };

  const continueVoucherFlow = (voucher: FlowVoucher, voucherOrderType: string) => {
    if (!isPickupOutletValid()) {
      setPendingVoucher(voucher);
      setPendingOrderType(voucherOrderType);
      setIsOutletSheetOpen(true);
      return;
    }
    openVoucherFlow(voucher, voucherOrderType);
  };

  const handleUseVoucher = (voucher: FlowVoucher) => {
    sessionStorage.setItem(
      REWARDS_RETURN_STATE_KEY,
      JSON.stringify({
        scrollTop: rewardsScrollRef.current?.scrollTop ?? 0,
        expandedVoucherId,
        activeTab,
      } satisfies RewardsReturnState),
    );
    sessionStorage.removeItem("voucherRequiredItemCodes");
    sessionStorage.removeItem("promoItemId");

    const normalizeVoucherOrderType = (value: string): string | null => {
      switch (value.trim().toLowerCase()) {
        case "pickup":
        case "to-go":
        case "togo":
          return "to-go";
        case "eatin":
        case "eat-in":
          return "eat-in";
        case "delivery":
          return "delivery";
        default:
          return null;
      }
    };
    const allowedOrderTypes = [
      ...new Set(
        (voucher.orderTypes ?? voucher.orderType ?? [])
          .map(normalizeVoucherOrderType)
          .filter((value): value is string => value !== null),
      ),
    ];
    const currentOrderType = orderType
      ? normalizeVoucherOrderType(orderType)
      : null;

    if (allowedOrderTypes.length === 1) {
      const requiredOrderType = allowedOrderTypes[0];
      if (orderType !== requiredOrderType) {
        setOrderType(requiredOrderType);
        setOrderTypeMenuPricing(requiredOrderType);
      }
      continueVoucherFlow(voucher, requiredOrderType);
      return;
    }

    if (allowedOrderTypes.length > 1) {
      if (!orderType) {
        setPendingVoucher(voucher);
        setIsOrderTypeSheetOpen(true);
        return;
      }

      const selectedOrderType = currentOrderType &&
        allowedOrderTypes.includes(currentOrderType)
        ? currentOrderType
        : allowedOrderTypes[0];
      if (orderType !== selectedOrderType) {
        setOrderType(selectedOrderType);
        setOrderTypeMenuPricing(selectedOrderType);
      }
      continueVoucherFlow(voucher, selectedOrderType);
      return;
    }

    if (!orderType) {
      setPendingVoucher(voucher);
      setIsOrderTypeSheetOpen(true);
      return;
    }
    continueVoucherFlow(voucher, orderType);
  };

  const animTimeout = useRef<NodeJS.Timeout | null>(null);

  const handleTabChange = (tab: TabType) => {
    if (activeTab === tab || isAnimating) return;
    setIsAnimating(true);
    if (animTimeout.current) clearTimeout(animTimeout.current);
    animTimeout.current = setTimeout(() => {
      setActiveTab(tab);
      animTimeout.current = setTimeout(() => setIsAnimating(false), 50);
    }, 150);
  };

  useEffect(
    () => () => {
      if (animTimeout.current) clearTimeout(animTimeout.current);
    },
    [],
  );

  const tabContent = {
    vouchers: (
      <div className="space-y-4">
        {isVoucherLoading ? (
          <>
            <VoucherCardSkeleton />
            <VoucherCardSkeleton />
            <VoucherCardSkeleton />
          </>
        ) : voucherResponse?.vouchers?.length ? (
          voucherResponse.vouchers.map((voucher, index) => (
            <OfferCard
              key={`${voucher.id || voucher.voucherDetailsId || voucher.name}-${index}`}
              voucher={voucher}
              isExpanded={
                expandedVoucherId ===
                (voucher.voucherDetailsId || voucher.id || voucher.name)
              }
              onToggle={() => {
                const id =
                  voucher.voucherDetailsId || voucher.id || voucher.name;
                setExpandedVoucherId((current) => (current === id ? "" : id));
              }}
              onUseNow={() => handleUseVoucher(voucher)}
            />
          ))
        ) : (
          <div className="bg-primary rounded-[24px] p-5 shadow-sm text-center py-12">
            <div className="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
              <Info size={32} className="text-gray-300" />
            </div>

            <p className="text-gray-500 font-medium">
              {translate("NoVoucherFound")}
            </p>
          </div>
        )}
      </div>
    ),

    rewards: (
      <div className="space-y-4">
        {rewardResponse?.rewards?.length ? (
          <>
            <div className="grid grid-cols-2 gap-6 justify-items-center">
              {rewardResponse.rewards.map((reward, index) => (
                <RewardCard
                  key={`${reward.id || reward.name}-${index}`}
                  reward={reward}
                  isInsufficientPoints={
                    reward.redemptionMethod === "points" &&
                    (reward.points ?? 0) > accPoint
                  }
                  onPress={() => {
                    if (reward.id) {
                      router.push(
                        `/rewards/voucherDetails?rewardId=${reward.id}`,
                      );
                    }
                  }}
                />
              ))}
            </div>
          </>
        ) : (
          <div className="bg-primary rounded-[24px] p-5 shadow-sm text-center py-12">
            <div className="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
              <Info size={32} className="text-gray-300" />
            </div>
            <p className="text-gray-500 font-medium">
              {translate("NoRewards")}
            </p>
          </div>
        )}
      </div>
    ),

    history: (
      <div className="space-y-4">
        {historyResponse?.history?.length ? (
          historyResponse.history.map((history, index) => (
            <HistoryCard
              key={`${history.id || history.name}-${index}`}
              history={history}
            />
          ))
        ) : (
          <div className="bg-primary rounded-[24px] p-5 shadow-sm text-center py-12">
            <div className="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
              <Info size={32} className="text-gray-300" />
            </div>

            <p className="text-gray-500 font-medium">
              {translate("NoHistory")}
            </p>
          </div>
        )}
      </div>
    ),
  };

  const SHOW_FREE_COOKIES_MISSION = true; // temporarily hide free cookies mission

  return (
    <>
      <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-primary overflow-hidden select-none">
        <div
          ref={rewardsScrollRef}
          className="flex-1 overflow-y-auto pb-20 scrollbar-hide"
        >
          <div className="bg-tertiary px-4 pt-8 pb-4">
            <h1 className="text-primary text-center text-lg font-bold mb-6">
              MYSubway Friends
            </h1>

            <div
              onClick={() => setIsPointsHistoryOpen(true)}
              className="bg-primary rounded-3xl p-5 shadow-sm flex items-center gap-4 cursor-pointer active:scale-[0.98] transition-transform"
            >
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
                <div className="flex items-center text-tertiary font-bold text-lg mt-0.5">
                  {accPoint.toLocaleString()} {translate("Points")}
                  <ChevronRight size={20} className="ml-0.5" />
                </div>
                <div className="flex flex-row items-center gap-1.5 mt-2">
                  {expiredPoints > 0 && (
                    <div className="flex flex-row items-center gap-1.5">
                      <Clock className="text-primary-foreground/50 h-4 w-4" />
                      <p className="text-primary-foreground/50 text-xs">
                        {expiredPoints} {translate("PointsExpiringOn")}{" "}
                        {formattedExpiredDate}
                      </p>
                    </div>
                  )}
                </div>
                {!tierInfo.isHighest && tierInfo.pointsToNext != null && (
                  <div className="mt-3">
                    <div className="h-2 w-full bg-tertiary/20 rounded-full overflow-hidden">
                      <div
                        className="h-full rounded-full bg-gradient-to-r from-[#76D72F] to-tertiary"
                        style={{
                          width: `${Math.min(
                            ((accPoint - tierInfo.currentTierPoints) /
                              (tierInfo.nextTierPoints -
                                tierInfo.currentTierPoints)) *
                              100,
                            100,
                          )}%`,
                        }}
                      />
                    </div>
                    <div className="flex items-center gap-1.5 mt-2">
                      <img
                        src={theme?.data?.pointIcon}
                        alt="Point"
                        className="w-6 h-6"
                      />
                      <span className="text-primary-foreground text-sm font-bold">
                        {tierInfo.pointsToNext.toLocaleString()}{" "}
                        {translate("PointsTo")}{" "}
                        <span className="font-bold text-tertiary">
                          {tierInfo.nextTier}
                        </span>
                      </span>
                    </div>
                  </div>
                )}
                {/* Hide progress bar until further notice */}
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
                        className="w-6 h-6"
                      />
                      <span className="text-primary-foreground text-sm font-bold">
                        You&apos;ve reached the highest tier!
                      </span>
                    </div>
                  </div>
                )} */}
              </div>
            </div>

            {/* Hide until further notice */}
            {/*
            <Button
              onClick={() => setIsPrivilegesOpen(true)}
              variant="ghost"
              className="w-full text-primary text-sm font-medium mt-6 flex items-center justify-center gap-1 hover:bg-inherit hover:underline"
            >
              View membership privileges <ChevronRight size={16} />
            </Button> */}
          </div>

          <div className="px-4 mt-6">
            <h3 className="text-primary-foreground font-medium mb-4">
              {translate("CurrentMission")}
            </h3>

            {SHOW_FREE_COOKIES_MISSION ? (
              <div
                ref={scrollContainerRef}
                {...mouseDragHandlers}
                className={cn(
                  "flex gap-4 overflow-x-auto scrollbar-hide pb-2 select-none",
                  showStampCard ? "snap-x snap-mandatory" : "",
                )}
                style={
                  showStampCard ? { scrollSnapType: "x mandatory" } : undefined
                }
              >
                <div
                  className={cn(
                    "bg-primary border border-primary-foreground/10 rounded-3xl overflow-hidden shadow-sm flex-shrink-0 flex flex-col",
                    showStampCard ? "w-full max-w-80 snap-start" : "w-full",
                  )}
                >
                  <div
                    className="p-4"
                    style={{
                      backgroundColor:
                        activeProgram?.checkinDesigns?.checkinWheelColor
                          ?.section1,
                    }}
                  >
                    <h4
                      className="font-bold text-base mb-1"
                      style={{
                        color:
                          activeProgram?.checkinDesigns?.checkinTextColor ??
                          "#103A3A",
                      }}
                    >
                      {activeProgram?.programName ?? translate("DailyCheckIn")}
                    </h4>
                    <div className="flex items-center justify-between gap-2">
                      <p
                        className="text-xs opacity-80"
                        style={{
                          color:
                            activeProgram?.checkinDesigns?.checkinTextColor ??
                            "#103A3A",
                        }}
                      >
                        {activeProgram?.programDescription ??
                          translate("DailyCheckInDesc")}
                      </p>
                      {activeProgram?.checkinSettings
                        ?.checkinTermAndConditions && (
                        <button
                          type="button"
                          onClick={() => setIsCheckinTermsOpen(true)}
                          className="underline underline-offset-2 whitespace-nowrap cursor-pointer text-xs"
                          style={{
                            color:
                              activeProgram?.checkinDesigns?.checkinTextColor ??
                              "#103A3A",
                          }}
                        >
                          T&C
                        </button>
                      )}
                    </div>
                  </div>

                  <div
                    className="p-4 flex-1"
                    style={{
                      backgroundColor:
                        activeProgram?.checkinDesigns?.checkinWheelColor
                          ?.section2,
                    }}
                  >
                    <div className="flex justify-between items-end gap-5">
                      {checkInDays.map((day, idx) => {
                        const isLastDay = idx === checkInDays.length - 1;
                        const isChecked = day.collected;

                        const textColor =
                          activeProgram?.checkinDesigns?.checkinTextColor ??
                          "#103A3A";
                        const rewardColor =
                          activeProgram?.checkinDesigns?.checkinRewardColor ??
                          "#008852";
                        const fontFamily =
                          activeProgram?.checkinDesigns?.checkinFontType ===
                          "arial"
                            ? "Arial"
                            : activeProgram?.checkinDesigns?.checkinFontType ===
                                "helvetica"
                              ? "Helvetica"
                              : "Quicksand";

                        const checkinIcon =
                          activeProgram?.checkinDesigns?.checkinIcon ?? "";
                        const DEFAULT_CHECKIN_ICON =
                          "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/subway_inactive_profile_icon.svg";
                        const iconPath = checkinIcon.startsWith("http")
                          ? checkinIcon
                          : DEFAULT_CHECKIN_ICON;

                        const prize =
                          activeProgram?.checkinSettings?.checkinPrizeSettings
                            ?.prizes?.[idx];
                        const pointsDisplay = prize
                          ? `+${prize.points}pt`
                          : day.points;

                        return (
                          <div
                            key={idx}
                            className="flex flex-col items-center gap-1.5 flex-1 min-w-0"
                            style={{ fontFamily }}
                          >
                            <div
                              className="px-2 py-0.5 rounded-full text-xs font-normal whitespace-nowrap"
                              style={{
                                backgroundColor: isChecked
                                  ? rewardColor
                                  : "#E5E7EB",
                                color: isChecked ? "#FFFFFF" : "#9CA3AF",
                                borderColor: isChecked
                                  ? rewardColor
                                  : "#E5E7EB",
                              }}
                            >
                              {pointsDisplay}
                            </div>

                            <div
                              className="w-8 h-8 rounded-full flex items-center justify-center transition-all overflow-hidden"
                              style={{
                                backgroundColor: isChecked
                                  ? "#FCD34D"
                                  : "#F3F4F6",
                                borderColor: isChecked
                                  ? rewardColor
                                  : "#E5E7EB",
                              }}
                            >
                              <img
                                src={iconPath}
                                alt="Check-in icon"
                                className={cn(
                                  "w-full h-full object-contain transition",
                                  isChecked
                                    ? "opacity-100"
                                    : "opacity-30 grayscale",
                                )}
                              />
                            </div>

                            <span
                              className="text-[10px] font-medium whitespace-nowrap"
                              style={{
                                color: isChecked
                                  ? isLastDay
                                    ? "#F5C518"
                                    : textColor
                                  : "#9CA3AF",
                              }}
                            >
                              {translate("Day")} {day.day}
                            </span>
                          </div>
                        );
                      })}
                    </div>
                  </div>

                  {/* Button section - uses section2Color continues here */}
                  <div
                    className="px-4 pb-4 pt-2"
                    style={{
                      backgroundColor:
                        activeProgram?.checkinDesigns?.checkinWheelColor
                          ?.section2,
                    }}
                  >
                    <Button
                      key={hasCheckedIn ? "checked" : "not-checked"}
                      variant="default"
                      onClick={handleCheckIn}
                      disabled={hasCheckedIn || isCheckinLoading}
                      className={cn(
                        "w-full rounded-full text-sm py-2 h-auto font-semibold transition-all border-0",
                        hasCheckedIn
                          ? "bg-gray-200 text-gray-500 cursor-not-allowed"
                          : isCheckinLoading
                            ? "bg-gray-300 text-gray-400 cursor-wait"
                            : "text-white hover:opacity-90",
                      )}
                      style={
                        !hasCheckedIn && !isCheckinLoading
                          ? {
                              backgroundColor:
                                activeProgram?.checkinDesigns
                                  ?.checkinButtonColor ?? "#f2b700",
                            }
                          : undefined
                      }
                    >
                      {isCheckinLoading
                        ? translate("Loading")
                        : hasCheckedIn
                          ? translate("CheckedIn")
                          : translate("CheckIn")}
                    </Button>
                  </div>
                </div>

                {showStampCard && (
                  <div
                    onClick={() => {
                      const slider = scrollContainerRef.current;
                      if (!slider?.dataset.wasDragging) {
                        setIsFreeCookiesOpen(true);
                      }
                      if (slider) slider.dataset.wasDragging = "";
                    }}
                    className="bg-primary border border-primary-foreground/10 rounded-3xl overflow-hidden shadow-sm w-full max-w-80 flex-shrink-0 snap-start cursor-pointer active:scale-[0.98] transition-transform"
                  >
                    <div className="p-4">
                      <h4 className="text-primary-foreground font-bold text-base mb-1">
                        {activeStampProgram.programName}
                      </h4>
                      <p className="text-primary-foreground/50 text-xs mb-8">
                        {activeStampProgram.programDescription ||
                          `Collect ${stampsNeeded} stamps to redeem`}
                      </p>
                      <div className="flex justify-between items-center mb-3">
                        {Array.from({ length: stampsNeeded }).map((_, idx) => {
                          const isCollected = idx < stampsCollected;
                          const defaultIcon =
                            stampIcon || theme?.data?.pointIcon;
                          const collectedIcon =
                            activeStampProgram?.stampDesigns
                              ?.collectedStampIconURL || defaultIcon;
                          const pendingIcon =
                            activeStampProgram?.stampDesigns
                              ?.pendingStampIconURL || defaultIcon;

                          return (
                            <div
                              key={idx}
                              className="flex flex-col items-center"
                            >
                              <img
                                src={isCollected ? collectedIcon : pendingIcon}
                                alt="Stamp"
                                className={cn(
                                  "w-12 h-12",
                                  isCollected
                                    ? "opacity-100"
                                    : "opacity-30 grayscale",
                                )}
                              />
                            </div>
                          );
                        })}
                      </div>
                      <div className="flex justify-between items-center">
                        <span className="text-primary-foreground font-semibold text-sm">
                          {stampsCollected}/{stampsNeeded} stamps
                        </span>
                        {activeStampProgram?.stampSetting?.endDate && (
                          <div className="flex items-center gap-1">
                            <Timer size={12} className="text-red-500" />
                            <span className="text-red-500 text-xs font-bold">
                              Ends{" "}
                              {formatDate(
                                activeStampProgram.stampSetting.endDate,
                              )}
                            </span>
                          </div>
                        )}
                      </div>
                      <div className="mt-3">
                        <div className="h-1.5 w-full bg-tertiary/20 rounded-full overflow-hidden">
                          <div
                            className="h-full rounded-full bg-gradient-to-r from-[#76D72F] to-tertiary"
                            style={{
                              width: `${Math.min((stampsCollected / stampsNeeded) * 100, 100)}%`,
                            }}
                          />
                        </div>
                      </div>
                    </div>
                  </div>
                )}
              </div>
            ) : (
              <div className="bg-primary border border-primary-foreground/10 rounded-3xl overflow-hidden shadow-sm w-full flex flex-col">
                <div className="p-4 flex-1">
                  <h4 className="text-primary-foreground font-bold text-base mb-1">
                    {activeProgram?.programName ?? translate("DailyCheckIn")}
                  </h4>
                  <div className="flex items-center justify-between gap-2 mb-4">
                    <p className="text-primary-foreground/50 text-xs">
                      {activeProgram?.programDescription ??
                        translate("DailyCheckInDesc")}
                    </p>
                    {activeProgram?.checkinSettings
                      ?.checkinTermAndConditions && (
                      <button
                        type="button"
                        onClick={() => setIsCheckinTermsOpen(true)}
                        className="underline underline-offset-2 whitespace-nowrap cursor-pointer text-primary-foreground"
                      >
                        T&C
                      </button>
                    )}
                  </div>
                  <div className="flex justify-between items-end gap-3">
                    {checkInDays.map((day, idx) => {
                      const isLastDay = idx === checkInDays.length - 1;
                      const isChecked = day.collected;

                      const section1Color =
                        activeProgram?.checkinDesigns?.checkinWheelColor
                          ?.section1 ?? "#CF9F60";
                      const section2Color =
                        activeProgram?.checkinDesigns?.checkinWheelColor
                          ?.section2 ?? "#FFFFFF";
                      const textColor =
                        activeProgram?.checkinDesigns?.checkinTextColor ??
                        "#103A3A";
                      const rewardColor =
                        activeProgram?.checkinDesigns?.checkinRewardColor ??
                        "#F6F6F6";
                      const fontFamily =
                        activeProgram?.checkinDesigns?.checkinFontType ===
                        "arial"
                          ? "Arial"
                          : activeProgram?.checkinDesigns?.checkinFontType ===
                              "helvetica"
                            ? "Helvetica"
                            : "Quicksand";

                      const checkinIcon =
                        activeProgram?.checkinDesigns?.checkinIcon ?? "";
                      const DEFAULT_CHECKIN_ICON =
                        "https://storage.googleapis.com/emp-public/SUBWAY/emp_theme/subway_inactive_profile_icon.svg";

                      const iconPath = checkinIcon.startsWith("http")
                        ? checkinIcon
                        : DEFAULT_CHECKIN_ICON;

                      return (
                        <div
                          key={idx}
                          className="flex flex-col items-center gap-1.5 flex-1 min-w-0"
                          style={{ fontFamily }}
                        >
                          <div
                            className="px-2 py-0.5 rounded-full text-xs font-normal whitespace-nowrap border"
                            style={{
                              backgroundColor: isChecked
                                ? rewardColor
                                : "#E5E7EB",
                              color: isChecked ? "#FFFFFF" : "#9CA3AF",
                              borderColor: isChecked ? rewardColor : "#E5E7EB",
                            }}
                          >
                            {day.points}
                          </div>

                          <div
                            className={`w-8 h-8 rounded-full flex items-center justify-center border-1 transition-all overflow-hidden ${
                              isChecked ? "border-gray-300" : "border-gray-300"
                            }`}
                            style={{
                              backgroundColor: isChecked
                                ? "#FCD34D"
                                : section2Color,
                            }}
                          >
                            <img
                              src={iconPath}
                              alt="Check-in icon"
                              className={`w-full h-full object-contain transition ${
                                isChecked
                                  ? "opacity-100"
                                  : "opacity-40 grayscale"
                              }`}
                            />
                          </div>

                          <span
                            className="text-[10px] font-medium whitespace-nowrap"
                            style={{
                              color: isChecked
                                ? isLastDay
                                  ? "#F5C518"
                                  : textColor
                                : "#9CA3AF",
                            }}
                          >
                            {translate("Day")} {day.day}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                </div>

                <div className="px-4 pb-4">
                  <Button
                    key={hasCheckedIn ? "checked" : "not-checked"}
                    variant="default"
                    onClick={handleCheckIn}
                    disabled={hasCheckedIn || isCheckinLoading}
                    className={cn(
                      "w-full rounded-full text-sm py-2 h-auto font-semibold transition-all border-0",
                      hasCheckedIn
                        ? "bg-gray-200 text-gray-500"
                        : isDailyCheckinLoading
                          ? "bg-gray-300 text-gray-400"
                          : "text-white",
                    )}
                    style={
                      !hasCheckedIn && !isDailyCheckinLoading
                        ? {
                            backgroundColor:
                              activeProgram?.checkinDesigns?.checkinButtonColor,
                          }
                        : undefined
                    }
                  >
                    {isCheckinLoading
                      ? translate("Loading")
                      : hasCheckedIn
                        ? translate("CheckedIn")
                        : translate("CheckIn")}
                  </Button>
                </div>
              </div>
            )}
          </div>

          <MissionSheet
            isOpen={isFreeCookiesOpen}
            onClose={() => setIsFreeCookiesOpen(false)}
            stampsCollected={stampsCollected}
            totalStampsNeeded={stampsNeeded}
            daysLeft={0}
            stampProgram={activeStampProgram}
          />

          <div className="px-4 mt-6">
            <nav className="flex p-1 w-full justify-center items-center mx-auto font-bold tracking-normal leading-6 text-center bg-primary h-[50px] rounded-full text-sm">
              {(["vouchers", "rewards", "history"] as const).map((tabName) => (
                <Button
                  variant={"link"}
                  key={tabName}
                  className={cn(
                    "overflow-hidden flex-1 shrink gap-1.5 self-stretch px-5 py-1 h-full whitespace-nowrap rounded-full transition-all duration-300",
                    tabName === activeTab
                      ? "bg-tertiary border border-solid border-tertiary text-primary shadow-sm"
                      : "text-tertiary hover:text-gray-600 hover:bg-tertiary/10",
                  )}
                  onClick={() => handleTabChange(tabName)}
                >
                  {tabName === "vouchers" && translate("MyVoucher")}
                  {tabName === "rewards" && translate("Rewards")}
                  {tabName === "history" && translate("History")}{" "}
                </Button>
              ))}
            </nav>
          </div>

          <div className="px-4 mt-6 mb-8 overflow-hidden">
            <AnimatePresence mode="wait">
              <motion.div
                key={activeTab}
                initial={{ opacity: 0, x: 50 }}
                animate={{ opacity: 1, x: 0 }}
                exit={{ opacity: 0, x: -50 }}
                transition={{ duration: 0.3 }}
              >
                {activeTab === "vouchers" && (
                  <div className="flex flex-col w-full">
                    {tabContent.vouchers}
                  </div>
                )}
                {activeTab === "rewards" && (
                  <div className="flex flex-col w-full">
                    {tabContent.rewards}
                  </div>
                )}
                {activeTab === "history" && (
                  <div className="flex flex-col w-full">
                    {tabContent.history}
                  </div>
                )}
              </motion.div>
            </AnimatePresence>
          </div>
        </div>
        <div className="fixed bottom-0 left-0 right-0 max-w-md mx-auto z-50">
          <SubNavBar activePage="Rewards" />
        </div>
        <div className="h-10" />
      </div>

      <PointsHistorySheet
        isOpen={isPointsHistoryOpen}
        onClose={() => setIsPointsHistoryOpen(false)}
      />
      <MembershipPrivilegeSheet
        isOpen={isPrivilegesOpen}
        onClose={() => setIsPrivilegesOpen(false)}
      />
      <CheckinTermsSheet
        isOpen={isCheckinTermsOpen}
        onClose={() => setIsCheckinTermsOpen(false)}
        terms={activeProgram?.checkinSettings?.checkinTermAndConditions ?? ""}
      />
      <EatInOrToGo
        isOpen={isOrderTypeSheetOpen}
        onClose={() => {
          setIsOrderTypeSheetOpen(false);
          setPendingVoucher(null);
        }}
        onSelect={(selectedOrderType) => {
          const voucher = pendingVoucher;
          setIsOrderTypeSheetOpen(false);
          if (!voucher) return;
          continueVoucherFlow(voucher, selectedOrderType);
        }}
      />
      <OutletSheet
        isOpen={isOutletSheetOpen}
        onClose={() => {
          setIsOutletSheetOpen(false);
          setPendingVoucher(null);
        }}
        propOrderType={pendingOrderType || orderType || "to-go"}
        onSelectOutlet={(outlet) => {
          const voucher = pendingVoucher;
          if (!voucher) return;
          openVoucherFlow(
            voucher,
            pendingOrderType || orderType || "to-go",
            outlet.id ?? "",
          );
        }}
      />
    </>
  );
}

"use client";

import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useRouter } from "next/navigation";
import Cookies from "js-cookie";
import { api } from "@/trpc/react";
import { useTheme } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";
import { useEffect, useState } from "react";

type Reward = {
  rewardId: string;
  rewardName: string;
};

export default function PaymentSuccessPage() {
  const router = useRouter();
  const { translate } = useTranslation();
  const account = Cookies.get("accountId");
  const theme = useTheme();
  const [rewards, setRewards] = useState<Reward[]>([]);

  const { data: surveyRewardsDetails } =
    api.loyalty.getLoyaltyPointsRate.useQuery(
      {
        configId: "SURVEY",
        brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      },
      {
        // Only enable the query when account is not null
        enabled: !!account,
      },
    );

  useEffect(() => {
    const stored = sessionStorage.getItem("submittedRewards");
    if (!stored) return;
    try {
      const parsed = JSON.parse(stored) as Reward[];
      setRewards(parsed);
    } catch {
      // ignore malformed JSON
    } finally {
      sessionStorage.removeItem("submittedRewards");
    }
  }, []);

  // const ratingRewardsData = [
  //   {
  //     icon: theme.data?.selectVoucherIcon ?? "/images/ProfileE-voucher.svg",
  //     label: "20% Discount Voucher",
  //   },
  // ];

  function NewMemberRewardsItem({
    icon,
    label,
  }: {
    icon: string;
    label: string;
  }) {
    return (
      <div className="flex flex-row items-center justify-center gap-2 pt-2 pb-8">
        <img src={icon} alt="icon" className="object-contain" />
        <p className="label-font-bold">{label}</p>
      </div>
    );
  }

  return (
    <div className="flex flex-col mx-auto w-full min-h-screen max-w-md overflow-hidden">
      {/* Main Content */}
      <div className="flex flex-col items-center justify-center px-6 text-center pt-40">
        <h1 className="header2">{translate("ThanksForRating")}</h1>
        <p className="text-base text-primary-foreground pt-4 pb-8">
          {translate("YourFeedbackSubway")}
        </p>

        <div className="w-full h-[1px] bg-secondary" />

        {rewards.length > 0 && (
          <div className="flex flex-col items-center justify-center">
            <h1 className="header py-8">{translate("YourSubwayRewards")}</h1>
            <div>
              {rewards.map((reward) => (
                <NewMemberRewardsItem
                  key={reward.rewardId}
                  icon={
                    theme.data?.selectVoucherIcon ??
                    "/images/ProfileE-voucher.svg"
                  }
                  label={reward.rewardName}
                />
              ))}
            </div>
          </div>
        )}
        <Button
          variant="default"
          size={"normal"}
          onClick={() => router.replace("/rewards")}
        >
          OK
        </Button>
      </div>
    </div>
  );
}

// app/home/welcome_aboard/page.tsx
"use client";

import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useTheme } from "@/app/context/ThemeContext";
import { api } from "@/trpc/react";
import LoadingAnimation from "@/components/loadingAnimation";
import { useSearchParams } from "next/navigation";

export default function WelcomeAboard() {
  const router = useRouter();
  const theme = useTheme();
  const { translate } = useTranslation();
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

  const searchParams = useSearchParams();
  const isReferral = searchParams.get("isReferral");

  const { data: referralDetails, isLoading } =
    api.loyalty.getReferralProgram.useQuery(
      {
        brand: storeBrand,
      },
      {
        // Only enable the query when account is not null
        enabled: !!storeBrand,
      },
    );

  const rewardPoint = `${
    referralDetails?.referralConfig.referee.rewardPoints?.toString() ?? "0"
  } Reward Point`;
  const rewardVouchers =
    referralDetails?.referralConfig.referee.rewardVouchers ?? [];
  const pointImage = theme.data?.pointIcon ?? "/images/ProfileE-voucher.svg";
  const rewardImage = theme.data?.selectVoucherIcon ?? "/images/WelcomeAboard.svg";

  function NewMemberRewardsItem({
    icon,
    label,
  }: {
    icon: string;
    label: string;
  }) {
    return (
      <div className="flex flex-row items-center justify-center py-2">
        <img src={icon} alt="icon" className="object-contain" />
        <p className="text-primary-foreground text-base font-bold mx-3">
          {label}
        </p>
      </div>
    );
  }

  const handleContinue = () => {
    const redirectPage = sessionStorage.getItem("redirectPage");
    if (redirectPage) {
      sessionStorage.removeItem("redirectPage");
      router.replace(`/checkout`);
    } else {
      router.push("/home");
    }
  };

  return (
    <>
      {isLoading && <LoadingAnimation />}
      <div className="flex flex-col mx-auto w-full h-screen bg-primary max-w-md overflow-hidden">
        <div className="flex flex-col text-primary bg-primary text-center">
          <img
            src={theme.data?.rewardsImage ?? "/images/WelcomeAboard.svg"}
            alt="Complete Profile"
            className="object-contain w-full h-full"
          />
          <div className="px-6">
            <div className="flex flex-col">
              <h1 className="header pt-6">{translate("WelcomeAboard")}</h1>
              <p className="subtitle py-6">
                {translate("EnjoyExclusiveRewards")}
              </p>
            </div>

            {referralDetails?.referralConfig && isReferral === "true" && (
              <>
                <div className="w-full h-[1px] bg-secondary" />

                <div className="flex flex-col items-center justify-center gap-3">
                  <h1 className="header1 pt-8 pb-4">
                    {translate("YourSubwayRewards")}
                  </h1>
                  <div>
                    <NewMemberRewardsItem
                      icon={pointImage}
                      label={rewardPoint}
                    />

                    {rewardVouchers.map((voucher) => (
                      <NewMemberRewardsItem
                        key={voucher.voucherId}
                        icon={rewardImage}
                        label={voucher.voucherName}
                      />
                    ))}
                  </div>
                </div>
              </>
            )}
            <Button
              variant="default"
              size={"normal"}
              className="h-16 mt-3"
              onClick={() => handleContinue()}
            >
              {translate("OrderNow")}
            </Button>
          </div>
        </div>
      </div>
    </>
  );
}

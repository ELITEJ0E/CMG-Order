"use client";

import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useRouter } from "next/navigation";
import Cookies from "js-cookie";
import { api } from "@/trpc/react";
import { useTheme } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";

export default function PaymentSuccessPage() {
  const router = useRouter();
  const { translate } = useTranslation();
  const account = Cookies.get("accountId");
  const theme = useTheme();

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

  // const ratingRewardsData = [
  //   {
  //     icon: theme.data?.navInactiveProfileIcon ?? "/images/Profile.svg",
  //     label: "Free SUBWAY Cookie",
  //   },
  // ];

  // function NewMemberRewardsItem({
  //   icon,
  //   label,
  // }: {
  //   icon: string;
  //   label: string;
  // }) {
  //   return (
  //     <div className="flex flex-row items-center justify-center py-2">
  //       <img src={icon} alt="icon" className="object-contain" />
  //       <p className="text-primary-foreground text-base font-bold mx-3">
  //         {label}
  //       </p>
  //     </div>
  //   );
  // }

  return (
    <div className="flex flex-col mx-auto w-full h-screen bg-primary max-w-md overflow-hidden">
      {/* Main Content */}
      <div className="flex flex-col items-center justify-center mt-10 gap-5">
        <div className="rounded-full flex items-center justify-center">
          <div className="relative">
            <img
              src="/images/RateLogo.svg"
              alt="confirmation"
              className="w-full h-full"
            />
          </div>
        </div>
        <div className="flex flex-col items-center justify-center">
          <h1 className="font-bold text-3xl text-primary-foreground">
            {translate("ThanksForRating")}
          </h1>
          <p className="text-base mt-4 text-primary-foreground text-center">
            {translate("YourFeedbackSubway")}
          </p>
        </div>

        {/* <div className="w-[70%] h-[1px] bg-secondary my-4 mx-auto" /> */}

        {/* <div className="flex flex-col items-center justify-center gap-3">
          <h1 className="font-bold text-2xl text-primary-foreground">
            {translate("YourSubwayRewards")}
          </h1>
          <div>
            {ratingRewardsData.map((reward, index) => (
              <NewMemberRewardsItem
                key={index}
                icon={reward.icon}
                label={reward.label}
              />
            ))}
          </div>
        </div> */}
      </div>
      <div className="p-6 mb-6 w-full">
        <Button
          variant="default"
          className="w-full h-14 rounded-full mb-4 text-lg font-bold py-4 font-primary"
          onClick={() => router.push("/home")}
        >
          OK
        </Button>
      </div>
    </div>
  );
}

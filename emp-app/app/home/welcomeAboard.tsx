import React from "react";
import { InfoIcon } from "lucide-react";
import {
  Sheet,
  SheetContent,
  SheetFooter,
  SheetClose,
} from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";

type LoyaltyTierItem = {
  id: string;
  configID: string;
  configName: string;
  configBrandName: string;
  configDescription: string;
  configCollectAmount: number;
  configRedeemAmount: number;
  configConversionRate: number;
  activeDate: string;
  endDate: string;
  tierGoal: number;
  expiryDays: number;
  config_type: string;
  configBenefits: string[];
  configUpgrade: number;
};

export function NewMemberRewardsItem({
  icon,
  label,
}: {
  icon: string;
  label: string;
}) {
  return (
    <div className="flex flex-row items-center justify-between py-2">
      <p className="text-primary text-sm font-medium mx-3">{label}</p>
      <img src={icon} alt="icon" className="w-8 h-8 object-contain" />
    </div>
  );
}

export function WelcomeAboard({
  isOpen,
  onClose,
  voucherName,
}: {
  isOpen: boolean;
  onClose: () => void;
  voucherName?: string;
}) {
  // const { data: referralCodeDetails } = api.loyalty.getLoyaltyTier.useQuery({
  //   rateTier: "REFERRAL_CODE",
  //   brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  // });

  const newMemberRewardsData = [
    // {
    //   icon: "/images/ProfilePointReward.svg",
    //   label: `${referralCodeDetails?.configTierDetails.configCollectAmount} points Reward`,
    // },
    {
      icon: "/images/ProfileE-voucher.svg",
      label: `${voucherName}`,
    },

    // {
    //   icon: "/images/ProfileBirthdayTreats.svg",
    //   label: "Birthday Treats",
    // },
    // {
    //   icon: "/images/ProfileBadge.svg",
    //   label: "Exclusive invites to special events & product launches",
    // },
  ];
  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        className="bg-white text-primary overflow-auto max-w-md mx-auto rounded-t-3xl h-[90vh]"
        side={"bottom"}
        style={{ scrollbarWidth: "none" }}
      >
        <div className="flex flex-col divide-y-[1px] divide-gray-200 gap-7">
          <div>
            <img
              src="/images/WelcomeAboard.svg"
              alt="Complete Profile"
              className="items-center justify-center object-contain p-2 mx-auto"
            />
            <div className="flex flex-col items-center justify-center">
              <h1 className="font-bold text-xl">Welcome Aboard!</h1>
              <p className="text-md mt-2">
                Thanks for joining us through Referral
              </p>
              <p className="text-md">Program. As a special welcome, we ve</p>
              <p className="text-md">added 100 welcome bonue points to your</p>
              <p className="text-md">
                account! Enjoy our exclusive vouchers with
              </p>
              <p className="text-md">your first purchase!</p>
            </div>
          </div>
          <div className="flex flex-col items-center justify-center pt-5">
            <h1 className="font-bold text-md">Referee rewards!</h1>
            <div>
              {newMemberRewardsData.map((reward, index) => (
                <NewMemberRewardsItem
                  key={index}
                  icon={reward.icon}
                  label={reward.label}
                />
              ))}
            </div>
          </div>
        </div>
        <SheetFooter>
          <SheetClose asChild>
            <Button
              variant={"secondary"}
              className="w-full rounded-full mt-9 mx-auto py-3"
            >
              Explore Rewards
            </Button>
          </SheetClose>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

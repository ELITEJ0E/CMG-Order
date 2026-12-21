"use client";

import React, { useState, useEffect } from "react";
import { Button } from "@/components/ui/button";
import Image from "next/image";
import {
  Sheet,
  SheetContent,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { toast } from "sonner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import ErrorPage from "@/components/layout/ErrorPage";
import { useRouter } from "next/navigation";

export default function ReferralProgram() {
  const [open, setOpen] = useState(false);
  const [referralCode, setReferralCode] = useState("");
  const [referralLink, setReferralLink] = useState("");
  const account = Cookies.get("accountId") ?? "";
  const { translate } = useTranslation();
  const router = useRouter();

  // Keep getLoyaltyAcc as a query
  const { data: accData, isLoading: isLoadingAcc } =
    api.loyalty.getLoyaltyAcc.useQuery({
      accID: account,
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });

  // Convert getReferralCode to mutation
  const { mutateAsync: getReferralCode } =
    api.loyalty.getReferralCode.useMutation();

  const { data: referralDetails } = api.loyalty.getReferralProgram.useQuery(
    {
      brand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    },
    {
      // Only enable the query when account is not null
      enabled: !!account,
    },
  );

  const referralSteps = [
    {
      number: 1,
      image: "/images/ReferralStep1.svg",
      title: translate("ClickOnReferNow"),
      description: translate("ShareUniqueLink"),
    },
    // Conditionally add step 2 based on rulesId
    ...(referralDetails?.referralConfig.referrer.ruleTypes[0].rulesId.includes(
      "On Sign Up",
    )
      ? [
          {
            number: 2,
            image: "/images/ReferralStep2.svg",
            title: translate("YourFriendCompleteRegistration"),
            description: translate("YouWillGetPointsAsReward").replace(
              "{rewardPoints}",
              referralDetails?.referralConfig.referrer.rewardPoints.toString(),
            ),
          },
        ]
      : referralDetails?.referralConfig.referrer.ruleTypes[0].rulesId.includes(
            "On First Purchase",
          )
        ? [
            {
              number: 2,
              image: "/images/ReferralStep2.svg",
              title: translate("GetPointsReward").replace(
                "{rewardPoints}",
                referralDetails?.referralConfig.referrer.rewardPoints.toString(),
              ),
              description: translate("OncePurchaseGetPoints").replace(
                "{rewardPoints}",
                referralDetails?.referralConfig.referrer.rewardPoints.toString(),
              ),
            },
          ]
        : []),
  ];

  useEffect(() => {
    const fetchReferralCode = async () => {
      if (accData?.account?.acc_refcode) {
        setReferralCode(accData.account.acc_refcode);
        setReferralLink(
          `${process.env.NEXT_PUBLIC_EMP_REF_URL}/signup?ref=${accData.account.acc_refcode}&accID=${account}`,
        );
      } else if (accData) {
        // Only fetch referral code if we have accData but no acc_refcode
        try {
          const loyaltyData = await getReferralCode({
            accID: account,
            brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
          });
          if (loyaltyData?.referralCode) {
            setReferralCode(loyaltyData.referralCode);
            setReferralLink(
              `${process.env.NEXT_PUBLIC_EMP_REF_URL}/signup?ref=${loyaltyData.referralCode}&accID=${account}`,
            );
          }
        } catch (error) {
          toast.error(translate("ReferralCodeFetchFailed"));
          console.error("Error fetching referral code:", error);
        }
      }
    };

    fetchReferralCode();
  }, [accData, account, getReferralCode]);

  // Share options with dynamic WhatsApp share
  const shareOptions = [
    // {
    //   name: "Facebook",
    //   icon: "/images/Facebook.svg",
    //   shareAction: () => {
    //     toast.error("Facebook sharing not implemented");
    //   },
    // },
    // {
    //   name: "Messenger",
    //   icon: "/images/Messenger.svg",
    //   shareAction: () => {
    //     toast.error("Messenger sharing not implemented");
    //   },
    // },
    {
      name: "Whatsapp",
      icon: "/images/whatsapp.svg",
      shareAction: () => {
        if (!referralCode || !referralLink) {
          toast.error(translate("ReferralInfoUnavailable"));
          return;
        }

        const message = translate("ReferralMessage")
          .replace("{referralCode}", referralCode)
          .replace("{referralLink}", referralLink)
          .replace(
            "{rewardPoints}",
            referralDetails?.referralConfig.referrer.rewardPoints.toString() ??
              "",
          );

        // Encode the message for WhatsApp share URL
        const encodedMessage = encodeURIComponent(message);

        // Open WhatsApp with pre-filled message
        window.open(`https://wa.me/?text=${encodedMessage}`, "_blank");
      },
    },
    // {
    //   name: "Wechat",
    //   icon: "/images/Wechat.svg",
    //   shareAction: () => {
    //     toast.error("Wechat sharing not implemented");
    //   },
    // },
  ];

  if (!referralDetails) {
    return (
      <div className="flex items-center justify-center min-h-screen">
        <div className="text-red-500">
          <ErrorPage
            type={"something-went-wrong"}
            onRetry={() => router.refresh()}
          />
        </div>
      </div>
    );
  }

  return (
    <div className="max-w-md mx-auto bg-white min-h-screen">
      <NavbarHeader title={"Invite Friend"} />
      <div className="flex flex-col justify-center items-center gap-6 p-8">
        <Image
          src="/images/ReferFriends.svg"
          alt="Referral Illustration"
          width={300}
          height={300}
          className="w-9/12 object-contain"
        />

        <div className="flex flex-col items-center text-center mb-4">
          <h1 className="font-bold text-3xl text-primary">
            {translate("ReferAFriend")}
          </h1>
          <p className="text-lg text-primary mt-2">
            {translate("ReferralDescription").replace(
              "{referrerPoints}",
              referralDetails?.referralConfig.referrer.rewardPoints.toString() ??
                "",
            )}
          </p>
        </div>

        <div className="flex flex-col gap-6">
          {referralSteps.map((step) => (
            <div key={step.number} className="flex gap-4">
              <div className="flex-shrink-0 size-9 flex items-center justify-center">
                <Image
                  src={step.image}
                  alt={`Step ${step.number}`}
                  width={38}
                  height={38}
                  className="w-full h-full object-contain"
                />
              </div>
              <div className="flex flex-col">
                <h3 className="font-medium text-primary">{step.title}</h3>
                <p className="text-sm font-normal text-primary">
                  {step.description}
                </p>
              </div>
            </div>
          ))}
        </div>

        <div className="space-y-6 border-t border-gray-200 pt-6">
          {/* <div className="flex items-center justify-between px-3 gap-3">
            <span className="text-primary">
              {translate("PointRewardUponCompletion")}
            </span>
            <span className="text-tertiary-foreground font-medium">+100</span>
          </div> */}

          {referralDetails?.referralConfig.referrer.ruleTypes[0].rulesId.includes(
            "On First Purchase",
          ) ? (
            <div className="flex items-center justify-between px-3 gap-3">
              <span className="text-primary">
                {translate("PointRewardPurchaseCondition")}
              </span>
              <span className="text-tertiary-foreground font-medium">
                +{referralDetails?.referralConfig.referrer.rewardPoints}
              </span>
            </div>
          ) : (
            <div className="flex items-center justify-between px-3 gap-3">
              <span className="text-primary">
                {translate("PointRewardSignUpCondition")}
              </span>
              <span className="text-tertiary-foreground font-medium">
                +{referralDetails?.referralConfig.referrer.rewardPoints}
              </span>
            </div>
          )}
        </div>

        <Sheet open={open} onOpenChange={setOpen}>
          <SheetTrigger asChild>
            <Button
              variant={"secondary"}
              className="w-full rounded-full text-lg font-medium py-6 mt-3"
              disabled={isLoadingAcc}
            >
              {isLoadingAcc ? translate("Loading") : translate("ReferNow")}
            </Button>
          </SheetTrigger>
          <SheetContent
            side="bottom"
            className="h-48 bg-white rounded-t-[40px] max-w-md mx-auto"
          >
            <SheetTitle className="hidden">Share</SheetTitle>
            <div className="mt-10">
              <div className="flex flex-row justify-between px-4">
                {shareOptions.map((option) => (
                  <div
                    key={option.name}
                    className="flex flex-col items-center gap-2 cursor-pointer"
                    onClick={() => {
                      if (referralCode) {
                        option.shareAction(); // only run if condition is met
                      } else {
                        toast.error(
                          "Referral Code is not available for this account.",
                        );
                      }
                    }}
                  >
                    <div className="w-12 h-12 rounded-full flex items-center justify-center">
                      <Image
                        src={option.icon}
                        alt={option.name}
                        width={24}
                        height={24}
                        className="size-8"
                      />
                    </div>
                    <span className="text-sm text-primary">{option.name}</span>
                  </div>
                ))}
              </div>
            </div>
          </SheetContent>
        </Sheet>
      </div>
    </div>
  );
}

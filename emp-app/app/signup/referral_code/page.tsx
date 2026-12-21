"use client";
import { useState, useEffect } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useSearchParams, useRouter } from "next/navigation";
import { toast } from "sonner";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { useTheme } from "@/app/context/ThemeContext";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export default function Page() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const [referralCode, setReferralCode] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const accountId = Cookies.get("accountId");
  const theme = useTheme();
  const { translate } = useTranslation();
  const refStored = sessionStorage.getItem("ref_params");
  const { refCode, referrerAccountId } = refStored ? JSON.parse(refStored) : {};

  const redirectAfterSignup = (isReferral = false) => {
    const redirectPage = sessionStorage.getItem("redirectPage");

    if (redirectPage === "checkout") {
      sessionStorage.removeItem("redirectPage");
      router.replace("/checkout");
    } else {
      router.replace(
        isReferral ? "/home/welcome_aboard?isReferral=true" : "/home",
      );
    }
  };

  // Mutation for verifying referral code
  const { mutateAsync: verifyRefCode } = api.loyalty.refCodeVerify.useMutation({
    onSuccess: async (data) => {
      if (data.verified) {
        try {
          // Only fetch referral code data after successful verification
          toast.success("Referral code applied successfully");
          sessionStorage.removeItem("ref_params");
          redirectAfterSignup(true);
        } catch (error) {
          console.error("Failed to fetch loyalty data:", error);
          toast.error("Invalid referral code");
        }
      } else {
        toast.error("Invalid referral code, Please try again");
        setIsSubmitting(false);
      }
    },
    onError: (error) => {
      toast.error("Invalid referral code");
      setIsSubmitting(false);
    },
  });

  useEffect(() => {
    setReferralCode(refCode);
  }, [refCode]);

  const handleApplyReferral = async () => {
    if (!referralCode) {
      toast.error("Please enter a referral code");
      setIsSubmitting(false);
      return;
    }

    if (!accountId) {
      toast.error("Account ID is missing");
      setIsSubmitting(false);
      return;
    }

    try {
      setIsSubmitting(true);
      await verifyRefCode({
        accountID: accountId ?? "",
        refCode: referralCode,
        brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      });
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleSkip = () => {
    toast.info("Skipping referral code");
    redirectAfterSignup();
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md overflow-y-auto">
      <div className="min-h-screen bg-primary">
        <div className="flex flex-col items-center">
          <div className="w-full h-full">
            <img
              src={theme.data?.rewardsImage ?? "/images/ReferralCode.svg"}
              alt="Illustration of person at desk"
              className="w-full h-full object-contain"
            />
          </div>

          <div className="text-center px-4">
            <h2 className="header py-4">{translate("FriendInviteYou")}</h2>

            <p className="subtitle py-2">
              {translate("EnterYourReferralCodeSpecialGift")}
            </p>

            <div className="py-4">
              <Input
                type="text"
                placeholder={translate("EnterReferralCode")}
                value={referralCode}
                onChange={(e) => setReferralCode(e.target.value)}
                className="w-full h-full rounded-lg border border-neutral-400 text-primary-foreground p-4"
                disabled={isSubmitting}
              />
            </div>

            <Button
              variant={"default"}
              size={"normal"}
              type="submit"
              onClick={handleApplyReferral}
              disabled={isSubmitting}
            >
              {isSubmitting ? translate("Verifying") : translate("Apply")}
            </Button>

            <button
              onClick={handleSkip}
              className="footer-underline-medium py-3"
              disabled={isSubmitting}
            >
              {translate("SkipDoNotHaveReferralCode")}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}

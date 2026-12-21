"use client";

import { useRouter } from "next/navigation";
import { Check, ChevronLeft, Copy } from "lucide-react";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { toast } from "sonner";
import { useEffect, useState } from "react";
import { useTheme } from "@/app/context/ThemeContext";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import Image from "next/image";
import {
  Sheet,
  SheetContent,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";

export default function ReferAFriendPage() {
  const [open, setOpen] = useState(false);
  const router = useRouter();
  const theme = useTheme();
  const account = Cookies.get("accountId");
  const storeBrand = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
  const [referralCode, setReferralCode] = useState("");
  const [referralLink, setReferralLink] = useState("");
  const [isCopied, setIsCopied] = useState(false);
  const { translate } = useTranslation();

  // Fetch referral code mutation
  const { mutate: getReferralCode } = api.loyalty.getReferralCode.useMutation({
    onSuccess: (data) => {
      setReferralCode(data.referralCode);
      setReferralLink(
        `${process.env.NEXT_PUBLIC_EMP_REF_URL}/signup?ref=${data.referralCode}&accID=${account}`,
      ); 
    },
    onError: () => {
      toast.error("Failed to get referral code");
    },
  });

  const { data: referralDetails } = api.loyalty.getReferralProgram.useQuery(
    {
      brand: storeBrand,
    },
    {
      // Only enable the query when account is not null
      enabled: !!account,
    },
  );

  useEffect(() => {
    if (account && storeBrand) {
      getReferralCode({ accID: account, brandId: storeBrand });
    }
  }, [account, storeBrand]);

  const referrerRewardPoint =
    referralDetails?.referralConfig.referrer.rewardPoints;
  const refereeRewardPoint =
    referralDetails?.referralConfig.referee.rewardPoints;

  const handleCopyCode = () => {
    if (!referralCode) {
      toast.error("No referral code available");
      return;
    }

    const copyWithFallback = async () => {
      if (navigator.clipboard?.writeText) {
        try {
          await navigator.clipboard.writeText(referralCode);
          return;
        } catch {
          // Fall back for insecure localhost/LAN contexts and mobile browsers.
        }
      }

      const textarea = document.createElement("textarea");
      textarea.value = referralCode;
      textarea.setAttribute("readonly", "");
      textarea.style.position = "fixed";
      textarea.style.opacity = "0";
      document.body.appendChild(textarea);
      textarea.select();
      textarea.setSelectionRange(0, textarea.value.length);

      const copied = document.execCommand("copy");
      textarea.remove();
      if (!copied) {
        throw new Error("Copy command failed");
      }
    };

    void copyWithFallback()
      .then(() => {
        setIsCopied(true);
        window.setTimeout(() => setIsCopied(false), 3000);
        toast.custom(
          () => (
            <div className="rounded-2xl shadow-lg overflow-hidden max-w-[300px] mx-auto bg-gradient-to-br from-tertiary via-tertiary to-tertiary-foreground border border-primary/40">
              <div className="p-4 flex items-center gap-3">
                <div className="w-8 h-8 bg-primary/20 rounded-full flex items-center justify-center flex-shrink-0">
                  <img
                    src={theme?.data?.pointIcon}
                    className="w-full h-full"
                    alt="Point Icon"
                  />
                </div>
                <div className="flex-1">
                  <p className="font-bold text-primary text-sm">
                    Referral code copied!
                  </p>
                  <p className="text-primary/80 text-xs">
                    Share{" "}
                    <span className="font-bold text-tertiary-foreground">
                      {referralCode}
                    </span>{" "}
                    with your friends!
                  </p>
                </div>
              </div>
            </div>
          ),
          {
            duration: 3000,
            position: "top-center",
            style: {
              background: "transparent",
              boxShadow: "none",
              padding: 0,
              margin: "0 auto",
              width: "100%",
              display: "flex",
              justifyContent: "center",
            },
          },
        );
      })
      .catch(() => {
        toast.error("Unable to copy referral code. Please copy it manually.");
      });
  };

  const handleReferNow = () => {
    if (!referralCode) {
      toast.error("No referral code available");
      return;
    }

    setOpen(true);
  };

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

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-[100dvh] min-h-0 bg-white relative overflow-hidden">
      <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain scrollbar-hide [-webkit-overflow-scrolling:touch]">
        <header className="top-0 z-10 relative">
          <button
            onClick={() => router.back()}
            className="absolute top-4 left-4 z-20 p-1 text-white"
          >
            <ChevronLeft size={24} />
          </button>

          <img
            src={theme.data?.rewardsImage ?? "/images/ReferralCode.svg"}
            alt="SUBWAY REWARDS"
            className="w-full h-full object-contain"
          />
        </header>

        <main className="flex-1 px-6 py-8">
          <h1 className="text-center text-2xl font-bold text-black mb-4">
            Refer a Friend
          </h1>
          <p className="text-center text-black font-medium text-base leading-snug mb-8">
            {`Share the experience, and earn ${referrerRewardPoint} points as a thank you for every referral.`}
          </p>

          <div className="flex items-center gap-2 mb-10">
            <div className="min-w-0 flex-1 bg-gray-50 rounded-full flex items-center justify-between px-4 py-3 sm:px-6 sm:py-4">
              <span className="min-w-0 truncate text-black font-bold text-base sm:text-xl tracking-wider">
                {referralCode || "Loading..."}
              </span>
              <button
                onClick={handleCopyCode}
                className="ml-3 shrink-0 text-black"
                aria-label={isCopied ? "Referral code copied" : "Copy referral code"}
              >
                {isCopied ? <Check size={20} className="text-[#008938]" /> : <Copy size={20} />}
              </button>
            </div>
            <button
              onClick={handleReferNow}
              className="shrink-0 self-stretch bg-[#F5C518] text-black font-bold text-base sm:text-xl px-4 sm:px-8 rounded-full active:scale-95 transition-transform"
            >
              Refer now
            </button>
          </div>

          <div className="space-y-8 relative">

            <div className="flex gap-4">
              <div className="w-8 h-8 rounded-full bg-[#008938] text-white flex items-center justify-center font-bold flex-shrink-0">
                1
              </div>
              <div>
                <h3 className="text-black font-bold text-base mb-1">
                  Click on "Refer Now"
                </h3>
                <p className="text-gray-600 text-sm">
                  Share your unique referral link with a friend.
                </p>
              </div>
            </div>

            <div className="flex gap-4">
              <div className="w-8 h-8 rounded-full bg-[#008938] text-white flex items-center justify-center font-bold flex-shrink-0">
                2
              </div>
              <div>
                <h3 className="text-black font-bold text-base mb-1">
                  Friends signed up & made their 1st purchase
                </h3>
              </div>
            </div>

            {referralDetails && (
              <>
                <div className="border-t border-primary-foreground/40 pt-6" />

                <div className="flex items-center gap-4">
                  <div className="w-8 h-8 rounded-full bg-tertiary flex items-center justify-center overflow-hidden relative">
                    <img
                      src={theme?.data?.pointIcon}
                      alt="Subway Logo"
                      className="w-full h-full"
                    />
                  </div>
                  <div className="flex-1">
                    <h3 className="text-black font-bold text-base leading-tight">
                      Points upon your friend's first purchase
                    </h3>
                  </div>
                  <span className="text-[#008938] font-bold text-2xl">
                    +{refereeRewardPoint}
                  </span>
                </div>
              </>
            )}
          </div>
        </main>
        <Sheet open={open} onOpenChange={setOpen}>
          <SheetContent
            side="bottom"
            className="h-48 bg-white rounded-t-[40px] max-w-md mx-auto"
          >
            <SheetTitle className="hidden text-primary-foreground">
              Share
            </SheetTitle>
            <div className="mt-10">
              <div className="flex flex-row justify-between px-4 text-primary-foreground">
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
                    <span className="text-sm text-primary-foreground">
                      {option.name}
                    </span>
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

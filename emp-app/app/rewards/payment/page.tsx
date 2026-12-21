"use client";

import React, { use, useEffect, useState } from "react";
import { ChevronLeft } from "lucide-react";
import { cn } from "@/lib/utils";
import { toast } from "sonner";
import { useRouter, useSearchParams } from "next/navigation";
import { api } from "@/trpc/react";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

interface PaymentOption {
  id: string;
  label: string;
  icon: string;
  index?: string;
}

export default function PaymentMethod() {
  const [selectedMethod, setSelectedMethod] = useState<string | null>(null);
  const router = useRouter();
  const searchParams = useSearchParams();
  const rewardId = searchParams.get("rewardId");
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();

  const { mutate, isPending } = api.post.redeemReward.useMutation({
    onSuccess: (data) => {
      if (data?.response === "OK") {
        const paymentURL = data?.data?.message?.paymentUrl;
        const returnUrl = data.data?.message?.returnUrl;
        console.log(paymentURL, returnUrl);
        console.log(data?.data?.message.status);

        if (data?.response === "OK") {
          const { paymentUrl, returnUrl, status } = data?.data?.message || {};

          if (status === "success") {
            toast.success(translate("RedemptionSuccessful"));
            router.push("/rewards");
          } else if (paymentUrl) {
            toast.message(translate("RedirectingToPayment"));

            window.location.href = paymentURL;
          } else if (returnUrl) {
            toast.message(translate("InsufficientWallet"));
            router.push(returnUrl);
          } else {
            toast.error(translate("RedemptionFailed"));
          }
        } else {
          toast.error(data?.error);
        }
      } else {
        toast.error(data?.error);
      }
    },
    onError: (error) => {
      console.log(error.message);
      toast.error(translate("RedemptionFailed"));
    },
  });

  const paymentOptions: PaymentOption[] = [
    // {
    //   id: "ewallet",
    //   label: "E-Wallet",
    //   icon: "/images/mk2_payment_ewallet_icon.svg?height=40&width=40",
    //   index: "EWALLET",
    // },
    // {
    //   id: "bank",
    //   label: "Touch 'n Go",
    //   icon: "/images/mk2_payment_tng_icon.svg?height=40&width=40",
    //   index: "TNG-EWALLET",
    // },
    // {
    //   id: "bank",
    //   label: "Boost",
    //   icon: "/images/mk2_payment_boost_icon.svg?height=40&width=40",
    //   index: "BOOST",
    // },
    // {
    //   id: "bank",
    //   label: "Fiuu Pay",
    //   icon: "/images/mk2_payment_fiuu_icon.svg?height=40&width=40",
    //   index: "FIUU",
    // },
  ];

  const handlePaymentSelection = (methodId: string, index?: string) => {
    if (!rewardId || !account) {
      toast.error(translate("RewardDetailsMissing"));
      return;
    }

    mutate({
      rewardId: rewardId,
      accountId: account,
      quantity: 1,
      storeId: "hq",
      brandId: "SUBWAY",
      // paymentMethod: methodId,
      index: index,
    });
  };

  return (
    <div className="flex flex-col mx-auto w-full max-w-md text-primary overflow-y-auto">
      <div className="min-h-screen bg-gray-50">
        {/* Header */}
        <div className="flex items-center justify-center relative py-5 w-full bg-secondary text-2xl shadow-xl z-10">
          <button
            className="absolute left-4"
            onClick={() => window.history.back()}
          >
            <ChevronLeft className="h-6 w-6" />
          </button>
          <h1 className="text-xl font-serif">Payment Method</h1>
        </div>

        {/* Payment Options */}
        <div className="px-4 space-y-3 mt-4">
          {paymentOptions.map((option) => (
            <button
              key={option.id}
              onClick={() => handlePaymentSelection(option.id, option.index)}
              className="w-full p-4 rounded-xl bg-white shadow-sm border border-black flex items-center gap-4"
            >
              <div className="w-10 h-10 flex items-center justify-center bg-gray-100 rounded-lg">
                <img
                  src={option.icon || "/placeholder.svg"}
                  alt={`${option.label} icon`}
                  className="w-10 h-10"
                />
              </div>
              <span className="text-base font-medium text-gray-900">
                {option.label}
              </span>
            </button>
          ))}
        </div>
      </div>
    </div>
  );
}

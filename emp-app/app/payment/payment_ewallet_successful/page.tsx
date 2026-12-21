"use client";
import React, { useState } from "react";
import { api } from "@/trpc/react";
import { useSearchParams, useRouter } from "next/navigation";
// import { Copy } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useAppContext } from "@/app/context/AppContext";
import { toast } from "sonner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export default function PaymentEwalletSuccessful() {
  const { translate } = useTranslation();
  const router = useRouter();
  const { orderType } = useAppContext();
  const searchParams = useSearchParams();
  const sessionId = searchParams.get("sessionId");

  const { data: orderDetails } = api.post.getOrderSummary.useQuery(
    {
      sessionID: sessionId ?? "",
    },
    {
      refetchInterval: 30000,
    },
  );

  console.log(sessionId, "orderDetails");

  const calculatePointsEarned = (grandTotal: number) => {
    // Assuming 1 point per RM 1 spent, rounded down
    return Math.floor(grandTotal);
  };

  return (
    <div className="min-h-screen mx-auto w-full max-w-md bg-white overflow-y-auto ">
      <div className="bg-white p-6 rounded-lg w-full max-w-md  ">
        <div className="flex flex-col gap-6 items-center justify-center">
          <img
            src="/images/TickRewards.svg"
            alt="tick"
            className="w-full h-full px-20"
          />
          <div className="flex flex-col items-center justify-center">
            <span className="text-2xl font-bold text-primary mt-2 mb-10">
              {status === "failed"
                ? translate("Failed")
                : translate("Successful")}
            </span>

            {status !== "failed" && (
              <>
                <div className="flex flex-col text-center">
                  <span className="text-xl font-light text-primary">
                    {translate("PaymentCompleted")}
                  </span>
                  <span className="text-xl font-light text-primary">
                    {translate("OrderReadySoon")}
                  </span>
                  <span className="text-xl font-light text-primary">
                    {translate("TrackOrder")}
                  </span>
                </div>
              </>
            )}
          </div>
          <div className="w-full bg-gray-100 rounded-lg p-6 mb-8 text-center">
            <p className="text-primary text-sm mb-2">Amount Paid</p>
            <p className="text-2xl  text-primary ">
              {"RM"}{" "}
              {parseFloat(orderDetails?.grandTotal ?? "0")?.toFixed(2) ||
                "0.00"}
            </p>
          </div>
        </div>
        <div className="text-green-600 mt-2 flex flex-row justify-between">
          <p className="text-primary text-base">{translate("PointsEarned")}</p>
          <span className="font-bold text-xl">
            +{calculatePointsEarned(parseInt(orderDetails?.grandTotal ?? ""))}
          </span>
        </div>
      </div>
      <Button
        variant="default"
        className="w-full h-12 mb-4 rounded-full"
        onClick={() => router.push("/profile/wallet")}
      >
        Done
      </Button>
    </div>
  );
}

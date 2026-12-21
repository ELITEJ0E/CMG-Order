"use client";

import React from "react";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useSearchParams } from "next/navigation";

const PaymentFailed: React.FC = () => {
  const router = useRouter();
  const searchParams = useSearchParams();
  const sessionId = searchParams.get("sessionID");
  const { translate } = useTranslation();

  const { data: orderDetails } = api.post.getOrderSummary.useQuery({
    sessionID: sessionId!,
  });
  const typeOfOrder = orderDetails?.orderType
    ?.toUpperCase()
    .startsWith("PICKUP")
    ? "PICKUP"
    : orderDetails?.orderType?.toUpperCase().startsWith("DELIVERY")
    ? "DELIVERY"
    : orderDetails?.orderType;

  const goToOrder = () => {
    router.push(
      `/history?orderType=${typeOfOrder}&openSheet=true&sessionID=${sessionId}&fromPaymentFailed=true`,
    );
  };

  // const handleRetry = () => {
  //   if (onRetry) {
  //     onRetry(); // Use custom handler if provided
  //   } else {
  //     // router.push({
  //     //   pathname: "/order",
  //     //   state: { orderId }, // Ensure sessionId is passed
  //     // } as unknown as string); // Cast to string for TypeScript compatibility
  //     if (typeof orderId === "string") {
  //       router.push(`/order?sessionId=${encodeURIComponent(orderId)}`);
  //     } else {
  //       console.error("orderId is not a valid string");
  //     }
  //   }
  // };

  return (
    <div className="flex flex-col mx-auto w-full min-h-screen bg-white max-w-md">
      {/* Status Bar */}
      {/* <div className="bg-primary text-secondary p-4 flex items-center min-h-16 justify-between">
        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
          {translate("Payment")}
        </h1>
      </div> */}

      {/* Main Content */}
      <div className="flex flex-col items-center justify-center mt-20 gap-5">
        <div className="rounded-full flex items-center justify-center">
          <div className="relative">
            <img src="/images/PaymentFailed.svg" alt="payment failed" />
          </div>
        </div>
        <div className="px-12 flex flex-col gap-3.5">
          <h1 className="text-3xl font-semibold text-center text-primary">
            {translate("PaymentFailed")}
          </h1>
          <div className="text-center text-base font-normal space-y-1">
            <p className="text-primary justify-center">
              {translate("PaymentFailedDesc")}
            </p>
          </div>
        </div>

        <Button
          variant={"secondary"}
          className="mt-8 bg-primary text-primary px-6 py-3 rounded-full font-medium w-80 h-14 text-lg text-white"
          onClick={goToOrder}
        >
          {translate("TryAgain")}
        </Button>
      </div>
    </div>
  );
};

export default PaymentFailed;

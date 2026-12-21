"use client";

import React, { useState } from "react";
import { useParams, useRouter } from "next/navigation";
import OrderSummary from "./OrderSummary";
import WaitingPaymentSheet from "@/app/orders/WaitingPaymentSheet";
import { api } from "@/trpc/react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export default function Page() {
  const { orderId } = useParams<{ orderId: string }>();
  const router = useRouter();
  const { translate } = useTranslation();

  const { data: orderDetails } = api.post.getOrderSummary.useQuery({
    sessionID: (orderId as string) ?? "",
  });

  const typeOfOrder = orderDetails?.orderType
    ?.toUpperCase()
    .startsWith("PICKUP")
    ? "PICKUP"
    : orderDetails?.orderType?.toUpperCase().startsWith("DELIVERY")
    ? "DELIVERY"
    : orderDetails?.orderType;

  const goToOrder = () => {
    router.push(`/history?orderType=${encodeURIComponent(typeOfOrder!)}`);
  };

  const { data: paymentStatus, isLoading } = api.get.getPaymentStatus.useQuery(
    {
      sessionId: orderId ?? "",
    },
    {
      refetchInterval: 30000,
    },
  );

  const [paymentResolved, setPaymentResolved] = useState(false);

  if (isLoading) {
    return (
      <div className="flex items-center justify-center min-h-screen">
        <div className="text-lg">{translate("Loading")}</div>
      </div>
    );
  }

  const paymentStatusString = paymentStatus?.paymentStatus.status ?? "";

  const isPaymentPending =
    !paymentResolved && paymentStatusString === "pending";

  if (isPaymentPending) {
    return (
      <WaitingPaymentSheet
        isOpen
        variant="page"
        onClose={() => setPaymentResolved(true)}
        onOrderCancelled={() => setPaymentResolved(true)}
        sessionID={orderId as string}
        orderId={orderId as string}
        totalAmount={Number(orderDetails?.grandTotal) || 0}
      />
    );
  }

  return (
    <div className="min-h-screen mx-auto w-full max-w-md bg-white overflow-y-auto">
        <div>
          {/* <div className="sticky top-0 z-50 bg-secondary text-primary p-4 flex items-center min-h-16 justify-between">
            <ChevronLeft className="w-7 h-7" onClick={goToOrder} />
            <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-secondary">
              {translate("OrderDetails")}
            </h1>
          </div> */}
          <OrderSummary sessionId={orderId as string} />
        </div>
    </div>
  );
}

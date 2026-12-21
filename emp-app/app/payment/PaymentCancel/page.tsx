"use client";

import React, { useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";
import { useAppContext } from "@/app/context/AppContext";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export default function Page() {
  const router = useRouter();
  // const {sessionId}= useParams();
  const { sessionId } = useAppContext();
  const account = Cookies.get("accountId");
  const { translate } = useTranslation();
  console.log("sessionId: ", sessionId);

  const {
    data: orderDetails,
    isLoading,
    error,
  } = api.post.getOrderSummary.useQuery({
    sessionID: sessionId!,
  });

  const { data: orderPickupList } = api.post.getOrderPickupList.useQuery({
    accountID: account || "",
  });
  const { data: orderDeliveryList } = api.post.getOrderDeliveryList.useQuery({
    accountID: account || "",
  });

  // Helper function to format the date
  const formatDate = (dateString: any) => {
    const date = new Date(dateString);

    const months = [
      "Jan",
      "Feb",
      "Mar",
      "Apr",
      "May",
      "Jun",
      "Jul",
      "Aug",
      "Sep",
      "Oct",
      "Nov",
      "Dec",
    ];

    const day = date.getDate();
    const monthName = months[date.getMonth()];
    const year = date.getFullYear();

    return ` ${day} ${monthName} ${year}`;
  };

  const orderDate = formatDate("2024/12/22");

  // const route = orderId
  //   ? Array.isArray(orderId)
  //     ? orderId[0].startsWith("PICKUP")
  //       ? "/menu/pickup"
  //       : "/menu/delivery"
  //     : orderId.startsWith("PICKUP")
  //     ? "/menu/pickup"
  //     : "/menu/delivery"
  //   : "/menu/delivery";

  return (
    <div className="flex flex-col mx-auto w-full h-full bg-white max-w-md">
      {/* Status Bar */}
      <div className="bg-primary text-secondary p-4 flex items-center min-h-16 justify-between">
        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
          {translate("Payment")}
        </h1>
      </div>

      {/* Main Content */}
      <div className="flex flex-col items-center justify-center mt-20 gap-10">
        <div className="w-[211px] h-[211px] rounded-full flex items-center justify-center mb-8">
          <div className="relative">
            <img
              src="/images/PaymentCancelled.svg"
              alt="payment failed"
              className="w-[211px] h-[211px]"
            />
          </div>
        </div>
        <div className="w-80 h-[110px] flex flex-col gap-3.5">
          <h1 className="text-3xl font-semibold text-center text-primary">
            {translate("PaymentCancelled")}
          </h1>

          <div className="text-center text-base font-normal space-y-1">
            <p className="text-primary">Payment verification not completed.</p>
            <p className="text-primary">
              Please try again or use another payment method.
            </p>
          </div>
        </div>

        <div className="rounded-2xl bg-slate-100 w-96 h-33">
          <div className="flex flex-col m-5 text-primary h-full">
            <div className="flex justify-between items-center text-base">
              <span className="text-left truncate">Order #12345</span>
              <span className="text-right truncate">{orderDate}</span>
            </div>
            <span className="text-4xl mt-5">RM88.88</span>
          </div>
        </div>

        <div className="my-8">
          <Button
            variant={"secondary"}
            className=" bg-secondary text-primary px-6 py-3 rounded-full font-medium w-80 h-14 text-lg"
            onClick={() => router.push("/home")}
          >
            Okay
          </Button>
        </div>
      </div>
    </div>
  );
}

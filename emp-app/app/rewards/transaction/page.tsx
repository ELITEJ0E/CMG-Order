"use client";
import React, { useEffect, useState } from "react";
import { api } from "@/trpc/react";
import { useRouter, useSearchParams } from "next/navigation";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { toast } from "sonner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useTheme } from "@/app/context/ThemeContext";

type Receipt = {
  transReference: string;
  rpTransactionId: string;
  rewardId: string;
  payChannel: string;
  orderDateTime: string | null;
  paymentDateTime: string | null;
  status: string;
  value?: number;
  valueType?: string;
  expiredAt: string | null;
  imageUrlOrder?: string;
  cashPrice?: number;
  voucherTypes?: string;
  rewardName?: string;
};

export default function TransactionDetailsPage() {
  const searchParams = useSearchParams();
  const receiptId = searchParams.get("receiptId");
  const { translate } = useTranslation();
  const [receipt, setReceipt] = useState<Receipt | null>(null);

  const router = useRouter();

  const [imageError, setImageError] = useState(false);

  useEffect(() => {
    if (!receiptId) return;
    getReceiptId({ transReference: "", transactionId: receiptId }); // or whatever payload your API expects
  }, [receiptId]);

  const handleImageError = () => {
    setImageError(true);
  };

  const { mutate: getReceiptId } = api.post.getRewardReceipt.useMutation({
    onSuccess: (data) => {
      setReceipt(data.receipt ?? null);
    },
  });

  const {
    transReference,
    rpTransactionId,
    payChannel,
    orderDateTime,
    paymentDateTime,
    expiredAt,
    valueType,
    value,
    imageUrlOrder,
    cashPrice,
    voucherTypes,
    rewardName,
  } = receipt ?? {};

  const rewardImage = process.env.NEXT_PUBLIC_REWARD_BUCKET;

  const defaultRewardImage =
    voucherTypes?.toLowerCase() === "discount"
      ? "reward_default_discount.jpg"
      : "reward_default_free_delivery.jpg";

  function formatToLocalTime(isoString: string) {
    const date = new Date(isoString);

    // Extract day, month, year, hours, and minutes
    const day = String(date.getDate()).padStart(2, "0");
    const month = String(date.getMonth() + 1).padStart(2, "0"); // Months are 0-based
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, "0");
    const minutes = String(date.getMinutes()).padStart(2, "0");

    // Format the date as "DD-MM-YYYY HH:mm"
    return `${day}-${month}-${year} ${hours}:${minutes}`;
  }

  const theme = useTheme();

  const displayValue = () => {
    return (
      <>
        <span className="font-bold text-tertiary-foreground text-lg">
          {theme.data?.currency} {cashPrice}
        </span>
      </>
    );
  };

  let formatOrderDateTime;
  let formatPaymentDateTime;

  if (orderDateTime !== null && paymentDateTime !== null) {
    formatOrderDateTime = formatToLocalTime(orderDateTime ?? "");
    formatPaymentDateTime = formatToLocalTime(paymentDateTime ?? "");
  }

  // const cashPrice =
  //   data.voucherDetails?.[0].voucherDetails?.catalogueDetails?.cashPrice;

  // // Get the image URL from the first voucherDetails item
  // const imageUrl =
  //   data.voucherDetails?.[0]?.voucherDetails?.catalogueDetails?.imageUrlOrder;

  // const validDate =
  //   data.voucherDetails?.[0]?.voucherDetails?.catalogueDetails
  //     ?.rewardValidityStore?.[0]?.validityEndAt;

  return (
    <div className="flex flex-col mx-auto w-full bg-white max-w-md">
      <NavbarHeader
        title={translate("TransactionDetails")}
        onClose={() => router.back()}
      />
      <div className="min-h-screen mx-auto w-full max-w-md bg-white overflow-y-auto ">
        <div className="bg-white rounded-lg w-full max-w-md  ">
          {status !== "failed" && (
            <>
              <div className="flex bg-gray-100 rounded-[20px] border border-solid border-gray-200 items-center justify-center mb-4 overflow-hidden h-32 relative m-6">
                {!imageUrlOrder ? (
                  <div
                    className="w-3/4 h-full flex flex-col justify-between mr-3 relative overflow-hidden"
                    style={{
                      backgroundImage: `url(${
                        imageError || !imageUrlOrder
                          ? `${rewardImage}/${defaultRewardImage}`
                          : `${rewardImage}/${imageUrlOrder}`
                      })`,
                      backgroundSize: "cover",
                      backgroundPosition: "center",
                    }}
                  >
                    {voucherTypes?.toLowerCase() === "discount" && (
                      <>
                        {valueType?.toLowerCase() === "absolute" ? (
                          <span className="absolute top-3 left-4 text-quaternary-foreground text-lg font-bold">
                            {theme.data?.currency}
                          </span>
                        ) : (
                          <span className="absolute top-4 right-4 text-quaternary-foreground text-lg font-bold">
                            %
                          </span>
                        )}

                        {/* Value */}
                        <span className="absolute inset-0 flex items-center justify-center text-quaternary-foreground text-6xl font-bold">
                          {value}
                        </span>

                        {/* OFF */}
                        <span className="absolute bottom-3 right-3 text-quaternary-foreground text-sm font-bold">
                          OFF
                        </span>
                      </>
                    )}
                  </div>
                ) : (
                  <div className="w-3/4 h-full flex flex-col justify-between mr-3 relative">
                    {/* <img
                      src={
                        !imageUrlOrder || imageError
                          ? "/images/mk_order_na.svg"
                          : `${rewardImage}/${imageUrlOrder}`
                      }
                      alt={`Voucher`}
                      className={`object-cover rounded-l-2xl w-full h-full`}
                      onError={handleImageError}
                    /> */}
                  </div>
                )}

                <div className="flex flex-col justify-center items-start p-3 w-full bg-gray-100">
                  <div className="relative w-[180px]">
                    <h4 className="text-lg font-bold text-primary whitespace-normal break-words">
                      {rewardName ?? ""}
                    </h4>
                  </div>
                  <div className="flex flex-row gap-1 w-[150px] truncate">
                    <p className="text-xs text-primary mb-1">
                      {valueType === "percentage"
                        ? `Enjoy ${value}% off your order`
                        : `Enjoy ${theme.data?.currency}${value} off your order`}
                    </p>
                  </div>
                  <p className="font-semibold text-sm text-primary w-full mt-3">{`${translate(
                    "RedeemWith",
                  )}`}</p>
                  <p className="text-sm w-full">{displayValue()}</p>
                </div>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary text-lg font-semibold">
                  {theme.data?.currency}
                  {value} {translate("OffDiscount")}
                </span>
                <span className="text-lg font-semibold text-green-500">
                  {theme.data?.currency} {cashPrice}
                </span>
              </div>

              <div className="border-b border-gray-300 opacity-70 mx-auto mb-4" />

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary text-xl font-bold">
                  {translate("Total")}
                </span>
                <span className="text-primary text-xl font-bold">
                  {theme.data?.currency} {cashPrice}
                </span>
              </div>
              <div className="border-b border-gray-300 opacity-70 mx-auto mb-6" />
              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary text-base font-semibold w-28">
                  {translate("TransactionID")}
                </span>
                <div className="flex items-center gap-2">
                  <span className="text-primary text-base font-light truncate max-w-[150px] inline-block">
                    {rpTransactionId}
                  </span>
                  <img
                    src="/images/CopyIcon.svg"
                    alt="Copy"
                    className="w-6 h-6 cursor-pointer"
                    onClick={() => {
                      if (typeof transReference === "string") {
                        // If orderId is a string, copy it directly
                        navigator.clipboard
                          .writeText(transReference)
                          .then(() => toast.success(translate("OrderIDCopied")))
                          .catch((err) =>
                            toast.error("Failed to copy: " + err),
                          );
                      } else if (Array.isArray(transReference)) {
                        // If orderId is an array of strings, join it into a single string and copy
                        navigator.clipboard
                          .writeText(transReference)
                          .then(() => toast.success(translate("OrderIDCopied")))
                          .catch((err) =>
                            toast.error("Failed to copy: " + err),
                          );
                      } else {
                        // If orderId is undefined, notify the user
                        toast.error("No Order ID to copy!");
                      }
                    }}
                  />
                </div>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary text-base font-semibold w-28">
                  {translate("PaidBy")}
                </span>
                <span className="text-primary text-base font-light truncate flex flex-row">
                  {payChannel ? payChannel.toUpperCase() : "CASH"}
                </span>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary text-base font-semibold">
                  {translate("PaymentTime")}
                </span>
                <span className="text-primary text-base font-light truncate flex flex-row">
                  {paymentDateTime}
                </span>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  );
}

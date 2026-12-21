"use client";
import React, { useEffect, useState } from "react";
import { api } from "@/trpc/react";
import { useParams, useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { useAppContext } from "@/app/context/AppContext";
import { PickupOrDelivery } from "@/app/home/PickupOrDelivery";
import { toast } from "sonner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import Cookies from "js-cookie";
import { TranslationKey } from "@/app/context/LanguageContext/LanguageLabel";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { cn } from "@/lib/utils";
import { useTheme } from "@/app/context/ThemeContext";

type Receipt = {
  rpTransactionId: string;
  transReference: string;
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
  orderTypes?: string[];
};

type PageProps = {
  params: Promise<{
    receiptId: string;
  }>;
};

export interface ISVGProps extends React.SVGProps<SVGSVGElement> {
  size?: number;
  className?: string;
}

const LoadingSpinner = ({ size = 24, className, ...props }: ISVGProps) => {
  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      width={size}
      height={size}
      {...props}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={cn("animate-spin", className)}
    >
      <path d="M21 12a9 9 0 1 1-6.219-8.56" />
    </svg>
  );
};

export default function ReceiptPage({ params }: PageProps) {
  const { receiptId } = React.use(params);
  const { translate } = useTranslation();
  const router = useRouter();
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const [imageError, setImageError] = useState(false);
  const [shouldFetchReceipt, setShouldFetchReceipt] = useState(false);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const account = Cookies.get("accountId");
  const [isShowDialog, setIsShowDialog] = useState(false);
  const [orderTypeLabel, setOrderTypeLabel] = useState("");
  const { orderType, setOrderType, cart, setCart, setOrderTypeMenuPricing } =
    useAppContext();
  const [isloading, setIsLoading] = useState(true);

  const {
    rpTransactionId,
    rewardId,
    paymentDateTime,
    value,
    valueType,
    expiredAt,
    status,
    payChannel,
    imageUrlOrder,
    cashPrice,
    orderTypes,
  } = receipt ?? {};

  console.log("receipt", receipt ?? "none");

  const rewardOrderType = orderTypes?.join(", ");

  const handleImageError = () => {
    setImageError(true);
  };

  const handleUseNow = () => {
    if (!orderType) {
      console.log("here");
      setShowDeliverySheet(true);
    } else {
      if (orderTypes?.includes(orderType)) {
        console.log("here");
        const targetUrl = orderType === "pickup" ? "/pickup" : "/menu/delivery"; // /menu/pickup
        router.push(targetUrl);
      } else {
        if (orderType.toLowerCase() === "pickup") {
          setOrderTypeLabel("Delivery");
        } else if (orderType.toLowerCase() === "delivery") {
          setOrderTypeLabel("Pickup");
        }
        setIsShowDialog(true);
      }
    }
  };

  // Mutation to check payment status
  const { mutate: checkPaymentStatus } =
    api.post.rewardPurchasePaymentStatus.useMutation({
      onSuccess: () => {
        setShouldFetchReceipt(true);
        getReceiptId({
          transReference: typeof receiptId === "string" ? receiptId : "",
          transactionId: "",
        });
      },
    });

  useEffect(() => {
    if (typeof receiptId === "string") {
      checkPaymentStatus({ orderId: receiptId });
    }
  }, [receiptId]);

  // Query to get receipt data (runs only after mutation success)
  const { mutate: getReceiptId } = api.post.getRewardReceipt.useMutation({
    onSuccess: (data) => {
      setReceipt(data.receipt ?? null);
      setIsLoading(false);
    },
  });

  const { mutate } = api.post.redeemReward.useMutation({
    onSuccess: async (data) => {
      if (data?.response === "OK") {
        const paymentURL = data?.data?.message.paymentUrl;
        const returnUrl = data.data?.message.returnUrl;

        toast.success(translate("RedirectingToPayment"));

        window.location.href = paymentURL;
      } else {
        toast.error(translate(data?.error as TranslationKey));
      }
    },
  });

  const { refetch: refetchCheckRedemptionReward } =
    api.post.checkRedemptionReward.useQuery(
      { rewardId: rewardId ?? "" },
      {
        enabled: false,
      },
    );

  const handleRetryPayment = async () => {
    if (!rewardId || !account) return;

    const result = await refetchCheckRedemptionReward();

    if (result.data) {
      // handle success logic here
      if (result.data.success) {
        mutate({
          rewardId: rewardId,
          accountId: account ?? "",
          quantity: 1,
          storeId: "hq",
          brandId: "SUBWAY",
          index: "FIUU",
        });
      }
    }
  };

  const handleOrderType = () => {
    setOrderType(rewardOrderType?.toLowerCase() ?? "");
    if (rewardOrderType?.toLowerCase() === "pickup") {
      setOrderTypeMenuPricing("pickup");
    } else if (rewardOrderType?.toLowerCase() === "delivery") {
      setOrderTypeMenuPricing("delivery");
    }
    const targetUrl =
      rewardOrderType?.toLowerCase() === "pickup"
        ? "/pickup" // /menu/pickup
        : "/menu/delivery";
    if (cart.length > 0) {
      setCart([]);
    }
    router.push(targetUrl);
  };

  const theme = useTheme();

  const title =
    valueType === "absolute"
      ? `${theme.data?.currency}${value} ${translate("OffDiscount")}`
      : `${value}% ${translate("OffDiscount")}`;

  const formatDateTime = (dateStr?: string | Date | null): string => {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    const datePart = date.toLocaleDateString("en-GB", {
      timeZone: "Asia/Kuala_Lumpur",
      day: "numeric",
      month: "long",
      year: "numeric",
    });
    const timePart = date.toLocaleTimeString("en-GB", {
      timeZone: "Asia/Kuala_Lumpur",
      hour: "2-digit",
      minute: "2-digit",
      hour12: true,
    });
    return `${datePart} | ${timePart}`;
  };

  const iconSrc =
    status === "success"
      ? "/images/TickRewards.svg"
      : status === "fail"
        ? "/images/ErrorExclamationMark.svg"
        : "";

  let text = "";

  if (isloading) {
    text = "Loading";
  } else if (status === "success") {
    text = translate("Successful");
  } else if (status === "fail") {
    text = translate("Failed");
  }

  const defaultRewardImage = theme?.data?.pointIcon;

  return (
    <div className="min-h-screen mx-auto w-full max-w-md bg-white overflow-y-auto">
      <div className="bg-white p-6 rounded-lg w-full max-w-md">
        <div className="flex flex-col gap-6 items-center justify-center">
          {isloading ? (
            <div>
              <LoadingSpinner
                size={128}
                className="text-primary w-full h-full px-20"
              />
            </div>
          ) : (
            <img
              src={iconSrc}
              alt="status icon"
              className="w-full h-full px-20"
            />
          )}

          <div className="flex flex-col items-center justify-center">
            <span className="text-2xl font-bold text-primary-foreground mt-2 mb-5">
              {text}
            </span>

            {status === "success" ? (
              <div className="flex flex-col text-center">
                <span className="text-xl font-light text-primary-foreground">
                  {translate("PaymentCompleted")}
                </span>
                <span className="text-xl font-light text-primary-foreground">
                  {translate("OrderReadySoon")}
                </span>
                <span className="text-xl font-light text-primary-foreground">
                  {translate("TrackOrder")}
                </span>
              </div>
            ) : null}

            {status === "fail" ? (
              <div className="flex flex-col text-center">
                <span className="text-xl font-light text-primary-foreground">
                  {translate("PaymentFailed")}
                </span>
                <span className="text-xl font-light text-primary-foreground">
                  {translate("PleaseTryAgain")}
                </span>
              </div>
            ) : null}
          </div>
        </div>

        {
          status === "success" ? (
            <>
              <div className="bg-primary rounded-[24px] overflow-hidden border border-primary-foreground/10 flex h-36 my-6">
                <div className="w-[45%] relative">
                  {!imageError ? (
                    <img
                      src={title}
                      alt={title}
                      className="w-full h-full object-cover select-none"
                      onError={handleImageError}
                      referrerPolicy="no-referrer"
                    />
                  ) : (
                    <div className="w-full h-full bg-tertiary flex items-center justify-center">
                      <img
                        src={defaultRewardImage}
                        alt={title}
                        className="w-16 h-16 object-contain select-none"
                      />
                    </div>
                  )}
                </div>

                <div className="flex-1 py-10 px-5 flex flex-col">
                  <div>
                    <p className="text-primary-foreground text-xl font-bold w-full">
                      {theme.data?.currency} {value} {translate("Voucher")}
                    </p>
                  </div>
                  <div>
                    <p className="text-primary-foreground text-base font-light w-full p-0">
                      {translate("ValidTill")} {expiredAt}
                    </p>
                  </div>
                </div>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-semibold">
                  {title}
                </span>
                <span className="text-lg font-semibold text-green-500">
                  {theme.data?.currency} {cashPrice}
                </span>
              </div>

              <div className="border-b border-gray-200 opacity-70 mx-auto mb-4" />

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-bold">
                  {translate("Total")}
                </span>
                <span className="text-primary-foreground text-lg font-bold">
                  {theme.data?.currency} {cashPrice}
                </span>
              </div>

              <div className="border-b border-gray-200 opacity-70 mx-auto mb-6" />

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-semibold w-30">
                  {translate("TransactionID")}
                </span>
                <div className="flex items-center gap-2">
                  <span className="text-primary-foreground text-lg font-light truncate max-w-[170px] inline-block">
                    {rpTransactionId}
                  </span>
                  <img
                    src="/images/CopyIcon.svg"
                    alt="Copy"
                    className="w-6 h-6 cursor-pointer"
                    onClick={() => {
                      if (typeof rpTransactionId === "string") {
                        navigator.clipboard
                          .writeText(rpTransactionId)
                          .then(() => toast.success(translate("OrderIDCopied")))
                          .catch(() => toast.error(translate("FailedToCopy")));
                      } else if (Array.isArray(rpTransactionId)) {
                        navigator.clipboard
                          .writeText((rpTransactionId as string[]).join(", "))
                          .then(() => toast.success(translate("OrderIDCopied")))
                          .catch(() => toast.error(translate("FailedToCopy")));
                      } else {
                        toast.error(translate("NoReceiptIdToCopy"));
                      }
                    }}
                  />
                </div>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-semibold w-28">
                  {translate("PaidBy")}
                </span>
                <span className="text-primary-foreground text-lg font-light truncate flex flex-row">
                  {payChannel ? payChannel.toUpperCase() : "CASH"}
                </span>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-semibold">
                  {translate("PaymentTime")}
                </span>
                <span className="text-primary-foreground text-lg font-light truncate flex flex-row turncate">
                  {formatDateTime(paymentDateTime)}
                </span>
              </div>

              <div className="flex justify-between items-center mb-4 px-5">
                <span className="text-primary-foreground text-lg font-semibold">
                  {translate("Status")}
                </span>
                <span className="text-primary-foreground text-lg font-light truncate flex flex-row turncate">
                  {status}
                </span>
              </div>
            </>
          ) : null
          // <div className="mt-10">
          //   <div className="flex justify-between items-center mb-4 px-5">
          //     <span className="text-primary text-lg font-semibold w-30">
          //       {translate("TransactionID")}
          //     </span>
          //     <div className="flex items-center gap-2">
          //       <span className="text-primary text-lg font-light truncate max-w-[170px] inline-block">
          //         {rpTransactionId}
          //       </span>
          //       <img
          //         src="/images/CopyIcon.svg"
          //         alt="Copy"
          //         className="w-6 h-6 cursor-pointer"
          //         onClick={() => {
          //           if (typeof rpTransactionId === "string") {
          //             navigator.clipboard
          //               .writeText(rpTransactionId)
          //               .then(() => toast.success(translate("OrderIDCopied")))
          //               .catch(() => toast.error(translate("FailedToCopy")));
          //           } else if (Array.isArray(rpTransactionId)) {
          //             navigator.clipboard
          //               .writeText((rpTransactionId as string[]).join(", "))
          //               .then(() => toast.success(translate("OrderIDCopied")))
          //               .catch(() => toast.error(translate("FailedToCopy")));
          //           } else {
          //             toast.error(translate("NoReceiptIdToCopy"));
          //           }
          //         }}
          //       />
          //     </div>
          //   </div>

          //   <div className="flex justify-between items-center mb-4 px-5">
          //     <span className="text-primary text-lg font-semibold">
          //       {translate("PaymentTime")}
          //     </span>
          //     <span className="text-primary text-lg font-light truncate flex flex-row turncate">
          //       {formatDateTime(paymentDateTime)}
          //     </span>
          //   </div>
          // </div>
        }

        <div className="flex flex-col gap-5 w-full px-4 mt-10">
          {status === "success" ? (
            <Button
              variant={"default"}
              className="w-full py-4 rounded-full text-base h-14"
              onClick={handleUseNow}
              type="button"
            >
              {translate("UseNow")}
            </Button>
          ) : null}
          {status === "fail" ? (
            <Button
              variant={"default"}
              className="w-full bg-primary text-primary-foreground py-4 rounded-full text-base h-14"
              onClick={handleRetryPayment}
              type="button"
            >
              {translate("Retry")}
            </Button>
          ) : null}
          {!isloading ? (
            <Button
              variant={"default"}
              className="w-full bg-tertiary text-primary-foreground border border-primary py-4 rounded-full text-base h-14 mb-12"
              onClick={() => router.push("/rewards")}
              type="button"
            >
              {translate("BackToMyVoucher")}
            </Button>
          ) : null}
        </div>

        <PickupOrDelivery
          isOpen={showDeliverySheet}
          onClose={() => setShowDeliverySheet(false)}
        />

        <Dialog open={isShowDialog} onOpenChange={setIsShowDialog}>
          <DialogContent className="max-w-xs bg-white rounded-[32px]">
            <DialogHeader className="text-center">
              <DialogTitle>
                <img
                  src="/images/YellowExclamationMark.svg"
                  className="w-auto h-auto mx-auto"
                  alt="YellowExclamationMark"
                />
              </DialogTitle>
            </DialogHeader>
            <div className="text-primary-foreground mx-auto text-center font-bold text-2xl">
              {cart.length > 0
                ? `There are item in your cart, are you sure you want to change your order type to ${orderTypeLabel} ?`
                : `Are you sure you want to change your order type to ${orderTypeLabel} ?`}
            </div>
            <div className="flex flex-row gap-3 mt-4">
              <Button
                className="w-full h-12 rounded-full text-primary-foreground bg-secondary border border-secondary"
                onClick={() => setIsShowDialog(false)}
              >
                No
              </Button>
              <Button
                className="w-full h-12 rounded-full text-secondary-foreground bg-primary border border-secondary"
                onClick={() => {
                  handleOrderType();
                }}
              >
                Yes
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    </div>
  );
}

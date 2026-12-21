"use client";
import React, { useState } from "react";
import { Button } from "@/components/ui/button";
import { toast } from "sonner";
import { api } from "@/trpc/react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { PickupOrDelivery } from "../../home/PickupOrDelivery";
import { useAppContext } from "../../context/AppContext";
import Cookies from "js-cookie";
import { ChevronLeft, Route } from "lucide-react";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";
import { useTranslation } from "../../context/LanguageContext/useTranslation";
import { TranslationKey } from "../../context/LanguageContext/LanguageLabel";
import { useRouter, useSearchParams } from "next/navigation";
import { SelectOutletSheet } from "@/app/cart/SelectOutletSheet";
import { SelectAddressSheet } from "@/app/cart/SelectAddressSheet";
import LoadingAnimation from "@/components/loadingAnimation";
import { useTheme } from "@/app/context/ThemeContext";

type RewardDetailsSheetProps = {
  rewardId: string;
  rewardName: string;
  value: number;
  image: string;
  valueType: string;
  voucherTypes: string;
  cashPrice: string;
  pointPrice: number;
  minSpendingAmount: string;
  termAndCondition: string[];
  howToRedeem: string[];
  isAllStore: boolean;
  storeName: string;
  validityEndAt: Date;
  validityStartAt: Date;
  uponRedemptionDays: number;
  redemptionStartAt: Date;
  redemptionEndAt: Date;
  includeRedeemTime: boolean;
  includeRewardValidTime: boolean;
  category: string;
  redemptionMethod: string;
  orderTypes: string[];
};

export default function VoucherDetailsPage() {
  const theme = useTheme();
  const [showOutletSheet, setShowOutletSheet] = useState(false);
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);
  const { translate } = useTranslation();
  const {
    orderType,
    setOrderType,
    storeId,
    cart,
    setCart,
    setOrderTypeMenuPricing,
    selectedPickupOutlet,
    selectedDeliveryAddress,
  } = useAppContext();
  const account = Cookies.get("accountId");
  const utils = api.useUtils();
  const [imageError, setImageError] = useState(false);
  const searchParams = useSearchParams();
  const rewardId = searchParams.get("rewardId");
  const [isRedeemDialogOpen, setIsRedeemDialogOpen] = useState(false);
  const router = useRouter();
  const lang = Cookies.get("lang") ?? "EN";
  const [orderTypeLabel, setOrderTypeLabel] = useState("");
  const [isShowDialog, setIsShowDialog] = useState(false);

  const { data: voucher, isLoading: isVoucherDetailsLoading } =
    api.post.getVoucherDetails.useQuery(
      {
        voucherId: rewardId ?? "",
      },
      {
        enabled: !!rewardId,
      },
    );

  const {
    data: voucherResponse,
    refetch: voucherRefetch,
    isLoading: isVouchersLoading,
  } = api.post.getVouchers.useQuery(
    { accountId: account || "", lang: lang.toLowerCase() || "en" },
    {
      enabled: !!account,
      staleTime: 1000 * 60 * 2, // 2 minutes
      placeholderData: { vouchers: [] },
    },
  );

  const { mutate, isPending } = api.post.redeemReward.useMutation({
    onSuccess: async (data) => {
      if (data?.response === "OK") {
        const paymentURL = data?.data?.message.paymentUrl;
        const returnUrl = data.data?.message.returnUrl;

        console.log(data);
        console.log(paymentURL);
        console.log(returnUrl);

        if (voucherDetails.redemptionMethod === "points") {
          toast.success(translate("RedemptionSuccessful"));
          await voucherRefetch();
          setIsRedeemDialogOpen(true);
        } else if (voucherDetails.redemptionMethod === "cash") {
          toast.success(translate("RedirectingToPayment"));

          window.location.href = paymentURL;
        }

        await Promise.all([
          utils.loyalty.getUserPoints.invalidate(),
          utils.loyalty.getRewardExpiry.invalidate(),
          utils.post.getRewards.invalidate(),
          utils.post.getVouchers.invalidate(),
          utils.post.getHistory.invalidate(),
        ]);
      } else {
        setIsRedeemDialogOpen(false);
        toast.error(translate(data?.error as TranslationKey));
      }
    },
  });

  const { data: pointsData, isLoading: isPointsLoading } =
    api.loyalty.getUserPoints.useQuery({
      accID: account ?? "",
    });

  const { data: accData, isLoading: isAccLoading } =
    api.loyalty.getLoyaltyAcc.useQuery({
      accID: account ?? "",
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });

  if (
    isAccLoading ||
    isVoucherDetailsLoading ||
    isPointsLoading ||
    isVouchersLoading ||
    !voucher
  )
    return <LoadingAnimation />;

  const voucherDetails: RewardDetailsSheetProps = {
    rewardId: voucher.voucher?.rewardId ?? "",
    rewardName: voucher.voucher?.rewardName ?? "",
    value: voucher.voucher?.value ?? 0,
    image: voucher.voucher?.image ?? "",
    valueType: voucher.voucher?.valueType ?? "",
    voucherTypes: voucher.voucher?.voucherTypes ?? "",
    cashPrice: voucher.voucher?.cashPrice ?? "",
    pointPrice: voucher.voucher?.pointPrice ?? 0,
    minSpendingAmount: voucher.voucher?.minSpendingAmount ?? "",
    termAndCondition: voucher.voucher?.termAndCondition ?? [],
    howToRedeem: voucher.voucher?.howToRedeem ?? [],
    isAllStore: voucher.voucher?.isAllStore ?? false,
    storeName: voucher.voucher?.storeName ?? "",
    validityEndAt: voucher.voucher?.validityEndAt ?? new Date(),
    validityStartAt: voucher.voucher?.validityStartAt ?? new Date(),
    uponRedemptionDays: voucher.voucher?.uponRedemptionDays ?? 0,
    redemptionStartAt: voucher.voucher?.redemptionStartAt ?? new Date(),
    redemptionEndAt: voucher.voucher?.redemptionEndAt ?? new Date(),
    includeRedeemTime: voucher.voucher?.includeRedeemTime ?? false,
    includeRewardValidTime: voucher.voucher?.includeRewardValidTime ?? false,
    category: voucher.voucher?.category ?? "",
    redemptionMethod: voucher.voucher?.redemptionMethod ?? "",
    orderTypes: voucher.voucher?.orderTypes ?? [],
  };

  const rewardOrderType = voucherDetails.orderTypes.join(", ");

  const handleImageError = () => {
    setImageError(true);
  };

  const handleUseNow = () => {
    if (!orderType) {
      console.log("here");
      setShowPickupDeliverySheet(true);
    } else {
      if (voucherDetails.orderTypes.includes(orderType)) {
        if (orderType === "pickup" && !selectedPickupOutlet) {
          setShowOutletSheet(true);
        } else if (orderType === "delivery" && !selectedDeliveryAddress) {
          setShowDeliverySheet(true);
        } else {
          const targetUrl =
            orderType === "pickup" ? "/pickup" : "/menu/delivery"; // /menu/pickup
          router.push(targetUrl);
        }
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

  const AccPoint = pointsData?.points.totalPoints ?? 0;
  const EWallet = accData?.account?.acc_wallet[0]?.walletValue ?? 0;
  const hasInsufficientPoints =
    voucherDetails.redemptionMethod === "points" &&
    AccPoint < voucherDetails.pointPrice;

  const handleConfirmRedemption = () => {
    if (hasInsufficientPoints) {
      toast.error(translate("InsufficientPoints"));
      return;
    }

    if (voucherDetails.redemptionMethod === "points") {
      mutate({
        rewardId: voucherDetails.rewardId ?? "",
        accountId: account ?? "",
        quantity: 1,
        storeId: storeId ?? "",
        brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        // paymentMethod: "points",
      });
    } else if (voucherDetails.redemptionMethod === "cash") {
      mutate({
        rewardId: voucherDetails.rewardId ?? "",
        accountId: account ?? "",
        quantity: 1,
        storeId: "hq",
        brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        index: "FIUU",
      });
    }
  };

  const formatDateTime = (dateStr?: string | Date): string => {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    const datePart = date.toLocaleDateString("en-GB", {
      timeZone: "UTC",
      day: "numeric",
      month: "long",
      year: "numeric",
    });
    const timePart = date.toLocaleTimeString("en-GB", {
      timeZone: "UTC",
      hour: "2-digit",
      minute: "2-digit",
      hour12: false,
    });
    return `${datePart} | ${timePart}`;
  };

  const formatDateOnly = (dateStr?: string | Date): string => {
    if (!dateStr) return "";
    return new Date(dateStr).toLocaleDateString("en-GB", {
      day: "numeric",
      month: "long",
      year: "numeric",
    });
  };

  console.log(voucherDetails.voucherTypes, "voucherTypes");

  // const defaultRewardImage =
  //   voucherDetails.voucherTypes?.toLowerCase() === "discount"
  //     ? "reward_default_discount.jpg"
  //     : "reward_default_free_delivery.jpg";

  // const formatOrderTypeTranslated = (types: string[]): string => {
  //   const translatedTypes = types.map((type) =>
  //     translate(type as TranslationKey),
  //   );

  //   if (translatedTypes.length === 1) {
  //     return translate("ApplicableForOrderTypeOnly", {
  //       type: translatedTypes[0],
  //     });
  //   }

  //   if (translatedTypes.length === 2) {
  //     return translate("ApplicableForOrderTypeAnd", {
  //       type1: translatedTypes[0],
  //       type2: translatedTypes[1],
  //     });
  //   }

  //   const last = translatedTypes[translatedTypes.length - 1];
  //   const initial = translatedTypes.slice(0, -1).join(", ");
  //   return translate("ApplicableForOrderTypeMultiple", {
  //     types: `${initial} and ${last}`,
  //   });
  // };

  const displayValue = () => {
    if (voucherDetails.redemptionMethod === "points") {
      return (
        <>
          <span className="font-bold text-tertiary-foreground text-lg">
            {voucherDetails.pointPrice}
          </span>
          <span className="text-primary text-xs"> {translate("Points")}</span>
        </>
      );
    } else if (voucherDetails.redemptionMethod === "cash") {
      return (
        <>
          <span className="font-bold text-tertiary-foreground text-lg">
            RM {voucherDetails.cashPrice}
          </span>
        </>
      );
    }
  };

  const handleOrderType = () => {
    setOrderType(rewardOrderType.toLowerCase());
    if (rewardOrderType.toLowerCase() === "pickup") {
      setOrderTypeMenuPricing("pickup");
    } else if (rewardOrderType.toLowerCase() === "delivery") {
      setOrderTypeMenuPricing("delivery");
    }
    const targetUrl =
      rewardOrderType.toLowerCase() === "pickup"
        ? "/pickup" // /menu/pickup
        : "/menu/delivery";
    if (cart.length > 0) {
      setCart([]);
    }
    router.push(targetUrl);
  };

  return (
    <>
      {isPending && <LoadingAnimation />}
      <div className="min-h-screen bg-white mx-auto w-full max-w-md">
        <div
          className="h-full overflow-y-auto"
          style={{ scrollbarWidth: "none" }}
        >
          <div className="flex flex-col p-6">
            <div className="sticky top-0 z-10 bg-primary pt-2 pb-4 flex items-center">
              <ChevronLeft
                className="w-6 h-6 cursor-pointer text-primary-foreground"
                onClick={() => router.push("/rewards?tabs=rewards")}
              />
              <h1 className="flex-1 text-center text-lg font-bold text-primary-foreground">
                Voucher Details
              </h1>
              <div className="w-6" />
            </div>

            {/* Reward Card */}
            <div className="bg-white rounded-xl py-6 mb-2 w-full">
              {/* Add image here */}
              <div className="bg-primary rounded-[24px] overflow-hidden border border-primary-foreground/10 flex h-36 mb-6">
                <div className="w-[45%] relative">
                  {!imageError && voucherDetails.image ? (
                    <img
                      src={voucherDetails.image}
                      alt={voucherDetails.rewardName}
                      className="w-full h-full object-cover select-none"
                      onError={handleImageError}
                      referrerPolicy="no-referrer"
                    />
                  ) : (
                    <div className="w-full h-full bg-tertiary flex items-center justify-center">
                      <img
                        src={theme?.data?.pointIcon}
                        alt={voucherDetails.rewardName}
                        className="w-16 h-16 object-contain select-none"
                      />
                    </div>
                  )}

                  {/* {voucherDetails && (
                    <div className="absolute top-2 left-2 bg-primary/90 backdrop-blur-sm px-2 py-1 rounded-lg">
                      <p className="text-[8px] font-bold text-tertiary leading-tight select-none">
                        {voucherDetails.voucherTypes === "percentage"
                          ? `${voucherDetails.value}% OFF`
                          : `${theme.data?.currency}${voucherDetails.value} OFF`}
                      </p>
                    </div>
                  )} */}
                </div>

                <div className="flex-1 p-4 flex flex-col">
                  <div>
                    <h4 className="text-primary-foreground font-bold text-xl select-none">
                      {voucherDetails.rewardName}
                    </h4>
                  </div>
                  <div>
                    <p className="text-sm font-normal text-primary-foreground select-none pt-[10px]">
                      {voucherDetails.valueType === "percentage"
                        ? `Enjoy ${voucherDetails.value}% OFF`
                        : `Enjoy ${theme.data?.currency}${voucherDetails.value} OFF`}
                    </p>
                  </div>
                </div>
              </div>

              <div className="border-b border-gray-300 opacity-40 pt-5" />

              <div className="space-y-8 flex flex-col">
                <div className="text-lg text-primary-foreground font-bold pt-4">
                  {voucherDetails.redemptionMethod === "points"
                    ? translate("PointsToRedeem")
                    : translate("CashToPurchase")}
                  <p className="text-base text-primary-foreground font-normal pt-2">
                    {voucherDetails.redemptionMethod === "points"
                      ? `${voucherDetails.pointPrice} Points`
                      : `RM${voucherDetails.cashPrice}`}
                  </p>
                </div>

                <div>
                  <p className="text-lg text-primary-foreground font-semibold">
                    {translate("ApplicableRestaurant")}
                  </p>
                  <p className="text-base text-primary-foreground font-normal">
                    {voucherDetails.isAllStore
                      ? `Participating MYSubway Restaurants`
                      : `${voucherDetails.storeName}`}
                  </p>
                </div>

                   {voucherDetails.howToRedeem.length > 0 && (
                  <Accordion
                    type="single"
                    collapsible
                    defaultValue="how-to-redeem"
                    className="w-full"
                  >
                    <AccordionItem value="how-to-redeem" className="border-0">
                      <AccordionTrigger className="py-0 text-lg text-primary-foreground font-semibold hover:no-underline">
                        {translate("HowToRedeem")}
                      </AccordionTrigger>
                      <AccordionContent className="pb-0">
                        <ol className="text-base text-primary-foreground font-normal list-decimal pl-6 space-y-2 mt-2">
                          {voucherDetails.howToRedeem.map((term, index) => (
                            <li key={index}>{term}</li>
                          ))}
                        </ol>
                      </AccordionContent>
                    </AccordionItem>
                  </Accordion>
                )}

                

                {voucherDetails.termAndCondition.length > 0 && (
                  <Accordion
                    type="single"
                    collapsible
                    defaultValue="terms-and-conditions"
                    className="w-full"
                  >
                    <AccordionItem value="terms-and-conditions" className="border-0">
                      <AccordionTrigger className="py-0 text-lg text-primary-foreground font-semibold hover:no-underline">
                        {translate("TermsAndConditions")}
                      </AccordionTrigger>
                      <AccordionContent className="pb-0">
                        <ol className="text-base text-primary-foreground font-normal list-decimal pl-6 space-y-2 mt-2">
                          {voucherDetails.termAndCondition.map((term, index) => (
                            <li key={index}>{term}</li>
                          ))}
                        </ol>
                      </AccordionContent>
                    </AccordionItem>
                  </Accordion>
                )}
              </div>
            </div>

            {voucherDetails.redemptionMethod === "points" ? (
              <div className="flex flex-row justify-between">
                {/* <div className="flex flex-col justify-between">
                  <div className="text-lg text-primary font-semibold">
                    {translate("Total")}:
                  </div>
                  <div className="text-2xl text-tertiary-foreground font-semibold">
                    {voucherDetails.pointPrice} {translate("Points")}
                  </div>
                </div> */}
                <Button
                  variant={"secondary"}
                  className={`w-full h-full py-4 rounded-full bg-tertiary text-quaternary-foreground border-secondary font-bold text-xl ${
                    hasInsufficientPoints
                      ? "grayscale cursor-not-allowed opacity-60"
                      : ""
                  }`}
                  onClick={handleConfirmRedemption}
                  disabled={hasInsufficientPoints}
                  type="button"
                >
                  Redeem Now
                </Button>
              </div>
            ) : (
              <div className="flex flex-row justify-between p-6">
                {/* <div className="flex flex-col justify-between">
                  <div className="text-lg text-primary font-semibold">
                    {translate("Total")}:
                  </div>
                  <div className="text-2xl text-tertiary-foreground font-semibold">
                    RM{voucherDetails.cashPrice}
                  </div>
                </div> */}
                <Button
                  variant={"secondary"}
                  className="w-full h-full py-4 rounded-full bg-tertiary text-quaternary-foreground border-secondary font-bold text-xl"
                  onClick={() => handleConfirmRedemption()}
                  type="button"
                >
                  {voucherDetails.redemptionMethod === "points"
                    ? translate("Redeem")
                    : translate("BuyNow")}
                </Button>
              </div>
            )}
          </div>
        </div>
      </div>

      <Dialog open={isRedeemDialogOpen} onOpenChange={setIsRedeemDialogOpen}>
        <DialogContent className="sm:max-w-xs bg-white rounded-3xl">
          <DialogHeader>
            <DialogTitle className="text-center text-2xl font-semibold text-gray-800">
              <div>
                <img
                  src="/images/TickRewards.svg"
                  alt="tick"
                  className="mx-auto w-full h-full px-16 object-cover"
                />
              </div>
            </DialogTitle>
          </DialogHeader>
          <div className="flex flex-col items-center space-y-4">
            <div className="flex flex-col gap-1">
              <p className="text-primary-foreground text-xl text-center font-bold">
                {translate("RedemptionSuccessful")}
              </p>
              <p className="text-primary-foreground text-base w-full text-center font-light px-2">
                {translate("NewVoucherAvailable")}
              </p>
            </div>
            <div className="flex flex-row gap-2 w-full px-4">
              <Button
                variant={"tertiary"}
                className="w-full bg-tertiary text-quaternary-foreground py-4 rounded-full text-base h-12"
                onClick={() => setIsRedeemDialogOpen(false)}
                type="button"
              >
                {translate("CloseVoucher")}
              </Button>
              {/* <Button
                variant={"secondary"}
                className="w-full bg-secondary text-primary py-4 rounded-full text-base h-12"
                onClick={handleUseNow}
                type="button"
              >
                {translate("UseNow")}
              </Button> */}
            </div>
            <PickupOrDelivery
              isOpen={showPickupDeliverySheet}
              onClose={() => setShowPickupDeliverySheet(false)}
              rewardOrderType={voucherDetails.orderTypes}
            />
            <SelectOutletSheet
              open={showOutletSheet}
              onClose={() => {
                setShowOutletSheet(false);
              }}
            />
            <SelectAddressSheet
              open={showDeliverySheet}
              onClose={() => {
                setShowDeliverySheet(false);
              }}
            />
          </div>
        </DialogContent>
      </Dialog>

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
          <div className="text-primary mx-auto text-center font-bold text-2xl">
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
              className="w-full h-12 rounded-full text-secondary bg-primary border border-secondary"
              onClick={() => {
                handleOrderType();
              }}
            >
              Yes
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
}

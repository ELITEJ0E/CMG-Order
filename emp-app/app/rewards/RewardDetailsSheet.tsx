import React, { useState } from "react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { toast } from "sonner";
import { api } from "@/trpc/react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { useRouter } from "next/navigation";
import { PickupOrDelivery } from "../home/PickupOrDelivery";
import { useAppContext } from "../context/AppContext";
import Cookies from "js-cookie";
import { ChevronDown, ChevronUp } from "lucide-react";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/ui/collapsible";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { TranslationKey } from "../context/LanguageContext/LanguageLabel";

type RewardDetailsSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  points: number | null;
  availablePoints: number;
  image: string;
  id: string;
  termAndCondition: string[];
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  minSpendingAmount?: number;
  uponRedemptionDays?: number;
  includeValidTime?: boolean;
  validEndAt?: string;
  validStartAt?: string;
  redemptionMethod: string;
  isAllStore: boolean;
  isAllMenuItem: boolean;
  orderTypes?: string[];
  cashPrice: string | null;
  valueType?: string;
  value?: number;
};

export const RewardDetailsSheet: React.FC<RewardDetailsSheetProps> = ({
  isOpen,
  onClose,
  title,
  points,
  availablePoints,
  image,
  id,
  termAndCondition,
  minSpendingAmount,
  uponRedemptionDays,
  includeValidTime,
  validEndAt,
  validStartAt,
  redemptionMethod,
  cashPrice,
  valueType,
  value,
}) => {
  const [showDeliverySheet, setShowDeliverySheet] = useState(false);
  const { translate } = useTranslation();
  const [isOpened, setIsOpen] = useState(false);
  const { orderType, storeId } = useAppContext();
  const account = Cookies.get("accountId");
  const utils = api.useUtils();
  const [imageError, setImageError] = useState(false);

  const handleImageError = () => {
    setImageError(true);
  };
  const lang = Cookies.get("lang") || "EN";

  const { data: voucherResponse, refetch: voucherRefetch } =
    api.post.getVouchers.useQuery(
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

        if (redemptionMethod === "points") {
          toast.success(translate("RedemptionSuccessful"));
          await voucherRefetch();
          setIsRedeemDialogOpen(true);
        } else if (redemptionMethod === "cash") {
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

  const handleUseNow = () => {
    if (!orderType) {
      setShowDeliverySheet(true);
    } else {
      const targetUrl =
        orderType === "pickup" ? "/pickup" : "/menu/delivery"; // /menu/pickup
      router.push(targetUrl);
    }
  };

  const [isRedeemDialogOpen, setIsRedeemDialogOpen] = useState(false);
  const router = useRouter();

  const { data: pointsData } = api.loyalty.getUserPoints.useQuery({
    accID: account || "",
  });

  const { data: accData } = api.loyalty.getLoyaltyAcc.useQuery({
    accID: account ?? "",
    brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  });

  const AccPoint = pointsData?.points.totalPoints || 0;
  const EWallet = accData?.account?.acc_wallet[0]?.walletValue ?? 0;

  const handleConfirmRedemption = () => {
    if (redemptionMethod === "points" && points !== null && AccPoint < points) {
      toast.error(translate("InsufficientPoints"));
      return;
    }

    console.log("redemptionMethod:s", redemptionMethod);

    // if (redemptionMethod === "points") {
    //   mutate({
    //     rewardId: id,
    //     accountId: account ?? "",
    //     quantity: 1,
    //     storeId: storeId ?? "",
    //     brandId: "MK",
    //     // paymentMethod: "points",
    //   });
    // } else if (redemptionMethod === "cash") {
    //   mutate({
    //     rewardId: id,
    //     accountId: account ?? "",
    //     quantity: 1,
    //     storeId: "hq",
    //     brandId: "MK",
    //     index: "FIUU",
    //   });
    // }
  };

  const formatDateTime = (dateStr?: string | Date): string => {
    if (!dateStr) return "";
    const date = new Date(dateStr);
    const datePart = date.toLocaleDateString("en-GB", {
      day: "numeric",
      month: "long",
      year: "numeric",
    });
    const timePart = date.toLocaleTimeString("en-GB", {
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

  const formatOrderType = (types: string[]): string => {
    if (types.length == 1) {
      return `${types[0]} only`;
    }
    if (types.length == 2) {
      return `${types[0]} and ${types[1]}`;
    }
    const last = types[types.length - 1];
    const initial = types.slice(0, -1).join(", ");
    return `${initial} and ${last}`;
  };

  const formatOrderTypeTranslated = (types: string[]): string => {
    const translatedTypes = types.map((type) =>
      translate(type as TranslationKey),
    );

    if (translatedTypes.length === 1) {
      return translate("ApplicableForOrderTypeOnly", {
        type: translatedTypes[0],
      });
    }

    if (translatedTypes.length === 2) {
      return translate("ApplicableForOrderTypeAnd", {
        type1: translatedTypes[0],
        type2: translatedTypes[1],
      });
    }

    const last = translatedTypes[translatedTypes.length - 1];
    const initial = translatedTypes.slice(0, -1).join(", ");
    return translate("ApplicableForOrderTypeMultiple", {
      types: `${initial} and ${last}`,
    });
  };

  const displayValue = () => {
    if (redemptionMethod === "points") {
      return (
        <>
          <span className="font-bold text-tertiary-foreground text-lg">
            {points}
          </span>
          <span className="text-primary text-xs"> {translate("Points")}</span>
        </>
      );
    } else if (redemptionMethod === "cash") {
      return (
        <>
          <span className="font-bold text-tertiary-foreground text-lg">
            RM {cashPrice}
          </span>
        </>
      );
    }
  };

  console.log("storeId being used for Reward Details Sheet", storeId ?? "");

  return (
    <>
      <Sheet open={isOpen} onOpenChange={onClose}>
        <SheetContent
          side="bottom"
          className=" h-2/3 p-0 bg-white mx-auto w-full max-w-md rounded-t-3xl overflow-hidden"
        >
          <div
            className="h-full overflow-y-auto"
            style={{ scrollbarWidth: "none" }}
          >
            <div className="flex flex-col p-6">
              <div className="flex justify-between items-center mx-auto mb-6">
                <h3 className="text-xl font-bold text-primary ">{title}</h3>
              </div>

              <div className="border-b border-gray-300 opacity-40 mb-3" />

              {/* Reward Card */}
              <div className="bg-white rounded-xl p-6 mb-2 w-full">
                {/* Add image here */}
                <div className=" flex flex-row rounded-2xl bg-gray-100 border-2 border-gray-200 mx-4 gap-4 relative">
                  <div>
                    <img
                      src={
                        !image || imageError ? "" : image
                      }
                      alt={`Voucher`}
                      className={`object-cover rounded-l-2xl ${
                        imageError ? "w-32 h-32" : "w-full h-full"
                      }`}
                      onError={handleImageError}
                    />
                  </div>
                  <div className="flex flex-col items-center justify-center">
                    <p className="text-primary text-xl font-bold w-full">
                      {title}
                    </p>
                    <p className="text-xs text-primary mb-1">
                      {valueType === "percentage"
                        ? `Enjoy ${value}% off your order`
                        : `Enjoy RM${value} off your order`}
                    </p>
                    <p className="font-semibold text-sm text-primary w-full mt-3">{`${translate(
                      "RedeemWith",
                    )}`}</p>
                    <p className="text-sm w-full">{displayValue()}</p>
                  </div>
                </div>
                <p className="text-xl text-primary font-bold justify-center px-5 pt-5">
                  {valueType === "percentage"
                    ? `${value}% OFF VOUCHER`
                    : `RM${value} OFF VOUCHER`}
                </p>
                <div></div>

                <div className="border-b border-gray-300 opacity-40 my-5" />

                <div className="space-y-8 flex flex-col">
                  <div>
                    <p className="text-lg text-primary font-semibold">
                      {valueType === "percentage"
                        ? translate("PointsToRedeem")
                        : translate("CashToPurchase")}
                    </p>
                    <p className="text-base text-primary font-normal">
                      RM{minSpendingAmount}
                    </p>
                  </div>
                  <div>
                    <p className="text-lg text-primary font-semibold">
                      {translate("MinSpendAmount")}
                    </p>
                    <p className="text-base text-primary font-normal">
                      RM{minSpendingAmount}
                    </p>
                  </div>
                  
                  <div className="border-b border-gray-300 opacity-40" />

                  <Collapsible open={isOpened} onOpenChange={setIsOpen}>
                    <div>
                      <div className="flex flex-row justify-between">
                        <div className="text-lg text-primary font-semibold">
                          {translate("TermsAndConditions")}
                        </div>
                        <CollapsibleTrigger asChild>
                          <div className="text-lg text-primary font-semibold">
                            {isOpened ? <ChevronUp /> : <ChevronDown />}
                          </div>
                        </CollapsibleTrigger>
                      </div>
                      <CollapsibleContent>
                        <ul className="text-base text-primary font-normal list-disc pl-6 space-y-2 mt-2">
                          {termAndCondition.map((term, index) => (
                            <li key={index}>{term}</li>
                          ))}
                        </ul>
                      </CollapsibleContent>
                    </div>
                  </Collapsible>
                </div>
              </div>

              <div className="border-b border-gray-300 opacity-40 mt-2 w-full" />

              {redemptionMethod === "points" ? (
                <div className="flex flex-row justify-between p-6">
                  <div className="flex flex-col justify-between">
                    <div className="text-lg text-primary font-semibold">
                      {translate("Total")}:
                    </div>
                    <div className="text-2xl text-tertiary-foreground font-semibold">
                      {points} {translate("Points")}
                    </div>
                    <div className="text-sm text-primary">
                      Points available:{" "}
                      {(availablePoints ?? 0).toLocaleString()}
                    </div>
                  </div>
                  <Button
                    variant={"secondary"}
                    className="my-auto px-10 py-6 bg-secondary text-primary rounded-full font-medium text-lg"
                    onClick={handleConfirmRedemption}
                    type="button"
                    isLoading={isPending}
                  >
                    {translate("Redeem")}
                  </Button>
                </div>
              ) : (
                <div className="flex flex-row justify-between p-6">
                  <div className="flex flex-col justify-between">
                    <div className="text-lg text-primary font-semibold">
                      {translate("Total")}:
                    </div>
                    <div className="text-2xl text-tertiary-foreground font-semibold">
                      RM{cashPrice}
                    </div>
                  </div>
                  <Button
                    variant={"secondary"}
                    className="my-auto px-10 py-6 bg-secondary text-primary rounded-full font-medium text-lg"
                    onClick={() => handleConfirmRedemption()}
                    type="button"
                    isLoading={isPending}
                  >
                    {redemptionMethod === "points"
                      ? translate("Redeem")
                      : translate("BuyNow")}
                  </Button>
                </div>
              )}
            </div>
          </div>
        </SheetContent>
      </Sheet>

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
              <p className="text-primary text-xl text-center font-bold">
                {translate("RedemptionSuccessful")}
              </p>
              <p className="text-primary text-base w-full text-center font-light px-2">
                {translate("NewVoucherAvailable")}
              </p>
            </div>
            <div className="flex flex-row gap-2 w-full px-4">
              <Button
                variant={"tertiary"}
                className="w-full bg-tertiary text-primary py-4 rounded-full text-base h-12"
                onClick={() => setIsRedeemDialogOpen(false)}
                type="button"
              >
                {translate("CloseVoucher")}
              </Button>
              <Button
                variant={"secondary"}
                className="w-full bg-secondary text-primary py-4 rounded-full text-base h-12"
                onClick={handleUseNow}
                type="button"
              >
                {translate("UseNow")}
              </Button>
            </div>
            <PickupOrDelivery
              isOpen={showDeliverySheet}
              onClose={() => setShowDeliverySheet(false)}
            />
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
};

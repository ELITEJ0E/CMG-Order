import React, { useEffect, useState } from "react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { useAppContext } from "../context/AppContext";
import { useRouter } from "next/navigation";
import { PickupOrDelivery } from "../home/PickupOrDelivery";
import { ChevronDown, ChevronLeft, ChevronUp } from "lucide-react";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/ui/collapsible";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import Cookies from "js-cookie";
import { TranslationKey } from "../context/LanguageContext/LanguageLabel";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { SelectOutletSheet } from "../cart/SelectOutletSheet";
import { SelectAddressSheet } from "../cart/SelectAddressSheet";
import { set } from "date-fns";

type VoucherDetailsSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  name: string;
  image: string;
  rewardName: string;
  storeName: string;
  valueType: string;
  voucherTypes: string;
  validityStartAt: string;
  validityEndAt: string;
  includeRewardValidTime: boolean;
  value: number;
  cashPrice: number | null | string;
  pointPrice: number;
  minSpendingAmount: number;
  orderTypes: string[];
  isAllStore: boolean;
  termAndCondition: string[];
  redemptionMethod: string;
  rpTransactionId: string | null;
};

export const VoucherDetailsSheet: React.FC<VoucherDetailsSheetProps> = ({
  isOpen,
  onClose,
  name,
  image,
  minSpendingAmount,
  orderTypes,
  voucherTypes,
  storeName,
  isAllStore,
  termAndCondition,
  validityStartAt,
  validityEndAt,
  redemptionMethod,
  rpTransactionId,
  includeRewardValidTime,
  valueType,
  value,
  cashPrice,
  pointPrice,
  rewardName,
}) => {
  const { translate } = useTranslation();
  const [showQR, setShowQR] = useState(false);
  const [isOpened, setIsOpen] = useState(false);
  const [imageError, setImageError] = useState(false);
  const [isShowDialog, setIsShowDialog] = useState(false);

  const handleImageError = () => {
    setImageError(true);
  };

  const toggleCode = () => {
    setShowQR(!showQR);
  };

  const router = useRouter();

  const {
    orderType,
    setOrderType,
    cart,
    setCart,
    selectedPickupOutlet,
    selectedDeliveryAddress,
  } = useAppContext();

  const [showDeliverySheet, setShowDeliverySheet] = useState(false);

  const [orderTypeLabel, setOrderTypeLabel] = useState("");

  const [showOutletSheet, setShowOutletSheet] = useState(false);

  const [showPickupDeliverySheet, setShowPickupDeliverySheet] = useState(false);

  // const language = Cookies.get("lang") || "EN";
  const rewardOrderType = (orderTypes ?? []).join(", ");

  const rewardImage = process.env.NEXT_PUBLIC_REWARD_BUCKET;

  useEffect(() => {
    if (!isOpen) return;

    const onPopState = () => {
      onClose(); // ✅ close the sheet properly
    };

    window.history.pushState({ sheet: true }, "");
    window.addEventListener("popstate", onPopState);

    return () => {
      window.removeEventListener("popstate", onPopState);
    };
  }, [isOpen, onClose]);

  const goToReward = () => {
    router.push(`/rewards/transaction?receiptId=${rpTransactionId}`);
  };

  const handleUseNow = () => {
    if (!orderType) {
      setShowPickupDeliverySheet(true);
    } else {
      if (orderTypes.includes(orderType)) {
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

  const handleOrderType = () => {
    setOrderType(rewardOrderType.toLowerCase());
    const targetUrl =
      rewardOrderType.toLowerCase() === "pickup"
        ? "/pickup" // /menu/pickup
        : "/menu/delivery";
    if (cart.length > 0) {
      setCart([]);
    }
    router.push(targetUrl);
  };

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

  // const displayValue = () => {
  //   if (redemptionMethod === "points") {
  //     return (
  //       <>
  //         <span className="font-bold text-tertiary-foreground text-lg">
  //           {pointPrice}
  //         </span>
  //         <span className="text-primary text-xs"> {translate("Points")}</span>
  //       </>
  //     );
  //   } else if (redemptionMethod === "cash") {
  //     return (
  //       <>
  //         <span className="font-bold text-tertiary-foreground text-lg">
  //           RM {cashPrice}
  //         </span>
  //       </>
  //     );
  //   }
  // };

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

  const defaultRewardImage =
    voucherTypes?.toLowerCase() === "discount"
      ? "reward_default_discount.jpg"
      : "reward_default_free_delivery.jpg";

  const normalizeText = (text: string) =>
    text
      .replace(/\s*’\s*/g, "’") // remove spaces around ’
      .replace(/[’‘]/g, "'"); // optional: convert to '

  return (
    <Sheet open={isOpen} onOpenChange={onClose}>
      <SheetContent
        side="bottom"
        className="h-full p-0 bg-white mx-auto w-full max-w-md rounded-t-3xl overflow-hidden"
      >
        <div
          className="h-full overflow-y-auto"
          style={{ scrollbarWidth: "none" }}
        >
          <div className="flex flex-col p-6">
            <div className="top-0 z-50 text-primary p-4 flex items-center min-h-16 justify-between">
              <ChevronLeft
                className="w-6 h-6 cursor-pointer"
                onClick={onClose}
              />
              <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-bold font-primary">
                {translate("VoucherDetails")}
              </h1>
            </div>

            <div className="border-b border-gray-300 opacity-40 mb-3" />

            {/* Voucher Display */}
            <div className="bg-white rounded-xl p-6 mb-2">
              <div className="flex bg-gray-100 rounded-[20px] border border-solid border-gray-200 items-center justify-center mb-4 overflow-hidden h-32 relative">
                {!image ? (
                  <div
                    className="w-2/5 h-full flex flex-col justify-between mr-3 relative overflow-hidden"
                    style={{
                      backgroundImage: `url(${
                        imageError || !image
                          ? `${rewardImage}/${defaultRewardImage}`
                          : `${rewardImage}/${image}`
                      })`,
                      backgroundSize: "cover",
                      backgroundPosition: "center",
                    }}
                  >
                    {voucherTypes?.toLowerCase() === "discount" && (
                      <>
                        {valueType?.toLowerCase() === "absolute" ? (
                          <span className="absolute top-3 left-4 text-quaternary-foreground text-lg font-bold">
                            RM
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
                  <div className="w-2/5 h-full flex flex-col justify-between mr-3 relative">
                    {/* <img
                      src={
                        !image || imageError
                          ? "/images/mk_order_na.svg"
                          : `${rewardImage}/${image}`
                      }
                      alt={`Voucher`}
                      className={`object-cover rounded-l-2xl w-full h-full`}
                      onError={handleImageError}
                    /> */}
                  </div>
                )}

                <div className="flex flex-col justify-center p-3 flex-1 min-w-0 bg-gray-100">
                  <h4 className="text-base font-bold text-primary whitespace-normal break-words">
                    {rewardName ?? ""}
                  </h4>
                  <p className="text-xs text-primary mb-1">
                    {valueType === "percentage"
                      ? `Enjoy ${value}% off your order`
                      : `Enjoy RM${value} off your order`}
                  </p>

                  {/* <p className="font-semibold text-sm text-primary w-full mt-3">{`${translate(
                    "RedeemWith",
                  )}`}</p>
                  <p className="text-sm w-full">{displayValue()}</p> */}
                </div>
              </div>
              <p className="text-xl text-primary font-bold justify-center pt-5">
                {rewardName ?? ""}
              </p>

              {/* Code Display Section */}
              <div className="border-b border-gray-300 opacity-40 my-8" />

              <div className="space-y-8">
                {minSpendingAmount !== 0 && (
                  <div>
                    <p className="text-lg text-primary font-semibold">
                      {translate("MinSpendAmount")}
                    </p>
                    <p className="text-base text-primary font-normal">
                      RM{minSpendingAmount ?? 0}
                    </p>
                  </div>
                )}
                <div>
                  <p className="text-lg text-primary font-semibold">
                    {translate("ValidPeriod")}
                  </p>
                  <p className="text-base text-primary font-normal">
                    {includeRewardValidTime
                      ? `${formatDateTime(validityStartAt)} - ${formatDateTime(
                          validityEndAt,
                        )}`
                      : `${formatDateOnly(validityStartAt)} - ${formatDateOnly(
                          validityEndAt,
                        )}`}
                  </p>
                </div>

                <div>
                  <p className="text-lg text-primary font-semibold">
                    {translate("ApplicableRestaurant")}
                  </p>
                  <p className="text-base text-primary font-normal">
                    {isAllStore ? `All Stores` : `${storeName}`}
                  </p>
                </div>

                <div>
                  <p className="text-lg text-primary font-semibold">
                    {translate("OrderType")}
                  </p>
                  <p className="text-base text-primary font-normal">
                    {rewardOrderType?.toUpperCase()}
                  </p>
                </div>

                <div>
                  <p className="text-lg text-primary font-semibold">
                    {translate("RedemptionMethod")}
                  </p>
                  <p className="text-base text-primary font-normal">
                    {redemptionMethod?.toUpperCase()}
                  </p>
                </div>

                {termAndCondition?.length > 0 && (
                  <div>
                    <div className="border-b border-gray-300 opacity-40 mb-4" />
                    <div>
                      <Collapsible open={isOpened} onOpenChange={setIsOpen}>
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
                            {/* {orderTypes && orderTypes.length > 0 && (
                          <li>{formatOrderTypeTranslated(orderTypes)}</li>
                        )}
                        {isAllStore == true ? (
                          <li>{translate("ApplicableForAllStores")}</li>
                        ) : (
                          <li>
                            {translate("ApplicableForSelectedStoresOnly")}
                          </li>
                        )}
                        {isAllMenuItem ? (
                          <li>{translate("ApplicableForAllProducts")}</li>
                        ) : (
                          <li>
                            {translate("ApplicableForSelectedProductsOnly")}
                          </li>
                        )} */}
                            {(termAndCondition ?? []).map((term, index) => (
                              <li key={index}>{normalizeText(term)}</li>
                            ))}
                          </ul>
                        </CollapsibleContent>
                      </Collapsible>
                    </div>
                  </div>
                )}

                <div className="border-b border-gray-300 opacity-40" />
                {redemptionMethod?.toLowerCase() === "cash" && (
                  <Button
                    type="button"
                    variant={"secondary"}
                    className="mt-6 text-primary py-2 rounded-full font-normal text-base"
                    onClick={() => {
                      goToReward();
                    }}
                  >
                    {translate("ViewTransaction")}
                  </Button>
                )}
              </div>
            </div>
            <div>
              <p className="text-base text-primary font-semibold text-center">{`Redeem at counter or Redeem through "Pick Up"`}</p>
            </div>
            {/* <Button
              type="button"
              variant={"secondary"}
              className="mt-6 w-full bg-primary text-secondary py-4 rounded-full font-medium text-lg"
              onClick={() => {
                // Navigate to the appropriate page based on saved preference
                handleUseNow();
              }}
            >
              {translate("UseNow")}
            </Button>  */}
            <PickupOrDelivery
              isOpen={showPickupDeliverySheet}
              onClose={() => setShowPickupDeliverySheet(false)}
              rewardOrderType={orderTypes}
            />
            <SelectOutletSheet
              open={showOutletSheet}
              onClose={() => {
                setShowOutletSheet(false);
                onClose();
              }}
            />
            <SelectAddressSheet
              open={showDeliverySheet}
              onClose={() => {
                setShowDeliverySheet(false);
                onClose();
              }}
            />
          </div>
        </div>
      </SheetContent>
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
              className="w-full h-12 rounded-full text-primary bg-secondary border border-secondary"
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
    </Sheet>
  );
};

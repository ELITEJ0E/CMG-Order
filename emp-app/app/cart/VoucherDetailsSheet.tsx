import React, { useState } from "react";
import { Sheet, SheetContent } from "@/components/ui/sheet";
import { useAppContext } from "../context/AppContext";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { TranslationKey } from "../context/LanguageContext/LanguageLabel";
import { Button } from "@/components/ui/button";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/ui/collapsible";
import { ChevronDown, ChevronUp } from "lucide-react";

type VoucherDetailsSheetProps = {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  rewardName: string;
  image: string;
  id: string;
  termAndCondition: string[];
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  minSpendingAmount?: number;
  includeValidTime?: boolean;
  validEndAt: string;
  validStartAt: string;
  storeName: string;
  orderTypes: string[];
  value?: number;
  valueType?: string;
  isAllStore: boolean;
  voucherTypes?: string;
};

export const VoucherDetailsSheet: React.FC<VoucherDetailsSheetProps> = ({
  isOpen,
  onClose,
  rewardName,
  title,
  image,
  termAndCondition,
  minSpendingAmount,
  includeValidTime,
  validEndAt,
  validStartAt,
  orderTypes,
  value,
  valueType,
  isAllStore,
  storeName,
  voucherTypes,
}) => {
  const { translate } = useTranslation();
  const { storeId } = useAppContext();
  const [imageError, setImageError] = useState(false);
  const [isOpened, setIsOpen] = useState(false);
  const rewardOrderType = orderTypes.join(", ");
  const rewardImage = process.env.NEXT_PUBLIC_REWARD_BUCKET;

  const defaultRewardImage =
    voucherTypes?.toLowerCase() === "discount"
      ? "reward_default_discount.jpg"
      : "reward_default_free_delivery.jpg";

  const handleImageError = () => {
    setImageError(true);
  };

  // function formatPaymentMethod(method: string): string {
  //   const upperMethod = method.toUpperCase();

  //   if (upperMethod.includes("TNG")) {
  //     return "Touch n Go";
  //   } else if (upperMethod.includes("BANK")) {
  //     return "Online Banking";
  //   } else if (
  //     upperMethod.includes("CREDIT") ||
  //     upperMethod.includes("DEBIT")
  //   ) {
  //     return "Credit Card/Debit Card";
  //   } else {
  //     return method; // fallback
  //   }
  // }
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
      hour12: true,
    });
    return `${datePart} ${timePart}`;
  };

  const formatDateOnly = (dateStr?: string | Date): string => {
    if (!dateStr) return "";
    return new Date(dateStr).toLocaleDateString("en-GB", {
      day: "numeric",
      month: "long",
      year: "numeric",
    });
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

  return (
    <>
      <Sheet open={isOpen} onOpenChange={onClose}>
        <SheetContent
          side="bottom"
          className=" h-full p-0 bg-white mx-auto w-full max-w-md rounded-t-3xl overflow-hidden"
        >
          <div
            className="h-full overflow-y-auto"
            style={{ scrollbarWidth: "none" }}
          >
            <div className="flex flex-col pt-4 pb-2 px-4">
              <div className="flex justify-center items-center mb-4">
                <h3 className="text-xl font-bold text-primary">T&C</h3>
              </div>

              {/* Close Button absolute top right */}
              <Button
                variant="ghost"
                size="icon"
                className="absolute top-4 right-4 w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 z-10"
                onClick={(e) => {
                  e.stopPropagation(); // Prevent event bubbling
                  onClose();
                }}
              >
                <span className="text-gray-600 text-2xl leading-none">×</span>
              </Button>

              {/* Reward Card */}
              <div className="bg-white rounded-xl p-6 mb-2">
                {/* Add image here */}
                <div className="flex bg-gray-100 rounded-[20px] border border-solid border-gray-200 items-center justify-center mb-4 overflow-hidden h-32 relative">
                  {!image ? (
                    <div
                      className="w-3/4 h-full flex flex-col justify-between mr-3 relative overflow-hidden"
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
                    <div className="w-3/4 h-full flex flex-col justify-between mr-3 relative">
                      <img
                        src={
                          !image || imageError
                            ? ""
                            : `${rewardImage}/${image}`
                        }
                        alt={`Voucher`}
                        className={`object-cover rounded-l-2xl w-full h-full`}
                        onError={handleImageError}
                      />
                    </div>
                  )}

                  <div className="flex flex-col justify-center items-start p-3 w-full bg-gray-100">
                    <div className="relative w-[150px]">
                      <h4 className="text-lg font-bold text-primary whitespace-normal break-words">
                        {rewardName ?? ""}
                      </h4>
                    </div>
                    <div className="flex flex-row gap-1 w-[150px] truncate">
                      <p className="text-xs text-primary mb-1">
                        {valueType === "percentage"
                          ? `Enjoy ${value}% off your order`
                          : `Enjoy RM${value} off your order`}
                      </p>
                    </div>

                    {/* <p className="font-semibold text-sm text-primary w-full mt-3">{`${translate(
                    "RedeemWith",
                  )}`}</p>
                  <p className="text-sm w-full">{displayValue()}</p> */}
                  </div>
                </div>
                <p className="text-xl text-primary font-bold justify-center pt-5">
                  {rewardName ?? ""}
                </p>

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
                      {"Participating MYSubway Restaurants"}
                    </p>
                    <p className="text-base text-primary font-normal">
                      {isAllStore ? `All Stores` : `${storeName ?? ""}`}
                    </p>
                  </div>

                  <div>
                    <p className="text-lg text-primary font-semibold">
                      {translate("OrderType")}
                    </p>
                    <p className="text-base text-primary font-normal">
                      {rewardOrderType.toUpperCase()}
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
                                <li key={index}>{term}</li>
                              ))}
                            </ul>
                          </CollapsibleContent>
                        </Collapsible>
                      </div>
                    </div>
                  )}
                </div>
              </div>
            </div>
          </div>
        </SheetContent>
      </Sheet>
    </>
  );
};

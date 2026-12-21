"use client";

import { useState } from "react";
import { useTheme } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";

type VoucherCardProps = {
  voucher: {
    voucherDetailsId: string;
    name: string;
    id: string;
    title: string;
    expiredAt: string;
    value: number;
    valueType: string;
    isAllPaymentMethod: boolean;
    paymentMethod: string[];
    isAllStore: boolean;
    isAllMenuItem: boolean;
    menuItemCodes: string[];
    orderType: string[];
    minSpendingAmount: number;
    cashPrice: string;
    pointPrice: number;
    pointsCost?: number;
    redemptionMethod: string;
    termAndCondition: string[];
    howToRedeem: string[];
    imageUrlVoucher: string;
    imageUrlOrder: string;
    voucherTypes: string;
    IssuedMethod: string;
    rewardCatalogue: {
      catalogueCategory: {
        type: string;
      };
    };
    voucherValidityStore: {
      uponRedemptionDays: number | null;
      includeValidTime: boolean;
      validityEndAt: string;
      validityStartAt: string;
      storeId: string[];
      storeName: string;
    }[];
    voucherLanguage: {
      translatedPaymentMethod: string[];
      translatedTNC: string[];
      translatedHTR: string[];
    }[];
    voucherTransaction: {
      rpTransactionId: string | null;
    }[];
  };
  isExpanded: boolean;
  onToggle: () => void;
  onUseNow: () => void;
};

type Reward = {
  id: string;
  name: string;
  imageUrlReward: string;
  imageUrlVoucher: string;
  cashPrice: string | null;
  points: number | null;
  value: number;
  valueType: string;
  maxCapped: number | null;
  redemptionMethod: string;
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  termAndCondition: string[];
  orderTypes: string[];
  isAllStore: boolean;
  isMenuItem: boolean;
  isAllMenuItem: boolean;
  menuItemCodes: string[] | null;
  deliveryFee: string | null;
  deliveryDistanceLimit: string | null;
  minSpendingAmount: number;
  expiredAt: string;
  voucherTypes: string;
  includeValidTime: boolean;
  validStartAt: string;
  validEndAt: string;
  uponRedemptionDays: number;
};

type RewardCardProps = {
  reward: Reward;
  onPress?: () => void;
  isInsufficientPoints?: boolean;
};

type History = {
  id: string;
  value: number;
  name: string;
  valueType: string;
  voucherTypes: string;
  status: string;
  expiredAt: string;
  imageUrlOrder: string;
  redemptionMethod: string;
  updatedAt: string;
};

type HistoryCardProps = {
  history: History;
};

const REWARD_BUCKET = process.env.NEXT_PUBLIC_REWARD_BUCKET || "";

// Horizontal layout for Vouchers
export const OfferCard: React.FC<VoucherCardProps> = ({
  voucher,
  isExpanded,
  onToggle,
  onUseNow,
}) => {
  const theme = useTheme();
  const [imageError, setImageError] = useState(false);
  const name = voucher.name;
  const image = voucher.imageUrlOrder || voucher.imageUrlVoucher;
  const storeName = voucher.voucherValidityStore[0]?.storeName;

  return (
    <Accordion
      type="single"
      collapsible
      value={isExpanded ? "details" : ""}
      onValueChange={(value) => {
        if ((value === "details") !== isExpanded) onToggle();
      }}
      className="w-full overflow-hidden rounded-[20px] border border-[#d8d8d8] bg-primary shadow-sm"
    >
      <AccordionItem value="details" className="border-0">
      <AccordionTrigger className="min-h-[150px] w-full items-stretch p-0 text-left hover:no-underline [&>svg]:mb-3 [&>svg]:mr-3 [&>svg]:h-5 [&>svg]:w-5 [&>svg]:self-end [&>svg]:text-tertiary">
        <div className="flex min-h-[150px] w-[40%] shrink-0 items-center justify-center overflow-hidden bg-tertiary">
          {!imageError && image ? (
            <img
              src={image}
              alt=""
              className="h-full min-h-[150px] w-full object-cover"
              onError={() => setImageError(true)}
              referrerPolicy="no-referrer"
            />
          ) : (
            <img
              src={theme?.data?.pointIcon}
              alt=""
              className="h-12 w-12 object-contain"
            />
          )}
        </div>
        <div className="flex min-w-0 flex-1 flex-col justify-between px-3 py-3">
          <h3 className="line-clamp-3 text-base font-bold leading-tight text-primary-foreground">
            {name}
          </h3>
          <span className="mt-2 flex items-center justify-end text-sm font-semibold text-primary-foreground">
            View T&amp;Cs
          </span>
        </div>
      </AccordionTrigger>
      <AccordionContent className="border-t border-[#d8d8d8]">
            <div className="space-y-4 px-4 pb-4 pt-3">
              <section>
                <h4 className="text-base font-bold text-primary-foreground">
                  Applicable Restaurant
                </h4>
                <p className="mt-1 text-sm text-primary-foreground">
                  {voucher.isAllStore ? "All" : storeName || "Participating restaurants"}
                </p>
              </section>
              <section>
                <h4 className="text-base font-bold text-primary-foreground">
                  How to Redeem
                </h4>
                <p className="mt-1 text-sm text-primary-foreground">
                  {voucher.title || "Use this voucher at checkout."}
                </p>
              </section>
              <section>
                <h4 className="text-base font-bold text-primary-foreground">
                  Terms and Conditions
                </h4>
                <ul className="mt-1 list-disc space-y-1 pl-5 text-sm text-primary-foreground">
                  {(voucher.voucherLanguage[0]?.translatedTNC ??
                    voucher.termAndCondition ?? []).map((term, index) => (
                    <li key={`${voucherIdForCard(voucher)}-${index}`}>{term}</li>
                  ))}
                </ul>
              </section>
              <Button
                type="button"
                variant="default"
                onClick={(event) => {
                  event.stopPropagation();
                  onUseNow();
                }}
                className="h-12 w-full rounded-full text-base font-bold text-primary-foreground hover:bg-tertiary-foreground/90"
              >
                Use Now
              </Button>
            </div>
      </AccordionContent>
      </AccordionItem>
    </Accordion>
  );
};

function voucherIdForCard(voucher: VoucherCardProps["voucher"]) {
  return voucher.voucherDetailsId || voucher.id || voucher.name;
}

// Grid layout for Rewards
export const RewardCard: React.FC<RewardCardProps> = ({
  reward,
  onPress,
  isInsufficientPoints = false,
}) => {
  const theme = useTheme();
  const [imageError, setImageError] = useState(false);
  const name = reward.name;
  const imageUrlVoucher = reward.imageUrlVoucher;

  const handleImageError = () => {
    setImageError(true);
  };

  const handleClick = () => {
    if (!reward.id) return;
    if (onPress) {
      onPress();
    }
  };

  const getImageSrc = () => {
    if (!imageError && imageUrlVoucher) {
      return imageUrlVoucher;
    }
    return `${REWARD_BUCKET}/reward_image.svg`;
  };

  return (
    <div
      onClick={handleClick}
      className={`bg-primary border border-primary-foreground/20 rounded-[20px] overflow-hidden cursor-pointer active:scale-[0.98] transition-transform flex flex-col items-center w-full max-w-[175px] h-[194px] ${
        isInsufficientPoints ? "grayscale-[80%] opacity-90" : ""
      }`}
    >
      <div className="w-full h-[100px] flex items-center justify-center overflow-hidden bg-tertiary">
        <img
          src={getImageSrc()}
          alt={name}
          className="w-full h-full object-cover select-none"
          onError={handleImageError}
          referrerPolicy="no-referrer"
        />
      </div>

      <div className="w-full flex-1 p-2 flex flex-col items-center justify-center gap-1.5 min-h-0">
        <div className="bg-tertiary rounded-full px-3 py-1 flex items-center justify-center flex-shrink-0">
          <span className="text-primary text-xs font-bold whitespace-nowrap">
            {reward.points || 0} pts
          </span>
        </div>

        <p className="text-primary-foreground w-full text-sm font-bold text-center leading-5 line-clamp-2 px-1 break-words">
          {reward.name}
        </p>
      </div>
    </div>
  );
};

export const HistoryCard: React.FC<HistoryCardProps> = ({ history }) => {
  const theme = useTheme();
  const [isSheetOpen, setIsSheetOpen] = useState(false);
  const [imageError, setImageError] = useState(false);
  const name = history.name;
  const value = history.value;
  const voucherTypes = history.voucherTypes;
  const imageUrlVoucher = history.imageUrlOrder;
  const rewardImage = process.env.NEXT_PUBLIC_REWARD_BUCKET;
  const currency = theme.data?.currency ?? "RM";

  const handleImageError = () => {
    setImageError(true);
  };

  const defaultRewardImage =
    voucherTypes?.toLowerCase() === "discount"
      ? "reward_default_discount.jpg"
      : "reward_default_free_delivery.jpg";

  return (
    <>
      <div
        onClick={() => setIsSheetOpen(true)}
        className="bg-primary rounded-[24px] overflow-hidden shadow-sm border border-primary-foreground/10 flex h-36 cursor-pointer active:scale-[0.98] transition-transform grayscale select-none"
      >
        <div className="w-[45%] relative">
          {!imageError && imageUrlVoucher ? (
            <img
              src={imageUrlVoucher}
              alt={name}
              className="w-full h-full object-contain select-none"
              onError={handleImageError}
              referrerPolicy="no-referrer"
            />
          ) : (
            <div className="w-full h-full bg-tertiary flex items-center justify-center">
              <img
                src={theme?.data?.pointIcon}
                alt={name}
                className="w-16 h-16 object-contain select-none"
              />
            </div>
          )}
        </div>

        <div className="flex-1 p-4 flex flex-col">
          <div>
            <h4 className="text-primary-foreground font-bold text-xl select-none">
              {name}
            </h4>
            <p className="text-primary-foreground text-sm mt-1 select-none">
              {history.valueType === "percentage"
                ? `Enjoy ${value}% off your order`
                : `Enjoy ${currency} ${value} off your order`}
            </p>
          </div>
        </div>
      </div>
    </>
  );
};

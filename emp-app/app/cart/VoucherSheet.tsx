"use client";

import type React from "react";
import { use, useEffect, useState } from "react";
import { ChevronRight } from "lucide-react";
import { Button } from "@/components/ui/button";
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { cn } from "@/lib/utils";
import { storeVoucherCartItems } from "@/lib/voucherFlow";
import { api } from "@/trpc/react";
import type { StoreVoucher } from "@/server/api/routers/post";
import { useAppContext } from "../context/AppContext";
import { toast } from "sonner";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { Input } from "@/components/ui/input";
import { VoucherDetailsSheet } from "./VoucherDetailsSheet";
import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogHeader,
  DialogClose,
} from "@/components/ui/dialog";
import LoadingAnimation from "@/components/loadingAnimation";

interface VoucherCardProps {
  id: string;
  value: number;
  isMenuItem: boolean;
  validUntil: string;
  image: string;
  voucherTypes: string;
  isSelected: boolean;
  campaignId: string;
  onSelect: (
    id: string,
    isTiedToMenu: boolean,
    amount: number,
    promoCode?: string,
    name?: string,
    valueType?: string,
    menuItemCodes?: string[],
    maxCapped?: number,
  ) => void;
  // ADD: New prop for T&C click handler
  onTCClick: (voucherId: string) => void;
  promoCode?: string;
  menuItems?: string[];
  subtotal?: number;
  name: string;
  valueType: string;
  menuItemCodes?: string[];
  maxCapped?: number;
}

const VoucherCartCard: React.FC<VoucherCardProps> = ({
  id,
  value,
  isMenuItem,
  validUntil,
  image,
  isSelected,
  onSelect,
  voucherTypes,
  onTCClick, // ADD: Accept the T&C click handler
  name,
  maxCapped,
  menuItemCodes,
  campaignId,
  valueType,
  promoCode,
}) => {
  const [imageError, setImageError] = useState(false);
  const rewardImage = process.env.NEXT_PUBLIC_REWARD_BUCKET;
  const defaultRewardImage =
    voucherTypes?.toLowerCase() === "discount"
      ? "reward_default_discount.jpg"
      : "reward_default_free_delivery.jpg";

  console.log(isSelected, "isSelected");

  const handleImageError = () => {
    setImageError(true);
  };

  const handleClick = () => {
    onSelect(
      id,
      isMenuItem,
      value,
      promoCode,
      name,
      valueType,
      menuItemCodes,
      maxCapped,
    );
  };

  // ADD: Handle T&C button click
  const handleTCClick = (e: React.MouseEvent) => {
    e.stopPropagation(); // Prevent triggering the card selection
    onTCClick(id);
  };

  return (
    <div className="flex flex-col px-4 mb-4 justify-center w-full">
      <div
        className="rounded-xl flex flex-col justify-start items-center mx-auto w-full px-4 relative"
        onClick={handleClick}
      >
        <div className="flex flex-row items-center gap-3 mt-2 w-full">
          {/* Voucher Card */}

          <div className="flex bg-gray-100 rounded-[20px] border border-solid border-gray-200 items-center justify-center mb-4 overflow-hidden h-32 relative w-full">
            {/* Voucher Image / Badge */}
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
                    {valueType.toLowerCase() === "absolute" ? (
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
                  src={!image || imageError ? "" : `${rewardImage}/${image}`}
                  alt={`Voucher`}
                  className={`object-cover rounded-l-2xl w-full h-full`}
                  onError={handleImageError}
                />
              </div>
            )}

            {/* Text */}
            <div className="flex flex-col justify-center items-start p-3 w-full bg-gray-100">
              <div className="relative w-[150px]">
                <h4 className="text-lg font-bold text-primary whitespace-normal break-words">
                  {name ?? ""}
                </h4>
              </div>
              <div className="flex flex-row gap-1 w-[150px] truncate">
                <p className="text-xs text-primary mb-1">
                  {valueType === "percentage"
                    ? `Enjoy ${value}% off your order`
                    : `Enjoy RM${value} off your order`}
                </p>
              </div>
            </div>
          </div>

          {/* Radio (Outside Card) */}
          <input
            type="radio"
            checked={isSelected}
            className="w-5 h-5 accent-primary"
          />
        </div>

        <div className="text-primary text-xs opacity-80 flex justify-between items-center w-full mt-2">
          <div className="flex items-center gap-1 mr-4">
            <img
              src="/images/VoucherClock.svg"
              alt="clock"
              className="size-4"
            />
            <p className="pr-6">Valid Till {validUntil}</p>
          </div>
          <div>
            <Button
              variant="link"
              size="sm"
              className="text-primary pl-14"
              onClick={handleTCClick}
            >
              View T&C
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};

interface VoucherSheetProps {
  promoCode: string | null;
  onVoucherSelect: (amount: number) => void;
  subtotal: number;
}

const VoucherSheet: React.FC<VoucherSheetProps> = ({
  promoCode,
  onVoucherSelect,
  subtotal,
}) => {
  const [selectedVoucherId, setSelectedVoucherId] = useState<
    string | undefined
  >(undefined);
  const [selectedVoucher, setSelectedVoucher] = useState<
    StoreVoucher | undefined
  >(undefined);
  const [isOpen, setIsOpen] = useState(false);
  const [isSuccessDialogOpen, setIsSuccessDialogOpen] = useState(false);
  const [isFailedDialogOpen, setIsFailedDialogOpen] = useState(false);
  const [failedMessage, setFailedMessage] = useState("");
  const [failedMessageTitle, setFailedMessageTitle] = useState("");
  const account = Cookies.get("accountId");
  const {
    storeId,
    cart,
    orderType,
    voucherDiscount,
    deliveryFee,
    deliveryDistance,
    setVoucherDiscount,
    setVoucherAmount,
    selectedVouchers,
    setSelectedVouchers,
    setValueType,
    setRewardType,
    setMaxCapped,
    setMenuItemCodes,
  } = useAppContext();
  const [dialogVoucher, setDialogVoucher] = useState<{
    discount: number;
    valueType: string;
  }>({
    discount: 0,
    valueType: "",
  });

  const { data: voucherResponse, isLoading: isVoucherLoading } =
    api.post.getStoreVouchers.useQuery(    {
        accountId: "",
        storeId: "",
        orderType: "",
        subtotal: subtotal ?? 0,
        grandTotal: (subtotal ?? 0) + (deliveryFee ?? 0),
        brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        lang: "en",
        cartItems: storeVoucherCartItems(cart),
      },);
  const [voucherCode, setVoucherCode] = useState("");
  const [promoCodes, setPromoCode] = useState("");
  const [isSheetOpen, setIsSheetOpen] = useState(false);
  const [valueTypes, setValueTypes] = useState("");
  const [displayDiscount, setDisplayDiscount] = useState(0);
  // ADD: State to track which voucher's details to show
  const [selectedVoucherForDetails, setSelectedVoucherForDetails] =
    useState<StoreVoucher | null>(null);

  const { translate } = useTranslation();

  useEffect(() => {
    const matchedRewardId = voucherResponse?.vouchers.filter((v) =>
      selectedVouchers?.some((sv) =>
        sv.promoCode ? sv.promoCode : sv.itemID === v.id,
      ),
    );
    console.log("matchedRewardId", matchedRewardId);
    setSelectedVoucherId(matchedRewardId?.[0]?.id);
  }, [voucherResponse]);

  const selectVoucher = api.post.selectVoucher.useMutation({
    onSuccess: (data) => {
      if (data.vouchers?.success) {
        let discount = 0;

        if (data.vouchers.discountAmount) {
          discount = Number(data.vouchers.discountAmount);
        } else if (data.vouchers.discountAmount) {
          discount = Number(data.vouchers.discountAmount);
        }

        discount = Math.round(discount * 100) / 100;

        let rewardId = "";
        let voucherDetailId = "";

        if (data.vouchers?.rewardType?.toLowerCase() === "code-based") {
          rewardId = data.vouchers.id ?? "";
        } else {
          voucherDetailId = data.vouchers.rewardId ?? "";
        }

        let valueTypes = "";
        if (data.vouchers?.voucherType?.toLowerCase() === "discount") {
          valueTypes = "DISCOUNT";
        } else {
          valueTypes = "VOUCHER";
        }

        let discountAmounts = 0;
        let discountPercentages = 0;
        let fixedPrices = Number(data.vouchers.fixedPrice ?? 0) || 0;

        console.log("data.vouchers.valueType", data.vouchers.valueType);

        // Each valueType prefers `value`, falling back to its own field when 0.
        if (data.vouchers?.valueType?.toLowerCase() === "absolute") {
          discountAmounts =
            Number(data.vouchers.value ?? 0) ||
            Number(data.vouchers.discountAmount ?? 0) ||
            0;
        } else if (data.vouchers?.valueType?.toLowerCase() === "fixed") {
          fixedPrices = Number(data.vouchers.value ?? 0) || fixedPrices;
        } else if (data.vouchers?.valueType?.toLowerCase() === "percentage") {
          // Prefer `value`; fall back to discountPercentage when value is 0.
          discountPercentages =
            Number(data.vouchers.value ?? 0) ||
            Number(data.vouchers.discountPercentage ?? 0) ||
            0;
        }

        console.log("discountAmounts", discountAmounts);

        const selectedVoucher = {
          promoCode: rewardId ?? "",
          menuGroup: valueTypes,
          itemID: voucherDetailId ?? "",
          itemName: data.vouchers.name ?? "",
          itemQty: (data.vouchers.quantity ?? 0).toString(),
          itemPrice: discount.toString() ?? "0",
          sizeID: "0",
          specialInstruction: "",
          minSpendingAmount: data.vouchers.minSpendingAmount ?? 0,
          voucherCode: data.vouchers.rewardCode ?? "",
          discountMenuItemCodes: data.vouchers.discountMenuItemCodes,
          menuId: data.vouchers.menuId ?? "",
          voucherTypes: data.vouchers.voucherTypes ?? "",
          campaignId: data.vouchers.campaignId ?? "",
          voucherType: data.vouchers.voucherType ?? "",
          isAllMenuItem: data.vouchers.isAllMenuItem ?? false,
          menuItemCodes: data.vouchers.menuItemCodes ?? [],
          applyQuantity: data.vouchers.applyQuantity ?? 0,
          maxCapped: data.vouchers.maxCapped ?? 0,
          discountAmount: discountAmounts,
          discountPercentage: discountPercentages,
          fixedPrice: fixedPrices,
          absoluteAmount: discountAmounts,
          valueType: data.vouchers.valueType ?? "",
          quantity: data.vouchers.quantity ?? 0,
          isLowestPrice: data.vouchers.isLowestPrice ?? false,
          isBuyOneGetOne: data.vouchers.isBuyOneGetOne ?? false,
          purchaseQuantity: data.vouchers.purchaseQuantity ?? 0,
          freeQuantity: data.vouchers.freeQuantity ?? 0,
        };

        const list = selectedVouchers ?? [];

        const index = list.findIndex(
          (item) => item.campaignId === selectedVoucher.campaignId,
        );

        const isEmpty = list.length === 0;
        const isSameCampaign = index !== -1;
        const valueType = data.vouchers?.valueType?.toLowerCase() ?? "";

        const discounts = data.vouchers.discountAmount
          ? Number(data.vouchers.discountAmount)
          : Number(data.vouchers.discountPercentage);

        if (isEmpty) {
          if (valueType === "absolute") {
            setVoucherDiscount(discounts);
          } else if (valueType === "percentage") {
            setVoucherAmount(discounts);
          }
          onVoucherSelect(discount);
          setRewardType(data.vouchers.rewardType ?? "");
          toast.success(data.vouchers.message ?? "Voucher applied");
          setSelectedVouchers([selectedVoucher]);
          if (selectedVoucher.promoCode) {
            setDialogVoucher({
              discount: discount,
              valueType: valueTypes,
            });
            setIsSuccessDialogOpen(true);
          }
        } else if (isSameCampaign) {
          if (valueType === "absolute") {
            setVoucherDiscount(discounts);
          } else if (valueType === "percentage") {
            setVoucherAmount(discounts);
          }

          onVoucherSelect(discount);
          setRewardType(data.vouchers.rewardType ?? "");
          toast.success(data.vouchers.message ?? "Voucher applied");
          setSelectedVouchers([selectedVoucher]);
          if (selectedVoucher.promoCode) {
            setDialogVoucher({
              discount: discount,
              valueType: valueTypes,
            });
            setIsSuccessDialogOpen(true);
          }
        } else {
          if (!isSameCampaign) {
            toast.error(
              "Voucher are required to have the same campaign. Please select another voucher.",
            );
            setVoucherDiscount(0);
            setDisplayDiscount(0);
            setSelectedVoucherId(undefined);
          } else if (data.vouchers?.message) {
            toast.error(data.vouchers.message);
            setVoucherDiscount(0);
            setDisplayDiscount(0);
            setSelectedVoucherId(undefined);
          } else {
            toast.error(data.vouchers.message);
            setVoucherDiscount(0);
            setDisplayDiscount(0);
            setSelectedVoucherId(undefined);
          }
        }
      } else {
        toast.error(data.vouchers.message);
        setVoucherDiscount(0);
        setDisplayDiscount(0);
        setSelectedVoucherId(undefined);
      }
    },
  });

  const handleConfirm = (promoCode: string) => {
    console.log("handleConfirm called", promoCode);
    if (selectedVouchers && selectedVouchers?.length > 0) {
      console.log("selectedVouchers", selectedVouchers);
      setSelectedVouchers((prev) =>
        prev!.filter((voucher) => voucher.voucherType === "free item"),
      );
    }

    console.log(cart, "Lorenzo");

    const menuItemList = cart.map((item) => ({
      menuId: item.id,
      menuCode: item.productCode,
      quantity: item.quantity,
      price: item.price,
      packageFee: item.packaging?.takeawayPrice ?? 0,
      toppingFee: item.toppingPrice ?? 0,
    }));

    selectVoucher.mutate({
      promoCode: promoCode ?? "",
      accountId: account ?? "",
      menuItems: menuItemList,
      storeId: storeId ?? "",
      subtotal: subtotal,
      actualDeliveryFee: deliveryFee ?? 0,
      actualDistance: deliveryDistance ?? 0,
      voucherDetailsId: selectedVoucherId ?? "",
    });

    onVoucherSelect(voucherDiscount);
    setIsOpen(false);
  };

  const applyPromoCode = api.post.applyPromoCode.useMutation({
    onSuccess: (data) => {
      if (data.reward?.success === true) {
        const promoCode = data?.reward?.rewardId ?? "";
        const valueType = data?.reward?.valueType ?? "";

        setPromoCode(promoCode);
        setValueTypes(valueType);
        console.log("promoRewardResponse", data);
        toast.success(translate("ApplyVoucherCodeSuccess"));
        handleConfirm(promoCode);
      } else {
        // toast.error(data.message);
        setFailedMessageTitle(data.error ?? "");
        setFailedMessage(data.message ?? "");
        setIsFailedDialogOpen(true);
      }
    },
    onError: (error) => {
      console.error("Failed to apply promo code:", error);
    },
  });

  const handlePromoCodeApply = () => {
    if (!voucherCode.trim()) return;

    const subTotals = cart.reduce(
      (total, item) =>
        item.isBlocked
          ? total
          : total + (item.fullPrice ?? 0) * (item.quantity || 1),
      0,
    );

    const menuCode = cart.map((item) => item.productCode);
    applyPromoCode.mutate({
      rewardCode: voucherCode,
      menuCode: menuCode,
      subtotal: subTotals ?? 0,
      accountId: account ?? "",
      storeId: storeId ?? "",
    });
  };

  const handleVoucherSelect = (
    id: string,
    isMenuItem: boolean | null,
    amount: number,
    name?: string,
    promoCode?: string,
    valueType?: string,
    menuItemCodes?: string[],
  ) => {
    if (selectedVoucherId === id) {
      setSelectedVoucherId(undefined);
      setSelectedVoucher(undefined);
      setVoucherDiscount(0);
      setValueType("");
      setMenuItemCodes([]);
      setMaxCapped(0);
      console.log("run here");
      setPromoCode("");
    } else {
      setSelectedVoucherId(id);
      setMenuItemCodes(menuItemCodes ?? []);
      console.log("run here 2", menuItemCodes);
      setPromoCode("");
    }
  };

  // ADD: Handle T&C click - find voucher and open details sheet
  const handleTCClick = (voucherId: string) => {
    const voucher = voucherResponse?.vouchers.find((v) => v.id === voucherId);
    if (voucher) {
      console.log("voucher", voucher);
      const storeVoucher: StoreVoucher = {
        ...voucher,
        voucherValidityStore: voucher.voucherValidityStore ?? [], // fallback to empty array
      };
      console.log("storeVoucher", storeVoucher);
      setSelectedVoucherForDetails(storeVoucher);
      setIsSheetOpen(true);
    }
  };

  // ADD: Handle closing the details sheet
  const handleCloseDetailsSheet = () => {
    setIsSheetOpen(false);
    setSelectedVoucherForDetails(null);
  };

  useEffect(() => {
    console.log(promoCodes, valueTypes);
  }, [promoCodes, valueTypes]);

  useEffect(() => {
    if (!isOpen) return;

    const onPopState = () => {
      setIsOpen(false);
    };

    window.history.pushState({ sheet: true }, "");
    window.addEventListener("popstate", onPopState);

    return () => {
      window.removeEventListener("popstate", onPopState);
    };
  }, [isOpen]);

  return (
    <>
      <Sheet open={isOpen} onOpenChange={setIsOpen}>
        <SheetTrigger asChild>
          <div className="flex flex-row justify-between items-center bg-white py-5 px-6 mt-3 cursor-pointer">
            <div className="flex items-center">
              <img
                src="/images/CartVoucher.png"
                alt="Voucher icon"
                className="w-6 h-6 mr-4"
              />
              <div className="flex flex-col">
                <span className="font-bold text-lg text-primary">
                  {translate("SelectVoucher")}
                </span>
              </div>
            </div>
            <div className="flex items-center space-x-1">
              {Number(voucherDiscount) > 0 && (
                <span className="text-quaternary-foreground text-sm font-medium whitespace-nowrap">
                  {`- RM${voucherDiscount}`}
                </span>
              )}
              <ChevronRight className="text-primary" />
            </div>
          </div>
        </SheetTrigger>
        <SheetContent
          side="bottom"
          className="h-full p-0 mx-auto w-full max-w-md rounded-t-3xl overflow-hidden bg-white sheet-bottom-fixed"
          onOpenAutoFocus={(e) => e.preventDefault()}
          onCloseAutoFocus={(e) => e.preventDefault()}
          onInteractOutside={(e) => {
            const activeEl = document.activeElement as HTMLElement;
            if (activeEl?.tagName === "INPUT") {
              activeEl.blur();
              e.preventDefault();
            }
          }}
        >
          <style>
            {`
              .hide-scrollbar::-webkit-scrollbar {
                display: none;
              }
              .hide-scrollbar {
                -ms-overflow-style: none;
                scrollbar-width: none;
              }
            `}
          </style>
          <SheetHeader className="pb-4">
            <SheetTitle className="text-primary text-xl font-bold font-secondary">
              <p className="flex items-center justify-center mx-auto text-center h-[62px]">
                {translate("SelectVoucher")}
              </p>
              <div className="border-b border-gray-300 w-[480px] opacity-20" />
            </SheetTitle>
          </SheetHeader>

          {isVoucherLoading && <LoadingAnimation />}
          <div className="px-8">
            <div className="relative w-full mb-2">
              <img
                src="/images/SearchIcon.svg"
                alt="Search Icon"
                className="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5"
              />
              <Input
                className="placeholder:text-slate-400 text-base text-primary
                     bg-white w-full border border-slate-300 rounded-2xl py-7 pl-14 pr-24 shadow-sm focus:outline-none focus:border-green-700 focus:ring-sky-500 "
                placeholder={translate("EnterVoucherCode")}
                onChange={(e) => setVoucherCode(e.target.value)}
              />
              <Button
                onClick={handlePromoCodeApply}
                className="absolute right-2 top-1/2 transform -translate-y-1/2 rounded-2xl bg-primary px-4 py-2 text-secondary text-base"
              >
                {translate("Apply")}
              </Button>
            </div>
          </div>

          <div className="mt-4 overflow-y-auto max-h-[calc(60vh)] pb-24 hide-scrollbar">
            {voucherResponse?.vouchers.map((voucher) => (
              <div key={voucher.id} className="relative">
                {/* Conditional rendering based on promoCode and isMenuItem */}
                {promoCode && voucher.isMenuItem ? (
                  <VoucherCartCard
                    id={voucher.id || ""}
                    value={voucher.amount || 0}
                    isMenuItem={true}
                    validUntil={voucher.validUntil || ""}
                    image={voucher.imageUrlVoucher || ""}
                    name={voucher.name || ""}
                    voucherTypes={voucher.voucherTypes || ""}
                    isSelected={selectedVoucherId === voucher.id}
                    maxCapped={voucher.maxCapped ?? 0}
                    menuItemCodes={voucher.menuItemCodes ?? []}
                    valueType={voucher.valueType ?? ""}
                    campaignId={voucher.campaignId || ""}
                    menuItems={[]}
                    promoCode={promoCode}
                    onSelect={handleVoucherSelect}
                    onTCClick={handleTCClick} // ADD: Pass T&C handler
                  />
                ) : !promoCode && voucher.isMenuItem ? (
                  <VoucherCartCard
                    id={voucher.id || ""}
                    value={voucher.amount || 0}
                    isMenuItem={true}
                    voucherTypes={voucher.voucherTypes || ""}
                    validUntil={voucher.validUntil || ""}
                    image={voucher.imageUrlVoucher || ""}
                    isSelected={selectedVoucherId === voucher.id}
                    subtotal={subtotal}
                    onSelect={handleVoucherSelect}
                    onTCClick={handleTCClick} // ADD: Pass T&C handler
                    name={voucher.name || ""}
                    maxCapped={voucher.maxCapped ?? 0}
                    menuItemCodes={voucher.menuItemCodes ?? []}
                    campaignId={voucher.campaignId || ""}
                    valueType={voucher.valueType ?? ""}
                  />
                ) : !promoCode && !voucher.isMenuItem ? (
                  <VoucherCartCard
                    id={voucher.id || ""}
                    value={voucher.amount || 0}
                    isMenuItem={false}
                    voucherTypes={voucher.voucherTypes || ""}
                    validUntil={voucher.validUntil || ""}
                    image={voucher.imageUrlVoucher || ""}
                    isSelected={selectedVoucherId === voucher.id}
                    maxCapped={voucher.maxCapped ?? 0}
                    menuItemCodes={voucher.menuItemCodes ?? []}
                    valueType={voucher.valueType ?? ""}
                    menuItems={[]}
                    campaignId={voucher.campaignId || ""}
                    onSelect={handleVoucherSelect}
                    onTCClick={handleTCClick} // ADD: Pass T&C handler
                    name={voucher.name || ""}
                  />
                ) : (
                  <VoucherCartCard
                    id={voucher.id || ""}
                    value={voucher.amount || 0}
                    isMenuItem={voucher.isMenuItem || false}
                    voucherTypes={voucher.voucherTypes || ""}
                    validUntil={voucher.validUntil || ""}
                    image={voucher.imageUrlVoucher || ""}
                    isSelected={selectedVoucherId === voucher.id}
                    onSelect={handleVoucherSelect}
                    onTCClick={handleTCClick} // ADD: Pass T&C handler
                    name={voucher.name || ""}
                    maxCapped={voucher.maxCapped ?? 0}
                    menuItemCodes={voucher.menuItemCodes ?? []}
                    campaignId={voucher.campaignId || ""}
                    valueType={voucher.valueType ?? ""}
                  />
                )}
              </div>
            ))}
            {voucherResponse?.vouchers.length === 0 && (
              <div className="flex flex-col items-center justify-center h-40 text-gray-500">
                <p>{translate("NoVouchers")}</p>
              </div>
            )}
          </div>

          <div className="absolute bg-white bottom-0 pb-8 left-0 right-0 pt-3 px-8">
            <Button
              variant={"secondary"}
              className="w-full h-12 bg-primary text-secondary text-sm rounded-full font-semibold"
              onClick={() => handleConfirm(promoCode ?? "")}
            >
              {translate("OK")}
            </Button>
          </div>
        </SheetContent>
      </Sheet>

      {/* MODIFIED: Show details sheet only for the selected voucher */}
      {selectedVoucherForDetails && (
        <VoucherDetailsSheet
          isOpen={isSheetOpen}
          onClose={handleCloseDetailsSheet}
          rewardName={selectedVoucherForDetails.name ?? ""}
          title={selectedVoucherForDetails.name ?? ""}
          image={selectedVoucherForDetails.imageUrlVoucher ?? ""}
          id={selectedVoucherForDetails.voucherDetailsId ?? ""}
          termAndCondition={selectedVoucherForDetails.termAndCondition ?? []}
          isAllPaymentMethod={
            selectedVoucherForDetails.isAllPaymentMethod ?? ""
          }
          isAllStore={selectedVoucherForDetails.isAllStore ?? false}
          paymentMethod={selectedVoucherForDetails.paymentMethod ?? []}
          minSpendingAmount={selectedVoucherForDetails.minSpendingAmount ?? 0}
          includeValidTime={
            selectedVoucherForDetails.voucherValidityStore[0]
              .includeValidTime ?? false
          }
          validEndAt={
            selectedVoucherForDetails.voucherValidityStore[0].validityEndAt ??
            ""
          }
          validStartAt={
            selectedVoucherForDetails.voucherValidityStore[0].validityStartAt ??
            ""
          }
          orderTypes={selectedVoucherForDetails.orderType ?? []}
          value={selectedVoucherForDetails.value ?? 0}
          storeName={
            selectedVoucherForDetails.voucherValidityStore[0].storeName ?? ""
          }
          valueType={selectedVoucherForDetails.valueType ?? ""}
          voucherTypes={selectedVoucherForDetails.voucherTypes ?? ""}
        />
      )}
      <Dialog open={isSuccessDialogOpen} onOpenChange={setIsSuccessDialogOpen}>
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
            Redeemed Successfully!
          </div>
          <div className="text-primary mx-auto text-center">
            {`Voucher has been applied`}
          </div>
          <div className="flex flex-row justify-center items-end flex-grow">
            <DialogClose asChild>
              <Button
                className="w-full h-12 rounded-full text-secondary bg-primary border border-secondary"
                onClick={() => {
                  setIsSuccessDialogOpen(false);
                }}
              >
                View Cart
              </Button>
            </DialogClose>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={isFailedDialogOpen} onOpenChange={setIsFailedDialogOpen}>
        <DialogContent className="max-w-xs bg-white rounded-[32px]">
          <DialogHeader className="text-center">
            <DialogTitle>
              <img
                src="/images/ErrorExclamationMark.svg"
                className="w-auto h-auto mx-auto"
                alt="ErrorExclamationMark"
              />
            </DialogTitle>
          </DialogHeader>
          <div className="text-primary mx-auto text-center font-bold text-2xl">
            {failedMessageTitle}
          </div>
          <div className="text-primary mx-auto text-center">
            {failedMessage}
          </div>
        </DialogContent>
      </Dialog>
    </>
  );
};

export default VoucherSheet;

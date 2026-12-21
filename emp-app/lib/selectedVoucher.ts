import type { RouterOutputs } from "@/trpc/react";
import type { VoucherRule } from "./voucherRules";

export function toSelectedVoucher(
  data?: RouterOutputs["post"]["selectVoucher"]["vouchers"],
  rule?: VoucherRule,
) {
  if (!data) {
    throw new Error("Voucher data is missing. Please try again.");
  }

  const isBuyOneGetOne =
    rule?.isBuyOneGetOne ||
    data.isBuyOneGetOne ||
    ((rule?.purchaseQuantity ?? 0) > 0 && (rule?.freeQuantity ?? 0) > 0);

  const rewardType = String(data.rewardType ?? "").toLowerCase();
  const voucherType = String(data.voucherType ?? "").toLowerCase();
  const valueType = String(data.valueType ?? "").toLowerCase();
  const value = Number(data.value ?? 0);

  return {
    ...data,
    purchaseQuantity: rule?.purchaseQuantity ?? data.purchaseQuantity ?? 0,
    freeQuantity: rule?.freeQuantity ?? data.freeQuantity ?? 0,
    isBuyOneGetOne,
    productType: data.productType || rule?.productType || "",
    applicableProductType:
      data.applicableProductType || rule?.applicableProductType || "",
    menuItemCodes: data.menuItemCodes?.length
      ? data.menuItemCodes
      : (rule?.menuItemCodes ?? []),
    menuCategoryId: data.menuCategoryId?.length
      ? data.menuCategoryId
      : (rule?.menuCategoryId ?? []),
    freeProductType: data.freeProductType || rule?.freeProductType || "",
    freeMenuItemCodes: data.freeMenuItemCodes?.length
      ? data.freeMenuItemCodes
      : (rule?.freeMenuItemCodes ?? []),
    freeMenuCategoryId: data.freeMenuCategoryId?.length
      ? data.freeMenuCategoryId
      : (rule?.freeMenuCategoryId ?? []),
    id: data.rewardId ?? data.id ?? "",
    promoCode:
      rewardType === "code-based" ? (data.id ?? "") : "",
    menuGroup:
      voucherType === "discount" ? "DISCOUNT" : "VOUCHER",
    itemID:
      rewardType === "code-based"
        ? ""
        : (data.rewardId ?? ""),
    itemName: data.name ?? "",
    itemQty: String(data.quantity ?? 0),
    itemPrice: String(data.discountAmount ?? 0),
    sizeID: "0",
    specialInstruction: "",
    minSpendingAmount: Number(data.minSpendingAmount ?? 0),
    voucherCode: data.rewardCode ?? "",
    voucherTypes: data.voucherTypes ?? "",
    voucherType: data.voucherType ?? "",
    campaignId: data.campaignId ?? "",
    // Each valueType reads `value` first and falls back to its own API field
    // when `value` is 0/empty:
    //   percentage → discountPercentage, fixed → fixedPrice, absolute → discountAmount.
    // Fixed vouchers' discountAmount is recomputed at checkout from the cart.
    discountAmount:
      valueType === "percentage" || valueType === "fixed"
        ? 0
        : value > 0
          ? value
          : Number(data.discountAmount ?? 0),
    // Checkout overwrites discountAmount with the order-tax result, so keep the
    // configured absolute amount separately as the calculation input.
    absoluteAmount:
      valueType === "absolute"
        ? value > 0
          ? value
          : Number(data.discountAmount ?? 0)
        : undefined,
    discountPercentage:
      valueType === "percentage"
        ? value > 0
          ? value
          : Number(data.discountPercentage ?? 0)
        : 0,
    fixedPrice:
      valueType === "fixed" && value > 0
        ? value
        : Number(data.fixedPrice ?? 0),
    isCampaign: false,
    type: isBuyOneGetOne ? "BOGO" : "",
    isStackable: "N",
    priority: 99,
    expiredAt: data.expiredAt ? new Date(data.expiredAt) : undefined,
  };
}

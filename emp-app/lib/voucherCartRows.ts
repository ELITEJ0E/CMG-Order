import type { MenuItemProps } from "@/models/menuItemModel";
import {
  getBuyItems,
  getFreeItems,
  hasFreeRuleFor,
  isPurchaseAndFreeItem,
  computeBogoDiscount,
  bogoUnitSaving,
  type VoucherRule,
} from "./voucherRules";
 
type DiscountVoucher = VoucherRule & {
  isCampaign?: boolean;
  isLowestPrice?: boolean;
  isBundleable?: boolean;
  valueType?: string;
  value?: string | number;
  fixedPrice?: number;
  applyQuantity?: number;
  discountAmount?: number;
  absoluteAmount?: number;
  discountPercentage?: number;
  discountMenuItemCodes?: string[];
  includeToppingPrice?: boolean;
};

export function voucherCartRows(
  cart: MenuItemProps[],
  vouchers: DiscountVoucher[],
) {
  const discounted = new Map<string, {
    quantity: number;
    saving: number;
    canAdjustQuantity: boolean;
    isBundle: boolean;
  }>();
  for (const voucher of vouchers) {
    if (voucher.isCampaign) continue;
    const usable = cart.filter(
      (item) => !item.isBlocked && (!item.isFreeItem || voucher.isBuyOneGetOne),
    );
    let candidates = hasFreeRuleFor(voucher)
      ? getFreeItems(voucher, usable)
      : getBuyItems(voucher, usable);
    if (!voucher.isBuyOneGetOne && voucher.discountMenuItemCodes?.length)
      candidates = candidates.filter((item) =>
        voucher.discountMenuItemCodes!.includes(item.productCode),
      );
    const basePrice = (item: MenuItemProps) =>
      Math.max(0, (item.fullPrice ?? item.price) - (item.toppingPrice ?? 0));

    // BOGO: mark exactly the units computeBogoDiscount picked — the same
    // discountProductCode sent to the order-tax API — using its price order.
    const bogoCodeCounts = new Map<string, number>();
    if (voucher.isBuyOneGetOne) {
      for (const code of computeBogoDiscount(voucher, usable).discountMenuItemCodes)
        bogoCodeCounts.set(code, (bogoCodeCounts.get(code) ?? 0) + 1);
      const bogoPrice = (item: MenuItemProps) =>
        (item.price ?? 0) +
        (voucher.includeToppingPrice ? (item.toppingPrice ?? 0) : 0);
      candidates = candidates
        .filter((item) => bogoCodeCounts.has(item.productCode))
        .sort((a, b) => bogoPrice(a) - bogoPrice(b));
    } else {
      candidates = [...candidates].sort((a, b) => basePrice(a) - basePrice(b));
    }

    let remaining = voucher.isBuyOneGetOne
      ? [...bogoCodeCounts.values()].reduce((sum, n) => sum + n, 0)
      : voucher.applyQuantity || 1;
    for (const item of candidates) {
      if (remaining <= 0) break;
      if (discounted.has(item.id)) continue;
      const codeLeft = voucher.isBuyOneGetOne
        ? (bogoCodeCounts.get(item.productCode) ?? 0)
        : Infinity;
      if (codeLeft <= 0) continue;
      const quantity = Math.min(item.quantity, remaining, codeLeft);
      if (voucher.isBuyOneGetOne)
        bogoCodeCounts.set(item.productCode, codeLeft - quantity);
      const saving = voucher.isBuyOneGetOne
        ? bogoUnitSaving(
            {
              ...voucher,
              discountAmount: voucher.absoluteAmount ?? voucher.discountAmount,
            },
            basePrice(item),
          )
        : voucher.valueType === "fixed"
          ? Math.max(0, basePrice(item) - (voucher.fixedPrice ?? 0))
          : voucher.valueType === "percentage"
            ? (basePrice(item) * (voucher.discountPercentage ?? 0)) / 100
            : (voucher.discountAmount ?? 0) / (voucher.applyQuantity || 1);
      discounted.set(item.id, {
        quantity,
        saving,
        canAdjustQuantity: isPurchaseAndFreeItem(voucher, item),
        isBundle: voucher.isBundleable === true,
      });
      remaining -= quantity;
    }
  }
  return cart.flatMap((item, index) => {
    const discount = discounted.get(item.id);
    if (!discount)
      return [{ item, index, discounted: false, saving: 0, free: false, canAdjustQuantity: true }];
    const rows = [];
    if (item.quantity > discount.quantity)
      rows.push({
        item: { ...item, quantity: item.quantity - discount.quantity },
        index,
        discounted: false,
        saving: 0,
        free: false,
        canAdjustQuantity: true,
      });
    rows.push({
      item: { ...item, quantity: discount.quantity },
      index,
      discounted: true,
      saving: discount.saving,
      free: discount.saving >= item.price && discount.saving > 0,
      // Bundle items are locked to one unit — the quantity stepper is hidden.
      canAdjustQuantity: true,
    });
    return rows;
  });
}

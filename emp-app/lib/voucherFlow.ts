import type { MenuItemProps } from "@/models/menuItemModel";
import {
  getBuyItems,
  getFreeItems,
  hasFreeRuleFor,
  sumQty,
  type VoucherRule,
} from "./voucherRules";

export type FlowVoucher = VoucherRule & {
  isBundleable?: boolean;
  id?: string;
  voucherDetailsId?: string;
  name: string;
  title?: string;
  imageUrlVoucher?: string;
  imageUrlOrder?: string;
  isAllMenuItem?: boolean;
  isAllStore?: boolean;
  minSpendingAmount?: number | string;
  expiredAt?: string;
  orderType?: string[];
  orderTypes?: string[];
  termAndCondition?: string[];
  howToRedeem?: string[] | string | null;
  voucherTypes?: string;
  voucherType?: string;
  value?: string | number;
  valueType?: string;
  discountAmount?: number;
  discountPercentage?: number;
  rewardType?: string;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  requiredQuantity?: number;
  rewardCatalogue?: VoucherRule & {
    purchaseQuantity?: number | null;
    freeQuantity?: number | null;
    catalogueCategory?: {
      type?: string;
    };
  };
  voucherValidityStore?: {
    storeId: string[];
    storeName?: string;
    validityStartAt?: string;
    validityEndAt?: string;
  }[];
  createdAt?: string;
  validUponHours?: number;
  isLowestPrice?: boolean;
  applyQuantity?: number;
  rewardCode?: string;
  maxCapped?: string | number | null;
  isBuyOneGetOne?: boolean;
  includeToppingPrice?: boolean;
};

export type VoucherDraft = {
  voucher: FlowVoucher;
  items: MenuItemProps[];
  originalItems: MenuItemProps[];
  storeId: string;
  orderType: string;
};

export const voucherId = (voucher: FlowVoucher) =>
  voucher.voucherDetailsId || voucher.id || "";

const isBuyOneGetOneType = (value?: string) => {
  const normalized = value?.toLowerCase().replace(/[^a-z0-9]/g, "") ?? "";
  return ["bogo", "buyonegetone", "buyonefreeone", "buy1free1"].includes(
    normalized,
  );
};

const hasBuyOneGetOneName = (name: string) =>
  /buy\s*(?:one|1)\s*(?:get|free)\s*(?:one|1)/i.test(name);

export const voucherRule = (voucher: FlowVoucher): FlowVoucher => ({
  ...voucher.rewardCatalogue,
  ...voucher,
  isBuyOneGetOne:
    voucher.isBuyOneGetOne ||
    voucher.rewardCatalogue?.isBuyOneGetOne ||
    isBuyOneGetOneType(voucher.voucherTypes) ||
    isBuyOneGetOneType(voucher.voucherType) ||
    isBuyOneGetOneType(voucher.rewardType) ||
    isBuyOneGetOneType(voucher.rewardCatalogue?.catalogueCategory?.type) ||
    hasBuyOneGetOneName(voucher.name) ||
    ((voucher.purchaseQuantity ??
      voucher.rewardCatalogue?.purchaseQuantity ??
      0) > 0 &&
      (voucher.freeQuantity ?? voucher.rewardCatalogue?.freeQuantity ?? 0) > 0),
  ...(voucher.isAllMenuItem && { menuItemCodes: [], menuCategoryId: [] }),
});

export function eligibleVoucherItems<
  T extends {
    productCode: string;
    categoryID?: number | string;
    isBlocked?: boolean;
    isFreeItem?: boolean;
  },
>(voucher: FlowVoucher, items: T[]): T[] {
  const rule = voucherRule(voucher);
  const available = items.filter((item) => !item.isBlocked);

  const buy = getBuyItems(rule, available.filter((item) => !item.isFreeItem));
  const free = getFreeItems(rule, available);
  return available.filter((item) => buy.includes(item) || free.includes(item));
}

export function createVoucherDraft(
  voucher: FlowVoucher,
  cart: MenuItemProps[],
  storeId: string,
  orderType: string,
): VoucherDraft {
  const items = structuredClone(eligibleVoucherItems(voucher, cart));
  return {
    voucher: voucherRule(voucher),
    items,
    originalItems: structuredClone(items),
    storeId,
    orderType,
  };
}

const numberValue = (value: unknown, fallback = 0) => {
  const parsed = typeof value === "number" ? value : Number(value);
  return Number.isFinite(parsed) ? parsed : fallback;
};

const positive = (value: number | string | null | undefined, fallback: number) => {
  const parsed = numberValue(value);
  return parsed > 0 ? Math.ceil(parsed) : fallback;
};
export function voucherRequirements(voucher: FlowVoucher) {
  const rule = voucherRule(voucher);
  const buy = positive(
    rule.purchaseQuantity ?? rule.rewardCatalogue?.purchaseQuantity,
    1,
  );
  const free = rule.isBuyOneGetOne
    ? positive(rule.freeQuantity ?? rule.rewardCatalogue?.freeQuantity, 1)
    : 0;
  return {
    buy,
    free,
    total: rule.isBuyOneGetOne
      ? buy + free
      : positive(rule.requiredQuantity, 1),
  };
}

export function voucherFreeQuantities(
  voucher: FlowVoucher,
  items: MenuItemProps[],
) {
  const rule = voucherRule(voucher);
  const quantities = new Map<string, number>();
  if (!hasFreeRuleFor(rule)) return quantities;

  const candidates = getFreeItems(
    rule,
    items.filter((item) => !item.isBlocked && item.quantity > 0),
  );
  let remaining = voucherRequirements(rule).free;
  const unitPrice = (item: MenuItemProps) =>
    item.price + (rule.includeToppingPrice ? (item.toppingPrice ?? 0) : 0);
  for (const item of candidates
    .sort((a, b) => unitPrice(a) - unitPrice(b))) {
    if (remaining <= 0) break;
    const quantity = Math.min(item.quantity, remaining);
    quantities.set(item.id, quantity);
    remaining -= quantity;
  }
  return quantities;
}

export function voucherMinSpendSubtotal(
  voucher: FlowVoucher,
  items: MenuItemProps[],
) {
  const rule = voucherRule(voucher);
  const usable = items.filter((item) => !item.isBlocked && item.quantity > 0);
  const freeQuantitiesMap = hasFreeRuleFor(rule)
    ? voucherFreeQuantities(voucher, usable)
    : new Map<string, number>();
  const spendUnitPrice = (item: MenuItemProps) =>
    item.price +
    (item.toppingPrice ?? 0) +
    (item.mealPrice ?? 0) +
    (item.mealToppingPrice ?? 0);
  return usable
    .filter((item) => item.isFreeItem !== true)
    .reduce(
      (sum, item) =>
        sum +
        spendUnitPrice(item) *
          Math.max(0, item.quantity - (freeQuantitiesMap.get(item.id) ?? 0)),
      0,
    );
}


export function cartSpendSubtotal(items: MenuItemProps[]) {
  const spendUnitPrice = (item: MenuItemProps) =>
    item.price +
    (item.toppingPrice ?? 0) +
    (item.mealPrice ?? 0) +
    (item.mealToppingPrice ?? 0);
  return items
    .filter((item) => !item.isBlocked)
    .reduce(
      (sum, item) =>
        sum +
        (item.isFreeItem === true
          ? 0
          : spendUnitPrice(item) * (item.quantity ?? 1)),
      0,
    );
}


export function storeVoucherCartItems(items: MenuItemProps[]) {
  return items
    .filter((item) => !item.isBlocked)
    .map((item) => ({
      menuCode: item.productCode,
      categoryId: item.categoryID?.toString() ?? "",
      price: item.isFreeItem === true ? 0 : item.price,
      toppingPrice:
        (item.isFreeItem === true ? 0 : item.toppingPrice ?? 0) +
        (item.mealPrice ?? 0) +
        (item.mealToppingPrice ?? 0),
      quantity: item.quantity ?? 1,
    }));
}

export function voucherEligibility(
  voucher: FlowVoucher,
  cart: MenuItemProps[],
  options: { storeId?: string; orderType?: string; date?: Date } = {},
) {
  const rule = voucherRule(voucher);
  const usable = cart.filter(
    (item) => !item.isBlocked && item.quantity > 0,
  );

  const purchaseItems = usable.filter((item) => !item.isFreeItem);
  const buyItems = getBuyItems(rule, purchaseItems);
  const freeItems = getFreeItems(rule, usable);
  const required = voucherRequirements(rule);
  const buyQty = buyItems.reduce(
    (sum, item) => sum + item.quantity,
    0,
  );
  const freeQty = sumQty(freeItems);
  const unionQty = sumQty(
    usable.filter(
      (item) => buyItems.includes(item) || freeItems.includes(item),
    ),
  );
  const reasons: string[] = [];
  if (hasFreeRuleFor(rule)) {
    // Purchase and free lists can overlap; each unit can fill only one role.
    const missingQuantity = Math.max(
      required.buy - buyQty,
      required.free - freeQty,
      required.total - unionQty,
    );
    if (missingQuantity > 0)
      reasons.push(`Choose ${missingQuantity} more.`);
  } else if (buyQty < required.total)
    reasons.push(`Choose ${required.total - buyQty} more applicable item(s).`);
  const subtotal = voucherMinSpendSubtotal(voucher, cart);
  const minimumSpend = numberValue(rule.minSpendingAmount);
  if (subtotal < minimumSpend)
    reasons.push(
      `Minimum spend: ${subtotal.toFixed(2)} / ${minimumSpend.toFixed(2)}`,
    );
  const date = options.date ?? new Date();
  if (rule.expiredAt && date > new Date(rule.expiredAt))
    reasons.push("This voucher has expired.");
  // Some vouchers only become usable a number of hours after they were issued.
  if (rule.createdAt && rule.validUponHours && rule.validUponHours > 0) {
    const validFrom =
      new Date(rule.createdAt).getTime() +
      rule.validUponHours * 60 * 60 * 1000;
    if (date.getTime() < validFrom)
      reasons.push(
        `This voucher is not yet valid. It can be used after ${rule.validUponHours} hours from creation.`,
      );
  }
  const normalize = (type: string) =>
    type
      .toLowerCase()
      .replace(/[\s_-]/g, "")
      .replace("togo", "pickup")
      .replace("dinein", "eatin");
  if (
    options.orderType &&
    rule.orderType?.length &&
    !rule.orderType.some(
      (type) => normalize(type) === normalize(options.orderType!),
    )
  )
    reasons.push("Unavailable for this order type.");
  const stores = rule.voucherValidityStore ?? [];
  if (
    options.storeId &&
    rule.isAllStore === false &&
    stores.length &&
    !stores.some((store) => store.storeId?.includes(options.storeId!))
  )
    reasons.push("Unavailable at this outlet.");
  if (
    stores.length &&
    !stores.some(
      (store) =>
        (!store.validityStartAt || date >= new Date(store.validityStartAt)) &&
        (!store.validityEndAt || date <= new Date(store.validityEndAt)),
    )
  )
    reasons.push("Unavailable at the selected time.");
  return {
    eligible: reasons.length === 0,
    reasons,
    required,
    buyQuantity: buyQty,
    quantity: unionQty,
    subtotal,
  };
}

/** Refresh existing rows from the cart while preserving voucher-only selections. */
export function rebaseVoucherDraft(draft: VoucherDraft, cart: MenuItemProps[]) {
  const originals = new Map(draft.originalItems.map((item) => [item.id, item]));
  const current = new Map(cart.map((item) => [item.id, item]));
  const items = draft.items.flatMap((item) => {
    const original = originals.get(item.id);
    if (!original) return [item];
    const latest = current.get(item.id);
    if (!latest) return [];
    return [JSON.stringify(latest) === JSON.stringify(original) ? item : latest];
  });
  const selectedIds = new Set(items.map((item) => item.id));
  const additions = eligibleVoucherItems(draft.voucher, cart).filter(
    (item) => !selectedIds.has(item.id),
  );
  const trackedIds = new Set([...originals.keys(), ...additions.map((item) => item.id)]);
  const originalItems = cart.filter((item) => trackedIds.has(item.id));
  const updatedItems = [...items, ...structuredClone(additions)];
  if (
    JSON.stringify(updatedItems) === JSON.stringify(draft.items) &&
    JSON.stringify(originalItems) === JSON.stringify(draft.originalItems)
  ) return draft;
  return { ...draft, items: updatedItems, originalItems: structuredClone(originalItems) };
}

/** Apply staged selections to the latest cart without requiring a restart. */
export function mergeVoucherDraft(draft: VoucherDraft, cart: MenuItemProps[]) {
  const refreshed = rebaseVoucherDraft(draft, cart);
  const staged = new Map(refreshed.items.map((item) => [item.id, item]));
  return [
    ...cart.map((item) => staged.get(item.id) ?? item),
    ...refreshed.items.filter((item) => !cart.some((row) => row.id === item.id)),
  ];
}

export function voucherMenuItems(cart: MenuItemProps[]) {
  return cart
    .filter((item) => !item.isBlocked)
    .map((item) => ({
      categoryId: item.categoryID,
      menuId: item.id,
      menuCode: item.productCode,
      price: item.price,
      quantity: item.quantity,
      packageFee: item.packaging?.takeawayPrice ?? 0,
      toppingFee:
        (item.toppingPrice ?? 0) +
        (item.mealPrice ?? 0) +
        (item.mealToppingPrice ?? 0),
      campaignType: item.campaign ? "sotd" : "",
    }));
}

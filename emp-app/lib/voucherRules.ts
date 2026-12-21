export type VoucherRule = {
  isBuyOneGetOne?: boolean;
  productType?: string;
  applicableProductType?: string;
  menuItemCodes?: string[];
  menuCategoryId?: number[];
  freeProductType?: string | null;
  freeMenuItemCodes?: string[] | null;
  freeMenuCategoryId?: Array<string | number> | null;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
};

export type CartLike = {
  id?: string;
  productCode: string;
  categoryID?: number | string;
  price?: number;
  toppingPrice?: number;
  quantity?: number;
  isBlocked?: boolean;
  isFreeItem?: boolean;
};

const matchesRule = (
  item: CartLike,
  type: string | null | undefined,
  codes: string[] | null | undefined,
  categoryIds: Array<string | number> | null | undefined,
): boolean =>
  type === "category"
    ? (categoryIds ?? []).map(Number).includes(Number(item.categoryID))
    : (codes ?? [])
        .map((code) => String(code).trim())
        .includes(String(item.productCode).trim());

export const getBuyItems = <T extends CartLike>(
  voucher: VoucherRule,
  cart: T[],
): T[] => {
  const hasRule =
    voucher.productType === "category"
      ? (voucher.menuCategoryId?.length ?? 0) > 0
      : (voucher.menuItemCodes?.length ?? 0) > 0;

  if (!hasRule) return cart;

  return cart.filter((item) => {
    const inList = matchesRule(
      item,
      voucher.productType,
      voucher.menuItemCodes,
      voucher.menuCategoryId,
    );
    return voucher.applicableProductType === "excluded" ? !inList : inList;
  });
};

/** Cart items that can be the free item (BOGO with a free list) */
export const getFreeItems = <T extends CartLike>(
  voucher: VoucherRule,
  cart: T[],
): T[] => {
  if (!hasFreeRuleFor(voucher)) return [];

  // The free list always names the free items directly. `applicableProductType`
  // governs the purchase-side list only (voucher.menuItemCodes/menuCategoryId),
  // so a BOGO with freeMenuItemCodes ["6001003"] is free on 6001003 even when
  // the purchase side is "excluded" with nothing to exclude.
  const freeItemCodes = (voucher.freeMenuItemCodes ?? [])
    .map((code) => String(code).trim())
    .filter(Boolean);
  if (freeItemCodes.length > 0) {
    return cart.filter((item) =>
      freeItemCodes.includes(String(item.productCode).trim()),
    );
  }

  const freeCategoryIds = (voucher.freeMenuCategoryId ?? []).map(Number);
  return cart.filter((item) => freeCategoryIds.includes(Number(item.categoryID)));
};

export const sumQty = (items: CartLike[]) =>
  items.reduce((sum, item) => sum + (item.quantity ?? 0), 0);

export const isPurchaseAndFreeItem = (voucher: VoucherRule, item: CartLike) =>
  getBuyItems(voucher, [item]).length > 0 &&
  getFreeItems(voucher, [item]).length > 0;

export const lowestPriceItemIds = <T extends CartLike>(
  voucher: VoucherRule & {
    isLowestPrice?: boolean;
    applyQuantity?: number;
    includeToppingPrice?: boolean;
  },
  cart: T[],
): Set<string> | null => {
  if (voucher.isLowestPrice !== true || voucher.isBuyOneGetOne === true)
    return null;

  const eligible = getBuyItems(
    voucher,
    cart.filter((item) => !item.isBlocked && !item.isFreeItem),
  );
  const unitPrice = (item: T) =>
    (item.price ?? 0) +
    (voucher.includeToppingPrice ? (item.toppingPrice ?? 0) : 0);
  let remaining =
    voucher.applyQuantity && voucher.applyQuantity > 0
      ? voucher.applyQuantity
      : 1;
  const ids = new Set<string>();
  for (const item of [...eligible].sort(
    (a, b) => unitPrice(a) - unitPrice(b),
  )) {
    if (remaining <= 0) break;
    ids.add(String(item.id ?? item.productCode));
    remaining -= Math.min(item.quantity ?? 1, remaining);
  }
  return ids;
};

/**
 * Cheapest eligible cart item for a lowest-price / fixed-price voucher, using
 * the voucher's product/category rule (blocked and free items are skipped).
 * Returns null when nothing in the cart is eligible.
 */
export const findLowestPriceTarget = <T extends CartLike>(
  voucher: VoucherRule & {
    includeToppingPrice?: boolean;
    applyQuantity?: number;
  },
  cart: T[],
) => {
  const eligible = getBuyItems(
    voucher,
    cart.filter(
      (item) => !item.isBlocked && !item.isFreeItem && (item.quantity ?? 0) > 0,
    ),
  );
  if (eligible.length === 0) return null;

  const unitPrice = (item: T) =>
    (item.price ?? 0) +
    (voucher.includeToppingPrice ? (item.toppingPrice ?? 0) : 0);

  const target = eligible.reduce((min, cur) =>
    unitPrice(cur) < unitPrice(min) ? cur : min,
  );

  return {
    target,
    unitPrice: unitPrice(target),
    units: Math.min(voucher.applyQuantity || 0, target.quantity ?? 1),
  };
};

export const expandUnits = (items: CartLike[]) =>
  items.flatMap((item) =>
    Array.from({ length: item.quantity ?? 1 }, () => ({
      productCode: item.productCode,
      unitPrice: item.price ?? 0,
    })),
  );

export const hasFreeRuleFor = (voucher: VoucherRule) =>
  voucher.isBuyOneGetOne === true &&
  ((voucher.freeMenuItemCodes?.length ?? 0) > 0 ||
    (voucher.freeMenuCategoryId?.length ?? 0) > 0);

/**
 * Buy X Free Y: isBuyOneGetOne is true, applyQuantity is 0 and both
 * purchaseQuantity and freeQuantity are > 0. The number of free units is the
 * voucher's freeQuantity.
 *
 * Any other isBuyOneGetOne voucher is a plain BOGO: every 2 eligible units
 * give 1 free unit (6 → 3, 5 → 2, 4 → 2).
 */
export const isBuyXFreeY = (
  voucher: VoucherRule & { applyQuantity?: number },
) =>
  voucher.isBuyOneGetOne === true &&
  !((voucher.applyQuantity ?? 0) > 0) &&
  (voucher.purchaseQuantity ?? 0) > 0 &&
  (voucher.freeQuantity ?? 0) > 0;

const bogoRequirement = (voucher: VoucherRule & { applyQuantity?: number }) =>
  isBuyXFreeY(voucher)
    ? {
        buyRequired: Math.max(1, voucher.purchaseQuantity ?? 1),
        freeRequired: Math.max(1, voucher.freeQuantity ?? 1),
      }
    : { buyRequired: 1, freeRequired: 1 };

export const isBogoStillValid = <T extends CartLike>(
  voucher: VoucherRule & { applyQuantity?: number },
  cart: T[],
) => {
  const buyItems = getBuyItems(voucher, cart);
  const { buyRequired, freeRequired } = bogoRequirement(voucher);

  if (hasFreeRuleFor(voucher)) {
    const freeItems = getFreeItems(voucher, cart);
    const unionQty = sumQty([
      ...new Map([...buyItems, ...freeItems].map((i) => [i.id, i])).values(),
    ]);
    return (
      sumQty(buyItems) >= buyRequired &&
      sumQty(freeItems) >= freeRequired &&
      unionQty >= buyRequired + freeRequired
    );
  }

  return sumQty(buyItems) >= buyRequired + freeRequired;
};

/** Number of free units the BOGO / Buy X Free Y voucher gives for this cart. */
export const bogoFreeUnitCount = <T extends CartLike>(
  voucher: VoucherRule & { applyQuantity?: number },
  cart: T[],
) => {
  const usable = cart.filter(
    (item) => !item.isBlocked && (item.quantity ?? 0) > 0,
  );
  if (!isBogoStillValid(voucher, usable)) return 0;

  if (isBuyXFreeY(voucher)) return Math.max(1, voucher.freeQuantity ?? 1);

  // Plain BOGO: half of the eligible units (rounded down) are free.
  const buyItems = getBuyItems(voucher, usable);
  if (!hasFreeRuleFor(voucher)) return Math.floor(sumQty(buyItems) / 2);

  const freeItems = getFreeItems(voucher, usable);
  const unionQty = sumQty([
    ...new Map([...buyItems, ...freeItems].map((i) => [i.id, i])).values(),
  ]);
  return Math.min(Math.floor(unionQty / 2), sumQty(freeItems));
};

/**
 * Discount for one free unit of a BOGO voucher, by valueType:
 *   fixed      → the unit costs fixedPrice   (saving = price - fixedPrice)
 *   absolute   → RM discountAmount off       (saving = min(discountAmount, price))
 *   percentage → discountPercentage % off; 0% means the unit is fully free
 */
export const bogoUnitSaving = (
  voucher: {
    valueType?: string;
    fixedPrice?: number;
    discountAmount?: number;
    discountPercentage?: number;
  },
  unitPrice: number,
) => {
  const valueType = voucher.valueType?.toLowerCase();
  if (valueType === "fixed")
    return Math.max(unitPrice - (voucher.fixedPrice ?? 0), 0);
  if (valueType === "absolute")
    return Math.min(Math.max(voucher.discountAmount ?? 0, 0), unitPrice);
  const pct = voucher.discountPercentage ?? 0;
  return pct > 0 ? (unitPrice * pct) / 100 : unitPrice;
};

export const computeBogoDiscount = <T extends CartLike>(
  voucher: VoucherRule & {
    includeToppingPrice?: boolean;
    applyQuantity?: number;
    valueType?: string;
    fixedPrice?: number;
    discountAmount?: number;
  },
  cart: T[],
) => {
  const usable = cart.filter((item) => !item.isBlocked && (item.quantity ?? 0) > 0);
  const buyXFreeY = isBuyXFreeY(voucher);
  const freeUnitCount = bogoFreeUnitCount(voucher, usable);

  // BOGO: applyQuantity / purchaseQuantity / freeQuantity all follow the
  // eligible quantity / 2. Buy X Free Y keeps applyQuantity at 0 and its own
  // purchaseQuantity / freeQuantity.
  const quantities = buyXFreeY
    ? {
        applyQuantity: 0,
        purchaseQuantity: voucher.purchaseQuantity ?? 0,
        freeQuantity: voucher.freeQuantity ?? 0,
      }
    : freeUnitCount > 0
      ? {
          applyQuantity: freeUnitCount,
          purchaseQuantity: freeUnitCount,
          freeQuantity: freeUnitCount,
        }
      : {
          applyQuantity: voucher.applyQuantity ?? 0,
          purchaseQuantity: voucher.purchaseQuantity ?? 0,
          freeQuantity: voucher.freeQuantity ?? 0,
        };

  const candidates = hasFreeRuleFor(voucher)
    ? getFreeItems(voucher, usable)
    : getBuyItems(voucher, usable);
  const freeUnits = candidates.flatMap((item) =>
    Array.from({ length: item.quantity ?? 1 }, () => ({
      productCode: item.productCode,
      unitPrice: (item.price ?? 0) +
        (voucher.includeToppingPrice ? (item.toppingPrice ?? 0) : 0),
    })),
  ).sort((a, b) => a.unitPrice - b.unitPrice)
    .slice(0, freeUnitCount);
  const discountMenuItemCodes = freeUnits.map((unit) => unit.productCode);

  // Fixed / absolute BOGO send a cash discountAmount to the order-tax API,
  // computed from the units that were actually picked.
  const valueType = voucher.valueType?.toLowerCase();
  const cashDiscount =
    valueType === "fixed" || valueType === "absolute"
      ? {
          discountAmount:
            Math.round(
              freeUnits.reduce(
                (sum, unit) => sum + bogoUnitSaving(voucher, unit.unitPrice),
                0,
              ) * 100,
            ) / 100,
        }
      : {};

  return { ...quantities, freeUnitCount, discountMenuItemCodes, ...cashDiscount };
};

/** discountProductQuantity sent to calculate order tax. */
export const bogoDiscountProductQuantity = (voucher: {
  isBuyOneGetOne?: boolean;
  applyQuantity?: number;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
}) =>
  isBuyXFreeY(voucher)
    ? (voucher.freeQuantity ?? 0)
    : (voucher.applyQuantity ?? 0);

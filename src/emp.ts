/**
 * Request builders based on the saved client call sites.
 * No network transport or credentials. Verify IDs and response schemas against the router.
 */
type Store = { storeId: string; storeBrand: string };
type Service = "dinein" | "pickup";
type Context = Store & { method: Service; orderDateTime: string };
type VoucherLine = {
  menuCode: string;
  categoryId: string;
  price: number;
  toppingPrice: number;
  quantity: number;
  blocked?: boolean;
};
type VoucherDraft<T> = {
  accountId: string;
  storeId: string;
  voucherDetailsId: string | number;
  menuItems: T[];
  subtotal: number;
  actualDeliveryFee: number;
  actualDistance: number;
  orderDate: string;
  isBuyOneGetOne: boolean;
};
function orderType(method: Service) {
  if (method === "dinein") return "EATIN";
  if (method === "pickup") return "PICKUP";
  throw new Error("The reference does not specify the delivery code.");
}
export function qrLink(
  origin: string,
  outlet: { id: string; name: string },
  table: string | number,
) {
  if (!outlet.id || !/^\d{1,4}$/.test(String(table)) || Number(table) < 1)
    throw Error("Choose a store ID and a valid table number");
  const url = new URL("/menu", origin);
  url.search = new URLSearchParams({
    storeID: outlet.id,
    storeName: outlet.name,
    tableNo: String(table),
  }).toString();
  return url.href;
}
export const requests = {
  "get.getStoresNew": ({ storeBrand }: Store) => ({ storeBrand }),
  "get.getAllCateogories": (c: Context) => ({
    storeid: c.storeId,
    lang: "EN",
    orderType: orderType(c.method),
    storeBrand: c.storeBrand,
    orderDateTime: c.orderDateTime,
  }),
  "get.getMenuTimeControlProducts": (c: Context) => ({
    storeBrand: c.storeBrand,
    orderType: orderType(c.method),
  }),
  "get.getProductTopping": (
    c: Context,
    productID: string | number,
    toppingDateTime: string,
  ) => ({
    storeID: c.storeId,
    storeBrand: c.storeBrand,
    orderType: orderType(c.method),
    productID,
    toppingDateTime,
  }),
  "get.getRecentOrder": (accountID: string, brandId: string) => ({
    accountID,
    brandId,
  }),
  "post.getReorder": (sessionID: string, storeId: string, when: Date) => ({
    sessionID,
    storeId,
    orderDateTime: when.toISOString(),
  }),
  "post.getStoreVouchers": (
    c: Context,
    accountId: string,
    lines: VoucherLine[],
    deliveryFee: number,
  ) => {
    const cartItems = lines
      .filter((x) => !x.blocked)
      .map(({ menuCode, categoryId, price, toppingPrice, quantity }) => ({
        menuCode,
        categoryId,
        price,
        toppingPrice,
        quantity,
      }));
    const subtotal =
      cartItems.reduce(
        (sum, x) => sum + Math.round(x.price * 100) * x.quantity,
        0,
      ) / 100;
    return {
      accountId,
      storeId: c.storeId,
      orderType: orderType(c.method).toLowerCase(),
      subtotal,
      grandTotal: Math.round((subtotal + deliveryFee) * 100) / 100,
      brandId: c.storeBrand,
      lang: "en",
      cartItems,
    };
  },
  "post.selectVoucher": <T>(draft: VoucherDraft<T>) => ({
    accountId: draft.accountId,
    storeId: draft.storeId,
    voucherDetailsId: draft.voucherDetailsId,
    menuItems: draft.menuItems,
    subtotal: draft.subtotal,
    actualDeliveryFee: draft.actualDeliveryFee,
    actualDistance: draft.actualDistance,
    orderDate: draft.orderDate,
    isBuyOneGetOne: draft.isBuyOneGetOne,
  }),
};

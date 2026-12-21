import { StringValidation, z } from "zod";

import {
  createTRPCRouter,
  protectedProcedure,
  publicProcedure,
} from "@/server/api/trpc";
import { cookies } from "next/headers";
import { apiFetch } from "@/server/api/helpers/apiFetch";

export const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL;
export const API_BASE_URL_SUBMITORDER = process.env.NEXT_PUBLIC_API_URL;

export const API_URL = process.env.NEXT_PUBLIC_REWARDS_URL;
export const brandId = process.env.NEXT_PUBLIC_BRAND_ID;
// const cookieStore = await cookies();
// const themeCookie = cookieStore.get("theme");
// const theme = themeCookie ? themeCookie.value : "madamkwan";

type AssignReward = {
  success: string;
  reward: {
    spinRewardId: number;
    name: string;
    value: number;
    valueType: string;
    type: string;
    winningProbability: number;
    createdAt: string;
    updatedAt: string;
    createdBy: null | string;
    updatedBy: null | string;
    themeName: string;
  };
  pointsRedemption: {
    success: boolean;
    message: string;
    data: boolean;
  };
};

type GetChances = {
  success: boolean;
  chances: number;
  message: string;
  lastSpinDate: string;
  canSpin: boolean;
};
///////////////////////// Order Details

type StoreServiceTax = {
  tax1_Applicable: string;
  tax_1: number;
  tax2_Applicable: string;
  tax_2: number;
};

// type OrderPickupItem = {
//   id: string;
//   image: string;
//   name: string;
//   productCode: string;
//   rating: string;
//   price: number;
//   category: string;
//   sizeID: string;
//   sizeName: string;
//   value?: string; // Make 'value' optional
//   description: string;
//   itemQty: number;
//   tierNo?: number;
//   storeBrand?: string;
//   histOrderQty?: number;
//   desc?: string;
//   type?: string;
// };

// type OrderPickupDetails = {
//   id: string;
//   date: string;
//   time: string;
//   restaurant: string;
//   type: string;
//   progress: number;
//   items: OrderPickupItem[];
//   subtotal: string;
//   serviceTax: string;
//   voucherDiscount: string;
//   deliveryFee: string;
//   grandTotal: string;
//   pointsEarned: number;
// };

type RateOrder = {
  orderRateId: number;
  question: string;
  rateMode: string;
  rateStar: number;
  rateComment: string;
};

type OrderPickup = {
  id: string;
  storeID: string;
  restaurant: string;
  point: number;
  total: number;
  date: string;
  time: string;
  status: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  firstItemName: string;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  grandTotal: string;
  pointsEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  isBulkOrder: boolean;
  ratedOrders: RateOrder[];
  deliveryDT: string;
  eInvoiceUrl: string | null;
};

// type OrderDeliveryItem = {
//   id: string;
//   image: string;
//   name: string;
//   productCode: string;
//   rating: string;
//   price: number;
//   category: string;
//   sizeID: string;
//   sizeName: string;
//   value?: string; // Make 'value' optional
//   description: string;
//   itemQty: number;
//   tierNo?: number;
//   storeBrand?: string;
//   histOrderQty?: number;
//   desc?: string;
//   type?: string;
// };

// type OrderDeliveryDetails = {
//   id: string;
//   date: string;
//   time: string;
//   restaurant: string;
//   type: string;
//   progress: number;
//   items: OrderDeliveryItem[];
//   subtotal: string;
//   serviceTax: string;
//   voucherDiscount: string;
//   deliveryFee: string;
//   grandTotal: string;
//   pointsEarned: number;
// };

type OrderDeliveryList = {
  id: string;
  storeID: string;
  restaurant: string;
  point: number;
  total: number;
  date: string;
  time: string;
  status: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  grandTotal: string;
  pointsEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  isBulkOrder: boolean;
};

// New type definitions for Order
type OrderSession = {
  orderDate: string;
  storeID: string;
  sessionID: string;
  priceTier: string;
  tableNo: string;
  orderType: string;
  userName: string;
  phoneNumber: string;
  userEmail: string;
};

type OrderItem = {
  menuGroup: string;
  itemID: string;
  toppingList: string;
  toppingPrice: string;
  itemQty: string;
  itemPrice: string;
  totalPrice: string;
  sizeID: string;
  specialInstruction: string;
};
type VoucherList = {
  menuGroup: string;
  itemID: string;
  itemQty: string;
  itemPrice: string;
  totalPrice: string;
  sizeID: string;
  specialInstruction: string;
  voucherName: string;
};

type OrderRequest = {
  items: OrderItem[];
};

type OrderServiceTax = {
  tax_1: string;
  tax_2: string;
};

type OrderTotal = {
  subTotal: number;
  grandTotal: number;
};

type OrderDelivery = {
  deliveryFees: string;
  deliveryTax: string;
};

type OrderVoucher = {
  voucher: VoucherList[];
};

type OrderCultery = {
  isCultery: string;
};

type Order = {
  session: OrderSession;
  request: OrderRequest;
  serviceTax: OrderServiceTax;
  total: OrderTotal;
  delivery: OrderDelivery;
  cultery: OrderCultery;
  voucher: OrderVoucher;
};

const post: Order = {
  session: {
    orderDate: "",
    storeID: "",
    sessionID: "",
    priceTier: "",
    tableNo: "",
    orderType: "",
    userName: "",
    phoneNumber: "",
    userEmail: "",
  },
  request: {
    items: [],
  },
  serviceTax: {
    tax_1: "",
    tax_2: "",
  },
  total: {
    subTotal: 0,
    grandTotal: 0,
  },
  delivery: {
    deliveryFees: "",
    deliveryTax: "",
  },
  cultery: {
    isCultery: "",
  },
  voucher: {
    voucher: [],
  },
};

//-------------------------------------------------------Voucher
type RewardCatalogue = {
  rewardId: string;
  name: string;
  imageUrlReward: string;
  imageUrlVoucher: string;
  imageUrlOrder: string;
  cashPrice: string;
  pointPrice: number;
  value: number;
  valueType: string;
  redemptionValidity: number;
  redemptionStart: string;
  redemptionEnd: string;
  redemptionMethod: string;
  paymentMethod: string[];
  termAndCondition: string[];
  maxUserRedemption: number;
  totalRedemption: number;
  currentRedemptionCount: number;
  membershipTier: string;
  qrCode: string | null;
  barCode: string | null;
  rewardType: string;
  status: string;
  isStackable: boolean;
  isBundleable: boolean;
  purchaseQuantity: number | null;
  freeQuantity: number | null;
  createdAt: string;
  updatedAt: string;
  expiredAt: string;
  rewardCode: string;
  categoryId: string;
  minSpend: number;
  isAllStore: boolean;
  isAllMenuItem: boolean;
};

type VoucherValidityStore = {
  uponRedemptionDays: number;
  includeValidTime: boolean;
  validityEndAt: string;
  validityStartAt: string;
  storeId: string[];
  storeName: string;
};

type VoucherLanguage = {
  translatedPaymentMethod: string[];
  translatedTNC: string[];
  translatedHTR: string[];
};
type RewardPurchaseTransaction = {
  transReference: string | null;
};
type RewardList = {
  catalogueCategory: CatalogueCategory;
};

type CatalogueCategory = {
  type: string;
};

type Transaction = {
  rpTransactionId: string | null;
};

export type Voucher = import("@/lib/voucherFlow").FlowVoucher & {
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
  redemptionMethod: string;
  termAndCondition: string[];
  howToRedeem: string[];
  imageUrlVoucher: string;
  imageUrlOrder: string;
  voucherTypes: string;
  voucherStatus: string;
  IssuedMethod: string;
  rewardCatalogue: RewardList;
  voucherValidityStore: VoucherValidityStore[];
  voucherLanguage: VoucherLanguage[];
  voucherTransaction: Transaction[];
  createdAt: string;
  validUponHours: number;
  productType: string;
  applicableProductType: string;
  isBuyOneGetOne: boolean;
  includeToppingPrice: boolean;
  freeProductType: string;
  freeMenuItemCodes: string[];
  freeMenuCategoryId: string[];
  menuCategoryId: string[];
  isLowestPrice: boolean;
  applyQuantity: number;
  rewardCode: string;
  voucherType: string;
  maxCapped: string | null;
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;

  // calculated not sure where this used for*
  // displayAmount?: string;
  // validUntil?: string;
  // id?: string;
  // voucherTransaction: VoucherTransaction[];
};

export type StoreVoucher = import("@/lib/voucherFlow").FlowVoucher & {
  voucherDetailsId: string;
  value: number;
  deliveryFee: number;
  expiredAt: string;
  imageUrlVoucher: string;
  isAllMenuItem: boolean;
  isAllStore: boolean;
  isMenuItem: boolean;
  orderType: string[];
  name: string;
  valueType: string;
  menuItemCodes: string[];
  maxCapped: number;
  minSpendingAmount: number;
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  voucherValidityStore: VoucherValidityStore[];
  termAndCondition: string[];
  howToRedeem: string[];
  campaignId?: string;
  voucherTypes: string;
  freeMenuCategoryId: number[];
  freeMenuItemCodes: string[];
  freeProductType: string;
  productType: string;
  menuCategoryId: string[];
  applicableProductType: string;
  includeToppingPrice: boolean;
  isEligible?: boolean;
  rewardCatalogue: {
    catalogueCategory: {
      type: string;
    };
  };
  purchaseQuantity?: number | null;
  freeQuantity?: number | null;
  isBundleable: boolean;
};

export type ApplyPromoCode = {
  rewardId: string;
  rewardCode: string;
  isMenuItem: boolean;
  value: number;
  valueType: string;
  isBuyOneGetOne?: boolean;
};

type APIResponseVoucher = {
  success: boolean;
  message: string;
  data: Voucher[];
};

type APIResponseStoreVoucher = {
  success: boolean;
  message: string;
  data: StoreVoucher[];
};

type APIResponseSelectVoucher = {
  success: boolean;
  message: string;
  discount: string;
  name: string;
  maxCapped: number;
  promoCode?: string;
  menuCode: string;
  menuId: string;
  quantity: number;
  rewardType: string;
  voucherType: string;
  discountPercentage: number;
  rewardCode: string;
  rewardId: string;
  voucherTypes: string;
  minSpendingAmount?: number;
  discountMenuItemCodes?: string[];
  menuItemCodes?: string[];
  isAllMenuItem: boolean;
  isLowestPrice?: boolean;
  discountAmount: number;
  voucherCode: string;
  campaignId?: string;
  applyQuantity?: number;
  valueType?: string;
  value?: string | number;
  id?: string;
  includeToppingPrice?: boolean;
  isBuyOneGetOne?: boolean;
  storeList?: string[];
  validityEndAt?: Date;
  orderType?: string[];
  actualApplyQuantity?: number;
  menuCategoryId?: number[];
  productType?: string;
  applicableProductType?: string;
  freeProductType?: string;
  freeMenuItemCodes?: string[];
  freeMenuCategoryId?: number[];
  fixedPrice?: number;
  purchaseQuantity?: number;
  freeQuantity?: number;
};

type APIResponseApplyPromoCode = {
  success: boolean;
  message: string;
  error: string;
  data: ApplyPromoCode;
};

type APIResponseFreeItem = {
  success: boolean;
  message: string;
  filteredCategories: Category[];
};

//--------------------------------------Reward
type RewardValidityStore = {
  uponRedemptionDays: number;
  includeValidTime: boolean;
  validityEndAt: string;
  validityStartAt: string;
};

type Campaign = {
  id: number;
  type: string;
  campaignName: string;
  overridePrice: number;
  buyQty: number;
  freeQty: number;
  multiplierValue: number;
  stampThreshold: string;
  dayControl: string;
  dateFrom: Date;
  dateTo: Date;
  timeFrom: Date;
  timeTo: Date;
  isStackable: string;
  priority: number;
};

type RewardLanguage = {
  translatedTNC: string[];
  translatedPaymentMethod: string[];
};

type Reward = {
  rewardId: string;
  name: string;
  imageUrlVoucher: string;
  imageUrlReward: string;
  cashPrice: string | null;
  pointPrice: number | null;
  value: number;
  valueType: "absolute" | "percentage";
  maxCapped: number | null;
  redemptionMethod: "cash" | "points";
  isAllPaymentMethod: boolean;
  paymentMethod: string[];
  termAndCondition: string[];
  orderType: string[];
  isAllStore: boolean;
  isMenuItem: boolean;
  isAllMenuItem: boolean;
  menuItemCodes: string[] | null;
  deliveryFee: string | null;
  deliveryDistanceLimit: string | null;
  minSpendingAmount: number;
  expiredAt: string;
  voucherTypes: string;
  rewardLanguage: RewardLanguage[];
  rewardValidityStore: RewardValidityStore[];
};

type APIResponseReward = {
  message: string;
  data: Reward[];
};

type History = {
  voucherDetailsId: string;
  value: number;
  name: string;
  voucherTypes: string;
  voucherStatus: "expired" | "used";
  expiredAt: string;
  imageUrlOrder: string;
  redemptionMethod: string;
  valueType: string;
  updatedAt: string;
};

type APIResponseHistory = {
  success: boolean;
  data: History[];
};

type APIResponseRedemption = {
  success: boolean;
  message: string;
};

type APIResponseFlags = {
  data: Array<{
    storeId: string;
    productCode: string;
    flagName: string;
    flagType: string;
    flagProp: string;
    flagImage: string;
    startTime: string;
    endTime: string;
    active: string;
    productType: string;
  }>;
};

type RewardReceiptResponse = {
  rewardsPurchaseTransaction: {
    rpTransactionId: string;
    transReference: string;
    rewardId: string;
    createdAt: string;
    updatedAt: string;
    payChannel: string;
    status: string;
    voucherTransaction?: {
      voucherDetails: {
        value: number;
        valueType: string;
        imageUrlOrder: string;
        expiredAt: string;
        cashPrice: string | number;
        voucherTypes: string;
        name: string;
        orderType: string[];
      };
    }[];
  };
};

//-------------------------------get order summary
interface GetOrderItem {
  itemIDSub: any;
  meal: any;
  itemCategory: string;
  itemDesc: string;
  groupID: string;
  groupName: string;
  itemID: string;
  itemImage: string;
  itemKey: string;
  name: string;
  price: number;
  totalPrice: number;
  itemCode: string;
  itemQuantity: number;
  sizeID: string;
  sizeName: string;
  tierNo: number;
  itemType: string;
  remarks: string;
  productGroupName: string;
  value: string;
  rating: string; //
  itemSize: string; //
  id: string; //
  productCode: string; //
  category: string; //
  quantity: number;
  desc: string;
  image: string;
  type: string;
  toppings: string;
  toppingNames: string;
  toppingsPrice: number;
}

interface GetOrderResponse {
  displayID: string;
  orderID: string;
  sessionID: string;
  date: string;
  time: string;
  scheduledTime: string;
  deliveryDT: string;
  status: string;
  restaurant: string;
  restaurantAddr: string;
  storeInfo: {
    storeLat: number;
    storeLon: number;
    storeID: string;
    storePhoneNo: string;
  };
  opsStart: string;
  opsEnd: string;
  items: GetOrderItem[];
  imageDisplay: string;
  subtotalBeforeDiscount: string;
  subtotal: string;
  serviceTax: string;
  tax1Amount: number;
  tax2Amount: number;
  tax1Applicable: string;
  tax2Applicable: string;
  customerName: string;
  customerContact: string;
  customerEmail: string;
  // specialInstruction: string;
  // variantInformation: string;
  vouchers: Array<{
    voucherAmount: string;
    voucherID: string;
    voucherName: string;
  }>;
  discounts: Array<{
    discountAmount: string;
    discountID: string;
    discountName: string;
  }>;
  deliveries: Array<{
    deliveryFees: string;
    deliveryAddr: string;
    deliveryLat: number;
    deliveryLon: number;
    dlDate: string;
    dlTime: string;
    puDate: string;
    puTime: string;
  }>;
  grandTotal: string;
  pointsEarned: number;
  orderStatus: string;
  payment: Array<{
    paymentTime: string;
    paymentMethod: string;
    paymentState: string;
  }>;
  orderRemarks: string;
  orderType: string;
  isRating: boolean;
  eInvoiceUrl: string | null;
  isCultery: string;
  roundingApplicable: string;
  roundingAdjustment: string;
  isBulkOrder: boolean;
}

type Product = {
  image: string;
  name: string;
  productCode: string;
  productID: string;
  tierNo: number;
  price: number;
  categoryID: number;
  category: string;
  sizeID: string;
  sizeName: string;
  desc: string;
  type: string;
  groupName: string;
  storeBrand: string;
  histOrderQty: number;
  itemRemark: string;
  packaging: Packaging;
  productWeight: number;
};

type Packaging = {
  takeawaySizeId: string;
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
};

type FreeItemProduct = {
  image: string;
  name: string;
  productCode: string;
  productID: string;
  productType: string;
  tierNo: number;
  price: number;
  categoryID: number;
  category: string;
  sizeID: string;
  sizeName: string;
  desc: string;
  type: string;
  storeBrand: string;
  histOrderQty: number;
  packaging: Packaging;
  productWeight: number;
  rewardId: string;
  voucherType: string;
  rewardName: string;
  campaignId: string;
  minSpendingAmount: number;
  menuItemCodes: string[];
};

type Category = {
  categoryId: string;
  categoryType: string;
  categoryName: string;
  categoryDesc: string;
  categorySeq: number;
  categoryImageActive: string;
  categoryImageInactive: string;
  categoryStatus: string;
  categoryDisplayName: string;
  products: FreeItemProduct[];
};

interface ReorderItem {
  itemQty: number;
  totalPrice: number;
  topping?: string;
  toppingPrice: number;
  toppingNames?: string;
  orderType: string;
  storeID: string;
  isBusy: string;
  image: string;
  name: string;
  productCode: string;
  productID: string;
  productType: string;
  tierNo: number;
  price: number;
  categoryID: number;
  category: string;
  sizeID: string;
  sizeCode: string;
  sizeName: string;
  desc?: string;
  type: string;
  groupName: string;
  storeBrand: string;
  isNotBlock: string;
  histOrderQty: number;
  itemRemark: string;
  packaging?: Packaging;
  productWeight: number;
  hasTopping: boolean;
  campaign: Campaign;
}

interface APIResponseDeliveryFee {
  deliveryFee: number;
}

type paymentStatusResponse = {
  success: boolean;
  message: string;
};

type referralRewardResponse = {
  success: boolean;
  data: string;
  message: string;
};

type ResultResponse = {
  message: string;
  referenceNo: string;
  sessionID: string;
  url: string;
};

export type TaxCalculationResponse = {
  subTotal: string;
  subTotalBeforeDiscount: string;
  toppingPrice: string;
  tax1: string;
  tax2: string;
  deliveryFee: string;
  deliveryTax: string;
  voucher: string;
  discount: string;
  grandTotalBeforeRounding: string;
  roundingApplicable: string;
  roundingAdjustment: string;
  grandTotal: string;
  pointEarned: number;
  discountItems: DiscountItems[];
};

export type DiscountItems = {
  rewardId: string;
  productUuid: string;
  productCode: string;
  sizeID: string;
  quantityApplied: number;
  discountApplied: number;
};

type APIResponseVoucherDetails = {
  success: boolean;
  message: string;
  reward: rewardDetails;
};

type rewardDetails = {
  rewardId: string;
  rewardName: string;
  image: string;
  value: number;
  valueType: string;
  voucherTypes: string;
  cashPrice: string;
  pointPrice: number;
  minSpendingAmount: string;
  termAndCondition: string[];
  howToRedeem: string[];
  isAllStore: boolean;
  storeName: string;
  validityEndAt: Date;
  validityStartAt: Date;
  uponRedemptionDays: number;
  redemptionStartAt: Date;
  redemptionEndAt: Date;
  includeRedeemTime: boolean;
  includeRewardValidTime: boolean;
  category: string;
  redemptionMethod: string;
  orderType: string[];
};

export const accountProcedure = publicProcedure.use(async ({ ctx, next }) => {
  const cookieStore = await cookies();
  const accountId = cookieStore.get("accountId")?.value ?? "";

  return next({
    ctx: {
      ...ctx,
      accountId,
    },
  });
});

export const postRouter = createTRPCRouter({
  hello: publicProcedure
    .input(z.object({ text: z.string() }))
    .query(({ input }) => {
      return {
        greeting: `Hello ${input.text}`,
      };
    }),

  getStoreTax: accountProcedure
    .input(z.object({ storeID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/store/getStoreServiceTax?storeID=${input.storeID}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(
            `Failed to fetch store service tax: ${response.status}`,
          );
        }

        const data: StoreServiceTax[] = await response.json();
        return data[0]; // Assuming the response is an array with a single object
      } catch (error) {
        console.error("Error fetching store service tax:", error);
        throw error;
      }
    }),

  getRewardReceipt: accountProcedure
    .input(
      z.object({
        transReference: z.string(),
        transactionId: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/reward_purchase/receipt`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_purchase/receipt`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              transReference: input.transReference,
              transactionId: input.transactionId,
            }),
          },
        );

        const data = (await response.json()) as RewardReceiptResponse;

        if (!response.ok) {
          // Handle 404 or other error cases
          if (response.status === 404) {
            return {
              error: "Transaction not found",
              message: `No transaction found with reference: ${input.transReference}`,
            };
          }
          throw new Error(`Failed to fetch receipt: ${response.status}`);
        }

        // Get the transaction data
        const transaction = data.rewardsPurchaseTransaction;

        return {
          receipt: {
            // Pass through existing properties
            rpTransactionId: transaction.rpTransactionId,
            transReference: transaction.transReference,
            rewardId: transaction.rewardId,
            payChannel: transaction.payChannel,
            // Format and rename createdAt to orderTime
            orderDateTime: transaction.createdAt
              ? new Date(transaction.createdAt).toISOString()
              : null,
            // Format and rename updatedAt to paymentTime
            paymentDateTime: transaction.updatedAt
              ? new Date(transaction.updatedAt).toISOString()
              : null,
            status: transaction.status,
            value: transaction.voucherTransaction?.[0]?.voucherDetails?.value,
            valueType:
              transaction.voucherTransaction?.[0]?.voucherDetails?.valueType,
            expiredAt: transaction.voucherTransaction?.[0]?.voucherDetails
              ?.expiredAt
              ? new Date(
                  transaction.voucherTransaction?.[0]?.voucherDetails
                    ?.expiredAt,
                ).toLocaleDateString("en-GB", {
                  day: "2-digit",
                  month: "short",
                  year: "numeric",
                })
              : null,
            imageUrlOrder:
              transaction.voucherTransaction?.[0]?.voucherDetails
                ?.imageUrlOrder,
            cashPrice:
              typeof transaction.voucherTransaction?.[0]?.voucherDetails
                ?.cashPrice === "string"
                ? parseFloat(
                    transaction.voucherTransaction?.[0]?.voucherDetails
                      ?.cashPrice,
                  )
                : transaction.voucherTransaction?.[0]?.voucherDetails
                    ?.cashPrice,
            voucherTypes:
              transaction.voucherTransaction?.[0]?.voucherDetails?.voucherTypes,
            rewardName:
              transaction.voucherTransaction?.[0]?.voucherDetails?.name,
            orderTypes:
              transaction.voucherTransaction?.[0]?.voucherDetails?.orderType,
          },
        };
      } catch (error) {
        console.error("Error fetching reward receipt:", error);
        throw error;
      }
    }),

  getOrderList: accountProcedure
    .input(
      z.object({
        accountID: z.string(),
        orderType: z.string(),
        orderStatus: z.string(),
        page: z.number().default(1),
        pageSize: z.number().default(10),
      }),
    )
    .query(async ({ input, ctx }) => {
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${API_BASE_URL_SUBMITORDER}/Order/OrderList?accountID=${input.accountID}&orderType=${input.orderType}&orderStatus=${input.orderStatus}&page=${input.page}&pageSize=${input.pageSize}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(`Failed to fetch order list: ${response.status}`);
      }

      const apiResponse = (await response.json()) as { data?: OrderPickup[] };

      const orderList = apiResponse.data ?? [];

      return {
        orderList,
      };
    }),

  getOrderPickupList: accountProcedure
    .input(
      z.object({
        accountID: z.string(),
      }),
    )
    .query(async ({ input }) => {
      const response = await apiFetch(
        `${API_BASE_URL_SUBMITORDER}/Order/OrderPickupList?accountID=${input.accountID}&orderType=PICKUP%20NOW`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(
          `Failed to fetch order pickup list: ${response.status}`,
        );
      }

      const orderPickupList = (await response.json()) as OrderPickup[];

      return {
        orderPickupList,
      };
    }),

  getOrderDeliveryList: accountProcedure
    .input(
      z.object({
        accountID: z.string(),
      }),
    )
    .query(async ({ input }) => {
      const response = await apiFetch(
        `${API_BASE_URL_SUBMITORDER}/Order/OrderDeliveryList?accountID=${input.accountID}&orderType=DELIVERY%20NOW`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(
          `Failed to fetch order delivery list: ${response.status}`,
        );
      }

      const orderPickupList = (await response.json()) as OrderDeliveryList[];

      return {
        orderPickupList,
      };
    }),

  getOrderSummary: accountProcedure
    .input(z.object({ sessionID: z.string() }))
    .query(async ({ input, ctx }) => {
      console.log(
        `${API_BASE_URL_SUBMITORDER}/Order/GetOrderSummary?sessionID=${input.sessionID}`,
      );
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${API_BASE_URL_SUBMITORDER}/Order/GetOrderSummary?sessionID=${input.sessionID}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(`Failed to fetch data: ${response.status}`);
      } else {
        const res = (await response.json()) as GetOrderResponse;
        return res;
      }
    }),

  getReorder: accountProcedure
    .input(
      z.object({
        sessionID: z.string(),
        storeId: z.string(),
        orderDateTime: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${API_BASE_URL_SUBMITORDER}/Order/Reorder?sessionID=${input.sessionID}&storeId=${input.storeId}&orderDateTime=${input.orderDateTime}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(
          `Failed to fetch order delivery list: ${response.status}`,
        );
      }

      const reorderList = (await response.json()) as ReorderItem[];
      console.log(
        "RAW REORDER RESPONSE:",
        JSON.stringify(reorderList, null, 2),
      );

      return {
        reorderList,
      };
    }),

  // getOrderDeliveryList: publicProcedure
  //   .input(
  //     z.object({
  //       accountID: z.string(),
  //     })
  //   )
  //   .query(async ({ input }) => {
  //     const response = await apiFetch(
  //       `${API_BASE_URL_SUBMITORDER}/Order/OrderDeliveryList?accountID=${input.accountID}&orderType=DELIVERY%20NOW`
  //     );

  //     if (!response.ok) {
  //       throw new Error(`Failed to fetch order delivery list: ${response.status}`);
  //     }

  //     const orderPickupList = (await response.json()) as OrderDeliveryList[];

  //     return {
  //       orderPickupList: orderPickupList.map((order) => ({
  //         ...order,
  //         // Additional transformations if needed
  //         date: new Date(order.date).toISOString(),
  //         orderDetails: {
  //           ...order.orderDetails,
  //           date: new Date(order.orderDetails.date).toISOString(),
  //         },
  //       })),
  //     };
  //   }),

  // getOrderSummary: publicProcedure.input(z.object({ sessionID: z.string() })).query(async ({ input }) => {
  //   console.log(`${API_BASE_URL_SUBMITORDER}/Order/GetOrderSummary?sessionID=${input.sessionID}`);
  //   const response = await apiFetch(`${API_BASE_URL_SUBMITORDER}/Order/GetOrderSummary?sessionID=${input.sessionID}`);

  //   if (!response.ok) {
  //     throw new Error(`Failed to fetch data: ${response.status}`);
  //   } else {
  //     const res = (await response.json()) as GetOrderResponse[];
  //     return res[0];
  //   }
  // }),

  getStoreVouchers: accountProcedure
    .input(
      z.object({
        orderType: z.string(),
        subtotal: z.number(),
        grandTotal: z.number(),
        brandId: z.string(),
        lang: z.string(),
        cartItems: z.array(
          z.object({
            menuCode: z.string(),
            categoryId: z.string(),
            price: z.number(),
            toppingPrice: z.number(),
            quantity: z.number(),
          }),
        ),
        storeId: z.string(),
        accountId: z.string(),
      }),
    )
    .query(async ({ input }) => {
      const response = await apiFetch(
        // `http://localhost:3000/api/rewards/voucher_details/cart_voucher/${input.accountId}/${input.storeId}?brandId=${brandId}&orderType=${input.orderType}`,
        `${process.env.NEXT_PUBLIC_REWARDS_URL}/voucher_details/cart_voucher/${input.accountId}/${input.storeId}`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
          },
          body: JSON.stringify({
            orderType: input.orderType,
            subtotal: input.subtotal,
            grandTotal: input.grandTotal,
            brandId: input.brandId,
            lang: input.lang,
            cartItems: input.cartItems,
          }),
        },
      );
      if (!response.ok) {
        throw new Error(`Failed to fetch data: ${response.status}`);
      }

      const apiResponse = (await response.json()) as APIResponseStoreVoucher;

      return {
        vouchers: apiResponse.data.map((voucher) => ({
          ...voucher,
          id: voucher.voucherDetailsId,
          voucherDetailsId: voucher.voucherDetailsId,
          amount: voucher.value,
          deliveryFee: voucher.deliveryFee,
          imageUrlVoucher: voucher.imageUrlVoucher,
          isAllMenuItem: voucher.isAllMenuItem,
          isAllStore: voucher.isAllStore,
          orderTypes: voucher.orderType,
          isMenuItem: voucher.isMenuItem,
          name: voucher.name,
          valueType: voucher.valueType,
          menuItemCodes: voucher.menuItemCodes,
          maxCapped: voucher.maxCapped,
          value: voucher.value,
          expiredAt: voucher.expiredAt,
          orderType: voucher.orderType,
          minSpendingAmount: voucher.minSpendingAmount,
          isAllPaymentMethod: voucher.isAllPaymentMethod,
          paymentMethod: voucher.paymentMethod,
          howToRedeem: voucher.howToRedeem,
          termAndCondition: voucher.termAndCondition,
          rewardCatalogue: voucher.rewardCatalogue,
          catalogueCategory: voucher.rewardCatalogue.catalogueCategory,
          voucherValidityStore: voucher.voucherValidityStore ?? [],
          campaignId: voucher.campaignId ?? "",
          validUntil: new Date(voucher.expiredAt).toLocaleDateString("en-GB", {
            day: "2-digit",
            month: "short",
            year: "numeric",
          }),
          type: voucher.rewardCatalogue.catalogueCategory.type,
          voucherTypes: voucher.voucherTypes,
          freeMenuCategoryId: voucher.freeMenuCategoryId,
          freeMenuItemCodes: voucher.freeMenuItemCodes,
          freeProductType: voucher.freeProductType,
          productType: voucher.productType,
          menuCategoryId: voucher.menuCategoryId,
          applicableProductType: voucher.applicableProductType,
          includeToppingPrice: voucher.includeToppingPrice,
          purchaseQuantity: voucher.purchaseQuantity,
          freeQuantity: voucher.freeQuantity,
          isBundleable: voucher.isBundleable,
          isEligible: voucher.isEligible,
        })),
      };
    }),

  // this is used when voucher selection
  selectVoucher: accountProcedure
    .input(
      z.object({
        voucherDetailsId: z.string().optional(),
        menuItems: z
          .array(
            z.object({
              categoryId: z.number().optional(),
              menuId: z.string().optional(),
              menuCode: z.string(),
              price: z.number(),
              quantity: z.number(),
              packageFee: z.number(),
              toppingFee: z.number(),
              campaignType: z.string().optional(),
            }),
          )
          .optional(),
        actualDeliveryFee: z.number().optional(),
        actualDistance: z.number().optional(),
        subtotal: z.number().optional(),
        promoCode: z.string().optional(),
        storeId: z.string().optional(),
        accountId: z.string().optional(),
        orderDate: z.date().optional(),
        isBuyOneGetOne: z.boolean().optional(),
      }),
    )
    .mutation(async ({ input }) => {
      const response = await apiFetch(
        // `http://localhost:3000/api/rewards/voucher_details/select_voucher?brandId=${brandId}`,
        `${process.env.NEXT_PUBLIC_REWARDS_URL}/voucher_details/select_voucher?brandId=${brandId}`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
          },
          body: JSON.stringify(input),
        },
      );

      const result = (await response.json()) as APIResponseSelectVoucher;

      console.log("result select voucher", result);

      // ✅ Respect backend decision
      if (!response.ok || !result.success) {
        return {
          vouchers: {
            success: result.success,
            message: result.message,
            discount: result.discount ?? "",
            name: result.name ?? "",
            maxCapped: result.maxCapped ?? 0,
            promoCode: result.promoCode ?? "",
            menuCode: result.menuCode ?? "",
            quantity: result.quantity ?? 0,
            rewardType: result.rewardType ?? "",
            voucherType: result.voucherType ?? "",
            discountPercentage: result.discountPercentage ?? 0,
            rewardCode: result.rewardCode ?? "",
            rewardId: result.rewardId ?? "",
            voucherTypes: result.voucherTypes ?? "",
            minSpendingAmount: result.minSpendingAmount ?? 0,
            discountMenuItemCodes: result.discountMenuItemCodes ?? [],
            menuItemCodes: result.menuItemCodes ?? [],
            isAllMenuItem: result.isAllMenuItem ?? false,
            voucherCode: result.voucherCode ?? "",
            isLowestPrice: result.isLowestPrice ?? false,
            campaignId: result.campaignId ?? "",
            applyQuantity: result.applyQuantity ?? 0,
            discountAmount: result.discountAmount ?? 0,
            value: result.value ?? result.discount ?? "0",
            valueType: result.valueType ?? "",
            menuId: result.menuId ?? "",
            id: result.id ?? "",
            includeToppingPrice: result.includeToppingPrice ?? false,
            isBuyOneGetOne: result.isBuyOneGetOne ?? false,
            storeList: result.storeList ?? [],
            expiredAt: result.validityEndAt ?? null,
            orderType: result.orderType ?? [],
            actualApplyQuantity: result.actualApplyQuantity ?? 0,
            productType: result.productType ?? "",
            applicableProductType: result.applicableProductType ?? "",
            freeProductType: result.freeProductType ?? "",
            freeMenuItemCodes: result.freeMenuItemCodes ?? [],
            freeMenuCategoryId: result.freeMenuCategoryId ?? [],
            menuCategoryId: result.menuCategoryId ?? [],
            fixedPrice: result.fixedPrice ?? 0,
            purchaseQuantity: result.purchaseQuantity ?? 0,
            freeQuantity: result.freeQuantity ?? 0,
          },
        };
      }

      return {
        vouchers: {
          success: true,
          message: result.message,
          discount: result.discount ?? "",
          name: result.name ?? "",
          maxCapped: result.maxCapped ?? 0,
          promoCode: result.promoCode ?? "",
          menuCode: result.menuCode ?? "",
          quantity: result.quantity ?? 0,
          rewardType: result.rewardType ?? "",
          voucherType: result.voucherType ?? "",
          discountPercentage: result.discountPercentage ?? 0,
          rewardCode: result.rewardCode ?? "",
          rewardId: result.rewardId ?? "",
          voucherTypes: result.voucherTypes ?? "",
          minSpendingAmount: result.minSpendingAmount ?? 0,
          discountMenuItemCodes: result.discountMenuItemCodes ?? [],
          menuItemCodes: result.menuItemCodes ?? [],
          isAllMenuItem: result.isAllMenuItem ?? false,
          isLowestPrice: result.isLowestPrice ?? false,
          campaignId: result.campaignId ?? "",
          applyQuantity: result.applyQuantity ?? 0,
          discountAmount: result.discountAmount ?? 0,
          value: result.value ?? result.discount ?? "0",
          valueType: result.valueType ?? "",
          menuId: result.menuId ?? "",
          id: result.id ?? "",
          includeToppingPrice: result.includeToppingPrice ?? false,
          isBuyOneGetOne: result.isBuyOneGetOne ?? false,
          storeList: result.storeList ?? [],
          expiredAt: result.validityEndAt ?? null,
          orderType: result.orderType ?? [],
          actualApplyQuantity: result.actualApplyQuantity ?? 0,
          productType: result.productType ?? "",
          applicableProductType: result.applicableProductType ?? "",
          freeProductType: result.freeProductType ?? "",
          freeMenuItemCodes: result.freeMenuItemCodes ?? [],
          freeMenuCategoryId: result.freeMenuCategoryId ?? [],
          menuCategoryId: result.menuCategoryId ?? [],
          fixedPrice: result.fixedPrice ?? 0,
          purchaseQuantity: result.purchaseQuantity ?? 0,
          freeQuantity: result.freeQuantity ?? 0,
        },
      };
    }),

  applyPromoCode: accountProcedure
    .input(
      z.object({
        rewardCode: z.string(),
        menuCode: z.array(z.string()),
        subtotal: z.number(),
        accountId: z.string(),
        storeId: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3001/api/rewards/reward_catalogue/apply_promo_code?brandId=${brandId}`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue/apply_promo_code?brandId=${brandId}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
            body: JSON.stringify({
              rewardCode: input.rewardCode,
              menuCode: input.menuCode,
              subtotal: input.subtotal,
              accountId: input.accountId,
              storeId: input.storeId,
            }),
          },
        );

        const result = (await response.json()) as APIResponseApplyPromoCode;

        if (!response.ok || !result.success) {
          console.error("Voucher apply failed:", result.message);
          return {
            success: false,
            message: result.message ?? "Failed to apply promo code",
            error: result.error,
          };
        }

        return {
          reward: {
            success: result.success,
            id: result.data.rewardId,
            rewardCode: result.data.rewardCode,
            rewardId: result.data.rewardId,
            isMenuItem: result.data.isMenuItem,
            value: result.data.value,
            valueType: result.data.valueType,
            isBuyOneGetOne: result.data.isBuyOneGetOne ?? false,
          },
        };
      } catch (e) {
        console.error("Error:", e);
        return {
          success: false,
          message: "Cant apply promo code",
        };
      }
    }),

  rewardPurchasePaymentStatus: accountProcedure
    .input(
      z.object({
        orderId: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/reward_purchase/payment_status`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_purchase/payment_status`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
            body: JSON.stringify({
              orderId: input.orderId,
            }),
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          console.error(`API failed: ${response.status}`, errorText);

          return {
            success: false,
            message: errorText || "Something went wrong",
          };
        }

        const result = (await response.json()) as paymentStatusResponse;

        return {
          result,
        };
      } catch (e) {
        console.error("Error:", e);
        return {
          success: false,
          message: "Cant apply promo code",
        };
      }
    }),

  getVouchers: accountProcedure
    .input(z.object({ accountId: z.string(), lang: z.string() }))
    .query(async ({ input }) => {
      const response = await apiFetch(
        // `http://localhost:3000/api/rewards/reward_catalogue/my_voucher/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
        `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue/my_voucher/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
          },
        },
      );

      if (!response.ok) {
        return {
          success: false,
          message: "You don't have any voucher",
        };
      }

      // const apiResponse = await response.json();

      const apiResponse = (await response.json()) as APIResponseVoucher;

      console.log("chai reponse:", apiResponse);

      return {
        vouchers: apiResponse.data.map((voucher) => ({
          ...voucher,
          // Some issued-voucher records only include voucherDetailsId. Give the
          // client one consistent identity for rendering and selection.
          id: voucher.id || voucher.voucherDetailsId,
          // Add any transformations needed for dates
          expiredAt: new Date(voucher.expiredAt).toISOString(),
          // Explicitly map new fields from API response
          createdAt: voucher.createdAt,
          validUponHours: voucher.validUponHours ?? 0,
          productType: voucher.productType ?? "",
          applicableProductType: voucher.applicableProductType ?? "",
          freeProductType: voucher.freeProductType ?? "",
          freeMenuItemCodes: voucher.freeMenuItemCodes ?? [],
          freeMenuCategoryId: voucher.freeMenuCategoryId ?? [],
          menuCategoryId: voucher.menuCategoryId ?? [],
          isLowestPrice: voucher.isLowestPrice ?? false,
          applyQuantity: voucher.applyQuantity ?? 0,
          rewardCode: voucher.rewardCode ?? "",
          voucherType: voucher.voucherType ?? "",
          maxCapped: voucher.maxCapped ?? null,
        })),
      };
    }),

  getRewards: accountProcedure
    .input(z.object({ accountId: z.string(), lang: z.string() }))
    .query(async ({ input }) => {
      const response = await apiFetch(
        //   `http://localhost:3000/api/rewards/reward_catalogue/rewards/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
        `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue/rewards/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
          },
        },
      );

      if (!response.ok) {
        throw new Error(
          `Failed to fetch rewards: ${response.status} - ${response.statusText}`,
        );
      }

      const apiResponse = (await response.json()) as APIResponseReward;
      console.log("reward here:", apiResponse);

      // Transform the data to match your frontend RewardCard format
      return {
        rewards: apiResponse.data.map((reward) => ({
          id: reward.rewardId,
          name: reward.name,
          imageUrlReward: reward.imageUrlReward,
          imageUrlVoucher: reward.imageUrlVoucher,
          cashPrice: reward.cashPrice,
          points: reward.pointPrice,
          value: reward.value,
          valueType: reward.valueType,
          maxCapped: reward.maxCapped,
          redemptionMethod: reward.redemptionMethod,
          isAllPaymentMethod: reward.isAllPaymentMethod,
          paymentMethod:
            reward.rewardLanguage?.[0]?.translatedPaymentMethod ?? [],
          termAndCondition: reward.rewardLanguage?.[0]?.translatedTNC ?? [],
          orderTypes: reward.orderType,
          isAllStore: reward.isAllStore,
          isMenuItem: reward.isMenuItem,
          isAllMenuItem: reward.isAllMenuItem,
          menuItemCodes: reward.menuItemCodes,
          deliveryFee: reward.deliveryFee,
          deliveryDistanceLimit: reward.deliveryDistanceLimit,
          minSpendingAmount: reward.minSpendingAmount,
          expiredAt: reward.expiredAt,
          voucherTypes: reward.voucherTypes,
          includeValidTime: reward.rewardValidityStore[0].includeValidTime,
          validStartAt: reward.rewardValidityStore[0].validityStartAt,
          validEndAt: reward.rewardValidityStore[0].validityEndAt,
          uponRedemptionDays: reward.rewardValidityStore[0].uponRedemptionDays,
        })),
      };
    }),

  getVoucherDetails: accountProcedure
    .input(z.object({ voucherId: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/reward_catalogue/voucher_details/${input.voucherId}?brandId=${brandId}`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue/voucher_details/${input.voucherId}?brandId=${brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
          },
        );

        console.log("responsess", response);

        if (!response.ok) {
          throw new Error(
            `Failed to fetch voucher details: ${response.status} - ${response.statusText}`,
          );
        }

        const apiResponse =
          (await response.json()) as APIResponseVoucherDetails;

        console.log("apiResponse", apiResponse);

        if (!apiResponse.success) {
          return {
            success: false,
            message: apiResponse.message,
          };
        }

        return {
          voucher: {
            success: apiResponse.success,
            message: apiResponse.message,
            rewardId: apiResponse.reward.rewardId,
            rewardName: apiResponse.reward.rewardName,
            image: apiResponse.reward.image,
            value: apiResponse.reward.value,
            valueType: apiResponse.reward.valueType,
            cashPrice: apiResponse.reward.cashPrice,
            pointPrice: apiResponse.reward.pointPrice,
            minSpendingAmount: apiResponse.reward.minSpendingAmount,
            termAndCondition: apiResponse.reward.termAndCondition,
            howToRedeem: apiResponse.reward.howToRedeem,
            isAllStore: apiResponse.reward.isAllStore,
            storeName: apiResponse.reward.storeName,
            validityEndAt: apiResponse.reward.validityEndAt,
            validityStartAt: apiResponse.reward.validityStartAt,
            uponRedemptionDays: apiResponse.reward.uponRedemptionDays,
            redemptionStartAt: apiResponse.reward.redemptionStartAt,
            redemptionEndAt: apiResponse.reward.redemptionEndAt,
            includeRedeemTime: apiResponse.reward.includeRedeemTime,
            includeRewardValidTime: apiResponse.reward.includeRewardValidTime,
            category: apiResponse.reward.category,
            redemptionMethod: apiResponse.reward.redemptionMethod,
            voucherTypes: apiResponse.reward.voucherTypes,
            orderTypes: apiResponse.reward.orderType,
          },
        };
      } catch (error) {
        return {
          success: false,
          message: "Failed to fetch voucher details",
        };
      }
    }),

  getHistory: accountProcedure
    .input(z.object({ accountId: z.string(), lang: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/history/get_voucher_history/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/history/get_voucher_history/${input.accountId}?lang=${input.lang}&brandId=${brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch history: ${response.status}`);
        }

        const apiResponse = (await response.json()) as APIResponseHistory;
        return {
          history: apiResponse.data.map((voucher) => ({
            id: voucher.voucherDetailsId,
            value: voucher.value,
            name: voucher.name,
            valueType: voucher.valueType,
            voucherTypes: voucher.voucherTypes,
            status: voucher.voucherStatus,
            imageUrlOrder: voucher.imageUrlOrder,
            redemptionMethod: voucher.redemptionMethod,
            expiredAt: new Date(voucher.expiredAt).toLocaleDateString("en-GB", {
              day: "2-digit",
              month: "short",
              year: "numeric",
            }),
            updatedAt: new Date(voucher.updatedAt).toLocaleDateString("en-GB", {
              day: "2-digit",
              month: "short",
              year: "numeric",
            }),
          })),
        };
      } catch (error) {
        console.error("Error fetching history:", error);
        throw error;
      }
    }),

  redeemReward: accountProcedure
    .input(
      z.object({
        rewardId: z.string(),
        accountId: z.string(),
        quantity: z.number(),
        storeId: z.string(),
        brandId: z.string(),
        // paymentMethod: z.string(),
        index: z.string().optional(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_URL}/reward_purchase/redeem_voucher?brandId=${brandId}`,
          //  `http://localhost:3000/api/rewards/reward_purchase/redeem_voucher?brandId=${brandId}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
            body: JSON.stringify({
              rewardId: input.rewardId,
              accountId: input.accountId,
              quantity: input.quantity,
              storeId: input.storeId,
              brandId: input.brandId,
              // paymentMethod: input.paymentMethod,
              index: input.index,
            }),
          },
        );

        if (!response.ok) {
          const errorBody = await response.json();
          return {
            response: "NOK",
            error: errorBody.error || errorBody.message,
          };
        }

        const data = await response.json();
        console.log("chai kian hun:", data);
        return { response: "OK", data: data };
      } catch (error) {
        console.error("Error redeeming reward:", error);
        return {
          response: "NOK",
          error: error instanceof Error ? error.message : "Unknown error",
        };
      }
    }),

  // referralReward: publicProcedure
  //   .input(
  //     z.object({
  //       referrerID: z.string(),
  //       referredID: z.string(),
  //     }),
  //   )
  //   .mutation(async ({ input }) => {
  //     try {
  //       const response = await apiFetch(
  //         `${API_URL}/reward_catalogue/automation/referral_reward?brandId=${brandId}`,
  //         // `http://localhost:3000/api/rewards/reward_catalogue/automation/referral_reward?brandId=${brandId}`,
  //         {
  //           method: "POST",
  //           headers: {
  //             "Content-Type": "application/json",
  //           },
  //           body: JSON.stringify({
  //             referrerID: input.referrerID,
  //             referredID: input.referredID,
  //           }),
  //         },
  //       );

  //       if (!response.ok) {
  //         const errorText = await response.text();
  //         console.error(`API failed: ${response.status}`, errorText);

  //         return {
  //           success: false,
  //           message:
  //             errorText ||
  //             "Something went wrong while applying referral reward",
  //         };
  //       }

  //       const result = (await response.json()) as referralRewardResponse;

  //       return {
  //         success: true,
  //         result,
  //       };
  //     } catch (e) {
  //       console.error("Error:", e);
  //       return {
  //         success: false,
  //         message: "Referral Reward unable to issues",
  //       };
  //     }
  //   }),

  // rollbackVoucher: publicProcedure
  //   .input(
  //     z.object({
  //       rewardId: z.string(),
  //       orderId: z.string(),
  //       storeId: z.string(),
  //       accountId: z.string(),
  //     }),
  //   )
  //   .mutation(async ({ input }) => {
  //     try {
  //       const response = await apiFetch(
  //         `${API_URL}/voucher_details/rollback_voucher?brandId=${brandId}`,
  //         // `http://localhost:3000/api/rewards/voucher_details/rollback_voucher?brandId=${brandId}`,
  //         {
  //           method: "POST",
  //           headers: {
  //             "Content-Type": "application/json",
  //           },
  //           body: JSON.stringify({
  //             rewardId: input.rewardId,
  //             orderId: input.orderId,
  //             storeId: input.storeId,
  //             accountId: input.accountId,
  //           }),
  //         },
  //       );

  //       if (!response.ok) {
  //         const errorText = await response.text();
  //         console.error(`API failed: ${response.status}`, errorText);

  //         return {
  //           success: false,
  //           message:
  //             errorText ||
  //             "Something went wrong while applying referral reward",
  //         };
  //       }

  //       const result = (await response.json()) as paymentStatusResponse;

  //       return {
  //         success: true,
  //         result,
  //       };
  //     } catch (e) {
  //       console.error("Error:", e);
  //       return {
  //         success: false,
  //         message: "Referral Reward unable to issues",
  //       };
  //     }
  //   }),

  freeItemReward: publicProcedure
    .input(
      z.object({
        amount: z.number(),
        menuCodes: z.array(z.string()),
        rewardId: z.string(),
        storeId: z.string(),
        orderType: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/reward_catalogue/automation/free_item?brandId=${brandId}`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue/automation/free_item?brandId=${brandId}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
            body: JSON.stringify({
              amount: input.amount,
              menuCodes: input.menuCodes,
              rewardId: input.rewardId,
              storeId: input.storeId,
              orderType: input.orderType,
            }),
          },
        );

        const result = (await response.json()) as APIResponseFreeItem;

        if (!response.ok || !result.success) {
          return {
            success: false,
            message: result.message ?? "Failed to apply free item reward",
          };
        }

        return {
          success: true,
          categories: result.filteredCategories.map((c) => ({
            ...c,
            categoryId: `${c.categoryId}`,
            categoryImageActive: `${c.categoryImageActive}`,
            categoryImageInactive: `${c.categoryImageInactive}`,
            products: c.products.map((p) => ({
              ...p,
              image: `${p.image}`,
              id: p.productCode,
              price: p.price,
              name: p.name,
              category: `${c.categoryId}`,
              desc: p.desc,
              sizeID: p.sizeID,
              sizeName: p.sizeName,
              type: p.type,
              tierNo: p.tierNo,
              storeBrand: p.storeBrand,
            })),
          })),
        };
      } catch (e) {
        console.error("Error:", e);
        return {
          success: false,
          message: "There no free item reward available",
        };
      }
    }),

  checkRedemptionReward: accountProcedure
    .input(z.object({ rewardId: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          // `http://localhost:3000/api/rewards/reward_catalogue_check_redemption/${input.rewardId}?brandId=${brandId}`,
          `${process.env.NEXT_PUBLIC_REWARDS_URL}/reward_catalogue_check_redemption/${input.rewardId}?brandId=${brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(
            `Failed to fetch check redemption reward: ${response.status}`,
          );
        }

        const apiResponse = (await response.json()) as APIResponseRedemption;
        return {
          success: apiResponse.success,
          message: apiResponse.message,
        };
      } catch (error) {
        console.error("Error fetching check redemption reward:", error);
        throw error;
      }
    }),

  submitEmailInvoice: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
        email: z.string().email(),
      }),
    )
    .mutation(async ({ input }) => {
      const res = await apiFetch(
        `${process.env.NEXT_PUBLIC_API_URL}/email/${input.sessionId}?custEmail=${input.email}`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
        },
      );
      // console.log(res);
      return res.ok;
    }),

  submitOrderCancel: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      const accountId = ctx.accountId;
      const res = await apiFetch(
        `${process.env.NEXT_PUBLIC_API_URL}/Payment/cancel?sessionID=${input.sessionId}`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        },
      );
      // console.log(res);
      return res.ok;
    }),

  addVoucherCode: publicProcedure
    .input(
      z.object({
        rewardCode: z.string(),
        accountId: z.string(),
        quantity: z.number(),
      }),
    )
    .mutation(async ({ input }) => {
      const response = await apiFetch(
        `${API_URL}/voucher_details/apply_voucher_code`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
          },
          body: JSON.stringify({
            rewardCode: input.rewardCode,
            accountId: input.accountId,
            quantity: input.quantity,
          }),
        },
      );

      if (!response.ok) {
        const errorText = await response.text();
        console.error(
          `Failed to add voucher code: ${response.status}`,
          errorText,
        );
        throw new Error(`Failed to add voucher code: ${response.status}`);
      }

      const result = await response.json();
      const return_res = { response: "OK", result };
      console.log("result ", return_res);
      return return_res;
    }),

  submitOrder: accountProcedure
    .input(
      z.object({
        session: z.object({
          tableNo: z.string(),
          orderDate: z.string(),
          storeID: z.string(),
          sessionID: z.string(),
          orderType: z.string(),
          userName: z.string(),
          phoneNumber: z.string(),
          userEmail: z.string(),
          accID: z.string(),
          storeBrand: z.string(),
          orderNote: z.string(),
          isBulkOrder: z.string(),
        }),
        request: z.object({
          items: z.array(
            z.object({
              menuGroup: z.string(),
              itemID: z.string(),
              itemIDSub: z.string().optional(),
              toppingList: z.string(),
              toppingPrice: z.string(),
              itemQty: z.string(),
              itemPrice: z.string(),
              totalPrice: z.string(),
              sizeID: z.string(),
              specialInstruction: z.string(),
              itemName: z.string(),
              promoID: z.string(),
              promoDetailID: z.string(),
              weightGram: z.number(),
            }),
          ),
        }),
        serviceTax: z.object({
          tax_1: z.string(),
          tax_2: z.string(),
        }),
        total: z.object({
          subTotal: z.number(),
          grandTotal: z.number(),
        }),
        delivery: z.object({
          deliveryFees: z.number(),
          deliveryTax: z.number(),
          dlpuDateTime: z.string(),
        }),
        cultery: z.object({
          isCultery: z.string(),
        }),
        voucher: z.object({
          voucherList: z.array(
            z.object({
              menuGroup: z.string(),
              itemID: z.string(),
              itemCode: z.string(),
              itemQty: z.string(),
              itemPrice: z.string(),
              sizeID: z.string(),
              specialInstruction: z.string(),
              itemName: z.string(),
              promoCode: z.string(),
              voucherCode: z.string(),
              voucherType: z.string(),
              campaignId: z.string(),
              applicableProductId: z.array(z.string()),
            }),
          ),
        }),
        discount: z.object({
          discountList: z.array(
            z.object({
              menuGroup: z.string(),
              itemID: z.string(),
              itemCode: z.string(),
              itemQty: z.string(),
              itemPrice: z.string(),
              sizeID: z.string(),
              specialInstruction: z.string(),
              itemName: z.string(),
              promoCode: z.string(),
              voucherCode: z.string(),
              voucherType: z.string(),
              campaignId: z.string(),
              isValidated: z.boolean(),
              applicableProductId: z.array(z.string()),
            }),
          ),
        }),
        addressInfo: z.object({
          orderAddress: z.string(),
          orderPostcode: z.string(),
          orderLatitude: z.string(),
          orderLongitude: z.string(),
        }),
        payment: z.object({
          paymentType: z.string(),
        }),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      const requestBody = {
        session: { ...input.session },
        request: { items: input.request.items },
        serviceTax: { ...input.serviceTax },
        total: { ...input.total },
        delivery: { ...input.delivery },
        cultery: { ...input.cultery },
        voucher: { voucherList: input.voucher.voucherList },
        discount: { discountList: input.discount.discountList },
        addressInfo: { ...input.addressInfo },
        payment: { ...input.payment },
      };

      console.log("Request Body to API:", JSON.stringify(requestBody, null, 2));
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${process.env.NEXT_PUBLIC_API_URL}/OrderGeneric/SubmitOrder`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
          body: JSON.stringify({
            session: {
              tableNo: input.session.tableNo,
              orderDate: input.session.orderDate,
              storeID: input.session.storeID,
              sessionID: input.session.sessionID,
              orderType: input.session.orderType,
              userName: input.session.userName,
              phoneNumber: input.session.phoneNumber,
              userEmail: input.session.userEmail,
              accID: input.session.accID,
              storeBrand: input.session.storeBrand,
              orderNote: input.session.orderNote,
              isBulkOrder: input.session.isBulkOrder,
            },
            request: {
              items: input.request.items,
            },
            serviceTax: {
              tax_1: input.serviceTax.tax_1,
              tax_2: input.serviceTax.tax_2,
            },
            total: {
              subTotal: input.total.subTotal,
              grandTotal: input.total.grandTotal,
            },
            delivery: {
              deliveryFees: input.delivery.deliveryFees,
              deliveryTax: input.delivery.deliveryTax,
              dlpuDateTime: input.delivery.dlpuDateTime,
            },
            cultery: {
              isCultery: input.cultery.isCultery,
            },
            voucher: {
              voucherList: input.voucher.voucherList,
            },
            discount: {
              discountList: input.discount.discountList,
            },
            addressInfo: {
              orderAddress: input.addressInfo.orderAddress,
              orderPostcode: input.addressInfo.orderPostcode,
              orderLatitude: input.addressInfo.orderLatitude,
              orderLongitude: input.addressInfo.orderLongitude,
            },
            payment: {
              paymentType: input.payment.paymentType,
            },
          }),
        },
      );

      if (!response.ok) {
        const errorText = await response.text();
        console.error(`Failed to submit order: ${response.status}`, errorText);
        throw new Error(`Failed to submit order: ${response.status}`);
      }

      const result = (await response.json()) as ResultResponse;
      const return_res = { response: "OK", result };

      return return_res;
    }),

  calculateOrderTax: accountProcedure
    .input(
      z.object({
        items: z.array(
          z.object({
            productUuid: z.string(),
            productCode: z.string(),
            sizeID: z.string(),
            menuGroup: z.string(),
            unitPrice: z.number(),
            toppingPrice: z.number(),
            quantity: z.number(),
          }),
        ),
        submitVouchers: z.array(
          z.object({
            voucherProductCode: z.array(z.string()),
            voucherAmount: z.number(),
          }),
        ),
        submitDiscounts: z.array(
          z.object({
            rewardId: z.string(),
            discountProductCode: z.array(z.string()),
            discountAmount: z.number(),
            discountPercentage: z.number(),
            discountProductQuantity: z.number(),
            maxDiscountAmount: z.number(),
            withToppingPrice: z.boolean(),
            ruleType: z.string(),
            stackable: z.string(),
            priority: z.number(),
          }),
        ),
        deliveryFee: z.number(),
        deliveryTax: z.number(),
        storeID: z.string(),
        storeBrand: z.string(),
        accountId: z.string(),
        orderType: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      const requestBody = {
        items: input.items,
        submitVouchers: input.submitVouchers,
        submitDiscounts: input.submitDiscounts,
        deliveryFee: input.deliveryFee,
        deliveryTax: input.deliveryTax,
        storeID: input.storeID,
        storeBrand: input.storeBrand,
        accountId: input.accountId,
        orderType: input.orderType,
      };

      console.log("Request Body to API:", JSON.stringify(requestBody, null, 2));
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${process.env.NEXT_PUBLIC_API_URL}/Order/TaxCalculation`,
        {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
          body: JSON.stringify(requestBody),
        },
      );

      if (!response.ok) {
        const errorText = await response.text();
        console.error(
          `Failed to calculate order tax: ${response.status}`,
          errorText,
        );
        throw new Error(`Failed to calculate order tax: ${response.status}`);
      }

      const result = (await response.json()) as TaxCalculationResponse;
      const return_res = { response: "OK", result };
      console.log("result ", return_res);

      return return_res;
    }),

  getFlags: accountProcedure
    .input(z.object({ storeId: z.string() }))
    .query(async ({ input, ctx }) => {
      const accountId = ctx.accountId;
      const response = await apiFetch(
        `${process.env.NEXT_PUBLIC_API_URL}/Menu/flaglist?storeID=${input.storeId}`,
        {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        },
      );
      if (!response.ok) {
        throw new Error(`Failed to fetch flags: ${response.status}`);
      }
      const apiResponse = (await response.json()) as APIResponseFlags;
      return apiResponse;
    }),

  assignReward: accountProcedure
    .input(
      z.object({
        accountId: z.string(),
        brandId: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_URL}/spin_to_win/assign_reward`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              accountId: input.accountId,
              brandId: input.brandId,
            }),
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch assign reward: ${response.status} - ${errorText}`,
          );
        }

        const assignReward = (await response.json()) as AssignReward;
        return assignReward;
      } catch (error) {
        console.error("Error fetching group products:", error);
        throw error;
      }
    }),

  getChances: accountProcedure
    .input(
      z.object({
        accountId: z.string(),
        brandId: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(`${API_URL}/spin_to_win/get_chances`, {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
          body: JSON.stringify({
            accountId: input.accountId,
            brandId: input.brandId,
          }),
        });

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch assign reward: ${response.status} - ${errorText}`,
          );
        }

        const getChances = (await response.json()) as GetChances;
        return getChances;
      } catch (error) {
        console.error("Error fetching chances:", error);
        throw error;
      }
    }),

  getGroupProducts: accountProcedure
    .input(
      z.object({
        categoryID: z.string(),
        orderType: z.string(),
        priceTier: z.number(),
        groupName: z.string(),
        storeid: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Menu/GetGroupProducts`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              categoryID: input.categoryID,
              orderType: input.orderType,
              priceTier: input.priceTier,
              groupName: input.groupName,
              storeid: input.storeid,
            }),
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch group products: ${response.status} - ${errorText}`,
          );
        }

        const groupProducts = (await response.json()) as Product[];
        return {
          products: groupProducts.map((p) => ({
            ...p,
            image: `${process.env.NEXT_PUBLIC_PRODUCT_IMAGE_BUCKET}${p.image}`,
            name: p.name,
            productCode: p.productCode,
            tierNo: p.tierNo,
            price: p.price,
            categoryID: p.categoryID,
            // category: `${input.categoryID}`,
            category: p.category,
            sizeID: p.sizeID,
            sizeName: p.sizeName,
            desc: p.desc,
            type: p.type,
            groupName: p.groupName,
            histOrderQty: p.histOrderQty,
          })),
        };
      } catch (error) {
        console.error("Error fetching group products:", error);
        throw error;
      }
    }),

  getLatest: protectedProcedure.query(() => {
    return post;
  }),

  getSecretMessage: protectedProcedure.query(() => {
    return "you can now see this secret message!";
  }),

  getDeliveryFee: accountProcedure
    .input(
      z.object({
        storeid: z.string(),
        deliveryLon: z.number(),
        deliveryLat: z.number(),
        deliveryAddress: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/LastMile/deliveryFee`,
          {
            method: "POST", // Or GET depending on the API spec
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              storeid: input.storeid,
              deliveryLon: input.deliveryLon,
              deliveryLat: input.deliveryLat,
              deliveryAddress: input.deliveryAddress,
            }),
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch delivery fee: ${response.status}`);
        }

        // Parse response and validate it against the expected type
        const apiResponse: APIResponseDeliveryFee = await response.json();

        // Ensure response matches the expected structure
        if (typeof apiResponse.deliveryFee !== "number") {
          throw new Error("Invalid response format");
        }

        return {
          deliveryFee: apiResponse.deliveryFee,
        };
      } catch (error) {
        console.error("Error fetching delivery fee:", error);
        throw new Error("Could not fetch delivery fee");
      }
    }),

  rewardPaymentStatusUpdate: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        amount: z.number(),
        voucherDetailsId: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const response = await apiFetch(`${API_URL}/reward_payment`, {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
          body: JSON.stringify({
            accID: input.accID,
            amount: input.amount,
            voucherDetailsId: input.voucherDetailsId,
          }),
        });

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch voucher details: ${response.status} - ${errorText}`,
          );
        }
        const voucherDetails = await response.json();
        return { voucherDetails };
      } catch (error) {
        console.error("Error fetching voucher details:", error);
        throw error;
      }
    }),

  submitRating: accountProcedure
    .input(
      z.object({
        orderId: z.string(),
        orderSessionId: z.string(),
        storeBrand: z.string(),
        answers: z.array(
          z.object({
            orderRateId: z.number(),
            rateStar: z.number(),
            rateComment: z.string(),
          }),
        ),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL_SUBMITORDER}/OrderRate/SubmitRating`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              orderId: input.orderId,
              orderSessionId: input.orderSessionId,
              storeBrand: input.storeBrand,
              answers: input.answers,
            }),
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to submit rating: ${response.status} - ${errorText}`,
          );
        }

        const rawText = await response.text();

        let parsed: {
          success: boolean;
          message: string;
          rewards?: { rewardId: string; rewardName: string }[];
        };

        try {
          parsed = JSON.parse(rawText);
        } catch {
          throw new Error("Failed to parse rating submission response");
        }

        return parsed;
      } catch (error) {
        console.error("Error submitting rating:", error);
        throw error;
      }
    }),

  submitContactUs: accountProcedure
    .input(
      z.object({
        name: z.string(),
        email: z.string(),
        contactNumber: z.string(),
        categoryId: z.number().optional(),
        subject: z.string(),
        message: z.string(),
        brandId: z.string(),
        loyaltyAccountId: z.string(),
        extraFields: z.record(z.string()),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(`${API_BASE_URL}/ContactUs/submit`, {
          method: "POST",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
          body: JSON.stringify(input),
        });

        const responseText = await response.text();
        let result: unknown = {};
        try {
          result = responseText ? JSON.parse(responseText) : {};
        } catch {
          result = { message: responseText };
        }

        if (!response.ok) {
          throw new Error(
            `Failed to submit contact us enquiry: ${response.status}`,
          );
        }

        return result;
      } catch (error) {
        console.error("Error submitting contact us enquiry:", error);
        throw error;
      }
    }),

  postReferral: accountProcedure
    .input(
      z.object({
        phoneNo: z.string(),
        code: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/message/referral?phoneNo=${input.phoneNo}&code=${input.code}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to submit referal details: ${response.status} - ${errorText}`,
          );
        }

        const result = await response.text();

        return { result };
      } catch (error) {
        console.error("Error submitting referal details:", error);
        throw error;
      }
    }),
});

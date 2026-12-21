import { z } from "zod";

import {
  createTRPCRouter,
  protectedProcedure,
  publicProcedure,
} from "@/server/api/trpc";
import { cookies } from "next/headers";
import { apiFetch } from "@/server/api/helpers/apiFetch";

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

// Define a constant for the API URL with a fallback
const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL || "${process.env.NEXT_PUBLIC_API_URL}";

let post = {
  id: 1,
  name: "Hello World",
};

type Product = {
  image: string;
  name: string;
  productCode: string;
  rating: string;
  tierNo: number;
  price: number;
  category: string;
  sizeID: string;
  sizeName: string;
  sizeCode: string;
  desc: string;
  type: string;
  storeBrand: string;
  isNotBlock: string;
  histOrderQty: number;
  packaging: Packaging;
  productWeight: number;
  productSeq: number;
  campaign: Campaign;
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
type Packaging = {
  takeawayName: string;
  takeawayPrice: number;
  takeawayCode: string;
  takeawayType: string;
  takeawaySizeId: string;
};

type Category = {
  categoryId: number | string;
  categoryType: string;
  categoryName: string;
  categoryDesc: string;
  categorySeq: number;
  categoryImageActive: string;
  categoryImageInactive: string;
  categoryStatus: string;
  categoryDisplayName: string;
  products: Product[];
};

type UpsellingMeal = {
  mealId: string;
  mealName: string;
  mealCategory: string;
  mealPrice: number;
  mapType: string | null;
};

type UpsellingItem = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: UpsellingMeal[];
};

type ComboMealResponse = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: {
    mealId: string;
    mealName: string;
    mealCategory: string;
    mealPrice: number;
  }[];
};

type MenuBlockItem = {
  storeID: string;
  productCode: string;
  startTime: string;
  endTime: string;
  active: number;
  productName: string;
};

type RecentOrder = {
  firstItemName: string;
  totalItemQuantity: number;
  id: string;
  storeID: string;
  restaurant: string;
  total: number;
  date: string;
  time: string;
  status: string;
  orderRemark: string;
  isReorderable: boolean;
  type: string;
  sessionID: string;
  totalQty: number;
  totalWeightGram: number;
  isBulkOrder: boolean;
  subtotal: string;
  serviceTax: string;
  voucherDiscount: string;
  deliveryFee: string;
  grandTotal: string;
  pointEarned: number;
  deliveryAddress: string;
  deliveryPostCode: string;
  deliveryLat: string;
  deliveryLon: string;
  deliveryDT: string;
  ratedOrders: [];
};

type Store = {
  storePhone: string;
  storeOperationEnd: string;
  storeOperationStart: string;
  storeWeekendMon: string;
  storeWeekendTue: string;
  storeWeekendWed: string;
  storeWeekendThu: string;
  storeWeekendFri: string;
  storeWeekendSat: string;
  storeWeekendSun: string;
  storeID: string;
  storeName: string;
  storeDesc: string;
  storeAddress: string;
  storeLat: number;
  storeLon: number;
  storeImage: string;
  storeStatus: string;
  storeType: string;
  storePickUpStart: string;
  storePickUpEnd: string;
  storeDeliveryStart: string;
  storeDeliveryEnd: string;
  storePickUpInterval: number;
  storeDeliveryInterval: number;
  storeDeliveryFirstInterval: number;
  storePickUpFirstInterval: number;
  storePickUpEstimated: number;
  storeDeliveryEstimated: number;
  storeTypeOrderPeriod: number;
  storeTypeCustInterval_Mins: number;
  isDisplay: number;
  storePickupTimeSlot: string;
  storeDeliveryTimeSlot: string;
  storePriceTier: number;
  serviceType: string;
  serviceHours: string;
};

type StoreList = {
  storeID: string;
  storeName: string;
  storeDesc: string;
  storeAddress: string;
  serviceType: string;
  serviceHours: string;
  storeIp: string;
  storePriceTier: number;
  storeVerificationKey: string;
  storeDefine: string;
  region: string;
  storeSurveyLink: string;
  brandId: string;
  storeOperationStart: string;
  storeOperationEnd: string;
  storeWeekendMon: string;
  storeWeekendTue: string;
  storeWeekendWed: string;
  storeWeekendThu: string;
  storeWeekendFri: string;
  storeWeekendSat: string;
  storeWeekendSun: string;
  storeTax1: number;
  storeStatus: string;
  storeLat: number;
  storeLon: number;
  storePhone: string;
  storeImage: string;
  isCultery: string;
  isBusy: string;
  storeBrand: string;
  storePickupTimeSlot: string;
  storeDeliveryTimeSlot: string;
  storeType: string;
  storePickUpStart: string;
  storePickUpEnd: string;
  storeDeliveryStart: string;
  storeDeliveryEnd: string;
  storePickUpFirstInterval: number;
  storePickUpInterval: number;
  storeDeliveryFirstInterval: number;
  storeDeliveryInterval: number;
  storePickUpEstimated: number;
  storeDeliveryEstimated: number;
  storeTypeOrderPeriod: number;
  storeTypeCustInterval_Mins: number;
  isDisplay: number;
};

type StoreV3 = {
  storeId: string;
  storeCode: string;
  storeBrand: string;
  storeName: string;
  storeName2: string;
  storeAddress: string;
  postcode: string;
  storePhoneNo: string | null;
  storeTel: string;
  storeFax: string;
  storeEmail: string;
  storeLat: string;
  storeLon: string;
  storeImage: string | null;
  storeTierNo: string;
  recipeTierNo: string;
  storeType: string;
  storeActive: string;
  isBusy: string;
  operationStart: string;
  operationEnd: string;
  serviceHours: string;
  tax1Applicable: string;
  tax2Applicable: string;
  tax1: number | null;
  tax2: number | null;
  taxType: string;
  currencyCode: string;
  currencySymbol: string;
  serviceType: string;
  isCultery: string;
  isDisplay: number;
  storeTypeDeliveryOpsStart: string;
  storeTypeDeliveryOpsEnd: string;
  storeTypePickUpOpsStart: string;
  storeTypePickUpOpsEnd: string;
  storeTypePickUpInterval_Mins: number;
  storeTypePickUpFirstInterval_Mins: number;
  storeTypeDeliveryInterval_Mins: number;
  storeTypeDeliveryFirstInterval_Mins: number;
  storeTypePickUpEstimated_Mins: number;
  storeTypeDeliveryEstimated_Mins: number;
  storeTypeOrderPeriod_Days: number;
  storeTypeCustInterval_Mins: number;
  storePickupTimeSlot: string;
  storeDeliveryTimeSlot: string;
  storeReservationTimeSlot: string;
  storeReservationTimeFrame: number;
  storeReservationCapacity: number;
  storeReservationFirstInterval: string;
  storeReservationInterval: number;
  storeReservationGracePeriod: number;
  createdBy: string;
  createdStamp: string;
  modifiedBy: string;
  modifiedStamp: string;
  dataStamp: string;
};

type GetPolicy = {
  success: boolean;
  message: string;
  policy: Policy;
};

type Policy = {
  id: number;
  policyName: string;
  prefix: string;
  content: string;
  brand: string;
  createdBy: string;
  createdAt: string;
  updatedAt: string;
  updatedBy: string;
};

type ETA = {
  estimated_pickup: string | null;
  estimated_delivery: string | null;
};

type PaymentStatus = {
  status: string;
  last_update: string;
};

type RiderStatus = {
  event: string | null;
  orderId: string | null;
  rpsOrderId: string | null;
  reason: string | null;
  driverName: string | null;
  driverPhone: string | null;
};

type MenuTimeControlProducts = {
  productCode: string;
  validStartNow: string;
  validEndNow: string;
  validStartTimed: string;
  validEndTimed: string;
};

type Topping = {
  ingredientId: string;
  ingredientType: string;
  ingredientName: string;
  ingredientCode: string;
  productID: string;
  ingredientSizeCode: string;
  ingredientGroup: string;
  unitPrice: number;
  maxToppingCount: string;
  baseTopping: string;
  isExtraChoice: string;
  ingredientGroupName: string;
  modifierGroupSequence: number;
  modifierSequence: number;
  isBlocked: boolean;
  image: string;
};

type OrderRating = {
  id: number;
  title: string;
  rateDescription: string;
  sequence: number;
  rateMode: string;
  rateStatus: boolean;
  storeBrand: string;
};

type HasRated = {
  hasRated: boolean;
};

type ContactUsCategory = {
  id: number;
  categoryName: string;
  brandId: string;
  sequence: number;
  isActive: string;
};

export const getRouter = createTRPCRouter({
  getVoucherDetails: accountProcedure
    .input(z.object({ voucherId: z.string().min(1) }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const brandId = process.env.NEXT_PUBLIC_BRAND_ID ?? "";
        const rewardsBaseUrl =
          process.env.NEXT_PUBLIC_REWARDS_URL?.replace(/\/$/, "") ?? "";
        const query = new URLSearchParams({
          accountId,
          brandId,
          voucherId: input.voucherId,
        });
        const response = await apiFetch(
          `${rewardsBaseUrl}/get_voucher_details?${query.toString()}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_REWARD_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch voucher details: ${response.status} ${errorText}`,
          );
        }
        return (await response.json()) as Record<string, unknown> & {
          success: boolean;
          message: string;
          voucherDetailsId: string;
        };
      } catch (error) {
        console.error("Error fetching voucher details:", error);
        throw error;
      }
    }),

  getContactUsCategories: accountProcedure
    .input(z.object({ storeBrand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/ContactUs/categories?storeBrand=${encodeURIComponent(input.storeBrand)}`,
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
            `Failed to fetch contact us categories: ${response.status}`,
          );
        }

        const rawData = (await response.json()) as
          | ContactUsCategory[]
          | { categories?: ContactUsCategory[] };
        const categories = Array.isArray(rawData)
          ? rawData
          : (rawData.categories ?? []);

        return { categories };
      } catch (error) {
        console.error("Error fetching contact us categories:", error);
        throw error;
      }
    }),

  getAllCateogories: accountProcedure
    .input(
      z.object({
        storeid: z.string(),
        lang: z.string(),
        orderType: z.string(),
        storeBrand: z.string(),
        orderDateTime: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/GetCategory/v3?language=${input.lang}&storeID=${input.storeid}&orderType=${input.orderType}&storeBrand=${input.storeBrand}&orderDateTime=${input.orderDateTime}`,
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
        }

        const rawData = (await response.json()) as {
          category?: Category[];
          upselling?: UpsellingItem[];
        } & Record<string, unknown>;
        const categoriesData = Array.isArray(rawData)
          ? rawData
          : (rawData.category ?? []);
        const upsellingData = !Array.isArray(rawData)
          ? (rawData.upselling ?? [])
          : [];
        return {
          upselling: upsellingData,
          categories: (Array.isArray(categoriesData) ? categoriesData : []).map(
            (c: Category, idx: number) => ({
              ...c,
              categoryId: `${c.categoryId}`,
              categoryImageActive: `${process.env.NEXT_PUBLIC_CATEGORY_BUCKET}${c.categoryImageActive}`,
              categoryImageInactive: `${process.env.NEXT_PUBLIC_CATEGORY_BUCKET}${c.categoryImageInactive}`,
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
            }),
          ),
        };
      } catch (error) {
        console.error("Error fetching categories:", error);
        throw error;
      }
    }),

  getGroupProductsComboMeal: accountProcedure
    .input(
      z.object({
        productId: z.string(),
        storeBrand: z.string(),
        productGroupId: z.number(),
        storeId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      const { productId, storeBrand, productGroupId, storeId } = input;
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/GetGroupProductsComboMeal?productId=${productId}&storeBrand=${storeBrand}&productGroupId=${productGroupId}&storeId=${storeId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch combo meals: ${response.status}`);
        }

        const data = await response.json();
        return data as ComboMealResponse[];
      } catch (error) {
        console.error("Error fetching combo meals:", error);
        throw error;
      }
    }),

  getMenuBlocklist: accountProcedure
    .input(
      z.object({
        storeId: z.string(),
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/blocklist?storeID=${input.storeId}&storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch blocklist: ${response.status}`);
        }

        const blocklistData = (await response.json()) as MenuBlockItem[];
        return {
          blocklist: blocklistData,
        };
      } catch (error) {
        console.error("Error fetching menu blocklist:", error);
        return { blocklist: [] };
      }
    }),

  getToppingBlocklist: accountProcedure
    .input(
      z.object({
        storeId: z.string(),
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/blockListTopping?storeID=${input.storeId}&storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch blocklist: ${response.status}`);
        }

        const blockToppingListData = (await response.json()) as MenuBlockItem[];
        return {
          blockToppingList: blockToppingListData,
        };
      } catch (error) {
        console.error("Error fetching topping blocklist:", error);
        return { blockToppingList: [] };
      }
    }),

  getRecentOrder: accountProcedure
    .input(
      z.object({
        accountID: z.string(),
        brandId: z.string(),
        orderType: z.string().optional(), // 👈 now optional
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const params = new URLSearchParams({
          accountID: input.accountID,
          brandId: input.brandId,
        });

        // only append orderType if it was actually provided
        if (input.orderType) {
          params.append("orderType", input.orderType);
        }

        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Order/RecentOrderList?${params.toString()}`,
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
            `Failed to fetch recent orders list: ${response.status}`,
          );
        }

        const recentOrderData = (await response.json()) as RecentOrder;
        return {
          recentOrder: recentOrderData,
        };
      } catch (error) {
        console.error("Error fetching recent order:", error);
        return { recentOrder: null }; // 👈 fixed syntax + consistent casing with success path
      }
    }),

  getReservationPolicy: accountProcedure
    .input(
      z.object({
        storeId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Reservation/GetReservationPolicy?storeID=${input.storeId}`,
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
            `Failed to fetch reservation policy: ${response.status}`,
          );
        }

        const data = await response.json();
        return {
          reservationPolicy: data.policies || [],
        };
      } catch (error) {
        console.error("Error fetching reservation policy:", error);
        throw error;
      }
    }),

  getStores: accountProcedure
    .input(z.object({ storeBrand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Store?storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch store list: ${response.status}`);
        }

        const storeListData = (await response.json()) as StoreList[];

        if (!Array.isArray(storeListData)) {
          throw new Error("Store data is not in the expected format");
        }
        return {
          store: storeListData,
        };
      } catch (error) {
        console.error("Error fetching store list:", error);
        throw error;
      }
    }),

  getStoresNew: accountProcedure
    .input(z.object({ storeBrand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Store/v3?storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch store list: ${response.status}`);
        }

        const rawData = (await response.json()) as
          | { radius: number; storeList: StoreV3[] }
          | StoreV3[];

        let radius = 30000;
        let storeListData: StoreV3[];

        if (Array.isArray(rawData)) {
          storeListData = rawData;
        } else {
          radius = rawData.radius;
          storeListData = rawData.storeList;
        }

        return { radius, store: storeListData };
      } catch (error) {
        console.error("Error fetching store list:", error);
        throw error;
      }
    }),

  getPolicy: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
        policyName: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const url = `${API_BASE_URL}/GetPolicy?storeBrand=${
          input.storeBrand
        }&policyName=${encodeURIComponent(input.policyName)}`;

        const response = await apiFetch(url, {
          method: "GET",
          headers: {
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
        });

        const policyResponse = (await response.json()) as GetPolicy;

        return {
          policy: policyResponse.policy,
        };
      } catch (error) {
        console.error("Error fetching policy:", error);
        throw error;
      }
    }),

  getPickupStore: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Store/pickup?storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch store list: ${response.status}`);
        }

        const storeListData = (await response.json()) as Store[];

        if (!Array.isArray(storeListData)) {
          throw new Error("Store data is not in the expected format");
        }
        return {
          store: storeListData,
        };
      } catch (error) {
        console.error("Error fetching store list:", error);
        throw error;
      }
    }),

  getStoreList: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Store?storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch store list: ${response.status}`);
        }

        const storeListData = (await response.json()) as Store[];

        if (!Array.isArray(storeListData)) {
          throw new Error("Store data is not in the expected format");
        }
        return {
          store: storeListData,
        };
      } catch (error) {
        console.error("Error fetching store list:", error);
        throw error;
      }
    }),

  getDeliveryStore: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/Store/delivery?storeBrand=${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch store list: ${response.status}`);
        }

        const storeListData = (await response.json()) as Store[];

        if (!Array.isArray(storeListData)) {
          throw new Error("Store data is not in the expected format");
        }
        return {
          store: storeListData,
        };
      } catch (error) {
        console.error("Error fetching store list:", error);
        throw error;
      }
    }),

  getMenuTimeControlProducts: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
        orderType: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/timeControlProducts?orderType=${input.orderType}&storeBrand=${input.storeBrand}`,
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
            `Failed to fetch menu time control products: ${response.status}`,
          );
        }

        const menuTimeControlProducts =
          (await response.json()) as MenuTimeControlProducts[];

        if (!Array.isArray(menuTimeControlProducts)) {
          throw new Error(
            "Menu time control data is not in the expected format",
          );
        }
        return {
          menuTimeControlProducts: menuTimeControlProducts,
        };
      } catch (error) {
        console.error("Error fetching menu time control list:", error);
        throw error;
      }
    }),

  getOrderStatus: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Order/GetOrderStatus/${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch order status: ${response.status}`);
        }

        // Use .text() for plain string response
        const orderStatus = await response.text();

        return {
          orderStatus, // Return the plain string
        };
      } catch (error) {
        console.error("Error fetching menu order status:", error);
        throw error;
      }
    }),

  getEstimateTime: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/LastMile/getETA?sessionID=${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch estimated time: ${response.status}`);
        }

        const estimatedTime = (await response.json()) as ETA;

        return {
          estimatedTime,
        };
      } catch (error) {
        console.error("Error fetching estimated time:", error);
        throw error;
      }
    }),

  checkRiderStatus: accountProcedure
    .input(z.object({ sessionId: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/LastMile/checkRiderStatus?sessionID=${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch rider status: ${response.status}`);
        }

        const riderStatus = (await response.json()) as RiderStatus;

        return { riderStatus };
      } catch (error) {
        console.error("Error fetching rider status:", error);
        throw error;
      }
    }),

  getPaymentStatus: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Payment/status?sessionID=${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to payment status: ${response.status}`);
        }

        const paymentStatus = (await response.json()) as PaymentStatus;

        return {
          paymentStatus,
        };
      } catch (error) {
        console.error("Error fetching payment status:", error);
        throw error;
      }
    }),

  getPaymentRequest: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Payment/request?sessionID=${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to payment request: ${response.status}`);
        }

        const paymentRequest = await response.text();

        return {
          paymentRequest,
        };
      } catch (error) {
        console.error("Error fetching payment request:", error);
        throw error;
      }
    }),
  getRiderInfo: accountProcedure
    .input(
      z.object({
        sessionId: z.string(),
      }),
    )
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/LastMile/checkRiderStatus?sessionID=${input.sessionId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to fetch rider info: ${response.status}`);
        }

        const riderInfo = await response.json();

        return {
          riderInfo,
        };
      } catch (error) {
        console.error("Error fetching rider info:", error);
        throw error;
      }
    }),

  configPaymentTime: accountProcedure
    .input(z.object({ brandID: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/Config/order/config/paymentTime?brandID=${input.brandID}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch payment time required fields: ${response.status} - ${errorText}`,
          );
        }

        const paymentTimeText = await response.text();
        const paymentTime = Number(paymentTimeText); // convert to number

        if (isNaN(paymentTime)) {
          throw new Error(
            `Invalid number returned for payment time: ${paymentTimeText}`,
          );
        }

        return { required: paymentTime }; // returned as a number
      } catch (error) {
        console.error("Error fetching payment time required field:", error);
        throw error;
      }
    }),

  configDelivery: accountProcedure
    .input(z.object({ brandID: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${API_BASE_URL}/Config/delivery?brandID=${input.brandID}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch delivery distance required fields: ${response.status} - ${errorText}`,
          );
        }
        const deliveryDistance = await response.text();

        return { required: deliveryDistance };
      } catch (error) {
        console.error(
          "Error fetching delivery distance required field:",
          error,
        );
        throw error;
      }
    }),

  getProductTopping: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
        productID: z.string(),
        orderType: z.string(),
        storeID: z.string(),
        toppingDateTime: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Menu/Topping?productID=${input.productID}&storeBrand=${input.storeBrand}&storeID=${input.storeID}&orderType=${input.orderType}&toppingDateTime=${input.toppingDateTime}`,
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
        }

        const toppingData = (await response.json()) as Topping[];

        const transformed = toppingData.map((t) => ({
          ...t,
          image: t.image ?? "",
          isSelected: false, // default
        }));

        return {
          toppings: transformed,
        };
      } catch (error) {
        console.error("Error fetching topping:", error);
        throw error;
      }
    }),

  getOrderRating: accountProcedure
    .input(
      z.object({
        storeBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/OrderRate/GetActiveRates/${input.storeBrand}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to get order rating: ${response.status}`);
        }

        const orderRating = (await response.json()) as OrderRating[];

        return {
          orderRating,
        };
      } catch (error) {
        console.error("Error fetching payment status:", error);
        throw error;
      }
    }),

  getOrderHasRated: accountProcedure
    .input(
      z.object({
        sessionID: z.string(),
        brandId: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/OrderRate/HasRated/${input.sessionID}?brandId=${input.brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to get order has rated: ${response.status}`);
        }

        const hasRated = (await response.json()) as HasRated;

        return {
          hasRated,
        };
      } catch (error) {
        console.error("Error fetching payment status:", error);
        throw error;
      }
    }),

  create: protectedProcedure
    .input(z.object({ name: z.string().min(1) }))
    .mutation(async ({ input }) => {
      post = { id: post.id + 1, name: input.name };
      return post;
    }),

  getLatest: protectedProcedure.query(() => {
    return post;
  }),

  getSecretMessage: protectedProcedure.query(() => {
    return "you can now see this secret message!";
  }),
});

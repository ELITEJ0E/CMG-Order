import { z } from "zod";
import {
  createTRPCRouter,
  protectedProcedure,
  publicProcedure,
} from "@/server/api/trpc";
import { cookies } from "next/headers";
import { apiFetch } from "@/server/api/helpers/apiFetch";

export const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL;

export interface Banner {
  id: string;
  storeBrand: string;
  category: string;
  image: string;
  startDate: string;
  endDate: string;
  promoId: string;
  step: number;
  status: string;
  title: string;
  description: string;
  showPromoPeriod: boolean;
  promoStartAt: string;
  promoEndAt: string;
  showTermCondition: boolean;
  termCondition: string;
  callToModule: string;
  callToId: string;
  callToButtonName?: string;
  isPinned: boolean;
  pinnedAt: string;
  isFlash: boolean;
  isRecurringCountdown: boolean;
  flashRepeatPattern: string[];
  flashStartDate: string;
  flashEndDate: string;
  flashStartAt: string;
  flashEndAt: string;
  syncFlashFromDisplaySchedule: boolean;
  flashAllDay: boolean;
  hideAfterCountdown: boolean;
  linkDestination: string;
  linkId: string;
  sequence: number;
}

export type PromoProducts = {
  id: string;
  storeBrand: string;
  category: string;
  promotionDetails: PromoDetails;
  sequence: number;
  isPin: boolean;
  pinnedAt: string;
  syncedAt: string;
};

type PromoDetails = {
  PromoType: string;
  PromoGroup: string;
  PromoCode: string;
  PromoName: string;
  PromoName2: string;
  productType?: string;
  PromoStartDate: string;
  PromoEndDate: string;
  PromoStartAtOverwrite: string;
  PromoEndAtOverwrite: string;
  Price: PromoPrice[];
  CategoryList: string[];
  ProductChargeItemCount: number;
  ItemList: ItemList[];
};

type PromoPrice = {
  priceTier: string;
  prices: string;
  validFor: string;
};

type ItemList = {
  seq: number;
  productListing: ProductList[];
};

type ProductList = {
  itemType: string;
  itemCode: string;
  sizeCode: string;
  menuSurcharge: string;
  crustControl: CrustControl[];
  productName: string;
  sizeID: string;
};

type CrustControl = {
  crustCode: string;
  surchargeExclusion: string;
};

type BannerAndPromo = {
  banner: Banner;
  promo: PromoProducts;
};

export const promoRouter = createTRPCRouter({
  getAllBanner: publicProcedure
    .input(z.object({ category: z.string(), storeBrand: z.string() }))
    .query(async ({ input }) => {
      try {
        const cookieStore = await cookies();
        const accountId = cookieStore.get("accountId");
        const response = await apiFetch(
          `${API_BASE_URL}/Promotion/banner/get_category_and_flash?category=${input.category}&storeBrand=${input.storeBrand}`,

          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId?.value ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to get all banners: ${response.status}`);
        }
        const allBanner = (await response.json()) as BannerAndPromo[];

        return { banners: allBanner };
      } catch (error) {
        console.error("Error fetching all banners:", error);
        throw error;
      }
    }),
});

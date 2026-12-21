import { createTRPCRouter, publicProcedure } from "@/server/api/trpc";
import { z } from "zod";

export const membershipRouter = createTRPCRouter({
  getMembership: publicProcedure
    .input(z.object({ brandid: z.string(), type: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await fetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/rate/all?brand=${input.brandid}&type=${input.type}`,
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
            `Failed to fetch tiers: ${response.status} - ${errorText}`,
          );
        }
        const tiersData = await response.json();

        return tiersData.map((tier: any) => ({
          id: tier.id,
          configID: tier.configID,
          configName: tier.configName,
          configBrandName: tier.configBrandName,
          configDescription: tier.configDescription,
          configRedeemAmount: tier.configRedeemAmount,
          configConversionRate: tier.configConversionRate,
          activeDate: tier.activeDate,
          endDate: tier.endDate,
          tierGoal: tier.tierGoal,
          configUpgrade: tier.configUpgrade,
          expiryDays: tier.expiryDays,
          configImgUrl: tier.configImgUrl,
        }));
      } catch (error) {
        console.error("Error fetching tier info:", error);
        throw error;
      }
    }),
});

export const appRouter = createTRPCRouter({
  membership: membershipRouter,
});

export type AppRouter = typeof appRouter;

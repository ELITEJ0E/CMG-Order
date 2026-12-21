import { authRouter } from "@/server/api/routers/auth";
import { getRouter } from "@/server/api/routers/get";
import { postRouter } from "@/server/api/routers/post";
import { createCallerFactory, createTRPCRouter } from "@/server/api/trpc";
import { loyaltyRouter } from "./routers/loyalty";
import { membershipRouter } from "./routers/membership";
import { reservationRouter } from "./routers/reservation";
import { themeRouter } from "./routers/theme";
import { promoRouter } from "./routers/promotion";

/**
 * This is the primary router for your server.
 *
 * All routers added in /api/routers should be manually added here.
 */
export const appRouter = createTRPCRouter({
  post: postRouter,
  get: getRouter,
  theme: themeRouter,
  auth: authRouter,
  promotion: promoRouter,
  loyalty: loyaltyRouter,
  reservation: reservationRouter,
  membership: membershipRouter,
});

// export type definition of API
export type AppRouter = typeof appRouter;

/**
 * Create a server-side caller for the tRPC API.
 * @example
 * const trpc = createCaller(createContext);
 * const res = await trpc.post.all();
 *       ^? Post[]
 */
export const createCaller = createCallerFactory(appRouter);

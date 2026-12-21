import { z } from "zod";

import { type ThemeResponse } from "@/app/layout";
import { createTRPCRouter, publicProcedure } from "@/server/api/trpc";
import { cookies } from "next/headers";
import { apiFetch } from "@/server/api/helpers/apiFetch";

export const themeRouter = createTRPCRouter({
  getTheme: publicProcedure.input(z.object({})).query(async (ctx) => {
    const cookieStore = await cookies();
    const themeCookie = cookieStore.get("theme");
    const theme = themeCookie
      ? themeCookie.value
      : process.env.NEXT_PUBLIC_DEFAULT_THEME;
    const brandId = process.env.NEXT_PUBLIC_BRAND_ID ?? "";

    console.log(theme);
    console.log(`${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`);
    const res = await apiFetch(
      `${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}&brandId=${brandId}`,
      {
        method: "GET",
        headers: {
          "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
        },
      },
    );

    console.log("rese", res);

    const themeData = (await res.json()) as ThemeResponse;
    return themeData;
  }),

  setTheme: publicProcedure
    .input(z.object({ theme: z.string() }))
    .mutation(async (ctx) => {
      const { theme } = ctx.input;
      const cookieStore = await cookies();
      console.log("SETTING THEME", theme);
      cookieStore.set("theme", theme);
    }),
});

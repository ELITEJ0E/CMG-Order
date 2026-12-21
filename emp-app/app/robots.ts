import type { MetadataRoute } from "next";

export default function robots(): MetadataRoute.Robots {
  const appEnv =
    process.env.NEXT_PUBLIC_APP_ENV ??
    process.env.APP_ENV ??
    process.env.VERCEL_ENV ??
    process.env.NEXT_PUBLIC_VERCEL_ENV;
  const isStaging =
    appEnv === "staging" ||
    appEnv === "stage" ||
    appEnv === "stg" ||
    appEnv === "preview" ||
    (process.env.NEXT_PUBLIC_EMP_API_URL?.includes("staging") ?? false);

  if (isStaging) {
    return {
      rules: [
        {
          userAgent: "*",
          disallow: "/",
        },
      ],
    };
  }

  return {
    rules: [
      {
        userAgent: "*",
        allow: "/",
      },
    ],
  };
}


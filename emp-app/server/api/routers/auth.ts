import { createTRPCRouter, publicProcedure } from "@/server/api/trpc";
import { z } from "zod";
import { apiFetch } from "@/server/api/helpers/apiFetch";

const phoneNumberSchema = z.object({
  phoneNumber: z.string().min(10).max(15),
  storeBrand: z.string(),
});

const otpSMSSchema = z.object({
  account: z.string(),
  storeBrand: z.string(),
})

const otpVerificationSchema = z.object({
  phoneNumber: z.string(),
  otp: z.string().length(6),
  storeBrand: z.string(),
  source: z.string().optional(),
  sourceId: z.string().optional(),
});

const signatureVerification = z.object({
  signature: z.string(),
});

export const authRouter = createTRPCRouter({
  sendOtp: publicProcedure
    .input(phoneNumberSchema)
    .mutation(async ({ input }) => {
      try {
        console.log(
          `${process.env.NEXT_PUBLIC_API_URL}/Authentication/SendCode?phoneNumber=${input.phoneNumber}&storeBrand=${input.storeBrand}`,
        );
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Authentication/SendCode?phoneNumber=${input.phoneNumber}&storeBrand=${input.storeBrand}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to send OTP: ${response.statusText}`);
        }

        const data = await response.json();
        return {
          success: true,
          message: data.message || "OTP sent successfully",
        };
      } catch (error) {
        console.error("Error sending OTP:", error);
        throw new Error(
          error instanceof Error
            ? error.message
            : "An unexpected error occurred while sending OTP",
        );
      }
    }),

   sendOtpSMS: publicProcedure
    .input(otpSMSSchema)
    .mutation(async ({ input }) => {
      try {
        // First, get the OTP from the server for verification
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Authentication/send-otp`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json", // Corrected from contentType
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              account: input.account,
              storeBrand: input.storeBrand,
            }),
          },
        );

        if (!response.ok) {
          throw new Error("Failed to send OTP via SMS");
        }

        const data = await response.json();

        // Compare the OTP
        if (response.ok) {
          return {
            success: true,
            message: "OTP SMS verified successfully",
            data: data,
          };
        } else {
          throw new Error("Invalid OTP");
        }
      } catch (error) {
        console.error("Error verifying OTP:", error);
        throw new Error(
          error instanceof Error
            ? error.message
            : "An unexpected error occurred while verifying OTP",
        );
      }
    }),

  verifyOtp: publicProcedure
    .input(otpVerificationSchema)
    .mutation(async ({ input }) => {
      try {
        // First, get the OTP from the server for verification
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Authentication/signin`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json", // Corrected from contentType
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              phoneNumber: input.phoneNumber,
              otp: input.otp,
              brand: input.storeBrand,
              source: input.source,
              sourceId: input.sourceId,
            }),
          },
        );

        if (!response.ok) {
          throw new Error("Failed to verify OTP");
        }

        const data = await response.json();

        // Compare the OTP
        if (response.ok) {
          return {
            success: true,
            message: "OTP verified successfully",
            data: data,
          };
        } else {
          throw new Error("Invalid OTP");
        }
      } catch (error) {
        console.error("Error verifying OTP:", error);
        throw new Error(
          error instanceof Error
            ? error.message
            : "An unexpected error occurred while verifying OTP",
        );
      }
    }),

  authcode: publicProcedure
    .input(signatureVerification)
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Authentication/authcode?signature=${input.signature}`,
          {
            method: "GET",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );

        if (!response.ok) {
          throw new Error(`Failed to verify: ${response.statusText}`);
        }

        const resText = await response.text();
        console.log("hiii", resText);
        return resText;
      } catch (error) {
        console.error("Failed to verify:", error);
        throw new Error(
          error instanceof Error
            ? error.message
            : "An unexpected error occurred",
        );
      }
    }),
});

export const appRouter = createTRPCRouter({
  auth: authRouter,
});

export type AppRouter = typeof appRouter;

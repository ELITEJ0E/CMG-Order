import { z } from "zod";

import { createTRPCRouter, publicProcedure } from "@/server/api/trpc";
import { cookies } from "next/headers";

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

export const reservationRouter = createTRPCRouter({
  getReservationList: accountProcedure
    .input(
      z.object({
        customerID: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/GetReservationList?customerID=${input.customerID}`;
      const accountId = ctx.accountId;
      try {
        console.log("Fetching reservations from:", url);

        const response = await fetch(url, {
          method: "GET",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId,
          },
        });

        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Custom error handling
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          success: responseData.success || false,
          reservations: responseData.reservations || [],
        };
      } catch (error) {
        console.error("Error fetching reservations:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error(
          "Failed to fetch reservations. Please try again later.",
        );
      }
    }),

  getReservation: accountProcedure
    .input(
      z.object({
        sessionID: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/GetReservation/${input.sessionID}`;
      const accountId = ctx.accountId;

      try {
        console.log("Fetching reservations from:", url);

        const response = await fetch(url, {
          method: "GET",
          headers: {
            Accept: "*/*",
            "Content-Type": "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId,
          },
        });

        const responseText = await response.text();
        if (!responseText) {
          throw new Error("Empty response received from the API.");
        }

        let responseData;
        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Custom error handling
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          success: responseData.success || false,
          reservations: responseData.reservations || [],
        };
      } catch (error) {
        console.error("Error fetching reservations:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error(
          "Failed to fetch reservations. Please try again later.",
        );
      }
    }),

  addReservation: accountProcedure
    .input(
      z.object({
        storeID: z.string(),
        storeBrand: z.string(),
        custName: z.string(),
        custPhone: z.string(),
        custEmail: z.string(),
        custId: z.string(),
        paxDetails: z.object({
          adultPax: z.number(),
          childrenPax: z.number(),
        }),
        reservedDate: z.string(),
        reservedTime: z.string(),
        remarks: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/CreateReservation`;
      const accountId = ctx.accountId;
      const requestBody = {
        storeID: input.storeID,
        storeBrand: input.storeBrand,
        custName: input.custName,
        custPhone: input.custPhone,
        custEmail: input.custEmail,
        custId: input.custId,
        paxDetails: input.paxDetails,
        reservedDate: input.reservedDate,
        reservedTime: input.reservedTime,
        remarks: input.remarks,
      };

      try {
        console.log("Sending request to:", url);
        console.log("Request payload:", JSON.stringify(requestBody, null, 2));

        const response = await fetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "*/*",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId,
          },
          body: JSON.stringify(requestBody),
        });

        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Custom error handling
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          success: true,
          message: "Reservation added successfully!",
          data: responseData,
        };
      } catch (error) {
        console.error("Error adding reservation:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error("Failed to add reservation. Please try again later.");
      }
    }),

  cancelReservation: accountProcedure
    .input(
      z.object({
        reserveSessionID: z.string(), // The required session ID to cancel the reservation
      }),
    )
    .mutation(async ({ input, ctx }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/CancelReservation?reserveSessionID=${input.reserveSessionID}`;
      const accountId = ctx.accountId;

      try {
        console.log("Sending cancellation request to:", url);

        const response = await fetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "*/*",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId,
          },
        });

        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Handle error response with custom error message
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          success: true,
          message: responseData.message || "Reservation canceled successfully.",
          data: responseData.submittedData,
        };
      } catch (error) {
        console.error("Error canceling reservation:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error(
          "Failed to cancel reservation. Please try again later.",
        );
      }
    }),

  changeReservation: publicProcedure
    .input(
      z.object({
        storeID: z.string(),
        storeBrand: z.string(),
        custName: z.string(),
        custPhone: z.string(),
        custEmail: z.string(),
        custId: z.string(),
        paxDetails: z.object({
          adultPax: z.number(),
          childrenPax: z.number(),
        }),
        reservedDate: z.string(),
        reservedTime: z.string(),
        remarks: z.string(),
        reservedSessionID: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/ChangeReservation`;
      const requestBody = {
        storeID: input.storeID,
        storeBrand: input.storeBrand,
        custName: input.custName,
        custPhone: input.custPhone,
        custEmail: input.custEmail,
        custId: input.custId,
        paxDetails: input.paxDetails,
        reservedDate: input.reservedDate,
        reservedTime: input.reservedTime,
        remarks: input.remarks,
        reservedSessionID: input.reservedSessionID,
      };

      try {
        console.log("Sending request to:", url);
        console.log("Request payload:", JSON.stringify(requestBody, null, 2));

        const response = await fetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
          body: JSON.stringify(requestBody),
        });

        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Custom error handling
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          success: true,
          message: "Reservation added successfully!",
          data: responseData,
        };
      } catch (error) {
        console.error("Error adding reservation:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error("Failed to add reservation. Please try again later.");
      }
    }),

  confirmReservation: publicProcedure
    .input(
      z.object({
        reserveSessionID: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/ConfirmReservation?reserveSessionID=${input.reserveSessionID}`;
      try {
        const response = await fetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
        });
        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          return {
            success: false,
            message: responseData.message || "Reservation had been confirmed.",
            data: responseData.submittedData,
          };
        }
      } catch (error) {
        console.error("Error confirm the reservation:", error);
        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error(
          "Failed to confirm reservation. Please try again later.",
        );
      }
    }),

  reservationConfig: publicProcedure
    .input(
      z.object({
        storeID: z.string(),
      }),
    )
    .query(async ({ input }) => {
      const url = `${process.env.NEXT_PUBLIC_API_URL}/Reservation/config?storeID=${input.storeID}`;

      try {
        console.log("Fetching reservations config:", url);

        const response = await fetch(url, {
          method: "GET",
          headers: {
            Accept: "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
        });

        const responseText = await response.text();
        let responseData;

        try {
          responseData = JSON.parse(responseText);
        } catch (parseError) {
          console.error("Failed to parse response:", responseText);
          throw new Error(
            `API Error: Unable to parse response - ${responseText}`,
          );
        }

        if (!response.ok) {
          console.error("API Error Response:", responseText);

          // Custom error handling
          if (responseData?.message) {
            throw new Error(responseData.message);
          }

          throw new Error(`API Error: ${response.status} - ${responseText}`);
        }

        console.log("API Response:", responseData);

        return {
          reservationConfig: responseData,
        };
      } catch (error) {
        console.error("Error fetching reservations:", error);

        // If it's an error with a specific message, rethrow it
        if (error instanceof Error && error.message) {
          throw error;
        }

        // Fallback error message
        throw new Error(
          "Failed to fetch reservations config. Please try again later.",
        );
      }
    }),
});

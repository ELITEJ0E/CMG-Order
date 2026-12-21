import { z } from "zod";

import {
  createTRPCRouter,
  protectedProcedure,
  publicProcedure,
} from "@/server/api/trpc";
import { TableBody } from "@/components/ui/table";
import { cookies } from "next/headers";
import { apiFetch } from "@/server/api/helpers/apiFetch";

export const API_BASE_URL = process.env.NEXT_PUBLIC_API_URL;
let post = {
  id: 1,
  name: "Hello World",
};

interface WalletTransaction {
  transId: string;
  transDate: string;
  loyaltyWalletCustomerId: string;
  loyaltyWalletTopUpValue: number;
  loyaltyWalletDeductValue: number;
  loyaltyWalletCurrency: string;
  loyaltyBrandId: string;
  loyaltyTransactionReference: string;
  lastUpdDate: string;
}

interface Address {
  addressID: string;
  address: string;
  addressName: string;
  postcode: string;
  lat: number;
  lon: number;
  person: string;
  phone: string;
  addressUnitBlock: string;
  countryCode: string;
  defaul_address: boolean;
}

interface Wallet {
  walletid: string;
  walletValue: number;
  accLastLogin: string;
}

interface Value {
  id: string;
  pointsValue: number;
  lastUpdated: string;
}

interface ReferralHistory {
  programId: string;
  successRefCount: number;
}

interface Account {
  accID: string;
  accPhone: string;
  accName: string;
  accTier: string;
  acc_Addresses: Address[];
  acc_wallet: Wallet[];
  acc_gender: string;
  acc_image: string;
  acc_email: string;
  acc_dob: string;
  acc_value: Value[];
  accLastLogin: string;
  emailVerified: boolean;
  accCountry: string;
  isComplete: boolean;
  acc_refcode: string;
  createdAt: string;
  updatedAt: string;
  storeBrand: string;
  tierHistory: [];
  verified: boolean;
  consentYN: boolean;
  orderCount: number;
  referralHistory: ReferralHistory[];
  accIdForQr: string;
  accountStatus: string;
  lastOrderDateTime: Date;
  orderHistory: string[];
  firstOutlet: string;
  lastOutlet: string;
  segmentId: string;
  referralStatus: string;
  displayName: string;
  isNewMember: boolean;
  members_id: string;
  oldCardID: string;
  stamps: number;
  lifeTimeStamps: number;
  segmentName: string;
  marketing: boolean;
  ndSegments: string;
  tenure: number;
  timeSegment: string;
  weekSegment: string;
  beenreferred: boolean;
}

type APIResponseExpiry = {
  expiringPoints: number;
  expiryDate: string;
};

interface WalletHistoryItem {
  id: number;
  date: string;
  lastUpdDate: string;
  loyaltyBrandId: string;
  loyaltyTransactionReference: string;
  loyaltyWalletCurrency: string;
  loyaltyWalletCustomerId: string;
  loyaltyWalletDeductValue: number;
  loyaltyWalletTopUpValue: number;
  transDate: string;
  transId: string;
}

interface PointHistoryItem {
  exchangeType: string;
  expiryDate: string;
  lastUpdDate: string;
  loyaltyBrandId: string;
  loyaltyPointsCollected: number;
  loyaltyPointsConfigID: string;
  loyaltyPointsCustomerId: string;
  loyaltyPointsRedeemed: number;
  loyaltyTier: string;
  loyaltyTransReference: string;
  transDate: string;
  transId: string;
}

type LoyaltyTierItem = {
  id: string;
  configID: string;
  configName: string;
  configBrandName: string;
  configDescription: string;
  configCollectAmount: number;
  configRedeemAmount: number;
  configConversionRate: number;
  activeDate: string;
  endDate: string;
  tierGoal: number;
  expiryDays: number;
  config_type: string;
  configBenefits: string[];
  configUpgrade: number;
};

export type CheckInPrize = {
  dayId: string;
  dayName: string;
  points: number;
  action: boolean;
};

export type CheckInDesigns = {
  checkinWheelColor: {
    section1: string;
    section2: string;
  };
  checkinButtonColor: string;
  checkinFontType: string;
  checkinTextColor: string;
  checkinRewardColor: string;
  checkinIcon: string;
};

export type CheckInSettings = {
  checkinDescription: string;
  activeDate: string;
  endDate: string;
  checkinTermAndConditions: string;
  maxConsecutiveDays: number;
  isAllowedSkipDays: boolean;
  allowedSkipDays: number;
  pointValidityDay: number;
  checkinPrizeSettings: {
    prizes: CheckInPrize[];
  };
};

export type DailyCheckInProgram = {
  checkinDesigns: CheckInDesigns;
  checkinSettings: CheckInSettings;
  id: string;
  programId: string;
  createdBy: string;
  createdDateTime: string;
  updatedBy: string;
  updatedDateTime: string;
  published: boolean;
  status: string;
  isDeleted: boolean;
  programName: string;
  programDescription: string;
  programBrand: string;
};

export type CollectCheckInRequest = {
  accountId: string;
  id: string;
  programBrand: string;
};

export type DailyCheckInProgressItem = {
  day: number;
  dayName: string;
  points: number;
  isCheckedIn: boolean;
  checkedInDate?: string;
};

export type DailyCheckInProgressResponse = {
  id: string;
  accId: string;
  accBrand: string;
  programRecord: ProgramRecordItem[];
};

export type StampProgram = {
  stampType: string;
  stampDesigns: {
    useDefaultHeroImage: boolean;
    heroImageURL: string;
    useDefaultStampIcon: boolean;
    collectedStampIconURL: string;
    pendingStampIconURL: string;
    useDefaultRewardIcon: boolean;
    rewardToClaimIconURL: string;
    rewardClaimedIconURL: string;
    termAndConditions: string;
  };
  stampSetting: {
    minimumSpendAmount: number;
    stampsAwardedPerSpend: number;
    limitStampsPerDay: number;
    stampsRequiredForReward: number;
    isTieredRewards: boolean;
    stampRewardTiers: Array<unknown>;
    activeDate: string;
    endDate: string;
  };
  id: string;
  programId: string;
  createdBy: string;
  createdDateTime: string;
  updatedBy: string;
  updatedDateTime: string;
  published: boolean;
  status: string;
  isDeleted: boolean;
  programName: string;
  programDescription: string;
  programBrand: string;
};

// Update StampProgressResponse type
export type StampProgressResponse = {
  accId: string;
  accBrand: string;
  programRecord: Array<{
    entryId?: string;
    programBrand?: string;
    currentStampCount?: number;
    stampsRequiredForReward?: number;
    progressTowardsReward?: number;
    lastStampDate?: string | null;
    stampLog?: Array<{
      logTime?: string;
    }>;
  }>;
};

export type ProgramRecordItem = {
  entryId?: string;
  programId?: string;
  programBrand?: string;
  accLoginStreakCount?: number;
  lastCheckInDate?: string;
  checkInLog?: Array<{
    logDay?: string;
    logTime?: string;
  }>;
};

export type CheckInResponse = {
  id: string;
  acc_id: string;
  acc_login_time: string;
  streak_count: number;
  check_in_log: CheckInLog[];
};

export type CheckInLog = {
  log_day: string;
  log_time: string;
  point_collected: number;
};

type MembershipTierList = {
  id: string;
  createdBy: string;
  configBrandName: string;
  configID: string;
  configName: string;
  configDescription: string;
  configCollectAmount: number;
  configRedeemAmount: number;
  rewardVouchers: RewardVouchers[];
  configConversionRate: number;
  pointsExpiryDays: number;
  isExpiryDays: boolean;
  configType: string;
  configProgramType: string;
  configBenefits: ConfigBenefits[];
  configUpgrade: number;
  configImgUrl: string;
  configSequence: number;
  configStatus: string;
  published: boolean;
  // Old data
  // activeDate: string;
  // endDate: string;
  // tierGoal: number;
  // configTargetGroup: ConfigTargetGroup[];
  // expiryDays: number;
  // isRule: true;
  // ruleType: string;
  // referralPerUserLimit: number;
};

type RuleTypes = {
  rulesId: string;
  rulesName: string;
  rulesDescription: string;
};

type PointsValidityPeriod = {
  isEnabled: boolean;
  expiryDays: number;
};

type TargetGroups = {
  name: string;
};

type PointBasedConfig = {
  isRule: boolean;
  ruleTypes: RuleTypes[];
  rewardPoints: number;
  pointsValidityPeriod: PointsValidityPeriod;
  targetGroups: TargetGroups[];
};

type Referrer = {
  ruleTypes: RuleTypes[];
  rewardPoints: number;
  rewardVouchers: RewardVouchers[];
  pointsValidityPeriod: PointsValidityPeriod;
  isLimit: boolean;
  referralPerUserLimit: number;
};

type Referee = {
  ruleTypes: RuleTypes[];
  rewardPoints: number;
  rewardVouchers: RewardVouchers[];
  pointsValidityPeriod: PointsValidityPeriod;
};

type ReferralConfig = {
  referrer: Referrer;
  referee: Referee;
};

type ProfileConfig = {
  rewardPoints: number;
  pointsValidityPeriod: PointsValidityPeriod;
};

type SurveyConfig = {
  rewardPoints: number;
  pointsValidityPeriod: PointsValidityPeriod;
};

type PointSystemConfig = {
  conversionRate: number;
  pointExpired: number;
};

type LoyaltyProgram = {
  id: string;
  createdBy: string;
  configBrandName: string;
  configID: string;
  configName: string;
  configDescription: string;
  activeDate: string;
  endDate: string;
  isIncludeTime: boolean;
  configImgUrl: string;
  sequence: number;
  status: string;
  published: boolean;
  configType: string;
  configProgramType: string;
  pointBasedConfig: PointBasedConfig;
  referralConfig: ReferralConfig;
  profileConfig: ProfileConfig;
  surveyConfig: SurveyConfig;
  pointSystemConfig: PointSystemConfig;
};

type RewardVouchers = {
  voucherId: string;
  voucherName: string;
};

// type ConfigTargetGroup = {
//   name: string;
// };

type ConfigBenefits = {
  membershipPrivilegesId: string;
  privilegesName: string;
  imageUrl: string;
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

export const loyaltyRouter = createTRPCRouter({
  getLoyaltyAcc: accountProcedure
    .input(z.object({ accID: z.string(), brandId: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/account/${input.accID}/${input.brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch account: ${response.status}`);
        }
        const accData = (await response.json()) as Account;
        return { account: accData };
      } catch (error) {
        console.error("Error fetching acc info:", error);
        throw error;
      }
    }),

  getLoyaltyAddress: accountProcedure
    .input(z.object({ accID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/${input.accID}/addresses`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (response.status === 404) {
          // Handle the "No addresses found" case gracefully
          return {
            account: null,
          };
        }
        if (!response.ok) {
          throw new Error(`Failed to fetch account: ${response.status}`);
        }
        const accData = (await response.json()) as Address[];
        return { account: accData };
      } catch (error) {
        console.error("Error fetching acc info:", error);
        throw error;
      }
    }),

  // Update the mutation definition
  editLoyaltyAddress: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        oldAddress: z.object({
          addressID: z.string(),
          address: z.string(),
          addressName: z.string(),
          postcode: z.string(),
          lat: z.number(),
          lon: z.number(),
          person: z.string(),
          phone: z.string(),
          addressUnitBlock: z.string(),
          countryCode: z.string(),
          defaul_address: z.boolean(),
        }),
        newAddress: z.object({
          addressID: z.string(),
          address: z.string(),
          addressName: z.string(),
          postcode: z.string(),
          lat: z.number(),
          lon: z.number(),
          person: z.string(),
          phone: z.string(),
          addressUnitBlock: z.string(),
          countryCode: z.string(),
          defaul_address: z.boolean(),
        }),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/${input.accID}/addresses`,
          {
            method: "PUT",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json", // Explicitly request JSON response
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              oldAddress: {
                addressID: input.oldAddress.addressID,
                address: input.oldAddress.address,
                addressName: input.oldAddress.addressName,
                postcode: input.oldAddress.postcode,
                lat: input.oldAddress.lat,
                lon: input.oldAddress.lon,
                person: input.oldAddress.person,
                phone: input.oldAddress.phone,
                addressUnitBlock: input.oldAddress.addressUnitBlock,
                countryCode: input.oldAddress.countryCode,
                defaul_address: input.oldAddress.defaul_address,
              },
              newAddress: {
                addressID: input.newAddress.addressID,
                address: input.newAddress.address,
                addressName: input.newAddress.addressName,
                postcode: input.newAddress.postcode,
                lat: input.newAddress.lat,
                lon: input.newAddress.lon,
                person: input.newAddress.person,
                phone: input.newAddress.phone,
                addressUnitBlock: input.newAddress.addressUnitBlock,
                countryCode: input.newAddress.countryCode,
                defaul_address: input.newAddress.defaul_address,
              },
            }),
          },
        );

        // First try to parse as JSON
        const contentType = response.headers.get("content-type");
        let responseData: string;

        if (contentType?.includes("application/json")) {
          responseData = await response.json();
        } else {
          // If not JSON, get the text and throw an error with the message
          const errorText = await response.text();
          throw new Error(errorText);
        }

        if (!response.ok) {
          throw new Error(
            typeof responseData === "object"
              ? JSON.stringify(responseData)
              : responseData || `HTTP error! status: ${response.status}`,
          );
        }

        return responseData;
      } catch (error) {
        console.error("Error updating address info:", error);
        throw new Error(
          error instanceof Error ? error.message : "Unknown error occurred",
        );
      }
    }),

  addLoyaltyAddress: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        addressID: z.string(),
        address: z.string(),
        addressName: z.string(),
        postcode: z.string(),
        lat: z.number(),
        lon: z.number(),
        person: z.string(),
        phone: z.string(),
        addressUnitBlock: z.string(),
        countryCode: z.string(),
        defaul_address: z.boolean(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const url = `${process.env.NEXT_PUBLIC_LOYALTY_URL}/${input.accID}/addresses`;
        const requestBody = {
          addressID: input.addressID,
          address: input.address,
          addressName: input.addressName,
          postcode: input.postcode,
          lat: input.lat,
          lon: input.lon,
          person: input.person,
          phone: input.phone,
          addressUnitBlock: input.addressUnitBlock,
          countryCode: input.countryCode,
          defaulAddress: input.defaul_address,
        };

        console.log("Request URL:", url);
        console.log("Request body:", JSON.stringify(requestBody, null, 2));

        const response = await apiFetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            "X-Account-Id": accountId ?? "",
          },
          body: JSON.stringify(requestBody), // Sending single object, not an array
        });

        if (!response.ok) {
          const errorText = await response.text();
          console.error("Error response:", errorText);
          throw new Error(
            `Failed to add address: ${response.status} - ${errorText}`,
          );
        }

        const newAddRes = await response.json();
        return "OK";
      } catch (error) {
        console.error("Error add address info:", error);
        throw error;
      }
    }),

  addDefaultAddress: accountProcedure
    .input(
      z.object({
        accountId: z.string(),
        addressId: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        const url = `${process.env.NEXT_PUBLIC_LOYALTY_URL}/${input.accountId}/addresses/default`;
        const requestBody = {
          accountId: input.accountId,
          addressId: input.addressId,
        };

        console.log("Request URL:", url);
        console.log("Request body:", JSON.stringify(requestBody, null, 2));

        const response = await apiFetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
          },
          body: JSON.stringify(requestBody), // Sending single object, not an array
        });

        if (!response.ok) {
          const errorText = await response.text();
          console.error("Error response:", errorText);
          throw new Error(
            `Failed to set default address: ${response.status} - ${errorText}`,
          );
        }

        return "OK";
      } catch (error) {
        console.error("Error set default address:", error);
        throw error;
      }
    }),

  getLoyaltyTier: accountProcedure
    .input(
      z.object({
        rateTier: z.string(),
        brand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/rate?rateTier=${input.rateTier}&brand=${input.brand}`,
          {
            method: "GET",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId,
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch tier: ${response.status}`);
        }
        const apiResponse: LoyaltyTierItem = await response.json();
        console.log(apiResponse, "loyalttyyyy");
        return {
          configUpgrade: apiResponse.configUpgrade,
          configTierDetails: apiResponse, // Return the nested array directly
        };
        //  const tierRes = await response.json();
        // return { tier: tierRes };
      } catch (error) {
        console.error("Error fetching tier info:", error);
        throw error;
      }
    }),

  editLoyaltyAcc: accountProcedure
    .input(
      z
        .object({
          // for Nandos use
          members_id: z.string().optional(),
          oldCardID: z.string().optional(),
          stamps: z.number().optional(),
          lifeTimeStamps: z.number().optional(),
          segmentName: z.string().optional(),
          marketing: z.boolean().optional(),
          ndSegments: z.string().optional(),
          tenure: z.number().optional(),
          timeSegment: z.string().optional(),
          weekSegment: z.string().optional(),
          beenreferred: z.boolean().optional(),

          // for Nandos use
          accID: z.string(),
          accPhone: z.string(),
          accName: z.string(),
          accTier: z.string(),
          acc_Addresses: z.array(
            z.object({
              addressID: z.string(),
              address: z.string(),
              addressName: z.string(),
              postcode: z.string(),
              lat: z.number(),
              lon: z.number(),
              person: z.string(),
              phone: z.string(),
              addressUnitBlock: z.string(),
              countryCode: z.string(),
              defaul_address: z.boolean(),
            }),
          ),
          acc_wallet: z
            .array(
              z.object({
                walletid: z.string(),
                walletValue: z.number(),
                accLastLogin: z.string(),
              }),
            )
            .optional(),
          acc_gender: z.string(),
          acc_image: z.string(),
          acc_email: z.string(),
          acc_dob: z.string(),
          acc_value: z
            .array(
              z.object({
                id: z.string(),
                pointsValue: z.number(),
                lastUpdated: z.string(),
              }),
            )
            .optional(),
          accLastLogin: z.string(),
          emailVerified: z.boolean(),
          consentYN: z.boolean(),
          accCountry: z.string(),
          acc_refcode: z.string(),
          isComplete: z.boolean(),
          createdAt: z.string(),
          updatedAt: z.string(),
          storeBrand: z.string(),
          referralHistory: z.array(
            z.object({
              programId: z.string(),
              successRefCount: z.number(),
            }),
          ),
          tierHistory: z.array(
            z.object({
              newTier: z.string(),
              previousTier: z.string(),
              updatedAt: z.string(),
            }),
          ),
          verified: z.boolean(),
          orderCount: z.number(),
          accountStatus: z.string(),
          lastOrderDateTime: z.date().optional(),
          orderHistory: z.array(z.string()),
          firstOutlet: z.string(),
          lastOutlet: z.string(),
          segmentId: z.string(),
          accIdForQr: z.string(),
          referralStatus: z.string(),
          displayName: z.string(),
          isNewMember: z.boolean(),
        })
        .strict(), // Add this to catch any unexpected fields
    )
    .mutation(async ({ input, ctx }) => {
      try {
        console.log("Received input:", JSON.stringify(input, null, 2));
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/account/${input.accID}`,
          {
            method: "PUT",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              ...input,
              // Explicitly handle optional fields
              acc_wallet: input.acc_wallet ?? [],
              acc_value: input.acc_value ?? [],
            }),
          },
        );

        console.log("Response status:", response.status);
        const responseText = await response.text();
        console.log("Response body:", responseText);

        if (!response.ok) {
          throw new Error(
            `Failed to update account: ${response.status} - ${responseText}`,
          );
        }

        return { newAccount: JSON.parse(responseText) };
      } catch (error) {
        console.error("Detailed error updating account:", error);
        throw error;
      }
    }),

  getPointsHistory: accountProcedure
    .input(z.object({ accID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/pointsHistory?accID=${input.accID}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch points history: ${response.status} - ${errorText}`,
          );
        }
        const pointsHistory = await response.json();
        return pointsHistory as PointHistoryItem[];
      } catch (error) {
        console.error("Error fetching points history:", error);
        throw error;
      }
    }),

  profileCompletion: accountProcedure
    .input(z.object({ brandID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${API_BASE_URL}/Config/profile?brandID=${input.brandID}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch profile required fields: ${response.status} - ${errorText}`,
          );
        }
        const profileCompletionText = await response.text();
        const profileCompletion = profileCompletionText.split(",");

        console.log("Profile completion fields:", profileCompletion);
        return { required: profileCompletion };
      } catch (error) {
        console.error("Error fetching profile required field:", error);
        throw error;
      }
    }),

  updateCheckin: accountProcedure
    .input(z.object({ accID: z.string() }))
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/checkin?accID=${input.accID}`,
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
            `Failed to checkin: ${response.status} - ${errorText}`,
          );
        }
        const checkinRes = await response.json();
        return { checkin: checkinRes };
      } catch (error) {
        console.error("Failed to checkin: ", error);
        throw error;
      }
    }),

  getDailyCheckin: accountProcedure
    .input(z.object({ brandId: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/checkin/getDailyCheckin?brandId=${input.brandId}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(`Failed: ${response.status} - ${errorText}`);
        }
        const checkinRes = (await response.json()) as DailyCheckInProgram[];
        return { checkin: checkinRes };
      } catch (error) {
        console.error("Failed to get daily checkin: ", error);
        throw error;
      }
    }),

  getDailyCheckinProgress: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        id: z.string(),
        programBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const params = new URLSearchParams({
          accId: input.accID,
          id: input.id,
          brandId: input.programBrand,
        });
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/checkin/getDailyCheckinProgress?${params.toString()}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(`Failed: ${response.status} - ${errorText}`);
        }
        const progressRes =
          (await response.json()) as DailyCheckInProgressResponse;
        return { progress: progressRes };
      } catch (error) {
        console.error("Failed to get daily checkin progress: ", error);
        throw error;
      }
    }),

  collectCheckin: accountProcedure
    .input(
      z.object({
        accountId: z.string(),
        id: z.string(),
        programBrand: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/checkin/collectCheckin`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              accountId: input.accountId,
              id: input.id,
              programBrand: input.programBrand,
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(`Failed: ${response.status} - ${errorText}`);
        }
        const collectRes = await response.json();
        return { success: true, data: collectRes };
      } catch (error) {
        console.error("Failed to collect checkin: ", error);
        throw error;
      }
    }),

  getStamp: accountProcedure
    .input(z.object({ brandId: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/stamp/getStamp?brandId=${input.brandId}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(`Failed: ${response.status} - ${errorText}`);
        }
        const stampRes = (await response.json()) as StampProgram[];
        return { stamp: stampRes };
      } catch (error) {
        console.error("Failed to get stamp: ", error);
        throw error;
      }
    }),

  getStampProgress: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        id: z.string(),
        programBrand: z.string(),
      }),
    )
    .query(async ({ input, ctx }) => {
      try {
        const params = new URLSearchParams({
          accId: input.accID,
          id: input.id,
          brandId: input.programBrand,
        });
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/stamp/getStampProgress?${params.toString()}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(`Failed: ${response.status} - ${errorText}`);
        }
        const progressRes = (await response.json()) as StampProgressResponse;
        return { progress: progressRes };
      } catch (error) {
        console.error("Failed to get stamp progress: ", error);
        throw error;
      }
    }),

  getCheckin: accountProcedure
    .input(z.object({ accID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/checkin?accID=${input.accID}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to checkin: ${response.status} - ${errorText}`,
          );
        }
        const checkinRes = (await response.json()) as CheckInResponse;
        return { checkin: checkinRes };
      } catch (error) {
        console.error("Failed to checkin: ", error);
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

  getUserPoints: accountProcedure
    .input(z.object({ accID: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/points?accID=${input.accID}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch points: ${response.status} - ${errorText}`,
          );
        }
        const pointsRes = await response.json();
        return { points: pointsRes };
      } catch (error) {
        console.error("Failed to fetch points: ", error);
        throw error;
      }
    }),

  collectPoints: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        pointsType: z.string(),
        pointsDescription: z.string(),
        pointsAmount: z.number(),
        pointsBrand: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/collect`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              accountID: input.accID,
              pointsType: input.pointsType,
              pointsDescription: input.pointsDescription,
              pointsAmount: input.pointsAmount,
              pointsBrand: input.pointsBrand,
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to collect points: ${response.status} - ${errorText}`,
          );
        }
        const pointsRes = await response.json();
        return { points: pointsRes };
      } catch (error) {
        console.error("Failed to collect points: ", error);
        throw error;
      }
    }),

  redeemPoints: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        pointsType: z.string(),
        pointsDescription: z.string(),
        pointsAmount: z.number(),
        pointsBrand: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/redeem`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              accountID: input.accID,
              pointsType: input.pointsType,
              pointsDescription: input.pointsDescription,
              pointsAmount: input.pointsAmount,
              pointsBrand: input.pointsBrand,
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to redeem points: ${response.status} - ${errorText}`,
          );
        }
        const pointsRes = await response.json();
        return { points: pointsRes };
      } catch (error) {
        console.error("Failed to redeem points: ", error);
        throw error;
      }
    }),

  topUpWallet: accountProcedure
    .input(
      z.object({
        orderId: z.string(),
        TxnAmount: z.string(),
        // brand: z.string(),
        custName: z.string(),
        custPhone: z.string(),
        serviceName: z.string(),
        //    orderId:z.string(),
        storeId: z.string(),
        index: z.string().optional(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        console.log(input, "input");
        console.log("Request body:", JSON.stringify(input, null, 2));
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_PAYMENT_URL}api/pay`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              //accountId: input.accID,
              TxnAmount: input.TxnAmount,
              //brand: input.brand,
              custName: input.custName,
              custPhone: input.custPhone,
              serviceName: input.serviceName,
              orderId: input.orderId,
              storeId: input.storeId,
              index: "",
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to top up wallet: ${response.status} - ${errorText}`,
          );
        }
        const pointsRes = await response.json();
        return { points: pointsRes };
      } catch (error) {
        console.error("Failed to top up wallet: ", error);
        throw error;
      }
    }),

  getWalletHistory: accountProcedure
    .input(z.object({ accID: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/walletHistory?accID=${input.accID}`,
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
            `Failed to fetch wallet history: ${response.status} - ${errorText}`,
          );
        }
        const walletHistory = await response.json();
        return walletHistory as WalletHistoryItem[];
      } catch (error) {
        console.error("Failed to fetch wallet history: ", error);
        throw error;
      }
    }),

  getRewardExpiry: accountProcedure
    .input(z.object({ accID: z.string(), brandId: z.string() }))
    .query(async ({ input }) => {
      try {
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_LOYALTY_URL}/expiry/upcoming?accID=${input.accID}&brandId=${input.brandId}`,
          {
            method: "GET",
            headers: {
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
          },
        );
        if (!response.ok) {
          throw new Error(`Failed to fetch expiry data: ${response.status}`);
        }

        const apiResponse = (await response.json()) as APIResponseExpiry;
        return { apiResponse };
      } catch (error) {
        console.error("Error fetching expiry data:", error);
        throw error;
      }
    }),

  sendVerification: accountProcedure
    .input(z.object({ emailAddress: z.string(), receiptName: z.string() }))
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/sendVerification/${input.emailAddress}`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: JSON.stringify({
              emailAddress: input.emailAddress,
              receiptName: input.receiptName,
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to send verification: ${response.status} - ${errorText}`,
          );
        }
        const verificationRes = await response.json();
        return { verification: verificationRes };
      } catch (error) {
        console.error("Failed to send verification:", error);
        throw error;
      }
    }),

  getReferralCode: accountProcedure
    .input(z.object({ accID: z.string(), brandId: z.string() }))
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/referCode?accID=${input.accID}&brandId=${input.brandId}`,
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
            `Failed to fetch referral code: ${response.status} - ${errorText}`,
          );
        }
        const referralCodeRes = await response.text();
        return { referralCode: referralCodeRes };
      } catch (error) {
        console.error("Failed to fetch referral code:", error);
        throw error;
      }
    }),

  getCheckInConfig: accountProcedure
    .input(z.object({ brandid: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/rate/checkin?brand=${input.brandid}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch check-in config: ${response.status} - ${errorText}`,
          );
        }
        const checkInConfigRes = await response.json();
        return { checkInConfig: checkInConfigRes };
      } catch (error) {
        console.error("Failed to fetch check-in config:", error);
        throw error;
      }
    }),

  refCodeVerify: accountProcedure
    .input(
      z.object({
        accountID: z.string(),
        refCode: z.string(),
        brandId: z.string(),
      }),
    )
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/validateRefCode?accountID=${input.accountID}&referrerCode=${input.refCode}&brandId=${input.brandId}`,
          {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json",
              // Add any authentication headers if required
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch verified: ${response.status} - ${errorText}`,
          );
        }
        const verifiedRes = await response.json();
        if (verifiedRes.message === "Referral code validated successfully.") {
          return { verified: true };
          console.log("");
        } else {
          return { verified: false };
        }
      } catch (error) {
        console.error("Failed to fetch verified:", error);
        throw error;
      }
    }),

  uploadProfileImg: accountProcedure
    .input(z.object({ accountID: z.string(), image: z.instanceof(FormData) }))
    .mutation(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/account/${input.accountID}/upload?brandid=${process.env.NEXT_PUBLIC_BRAND_ID}&isPublic=false`,
          {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              Accept: "application/json",
              // Add any authentication headers if required
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
            body: input.image,
          },
        );
      } catch (error) {
        console.error("Failed to fetch verified:", error);
        throw error;
      }
    }),

  getLoyaltyProgram: accountProcedure
    .input(z.object({ brand: z.string(), type: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/rate/all?brand=${input.brand}&type=${input.type}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch loyalty rate: ${response.status} - ${errorText}`,
          );
        }
        const membershipTierListData =
          (await response.json()) as MembershipTierList[];
        return membershipTierListData;
      } catch (error) {
        console.error("Error fetching loyalty rate:", error);
        throw error;
      }
    }),

  getLoyaltyPointsRate: accountProcedure
    .input(z.object({ configId: z.string(), brand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/rate?configId=${input.configId}&brand=${input.brand}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch loyalty rate: ${response.status} - ${errorText}`,
          );
        }
        const loyaltyProgramData = (await response.json()) as LoyaltyProgram;
        return loyaltyProgramData;
      } catch (error) {
        console.error("Error fetching loyalty rate:", error);
        throw error;
      }
    }),

  getReferralProgram: accountProcedure
    .input(z.object({ brand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/referralProgram?brand=${input.brand}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch referral program: ${response.status} - ${errorText}`,
          );
        }
        const loyaltyProgramData = (await response.json()) as LoyaltyProgram;
        return loyaltyProgramData;
      } catch (error) {
        console.error("Error fetching referral program:", error);
        throw error;
      }
    }),

  getTierDetails: accountProcedure
    .input(z.object({ rateTier: z.string(), brand: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/rate/membership?rateTier=${input.rateTier}&brand=${input.brand}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch loyalty rate membership: ${response.status} - ${errorText}`,
          );
        }
        const membershipTierListData =
          (await response.json()) as MembershipTierList;
        return membershipTierListData;
      } catch (error) {
        console.error("Error fetching loyalty rate:", error);
        throw error;
      }
    }),

  getLoyaltyMembership: accountProcedure
    .input(z.object({ brand: z.string(), type: z.string() }))
    .query(async ({ input, ctx }) => {
      try {
        const accountId = ctx.accountId;
        const response = await apiFetch(
          `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/rate/allMembership?brand=${input.brand}&type=${input.type}`,
          {
            method: "GET",
            headers: {
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
              "X-Account-Id": accountId ?? "",
            },
          },
        );

        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to fetch loyalty rate: ${response.status} - ${errorText}`,
          );
        }
        const membershipTierListData =
          (await response.json()) as MembershipTierList[];
        return membershipTierListData;
      } catch (error) {
        console.error("Error fetching loyalty rate:", error);
        throw error;
      }
    }),

  // getVerified: publicProcedure
  //   .input(z.object({ verificationCode: z.string() }))
  //   .query(async ({ input }) => {
  //     try {
  //       const response = await apiFetch(
  //         `${process.env.NEXT_PUBLIC_API_URL}/Loyalty/verified/${input.verificationCode}`,
  //         {
  //           method: "GET",
  //           headers: {
  //             "Content-Type": "application/json",
  //           },
  //         },
  //       );
  //       if (!response.ok) {
  //         const errorText = await response.text();
  //         throw new Error(
  //           `Failed to fetch verified: ${response.status} - ${errorText}`,
  //         );
  //       }
  //     } catch (error) {
  //       console.error("Failed to fetch verified:", error);
  //     }
  //   }),

  deductWallet: accountProcedure
    .input(
      z.object({
        accID: z.string(),
        walletTranscationReference: z.string(),
        walletValue: z.string(),
        brand: z.string(),
      }),
    )
    .mutation(async ({ input }) => {
      try {
        console.log(input, "input");
        console.log("Request body:", JSON.stringify(input, null, 2));
        const response = await apiFetch(
          `https://mp-api.cmg.com.my/api/Loyalty/deduct`,
          {
            method: "POST",
            headers: {
              Accept: "*/*",
              "Content-Type": "application/json",
              "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
            },
            body: JSON.stringify({
              accountID: input.accID,
              walletTranscationReference: input.walletTranscationReference,
              walletValue: input.walletValue,
              brand: input.brand,
            }),
          },
        );
        if (!response.ok) {
          const errorText = await response.text();
          throw new Error(
            `Failed to deduct wallet: ${response.status} - ${errorText}`,
          );
        }
        const pointsRes = await response.json();
        return { points: pointsRes };
      } catch (error) {
        console.error("Failed to top up wallet: ", error);
        throw error;
      }
    }),
});

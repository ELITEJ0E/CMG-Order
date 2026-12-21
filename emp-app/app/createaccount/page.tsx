//16/1/2025 edit profile with unsaved changes dialog

"use client";

import React, { useEffect, useState } from "react";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { cn } from "@/lib/utils";
import { useRouter, useSearchParams } from "next/navigation";
import { toast } from "sonner";
import { api } from "@/trpc/react";
import { isValidEmail } from "@/app/utils/email";
import { Checkbox } from "@/components/ui/checkbox";
import { Button } from "@/components/ui/button";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { useTheme } from "@/app/context/ThemeContext";
import LoadingAnimation from "@/components/loadingAnimation";
import { useAppContext } from "../context/AppContext";
import Cookies from "js-cookie";

interface FormData {
  name: string;
  email: string;
  birthDate: {
    month: string;
    day: string;
    year: string;
  };
}

const getDaysInMonth = (month: string, year: string): number => {
  if (!month) return 31;
  const monthNum = parseInt(month);
  const yearNum = parseInt(year) || 2024;

  if (monthNum === 2) {
    return (yearNum % 4 === 0 && yearNum % 100 !== 0) || yearNum % 400 === 0
      ? 29
      : 28;
  }

  if ([4, 6, 9, 11].includes(monthNum)) return 30;

  return 31;
};

const getDayOptions = (
  month: string,
  year: string,
): { value: string; label: string }[] => {
  const maxDays = getDaysInMonth(month, year);
  return Array.from({ length: maxDays }, (_, i) => {
    const day = String(i + 1).padStart(2, "0");
    return { value: day, label: day };
  });
};

// Helper function to compare two form data objects INCLUDING profile picture
export default function CreateAccountForm() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const accountId = searchParams.get("accountId");
  const { phoneNumber } = useAppContext();
  const [initialCompletionStatus, setInitialCompletionStatus] = useState(false);
  const { translate } = useTranslation();
  const account = Cookies.get("accountId");

  const [isSubmitting, setIsSubmitting] = useState(false);

  const { data: accData, isLoading } = api.loyalty.getLoyaltyAcc.useQuery({
    accID: accountId ?? "",
    brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
  });

  const profile = accData?.account;

  const { mutate: updateLoyaltyAcc } = api.loyalty.editLoyaltyAcc.useMutation({
    onSuccess: () => {
      toast.success("Create account successfully");
      setIsSubmitting(false);
      router.push(`/signup/referral_code`);
    },
    onError: (error) => {
      let message = translate("ProfileUpdateFailed"); // fallback

      try {
        const rawMessage = error.message ?? "";
        // Find the JSON part after " - "
        const jsonStart = rawMessage.indexOf("{");
        if (jsonStart !== -1) {
          const jsonStr = rawMessage.slice(jsonStart);
          const parsed = JSON.parse(jsonStr);
          if (parsed?.message) {
            message = parsed.message;
          }
        }
      } catch (e) {
        console.error("Failed to parse error message:", e);
      }

      toast.error(message);
      setIsSubmitting(false);
    },
  });

  // Add validation state
  const [validationErrors, setValidationErrors] = useState({
    name: false,
    birthDate: false,
    email: false,
  });

  const theme = useTheme();

  const [formData, setFormData] = useState<FormData>({
    name: "",
    email: "",
    birthDate: {
      month: "",
      day: "",
      year: "",
    },
  });

  const validateAge = (
    month: string,
    day: string,
    year: string,
  ): { valid: boolean; message?: string } => {
    if (!year && !month && !day) {
      return { valid: true };
    }

    if (!year || !month || !day) {
      return {
        valid: false,
        message: "Please complete all date of birth fields",
      };
    }

    const birthYear = parseInt(year);
    const birthMonth = parseInt(month) - 1;
    const birthDay = parseInt(day);

    const birthDate = new Date(birthYear, birthMonth, birthDay);
    const today = new Date();

    if (
      birthDate.getFullYear() !== birthYear ||
      birthDate.getMonth() !== birthMonth ||
      birthDate.getDate() !== birthDay
    ) {
      return { valid: false, message: "Please enter a valid date of birth" };
    }

    if (birthDate > today) {
      return { valid: false, message: "Date of birth cannot be in the future" };
    }

    let age = today.getFullYear() - birthDate.getFullYear();
    const monthDiff = today.getMonth() - birthDate.getMonth();

    if (
      monthDiff < 0 ||
      (monthDiff === 0 && today.getDate() < birthDate.getDate())
    ) {
      age--;
    }

    if (age < 13) {
      return {
        valid: false,
        message: "You must be at least 13 years old to register",
      };
    }

    if (age > 120) {
      return { valid: false, message: "Please enter a valid year of birth" };
    }

    return { valid: true };
  };

  const dayOptions = React.useMemo(() => {
    return getDayOptions(formData.birthDate.month, formData.birthDate.year);
  }, [formData.birthDate.month, formData.birthDate.year]);

  const handleSubmit = async () => {
    const errors = {
      name: false,
      birthDate: false,
      email: false,
    };

    let hasErrors = false;
    const errorMessages: string[] = [];

    if (formData.name.trim() === "") {
      errors.name = true;
      hasErrors = true;
      errorMessages.push(translate("EnterName"));
    }

    // Add debug logging
    console.log("Email validation:", {
      email: formData.email,
      hasEmail: !!formData.email,
      isValid: isValidEmail(formData.email),
      translatedMessage: translate("ValidEmail"),
    });

    if (formData.email && !isValidEmail(formData.email)) {
      errors.email = true;
      hasErrors = true;
      errorMessages.push(translate("ValidEmail"));
    }

    const ageValidation = validateAge(
      formData.birthDate.month,
      formData.birthDate.day,
      formData.birthDate.year,
    );

    if (!ageValidation.valid) {
      errors.birthDate = true;
      hasErrors = true;
      if (ageValidation.message) {
        errorMessages.push(ageValidation.message);
      }
    }

    setValidationErrors(errors);

    if (hasErrors) {
      if (errorMessages.length === 1) {
        toast.error(errorMessages[0]);
      } else {
        toast.error(errorMessages[0]);
      }
      setIsSubmitting(false);
      return;
    }

    const { month, day, year } = formData.birthDate;
    const birthday =
      year && month && day
        ? `${year}-${month.padStart(2, "0")}-${day.padStart(2, "0")}`
        : "";

    setIsSubmitting(true);

    const updatedData = {
      accID: account ?? "",
      accPhone: phoneNumber ?? "",
      accName: formData.name ?? "User",
      accTier: profile?.accTier ?? "TIER1",
      acc_Addresses: profile?.acc_Addresses ?? [],
      acc_wallet: [],
      acc_gender: profile?.acc_gender ?? "",
      acc_email: formData.email ?? "",
      acc_dob: birthday, // Will be empty string if DOB not provided
      acc_value: [],
      acc_image: profile?.acc_image ?? "",
      accLastLogin: new Date().toISOString() ?? "",
      emailVerified: false,
      consentYN: false,
      accCountry: profile?.accCountry ?? "",
      acc_refcode: profile?.acc_refcode ?? "",
      isComplete: profile?.isComplete ?? false,
      createdAt: new Date().toISOString() ?? "",
      updatedAt: new Date().toISOString(),
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      tierHistory: [],
      verified: profile?.verified ?? false,
      orderCount: profile?.orderCount ?? 0,
      referralHistory: profile?.referralHistory ?? [],
      accountStatus: "Active",
      lastOrderDateTime: profile?.lastOrderDateTime
        ? new Date(profile.lastOrderDateTime)
        : undefined,
      orderHistory: profile?.orderHistory ?? [],
      firstOutlet: profile?.firstOutlet ?? "",
      lastOutlet: profile?.lastOutlet ?? "",
      segmentId: profile?.segmentId ?? "",
      accIdForQr: profile?.accIdForQr ?? "",
      referralStatus: profile?.referralStatus ?? "",
      displayName: profile?.displayName ?? "",
      isNewMember: profile?.isNewMember ?? true,
    };

    updateLoyaltyAcc(updatedData);
  };

  const updateBirthDate = (field: "month" | "day" | "year", value: string) => {
    const updatedBirthDate = {
      ...formData.birthDate,
      [field]: value,
    };

    if (field === "month") {
      const maxDays = getDaysInMonth(value, formData.birthDate.year);
      const currentDay = parseInt(formData.birthDate.day);
      if (currentDay && currentDay > maxDays) {
        updatedBirthDate.day = "";
      }
    }

    setFormData((prev) => ({
      ...prev,
      birthDate: updatedBirthDate,
    }));

    if (validationErrors.birthDate) {
      setValidationErrors((prev) => ({ ...prev, birthDate: false }));
    }
  };

  const months = [
    { value: "01", label: "Jan" },
    { value: "02", label: "Feb" },
    { value: "03", label: "Mar" },
    { value: "04", label: "Apr" },
    { value: "05", label: "May" },
    { value: "06", label: "Jun" },
    { value: "07", label: "Jul" },
    { value: "08", label: "Aug" },
    { value: "09", label: "Sep" },
    { value: "10", label: "Oct" },
    { value: "11", label: "Nov" },
    { value: "12", label: "Dec" },
  ];

  const selectedMonth =
    months.find((m) => m.value === formData.birthDate.month)?.label ?? "Month";

  const currentYear = new Date().getFullYear();
  const maxBirthYear = currentYear - 13;
  const yearOptions = Array.from(
    { length: 100 },
    (_, i) => currentYear - i,
  ).filter((year) => year <= maxBirthYear);

  return (
    <div className="max-w-md mx-auto min-h-screen">
      {isSubmitting && <LoadingAnimation />}
      <div className="min-h-screen overflow-y-auto bg-white p-6">
        <div className="">
          <h1 className="secondary-text-title">{translate("CreateAccount")}</h1>
          <p className="subtitle py-2">{translate("KnowYouBetter")}</p>
        </div>

        <Label
          htmlFor="name"
          className="text-sm font-bold text-primary-foreground"
        >
          {translate("Name")}*
        </Label>
        <Input
          id="name"
          name="name"
          value={formData.name}
          placeholder={translate("TypeYourNameHere")}
          maxLength={50}
          onChange={(e) => {
            const value = e.target.value;

            // Allow letters (any language), spaces, and common name characters
            // like apostrophes and hyphens; strip everything else (symbols, numbers, etc.)
            const filteredValue = value.replace(/[^\p{L}\s'-]/gu, "");

            setFormData({ ...formData, name: filteredValue });
            if (validationErrors.name) {
              setValidationErrors((prev) => ({ ...prev, name: false }));
            }
          }}
          required
          className={cn(
            validationErrors.name && "border-red-500 focus:border-red-500",
          )}
        />

        <div className="py-4">
          <Label
            htmlFor="email"
            className="text-sm font-bold text-primary-foreground"
          >
            {translate("Email")}
          </Label>
          <Input
            id="email"
            name="email"
            type="email"
            value={formData.email}
            onChange={(e) => {
              setFormData({ ...formData, email: e.target.value });
              if (validationErrors.email) {
                setValidationErrors((prev) => ({ ...prev, email: false }));
              }
            }}
            placeholder={translate("Email")}
            className={cn(
              validationErrors.email && "border-red-500 focus:border-red-500",
            )}
          />
        </div>

        <div>
          <Label className="text-sm font-bold text-primary-foreground">
            {translate("DOB")}
          </Label>
          <div className="flex space-x-4">
            <Select
              name="month"
              value={formData.birthDate.month || ""}
              onValueChange={(value) => updateBirthDate("month", value)}
            >
              <SelectTrigger
                className={cn(
                  "flex-1",
                  validationErrors.birthDate &&
                    "border-red-500 focus:border-red-500",
                )}
              >
                <SelectValue placeholder={selectedMonth || "Month"} />
              </SelectTrigger>
              <SelectContent>
                {months.map(({ value, label }) => (
                  <SelectItem key={value} value={value}>
                    {label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Select
              key={`day-${formData.birthDate.month}-${formData.birthDate.day}`}
              name="day"
              value={formData.birthDate.day || undefined}
              onValueChange={(value) => updateBirthDate("day", value)}
            >
              <SelectTrigger
                className={cn(
                  "flex-1",
                  validationErrors.birthDate &&
                    "border-red-500 focus:border-red-500",
                )}
              >
                <SelectValue placeholder={formData.birthDate.day || "Day"} />
              </SelectTrigger>
              <SelectContent>
                {dayOptions.map(({ value, label }) => (
                  <SelectItem key={value} value={value}>
                    {label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Select
              name="year"
              value={formData.birthDate.year || ""}
              onValueChange={(value) => updateBirthDate("year", value)}
            >
              <SelectTrigger
                className={cn(
                  "flex-1",
                  validationErrors.birthDate &&
                    "border-red-500 focus:border-red-500",
                )}
              >
                <SelectValue placeholder={formData.birthDate.year || "Year"} />
              </SelectTrigger>
              <SelectContent>
                {yearOptions.map((year) => (
                  <SelectItem key={year} value={year.toString()}>
                    {year}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>
        <div className="py-5">
          <Button
            variant={"default"}
            size={"normal"}
            type="submit"
            disabled={isSubmitting}
            onClick={handleSubmit}
          >
            {isSubmitting ? translate("Submitting") : translate("Submit")}
          </Button>
        </div>
      </div>
    </div>
  );
}

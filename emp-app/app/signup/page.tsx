"use client";

import React, { useEffect, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { Button } from "@/components/ui/button";
import { InputPhone } from "@/components/ui/input-phone";
import { Label } from "@radix-ui/react-label";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import { useAppContext } from "../context/AppContext";
import { useTheme } from "../context/ThemeContext";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { isValidPhoneNumber, parsePhoneNumber } from "react-phone-number-input";
import Cookies from "js-cookie";
import LoadingAnimation from "@/components/loadingAnimation";

export default function Page() {
  const { translate } = useTranslation();
  const router = useRouter();
  const theme = useTheme();
  const searchParams = useSearchParams();
  const referAccountId = searchParams.get("accID");
  const referralCode = searchParams.get("ref");
  const token = Cookies.get("token");
  // const [phoneNumber, setPhoneNumber] = useState("");
  const { phoneNumber, setPhoneNumber } = useAppContext() as {
    phoneNumber: string;
    setPhoneNumber: (phone: string) => void;
  };
  const [isLoading, setIsLoading] = useState(false);
  const [isOtpSMSLoading, setIsOtpSMSLoading] = useState(false);
  const [isDisableWhatsapp, setIsDisableWhatsapp] = useState(false);
  const [isDisableSMS, setIsDisableSMS] = useState(false);

  useEffect(() => {
    if (token) {
      const timer = setTimeout(() => {
        const currentToken = Cookies.get("token");
        if (currentToken) {
          const redirectPage = sessionStorage.getItem("redirectPage");
          if (redirectPage === "checkout") {
            sessionStorage.removeItem("redirectPage");
            router.replace("/checkout");
          } else {
            router.replace("/home");
          }
        }
      }, 100);

      return () => clearTimeout(timer);
    }
  }, [router, token]);

  // tRPC mutation for sending OTP
  const sendOtpMutation = api.auth.sendOtp.useMutation({
    onSuccess: (data) => {
      toast.success(translate("OTPSendSuccess"));
      if (!referAccountId || !referralCode) {
        router.replace(`/auth`); // Redirect to OTP verification page
        return;
      }
    },
    onError: () => {
      toast.error(translate("OTPSendFailed"));
      setIsLoading(false);
      setIsDisableSMS(false);
    },
  });

  const sendOtpSMSMutation = api.auth.sendOtpSMS.useMutation({
    onSuccess: () => {
      toast.success(translate("OTPSendSuccess"));
      if (!referAccountId || !referralCode) {
        router.replace(`/auth`); // Redirect to OTP verification page
        return;
      }
    },
    onError: () => {
      toast.error(translate("OTPSendFailed"));
      setIsOtpSMSLoading(false);
      setIsDisableWhatsapp(false);
    },
  });

  const handlePhoneNumberChange = (value?: string) => {
    if (value) {
      setPhoneNumber(value);
    } else {
      setPhoneNumber("");
    }
  };
  const handleSendOtp = async (isOTPSMS: boolean) => {
    if (!phoneNumber) {
      toast.error(translate("EnterPhoneNumber"));
      return;
    }

    const formattedPhoneNumber = phoneNumber.startsWith("+")
      ? phoneNumber
      : `+${phoneNumber}`;

    const phoneNo = parsePhoneNumber(formattedPhoneNumber);

    if (!isValidPhoneNumber(formattedPhoneNumber, phoneNo?.country)) {
      toast.error(translate("ValidPhoneNumber"));
      return;
    }

    if (isOTPSMS) {
      setIsOtpSMSLoading(true);
      setIsDisableWhatsapp(true);
    } else {
      setIsLoading(true);
      setIsDisableSMS(true);
    }

    try {
      const cleanedPhoneNumber = formattedPhoneNumber.replace(/\D/g, "");
      if (formattedPhoneNumber.startsWith("+")) {
        setPhoneNumber(cleanedPhoneNumber);
      }
      if (isOTPSMS) {
        sendOtpSMSMutation.mutate({
          account: cleanedPhoneNumber,
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        });
        return;
      } else {
        sendOtpMutation.mutate({
          phoneNumber: cleanedPhoneNumber,
          storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        });
      }
    } catch (error) {
      console.log(error);
      toast.error(translate("OTPSendFailed"));
      if (isOTPSMS) {
        setIsOtpSMSLoading(false);
        setIsDisableWhatsapp(false);
      } else {
        setIsLoading(false);
        setIsDisableSMS(false);
      }
    }
  };

  // const signUpBackgroundImg =
  //   theme.data?.brand === "DEMO"
  //     ? `${process.env.NEXT_PUBLIC_THEME_BUCKET}/demo_sign_up_background.png`
  //     : `${process.env.NEXT_PUBLIC_THEME_BUCKET}/mk2_signup_background.png`;

  return (
    <>
      {/* {isLoading && (
        <div className="fixed inset-0 flex items-center justify-center bg-[rgba(161,161,161,0.5)] mix-blend-multiply z-50">
          <DotLottieReact
            src="/animations/MK-Loading.lottie"
            autoplay
            loop
            style={{ width: "100px", height: "100px" }}
          />
        </div>
      )} */}

      <div className="flex flex-col mx-auto w-full max-w-md bg-primary min-h-screen">
        <div className="title">
          <NavbarHeader
            title={translate("SignUpOrLogin")}
            showBackButton={false}
          />
        </div>
        <div className="flex items-center justify-center">
          <img
            src={theme.data?.signUpImage ?? "/images/Logo.png"}
            alt="Restaurant Logo"
            className="w-full object-contain"
          />
        </div>
        <div
          className={
            "w-full max-w-md flex flex-col items-center mx-auto px-4 bg-cover bg-center bg-no-repeat bg-primary"
          }
        >
          <div className="text-center w-full">
            <p className={`header px-6 py-2`}>{translate("JoinSubwayClub")}</p>
            <p className={"subtitle px-6 pt-2 pb-6"}>
              {translate("EnjoyComplimentaryDrink")}
            </p>
            {/* <p className="text-primary text-2xl font-playfair-display font-normal mt-2">
            {translate("NoAccountYet")}
          </p> */}
          </div>

          {(isLoading || isOtpSMSLoading) && <LoadingAnimation />}
          <div className="flex flex-col mb-6 w-full">
            <InputPhone
              placeholder={translate("PH_PhoneNumber")}
              defaultCountry="MY"
              className="text-primary bg-transparent mt-2 gap-2"
              onChange={handlePhoneNumberChange}
              value={phoneNumber}
              international={false}
              allowWithoutPlus={true}
            />
          </div>
          <Button
            variant="default"
            size={"normal"}
            onClick={() => handleSendOtp(false)}
            disabled={isLoading || isDisableWhatsapp}
            className="mb-2 py-4"
          >
            {isLoading ? translate("Sending") : translate("SendOtpViaWhatsApp")}
          </Button>
          <Button
            variant="secondaryBtn"
            size={"normal"}
            onClick={() => handleSendOtp(true)}
            disabled={isOtpSMSLoading || isDisableSMS}
            className="mb-2 py-4"
          >
            {isOtpSMSLoading
              ? translate("Sending")
              : translate("SendOtpViaSMS")}
          </Button>

          <div className="text-center footertext px-4 py-4">
            {translate("PrivacyAgreement")}
            <button
              onClick={() => {
                router.push("/terms_of_service");
              }}
              className="text-secondary-foreground hover:underline font-bold"
            >
              {translate("TermsOfService")}
            </button>{" "}
            {translate("And")}{" "}
            <button
              onClick={() => {
                router.push("/privacy_policy");
              }}
              className="text-secondary-foreground hover:underline font-bold"
            >
              {translate("PrivacyPolicy")}
            </button>
            {translate("ToKeepYourAccountSecure")}
          </div>
        </div>
      </div>
    </>
  );
}

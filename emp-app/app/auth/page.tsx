"use client";

import React, { useState, useEffect, useRef } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import {
  InputOTP,
  InputOTPGroup,
  InputOTPSeparator,
  InputOTPSlot,
} from "@/components/ui/input-otp";
import { Button } from "@/components/ui/button";
import { useTheme } from "../context/ThemeContext";
import { toast } from "sonner";
import { api } from "@/trpc/react";
import { useAppContext } from "../context/AppContext";
import Cookies from "js-cookie";
import { useTranslation } from "../context/LanguageContext/useTranslation";
import { WelcomeAboard } from "@/app/home/welcomeAboard";
import LoadingAnimation from "@/components/loadingAnimation";

const Page = () => {
  const theme = useTheme();
  const router = useRouter();
  const { translate } = useTranslation();
  const [otp, setOtp] = useState("");
  const [resendTimer, setResendTimer] = useState(19);
  const [isWelcomeSheetOpen, setIsWelcomeSheetOpen] = useState(false);
  const [voucherName, setVoucherName] = useState("");
  const [accountId, setAccountId] = useState<string | null>(
    Cookies.get("accountId") ?? null,
  );
  const { phoneNumber, setPhoneNumber } = useAppContext() as {
    phoneNumber: string;
    setPhoneNumber: (phoneNumber: string) => void;
  };
  const stored = sessionStorage.getItem("qr_params");
  const { source, sourceId } = stored ? JSON.parse(stored) : {};

  const hasAutoFilledRef = useRef(false);
  const lastAutoFilledOtpRef = useRef<string>("");
  const lastClipboardContentRef = useRef<string>("");
  const clipboardIntervalRef = useRef<NodeJS.Timeout | null>(null);
  const currentAttemptRef = useRef<number>(0);
  const webOtpAbortRef = useRef<AbortController | null>(null);
  const otpInputRef = useRef<HTMLInputElement | null>(null);
  const isVerifyingRef = useRef(false);

  const resetAutoFillState = (clearClipboard = false) => {
    hasAutoFilledRef.current = false;
    lastAutoFilledOtpRef.current = "";
    lastClipboardContentRef.current = "";
    setOtp("");
    if (clearClipboard) {
      try {
        void navigator.clipboard?.writeText("");
      } catch (err) {
        console.log("Clipboard clear failed:", err);
      }
    }
  };

  const requestWebOtp = (attempt: number) => {
    if (!("OTPCredential" in window)) {
      console.log("WebOTP API not supported");
      return;
    }

    webOtpAbortRef.current?.abort();
    const abortController = new AbortController();
    webOtpAbortRef.current = abortController;

    const getOTPFromSMS = async () => {
      try {
        interface OTPCredential extends Credential {
          code: string;
        }

        const cred = (await navigator.credentials.get({
          otp: { transport: ["sms"] },
          signal: abortController.signal,
        } as CredentialRequestOptions)) as OTPCredential | null;

        if (currentAttemptRef.current !== attempt) {
          return;
        }

        if (cred?.code && !isVerifyingRef.current) {
          hasAutoFilledRef.current = true;
          lastAutoFilledOtpRef.current = cred.code;
          setOtp(cred.code);
          setTimeout(() => {
            verifyOTP(cred.code);
          }, 300);
        }
      } catch (err) {
        if (err instanceof Error && err.name === "AbortError") {
          console.log("OTP request aborted");
        } else {
          console.error("Error getting OTP from SMS:", err);
        }
      }
    };

    getOTPFromSMS();
  };

  useEffect(() => {
    currentAttemptRef.current += 1;
    webOtpAbortRef.current?.abort();
    webOtpAbortRef.current = null;
    hasAutoFilledRef.current = false;
    lastAutoFilledOtpRef.current = "";
    setOtp("");

    if (phoneNumber && navigator.clipboard?.readText) {
      navigator.clipboard
        .readText()
        .then((text) => {
          lastClipboardContentRef.current = text;
        })
        .catch(() => {});
    }

    requestAnimationFrame(() => {
      otpInputRef.current?.focus();
    });

    if (phoneNumber) {
      requestWebOtp(currentAttemptRef.current);
    }

    return () => {
      webOtpAbortRef.current?.abort();
      webOtpAbortRef.current = null;
    };
  }, [phoneNumber]);

  useEffect(() => {
    const tryAutoFillFromText = async (
      text: string | null | undefined,
      source: "interval" | "focus" | "paste" | "load",
    ) => {
      if (hasAutoFilledRef.current || isVerifyingRef.current) return;
      if (!text) return;

      if (text === lastClipboardContentRef.current) {
        return;
      }

      const otpMatch = /\b(\d{6})\b/.exec(text);
      if (!otpMatch?.[1]) return;

      const extractedOtp = otpMatch[1];
      if (lastAutoFilledOtpRef.current === extractedOtp) return;

      lastClipboardContentRef.current = text;
      lastAutoFilledOtpRef.current = extractedOtp;
      hasAutoFilledRef.current = true;
      setOtp(extractedOtp);

      setTimeout(() => {
        verifyOTP(extractedOtp);
      }, 300);
    };

    const checkClipboard = async () => {
      if (!phoneNumber || isVerifyingRef.current) return;
      try {
        if (navigator.clipboard?.readText) {
          const text = await navigator.clipboard.readText();
          await tryAutoFillFromText(text, "interval");
        }
      } catch (err) {}
    };

    const handlePaste = async (e: ClipboardEvent) => {
      if (hasAutoFilledRef.current || isVerifyingRef.current) return;
      const pastedText = e.clipboardData?.getData("text");
      await tryAutoFillFromText(pastedText, "paste");
    };

    const handleFocus = async () => {
      if (hasAutoFilledRef.current || isVerifyingRef.current) return;
      try {
        if (navigator.clipboard?.readText) {
          const text = await navigator.clipboard.readText();
          await tryAutoFillFromText(text, "focus");
        }
      } catch (err) {}
    };

    const handleVisibilityChange = async () => {
      if (document.visibilityState === "visible") {
        setTimeout(() => {
          void checkClipboard();
        }, 300);
      }
    };

    const initialClipboardRead = async () => {
      if (hasAutoFilledRef.current || isVerifyingRef.current) return;
      try {
        if (navigator.clipboard?.readText) {
          const text = await navigator.clipboard.readText();
          await tryAutoFillFromText(text, "load");
        }
      } catch (err) {}
    };

    document.addEventListener("paste", handlePaste);
    document.addEventListener("visibilitychange", handleVisibilityChange);
    document.addEventListener("focus", handleFocus, true);

    clipboardIntervalRef.current = setInterval(() => {
      if (!hasAutoFilledRef.current && !isVerifyingRef.current) {
        void checkClipboard();
      }
    }, 2000);

    if (phoneNumber) {
      setTimeout(initialClipboardRead, 1500);
    }

    return () => {
      document.removeEventListener("paste", handlePaste);
      document.removeEventListener("visibilitychange", handleVisibilityChange);
      document.removeEventListener("focus", handleFocus, true);
      if (clipboardIntervalRef.current) {
        clearInterval(clipboardIntervalRef.current);
        clipboardIntervalRef.current = null;
      }
    };
  }, [phoneNumber]);

  const handleResendWhatsApp = () => {
    currentAttemptRef.current += 1;
    resetAutoFillState(true);
    resendOtpMutation.mutate({
      phoneNumber,
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });
  };

  const handleResendSMS = () => {
    currentAttemptRef.current += 1;
    resetAutoFillState(true);
    resendOtpSMSMutation.mutate({
      account: phoneNumber,
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    });
    requestWebOtp(currentAttemptRef.current);
  };

  const { data: accData, refetch } = api.loyalty.getLoyaltyAcc.useQuery(
    {
      accID: accountId ?? "",
      brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
    },
    {
      enabled: !!accountId,
    },
  );

  useEffect(() => {
    if (!accData) return;
    if (accData.account.accName) {
      const redirectPage = sessionStorage.getItem("redirectPage");
      if (redirectPage === "checkout") {
        router.replace(`/checkout`);
      } else {
        router.replace(`/home`);
      }
    } else {
      router.replace(
        `/createaccount?accountId=${encodeURIComponent(accountId ?? "")}`,
      );
    }
  }, [accData]);

  const verifyOtpMutation = api.auth.verifyOtp.useMutation({
    onSuccess: (data) => {
      toast.success(translate("LoggedInSuccessfully"), {
        description: <span>{data.message}</span>,
      });
      const cookieExpiryDays = 90;
      const cookieOptions = {
        expires: cookieExpiryDays,
        sameSite: "lax" as const,
        secure: window.location.protocol === "https:",
      };
      Cookies.set("accountId", data.data.accID, cookieOptions);
      Cookies.set("token", data.data.token, cookieOptions);
      Cookies.set("sessionStart", new Date().toISOString(), cookieOptions);
      sessionStorage.removeItem("qr_params");
      setAccountId(data.data.accID);
      isVerifyingRef.current = false;
    },
    onError: (error) => {
      toast.error(translate("VerifyOTPFailed"));
      isVerifyingRef.current = false;
    },
  });

  const resendOtpMutation = api.auth.sendOtp.useMutation({
    onSuccess: (data) => {
      toast.success(translate("ResendOTPSuccess"));
      setResendTimer(19);
    },
    onError: (error) => {
      toast.error(translate("ResendOTPFailed"));
    },
  });

  const resendOtpSMSMutation = api.auth.sendOtpSMS.useMutation({
    onSuccess: (data) => {
      toast.success(translate("ResendOTPSuccess"));
      setResendTimer(19);
    },
    onError: (error) => {
      toast.error(translate("ResendOTPFailed"));
    },
  });

  useEffect(() => {
    const storedPhone = localStorage.getItem("phoneNumber");
    if (storedPhone) {
      const cleanedPhoneNumber = storedPhone.replace(/\D/g, "");
      setPhoneNumber(cleanedPhoneNumber);
    }
  }, []);

  useEffect(() => {
    if (resendTimer > 0) {
      const timer = setInterval(() => {
        setResendTimer((prev) => prev - 1);
      }, 1000);
      return () => clearInterval(timer);
    }
  }, [resendTimer]);

  const verifyOTP = async (otpValue?: string) => {
    if (isVerifyingRef.current) return;

    const otpToVerify = otpValue || otp;
    if (otpToVerify.length !== 6) {
      toast.error(translate("PleaseEnterCompleteOTP"));
      return;
    }

    isVerifyingRef.current = true;
    (document.activeElement as HTMLElement | null)?.blur();

    if (!source && !sourceId) {
      verifyOtpMutation.mutate({
        phoneNumber,
        otp: otpToVerify,
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      });
    } else {
      verifyOtpMutation.mutate({
        phoneNumber,
        otp: otpToVerify,
        storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
        source,
        sourceId,
      });
    }
  };

  return (
    <div className="flex flex-col mx-auto w-full bg-primary min-h-screen relative items-center">
      <div className="w-full max-w-md flex flex-col items-center px-6">
        <div className="py-12">
          <img
            src={theme.data?.otpBrandImage ?? "/images/Logo.png"}
            alt="Restaurant Logo"
            className="w-full h-full"
          />
        </div>

        {verifyOtpMutation.isPending && <LoadingAnimation />}
        <div className="text-center">
          <p className="subtitle pb-1">{translate("EnterOTP")}</p>
          <p className="auth-phone-text pb-8">
            {`xxx-xxx-${phoneNumber.slice(-4)}`}
          </p>
        </div>

        <div className="py-5">
          <InputOTP
            ref={otpInputRef}
            autoFocus
            maxLength={6}
            value={otp}
            onChange={(value) => {
              setOtp(value.replace(/\D/g, "").slice(0, 6));
              if (hasAutoFilledRef.current) {
                hasAutoFilledRef.current = false;
              }
            }}
            onPaste={(event) => {
              const pastedText = event.clipboardData.getData("text");
              const pastedOtp = /\b(\d{6})\b/.exec(pastedText)?.[1];

              if (pastedOtp) {
                event.preventDefault();
                hasAutoFilledRef.current = true;
                lastAutoFilledOtpRef.current = pastedOtp;
                setOtp(pastedOtp);
                setTimeout(() => verifyOTP(pastedOtp), 300);
              }
            }}
            autoComplete="one-time-code"
            inputMode="numeric"
            pattern="[0-9]*"
            onComplete={() => {
              if (!isVerifyingRef.current && !hasAutoFilledRef.current) {
                verifyOTP();
              }
            }}
            disabled={isVerifyingRef.current}
          >
            <InputOTPGroup className="input-otp-group">
              <InputOTPSlot index={0} className="input-otp-slot" />
              <InputOTPSlot index={1} className="input-otp-slot" />
              <InputOTPSlot index={2} className="input-otp-slot" />
            </InputOTPGroup>
            <InputOTPSeparator />
            <InputOTPGroup className="input-otp-group">
              <InputOTPSlot index={3} className="input-otp-slot" />
              <InputOTPSlot index={4} className="input-otp-slot" />
              <InputOTPSlot index={5} className="input-otp-slot" />
            </InputOTPGroup>
          </InputOTP>
        </div>

        <Button
          variant="default"
          size={"normal"}
          onClick={() => verifyOTP()}
          disabled={isVerifyingRef.current || verifyOtpMutation.isPending}
        >
          {isVerifyingRef.current || verifyOtpMutation.isPending
            ? translate("Verifying")
            : translate("Verify")}
        </Button>

        <div className="py-2">
          {resendTimer > 0 ? (
            <p className="subtitle">
              {translate("DidntReceiveOTP")}
              <span className="resend-text">
                {" "}
                {translate("ResendIn")} {resendTimer} {translate("Second")}
              </span>
            </p>
          ) : (
            <div className="flex flex-row items-center py-2">
              <p className="text-primary-foreground mt-2">Resend With</p>
              <Button
                variant="link"
                onClick={handleResendWhatsApp}
                disabled={resendOtpMutation.isPending || isVerifyingRef.current}
                className="resent-otp-text"
              >
                WhatsApp
              </Button>
              <p className="text-primary-foreground mt-2">/</p>
              <Button
                variant="link"
                onClick={handleResendSMS}
                disabled={
                  resendOtpSMSMutation.isPending || isVerifyingRef.current
                }
                className="resent-otp-text"
              >
                SMS
              </Button>
            </div>
          )}
        </div>
      </div>

      {/* Decorative Bottom Image - Flows with content
      {theme.data?.brand === "DEMO" ? (
        <div className="w-full flex justify-center overflow-hidden mt-auto">
          <img
            src={`${process.env.NEXT_PUBLIC_THEME_BUCKET}/demo_otp_bottom_image.svg`}
            alt="Bottom Decoration"
            className="w-full h-auto"
          />
        </div>
      ) : (
        <div className="flex justify-end mt-auto">
          <img
            src={`${process.env.NEXT_PUBLIC_THEME_BUCKET}/mk2_otp_verify_footer.png`}
            alt="Bottom Decoration"
            className="w-[267px] h-[216px]"
          />
        </div>
      )} */}

      <WelcomeAboard
        isOpen={isWelcomeSheetOpen}
        onClose={() => setIsWelcomeSheetOpen(false)}
        voucherName={voucherName}
      />
    </div>
  );
};

export default Page;

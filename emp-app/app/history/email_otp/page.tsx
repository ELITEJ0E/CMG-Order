"use client";

import React, { useState, useEffect } from "react";
import { useRouter } from "next/navigation";
import {
  InputOTP,
  InputOTPGroup,
  InputOTPSeparator,
  InputOTPSlot,
} from "@/components/ui/input-otp";
import { Button } from "@/components/ui/button";
import { Toaster, toast } from "sonner";
import { Check } from "lucide-react";

const EmailOtpPage = () => {
  const router = useRouter();
  const [resendTimer, setResendTimer] = useState(29);

  useEffect(() => {
    if (resendTimer > 0) {
      const timer = setInterval(() => {
        setResendTimer((prev) => prev - 1);
      }, 1000);
      return () => clearInterval(timer);
    }
  }, [resendTimer]);

  const handleResend = () => {
    setResendTimer(29);
  };

  const handleVerify = () => {
    // Custom success toast with cleaned up styling
    toast.custom(
      (t) => (
        <div className="bg-green-100 p-4 flex items-center gap-3 min-w-[300px] rounded-lg shadow-none border border-green-200">
          <div className="flex items-center justify-center w-5 h-5 bg-green-500 rounded-full">
            <Check className="w-3 h-3 text-white" />
          </div>
          <div className="flex flex-col">
            <span className="font-medium text-green-600">
              Logged in successfully
            </span>
            <span className="text-sm text-green-500">
              OTP has been successfully verified
            </span>
          </div>
        </div>
      ),
      {
        position: "top-center",
        duration: 2000,
        className: "!bg-transparent !border-0 !shadow-none !p-0",
      }
    );

    // Navigate after a short delay to allow toast to be seen
    setTimeout(() => {
      router.push("/home/welcome_aboard");
    }, 1000);
  };

  return (
    <>
      <div className="flex flex-col mx-auto w-full max-w-md h-screen p-4">
        <div className="w-full max-w-md flex flex-col items-center mx-auto mt-10">
          <div className="mb-8 mt-12">
            {/* <img
              src="/images/MKLogo.svg"
              alt="Restaurant Logo"
              className="w-32 h-32"
            /> */}
          </div>

          <div className="text-center mb-8 w-80">
            <p className="text-white text-base font-normal mb-1">
              Please enter 6-digit OTP code sent to your registered mobile
              number
            </p>
            <p className="text-secondary text-base font-normal">XXX XXX 2222</p>
          </div>

          <div className="flex gap-2 mb-8">
            <InputOTP maxLength={6} className="text-primary">
              <InputOTPGroup className="gap-1 text-primary focus:outline-none">
                <InputOTPSlot index={0} className="bg-white rounded-sm" />
                <InputOTPSlot index={1} className="bg-white rounded-sm" />
                <InputOTPSlot index={2} className="bg-white rounded-sm" />
              </InputOTPGroup>
              <InputOTPSeparator />
              <InputOTPGroup className="gap-1 text-primary focus:outline-none">
                <InputOTPSlot index={3} className="bg-white rounded-sm" />
                <InputOTPSlot index={4} className="bg-white rounded-sm" />
                <InputOTPSlot index={5} className="bg-white rounded-sm" />
              </InputOTPGroup>
            </InputOTP>
          </div>

          <Button
            variant="secondary"
            onClick={handleVerify}
            className="w-full bg-secondary h-14 rounded-full font-medium text-lg mb-4"
          >
            Verify
          </Button>

          <div className="text-white text-sm">
            {resendTimer > 0 ? (
              <p>
                Didn't receive OTP?{" "}
                <span className="text-red-500">Resend in {resendTimer}s</span>
              </p>
            ) : (
              <Button
                variant="link"
                onClick={handleResend}
                className="text-white underline"
              >
                Resend OTP
              </Button>
            )}
          </div>
        </div>
      </div>
    </>
  );
};

export default EmailOtpPage;

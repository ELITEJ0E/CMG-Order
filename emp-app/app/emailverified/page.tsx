"use client";

import { Button } from "@/components/ui/button";
import { Check } from "lucide-react";
import { useRouter } from "next/navigation";

export default function PaymentSuccessPage() {
  const router = useRouter();
  return (
    <div className="primaryFont flex flex-col mx-auto w-full h-screen bg-white max-w-md">
      {/* Centered Content */}
      <div className="flex flex-col items-center justify-center mt-16 gap-6 px-6">
        {/* Verified Icon */}
        <div className="w-[211px] h-[211px] rounded-full flex items-center justify-center">
          <img
            src="/images/ConfirmationTick.svg"
            alt="confirmation"
           className="w-[211px] h-[211px]"
          />
        </div>

        {/* Text Section */}
        <h1 className="text-2xl font-bold text-center text-primary">
          Email Verified!
        </h1>
        <p className="text-primary text-base text-center">
          Your email has been verified successfully.
        </p>

        {/* Buttons */}
        <div className="space-y-4">
          <Button
            variant={"secondary"}
            className="bg-primary text-white px-6 py-7 rounded-full font-medium w-full text-lg shadow-md"
            onClick={() => router.push("/history")}
          >
            Order Details
          </Button>
          <Button
            variant={"secondary"}
            className="bg-white text-primary px-6 py-7 rounded-full font-medium w-full text-lg border border-primary shadow-md"
            onClick={() => router.push("/home")}
          >
            Back to Home
          </Button>
        </div>
      </div>
    </div>
  );
}

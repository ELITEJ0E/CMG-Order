"use client";

import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";

export default function PaymentSuccessPage() {
  const router = useRouter();
  const { translate } = useTranslation();
  return (
    <div className="primaryFont flex flex-col mx-auto w-full h-full bg-white max-w-md">
      {/* Status Bar */}
      <div className="bg-primary text-secondary p-4 flex items-center min-h-16 justify-between">
        <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
          {translate("Payment")}
        </h1>
      </div>

      {/* Main Content */}
      <div className="flex flex-col items-center justify-center mt-20 gap-10">
        <div className="w-[211px] h-[211px] rounded-full flex items-center justify-center mb-8">
          <div className="relative">
            <img
              src="/images/ConfirmationTick.svg"
              alt="confirmation"
              className="w-[211px] h-[211px]"
            />
          </div>
        </div>
        <div className="w-80 h-[110px] flex flex-col gap-3.5">
          <h1 className="text-3xl font-semibold text-center text-primary">
            {translate("ThankYou")}
          </h1>

          <div className="text-center text-base font-normal space-y-1">
            <p className="text-primary">{translate("PaymentCompleted")}.</p>
            <p className="text-primary">{translate("OrderReadySoon")}</p>
            <p className="text-primary">{translate("TrackOrder")}</p>
          </div>
        </div>
        <div className="mt-3 mb-10">
          <Button
            variant={"secondary"}
            className="mt-8 bg-secondary text-primary px-6 py-3 rounded-full font-medium w-80 h-14 text-lg"
            onClick={() => router.push("/history")}
          >
            {translate("TrackMyOrder")}
          </Button>
        </div>
      </div>
    </div>
  );
}

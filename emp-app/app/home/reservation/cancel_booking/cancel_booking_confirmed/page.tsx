"use client";

import { Button } from "@/components/ui/button";
import { ArrowLeft } from "lucide-react";
import Image from "next/image";
import { useRouter } from "next/navigation";
import { useAppContext } from "@/app/context/AppContext";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export default function ReservationConfirmation() {
  const router = useRouter();
  const { translate } = useTranslation();
  const { setSelectedReservationDateTime } = useAppContext();

  const handleDone = () => {
    setSelectedReservationDateTime(null);
    router.push("/home");
  };

  return (
    <div className="max-w-md mx-auto bg-white ">
      <div className="max-w-md mx-auto bg-white">
        <header className="bg-primary text-secondary p-4 flex items-center justify-between relative">
          <ArrowLeft className="w-6 h-6" onClick={() => router.back()} />
          <div className="w-6 h-6" /> {/* This empty div balances the layout */}
        </header>

        <div className="p-6 space-y-6">
          <div className="text-center">
            <Image
              src="/images/ReservationConfirm.svg"
              alt="Your Reservation is Now Cancelled illustration"
              width={211}
              height={211}
              className="mx-auto mb-4"
            />
            <h2 className="text-3xl font-bold mb-2 text-primary">
              <div>{translate("ReservationCancelled")}</div>
            </h2>
            <p className="text-primary">{translate("ReservationThankyou")}</p>
          </div>
        </div>

        <p className="text-primary text-lg font-bold py-8 "></p>
        {/* Date & Time */}
        <div className="flex flex-row justify-between items-center bg-white">
          <div className="flex flex-col"></div>
        </div>
      </div>
      <div className="space-y-3 flex justify-center">
        <Button
          variant={"default"}
          className="w-96 py-1.5 rounded-full font-medium text-sm mb-96 mx-0 shadow-none"
          onClick={handleDone}
        >
          {translate("BackToHome")}
        </Button>
      </div>
    </div>
  );
}

"use client";

import { Button } from "@/components/ui/button";
import { ArrowLeft, Info } from "lucide-react";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import { useAppContext } from "@/app/context/AppContext";
import { format } from "date-fns";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
import { api } from "@/trpc/react";
import { useEffect, useState } from "react";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

export type ReservationType = {
  ortId: number;
  ortDate: string;
  ortStoreId: string;
  ortStoreName: string;
  opsStart: string;
  opsEnd: string;
  ortSessionId: string;
  ortPriceTier: string;
  ortTableNo: string;
  ortOrderType: string;
  ortTimestamp: string;
  ortCustomerName: string;
  ortCustomerContact: string;
  ortCustomerEmail: string;
  ortStatus: string;
  ortCustId: string;
  ortAddr: string;
  ortPostcode: string;
  ortLatitude: string;
  ortLongitude: string;
  paxDetails: {
    adultPax: number;
    childrenPax: number;
  };
  ortRemark: string;
};

export default function ReservationConfirmation() {
  const formatDateTime = (date: Date | null) => {
    if (!date) return "Select date & time";
    return format(date, "EEE, do MMM | hh:mm a");
  };

  const router = useRouter();
  const searchParams = useSearchParams();
  const {
    selectedReservationDateTime,
    setSelectedReservationDateTime,
    selectedReservationOutlet,
  } = useAppContext();

  const name = searchParams.get("name");
  const phone = searchParams.get("phone");
  const email = searchParams.get("email");
  const remarks = searchParams.get("remarks");
  const adults = searchParams.get("adults");
  const children = searchParams.get("children");

  const sessionID = searchParams.get("sessionId");
  //console.log("sessionID in here",sessionID)

  const [reservation, setReservation] = useState<ReservationType>();

  const { data } = api.reservation.getReservation.useQuery({
    sessionID: sessionID ?? "",
  });

  const { translate } = useTranslation();

  useEffect(() => {
    if (data?.reservations) {
      setReservation(data.reservations[0]);
    }
  }, [data]);

  const totalCount =
    (reservation?.paxDetails.adultPax ?? 0) +
    (reservation?.paxDetails.childrenPax ?? 0);
  const reservedDate = reservation?.ortDate
    ? format(new Date(reservation.ortDate), "EEE, do MMM") //dd/MM/yyyy
    : "";
  const reservedTime = new Date(reservation?.ortDate ?? "").toLocaleTimeString(
    [],
    {
      hour: "2-digit",
      minute: "2-digit",
    },
  );

  const formatPhoneNumber = (phone: string) => {
    if (phone.startsWith("60") && phone.length === 11) {
      return `0${phone.slice(2, 4)}-${phone.slice(4, 7)}-${phone.slice(7)}`;
    }
    return phone;
  };

  const handleDone = () => {
    setSelectedReservationDateTime(null);
    router.push("/home/reservation");
  };

  return (
    <div className=" min-h-screen">
      <div className="max-w-md mx-auto bg-white shadow-lg">
        <NavbarHeader
          backUrl="/home/reservation"
          title="Reservation Confirmed"
        />

        <div className="p-6 space-y-6">
          <div className="text-center">
            <Image
              src="/images/ReservationConfirm.svg"
              alt="Reservation confirmed illustration"
              width={211}
              height={211}
              className="mx-auto mb-4"
            />
            <h2 className="text-3xl font-bold mb-2 text-primary">
              <div>{translate("Reservation")}</div>{" "}
              <div>{translate("Confirmed")}</div>
            </h2>
            <p className="text-primary">Thank you for booking table with us!</p>
          </div>

          <div className="border-y-[1px] border-gray-200">
            <p className="text-primary text-lg font-bold py-8 ">
              {translate("ReservationNo")} {reservation?.ortId}
            </p>
            {/* Date & Time */}
            <div className="flex flex-row justify-between items-center bg-white">
              <div className="flex flex-col">
                <div className="flex items-center gap-2 mb-1">
                  <img
                    src="/images/OrderCalendar.png"
                    alt="Calendar icon"
                    className="w-6 h-6"
                  />
                  <span className="font-semibold text-primary text-lg">
                    {translate("DateTimeSelection")}
                  </span>
                </div>
                <div
                  className="text-tertiary-foreground font-semibold"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {" "}
                  {reservedDate}
                  {" | "}
                  {reservedTime}
                  {/* {formatDateTime(selectedReservationDateTime)} */}
                </div>
              </div>
            </div>

            {/* Pick Up Outlet */}
            <div className="flex flex-col bg-white py-4">
              <div className="flex bg-transparent overflow-hidden gap-2 mt-2">
                <img
                  src="/images/MenuLocation.png"
                  alt=""
                  className="w-13 h-6"
                />
                <p className="font-semibold text-primary text-lg">
                  {translate("ReservationOutlet")}
                </p>
              </div>
              <div className="flex flex-col pb-6">
                <p
                  className="text-tertiary-foreground font-semibold"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {reservation?.ortStoreName}{" "}
                </p>
                <p className="text-tertiary-foreground">
                  {reservation?.opsStart} - {reservation?.opsEnd}
                  {/* {selectedReservationOutlet.distance} |{" "}
                  {selectedReservationOutlet.hours}{" "} */}
                  {/* {selectedReservationOutlet.isOpen ? (
                    <span className="text-tertiary-foreground border b-[1px] border-tertiary-foreground px-2 bg-tertiary-foreground/10 rounded text-xs font-semibold ml-[10px]">
                      {selectedReservationOutlet.isOpen ? "Open" : "Close"}
                    </span>
                  ) : (
                    <span className="text-red-100 border b-[1px] border-red-800 px-2 bg-red-800 rounded text-xs font-semibold ml-[10px]">
                      {selectedReservationOutlet.isOpen ? "Open" : "Close"}
                    </span>
                  )} */}
                </p>
                <div className="flex flex-row">
                  <p className="text-primary font-normal text-sm">
                    {reservation?.ortAddr}
                    {/* {selectedReservationOutlet.address} */}
                  </p>
                </div>
              </div>
            </div>
          </div>

          <div className="space-y-4 text-primary">
            <div>
              <p className="font-bold">{translate("Name")}</p>
              <p className="text-base">{name}</p>
            </div>
            <div>
              <p className="font-bold">{translate("PhoneNumber")}</p>
              <p className="text-base">{formatPhoneNumber(phone ?? "")}</p>
            </div>
            <div>
              <p className="font-bold">{translate("Email")}</p>
              <p className="text-base">{email}</p>
            </div>
            <div>
              <p className="font-bold">
                {translate("NoOfPax")} - {totalCount}
              </p>
              <p className="font-normal text-primary">
                {reservation?.paxDetails.adultPax} {translate("Adult")}
              </p>
              <p className="font-normal text-primary">
                {reservation?.paxDetails.childrenPax} {translate("Child")}
              </p>
            </div>
            <div>
              <p className="font-bold">{translate("AdditionalRemarks")}</p>
              <p className="text-base">{remarks || "-"} </p>
            </div>
          </div>

          <div className="flex flex-row items-center p-4 bg-amber-50 text-amber-500 rounded-lg w-[90%]">
            <Info className="w-5 h-5 mr-3 flex-shrink-0" />
            <p className="text-sm">
              {translate("ReservationCancellationPolicy")}
            </p>
          </div>
          <div className="space-y-3">
            <Button
              variant={"default"}
              className="w-full py-3 rounded-full font-medium"
              onClick={handleDone}
            >
              {translate("Done")}
            </Button>

            <Button
              variant={"destructive"}
              className="w-full py-3 rounded-full font-medium"
              onClick={() =>
                router.push(
                  "/home/reservation/cancel_booking?sessionId=" + sessionID,
                )
              }
            >
              {translate("Cancel")} {translate("Reservation")}
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
}

"use client";

import { Button } from "@/components/ui/button";
import { ChevronLeft, Info } from "lucide-react";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import { api } from "@/trpc/react";
import { type Dispatch, type SetStateAction, useEffect, useState } from "react";
import { Input } from "@/components/ui/input";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { format } from "date-fns";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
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

const ReservationDetails = (props: {
  reservation: ReservationType | undefined;
  setReservation: Dispatch<SetStateAction<ReservationType | undefined>>;
}) => {
  const router = useRouter();
  const { reservation, setReservation } = props;
  const [adults, setAdults] = useState(1);
  const [children, setChildren] = useState(0);
  // console.log("Noob", reservation);

  return null;
};

export default function ReservationConfirmation() {
  const searchParams = useSearchParams();
  const sessionId = searchParams.get("sessionId") ?? "";
  const { data, isLoading } = api.reservation.getReservation.useQuery({
    sessionID: sessionId,
  });
  const { translate } = useTranslation();

  const [reservation, setReservation] = useState<ReservationType>();
  const [showDateTimeSelectionSheet, setShowDateTimeSelectionSheet] =
    useState(false);
  const router = useRouter();
  const { mutate: cancelReservation } =
    api.reservation.cancelReservation.useMutation({
      onSuccess: () => {
        router.push("cancel_booking/cancel_booking_confirmed");
      },
      onError: (error) => {
        console.error("Error canceling reservation:", error);
      },
    });
  const handleCancel = () => {
    const reserveSessionID = searchParams.get("sessionId");
    console.log("reservid", reserveSessionID);
    if (reserveSessionID) {
      cancelReservation({ reserveSessionID });
      //console.log("cancel reservation",reserveSessionID)
    }
  };

  useEffect(() => {
    if (data?.reservations) {
      setReservation(data.reservations[0]);
    }
  }, [data]);

  const totalCount =
    (reservation?.paxDetails.adultPax ?? 0) +
    (reservation?.paxDetails.childrenPax ?? 0);

  const formatPhoneNumber = (phone: string) => {
    if (phone.startsWith("60") && phone.length === 11) {
      return `0${phone.slice(2, 4)}-${phone.slice(4, 7)}-${phone.slice(7)}`;
    }
    return phone;
  };

  return (
    <div className=" min-h-screen">
      <div className="max-w-md mx-auto bg-white shadow-lg">
        <NavbarHeader backUrl="/home/reservation" title="Reservation" />

        <div className="p-6 space-y-6 mt-5">
          <div className="text-center">
            <Image
              src="/images/ReservationConfirm.svg"
              alt="Reservation confirmed illustration"
              width={211}
              height={211}
              className="mx-auto mb-4"
            />
            <h2 className="text-3xl font-bold mb-2 text-primary">
              {translate("CancelReservation")}
            </h2>
            <p className="text-primary font-normal px-6">
              {translate("ReservationCancelConfirmation")}
            </p>
          </div>

          <div className="border-y-[1px] border-gray-200">
            <div className="text-tertiary-foreground font-semibold mt-8">
              <span className="font-semibold text-primary text-lg">
                {translate("ReservationNo")} {reservation?.ortId}
              </span>
            </div>
            <div className="flex flex-row justify-between items-center bg-white mt-6 mb-4">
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
                  className="text-tertiary-foreground font-medium text-base"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {reservation?.ortDate &&
                    `${format(reservation?.ortDate, "EEE, do MMM")} | ${format(
                      reservation.ortDate,
                      "hh:mmaa",
                    )}`}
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
                <div
                  className="text-tertiary-foreground font-semibold"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {reservation?.ortStoreName}
                </div>
                <p className="text-tertiary-foreground">
                  {`${convertTo12HourFormat(
                    reservation?.opsStart ?? "",
                  )} - ${convertTo12HourFormat(reservation?.opsEnd ?? "")}`}
                  {/* <span className="text-tertiary-foreground border b-[1px] border-tertiary-foreground px-2 bg-tertiary-foreground/10 rounded text-xs font-semibold ml-[10px]">
                    OPEN
                  </span> */}
                </p>
                <div className="flex flex-row">
                  <p className="text-primary font-normal text-sm">
                    {reservation?.ortAddr}
                  </p>
                </div>
              </div>
            </div>
          </div>

          <div className="space-y-4 text-primary">
            <div>
              <p className="font-bold">{translate("Name")}</p>
              <p>{reservation?.ortCustomerName}</p>
            </div>
            <div>
              <p className="font-bold">{translate("PhoneNumber")}</p>
              <p>{formatPhoneNumber(reservation?.ortCustomerContact ?? "")}</p>
            </div>
            <div>
              <p className="font-bold">{translate("Email")}</p>
              <p>{reservation?.ortCustomerEmail}</p>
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
              <p className="text-base text-primary">
                {reservation?.ortRemark || "-"}
              </p>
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
              className="w-full py-3 rounded-full font-medium"
              variant={"default"}
              onClick={() => {
                handleCancel();
              }}
            >
              {translate("Yes")}
            </Button>

            <Button
              className="w-full py-3 rounded-full font-medium"
              variant={"destructive"}
              onClick={() => {
                router.push("/home/reservation");
              }}
            >
              {translate("No")}
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
}

// PaxCounter Component
interface PaxCounterProps {
  title: string;
  subtitle: string;
  count: number;
  setCount: (value: number) => void;
  min: number;
}

const PaxCounter = ({
  title,
  subtitle,
  count,
  setCount,
  min,
}: PaxCounterProps) => (
  <div className="flex justify-between items-center">
    <div>
      <h4 className="text-primary mb-1 text-lg font-bold">{title}</h4>
      <p className="text-primary italic font-normal text-sm">{subtitle}</p>
    </div>
    <div className="flex items-center gap-4">
      {/* Removed buttons for minus and plus */}
      <span className="w-8"></span> {/* Placeholder to maintain spacing */}
      <span className="w-4 text-center">{count}</span>
      <span className="w-8"></span> {/* Placeholder to maintain spacing */}
    </div>
  </div>
);

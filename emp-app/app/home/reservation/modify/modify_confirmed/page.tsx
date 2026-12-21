"use client";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
//modify_confirmed
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { api } from "@/trpc/react";
import { ChevronLeft, Info, Minus, Plus } from "lucide-react";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import { type Dispatch, type SetStateAction, useEffect, useState } from "react";
import { format } from "date-fns";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";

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
  // const router = useRouter();
  const searchParams = useSearchParams();
  const sessionId = searchParams.get("sessionId") ?? "";
  const { data, isLoading, refetch } = api.reservation.getReservation.useQuery({
    sessionID: sessionId,
  });

  const [reservation, setReservation] = useState<ReservationType>();
  const [showDateTimeSelectionSheet, setShowDateTimeSelectionSheet] =
    useState(false);
  useEffect(() => {
    refetch();
    if (data?.reservations) {
      setReservation(data.reservations[0]);
    }
  }, [data]);
  //console.log("data", data);
  console.log("Testing", data);
  const router = useRouter();

  const totalCount = (reservation?.paxDetails.adultPax ?? 0) + (reservation?.paxDetails.childrenPax ?? 0)

  const formatPhoneNumber = (phone: string) => {
    if (phone.startsWith("60") && phone.length === 11) {
      return `0${phone.slice(2, 4)}-${phone.slice(4, 7)}-${phone.slice(7)}`;
    }
    return phone;
  };

  return (
    // This opening parenthesis was added
    <div className="min-h-screen">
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
              Your Reservation Has Been Modified
            </h2>
            <p className="text-primary px-6">
              We’ve got it covered, your reservation has been adjusted. See you
              soon.
            </p>
          </div>

          <div className="border-y-[1px] border-gray-200">
            <div className="text-tertiary-foreground font-semibold mt-8">
              <span className="font-semibold text-primary text-lg">
                Reservation No. {reservation?.ortId}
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
                    Date & Time
                  </span>
                </div>
                <div
                  className="text-tertiary-foreground font-medium text-base"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {reservation?.ortDate &&
                    `${format(reservation?.ortDate, "EEE, do MMM")} | ${format(reservation.ortDate, "hh:mmaa")}`}
                </div>
              </div>
            </div>

            <div className="flex flex-col bg-white py-4">
              <div className="flex bg-transparent overflow-hidden gap-2 mt-2">
                <img
                  src="/images/MenuLocation.png"
                  alt=""
                  className="w-13 h-6"
                />
                <p className="font-semibold text-primary text-lg">
                  Reservation Outlet
                </p>
              </div>
              <div className="flex flex-col pb-6">
                <div
                  className="text-tertiary-foreground font-semibold"
                  style={{ wordSpacing: "0.2em" }}
                >
                  {reservation?.ortStoreName}
                </div>
                {/* <input
                  type='text'
          value={reservation?.ortStoreName ?? ""}
          onChange={(e) => {
            if (!reservation) return;
            setReservation({
              ...reservation,
              ortStoreName: e.target.value,
            });
          }}
          /> */}

                <div className="text-tertiary-foreground">
                  {`${convertTo12HourFormat(reservation?.opsStart ?? "")} - ${
                    convertTo12HourFormat(reservation?.opsEnd ?? "")
                  }`}
                  {/* <input
               type="text"
      value={`${reservation?.opsStart ?? + "" } - ${reservation?.opsEnd ?? ""}`}
           readOnly
           onChange={(e) => {
           if (!reservation) return;
        const [start, end] = e.target.value.split(" - ");
              setReservation({
              ...reservation,
              opsStart: start,
                opsEnd: end,
             });
          }}
       /> */}
                  {/* <span className="text-tertiary-foreground border b-[1px] border-tertiary-foreground px-2 bg-tertiary-foreground/10 rounded text-xs font-semibold ml-[10px]">
                    OPEN
                  </span> */}
                </div>
                <div className="flex flex-row">
                  <div className="text-primary font-normal text-sm">
                    {reservation?.ortAddr}
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div className="space-y-4 text-primary">
            <div>
              <p className="font-bold">Name</p>
              <div>{reservation?.ortCustomerName}</div>
            </div>
            <div>
              <p className="font-bold">Contact Number</p>
              <div>{formatPhoneNumber(reservation?.ortCustomerContact ?? "")}</div>
            </div>
            <div>
              <p className="font-bold">Email</p>
              <div>{reservation?.ortCustomerEmail}</div>
            </div>
            <div>
              <p className="font-bold">No. of Pax - {totalCount}</p>
              <p className="font-normal text-primary">{reservation?.paxDetails.adultPax} Adult</p>
              <p className="font-normal text-primary">{reservation?.paxDetails.childrenPax} Children</p>
            </div>
            <div>
              <p className="font-bold">Additional Remarks</p>
              <p className="text-base text-primary">{reservation?.ortRemark?.trim() === "" ? "-" : reservation?.ortRemark}</p>
            </div>
          </div>

          <div className="flex flex-row items-center p-4 bg-amber-50 text-amber-500 rounded-lg w-[90%]">
            <Info className="w-5 h-5 mr-3 flex-shrink-0" />
            <p className="text-sm">
              Please arrive at least 15 minutes before your reservation time to
              ensure a smooth dining experience. If you arrive after this time,
              your reservation may be subject to cancellation.
            </p>
          </div>
          <div className="space-y-3">
            <Button
              variant={"default"}
              className="w-full py-3 rounded-full font-medium"
              onClick={() => router.push("/home/reservation")}
            >
              Done
            </Button>

            <Button
              variant={"destructive"}
              className="w-full py-3 rounded-full font-medium"
              onClick={() => {
                if (reservation?.ortSessionId) {
                  router.push(
                    `/home/reservation/cancel_booking?sessionId=${reservation.ortSessionId}`,
                  );
                } else {
                  console.error("No session ID available for cancellation.");
                }
              }}
            >
              Cancel Reservation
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

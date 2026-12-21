"use client";

import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { Button } from "@/components/ui/button";
import { useRouter } from "next/navigation";

interface Reservation {
  id: string;
  date: string;
  time: string;
  restaurant: string;
  name: string;
  pax: number;
  status: string;
  sessionId: string;
  isCancelled: boolean;
}

interface ReservationCardProps {
  reservation: Reservation;
}

const ReservationCard = ({ reservation }: ReservationCardProps) => {
  const router = useRouter();
  const { translate } = useTranslation();

  return (
    <div className="bg-white border border-gray-400 rounded-3xl p-6 mb-2.5">
      <div className="flex flex-col gap-2">
        {/* Reservation ID with Cancel Label */}
        <div className="text-base text-primary font-bold">
          Reservation ID: {reservation.id}
        </div>
      </div>
        {/* Date and Time */}
        <div className="flex flex-row justify-between items-start border-b border-gray-200 mb-2">
        <div className="text-gray-600 text-sm mb-2 pb-2.5">
          {reservation.date} | {reservation.time}
        </div>
        {reservation.status === "PENDING" && (
          <span className="bg-secondary text-amber-300 font-medium text-xs px-2 py-0.5 rounded-full">
            Pending
          </span>
        )}

        {reservation.status === "REJECTED" && ( 
          <span className="bg-red-100 text-red-600 font-medium text-xs px-2 py-0.5 rounded-full">
            Rejected
          </span>
        )}

        {reservation.status === "CANCELLED" && ( 
          <span className="bg-red-100 text-red-600 font-medium text-xs px-2 py-0.5 rounded-full">
            Cancelled
          </span>
        )}

        {reservation.status === "APPROVED" && ( 
          <span className="bg-green-100 text-green-600 font-medium text-xs px-2 py-0.5 rounded-full">
            Approved
          </span>)}

      </div>
      {/* Restaurant Name */}
      <div className="text-base mb-3 text-primary font-medium">
        {reservation.restaurant}
      </div>

      {/* User Details */}
      <div className="flex items-center mb-4 text-primary text-sm font-medium">
        <div className="flex items-center gap-1.5 w-1/2">
          <img
            src="/images/ReservationPerson.svg"
            alt="Pickup icon"
            className="size-6"
          />
          <span>{reservation.name}</span>
        </div>
        <div className="flex items-center gap-1.5 w-1/2 font-medium">
          <img
            src="/images/ReservationPax.svg"
            alt="Pickup icon"
            className="size-6"
          />
          <span>{reservation.pax}</span>
        </div>
      </div>

      {/* Buttons */}
      <div className="flex flex-row gap-3">
        {reservation.status === "REJECTED" || reservation.status === "CANCELLED" ? (
          <Button
            variant={"secondary"}
            className="flex-1 bg-primary text-secondary py-2.5 font-medium rounded-full"
            onClick={() =>
              router.push(
                "/home/reservation/rebook?sessionId=" + reservation.sessionId,
              )
            }
          >
            {translate("Rebook")}
          </Button>
        ) : (
          <>
            <Button
              variant={"secondary"}
              className="flex-1 bg-primary text-secondary py-2.5 font-medium rounded-full"
              onClick={() =>
                router.push(
                  "/home/reservation/modify?sessionId=" + reservation.sessionId,
                )
              }
            >
              {translate("Modify")}
            </Button>
            <Button
              variant={"link"}
              className="flex-1 border border-primary text-primary py-2.5 font-medium rounded-full"
              onClick={() =>
                router.push(
                  "/home/reservation/cancel_booking?sessionId=" +
                    reservation.sessionId,
                )
              }
            >
              {translate("Cancel")}
            </Button>
          </>
        )}
      </div>
    </div>
  );
};

export default ReservationCard;

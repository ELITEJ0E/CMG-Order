///ai team dev 21-1-2025 app/home/reservation/page
"use client";

import { useEffect, useState } from "react";
import { ChevronLeftIcon, Info, Plus, X } from "lucide-react";
import ReservationCard from "./ReservationCard";
import { useRouter, useParams } from "next/navigation";
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
  SheetClose,
} from "@/components/ui/sheet";
import { Button } from "@/components/ui/button";
import { api } from "@/trpc/react";
import { useAppContext } from "@/app/context/AppContext";
import Cookies from "js-cookie";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";
import { TranslationKey } from "@/app/context/LanguageContext/LanguageLabel";

type Reservation = {
  ortId: string;
  ortDate: string;
  ortAddr: string;
  ortCustomerName: string;
  ortOrderType: string;
  ortSessionId: string;
  ortStatus: string;
  ortStoreName: string;
  paxDetails: {
    adultPax: number;
    childrenPax: number;
  };
};

type ReservationPolicy = {
  policyID: string;
  policyDescription: string;
  updDate: string;
};

export default function Page() {
  const [activeTab, setActiveTab] = useState("Upcoming");
  const router = useRouter();
  const params = useParams();
  const account = Cookies.get("accountId");
  const {
    storeId,
    selectedReservationOutlet,
    setSelectedReservationOutlet,
    setStoreId,
  } = useAppContext();
  const { translate } = useTranslation();
  // Use useEffect to update storeId when selectedReservationOutlet changes
  useEffect(() => {
    if (selectedReservationOutlet?.id) {
      setSelectedReservationOutlet(selectedReservationOutlet);
      console.log("Setting store ID to:", selectedReservationOutlet.id);
    }
  }, [selectedReservationOutlet, setSelectedReservationOutlet]);

  // // Debug logs
  // console.log("Current store ID in context:", storeId);
  // console.log("Selected Reservation Outlet:", selectedReservationOutlet);

  // console.log("storeIdforReservation", storeId);
  // console.log("Selected Reservation Outlet:", selectedReservationOutlet);
  // console.log("Selected Store ID:", selectedReservationOutlet?.id);
  // Fetching reservation policy

  // Fetching reservation policy
  const { data: ReservationPolicyData } = api.get.getReservationPolicy.useQuery(
    {
      storeId: process.env.NEXT_PUBLIC_BRAND_ID === "SUBWAY" ? "11111" : "",
    },
  );
  //storeId:1111
  // Fetching reservations using the getReservation API
  const {
    data: ReservationListData,
    isLoading,
    error,
    refetch: refetchReservationList,
  } = api.reservation.getReservationList.useQuery({
    // customerID: account || "",
    customerID: account || "",
  });

  // Separate upcoming and past reservations
  const now = new Date();
  const reservations = ReservationListData?.reservations || [];

  const upcomingReservations = reservations.filter(
    (reservation: Reservation) =>
      new Date(reservation.ortDate) > now && reservation.ortStatus !== "CANCELLED" && reservation.ortStatus !== "REJECTED",
  );

  const pastReservations = reservations.filter(
    (reservation: Reservation) =>
      new Date(reservation.ortDate) <= now ||
      reservation.ortStatus === "CANCELLED" || reservation.ortStatus === "REJECTED",
  ); 

  const activeReservations =
    activeTab === "Upcoming" ? upcomingReservations : pastReservations;

  useEffect(() => {
    refetchReservationList();
  }, [activeTab]);

  return (
    <div className="mx-auto w-full max-w-md bg-white min-h-screen relative">
      {/* Fixed Header section */}
      <header className="bg-secondary flex justify-between items-center p-4 w-full max-w-md text-primary fixed top-0 z-50">
        <ChevronLeftIcon
          className="w-6 h-6 cursor-pointer"
          onClick={() => router.push("/home")}
        />
        <h1 className="font-secondary font-bold text-primary text-xl">{translate("Reservation")}</h1>
        <Button
          variant={"link"}
          className="p-0"
          aria-label="Add new reservation"
          onClick={() => router.push("/home/reservation/outlet")}
        >
          <Plus style={{ width: "26px", height: "26px" }} />
        </Button>
      </header>

      {/* Content section with padding-top to account for fixed header */}
      <div className="flex flex-col p-4 pt-20">
        {/* Navigation Bar */}
        <nav className="flex justify-around items-center text-lg font-bold mb-4 text-primary bg-amber-50 -mt-2 -m-4 pt-2">
          {["Upcoming", "Past"].map((tab) => (
            <div
              key={tab}
              className="relative flex flex-col items-center cursor-pointer px-6 w-[150px] h-[40px]"
              onClick={async () => {
                setActiveTab(tab);
                await refetchReservationList();
              }}
            >
              <div className="absolute top-0">
                {translate(`${tab}Reservations` as TranslationKey)}
              </div>
              {activeTab === tab && (
                <div className="absolute bottom-1 bg-quaternary-foreground w-16 h-1 rounded-full" />
              )}
            </div>
          ))}
        </nav>

        {/* Info banner */}
        <div className="flex flex-row items-center p-4 bg-amber-50 text-amber-500 text-base rounded-lg">
          <Info className="w-5 h-5 mr-2 flex-shrink-0" />
          <p className="text-sm">{translate("ReservationInfo")}</p>
        </div>

        {/* T&C Sheet */}
        <Sheet>
          <SheetTrigger asChild>
            <Button
              variant={"link"}
              className="flex justify-end text-primary font-medium"
            >
              T&C
            </Button>
          </SheetTrigger>
          <SheetContent
            side="bottom"
            className="w-full max-w-md h-[60vh] mx-auto px-6 py-10 overflow-auto rounded-t-[30px] bg-white"
            style={{ scrollbarWidth: "none" }}
          >
            {" "}
            <SheetClose asChild>
              <div className="flex items-center justify-center absolute top-4 right-4">
                <X className="bg-gray-200 border w-7 h-7 rounded-full text-gray-500"></X>
              </div>
            </SheetClose>
            <SheetHeader className="relative">
              <SheetTitle className="text-primary text-3xl font-bold text-left leading-9 mb-5 mt-3">
                Reservation Policy
              </SheetTitle>
            </SheetHeader>
            <div className="text-primary text-base leading-5 text-justify space-y-1">
              <p>Please take note of our reservation policy:</p>
              <ul>
                {ReservationPolicyData?.reservationPolicy?.map(
                  (policy: ReservationPolicy) => (
                    <li
                      key={policy.policyID}
                      className="text-primary flex mb-1"
                    >
                      <span className="mr-2">•</span>
                      {policy.policyDescription}
                    </li>
                  ),
                )}
              </ul>
            </div>
          </SheetContent>
        </Sheet>

        {/* Reservation cards */}
        {isLoading ? (
          <p className="text-center text-primary">
            {translate("LoadingReservations")}
          </p>
        ) : error ? (
          <p className="text-center text-red-500">
            {translate("FailedToLoadReservations")}
          </p>
        ) : activeReservations.length === 0 ? (
          <p className="text-center text-primary">
            {translate(`No${activeTab}ReservationsAvailable` as TranslationKey)}
          </p>
        ) : (
          activeReservations.map((reservation: Reservation, index: number) => (
            <ReservationCard
              key={index}
              reservation={{
                id: reservation.ortId,
                date: new Date(reservation.ortDate).toLocaleDateString(),
                time: new Date(reservation.ortDate).toLocaleTimeString([], {
                  hour: "2-digit",
                  minute: "2-digit",
                }),
                restaurant: reservation.ortStoreName,
                name: reservation.ortCustomerName,
                pax:
                  reservation.paxDetails.adultPax +
                  reservation.paxDetails.childrenPax, // Calculate pax dynamically
                status: reservation.ortStatus,
                sessionId: reservation.ortSessionId,
                isCancelled: reservation.ortStatus === "CANCEL", // New prop to indicate cancelled status
              }}
            />
          ))
        )}
      </div>
    </div>
  );
}

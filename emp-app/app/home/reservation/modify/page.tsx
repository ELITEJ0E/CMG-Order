//ai team dev modify page 6-1-2025

"use client";
import { type Dispatch, type SetStateAction, useEffect, useState } from "react";
import { ChevronLeft, ChevronRight, Minus, Plus } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { useRouter, useSearchParams } from "next/navigation";
import { api } from "@/trpc/react";
import { useAppContext } from "@/app/context/AppContext";
import { SelectDateTimeSheet } from "../date_time_selection/SelectDateTimeSheet";
import { InputPhone } from "@/components/ui/input-phone";
import { isValidPhoneNumber } from "react-phone-number-input";
import { parsePhoneNumber } from "react-phone-number-input";
import { toast } from "sonner";
import { format } from "date-fns";
import { isValidEmail } from "@/app/utils/email";
import { v4 as uuidv4 } from "uuid";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

// Location Component
const Location = ({
  reservation,
  setReservation,
}: {
  reservation: ReservationType | undefined;
  setReservation: Dispatch<SetStateAction<ReservationType | undefined>>;
}) => (
  <div className="flex flex-col bg-white py-4 px-6">
    <div className="flex bg-transparent overflow-hidden gap-2 mt-2">
      <img src="/images/MenuLocation.png" alt="" className="w-13 h-6" />
      <p className="font-semibold text-primary text-lg">Reservation Outlet</p>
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
      </p>
      <div className="flex flex-row">
        <div className="text-primary font-normal text-sm">
          <div>{reservation?.ortAddr}</div>
        </div>
        {/* <div className="p-2 ml-2">
          <ChevronRight className="w-6 h-6 text-primary hover:text-tertiary-foreground" />
        </div> */}
      </div>
    </div>
  </div>
);

// ReservationDetails Component
const ReservationDetails = (props: {
  reservation: ReservationType | undefined;
  setReservation: Dispatch<SetStateAction<ReservationType | undefined>>;
}) => {
  const { translate } = useTranslation();
  const router = useRouter();
  const { reservation, setReservation } = props;
  const [adults, setAdults] = useState(1);
  const [children, setChildren] = useState(0);
  const { selectedReservationDateTime, setSelectedReservationDateTime } =
    useAppContext();

  const { reservationTime } = useAppContext();

  const [validationErrors, setValidationErrors] = useState({
    name: false,
    phoneNumber: false,
    email: false,
  });

  const { mutate: changeReservation } =
    api.reservation.changeReservation.useMutation({
      onSuccess: () => {
        toast.success("Reservation added successfully");
        router.push(
          "/home/reservation/modify/modify_confirmed?sessionId=" +
            reservation?.ortSessionId,
        );
        //setClicked(false);
      },
      onError: (error: any) => {
        // Check if the error response has a specific message
        const errorMessage =
          error?.response?.message ||
          "Failed to add reservation. Please try again.";

        // Hide the detailed error message and only show the toast
        toast.error(translate("ReservationAddFailed"));
        //setClicked(false);
      },
    });

  const { data: reservationConfig } =
    api.reservation.reservationConfig.useQuery(
      { storeID: reservation?.ortStoreId ?? "" },
      {
        enabled: !!reservation?.ortStoreId,
      },
    );

  const storeReservationConfig = reservationConfig?.reservationConfig;

  const convertMillisecondsToMinutes = (milliseconds: number) => {
    // Convert to total minutes (ignore hours)
    const totalMinutes = Math.floor(milliseconds / (1000 * 60));

    return totalMinutes;
  };

  const handleConfirm = () => {
    const errors = {
      name: false,
      phoneNumber: false,
      email: false,
    };
    let errorCount = 0;

    // Name validation
    if (!reservation?.ortCustomerName?.trim()) {
      errors.name = true;
      errorCount++;
    }

    // Phone validation
    if (!reservation?.ortCustomerContact) {
      errors.phoneNumber = true;
      errorCount++;
    } else {
      try {
        const phoneNo = parsePhoneNumber(`+${reservation.ortCustomerContact}`);
        if (
          !isValidPhoneNumber(reservation.ortCustomerContact, phoneNo?.country)
        ) {
          errors.phoneNumber = true;
          errorCount++;
        }
      } catch (error) {
        errors.phoneNumber = true;
        errorCount++;
      }
    }

    // Email validation
    if (
      !reservation?.ortCustomerEmail ||
      !isValidEmail(reservation.ortCustomerEmail)
    ) {
      errors.email = true;
      errorCount++;
    }

    setValidationErrors(errors);

    // Show single toast for multiple errors
    if (errorCount > 1) {
      toast.error(translate("PleaseFillDetails"));
      return;
    } else if (errorCount === 1) {
      // Show specific error message for single error
      if (errors.name) {
        toast.error(translate("EnterName"));
      } else if (errors.phoneNumber) {
        toast.error(translate("ValidPhoneNumber"));
      } else if (errors.email) {
        toast.error(translate("ValidEmail"));
      }
      return;
    }

    // Additional validations
    if (!reservation?.ortStoreId) {
      toast.error(translate("OutletRequired"));
      return;
    }

    if (!reservation.ortDate) {
      toast.error(translate("DateTimeRequired"));
      return;
    }

    // Time validation
    if (selectedReservationDateTime && reservationTime) {
      const currentTime = new Date();

      const differentTime =
        selectedReservationDateTime.getTime() - currentTime.getTime();
      const formattedTimes = convertMillisecondsToMinutes(differentTime);

      // Check if the selected time is in an available slot
      const timeRange =
        storeReservationConfig?.storeReservationTimeSlot ?? "11:00-21:00";

      try {
        if (typeof timeRange === "string" && timeRange.includes("{")) {
          const timeData = JSON.parse(timeRange);

          // Get day name and normalize it
          const dayName = selectedReservationDateTime
            .toLocaleDateString("en-US", { weekday: "long" })
            .trim();
          const normalizedDayName =
            dayName.charAt(0).toUpperCase() + dayName.slice(1).toLowerCase();

          if (
            !timeData[normalizedDayName] ||
            !Array.isArray(timeData[normalizedDayName])
          ) {
            toast.error(translate("SelectedReservationUnavailable"));
            return;
          }

          // Get all available slots for the selected day with proper type predicate
          const availableTimeRanges = timeData[normalizedDayName]
            .filter(
              (slot): slot is [string, string] =>
                Array.isArray(slot) &&
                slot.length >= 2 &&
                typeof slot[0] === "string" &&
                typeof slot[1] === "string" &&
                slot[1] === "Y",
            )
            .map((slot) => slot[0]);

          if (availableTimeRanges.length === 0) {
            toast.error(translate("SelectedReservationUnavailable"));
            return;
          }

          // Check if the selected time falls within any available slot
          let isAvailableSlot = false;

          for (const timeRangeStr of availableTimeRanges) {
            const [startTime, endTime] = timeRangeStr.split("-");
            const [startHours, startMinutes] = startTime.split(":").map(Number);
            const [endHours, endMinutes] = endTime.split(":").map(Number);

            // Create date objects for start and end times for easier comparison
            const startTimeDate = new Date(selectedReservationDateTime);
            startTimeDate.setHours(startHours, startMinutes, 0, 0);

            const endTimeDate = new Date(selectedReservationDateTime);
            endTimeDate.setHours(endHours, endMinutes, 0, 0);

            // Check if selected time is within this slot
            if (
              selectedReservationDateTime >= startTimeDate &&
              selectedReservationDateTime <= endTimeDate
            ) {
              isAvailableSlot = true;
              break;
            }
          }

          if (!isAvailableSlot) {
            toast.error(translate("SelectedReservationUnavailable"));
            return;
          }
        }
      } catch (error) {
        console.error("handleConfirm - Error checking available slots:", error);
      }

      const [startTime] = reservationTime.split("-");

      // Get the grace period from the reservation config
      const storePickupEstimatedTime =
        parseInt(storeReservationConfig?.storeReservationFirstInterval, 10) *
        60;

      // Check if this is a same-day reservation
      const isSameDayReservation =
        selectedReservationDateTime.getFullYear() ===
          currentTime.getFullYear() &&
        selectedReservationDateTime.getMonth() === currentTime.getMonth() &&
        selectedReservationDateTime.getDate() === currentTime.getDate();

      // Only apply the minimum time check for same-day reservations
      if (isSameDayReservation) {
        if (formattedTimes < storePickupEstimatedTime / 60) {
          toast.error(translate("SelectedReservationUnavailable"));
          return;
        }
      }
    }

    // Format the date with proper type assertions
    try {
      // Ensure dateTimeString is a valid string
      const dateTimeString = selectedReservationDateTime?.toString() || "";

      if (!dateTimeString) {
        toast.error(translate("DateTimeRequired"));
        return;
      }

      const formattedDate = format(dateTimeString, "yyyy-MM-dd");
      const formattedTime = format(dateTimeString, "HH:mm:ss");

      // Submit the reservation
      if (reservation) {
        changeReservation({
          storeID: reservation.ortStoreId ?? "",
          storeBrand: reservation.storeBrand ?? "",
          custName: reservation.ortCustomerName,
          custPhone: reservation.ortCustomerContact.replace(/\D/g, ""),
          custEmail: reservation.ortCustomerEmail,
          custId: reservation.ortCustId || "",
          paxDetails: {
            adultPax: reservation.paxDetails.adultPax,
            childrenPax: reservation.paxDetails.childrenPax,
          },
          reservedDate: formattedDate,
          reservedTime: formattedTime,
          remarks: reservation.ortRemark,
          reservedSessionID: reservation.ortSessionId,
        });
      } else {
        console.error(
          "handleConfirm - Reservation object is null or undefined",
        );
      }
    } catch (error) {
      console.error(
        "handleConfirm - Error formatting date or submitting reservation:",
        error,
      );
    }
  };

  return (
    <div className="bg-white p-5 space-y-[20px] text-primary text-base font-bold leading-[20px]">
      <h2 className="font-semibold text-lg">Reservation Details</h2>
      <div>
        <Label htmlFor="name">Name</Label>

        <Input
          id="name"
          value={reservation?.ortCustomerName ?? ""}
          onChange={(e) => {
            if (!reservation) return;
            setReservation({
              ...reservation,
              ortCustomerName: e.target.value,
            });
            if (validationErrors.name) {
              setValidationErrors({
                ...validationErrors,
                name: false,
              });
            }
          }}
          placeholder="Name of Reservation"
          className={`bg-gray-100 placeholder:text-gray-300 rounded-2xl mt-2 h-[50px] ${
            validationErrors.name
              ? "border-red-500 focus:border-red-500"
              : "border-none"
          }`}
        />
      </div>
      <div>
        <Label htmlFor="phone">Contact Number</Label>
        <InputPhone
          id="phone"
          value={reservation?.ortCustomerContact ?? ""}
          onChange={(e) => {
            if (!reservation) return;
            setReservation({
              ...reservation,
              ortCustomerContact: e,
            });
            if (validationErrors.phoneNumber) {
              setValidationErrors({
                ...validationErrors,
                phoneNumber: false,
              });
            }
          }}
          placeholder="Your phone number"
          defaultCountry="MY"
          className={`bg-transparent mt-2 gap-2 ${
            validationErrors.phoneNumber
              ? "border-red-500 focus:border-red-500"
              : ""
          }`}
          international={false}
        />
      </div>
      <div>
        <Label htmlFor="email">Email</Label>
        <Input
          id="email"
          type="email"
          value={reservation?.ortCustomerEmail ?? ""}
          onChange={(e) => {
            if (!reservation) return;
            setReservation({
              ...reservation,
              ortCustomerEmail: e.target.value,
            });
            if (validationErrors.email) {
              setValidationErrors({
                ...validationErrors,
                email: false,
              });
            }
          }}
          placeholder="Reservation confirmation by email"
          className={`bg-gray-100 placeholder:text-gray-300 rounded-2xl mt-2 h-[50px] ${
            validationErrors.email
              ? "border-red-500 focus:border-red-500"
              : "border-none"
          }`}
        />
      </div>
      <div className="space-y-[20px]">
        <h3 className="font-bold text-primary mt-10">No. of Pax</h3>
        <div className="space-y-[30px]">
          <PaxCounter
            title="Adult"
            subtitle="Ages 13 or above"
            count={reservation?.paxDetails?.adultPax ?? 1}
            setCount={(count) => {
              if (!reservation) return;

              // Ensure total (adults + children) does not exceed 100
              if (
                count + (reservation.paxDetails?.childrenPax ?? 0) <=
                storeReservationConfig?.storeReservationCapacity
              ) {
                setReservation({
                  ...reservation,
                  paxDetails: {
                    ...reservation.paxDetails,
                    adultPax: count,
                  },
                });
              }
            }}
            min={1}
            max={100 - (reservation?.paxDetails?.childrenPax ?? 0)} // Adjust max based on children count
          />

          <PaxCounter
            title="Children"
            subtitle="Ages Under 2-12"
            count={reservation?.paxDetails?.childrenPax ?? 0}
            setCount={(count) => {
              if (!reservation) return;

              // Ensure total (adults + children) does not exceed 100
              if ((reservation.paxDetails?.adultPax ?? 1) + count <= 100) {
                setReservation({
                  ...reservation,
                  paxDetails: {
                    ...reservation.paxDetails,
                    childrenPax: count,
                  },
                });
              }
            }}
            min={0}
            max={100 - (reservation?.paxDetails?.adultPax ?? 1)} // Adjust max based on adult count
          />
        </div>
      </div>
      <div>
        <div className="flex items-baseline mt-5">
          <Label
            htmlFor="remarks"
            className="text-primary font-semibold text-base mb-2"
          >
            Additional Remarks
          </Label>
          <span>&nbsp;</span>
          <span className=" text-primary italic text-xs font-normal">
            (Optional)
          </span>
        </div>
        <textarea
          id="note"
          rows={4}
          value={reservation?.ortRemark ?? ""}
          placeholder="Add your request. Subject to restaurant's discretion"
          className="mt-1 block w-full p-2.5 border border-gray-300 rounded-2xl focus:border-transparent focus:transparent sm:text-sm text-primary focus:text-primary placeholder:text-gray-300 font-normal text-base"
          onChange={(e) => {
            if (!reservation) return;
            setReservation({
              ...reservation,
              ortRemark: e.target.value,
            });
          }}
        ></textarea>
      </div>
      <div className="space-y-3">
        <Button
          variant={"default"}
          className="w-full py-3 rounded-full font-medium"
          onClick={() => handleConfirm()}
        >
          Confirm
        </Button>

        <Button
          variant={"destructive"}
          className="w-full py-3 rounded-full font-medium"
          onClick={() => {
            if (reservation) {
              router.push(
                "/home/reservation/cancel_booking?sessionId=" +
                  reservation.ortSessionId,
              );
            } else {
              console.error("Reservation details are missing.");
            }
          }}
        >
          Cancel Reservation
        </Button>
      </div>
    </div>
  );
};

// PaxCounter Component
interface PaxCounterProps {
  title: string;
  subtitle: string;
  count: number;
  setCount: (value: number) => void;
  min: number;
  max: number;
}

const PaxCounter = ({
  title,
  subtitle,
  count,
  setCount,
  min,
  max,
}: PaxCounterProps) => (
  <div className="flex justify-between items-center">
    <div>
      <h4 className="text-primary mb-1 text-lg font-bold">{title}</h4>
      <p className="text-primary italic font-normal text-sm">{subtitle}</p>
    </div>
    <div className="flex items-center gap-4">
      <Button
        variant={"secondary"}
        className="w-8 h-9 rounded-full border-2 border-gray-200 flex items-center justify-center"
        onClick={() => setCount(Math.max(min, count - 1))}
      >
        <Minus className="w-4 h-4" />
      </Button>
      <span className="w-4 text-center">{count}</span>
      <Button
        variant={"secondary"}
        className="w-8 h-9 rounded-full border-2 border-gray-200 flex items-center justify-center"
        onClick={() => setCount(count + 1)}
      >
        <Plus className="w-4 h-4" />
      </Button>
    </div>
  </div>
);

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
  storeBrand: string;
};
// Main Component
export default function Page() {
  const searchParams = useSearchParams();
  const {
    selectedReservationOutlet,
    selectedReservationDateTime,
    setSelectedReservationDateTime,
  } = useAppContext();

  const [adults, setAdults] = useState(1);
  const [children, setChildren] = useState(0);
  const [phoneNumber, setPhoneNumber] = useState("");
  const [email, setEmail] = useState("");
  const [name, setName] = useState("");
  const [remarks, setRemarks] = useState("");

  const sessionId = searchParams.get("sessionId") ?? "";
  const { data, isLoading } = api.reservation.getReservation.useQuery({
    sessionID: sessionId,
  });

  const [reservation, setReservation] = useState<ReservationType>();
  const [showDateTimeSelectionSheet, setShowDateTimeSelectionSheet] =
    useState(false);

  const [clicked, setClicked] = useState(false);

  const { data: reservationConfig } =
    api.reservation.reservationConfig.useQuery(
      { storeID: selectedReservationOutlet.id ?? "" },
      {
        enabled: !!selectedReservationOutlet.id,
      },
    );

  const storeReservationConfig = reservationConfig?.reservationConfig;
  //console.log("reservation", reservation)
  useEffect(() => {
    if (data?.reservations) {
      setReservation(data.reservations[0]);
    }
  }, [data]);

  useEffect(() => {
    return () => {
      setSelectedReservationDateTime(null);
    };
  }, [setSelectedReservationDateTime]);
  const formatDateTime = (date: Date | null) => {
    if (!date) return "Select date & time";

    return format(date, "EEE, do MMM | hh:mm a");
    // This will format like "Sat, 22nd Jun | 11:00 am"
  };
  // Date & Time Formatting
  const reservedDate = reservation?.ortDate
    ? format(new Date(reservation.ortDate), "EEE, do MMM")
    : "";
  const reservedTime = new Date(reservation?.ortDate ?? "").toLocaleTimeString(
    [],
    {
      hour: "2-digit",
      minute: "2-digit",
    },
  );
  return (
    <div className="mx-auto w-full max-w-md bg-white min-h-screen relative text-primary tracking-[0.5px]">
      <NavbarHeader backUrl="/home/reservation" title="Modify Reservation" />
      <div className="flex flex-col bg-gray-100 gap-2.5">
        <Location reservation={reservation} setReservation={setReservation} />
        <div
          className="flex flex-row justify-between items-center bg-white py-4 px-6"
          onClick={() => {
            setShowDateTimeSelectionSheet(true);
          }}
        >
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
              className="text-tertiary-foreground font-semibold"
              style={{ wordSpacing: "0.2em" }}
            >
              {/* {reservedDate}
              {" | "}
              {reservedTime} */}
              {formatDateTime(selectedReservationDateTime) || reservation?.ortDate}
            </div>
          </div>

          <div className="p-2">
            <ChevronRight className="w-6 h-6 text-primary hover:text-tertiary-foreground" />
          </div>
        </div>
        <ReservationDetails
          reservation={reservation}
          setReservation={setReservation}
        />
      </div>
      <SelectDateTimeSheet
        open={showDateTimeSelectionSheet}
        onClose={() => setShowDateTimeSelectionSheet(false)}
        reservationConfig={storeReservationConfig}
      />
    </div>
  );
}

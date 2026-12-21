//ai team dev detail page 6-1-2025
"use client";
import { useState, useEffect } from "react";
import { ChevronRight, Minus, Plus } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useRouter, useSearchParams } from "next/navigation";
import { InputPhone } from "@/components/ui/input-phone";
import { useAppContext } from "@/app/context/AppContext";
import { format } from "date-fns";
import { api } from "@/trpc/react";
import { toast } from "sonner";
import { v4 as uuidv4 } from "uuid";
import { SelectDateTimeSheet } from "../date_time_selection/SelectDateTimeSheet";
import { SelectReservationOutletSheet } from "../outlet/SelectReservationOutletSheet";
import { isValidPhoneNumber } from "react-phone-number-input";
import { parsePhoneNumber } from "react-phone-number-input";
import { isValidEmail } from "@/app/utils/email";
import Cookies from "js-cookie";
import { NavbarHeader } from "@/components/layout/NavbarHeader";
import { convertTo12HourFormat } from "@/app/utils/convert_12_hour_format";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

// Location Component
const Location = () => {
  const { selectedReservationOutlet } = useAppContext();
  const [showReservationOutletSheet, setShowReservationOutletSheet] =
    useState(false);
  const { translate } = useTranslation();
  const sp = useSearchParams();

  // Construct outletInfo from URL params
  const outletInfo = {
    id: sp.get("id"),
    name: sp.get("name"),
    address: sp.get("address"),
    hours: sp.get("hours"),
    isOpen: sp.get("isOpen") === "true",
    distance: sp.get("distance"),
  };

  const hasUrlOutlet = !!outletInfo?.name;
  const hasSelectedOutlet = !!selectedReservationOutlet?.name;

  // Track last selected source: "url", "context", or null
  const [lastSelectedSource, setLastSelectedSource] = useState<
    "url" | "context" | null
  >(null);

  useEffect(() => {
    if (hasSelectedOutlet) {
      setLastSelectedSource("context");
    }
  }, [selectedReservationOutlet]);

  useEffect(() => {
    if (hasUrlOutlet) {
      setLastSelectedSource("url");
    }
  }, [sp]); // sp will change if URL changes

  useEffect(() => {
    console.log("lastSelectedSource:", lastSelectedSource);
  }, [lastSelectedSource]);

  // Choose based on lastSelectedSource
  const outletData =
    lastSelectedSource === "url"
      ? outletInfo
      : lastSelectedSource === "context"
        ? selectedReservationOutlet
        : null;

  if (!outletData) {
    return <div>{translate("NoOutletSelected")}</div>;
  }

  return (
    <div className="flex flex-row bg-white py-4 px-6">
      <div className="flex flex-col">
        <div className="flex bg-transparent overflow-hidden gap-2 mt-2">
          <img src="/images/MenuLocation.png" alt="" className="w-13 h-6" />
          <p className="font-semibold text-primary text-lg">
            {translate("ReservationOutlet")}
          </p>
        </div>
        <p
          className="text-tertiary-foreground font-semibold"
          style={{ wordSpacing: "0.2em" }}
        >
          {outletData.name}
        </p>
        <p className="text-tertiary-foreground">
          {outletData.distance}
          {outletData.distance == "" ? " " : " | "}
          {convertTo12HourFormat(outletData.hours ?? "")}
          {outletData.isOpen ? (
            <span className="text-tertiary-foreground border b-[1px] border-tertiary-foreground px-2 bg-tertiary-foreground/10 rounded text-xs font-semibold ml-[10px]">
              Open
            </span>
          ) : (
            <span className="text-red-100 border b-[1px] border-red-800 px-2 bg-red-800 rounded text-xs font-semibold ml-[10px]">
              Close
            </span>
          )}
        </p>
        <div className="flex flex-row">
          <p className="text-primary font-normal text-sm">
            {outletData.address}
          </p>
        </div>
      </div>
      <div
        className="flex items-center justify-center p-2 ml-2"
        onClick={() => {
          setShowReservationOutletSheet(true);
        }}
      >
        <ChevronRight className="w-6 h-6 text-primary" />
      </div>

      <SelectReservationOutletSheet
        open={showReservationOutletSheet}
        onClose={() => setShowReservationOutletSheet(false)}
      />
    </div>
  );
};

// ReservationDetails Component
const ReservationDetails = () => {
  const router = useRouter();
  const [adults, setAdults] = useState(1);
  const [children, setChildren] = useState(0);
  const [phoneNumber, setPhoneNumber] = useState("");
  const [email, setEmail] = useState("");
  const [name, setName] = useState("");
  const [remarks, setRemarks] = useState("");
  const {
    selectedReservationOutlet,
    selectedReservationDateTime,
    setSelectedReservationDateTime,
  } = useAppContext();
  const [clicked, setClicked] = useState(false);
  const account = Cookies.get("accountId");
  const [sessionId, setSessionId] = useState("");
  const { translate } = useTranslation();
  const sp = useSearchParams();
  const outletInfo = {
    id: sp.get("id"),
    name: sp.get("name"),
    address: sp.get("address"),
    hours: sp.get("hours"),
    isOpen: sp.get("isOpen") === "true",
    distance: sp.get("distance"),
  };
  const hasUrlOutlet = !!outletInfo?.name;
  const hasSelectedOutlet = !!selectedReservationOutlet?.name;

  // Track last selected source: "url", "context", or null
  const [lastSelectedSource, setLastSelectedSource] = useState<
    "url" | "context" | null
  >(null);

  useEffect(() => {
    if (hasSelectedOutlet) {
      setLastSelectedSource("context");
    }
  }, [selectedReservationOutlet]);

  useEffect(() => {
    if (hasUrlOutlet) {
      setLastSelectedSource("url");
    }
  }, [sp]); // sp will change if URL changes

  useEffect(() => {
    console.log("lastSelectedSource:", lastSelectedSource);
  }, [lastSelectedSource]);

  // Choose based on lastSelectedSource
  const outletData =
    lastSelectedSource === "url"
      ? outletInfo
      : lastSelectedSource === "context"
        ? selectedReservationOutlet
        : null;

  console.log("outlet add reserve: ", outletData?.name);

  const [validationErrors, setValidationErrors] = useState({
    name: false,
    phoneNumber: false,
    email: false,
  });

  const [touched, setTouched] = useState({
    name: false,
    phoneNumber: false,
    email: false,
  });

  const { reservationTime } = useAppContext();

  const { mutate: addReservation } = api.reservation.addReservation.useMutation(
    {
      onSuccess: (response) => {
        const sessionId = response.data.reservedSessionID;
        //console.log("Session Id", response.data.reservedSessionID);
        setSessionId(sessionId);
        if (accountData?.account.accName && accountData?.account.acc_email) {
          toast.success("Reservation added successfully");
          setClicked(false);
          router.push(
            `/home/reservation/booking_confirmed?sessionId=${sessionId}&name=${name}&phone=${phoneNumber}&email=${email}&remarks=${remarks}&adults=${adults}&children=${children}`,
          );
        } else {
          handleSaveEmailName();
        }
      },
      onError: (error: any) => {
        const errorMessage =
          error?.response?.message ||
          "Failed to add reservation. Please try again.";
        toast.error(errorMessage);
        setClicked(false);
      },
    },
  );
  useEffect(() => {
    return () => {
      setSelectedReservationDateTime(null);
    };
  }, [setSelectedReservationDateTime]);

  // const { mutate: confirmReservation } =
  //   api.reservation.confirmReservation.useMutation({
  //     onSuccess: () => {
  //       //console.log("Session Id", response.data.reservedSessionID);
  //       toast.success("Reservation confirm successfully");
  //       setClicked(false);

  //       router.push(
  //         `/home/reservation/booking_confirmed?sessionId=${sessionId}&name=${name}&phone=${phoneNumber}&email=${email}&remarks=${remarks}&adults=${adults}&children=${children}`,
  //       );
  //     },
  //     onError: (error: any) => {
  //       const errorMessage =
  //         error?.response?.message ||
  //         "Failed to confirm reservation. Please try again.";
  //       toast.error(errorMessage);
  //       setClicked(false);
  //     },
  //   });

  // Fetch loyalty account data only if account is not null
  const { data: accountData } = api.loyalty.getLoyaltyAcc.useQuery(
    { accID: account ?? "", brandId: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
    {
      // Only enable the query when account is not null
      enabled: !!account,
    },
  );

  const { data: reservationConfig } =
    api.reservation.reservationConfig.useQuery(
      { storeID: outletData?.id ?? "" },
      {
        enabled: !!outletData?.id,
      },
    );

  const storeReservationConfig = reservationConfig?.reservationConfig;

  const { mutate: updateLoyaltyAcc } = api.loyalty.editLoyaltyAcc.useMutation({
    onSuccess: () => {
      toast.success("Reservation added successfully");
      setClicked(false);
      router.push(
        `/home/reservation/booking_confirmed?sessionId=${sessionId}&name=${name}&phone=${phoneNumber}&email=${email}&remarks=${remarks}&adults=${adults}&children=${children}`,
      );
    },
    onError: (error) => {
      toast.error(
        "Failed to update name and email for profile. Please try again.",
      );
      setClicked(true);
    },
  });

  const handleSaveEmailName = () => {
    const processedAddresses =
      accountData?.account.acc_Addresses?.map((addr: Address) => ({
        addressID: addr.addressID ?? "NaN",
        address: addr.address ?? "",
        addressName: addr.addressName ?? "",
        postcode: addr.postcode ?? "",
        lat: addr.lat ?? 0,
        lon: addr.lon ?? 0,
        person: addr.person ?? "",
        phone: addr.phone ?? "",
        addressUnitBlock: addr.addressUnitBlock ?? "",
        countryCode: addr.countryCode ?? "MY",
        defaul_address: addr.defaul_address ?? false,
      })) ?? [];

    const updatedData = {
      accID: accountData?.account.accID ?? "",
      accPhone: accountData?.account.accPhone ?? "",
      accName: name ?? "",
      accTier: accountData?.account.accTier ?? "0",
      acc_Addresses: processedAddresses ?? "",
      acc_wallet: [], // Explicitly empty
      acc_gender: accountData?.account.acc_gender ?? "",
      acc_image: accountData?.account.acc_image ?? "",
      acc_email: email ?? "",
      acc_dob: accountData?.account.acc_dob ?? "",
      acc_value: [], // Explicitly empty
      accLastLogin: accountData?.account.accLastLogin ?? "",
      emailVerified: accountData?.account.emailVerified ?? false,
      accCountry: accountData?.account.accCountry ?? "",
      isComplete: accountData?.account.isComplete ?? false,
      acc_refcode: accountData?.account.acc_refcode ?? "",
      createdAt: accountData?.account.createdAt ?? "",
      updatedAt: new Date().toISOString() ?? "",
      storeBrand: accountData?.account.storeBrand ?? "",
      tierHistory: [], // Explicitly empty
      verified: accountData?.account.verified ?? false,
      consentYN: accountData?.account.consentYN ?? false,
      orderCount: accountData?.account.orderCount ?? 0,
      referralHistory: accountData?.account.referralHistory ?? [],
      accountStatus: accountData?.account.accountStatus ?? "",
      lastOrderDateTime: new Date(accountData?.account.lastOrderDateTime ?? new Date()),
      orderHistory: accountData?.account.orderHistory ?? [],
      firstOutlet: accountData?.account.firstOutlet ?? "",
      lastOutlet: accountData?.account.lastOutlet ?? "",
      segmentId: accountData?.account.segmentId ?? "",
      accIdForQr: accountData?.account.accIdForQr ?? "",
      referralStatus: accountData?.account.referralStatus ?? "",
      displayName: accountData?.account.displayName ?? "",
      isNewMember: accountData?.account.isNewMember ?? false,
    };
    updateLoyaltyAcc(updatedData);
  };

  useEffect(() => {
    if (accountData?.account.accName) {
      setName(accountData?.account.accName);
    }

    if (accountData?.account.accPhone) {
      setPhoneNumber(accountData.account.accPhone);
    }

    if (accountData?.account.acc_email) {
      setEmail(accountData?.account.acc_email);
    }
  }, [accountData]);

  const validateField = (field: string, value: string) => {
    switch (field) {
      case "name":
        return value.trim() !== "";
      case "phoneNumber":
        if (!value) return false;
        const phoneNo = parsePhoneNumber(`+${value}`);
        return isValidPhoneNumber(value, phoneNo?.country);
      case "email":
        return isValidEmail(value);
      default:
        return true;
    }
  };

  const handleFieldBlur = (field: string, value: string) => {
    setTouched((prev) => ({
      ...prev,
      [field]: true,
    }));

    if (touched[field as keyof typeof touched]) {
      setValidationErrors((prev) => ({
        ...prev,
        [field]: !validateField(field, value),
      }));
    }
  };

  const handleFieldChange = (field: string, value: string) => {
    switch (field) {
      case "name":
        setName(value);
        break;
      case "phoneNumber":
        setPhoneNumber(value);
        break;
      case "email":
        setEmail(value);
        break;
    }

    if (validationErrors[field as keyof typeof validationErrors]) {
      setValidationErrors((prev) => ({
        ...prev,
        [field]: false,
      }));
    }
  };

  const convertMillisecondsToMinutes = (milliseconds: number) => {
    // Convert to total minutes (ignore hours)
    const totalMinutes = Math.floor(milliseconds / (1000 * 60));

    return totalMinutes;
  };

  const handleSave = () => {
    const errors = {
      name: false,
      phoneNumber: false,
      email: false,
    };
    let invalidFieldCount = 0;

    // Count invalid fields
    if (!name.trim()) {
      errors.name = true;
      invalidFieldCount++;
    }

    if (!phoneNumber) {
      errors.phoneNumber = true;
      invalidFieldCount++;
    } else {
      const phoneNo = parsePhoneNumber(`+${phoneNumber}`);
      if (!isValidPhoneNumber(phoneNumber, phoneNo?.country)) {
        errors.phoneNumber = true;
        invalidFieldCount++;
      }
    }

    if (!email || !isValidEmail(email)) {
      errors.email = true;
      invalidFieldCount++;
    }

    setValidationErrors(errors);

    // Show generic message if multiple fields are invalid
    if (invalidFieldCount > 1) {
      toast.error(translate("PleaseFillDetails"));
      return;
    } else if (errors.name) {
      toast.error(translate("EnterName"));
      return;
    } else if (errors.phoneNumber) {
      toast.error(translate("ValidPhoneNumber"));
      return;
    } else if (errors.email) {
      toast.error(translate("ValidEmail"));
      return;
    }

    if (!outletData?.id) {
      toast.error(translate("OutletRequired"));
      return;
    }

    if (!selectedReservationDateTime) {
      toast.error(translate("DateTimeRequired"));
      return;
    }

    // Validate the selected time against available time slots
    if (selectedReservationDateTime && reservationTime) {
      const currentTime = new Date();

      // Calculate time difference in minutes
      const differentTime =
        selectedReservationDateTime.getTime() - currentTime.getTime();
      const formattedTime = convertMillisecondsToMinutes(differentTime);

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

          // Get all available slots for the selected day
          const availableTimeRanges: string[] = timeData[normalizedDayName]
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
        console.error("handleSave - Error checking available slots:", error);
      }

      // Check if the time difference meets the minimum requirement
      const [startTime] = reservationTime.split("-");
      const storePickupEstimatedTime = parseInt(
        storeReservationConfig?.storeReservationFirstInterval,
        10,
      );

      // Check if this is a same-day reservation
      const isSameDayReservation =
        selectedReservationDateTime.getFullYear() ===
          currentTime.getFullYear() &&
        selectedReservationDateTime.getMonth() === currentTime.getMonth() &&
        selectedReservationDateTime.getDate() === currentTime.getDate();

      // Only apply the minimum time check for same-day reservations
      if (isSameDayReservation) {
        if (formattedTime < storePickupEstimatedTime) {
          toast.error(translate("SelectedReservationUnavailable"));
          return;
        }
      }
    }

    //    const {
    //   data: ReservationListData,
    // } = api.reservation.getReservationList.useQuery({
    //   // customerID: account || "",
    //   customerID: account ?? "",
    // });

    // If all validations pass, proceed with the reservation
    const formattedDate = format(selectedReservationDateTime, "yyyy-MM-dd");
    const formattedTime = format(selectedReservationDateTime, "HH:mm");

    setClicked(true);
    addReservation({
      storeID: outletData?.id,
      storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "",
      custName: name,
      custPhone: phoneNumber.replace(/\D/g, ""),
      custEmail: email,
      custId: account ?? "",
      paxDetails: {
        adultPax: adults,
        childrenPax: children,
      },
      reservedDate: formattedDate,
      reservedTime: formattedTime,
      remarks: remarks,
    });
    console.log(
      "outlet & datetime: ",
      outletData?.id,
      formattedDate,
      formattedTime,
    );
    console.log("store brand: ", process.env.NEXT_PUBLIC_BRAND_ID);
  };

  return (
    <div className="bg-white p-5 space-y-[20px] text-primary text-base font-bold leading-[20px]">
      <h2 className="font-semibold text-lg">
        {translate("ReservationDetails")}
      </h2>
      <div>
        <Label htmlFor="name">{translate("Name")}</Label>
        <Input
          value={name}
          // onChange={(e) => setName(e.target.value)}
          onChange={(e) => handleFieldChange("name", e.target.value)}
          onBlur={(e) => handleFieldBlur("name", e.target.value)}
          placeholder="Name of Reservation"
          className={`bg-gray-100 placeholder:text-gray-300 rounded-2xl mt-2 h-[55px] ${
            validationErrors.name
              ? "border-red-500 focus:border-red-500"
              : "border-none"
          }`}
        />
        {accountData?.account.accName === "" && (
          <div className="text-xs text-gray-400 mt-1 text-left w-[350px]">
            * {translate("DefaultNameSaved")}
          </div>
        )}
      </div>
      <div>
        <Label htmlFor="phone">{translate("PhoneNumber")}</Label>
        <InputPhone
          value={phoneNumber || ""}
          onChange={setPhoneNumber}
          placeholder="Your phone number"
          defaultCountry="MY"
          className={`bg-transparent mt-2 gap-2 ${
            validationErrors.phoneNumber
              ? "border-red-500 focus:border-red-500"
              : "border-none"
          }`}
          international={false}
        />
      </div>
      <div>
        <Label htmlFor="email">{translate("Email")}</Label>
        <Input
          value={email}
          onChange={(e) => handleFieldChange("email", e.target.value)}
          onBlur={(e) => handleFieldBlur("email", e.target.value)}
          placeholder="Reservation confirmation by email"
          className={`bg-gray-100 placeholder:text-gray-300 rounded-2xl mt-2 h-[55px] ${
            validationErrors.email
              ? "border-red-500 focus:border-red-500"
              : "border-none"
          }`}
        />
        {accountData?.account.acc_email === "" && (
          <div className="text-xs text-gray-400 mt-1 text-left w-[350px]">
            * {translate("DefaultEmailSaved")}
          </div>
        )}
      </div>
      <div className="space-y-[20px]">
        <h3 className="font-bold text-primary mt-10">{translate("NoOfPax")}</h3>
        <div className="space-y-[30px]">
          <PaxCounter
            title={translate("Adult")}
            subtitle={translate("Ages13orAbove")}
            count={adults}
            setCount={(newAdultCount) => {
              if (
                newAdultCount + children <=
                storeReservationConfig?.storeReservationCapacity
              ) {
                setAdults(newAdultCount);
              }
            }}
            min={1}
            max={storeReservationConfig?.storeReservationCapacity - children} // Adjusted max limit based on children count
          />
          <PaxCounter
            title={translate("Child")}
            subtitle={translate("AgeBelow13")}
            count={children}
            setCount={(newChildrenCount) => {
              if (
                adults + newChildrenCount <=
                storeReservationConfig?.storeReservationCapacity
              ) {
                setChildren(newChildrenCount);
              }
            }}
            min={0}
            max={storeReservationConfig?.storeReservationCapacity - adults} // Adjusted max limit based on adult count
          />
        </div>
      </div>
      <div>
        <div className="flex items-baseline mt-5">
          <Label
            htmlFor="remarks"
            className="text-primary font-semibold text-base mb-2"
          >
            {translate("AdditionalRemarks")}
          </Label>
          <span>&nbsp;</span>
          <span className=" text-primary italic text-xs font-normal">
            ({translate("Optional")})
          </span>
        </div>
        <textarea
          id="remarks"
          rows={4}
          value={remarks}
          onChange={(e) => setRemarks(e.target.value)}
          placeholder="Add your request. Subject to restaurant's discretion"
          className="mt-1 block w-full p-2.5 border border-gray-300 rounded-2xl focus:border-transparent focus:transparent sm:text-sm text-primary focus:text-primary placeholder:text-gray-300 font-normal text-base"
        ></textarea>
      </div>
      <Button
        variant={"default"}
        className="w-full py-3 rounded-full font-medium border"
        onClick={() => {
          if (!clicked) {
            handleSave();
          }
        }}
        disabled={clicked}
      >
        {translate("Confirm")}
      </Button>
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
        className="w-8 h-9 rounded-full border-2 border-blue-100 flex items-center justify-center"
        onClick={() => setCount(Math.max(min, count - 1))}
      >
        <Minus className="w-4 h-4" />
      </Button>
      <span className="w-4 text-center">{count}</span>
      <Button
        variant={"secondary"}
        className="w-8 h-9 rounded-full border-2 border-blue-100 flex items-center justify-center"
        onClick={() => setCount(count + 1)}
        disabled={count === max}
      >
        <Plus className="w-4 h-4" />
      </Button>
    </div>
  </div>
);

// Main Component
export default function ReservationPage() {
  const router = useRouter();
  const { selectedReservationDateTime, selectedReservationOutlet } =
    useAppContext();
  const [showDateTimeSelectionSheet, setShowDateTimeSelectionSheet] =
    useState(false);
  const { translate } = useTranslation();

  const { data: reservationConfig, isLoading } =
    api.reservation.reservationConfig.useQuery(
      { storeID: selectedReservationOutlet.id ?? "" },
      {
        enabled: !!selectedReservationOutlet.id,
      },
    );

  const storeReservationConfig = reservationConfig?.reservationConfig;
  const formatDateTime = (date: Date | null) => {
    if (!date) return "Select date & time";

    return format(date, "EEE, do MMM | hh:mm a");
    // This will format like "Sat, 22nd Jun | 11:00 am"
  };

  return (
    <div className="mx-auto w-full max-w-md bg-white min-h-screen relative text-primary tracking-[0.5px]">
      <div className="font-secondary text-xl font-bold">
        <NavbarHeader backUrl="/home/reservation" title="Reservation" />
      </div>
      <div className="flex flex-col bg-gray-100 gap-2.5">
        <Location />
        <div
          className="flex flex-row cursor-pointer justify-between items-center bg-white py-4 px-6"
          onClick={() => setShowDateTimeSelectionSheet(true)}
        >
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
              {formatDateTime(selectedReservationDateTime)}
            </div>
          </div>
          <div className="p-2">
            <ChevronRight className="w-6 h-6 text-primary" />
          </div>
        </div>
        <ReservationDetails />
        <SelectDateTimeSheet
          open={showDateTimeSelectionSheet}
          onClose={() => setShowDateTimeSelectionSheet(false)}
          reservationConfig={storeReservationConfig}
        />
      </div>
    </div>
  );
}

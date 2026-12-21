import React, { useRef, useEffect, useState, useCallback } from "react";
import { X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useAppContext } from "@/app/context/AppContext";
import { api } from "@/trpc/react";
import { addDays, addMinutes, format } from "date-fns";
import { extractAvailableTimeSlots, isDayAvailable } from "@/lib/timeSlotUtils";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

const ITEM_HEIGHT = 44;
const VISIBLE_ITEMS = 7;

interface Option {
  value: string;
  label: string;
}

interface ScrollPickerProps {
  options: Option[];
  value: string;
  onChange: (value: string) => void;
}

const ScrollPicker: React.FC<ScrollPickerProps> = ({
  options,
  value,
  onChange,
}) => {
  const containerRef = useRef<HTMLDivElement>(null);
  const wrapperRef = useRef<HTMLDivElement>(null);
  const isScrollingRef = useRef(false);
  const scrollTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  const [containerHeight, setContainerHeight] = useState(
    ITEM_HEIGHT * VISIBLE_ITEMS,
  );

  const [liveIndex, setLiveIndex] = useState(() =>
    Math.max(
      0,
      options.findIndex((o) => o.value === value),
    ),
  );

  useEffect(() => {
    const el = wrapperRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    if (rect.height > 0) setContainerHeight(rect.height);

    const ro = new ResizeObserver(([entry]) => {
      setContainerHeight(entry.contentRect.height);
    });
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  useEffect(() => {
    if (containerRef.current && !isScrollingRef.current) {
      const idx = options.findIndex((o) => o.value === value);
      if (idx !== -1) {
        containerRef.current.scrollTo({
          top: idx * ITEM_HEIGHT,
          behavior: "instant",
        });
        setLiveIndex(idx);
      }
    }
  }, [value, options, containerHeight]);

  useEffect(() => {
    return () => {
      if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);
    };
  }, []);

  const padding = (containerHeight - ITEM_HEIGHT) / 2;

  const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
    isScrollingRef.current = true;

    const idx = Math.round(e.currentTarget.scrollTop / ITEM_HEIGHT);
    const vi = Math.max(0, Math.min(idx, options.length - 1));
    setLiveIndex(vi);

    if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);
    scrollTimeoutRef.current = setTimeout(() => {
      isScrollingRef.current = false;
      const el = containerRef.current;
      if (!el) return;
      const settledIdx = Math.round(el.scrollTop / ITEM_HEIGHT);
      const settledVi = Math.max(0, Math.min(settledIdx, options.length - 1));
      setLiveIndex(settledVi);
      if (options[settledVi]?.value !== value) {
        onChange(options[settledVi].value);
      }
    }, 100);
  };

  return (
    <div
      ref={wrapperRef}
      className="relative h-full min-h-[200px] w-full overflow-hidden"
    >
      <div
        className="absolute left-0 right-0 rounded-xl pointer-events-none z-0 bg-tertiary/20"
        style={{
          height: ITEM_HEIGHT,
          top: "50%",
          transform: "translateY(-50%)",
        }}
      />
      <div className="absolute top-0 left-0 right-0 h-20 bg-gradient-to-b from-primary via-primary/90 to-transparent z-10 pointer-events-none" />
      <div className="absolute bottom-0 left-0 right-0 h-20 bg-gradient-to-t from-primary via-primary/90 to-transparent z-10 pointer-events-none" />
      <div
        ref={containerRef}
        onScroll={handleScroll}
        className="h-full w-full overflow-y-auto overflow-x-hidden scrollbar-hide snap-y snap-mandatory relative z-20"
        style={{ scrollBehavior: "auto" }}
      >
        <div style={{ height: padding }} />
        {options.map((option, index) => (
          <div
            key={option.value}
            onClick={() => {
              containerRef.current?.scrollTo({
                top: index * ITEM_HEIGHT,
                behavior: "smooth",
              });
              setLiveIndex(index);
              onChange(options[index].value);
            }}
            className={`flex items-center justify-center snap-center cursor-pointer transition-all duration-200 text-base sm:text-lg w-full ${
              liveIndex === index
                ? "text-primary-foreground font-bold scale-105 sm:scale-110"
                : "text-gray-400 scale-95"
            }`}
            style={{ height: ITEM_HEIGHT }}
          >
            {option.label}
          </div>
        ))}
        <div style={{ height: padding }} />
      </div>
    </div>
  );
};

/* ===================================================================
   OLD ScrollPicker — White bg with green highlight (keep for reference)
   =================================================================== */

// const ScrollPickerOld: React.FC<ScrollPickerProps> = ({ options, value, onChange }) => {
//   const containerRef = useRef<HTMLDivElement>(null);
//   const wrapperRef = useRef<HTMLDivElement>(null);
//   const isScrollingRef = useRef(false);
//   const scrollTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
//   const [containerHeight, setContainerHeight] = useState(ITEM_HEIGHT * VISIBLE_ITEMS);
//
//   useEffect(() => {
//     const el = wrapperRef.current;
//     if (!el) return;
//     const ro = new ResizeObserver(([entry]) => { setContainerHeight(entry.contentRect.height); });
//     ro.observe(el);
//     return () => ro.disconnect();
//   }, []);
//
//   useEffect(() => {
//     if (containerRef.current && !isScrollingRef.current) {
//       const index = options.findIndex((o) => o.value === value);
//       if (index !== -1) {
//         const targetTop = index * ITEM_HEIGHT;
//         if (Math.abs(containerRef.current.scrollTop - targetTop) > 1) {
//           containerRef.current.scrollTo({ top: targetTop, behavior: "instant" });
//         }
//       }
//     }
//   }, [value, options]);
//
//   const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
//     isScrollingRef.current = true;
//     if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);
//     const scrollTop = e.currentTarget.scrollTop;
//     const index = Math.round(scrollTop / ITEM_HEIGHT);
//     const validIndex = Math.max(0, Math.min(index, options.length - 1));
//     if (options[validIndex] && options[validIndex].value !== value) {
//       onChange(options[validIndex].value);
//     }
//     scrollTimeoutRef.current = setTimeout(() => { isScrollingRef.current = false; }, 100);
//   };
//
//   const handleClick = (index: number) => {
//     if (containerRef.current) {
//       containerRef.current.scrollTo({ top: index * ITEM_HEIGHT, behavior: "smooth" });
//       onChange(options[index].value);
//     }
//   };
//
//   const padding = (containerHeight - ITEM_HEIGHT) / 2;
//
//   return (
//     <div ref={wrapperRef} className="relative w-full h-full">
//       <div className="absolute left-0 right-0 bg-green-50 rounded-xl pointer-events-none z-0 border border-green-200" style={{ height: ITEM_HEIGHT, top: padding }} />
//       <div className="absolute top-0 left-0 right-0 h-20 bg-gradient-to-b from-white via-white/90 to-transparent z-10 pointer-events-none" />
//       <div className="absolute bottom-0 left-0 right-0 h-20 bg-gradient-to-t from-white via-white/90 to-transparent z-10 pointer-events-none" />
//       <div ref={containerRef} onScroll={handleScroll} className="h-full overflow-y-auto scrollbar-hide snap-y snap-mandatory relative z-20" style={{ scrollBehavior: "auto" }}>
//         <div style={{ height: padding }} />
//         {options.map((option, index) => (
//           <div key={option.value} onClick={() => handleClick(index)}
//             className={`flex items-center justify-center snap-center cursor-pointer transition-all duration-200 text-lg ${
//               value === option.value ? "text-green-600 font-bold scale-110" : "text-gray-400 scale-95"
//             }`} style={{ height: ITEM_HEIGHT }}>
//             {option.label}
//           </div>
//         ))}
//         <div style={{ height: padding }} />
//       </div>
//     </div>
//   );
// };

interface DateTimePickerProps {
  isOpen: boolean;
  onClose: () => void;
  onSelect?: (date: string, time: string) => void;
  selectedDate: string;
  selectedTime: string;
  onConfirm?: () => void;
}

export const DateTimePicker: React.FC<DateTimePickerProps> = ({
  isOpen,
  onClose,
  onSelect,
  selectedDate,
  selectedTime,
  onConfirm,
}) => {
  const [isMounted, setIsMounted] = useState(false);
  const [isVisible, setIsVisible] = useState(false);
  const [availableDates, setAvailableDates] = useState<Option[]>([]);
  const [availableTimes, setAvailableTimes] = useState<Option[]>([]);
  const [isStoreDataReady, setIsStoreDataReady] = useState(false);
  const [clockTick, setClockTick] = useState(0);

  const [tempDateValue, setTempDateValue] = useState("0");
  const [tempTimeValue, setTempTimeValue] = useState("ASAP");

  const [isInitializing, setIsInitializing] = useState(true);

  const { translate } = useTranslation();

  useEffect(() => {
    const interval = setInterval(() => setClockTick(Date.now()), 5000);
    return () => clearInterval(interval);
  }, []);

  const {
    selectedPickupOutlet,
    selectedDeliveryOutlet,
    orderType,
    selectedDateTime,
    setSelectedDateTime,
  } = useAppContext();

  const { data: storeData, isSuccess: isStoreQuerySuccess } =
    api.get.getStoresNew.useQuery(
      { storeBrand: process.env.NEXT_PUBLIC_BRAND_ID ?? "" },
      { enabled: !!orderType },
    );

  const currentOutlet =
    orderType === "delivery" ? selectedDeliveryOutlet : selectedPickupOutlet;

  const currentStore = React.useMemo(
    () => storeData?.store?.find((s) => s.storeId === currentOutlet?.id),
    [storeData, currentOutlet?.id],
  );

  const storeOperationStart = currentStore?.operationStart ?? "";
  const storeOperationEnd = currentStore?.operationEnd ?? "";

  const storeIntervalMins =
    orderType === "delivery"
      ? currentStore?.storeTypeDeliveryInterval_Mins ?? 0
      : currentStore?.storeTypePickUpInterval_Mins ?? 0;

  const storeFirstIntervalMins =
    orderType === "delivery"
      ? currentStore?.storeTypeDeliveryFirstInterval_Mins ?? 0
      : currentStore?.storeTypePickUpFirstInterval_Mins ?? 0;

  const storeEstimatedTime =
    orderType === "delivery"
      ? currentStore?.storeTypeDeliveryEstimated_Mins ?? 0
      : currentStore?.storeTypePickUpEstimated_Mins ?? 0;

  const roundUpToInterval = useCallback(
    (time: Date, intervalMins: number): Date => {
      if (intervalMins <= 0) return new Date(time);

      const rounded = new Date(time);
      rounded.setSeconds(0, 0);
      const midnight = new Date(rounded);
      midnight.setHours(0, 0, 0, 0);
      const elapsedMinutes =
        (rounded.getTime() - midnight.getTime()) / 60000;
      const roundedMinutes =
        Math.ceil(elapsedMinutes / intervalMins) * intervalMins;
      return addMinutes(midnight, roundedMinutes);
    },
    [],
  );

  const getOperatingHoursForDay = useCallback(
    (dateIndex: number): { start: string; end: string } | null => {
      const targetDate = addDays(new Date(), dateIndex);
      const dayNames = [
        "Sunday",
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
      ];
      const dayName = dayNames[targetDate.getDay()];
      const serviceHoursStr = currentStore?.serviceHours;
      let hoursString: string | undefined;

      if (serviceHoursStr) {
        try {
          const serviceHours = JSON.parse(serviceHoursStr) as Record<
            string,
            string
          >;
          hoursString = serviceHours[dayName] ?? serviceHours.PH;
        } catch {
          return null;
        }
      }

      hoursString ??=
        storeOperationStart && storeOperationEnd
          ? `${storeOperationStart} - ${storeOperationEnd}`
          : undefined;

      if (!hoursString) return null;

      const [start, end] = hoursString.split("-").map((value) => value.trim());
      if (!/^\d{1,2}:\d{2}$/.test(start) || !/^\d{1,2}:\d{2}$/.test(end)) {
        return null;
      }

      return { start, end };
    },
    [currentStore?.serviceHours, storeOperationStart, storeOperationEnd],
  );

  const isOutletCurrentlyOpen = useCallback((): boolean => {
    const now = new Date();
    const dayHours = getOperatingHoursForDay(0);
    if (!dayHours) return false;
    const [startHour, startMinute] = dayHours.start.split(":").map(Number);
    const [endHour, endMinute] = dayHours.end.split(":").map(Number);
    const currentMinutes = now.getHours() * 60 + now.getMinutes();
    const startMinutes = startHour * 60 + startMinute;
    const endMinutes = endHour * 60 + endMinute;
    return currentMinutes >= startMinutes && currentMinutes <= endMinutes;
  }, [getOperatingHoursForDay]);

  const isOutletAvailableNow = useCallback(
    () => currentOutlet?.isOpen !== false && isOutletCurrentlyOpen(),
    [clockTick, currentOutlet?.isOpen, isOutletCurrentlyOpen],
  );

  const isTimePassed = (timeStr: string, dateIndex: number): boolean => {
    // Don't filter out time slots for today if outlet is closed - users can still schedule for later today
    if (dateIndex !== 0) return false;
    if (timeStr === "ASAP") return false;

    const now = new Date();
    const [time, modifier] = timeStr.split(" ");
    const [hoursStr, minutesStr] = time.split(":").map(Number);
    let hours = hoursStr;
    const minutes = minutesStr;

    if (modifier === "PM" && hours !== 12) hours += 12;
    if (modifier === "AM" && hours === 12) hours = 0;

    const timeDate = new Date();
    timeDate.setHours(hours, minutes, 0, 0);

    const bufferMinutes = storeEstimatedTime;
    timeDate.setMinutes(timeDate.getMinutes() - bufferMinutes);

    return timeDate < now;
  };

  const generateTimeOptionsForDate = useCallback(
    (dateIndex: number): Option[] => {
      const options: Option[] = [];
      const now = new Date();
      const prepTimeMs = storeEstimatedTime * 60 * 1000;

      if (storeIntervalMins <= 0) return [];

      const dayHours = getOperatingHoursForDay(dateIndex);
      if (!dayHours) return [];
      const [startHour, startMinute] = dayHours.start.split(":").map(Number);
      const [endHour, endMinute] = dayHours.end.split(":").map(Number);

      const timeSlotData =
        orderType === "delivery"
          ? currentStore?.storeDeliveryTimeSlot
          : currentStore?.storePickupTimeSlot;

      let availableSlots: { startTime: string; endTime: string }[] = [];
      const hasConfiguredTimeSlots = Boolean(
        timeSlotData?.trim() && timeSlotData.trim() !== "{}",
      );

      if (hasConfiguredTimeSlots && timeSlotData) {
        const slotData = extractAvailableTimeSlots(
          timeSlotData,
          dateIndex,
          dateIndex === 0 ? storeEstimatedTime : 0,
        );
        availableSlots = slotData.availableSlots;
        if (availableSlots.length === 0) return [];
      }

      if (availableSlots.length > 0) {
        availableSlots.forEach((slot) => {
          const [slotStartH, slotStartM] = slot.startTime
            .split(":")
            .map(Number);
          const [slotEndH, slotEndM] = slot.endTime.split(":").map(Number);

          const slotStartTime = new Date();
          slotStartTime.setHours(slotStartH, slotStartM, 0, 0);
          const slotEndTime = new Date();
          slotEndTime.setHours(slotEndH, slotEndM, 0, 0);

          let current = new Date(slotStartTime);

          if (dateIndex === 0 && storeFirstIntervalMins > 0) {
            const earliestTime = new Date(now.getTime() + prepTimeMs);
            const roundedNow = roundUpToInterval(
              earliestTime,
              storeFirstIntervalMins,
            );
            current = addMinutes(roundedNow, storeFirstIntervalMins);
            if (current < slotStartTime) current = new Date(slotStartTime);
          }

          const lastOrderTime = addMinutes(slotEndTime, -storeIntervalMins);

          while (current <= lastOrderTime) {
            const hours = current.getHours();
            const minutes = current.getMinutes();
            const ampm = hours >= 12 ? "PM" : "AM";
            const displayHour =
              hours > 12 ? hours - 12 : hours === 0 ? 12 : hours;
            const timeStr = `${displayHour}:${minutes.toString().padStart(2, "0")} ${ampm}`;

            if (!isTimePassed(timeStr, dateIndex)) {
              options.push({ value: timeStr, label: timeStr });
            }

            current = addMinutes(current, storeIntervalMins);
          }
        });
      } else {
        const startTime = new Date();
        startTime.setHours(startHour, startMinute, 0, 0);
        const endTime = new Date();
        endTime.setHours(endHour, endMinute, 0, 0);

        let current = new Date(startTime);

        if (dateIndex === 0 && storeFirstIntervalMins > 0) {
          const earliestTime = new Date(now.getTime() + prepTimeMs);
          const roundedNow = roundUpToInterval(
            earliestTime,
            storeFirstIntervalMins,
          );
          current = addMinutes(roundedNow, storeFirstIntervalMins);
          if (current < startTime) current = new Date(startTime);
        }

        const lastOrderTime = addMinutes(endTime, -storeIntervalMins);

        while (current <= lastOrderTime) {
          const hours = current.getHours();
          const minutes = current.getMinutes();
          const ampm = hours >= 12 ? "PM" : "AM";
          const displayHour =
            hours > 12 ? hours - 12 : hours === 0 ? 12 : hours;
          const timeStr = `${displayHour}:${minutes.toString().padStart(2, "0")} ${ampm}`;

          if (!isTimePassed(timeStr, dateIndex)) {
            options.push({ value: timeStr, label: timeStr });
          }

          current = addMinutes(current, storeIntervalMins);
        }
      }

      const uniqueOptions = options.filter(
        (option, index, allOptions) =>
          allOptions.findIndex((candidate) => candidate.value === option.value) ===
          index,
      );

      if (dateIndex === 0 && uniqueOptions.length > 0 && isOutletAvailableNow()) {
        uniqueOptions.unshift({ value: "ASAP", label: "NOW" });
      }

      return uniqueOptions;
    },
    [
      currentStore,
      orderType,
      storeOperationStart,
      storeOperationEnd,
      storeIntervalMins,
      storeFirstIntervalMins,
      storeEstimatedTime,
      roundUpToInterval,
      isOutletAvailableNow,
      getOperatingHoursForDay,
    ],
  );

  const getDateOptions = useCallback((): Option[] => {
    if (!currentStore) return [];

    const orderPeriod = Math.max(
      0,
      currentStore.storeTypeOrderPeriod_Days ?? 0,
    );
    const options: Option[] = [];
    const today = new Date();

    const todayTimeOptions = generateTimeOptionsForDate(0);
    if (todayTimeOptions.length > 0) {
      options.push({ value: "0", label: translate("Today") });
    }

    for (let i = 1; i <= orderPeriod; i++) {
      const date = addDays(today, i);
      const timeOptions = generateTimeOptionsForDate(i);

      if (timeOptions.length > 0) {
        let label = "";
        if (i === 1) {
          label = translate("Tomorrow");
        } else {
          label = format(date, "EEE, do MMM");
        }
        options.push({ value: i.toString(), label });
      }
    }

    return options;
  }, [currentStore, generateTimeOptionsForDate, translate]);

  useEffect(() => {
    // Check that the time slot data field actually exists (not just truthy fallback strings)
    const hasTimeSlotField =
      orderType === "delivery"
        ? currentStore?.storeDeliveryTimeSlot !== undefined
        : currentStore?.storePickupTimeSlot !== undefined;

    // Only mark ready when query succeeded AND store exists AND time slot data is available
    if (isStoreQuerySuccess && currentStore && hasTimeSlotField) {
      setIsStoreDataReady(true);
    } else {
      setIsStoreDataReady(false);
    }
  }, [currentStore, isStoreQuerySuccess, orderType]);

  // Initialize temporary picker state without persisting unconfirmed selections.
  useEffect(() => {
    if (!isOpen) {
      // Keep picker-only state reset while closed, but continue below so the
      // committed date can still be corrected before picker is opened.
      setTempDateValue("0");
      setTempTimeValue("ASAP");
      setAvailableDates([]);
      setAvailableTimes([]);
      setIsInitializing(true);
    }

    if (!currentStore || !isStoreDataReady) {
      setIsInitializing(true);
      return;
    }

    setIsInitializing(true);

    const timer = setTimeout(() => {
      const dates = getDateOptions();
      setAvailableDates(dates);

      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const committedDateTime = selectedDateTime
        ? new Date(selectedDateTime)
        : null;
      const committedDate = committedDateTime
        ? new Date(committedDateTime)
        : null;
      if (committedDate) committedDate.setHours(0, 0, 0, 0);

      const committedDateIndex = committedDate
        ? Math.round(
            (committedDate.getTime() - today.getTime()) / (24 * 60 * 60 * 1000),
          )
        : 0;
      const committedDateValue = String(committedDateIndex);
      const dateValue =
        committedDate && dates.some((date) => date.value === committedDateValue)
          ? committedDateValue
          : (dates[0]?.value ?? "0");
      setTempDateValue(dateValue);

      const times = generateTimeOptionsForDate(parseInt(dateValue, 10));
      setAvailableTimes(times);

      const committedTime = committedDateTime
        ? format(committedDateTime, "h:mm aa")
        : "";
      const committedTimeIsAvailable = Boolean(
        committedTime && times.some((time) => time.value === committedTime),
      );
      const timeValue =
        committedTimeIsAvailable
          ? committedTime
          : (times[0]?.value ?? "");
      setTempTimeValue(timeValue);

      const committedDateIsUnavailable = Boolean(
        committedDateTime &&
          !dates.some((date) => date.value === committedDateValue),
      );
      const shouldFallbackClosedStore =
        !isOutletAvailableNow() &&
        (!committedDateTime ||
          committedDateTime.getTime() <= Date.now() ||
          committedDateIsUnavailable ||
          !committedTimeIsAvailable);
      const shouldPersistFallback =
        timeValue &&
        ((dateValue !== "0" &&
          (!committedDateTime ||
            committedDateIsUnavailable ||
            !committedTimeIsAvailable)) ||
          (dateValue === "0" && shouldFallbackClosedStore));

      if (shouldPersistFallback) {
        const [time, modifier] = timeValue.split(" ");
        const [hoursString, minutesString] = time.split(":");
        let hours = Number(hoursString);
        const minutes = Number(minutesString);
        if (modifier === "PM" && hours !== 12) hours += 12;
        if (modifier === "AM" && hours === 12) hours = 0;

        const firstAvailableDate = addDays(new Date(), Number(dateValue));
        firstAvailableDate.setHours(hours, minutes, 0, 0);
        setSelectedDateTime(firstAvailableDate);
      }

      /*
      const selectedDateLabel =
        dates.find((d) => d.value === firstDateValue)?.label || "Today";

      if (timeValue && timeValue !== "ASAP") {
        // Parse the time
        const [time, modifier] = timeValue.split(" ");
        const [hoursStr, minutesStr] = time.split(":").map(Number);
        let hours = hoursStr;
        const minutes = minutesStr;

        if (modifier === "PM" && hours !== 12) hours += 12;
        if (modifier === "AM" && hours === 12) hours = 0;

        const now = new Date();
        const targetDate = new Date(
          now.getFullYear(),
          now.getMonth(),
          now.getDate(),
        );

        if (selectedDateLabel === translate("Tomorrow")) {
          targetDate.setDate(targetDate.getDate() + 1);
        } else if (selectedDateLabel !== translate("Today")) {
          targetDate.setDate(
            targetDate.getDate() + parseInt(firstDateValue, 10),
          );
        }

        const localDate = new Date(
          targetDate.getFullYear(),
          targetDate.getMonth(),
          targetDate.getDate(),
          hours,
          minutes,
          0,
        );

        // Only set if the date is in the future or today but not past
        if (
          localDate.getTime() >= new Date().getTime() ||
          timeValue === "ASAP"
        ) {
          setSelectedDateTime(localDate);
        }
      }
      */

      setIsInitializing(false);
    }, 50);

    return () => clearTimeout(timer);
  }, [
    currentStore,
    isOpen,
    isStoreDataReady,
    getDateOptions,
    generateTimeOptionsForDate,
    isOutletAvailableNow,
    selectedDateTime,
    translate,
  ]);

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => onClose();
    window.history.pushState({ dateTimePicker: true }, "");
    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [isOpen, onClose]);

  useEffect(() => {
    if (isOpen) {
      setIsMounted(true);
      const timer = setTimeout(() => {
        requestAnimationFrame(() => {
          setIsVisible(true);
        });
      }, 50);
      return () => clearTimeout(timer);
    } else {
      setIsVisible(false);
      const timer = setTimeout(() => setIsMounted(false), 500);
      return () => clearTimeout(timer);
    }
  }, [isOpen]);

  useEffect(() => {
    if (!isOpen) return;
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        onClose();
      }
    };
    document.addEventListener("keydown", handleKeyDown);
    return () => document.removeEventListener("keydown", handleKeyDown);
  }, [isOpen, onClose]);

  const handleConfirm = () => {
    const selectedDateLabel =
      availableDates.find((d) => d.value === tempDateValue)?.label || "Today";

    if (tempTimeValue === "ASAP") {
      setSelectedDateTime(new Date());
    } else {
      const [time, modifier] = tempTimeValue.split(" ");
      const [hoursStr, minutesStr] = time.split(":").map(Number);
      let hours = hoursStr;
      const minutes = minutesStr;

      if (modifier === "PM" && hours !== 12) hours += 12;
      if (modifier === "AM" && hours === 12) hours = 0;

      const now = new Date();
      const targetDate = new Date(
        now.getFullYear(),
        now.getMonth(),
        now.getDate(),
      );

      if (selectedDateLabel === translate("Tomorrow")) {
        targetDate.setDate(targetDate.getDate() + 1);
      } else if (selectedDateLabel !== translate("Today")) {
        targetDate.setDate(targetDate.getDate() + parseInt(tempDateValue));
      }

      const localDate = new Date(
        targetDate.getFullYear(),
        targetDate.getMonth(),
        targetDate.getDate(),
        hours,
        minutes,
        0,
      );
      setSelectedDateTime(localDate);
    }

    if (onSelect) {
      onSelect(selectedDateLabel, tempTimeValue);
    }

    onConfirm?.();

    onClose();
  };

  if (!isMounted) return null;

  return (
    <>
      {isMounted && (
        <div className="fixed inset-0 z-[60] flex items-end justify-center pointer-events-none">
          <div
            className={`fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-500 ease-out pointer-events-auto ${
              isVisible ? "opacity-100" : "opacity-0"
            }`}
            onClick={onClose}
          />

          <div
            className={`w-full max-w-md bg-primary rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500 ${
              isVisible ? "translate-y-0" : "translate-y-full"
            }`}
            style={{
              maxHeight: "min(55dvh, 520px)",
              transitionTimingFunction: "cubic-bezier(0.32, 0.72, 0, 1)",
            }}
          >
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden p-6 sm:p-6">
              <div className="flex items-center justify-between mb-1 sm:mb-2">
                <h3 className="text-lg sm:text-xl font-bold text-primary-foreground">
                  {translate("OrderAhead")}
                </h3>
                <Button
                  type="button"
                  onClick={onClose}
                  className="p-3 bg-gray-100 hover:bg-gray-200 rounded-full transition-colors"
                >
                  <X className="w-4 h-5" />
                </Button>
              </div>

              <p className="text-xs sm:text-sm text-primary-foreground/60 mb-2 sm:mb-4">
                {translate("SelectPickupDateTime", {
                  orderType: orderType ?? "",
                })}
              </p>

              <div className="flex gap-3 flex-1 min-h-0 overflow-hidden">
                <div className="flex-1 flex flex-col min-h-0 overflow-hidden">
                  <div className="text-xs font-semibold text-center text-primary-foreground/40 uppercase tracking-wider mb-2">
                    {translate("Date")}
                  </div>
                  <div className="flex-1 min-h-0 overflow-hidden">
                    <ScrollPicker
                      options={availableDates}
                      value={tempDateValue}
                      onChange={(dateValue) => {
                        setTempDateValue(dateValue);
                        const dateIndex = parseInt(dateValue);
                        const times = generateTimeOptionsForDate(dateIndex);
                        setAvailableTimes(times);

                        const stillValid = times.find(
                          (t) => t.value === tempTimeValue,
                        );
                        if (stillValid) {
                          setTempTimeValue(stillValid.value);
                        } else if (
                          dateIndex === 0 &&
                          times.some((t) => t.value === "ASAP")
                        ) {
                          setTempTimeValue("ASAP");
                        } else {
                          setTempTimeValue(times[0]?.value ?? "");
                        }
                      }}
                    />
                  </div>
                </div>

                <div className="flex-1 flex flex-col min-h-0 overflow-hidden">
                  <div className="text-xs font-semibold text-center text-primary-foreground/40 uppercase tracking-wider mb-2">
                    {translate("Time")}
                  </div>
                  <div className="flex-1 min-h-0 overflow-hidden">
                    <ScrollPicker
                      options={availableTimes}
                      value={tempTimeValue}
                      onChange={(time) => setTempTimeValue(time)}
                    />
                  </div>
                </div>
              </div>
            </div>

            <div className="shrink-0 px-4 sm:px-6 pb-3 sm:pb-4 pt-0 bg-primary rounded-b-3xl">
              <Button
                type="button"
                variant="tertiary"
                onClick={handleConfirm}
                className="w-full py-7 rounded-full text-lg font-bold"
              >
                {translate("ReadytoOrder")}
              </Button>
            </div>
          </div>
        </div>
      )}
    </>
  );
};

/* ===================================================================
   OLD DateTimePicker — White bg + green highlight (keep for reference)
   =================================================================== */

// export const DateTimePickerOld: React.FC<DateTimePickerProps> = ({
//   isOpen,
//   onClose,
//   onSelect,
//   selectedDate,
//   selectedTime,
// }) => {
//   const [isMounted, setIsMounted] = useState(false);
//   const [isVisible, setIsVisible] = useState(false);
//
//   useEffect(() => {
//     if (!isOpen) return;
//     const handlePopState = () => onClose();
//     window.history.pushState({ dateTimePicker: true }, "");
//     window.addEventListener("popstate", handlePopState);
//     return () => window.removeEventListener("popstate", handlePopState);
//   }, [isOpen, onClose]);
//
//   useEffect(() => {
//     if (isOpen) {
//       setIsMounted(true);
//       requestAnimationFrame(() => requestAnimationFrame(() => setIsVisible(true)));
//     } else {
//       setIsVisible(false);
//       const timer = setTimeout(() => setIsMounted(false), 500);
//       return () => clearTimeout(timer);
//     }
//   }, [isOpen]);
//
//   const dateOptions = useMemo(() => { ... }, []);
//   const timeOptions = useMemo(() => { ... }, []);
//
//   const handleConfirm = () => {
//     onSelect(selectedDate, selectedTime);
//     onClose();
//   };
//
//   return (
//     <>
//       {isMounted && (
//         <div className="fixed inset-0 z-[60] flex items-end justify-center pointer-events-none">
//           <div className={`fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-500 ease-out pointer-events-auto ${isVisible ? "opacity-100" : "opacity-0"}`} onClick={onClose} />
//           <div className={`w-full max-w-md bg-white rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500 ${isVisible ? "translate-y-0" : "translate-y-full"}`}
//             style={{ maxHeight: "56%", minHeight: "420px", transitionTimingFunction: "cubic-bezier(0.32, 0.72, 0, 1)" }}>
//             <div className="flex-1 flex flex-col p-6 pb-4 min-h-0 overflow-hidden">
//               <div className="flex items-center justify-between mb-2">
//                 <h3 className="text-xl font-bold text-gray-900">Order ahead, skip the queue</h3>
//                 <button onClick={onClose} className="p-2 bg-gray-100 hover:bg-gray-200 rounded-full transition-colors">
//                   <X className="w-5 h-5 text-gray-600" />
//                 </button>
//               </div>
//               <p className="text-sm text-gray-500 mb-4">Select pickup date and time</p>
//               <div className="flex gap-3 flex-1 min-h-0">
//                 <div className="flex-1 flex flex-col min-h-0">
//                   <div className="text-xs font-semibold text-center text-gray-400 uppercase tracking-wider mb-2">DATE</div>
//                   <div className="flex-1 min-h-0">
//                     <ScrollPickerOld options={dateOptions} value={selectedDate} onChange={(date) => onSelect(date, selectedTime)} />
//                   </div>
//                 </div>
//                 <div className="flex-1 flex flex-col min-h-0">
//                   <div className="text-xs font-semibold text-center text-gray-400 uppercase tracking-wider mb-2">TIME</div>
//                   <div className="flex-1 min-h-0">
//                     <ScrollPickerOld options={timeOptions} value={selectedTime} onChange={(time) => onSelect(selectedDate, time)} />
//                   </div>
//                 </div>
//               </div>
//             </div>
//             <div className="shrink-0 p-6 pt-0 border-t border-gray-100 bg-white rounded-b-3xl">
//               <button onClick={handleConfirm} className="w-full py-4 bg-[#FFC107] hover:bg-[#F9B500] active:bg-[#E6A100] text-black font-bold text-lg rounded-full transition-all active:scale-[0.985]">
//                 Ready to order
//               </button>
//             </div>
//           </div>
//         </div>
//       )}
//     </>
//   );
// };

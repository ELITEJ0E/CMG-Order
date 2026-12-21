"use client";

import { useState, useEffect, useCallback, useMemo } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { Button } from "@/components/ui/button";
import TimePicker from "./TimePicker";
import { cn } from "@/lib/utils";
import { startOfDay, isSameDay, addMinutes, format, addDays } from "date-fns";
import { useAppContext } from "@/app/context/AppContext";
import { Sheet, SheetContent, SheetTrigger } from "@/components/ui/sheet";
import { toast } from "sonner";
import { useTranslation } from "@/app/context/LanguageContext/useTranslation";

const DAYS_OF_WEEK = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

// Type definitions for better type safety
interface TimeSlot {
  startTime: string;
  endTime: string;
  isActive: boolean;
}

interface ParsedTimeSlot {
  timeRange: string;
  available: boolean;
  startTime: string;
  endTime: string;
}

interface ReservationConfig {
  storeReservationTimeSlot?: string | object;
  storeReservationFirstInterval?: string | number;
  storeReservationInterval?: string | number;
  storeReservationTimeFrame?: string | number;
}

// FIXED function to parse the JSON structure with proper string handling
const parseTimeSlotConfiguration = (
  rawTimeData: any,
): Record<string, TimeSlot[]> => {
  if (!rawTimeData) {
    console.warn("No time slot data provided");
    return {};
  }

  try {
    let timeData: any;

    // CRITICAL FIX: Handle JSON string parsing
    if (typeof rawTimeData === "string") {
      try {
        // Clean the string first
        const cleanedData = rawTimeData
          .replace(/^\uFEFF/, "") // Remove BOM
          .replace(/[\u0000-\u001F\u007F-\u009F]/g, "") // Remove control chars
          .trim();

        console.log(
          "🔍 Parsing JSON string:",
          cleanedData.substring(0, 100) + "...",
        );
        timeData = JSON.parse(cleanedData);
        console.log("✅ Successfully parsed JSON string");
      } catch (parseError) {
        console.error("❌ Failed to parse JSON string:", parseError);
        console.log("Raw data:", rawTimeData.substring(0, 100));
        return {};
      }
    } else if (typeof rawTimeData === "object" && rawTimeData !== null) {
      timeData = rawTimeData;
      console.log("✅ Using object directly");
    } else {
      console.warn("Invalid time slot data type:", typeof rawTimeData);
      return {};
    }

    // Handle multiple days format
    const parsedData: Record<string, TimeSlot[]> = {};

    Object.keys(timeData).forEach((dayName) => {
      const dayData = timeData[dayName];

      if (!Array.isArray(dayData)) {
        console.warn(`Invalid day data for ${dayName}:`, dayData);
        return;
      }

      // Check if it's the old format [["10:00-14:00", "Y"]] or new format with objects
      if (
        dayData.length > 0 &&
        typeof dayData[0] === "object" &&
        !Array.isArray(dayData[0])
      ) {
        // New format with objects containing startTime, endTime, isActive
        parsedData[dayName] = dayData.filter(
          (slot: any) =>
            slot &&
            typeof slot === "object" &&
            typeof slot.startTime === "string" &&
            typeof slot.endTime === "string" &&
            typeof slot.isActive === "boolean",
        );
      } else {
        // Old format - convert to new format
        console.log(`📅 Processing ${dayName} with ${dayData.length} slots`);
        parsedData[dayName] = dayData
          .filter((slot: any) => {
            const isValid =
              Array.isArray(slot) && slot.length >= 2 && slot[1] === "Y";
            if (!isValid && Array.isArray(slot)) {
              console.log(`❌ Slot filtered out: ${slot[0]} (${slot[1]})`);
            }
            return isValid;
          })
          .map((slot: any) => {
            try {
              const timeRange = slot[0];
              if (typeof timeRange !== "string" || !timeRange.includes("-")) {
                throw new Error("Invalid time range format");
              }
              const [startTime, endTime] = timeRange.split("-");
              const result = {
                startTime: startTime.trim(),
                endTime: endTime.trim(),
                isActive: true,
              };
              console.log(
                `✅ Converted slot: ${timeRange} -> ${JSON.stringify(result)}`,
              );
              return result;
            } catch (error) {
              console.error(
                `Error parsing slot ${JSON.stringify(slot)}:`,
                error,
              );
              return null;
            }
          })
          .filter(Boolean) as TimeSlot[];
      }

      console.log(
        `📊 ${dayName}: ${parsedData[dayName]?.length || 0} active slots`,
      );
    });

    return parsedData;
  } catch (error) {
    console.error("Error parsing time slot configuration:", error);
    console.log("Raw input:", rawTimeData);
    return {};
  }
};

// Helper function to create default time slots when parsing fails
const createDefaultTimeSlots = (): Record<string, TimeSlot[]> => {
  const defaultSlot: TimeSlot = {
    startTime: "11:00",
    endTime: "21:00",
    isActive: true,
  };

  return {
    Monday: [defaultSlot],
    Tuesday: [defaultSlot],
    Wednesday: [defaultSlot],
    Thursday: [defaultSlot],
    Friday: [defaultSlot],
    Saturday: [defaultSlot],
    Sunday: [defaultSlot],
  };
};

// IMPROVED function to get available time slots for a specific date
const getAvailableTimeSlotsForDate = (
  date: Date,
  rawTimeData: any,
): ParsedTimeSlot[] => {
  if (!date || isNaN(date.getTime())) {
    console.error("Invalid date provided to getAvailableTimeSlotsForDate");
    return [];
  }

  let timeData = parseTimeSlotConfiguration(rawTimeData);

  // If parsing failed, use default time slots
  if (Object.keys(timeData).length === 0) {
    console.log("⚠️ Using default time slots due to parsing failure");
    timeData = createDefaultTimeSlots();
  }

  const dayName = date.toLocaleDateString("en-US", { weekday: "long" }).trim();
  const normalizedDayName =
    dayName.charAt(0).toUpperCase() + dayName.slice(1).toLowerCase();

  console.log(`🔍 Looking for slots on ${normalizedDayName}`);

  if (
    !timeData[normalizedDayName] ||
    !Array.isArray(timeData[normalizedDayName])
  ) {
    console.log(`❌ No data found for ${normalizedDayName}`);
    return [];
  }

  // Filter only active time slots with validation
  const activeSlots = timeData[normalizedDayName]
    .filter((slot: TimeSlot) => {
      if (!slot || typeof slot !== "object") {
        console.log("❌ Invalid slot object:", slot);
        return false;
      }
      if (slot.isActive !== true) {
        console.log("❌ Inactive slot:", slot);
        return false;
      }
      if (!slot.startTime || !slot.endTime) {
        console.log("❌ Missing time data:", slot);
        return false;
      }

      // Validate time format (HH:MM)
      const timeRegex = /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/;
      if (!timeRegex.test(slot.startTime) || !timeRegex.test(slot.endTime)) {
        console.warn(`❌ Invalid time format in slot:`, slot);
        return false;
      }

      console.log("✅ Valid active slot:", slot);
      return true;
    })
    .map((slot: TimeSlot) => ({
      timeRange: `${slot.startTime}-${slot.endTime}`,
      available: true,
      startTime: slot.startTime,
      endTime: slot.endTime,
    }));

  console.log(`📅 ${normalizedDayName} final active slots:`, activeSlots);
  return activeSlots;
};

// IMPROVED function to check if a specific time falls within an active slot
const isTimeInActiveSlot = (
  time: Date,
  date: Date,
  rawTimeData: any,
): boolean => {
  if (!time || !date || isNaN(time.getTime()) || isNaN(date.getTime())) {
    console.error("Invalid date parameters provided to isTimeInActiveSlot");
    return false;
  }

  const timeData = parseTimeSlotConfiguration(rawTimeData);

  const dayName = date.toLocaleDateString("en-US", { weekday: "long" }).trim();
  const normalizedDayName =
    dayName.charAt(0).toUpperCase() + dayName.slice(1).toLowerCase();

  if (
    !timeData[normalizedDayName] ||
    !Array.isArray(timeData[normalizedDayName])
  ) {
    return false;
  }

  const timeHours = time.getHours();
  const timeMinutes = time.getMinutes();

  // Check if the time falls within any active slot
  for (const slot of timeData[normalizedDayName]) {
    if (!slot || typeof slot !== "object" || !slot.isActive) continue;

    try {
      const [startHours, startMinutes] = slot.startTime.split(":").map(Number);
      const [endHours, endMinutes] = slot.endTime.split(":").map(Number);

      // Validate parsed time values
      if (
        isNaN(startHours) ||
        isNaN(startMinutes) ||
        isNaN(endHours) ||
        isNaN(endMinutes)
      ) {
        console.warn(`Invalid time values in slot:`, slot);
        continue;
      }

      // Create time objects for comparison
      const slotStart = new Date(date);
      slotStart.setHours(startHours, startMinutes, 0, 0);

      const slotEnd = new Date(date);
      slotEnd.setHours(endHours, endMinutes, 0, 0);

      const checkTime = new Date(date);
      checkTime.setHours(timeHours, timeMinutes, 0, 0);

      if (checkTime >= slotStart && checkTime <= slotEnd) {
        return true;
      }
    } catch (error) {
      console.error(`Error processing slot ${JSON.stringify(slot)}:`, error);
      continue;
    }
  }

  return false;
};

// IMPROVED function to check if a day has any active slots
const isDayActiveAndAvailable = (
  date: Date,
  reservationConfig: ReservationConfig,
): boolean => {
  if (!date || isNaN(date.getTime())) {
    return false;
  }

  const timeRange =
    reservationConfig?.storeReservationTimeSlot ?? "11:00-21:00";
  const availableSlots = getAvailableTimeSlotsForDate(date, timeRange);

  const hasSlots = availableSlots.length > 0;
  console.log(
    `🔍 ${date.toDateString()} has ${availableSlots.length} available slots`,
  );

  return hasSlots;
};

// IMPROVED function to find the next available date and time with better error handling
const findNextAvailableDateTime = (
  startDate: Date = new Date(),
  reservationConfig: ReservationConfig,
  maxDaysToCheck = 30,
): Date => {
  const now = new Date();

  // Validate input parameters
  if (!startDate || isNaN(startDate.getTime())) {
    console.warn("Invalid startDate provided, using current time");
    startDate = new Date();
  }

  const timeRange =
    reservationConfig?.storeReservationTimeSlot ?? "11:00-21:00";
  const storeReservationFirstInterval = Math.max(
    0,
    Number.parseInt(
      String(reservationConfig?.storeReservationFirstInterval ?? "30"),
      10,
    ),
  );
  const intervalMins = Math.max(
    1,
    Number.parseInt(
      String(reservationConfig?.storeReservationInterval ?? "30"),
      10,
    ),
  );
  const maxBookingDays = Math.max(
    1,
    Number.parseInt(
      String(reservationConfig?.storeReservationTimeFrame ?? "7"),
      10,
    ),
  );

  console.log("🔍 Finding next available time with config:", {
    storeReservationFirstInterval,
    intervalMins,
    maxBookingDays,
  });

  // Start checking from the provided start date
  const checkDate = new Date(startDate);
  checkDate.setHours(0, 0, 0, 0);

  for (
    let dayOffset = 0;
    dayOffset <= Math.min(maxDaysToCheck, maxBookingDays);
    dayOffset++
  ) {
    const currentCheckDate = addDays(checkDate, dayOffset);

    console.log(`🔍 Checking ${currentCheckDate.toDateString()}`);

    // Check if this day has any active slots
    const availableSlots = getAvailableTimeSlotsForDate(
      currentCheckDate,
      timeRange,
    );

    if (availableSlots.length === 0) {
      console.log(`❌ ${currentCheckDate.toDateString()} - No active slots`);
      continue;
    }

    // Sort slots by start time to find the earliest available
    const sortedSlots = availableSlots.sort((a, b): number => {
      return a.startTime.localeCompare(b.startTime);
    });

    // For today, we need to apply the corrected logic
    if (isSameDay(currentCheckDate, now)) {
      // Calculate minimum required time from now
      const minimumRequiredTime = addMinutes(
        now,
        storeReservationFirstInterval,
      );

      // Find the first slot that can accommodate this minimum time
      for (const slot of sortedSlots) {
        try {
          const [startHours, startMinutes] = slot.startTime
            .split(":")
            .map(Number);
          const [endHours, endMinutes] = slot.endTime.split(":").map(Number);

          // Validate parsed values
          if (
            isNaN(startHours) ||
            isNaN(startMinutes) ||
            isNaN(endHours) ||
            isNaN(endMinutes)
          ) {
            console.warn(`Invalid time values in slot:`, slot);
            continue;
          }

          const slotStartTime = new Date(currentCheckDate);
          slotStartTime.setHours(startHours, startMinutes, 0, 0);

          const slotEndTime = new Date(currentCheckDate);
          slotEndTime.setHours(endHours, endMinutes, 0, 0);

          let firstAvailableTime: Date;

          if (minimumRequiredTime < slotStartTime) {
            // If minimum required time is before slot starts, use slot start
            firstAvailableTime = new Date(slotStartTime);
          } else if (minimumRequiredTime <= slotEndTime) {
            // If minimum required time falls within this slot, use it but align to intervals
            firstAvailableTime = new Date(minimumRequiredTime);

            // Align to interval boundaries (round UP to next interval)
            const minutes = firstAvailableTime.getMinutes();
            if (minutes % intervalMins !== 0) {
              const alignedMinutes =
                Math.ceil(minutes / intervalMins) * intervalMins;
              if (alignedMinutes >= 60) {
                firstAvailableTime.setHours(
                  firstAvailableTime.getHours() + 1,
                  0,
                  0,
                  0,
                );
              } else {
                firstAvailableTime.setMinutes(alignedMinutes, 0, 0);
              }
            }

            // Make sure it's still within the slot
            if (firstAvailableTime > slotEndTime) {
              continue; // Try next slot
            }
          } else {
            continue; // This slot ends before our minimum required time
          }

          // Double-check that this time meets the advance booking requirement
          const timeDifferenceMinutes =
            (firstAvailableTime.getTime() - now.getTime()) / (1000 * 60);
          if (timeDifferenceMinutes >= storeReservationFirstInterval) {
            console.log(
              `✅ Found available time: ${format(firstAvailableTime, "PPpp")}`,
            );
            return firstAvailableTime;
          }
        } catch (error) {
          console.error(
            `Error processing slot ${JSON.stringify(slot)}:`,
            error,
          );
          continue;
        }
      }
    } else {
      // For future dates, use the first available slot
      if (sortedSlots.length > 0) {
        const firstSlot = sortedSlots[0];
        try {
          const [hours, minutes] = firstSlot.startTime.split(":").map(Number);

          if (isNaN(hours) || isNaN(minutes)) {
            console.warn(`Invalid time format in first slot:`, firstSlot);
            continue;
          }

          const slotDateTime = new Date(currentCheckDate);
          slotDateTime.setHours(hours, minutes, 0, 0);

          console.log(
            `✅ Found future available time: ${format(slotDateTime, "PPpp")}`,
          );
          return slotDateTime;
        } catch (error) {
          console.error(
            `Error processing first slot ${JSON.stringify(firstSlot)}:`,
            error,
          );
          continue;
        }
      }
    }
  }

  // Fallback: return tomorrow at default time if no slots found
  const tomorrow = addDays(now, 1);
  tomorrow.setHours(11, 0, 0, 0);
  console.log(`⚠️ Using fallback time: ${format(tomorrow, "PPpp")}`);
  return tomorrow;
};

// IMPROVED function to check if a date is within booking window and has available slots
const isDateAvailable = (
  date: Date,
  currentDate: Date,
  reservationConfig: ReservationConfig,
): boolean => {
  if (
    !date ||
    !currentDate ||
    isNaN(date.getTime()) ||
    isNaN(currentDate.getTime())
  ) {
    return false;
  }

  const startOfCurrentDay = startOfDay(currentDate);
  const maxDate = new Date(currentDate);
  const maxBookingDays = Math.max(
    1,
    Number.parseInt(
      String(reservationConfig?.storeReservationTimeFrame ?? "7"),
      10,
    ),
  );

  maxDate.setDate(currentDate.getDate() + maxBookingDays);

  // Check if date is within booking window
  if (date < startOfCurrentDay || date > maxDate) {
    console.log(`❌ ${date.toDateString()} outside booking window`);
    return false;
  }

  // Check if the day has any active slots
  if (!isDayActiveAndAvailable(date, reservationConfig)) {
    console.log(`❌ ${date.toDateString()} has no active slots`);
    return false;
  }

  // Check if date has available time slots
  const timeRange =
    reservationConfig?.storeReservationTimeSlot ?? "11:00-21:00";
  const availableSlots = getAvailableTimeSlotsForDate(date, timeRange);

  if (availableSlots.length === 0) {
    console.log(`❌ ${date.toDateString()} has no available slots`);
    return false;
  }

  // For today, check if any slots are still available using corrected logic
  if (isSameDay(date, currentDate)) {
    const now = new Date();
    const storeReservationFirstInterval = Math.max(
      0,
      Number.parseInt(
        String(reservationConfig?.storeReservationFirstInterval ?? "30"),
        10,
      ),
    );

    const minimumRequiredTime = addMinutes(now, storeReservationFirstInterval);

    const hasAvailableSlots = availableSlots.some((slot) => {
      try {
        const [endHours, endMinutes] = slot.endTime.split(":").map(Number);

        if (isNaN(endHours) || isNaN(endMinutes)) {
          console.warn(`Invalid end time format:`, slot.endTime);
          return false;
        }

        const slotEndTime = new Date(date);
        slotEndTime.setHours(endHours, endMinutes, 0, 0);

        return slotEndTime > minimumRequiredTime;
      } catch (error) {
        console.error(`Error checking slot availability:`, error);
        return false;
      }
    });

    console.log(`🔍 ${date.toDateString()} today check: ${hasAvailableSlots}`);
    return hasAvailableSlots;
  }

  console.log(`✅ ${date.toDateString()} is available`);
  return true;
};

export const SelectDateTimeSheet = (props: {
  open: boolean;
  onClose: () => void;
  reservationConfig: ReservationConfig;
}) => {
  const [currentDate, setCurrentDate] = useState(new Date());

  // Memoize initial calculations to prevent unnecessary recalculations
  const initialDateTime = useMemo(() => {
    console.log("🚀 Calculating initial date time...");
    const result = findNextAvailableDateTime(
      new Date(),
      props.reservationConfig,
    );
    console.log("🚀 Initial date time:", format(result, "PPpp"));
    return result;
  }, [props.reservationConfig]);

  // Initialize with the next available date/time
  const [selectedDate, setSelectedDate] = useState<Date>(initialDateTime);

  const [selectedTime, setSelectedTime] = useState<string>(() => {
    return format(initialDateTime, "hh:mm a");
  });

  const [displayMonth, setDisplayMonth] = useState(() => {
    return new Date(
      initialDateTime.getFullYear(),
      initialDateTime.getMonth(),
      1,
    );
  });

  const [showCalendar, setShowCalendar] = useState(true);
  const [lastUpdateTime, setLastUpdateTime] = useState(Date.now());

  const { setSelectedReservationDateTime, setReservationTime } =
    useAppContext();
  const { translate } = useTranslation();

  // Enhanced auto-adjustment with comprehensive checks and cleanup
  useEffect(() => {
    const timer = setInterval(() => {
      const newCurrentDate = new Date();
      setCurrentDate(newCurrentDate);

      // Check if current selection is still valid
      const isCurrentSelectionValid = () => {
        try {
          // Check if the selected day has any active slots
          if (!isDayActiveAndAvailable(selectedDate, props.reservationConfig)) {
            console.log("❌ Selected day no longer has active slots");
            return false;
          }

          // Check if the selected time falls within an active slot
          if (
            !isTimeInActiveSlot(
              selectedDate,
              selectedDate,
              props.reservationConfig?.storeReservationTimeSlot,
            )
          ) {
            console.log("❌ Selected time is not in an active slot");
            return false;
          }

          // For today, check if the time hasn't passed
          if (isSameDay(selectedDate, newCurrentDate)) {
            const now = new Date();
            const storeReservationFirstInterval = Math.max(
              0,
              Number.parseInt(
                String(
                  props.reservationConfig?.storeReservationFirstInterval ??
                    "30",
                ),
                10,
              ),
            );

            const minimumRequiredTime = addMinutes(
              now,
              storeReservationFirstInterval,
            );

            if (selectedDate < minimumRequiredTime) {
              console.log(
                "❌ Selected time has passed the minimum required time",
              );
              return false;
            }
          }

          return true;
        } catch (error) {
          console.error("Error validating current selection:", error);
          return false;
        }
      };

      // If current selection is not valid, find next available
      if (!isCurrentSelectionValid()) {
        console.log("🔄 Current selection invalid, finding next available...");
        try {
          const nextAvailable = findNextAvailableDateTime(
            newCurrentDate,
            props.reservationConfig,
          );

          // Only update if we found a different time
          if (nextAvailable.getTime() !== selectedDate.getTime()) {
            setSelectedDate(nextAvailable);
            setSelectedTime(format(nextAvailable, "hh:mm a"));
            setSelectedReservationDateTime(nextAvailable);

            // Update display month if needed
            if (
              nextAvailable.getMonth() !== displayMonth.getMonth() ||
              nextAvailable.getFullYear() !== displayMonth.getFullYear()
            ) {
              setDisplayMonth(
                new Date(
                  nextAvailable.getFullYear(),
                  nextAvailable.getMonth(),
                  1,
                ),
              );
            }

            console.log(
              "✅ Updated to next available:",
              format(nextAvailable, "PPpp"),
            );
          }
        } catch (error) {
          console.error("Error finding next available time:", error);
        }
      }
    }, 5000); // Check every 5 seconds

    return () => clearInterval(timer);
  }, [
    selectedDate,
    props.reservationConfig,
    setSelectedReservationDateTime,
    displayMonth,
  ]);

  // Set initial reservation date/time when component mounts
  useEffect(() => {
    if (selectedDate && !isNaN(selectedDate.getTime())) {
      setSelectedReservationDateTime(selectedDate);
    }
  }, [selectedDate, setSelectedReservationDateTime]);

  useEffect(() => {
    if (!props.open) return;

    // Push a new history state when sheet opens
    window.history.pushState({ sheet: true }, "");

    const handlePopState = () => {
      props.onClose(); // close the sheet instead of navigating
    };

    window.addEventListener("popstate", handlePopState);

    return () => {
      window.removeEventListener("popstate", handlePopState);
    };
  }, [props.open, props.onClose]);

  // Enhanced date selection handler with better error handling
  const handleDateSelection = useCallback(
    (date: Date) => {
      if (!date || isNaN(date.getTime())) {
        console.error("Invalid date selected");
        return;
      }

      // const now = Date.now();
      // if (now - lastUpdateTime < 500) return; // Prevent rapid clicks
      // setLastUpdateTime(now);

      try {
        console.log(`🎯 User selected: ${date.toDateString()}`);

        // Check if the selected day has any active slots
        if (!isDayActiveAndAvailable(date, props.reservationConfig)) {
          toast.error(
            translate("SelectedReservationUnavailable") ||
              "Selected day has no active time slots",
          );
          return;
        }

        // Find the next available time for the selected date
        const nextAvailableTime = findNextAvailableDateTime(
          date,
          props.reservationConfig,
        );

        // If the returned time is not on the selected date, it means no slots available for that date
        if (!isSameDay(nextAvailableTime, date)) {
          toast.error(
            translate("SelectedReservationUnavailable") ||
              "No available time slots for this date",
          );
          return;
        }

        setSelectedDate(nextAvailableTime);
        setSelectedTime(format(nextAvailableTime, "hh:mm a"));
        setSelectedReservationDateTime(nextAvailableTime);
        console.log(`✅ Selected: ${format(nextAvailableTime, "PPpp")}`);
      } catch (error) {
        console.error("Error handling date selection:", error);
        toast.error("Error selecting date. Please try again.");
      }
    },
    [
      props.reservationConfig,
      setSelectedReservationDateTime,
      lastUpdateTime,
      translate,
    ],
  );

  const handleTimeChange = useCallback(
    (date: Date) => {
      if (!date || isNaN(date.getTime())) {
        console.error("Invalid time selected");
        return;
      }

      try {
        const newDateTime = new Date(selectedDate);
        newDateTime.setHours(date.getHours(), date.getMinutes(), 0, 0);

        // CRITICAL: Check if the selected time falls within an active slot
        if (
          !isTimeInActiveSlot(
            newDateTime,
            selectedDate,
            props.reservationConfig?.storeReservationTimeSlot,
          )
        ) {
          console.log("❌ Time change rejected - not in active slot");
          toast.error("Selected time is not available (inactive slot)");

          // Auto-select next available time instead of rejecting
          const nextAvailable = findNextAvailableDateTime(
            selectedDate,
            props.reservationConfig,
          );

          if (isSameDay(nextAvailable, selectedDate)) {
            setSelectedDate(nextAvailable);
            setSelectedTime(format(nextAvailable, "hh:mm a"));
            setSelectedReservationDateTime(nextAvailable);
            toast.info("Selected time adjusted to next available slot");
          }
          return;
        }

        // Additional validation for grace period if it's today
        if (isSameDay(newDateTime, new Date())) {
          const now = new Date();
          const firstTimeInterval = Math.max(
            0,
            Number.parseInt(
              String(
                props.reservationConfig?.storeReservationFirstInterval ?? "30",
              ),
              10,
            ),
          );
          const graceTime = addMinutes(now, firstTimeInterval);

          if (newDateTime < graceTime) {
            console.log(
              "❌ Time change rejected - doesn't meet advance booking requirement",
            );
            toast.error(
              "Selected time doesn't meet advance booking requirement",
            );
            return;
          }
        }

        setSelectedDate(newDateTime);
        setSelectedTime(format(newDateTime, "hh:mm a"));
        setSelectedReservationDateTime(newDateTime);
      } catch (error) {
        console.error("Error handling time change:", error);
        toast.error("Error selecting time. Please try again.");
      }
    },
    [selectedDate, setSelectedReservationDateTime, props.reservationConfig],
  );

  const handleConfirm = useCallback(() => {
    if (!selectedDate || isNaN(selectedDate.getTime())) {
      toast.error("Please select a valid date and time");
      return;
    }

    try {
      // Final validation before confirming
      if (!isDayActiveAndAvailable(selectedDate, props.reservationConfig)) {
        toast.error(
          translate("SelectedReservationUnavailable") ||
            "Selected day is no longer available",
        );
        return;
      }

      if (
        !isTimeInActiveSlot(
          selectedDate,
          selectedDate,
          props.reservationConfig?.storeReservationTimeSlot,
        )
      ) {
        toast.error(
          translate("SelectedReservationUnavailable") ||
            "Selected time is not in an active slot",
        );
        return;
      }

      // Validate the selected time is still available
      const timeRange =
        props.reservationConfig?.storeReservationTimeSlot ?? "11:00-21:00";
      const availableSlots = getAvailableTimeSlotsForDate(
        selectedDate,
        timeRange,
      );

      if (availableSlots.length === 0) {
        toast.error(
          translate("SelectedReservationUnavailable") ||
            "No available time slots",
        );
        return;
      }

      // Find which time range contains the selected time
      let selectedTimeRange = "";
      const selectedDateTime = new Date(selectedDate);

      for (const slot of availableSlots) {
        try {
          const [startHours, startMinutes] = slot.startTime
            .split(":")
            .map(Number);
          const [endHours, endMinutes] = slot.endTime.split(":").map(Number);

          if (
            isNaN(startHours) ||
            isNaN(startMinutes) ||
            isNaN(endHours) ||
            isNaN(endMinutes)
          ) {
            console.warn(`Invalid time format in slot:`, slot);
            continue;
          }

          const startDateTime = new Date(selectedDateTime);
          startDateTime.setHours(startHours, startMinutes, 0, 0);

          const endDateTime = new Date(selectedDateTime);
          endDateTime.setHours(endHours, endMinutes, 0, 0);

          if (
            selectedDateTime >= startDateTime &&
            selectedDateTime <= endDateTime
          ) {
            selectedTimeRange = slot.timeRange;
            break;
          }
        } catch (error) {
          console.error(`Error processing slot for confirmation:`, error);
          continue;
        }
      }

      if (!selectedTimeRange) {
        toast.error(
          translate("SelectedReservationUnavailable") ||
            "Selected time is not available",
        );
        return;
      }

      // Final validation for grace period if it's today
      if (isSameDay(selectedDate, new Date())) {
        const now = new Date();
        const firstTimeInterval = Math.max(
          0,
          Number.parseInt(
            String(
              props.reservationConfig?.storeReservationFirstInterval ?? "30",
            ),
            10,
          ),
        );
        const graceTime = addMinutes(now, firstTimeInterval);

        if (selectedDate < graceTime) {
          toast.error(
            translate("SelectedReservationUnavailable") ||
              "Selected time has passed",
          );
          return;
        }
      }

      setReservationTime(selectedTimeRange);
      setSelectedReservationDateTime(selectedDate);
      props.onClose();
    } catch (error) {
      console.error("Error confirming selection:", error);
      toast.error("Error confirming selection. Please try again.");
    }
  }, [
    selectedDate,
    props.reservationConfig,
    translate,
    setReservationTime,
    setSelectedReservationDateTime,
    props.onClose,
  ]);

  // Calendar generation functions with memoization
  const getDaysInMonth = useCallback((date: Date) => {
    if (!date || isNaN(date.getTime())) return 31;
    return new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
  }, []);

  const getFirstDayOfMonth = useCallback((date: Date) => {
    if (!date || isNaN(date.getTime())) return 0;
    return new Date(date.getFullYear(), date.getMonth(), 1).getDay();
  }, []);

  const changeMonth = useCallback(
    (increment: number) => {
      try {
        setDisplayMonth(
          new Date(
            displayMonth.getFullYear(),
            displayMonth.getMonth() + increment,
            1,
          ),
        );
      } catch (error) {
        console.error("Error changing month:", error);
      }
    },
    [displayMonth],
  );

  const generateCalendarDays = useCallback(() => {
    try {
      const daysInMonth = getDaysInMonth(displayMonth);
      const firstDay = getFirstDayOfMonth(displayMonth);
      const adjustedFirstDay = firstDay === 0 ? 6 : firstDay - 1;

      const days = Array(adjustedFirstDay)
        .fill(null)
        .map((_, i) => (
          <div key={`empty-${i}`} className="w-8 h-8 text-gray-200" />
        ));

      for (let day = 1; day <= daysInMonth; day++) {
        const date = startOfDay(
          new Date(displayMonth.getFullYear(), displayMonth.getMonth(), day),
        );
        const isSelected = selectedDate && isSameDay(date, selectedDate);
        const isAvailable = isDateAvailable(
          date,
          currentDate,
          props.reservationConfig,
        );

        days.push(
          <Button
            variant="ghost"
            key={day}
            onClick={() => isAvailable && handleDateSelection(date)}
            disabled={!isAvailable}
            className={cn(
              "w-8 h-8 rounded-full text-base font-semibold hover:bg-quaternary-foreground",
              {
                "bg-quaternary-foreground text-white": isSelected,
                "text-gray-900 hover:bg-quaternary-foreground":
                  isAvailable && !isSelected,
                "text-gray-400 cursor-not-allowed": !isAvailable,
              },
            )}
            aria-label={`${date.toDateString()}${
              isAvailable ? "" : ", not available"
            }`}
          >
            {day}
          </Button>,
        );
      }

      return days;
    } catch (error) {
      console.error("Error generating calendar days:", error);
      return [];
    }
  }, [
    displayMonth,
    selectedDate,
    currentDate,
    props.reservationConfig,
    handleDateSelection,
    getDaysInMonth,
    getFirstDayOfMonth,
  ]);

  return (
    <Sheet open={props.open} onOpenChange={props.onClose}>
      <SheetContent className="p-0 mx-auto w-full max-w-md [&::-webkit-scrollbar]:hidden [-ms-overflow-style:'none'] [scrollbar-width:none] overflow-y-auto">
        <div className="max-w-md mx-auto pb-6 bg-white overflow-y-auto shadow-lg min-h-screen">
          <div className="bg-secondary text-primary p-4 flex items-center justify-between shadow-xl">
            <SheetTrigger asChild>
              <ChevronLeft className="w-6 h-6 cursor-pointer" />
            </SheetTrigger>
            <h1 className="text-xl mr-8 flex mx-auto justify-center w-full text-center font-semibold">
              {translate("DateTimeSelectionHeader") || "Select Date & Time"}
            </h1>
          </div>

          <div>
            <div className="flex items-center justify-between">
              <div className="flex items-center p-4 text-primary">
                <img
                  src="/images/OrderCalendar.png"
                  alt="Calendar"
                  className="w-6 h-6 mr-3"
                />
                <span className="text-lg font-semibold">
                  {selectedDate && !isNaN(selectedDate.getTime())
                    ? selectedDate.toLocaleDateString("en-MY", {
                        day: "numeric",
                        month: "long",
                        year: "numeric",
                      })
                    : "Select a date"}
                </span>
              </div>
              <Button
                variant="link"
                onClick={() => setShowCalendar(!showCalendar)}
                aria-label={showCalendar ? "Hide calendar" : "Show calendar"}
              >
                <ChevronRight
                  className={`w-5 h-5 text-primary transition-transform ${
                    showCalendar ? "rotate-90" : ""
                  }`}
                />
              </Button>
            </div>

            {showCalendar && (
              <div className="mb-4 bg-gray-100 p-4">
                <div className="flex justify-between items-center text-sm text-gray-400 mb-2">
                  <Button
                    variant="link"
                    onClick={() => changeMonth(-1)}
                    aria-label="Previous month"
                  >
                    <ChevronLeft className="w-5 h-5" />
                  </Button>
                  <span className="text-base font-semibold text-gray-600">
                    {displayMonth.toLocaleDateString("en-US", {
                      month: "long",
                      year: "numeric",
                    })}
                  </span>
                  <Button
                    variant="link"
                    onClick={() => changeMonth(1)}
                    aria-label="Next month"
                  >
                    <ChevronRight className="w-5 h-5" />
                  </Button>
                </div>
                <div className="grid grid-cols-7 gap-2 text-center">
                  {DAYS_OF_WEEK.map((day) => (
                    <div
                      key={day}
                      className="text-base font-semibold text-gray-600 mt-3"
                    >
                      {day}
                    </div>
                  ))}
                  {generateCalendarDays()}
                </div>
              </div>
            )}

            <div className="px-6">
              <div className="flex flex-wrap gap-x-10 gap-y-2 text-sm text-primary mb-16">
                {[
                  { color: "bg-gray-300", label: "Full / Not Available" },
                  { color: "bg-primary", label: "Available" },
                  { color: "bg-quaternary-foreground", label: "Selected" },
                ].map(({ color, label }) => (
                  <div key={label} className="flex items-center">
                    <div
                      className={cn(`w-3 h-3 rounded-full mr-1`, color)}
                    ></div>
                    <span>{label}</span>
                  </div>
                ))}
              </div>
            </div>

            <p className="text-primary font-bold text-lg px-4">
              {translate("SelectTime") || "Select Time"}
            </p>

            <div className="border-y-[0.5px] border-gray-50 my-3">
              <TimePicker
                value={selectedDate}
                onChange={handleTimeChange}
                reservationConfig={props.reservationConfig}
              />
            </div>

            <Button
              variant="default"
              className="w-[90%] font-semibold text-lg rounded-full p-4 mt-10 disabled:opacity-70 mx-4"
              disabled={
                !selectedDate || !selectedTime || isNaN(selectedDate.getTime())
              }
              onClick={handleConfirm}
            >
              {translate("Confirm") || "Confirm"}
            </Button>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
};

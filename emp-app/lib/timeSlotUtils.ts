import { addDays } from "date-fns";

/**
 * Interface for available time slot
 */
export interface AvailableTimeSlot {
  startTime: string;
  endTime: string;
}

/**
 * Interface for the return value of extractAvailableTimeSlots
 */
export interface ExtractedTimeSlots {
  startTime: string;
  endTime: string;
  availableSlots: AvailableTimeSlot[];
  hasAvailableSlots: boolean;
}

/**
 * Default time slot configuration
 */
export const DEFAULT_TIME_SLOTS = {
  startTime: "",
  endTime: "",
  availableSlots: [] as AvailableTimeSlot[],
  hasAvailableSlots: false,
};

/**
 * Day names array for date calculations
 */
export const DAY_NAMES = [
  "Sunday",
  "Monday",
  "Tuesday",
  "Wednesday",
  "Thursday",
  "Friday",
  "Saturday",
];

/**
 * Extracts available time slots from time slot data for a specific date
 * @param timeSlotData - JSON string containing time slot data
 * @param dateIndex - Number of days from today (0 = today, 1 = tomorrow, etc.)
 * @returns Object containing start time, end time, available slots, and availability flag
 */
export const extractAvailableTimeSlots = (
  timeSlotData: string,
  dateIndex: number,
  bufferEndTime: number,
): ExtractedTimeSlots => {
  // Check for empty or invalid input first
  if (
    !timeSlotData ||
    timeSlotData.trim() === "" ||
    timeSlotData.trim() === "{}"
  ) {
    // console.warn("Empty or invalid time slot data received");
    return { ...DEFAULT_TIME_SLOTS };
  }

  try {
    // Add more validation before parsing
    if (!timeSlotData.startsWith("{") || !timeSlotData.endsWith("}")) {
      console.warn("Invalid JSON format for time slot data:", timeSlotData);
      return { ...DEFAULT_TIME_SLOTS };
    }

    const parsedData = JSON.parse(timeSlotData);

    // Add validation for parsed data structure
    if (typeof parsedData !== "object" || parsedData === null) {
      // console.warn("Parsed time slot data is not an object:", parsedData);
      return { ...DEFAULT_TIME_SLOTS };
    }

    const targetDate = addDays(new Date(), dateIndex);
    const targetDay = DAY_NAMES[targetDate.getDay()];

    const daySlots = parsedData[targetDay] || [];

    // Collect all available time slots (marked with "Y")
    const availableSlots: AvailableTimeSlot[] = [];
    for (const slot of daySlots) {
      const [timeRange, availability] = slot;
      if (availability === "Y") {
        const [startTime, endTime] = timeRange.split("-");
        // split end time
        const [endHour, endMinute] = endTime.split(":").map(Number);
        const slotEndDate = new Date(targetDate);
        slotEndDate.setHours(endHour, endMinute, 0, 0);
        // check if current time include buffer time is less than current slot end time
        if (
          new Date().getTime() + bufferEndTime * 60000 <=
          slotEndDate.getTime()
        ) {
          availableSlots.push({ startTime, endTime });
        }
      }
    }

    if (availableSlots.length === 0) {
      // If no available slots found, return default values
      return { ...DEFAULT_TIME_SLOTS };
    }

    // Get the earliest start and latest end from available slots
    const earliestStart = availableSlots.reduce((earliest, slot) => {
      return slot.startTime < earliest ? slot.startTime : earliest;
    }, availableSlots[0].startTime);

    const latestEnd = availableSlots.reduce((latest, slot) => {
      return slot.endTime > latest ? slot.endTime : latest;
    }, availableSlots[0].endTime);

    return {
      startTime: earliestStart,
      endTime: latestEnd,
      availableSlots,
      hasAvailableSlots: true,
    };
  } catch (error) {
    console.error("Error parsing time slot data:", error);
    return { ...DEFAULT_TIME_SLOTS };
  }
};

/**
 * Checks if a specific time falls within any of the available time slots
 * @param time - Time string in HH:mm format
 * @param availableSlots - Array of available time slots
 * @returns Boolean indicating if the time is available
 */
export const isTimeInAvailableSlots = (
  time: string,
  availableSlots: AvailableTimeSlot[],
): boolean => {
  if (!availableSlots || availableSlots.length === 0) {
    return false;
  }

  return availableSlots.some((slot) => {
    return time >= slot.startTime && time <= slot.endTime;
  });
};

/**
 * Checks if a specific day has any available time slots
 * @param timeSlotData - JSON string containing time slot data
 * @param dateIndex - Number of days from today
 * @returns Boolean indicating if the day has available slots
 */
export const isDayAvailable = (
  timeSlotData: string,
  dateIndex: number,
  bufferPeriod: number,
): boolean => {
  // Check for empty data before calling extractAvailableTimeSlots
  if (
    !timeSlotData ||
    timeSlotData.trim() === "" ||
    timeSlotData.trim() === "{}"
  ) {
    return false;
  }

  try {
    const extracted = extractAvailableTimeSlots(
      timeSlotData,
      dateIndex,
      bufferPeriod,
    );
    return extracted.hasAvailableSlots;
  } catch (error) {
    console.error("Error checking day availability:", error);
    return false;
  }
};

/**
 * Gets the next available time slot after a given time
 * @param currentTime - Current time in HH:mm format
 * @param availableSlots - Array of available time slots
 * @returns Next available time slot or null if none found
 */
export const getNextAvailableSlot = (
  currentTime: string,
  availableSlots: AvailableTimeSlot[],
): AvailableTimeSlot | null => {
  if (!availableSlots || availableSlots.length === 0) {
    return null;
  }

  for (const slot of availableSlots) {
    if (slot.startTime > currentTime) {
      return slot;
    }
  }

  return null;
};

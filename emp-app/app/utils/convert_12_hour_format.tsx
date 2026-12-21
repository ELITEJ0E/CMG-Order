export function convertTo12HourFormat(hours: string) {
  // eg: convert shop hours into 10:00am - 11:00pm format
  if (!hours.trim()) return "-";

  return hours
    .split(" - ")
    .map((time) => {
      let [hour, minute] = time.split(":").map(Number);
      if (isNaN(hour)) return ""; // Handle invalid times gracefully
      const period = hour >= 12 ? "pm" : "am";
      hour = hour % 12 || 12; // Convert to 12-hour format
      minute = minute !== undefined ? minute : 0;
      return `${hour}:${minute.toString().padStart(2, "0")}${period}`;
    })
    .join(" - ");
}

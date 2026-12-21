"use client"

import type React from "react"
import { useCallback, useEffect, useMemo, useRef, useState } from "react"
import { format, addMinutes, isSameDay } from "date-fns"
import { ChevronRight } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet"
import { cn } from "@/lib/utils"

export interface TimeOption {
  value: string
  label: string
}

export interface TimePickerProps {
  value: Date
  onChange: (date: Date) => void
  disabled?: boolean
  reservationConfig: any
}

const ITEM_HEIGHT = 40

// CORRECTED time calculation function
export const generateTimeOptions = (
  timeRanges: { timeRange: string; available: boolean }[],
  selectedDate: Date,
  intervalMins: number,
  storeReservationFirstInterval: number,
): TimeOption[] => {
  const options: TimeOption[] = []
  const now = new Date()
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  const selectedDay = new Date(selectedDate)
  selectedDay.setHours(0, 0, 0, 0)

  const addTimeSlot = (time: Date) => {
    options.push({
      value: format(time, "HH:mm"),
      label: format(time, "hh:mma"),
    })
  }

  timeRanges.forEach(({ timeRange, available }) => {
    if (!available) return

    const [start, end] = timeRange.split("-")
    const [startHour, startMinute] = start.split(":").map(Number)
    const [endHour, endMinute] = end.split(":").map(Number)

    const storeOpenTime = new Date(selectedDay)
    storeOpenTime.setHours(startHour, startMinute, 0, 0)

    const storeCloseTime = new Date(selectedDay)
    storeCloseTime.setHours(endHour, endMinute, 0, 0)

    if (isSameDay(selectedDay, today)) {
      if (now >= storeCloseTime) {
        return
      }

      // FIXED LOGIC: Calculate the absolute minimum time required
      const minimumRequiredTime = addMinutes(now, storeReservationFirstInterval)

      let firstAvailableTime: Date

      if (minimumRequiredTime < storeOpenTime) {
        // If minimum required time is before store opens, start from opening time
        firstAvailableTime = new Date(storeOpenTime)
      } else {
        // Start from minimum required time and align to interval boundaries
        firstAvailableTime = new Date(minimumRequiredTime)

        // Align to interval boundaries (round UP to next interval)
        const minutes = firstAvailableTime.getMinutes()
        if (minutes % intervalMins !== 0) {
          const alignedMinutes = Math.ceil(minutes / intervalMins) * intervalMins
          if (alignedMinutes >= 60) {
            firstAvailableTime.setHours(firstAvailableTime.getHours() + 1, 0, 0, 0)
          } else {
            firstAvailableTime.setMinutes(alignedMinutes, 0, 0)
          }
        }
      }

      // Ensure first available time doesn't exceed store closing
      if (firstAvailableTime > storeCloseTime) {
        return
      }

      // Generate time slots starting from the first available time
      let currentSlot = new Date(firstAvailableTime)

      while (currentSlot <= storeCloseTime) {
        // CRITICAL: Double-check each slot meets the advance booking requirement
        const timeDifferenceMinutes = (currentSlot.getTime() - now.getTime()) / (1000 * 60)

        if (timeDifferenceMinutes >= storeReservationFirstInterval) {
          addTimeSlot(currentSlot)
        }

        currentSlot = addMinutes(currentSlot, intervalMins)
      }
    } else {
      // For future dates, start from store opening time
      let currentSlot = new Date(storeOpenTime)

      while (currentSlot <= storeCloseTime) {
        addTimeSlot(currentSlot)
        currentSlot = addMinutes(currentSlot, intervalMins)
      }
    }
  })

  // Remove duplicates and sort
  const uniqueOptions = options
    .filter((option, index, self) => index === self.findIndex((o) => o.value === option.value))
    .sort((a, b) => a.value.localeCompare(b.value))

  return uniqueOptions
}

// Rest of the component remains the same as your original code...
export const TimePickerOption = ({
  options,
  onChange,
  initialValue,
  onScroll,
}: {
  options: TimeOption[]
  onChange: (value: string) => void
  initialValue: string
  onScroll?: () => void
}) => {
  const containerRef = useRef<HTMLDivElement>(null)
  const isDragging = useRef(false)
  const startY = useRef(0)
  const scrollTop = useRef(0)
  const [tempSelected, setTempSelected] = useState(initialValue)

  useEffect(() => {
    if (containerRef.current && options.length > 0) {
      const selectedIndex = options.findIndex((opt) => opt.value === initialValue)
      if (selectedIndex !== -1) {
        containerRef.current.scrollTop = selectedIndex * ITEM_HEIGHT
        setTempSelected(initialValue)
      } else {
        setTempSelected(options[0]?.value || "")
        onChange(options[0]?.value || "")
        containerRef.current.scrollTop = 0
      }
    }
  }, [initialValue, options, onChange])

  const updateSelection = useCallback(
    (scrollPosition: number) => {
      const nearestItem = Math.round(scrollPosition / ITEM_HEIGHT)
      const newValue = options[nearestItem]?.value
      if (newValue !== undefined && newValue !== tempSelected) {
        setTempSelected(newValue)
        onChange(newValue)
        if (onScroll) {
          onScroll()
        }
      }
    },
    [options, onChange, tempSelected, onScroll],
  )

  const handleTouchStart = (e: React.TouchEvent<HTMLDivElement>) => {
    isDragging.current = true
    startY.current = e.touches[0].clientY
    scrollTop.current = containerRef.current?.scrollTop || 0
  }

  const handleTouchMove = useCallback(
    (e: TouchEvent) => {
      if (!isDragging.current || !containerRef.current) return
      const deltaY = e.touches[0].clientY - startY.current
      const newScrollTop = scrollTop.current - deltaY * 0.5
      containerRef.current.scrollTop = newScrollTop
      updateSelection(newScrollTop)
    },
    [updateSelection],
  )

  const handleTouchEnd = useCallback(() => {
    if (!containerRef.current) return
    isDragging.current = false
    const currentScroll = containerRef.current.scrollTop
    const nearestItem = Math.round(currentScroll / ITEM_HEIGHT)
    containerRef.current.scrollTop = nearestItem * ITEM_HEIGHT
    updateSelection(nearestItem * ITEM_HEIGHT)
  }, [updateSelection])

  const handleWheel = useCallback(
    (e: WheelEvent) => {
      if (!containerRef.current) return
      const currentIndex = Math.round(containerRef.current.scrollTop / ITEM_HEIGHT)
      const newIndex = e.deltaY > 0 ? Math.min(currentIndex + 1, options.length - 1) : Math.max(currentIndex - 1, 0)

      containerRef.current.scrollTo({
        top: newIndex * ITEM_HEIGHT,
        behavior: "smooth",
      })
      updateSelection(newIndex * ITEM_HEIGHT)
    },
    [options.length, updateSelection],
  )

  useEffect(() => {
    const element = containerRef.current
    if (!element) return

    element.addEventListener("touchmove", handleTouchMove, { passive: true })
    element.addEventListener("touchend", handleTouchEnd, { passive: true })
    element.addEventListener("wheel", handleWheel, { passive: true })

    return () => {
      element.removeEventListener("touchmove", handleTouchMove)
      element.removeEventListener("touchend", handleTouchEnd)
      element.removeEventListener("wheel", handleWheel)
    }
  }, [handleTouchMove, handleTouchEnd, handleWheel])

  const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
    const scrollPosition = (e.target as HTMLDivElement).scrollTop
    updateSelection(scrollPosition)
  }

  return (
    <div className="relative w-full h-[120px] overflow-hidden">
      <div className="absolute top-0 w-full h-10 bg-gradient-to-b from-white to-transparent pointer-events-none z-20" />
      <div className="absolute bottom-0 w-full h-10 bg-gradient-to-t from-white to-transparent pointer-events-none z-20" />
      <div
        ref={containerRef}
        className="h-full overflow-y-auto scrollbar-hide"
        onScroll={handleScroll}
        style={{
          scrollbarWidth: "none",
          msOverflowStyle: "none",
          scrollSnapType: "y mandatory",
          touchAction: "pan-y",
        }}
        onTouchStart={handleTouchStart}
      >
        <div className="py-[40px]">
          {options.map((opt) => (
            <div
              key={opt.value}
              className={cn(
                "w-full h-10 flex items-center justify-center scroll-snap-align-center relative z-30",
                tempSelected === opt.value ? "text-primary font-medium" : "text-gray-500",
              )}
              style={{ scrollSnapAlign: "center" }}
            >
              {opt.label}
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

// Keep your existing getTimeRangeForDate function and TimePicker component...
export const getTimeRangeForDate = (date: Date, rawTimeData: any) => {
  if (!rawTimeData) {
    return [{ timeRange: "11:00-21:00", available: true }]
  }

  let timeData

  if (typeof rawTimeData === "string") {
    try {
      if (rawTimeData.includes("-") && !rawTimeData.includes("{")) {
        return [{ timeRange: rawTimeData, available: true }]
      }
      timeData = JSON.parse(rawTimeData)
    } catch (error) {
      return [{ timeRange: rawTimeData, available: true }]
    }
  } else {
    timeData = rawTimeData
  }

  const dayName = date.toLocaleDateString("en-US", { weekday: "long" }).trim()
  const normalizedDayName = dayName.charAt(0).toUpperCase() + dayName.slice(1).toLowerCase()

  if (!timeData[normalizedDayName]) {
    return [{ timeRange: "11:00-21:00", available: true }]
  }

  if (Array.isArray(timeData[normalizedDayName]) && Array.isArray(timeData[normalizedDayName][0])) {
    const result = timeData[normalizedDayName].map((slot) => ({
      timeRange: slot[0],
      available: slot[1] === "Y",
    }))
    return result
  }

  if (Array.isArray(timeData[normalizedDayName])) {
    return [
      {
        timeRange: (timeData[normalizedDayName][0] as string) || "11:00-21:00",
        available: true,
      },
    ]
  } else {
    return [
      {
        timeRange: (timeData[normalizedDayName] as string) || "11:00-21:00",
        available: true,
      },
    ]
  }
}

const TimePicker: React.FC<TimePickerProps> = ({ value = new Date(), onChange, disabled, reservationConfig }) => {
  const [open, setOpen] = useState(false)
  const valueDate = new Date(value)
  const selectedDay = new Date(valueDate)

  const [tempTime, setTempTime] = useState(() => {
    return format(value, "HH:mm")
  })

  useEffect(() => {
    setTempTime(format(value, "HH:mm"))
  }, [value])

  const timeRange = reservationConfig?.storeReservationTimeSlot ?? "11:00-21:00"
  const timeRanges = getTimeRangeForDate(selectedDay, timeRange)
  const storeReservationFirstInterval = Number.parseInt(reservationConfig?.storeReservationFirstInterval || "30", 10)
  const intervalMins = Number.parseInt(reservationConfig?.storeReservationInterval || "30", 10)

  const timeOptions = generateTimeOptions(timeRanges, selectedDay, intervalMins, storeReservationFirstInterval)

  const handleConfirm = useCallback(() => {
    if (selectedDay) {
      const currentTime = new Date()
      let finalDate = new Date(selectedDay)

      if (tempTime === "asap") {
        finalDate = addMinutes(new Date(), 0)
      } else {
        const [hours, minutes] = tempTime.split(":").map(Number)
        finalDate = new Date(selectedDay)
        finalDate.setHours(hours, minutes, 0, 0)
      }

      // Additional validation: ensure selected time meets advance booking requirement
      if (isSameDay(selectedDay, new Date())) {
        const timeDifferenceMinutes = (finalDate.getTime() - currentTime.getTime()) / (1000 * 60)
        if (timeDifferenceMinutes < storeReservationFirstInterval) {
          console.error(
            `Selected time does not meet ${storeReservationFirstInterval}-minute advance booking requirement`,
          )
          return
        }
      }

      onChange(finalDate)
      setOpen(false)
    }
  }, [tempTime, selectedDay, onChange, reservationConfig, storeReservationFirstInterval])

  const displayTime = useMemo(() => {
    if (value) {
      return format(value, "hh:mm a")
    }
    return ""
  }, [value])

  return (
    <Sheet
      open={open}
      onOpenChange={(newOpen) => {
        setOpen(newOpen)
        if (newOpen) {
          setTempTime(format(value, "HH:mm"))
        }
      }}
    >
      <SheetTrigger asChild>
        <div className="flex items-center justify-between">
          <div className="flex items-center p-4">
            <img src="/images/ReservationTime2.svg" alt="" className="mr-3 w-6 h-6" />
            <span className="text-primary text-lg">{displayTime}</span>
          </div>
          <Button
            variant="link"
            className={`flex items-center py-4 text-lg font-normal ${disabled ? "opacity-50 cursor-not-allowed" : ""}`}
            disabled={disabled}
          >
            <div className="ml-auto text-primary">
              <ChevronRight size={16} />
            </div>
          </Button>
        </div>
      </SheetTrigger>
      <SheetContent side="bottom" className="h-fit max-w-md mx-auto pb-10 bg-white rounded-t-10">
        <SheetHeader>
          <SheetTitle className="text-primary flex justify-center mb-3">Select Time</SheetTitle>
        </SheetHeader>
        <div className="pt-4 text-center text-muted-foreground border-t border-white">Choose a reservation time</div>
        <div className="flex justify-center items-center text-primary relative">
          <div className="absolute left-1/2 top-10 -translate-x-1/2 w-[calc(100%-50px)] h-[40px] bg-secondary rounded-lg z-10" />
          {timeOptions.length > 0 ? (
            <TimePickerOption options={timeOptions} onChange={(value) => setTempTime(value)} initialValue={tempTime} />
          ) : (
            <div className="py-10 text-center text-gray-500">No available time slots for this date</div>
          )}
        </div>
        <Button
          onClick={handleConfirm}
          variant={"default"}
          className="w-full font-semibold text-lg rounded-full p-4 mt-10 disabled:opacity-70"
          disabled={timeOptions.length === 0}
        >
          Confirm
        </Button>
      </SheetContent>
    </Sheet>
  )
}

export default TimePicker

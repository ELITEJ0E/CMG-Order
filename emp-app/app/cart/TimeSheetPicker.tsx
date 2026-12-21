import React, { useCallback, useEffect, useRef, useState } from "react";
import { format, addDays, addMinutes, isBefore, isSameDay } from "date-fns";
import { ChevronRight, ChevronDown, Clock } from "lucide-react";
import { Button } from "@/components/ui/button";
import { toast } from "sonner";
import {
  Sheet,
  SheetContent,
  SheetFooter,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@/components/ui/sheet";
import { cn } from "@/lib/utils";
import { useAppContext } from "../context/AppContext";
import { useTranslation } from "../context/LanguageContext/useTranslation";

interface TimeOption {
  value: number | string;
  label: string;
}

const ITEM_HEIGHT = 40;

const ScrollPickerOption = ({
  options,
  onChange,
  initialValue,
}: {
  options: TimeOption[];
  onChange: (value: number | string) => void;
  initialValue: number | string;
}) => {
  const containerRef = useRef<HTMLDivElement>(null);
  const isDragging = useRef(false);
  const startY = useRef(0);
  const scrollTop = useRef(0);
  const [tempSelected, setTempSelected] = useState(initialValue);

  useEffect(() => {
    if (containerRef.current) {
      const selectedIndex = options.findIndex(
        (opt) => opt.value === initialValue,
      );
      containerRef.current.scrollTop = selectedIndex * ITEM_HEIGHT;
    }
  }, [initialValue, options]);

  const updateSelection = (scrollPosition: number) => {
    const nearestItem = Math.round(scrollPosition / ITEM_HEIGHT);
    const newValue = options[nearestItem]?.value;
    if (newValue !== undefined) {
      setTempSelected(newValue);
      onChange(newValue);
    }
  };

  const handleTouchStart = (e: React.TouchEvent<HTMLDivElement>) => {
    isDragging.current = true;
    startY.current = e.touches[0].clientY;
    scrollTop.current = containerRef.current?.scrollTop || 0;
  };

  const handleTouchMove = useCallback((e: TouchEvent) => {
    if (!isDragging.current || !containerRef.current) return;

    const deltaY = e.touches[0].clientY - startY.current;
    const newScrollTop = scrollTop.current - deltaY;
    containerRef.current.scrollTop = newScrollTop;
    updateSelection(newScrollTop);
  }, []);

  const handleTouchEnd = useCallback(() => {
    if (!containerRef.current) return;

    isDragging.current = false;
    const currentScroll = containerRef.current.scrollTop;
    const nearestItem = Math.round(currentScroll / ITEM_HEIGHT);
    containerRef.current.scrollTop = nearestItem * ITEM_HEIGHT;
    updateSelection(nearestItem * ITEM_HEIGHT);
  }, []);

  useEffect(() => {
    const element = containerRef.current;
    if (!element) return;

    element.addEventListener("touchmove", handleTouchMove, { passive: true });
    element.addEventListener("touchend", handleTouchEnd, { passive: true });

    return () => {
      element.removeEventListener("touchmove", handleTouchMove);
      element.removeEventListener("touchend", handleTouchEnd);
    };
  }, [handleTouchMove, handleTouchEnd]);

  const handleWheel = useCallback(
    (e: WheelEvent) => {
      if (!containerRef.current) return;

      const currentIndex = Math.round(
        containerRef.current.scrollTop / ITEM_HEIGHT,
      );
      const newIndex =
        e.deltaY > 0
          ? Math.min(currentIndex + 1, options.length - 1)
          : Math.max(currentIndex - 1, 0);

      containerRef.current.scrollTop = newIndex * ITEM_HEIGHT;
      updateSelection(newIndex * ITEM_HEIGHT);
    },
    [options.length],
  );

  useEffect(() => {
    const element = containerRef.current;
    if (!element) return;

    element.addEventListener("wheel", handleWheel, { passive: true });

    return () => {
      element.removeEventListener("wheel", handleWheel);
    };
  }, [handleWheel]);

  const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
    const scrollPosition = (e.target as HTMLDivElement).scrollTop;
    updateSelection(scrollPosition);
  };

  return (
    <div className="relative w-28 h-[120px] overflow-hidden">
      <div className="absolute top-0 w-full h-10 bg-gradient-to-b from-white to-transparent pointer-events-none z-20" />
      <div className="absolute bottom-0 w-full h-10 bg-gradient-to-t from-white to-transparent pointer-events-none z-20" />

      <div
        ref={containerRef}
        className="h-full overflow-y-auto scrollbar-hide"
        style={{
          scrollbarWidth: "none",
          msOverflowStyle: "none",
          scrollSnapType: "y mandatory",
          touchAction: "pan-y",
        }}
        onTouchStart={handleTouchStart}
        onScroll={handleScroll}
      >
        <div className="py-[40px]">
          {options.map((opt) => (
            <div
              key={opt.value}
              className={cn(
                "w-full h-10 flex items-center justify-center scroll-snap-align-center relative z-30",
                tempSelected === opt.value
                  ? "text-primary font-medium"
                  : "text-gray-500",
              )}
              style={{ scrollSnapAlign: "center" }}
            >
              {opt.label}
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

export default function TimeSheetPicker({
  value = new Date(),
  onChange,
  disabled,
}: {
  value: Date;
  onChange: (date: Date) => void;
  disabled?: boolean;
}) {
  const [open, setOpen] = useState(false);
  const [tempDate, setTempDate] = useState(0);
  const [tempTime, setTempTime] = useState("asap");
  const [selectedDate, setSelectedDate] = useState(value);
  const [selectedTime, setSelectedTime] = useState("asap");
  const { orderType, selectedDateTime } = useAppContext();

  const { translate } = useTranslation();

  const dateOptions: TimeOption[] = Array.from({ length: 7 }, (_, i) => ({
    value: i,
    label: format(addDays(new Date(), i), "EEE, do MMM"),
  }));

  const timeOptions: TimeOption[] = [
    { value: "asap", label: translate("ASAP") },
    { value: "20min", label: `20 ${translate("mins")}` },
    { value: "30min", label: `30 ${translate("mins")}` },
    { value: "45min", label: `45 ${translate("mins")}` },
    { value: "60min", label: `60 ${translate("mins")}` },
  ];

  const handleConfirm = useCallback(() => {
    const baseDate = addDays(new Date(), tempDate);
    let finalDate = baseDate;

    if (tempTime === "asap") {
      finalDate = addMinutes(baseDate, 0);
    } else {
      const minutes = parseInt(tempTime.replace("min", ""));
      finalDate = addMinutes(baseDate, minutes);
    }

    onChange(finalDate);
    setSelectedDate(finalDate);
    setSelectedTime(tempTime);
    setOpen(false);
  }, [tempDate, tempTime, onChange]);

  const handleTimeChange = useCallback(() => {
    const baseDate = addDays(new Date(), tempDate);
    let finalDate = baseDate;

    if (tempTime === "asap") {
      finalDate = addMinutes(baseDate, 0);
    } else {
      const minutes = parseInt(tempTime.replace("min", ""));
      finalDate = addMinutes(baseDate, minutes);
    }

    onChange(finalDate);
    setOpen(false);
  }, [tempDate, tempTime, onChange]);

  const displayDate = format(value, "d MMM");
  const displayTime =
    timeOptions.find((opt) => opt.value === tempTime)?.label || "ASAP";

  return (
    <Sheet
      open={open}
      onOpenChange={(newOpen) => {
        if (!newOpen) {
          handleTimeChange();
        }
        setOpen(newOpen);
      }}
    >
      <SheetTrigger asChild>
        <div className="flex flex-row justify-between items-center bg-white py-4 px-6 mt-3">
          <div className="flex flex-col">
            <div className="flex items-center gap-2 mb-1">
              <img
                src="/images/OrderCalendar.png"
                alt="Calendar icon"
                className="w-6 h-6"
              />
              <span className="font-bold text-primary items-center text-lg my-1">
                Date & Time
              </span>
            </div>
            <div
              className="text-tertiary-foreground font-bold text-base"
              style={{ wordSpacing: "0.2em" }}
            >
              {selectedDateTime &&
                format(selectedDateTime, "yyyy-MM-dd hh:mm aa")}
            </div>
          </div>
          <div className="flex justify-center items-center pl-3">
            <ChevronRight className="size-6 text-primary" />
          </div>
        </div>
      </SheetTrigger>
      <SheetContent
        side="bottom"
        className="h-fit max-w-md mx-auto pb-10 bg-white rounded-t-[40px] overflow-hidden"
      >
        <SheetHeader>
          <SheetTitle className="text-primary flex justify-center mb-3">
            Select Date & Time
          </SheetTitle>
        </SheetHeader>
        <div className="pt-4 text-center text-muted-foreground border-t border-white">
          Choose a pickup date and time
        </div>
        <div className="flex justify-center items-center mt-4 text-primary relative">
          <div className="absolute left-1/2 top-10 -translate-x-1/2 w-[calc(100%-40px)] h-[40px] bg-secondary rounded-lg z-10" />

          <ScrollPickerOption
            options={dateOptions}
            onChange={(value) => setTempDate(value as number)}
            initialValue={tempDate}
          />
          <div className="mx-4">
            <ScrollPickerOption
              options={timeOptions}
              onChange={(value) => setTempTime(value as string)}
              initialValue={tempTime}
            />
          </div>
        </div>
        <SheetFooter className="mt-4 flex justify-center items-center">
          <Button
            onClick={handleConfirm}
            variant={"secondary"}
            className="w-3/4 rounded-full"
          >
            Confirm
          </Button>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  );
}

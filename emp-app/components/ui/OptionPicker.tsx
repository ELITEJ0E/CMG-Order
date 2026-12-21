"use client";

import React from "react";
import { X } from "lucide-react";
import { Button } from "@/components/ui/button";

const ITEM_HEIGHT = 48;
const VISIBLE_ITEMS = 7;

export interface PickerOption {
  value: string;
  label: string;
}

const ScrollPicker: React.FC<{
  options: PickerOption[];
  value: string;
  onChange: (value: string) => void;
}> = ({ options, value, onChange }) => {
  const containerRef = React.useRef<HTMLDivElement>(null);
  const wrapperRef = React.useRef<HTMLDivElement>(null);
  const isScrollingRef = React.useRef(false);
  const userInteractingRef = React.useRef(false);
  const scrollTimeoutRef = React.useRef<ReturnType<typeof setTimeout> | null>(
    null,
  );
  const [containerHeight, setContainerHeight] = React.useState(
    ITEM_HEIGHT * VISIBLE_ITEMS,
  );
  const [liveIndex, setLiveIndex] = React.useState(() =>
    Math.max(0, options.findIndex((option) => option.value === value)),
  );

  React.useLayoutEffect(() => {
    const element = wrapperRef.current;
    if (!element) return;

    const rect = element.getBoundingClientRect();
    if (rect.height > 0) setContainerHeight(rect.height);

    const resizeObserver = new ResizeObserver(([entry]) => {
      setContainerHeight(entry.contentRect.height);
    });
    resizeObserver.observe(element);
    return () => resizeObserver.disconnect();
  }, []);

  React.useEffect(() => {
    if (!containerRef.current || isScrollingRef.current) return;

    const index = options.findIndex((option) => option.value === value);
    if (index !== -1) {
      containerRef.current.scrollTo({
        top: index * ITEM_HEIGHT,
        behavior: "instant",
      });
      setLiveIndex(index);
    }
  }, [value, options, containerHeight]);

  React.useEffect(() => {
    return () => {
      if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);
    };
  }, []);

  const padding = (containerHeight - ITEM_HEIGHT) / 2;

  const markUserInteraction = () => {
    userInteractingRef.current = true;
  };

  const handleScroll = (event: React.UIEvent<HTMLDivElement>) => {
    if (!userInteractingRef.current) return;

    isScrollingRef.current = true;
    const index = Math.round(event.currentTarget.scrollTop / ITEM_HEIGHT);
    setLiveIndex(Math.max(0, Math.min(index, options.length - 1)));

    if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);
    scrollTimeoutRef.current = setTimeout(() => {
      isScrollingRef.current = false;
      userInteractingRef.current = false;

      const element = containerRef.current;
      if (!element) return;
      const settledIndex = Math.round(element.scrollTop / ITEM_HEIGHT);
      const settledValue = options[
        Math.max(0, Math.min(settledIndex, options.length - 1))
      ]?.value;
      if (settledValue && settledValue !== value) onChange(settledValue);
    }, 150);
  };

  return (
    <div ref={wrapperRef} className="relative h-full min-h-[200px] w-full">
      <div
        className="absolute left-0 right-0 rounded-xl pointer-events-none z-0 bg-tertiary/20"
        style={{ height: ITEM_HEIGHT, top: padding }}
      />
      <div className="absolute top-0 left-0 right-0 h-20 bg-gradient-to-b from-primary via-primary/90 to-transparent z-10 pointer-events-none" />
      <div className="absolute bottom-0 left-0 right-0 h-20 bg-gradient-to-t from-primary via-primary/90 to-transparent z-10 pointer-events-none" />
      <div
        ref={containerRef}
        onScroll={handleScroll}
        onPointerDown={markUserInteraction}
        onTouchStart={markUserInteraction}
        onWheel={markUserInteraction}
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
              onChange(option.value);
            }}
            className={`flex w-full items-center justify-center snap-center cursor-pointer transition-all text-lg ${
              liveIndex === index
                ? "text-primary-foreground font-semibold scale-110"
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

export const OptionPickerSheet: React.FC<{
  isOpen: boolean;
  onClose: () => void;
  title: string;
  options: PickerOption[];
  selectedValue: string;
  onSelect: (value: string) => void;
  confirmText?: string;
}> = ({
  isOpen,
  onClose,
  title,
  options,
  selectedValue,
  onSelect,
  confirmText = "Confirm",
}) => {
  const [mounted, setMounted] = React.useState(false);
  const [visible, setVisible] = React.useState(false);
  const [draftValue, setDraftValue] = React.useState(selectedValue);

  React.useEffect(() => {
    if (isOpen) {
      setDraftValue(selectedValue || options[0]?.value || "");
    }
  }, [isOpen, options, selectedValue]);

  React.useEffect(() => {
    if (isOpen) {
      setMounted(true);
      requestAnimationFrame(() =>
        requestAnimationFrame(() => setVisible(true)),
      );
    } else {
      setVisible(false);
      setTimeout(() => setMounted(false), 500);
    }
  }, [isOpen]);

  if (!mounted) return null;

  const effectiveDraftValue = draftValue || options[0]?.value || "";

  return (
    <div className="fixed inset-0 z-[60] flex items-end justify-center pointer-events-none">
      <div
        className={`fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-500 pointer-events-auto ${visible ? "opacity-100" : "opacity-0"}`}
        onClick={onClose}
      />
      <div
        className={`w-full max-w-md bg-primary rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500 h-[min(56vh,32rem)] ${visible ? "translate-y-0" : "translate-y-full"}`}
      >
        <div className="flex min-h-0 flex-1 flex-col overflow-hidden p-6 pb-4">
          <div className="flex items-center justify-between mb-2">
            <h3 className="text-xl font-semibold text-primary-foreground">
              {title}
            </h3>
            <Button
              type="button"
              onClick={onClose}
              className="p-3 bg-gray-100 hover:bg-gray-200 rounded-full"
            >
              <X className="w-5 h-5" />
            </Button>
          </div>
          <div className="min-h-[220px] flex-1">
            <ScrollPicker
              options={options}
              value={effectiveDraftValue}
              onChange={setDraftValue}
            />
          </div>
        </div>
        <div className="shrink-0 p-6 pt-0 border-t border-gray-100 bg-primary rounded-b-3xl">
          <Button
            type="button"
            variant="tertiary"
            onClick={() => {
              if (effectiveDraftValue) onSelect(effectiveDraftValue);
              onClose();
            }}
            className="w-full py-7 rounded-full text-lg font-semibold"
          >
            {confirmText}
          </Button>
        </div>
      </div>
    </div>
  );
};

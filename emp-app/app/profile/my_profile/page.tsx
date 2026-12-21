"use client";

import { useRouter } from "next/navigation";
import { ChevronLeft, ChevronDown, X } from "lucide-react";
import { useContext, useState, useRef, useEffect, useMemo } from "react";
import { ThemeContext } from "@/app/context/ThemeContext";
import { Button } from "@/components/ui/button";

const ITEM_HEIGHT = 48;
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

  useEffect(() => {
    const el = wrapperRef.current;
    if (!el) return;
    const ro = new ResizeObserver(([entry]) => {
      setContainerHeight(entry.contentRect.height);
    });
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  useEffect(() => {
    if (containerRef.current && !isScrollingRef.current) {
      const index = options.findIndex((o) => o.value === value);
      if (index !== -1) {
        const targetTop = index * ITEM_HEIGHT;
        if (Math.abs(containerRef.current.scrollTop - targetTop) > 1) {
          containerRef.current.scrollTo({
            top: targetTop,
            behavior: "instant",
          });
        }
      }
    }
  }, [value, options]);

  const handleScroll = (e: React.UIEvent<HTMLDivElement>) => {
    isScrollingRef.current = true;
    if (scrollTimeoutRef.current) clearTimeout(scrollTimeoutRef.current);

    const scrollTop = e.currentTarget.scrollTop;
    const index = Math.round(scrollTop / ITEM_HEIGHT);
    const validIndex = Math.max(0, Math.min(index, options.length - 1));

    if (options[validIndex] && options[validIndex].value !== value) {
      onChange(options[validIndex].value);
    }

    scrollTimeoutRef.current = setTimeout(() => {
      isScrollingRef.current = false;
    }, 100);
  };

  const handleClick = (index: number) => {
    if (containerRef.current) {
      containerRef.current.scrollTo({
        top: index * ITEM_HEIGHT,
        behavior: "smooth",
      });
      onChange(options[index].value);
    }
  };

  const padding = (containerHeight - ITEM_HEIGHT) / 2;

  return (
    <div ref={wrapperRef} className="relative h-full min-h-[200px] w-full">
      <div
        className="absolute left-0 right-0 rounded-xl pointer-events-none z-0 bg-tertiary/20"
        style={{
          height: ITEM_HEIGHT,
          top: padding,
        }}
      />

      <div className="absolute top-0 left-0 right-0 h-20 bg-gradient-to-b from-primary via-primary/90 to-transparent z-10 pointer-events-none" />
      <div className="absolute bottom-0 left-0 right-0 h-20 bg-gradient-to-t from-primary via-primary/90 to-transparent z-10 pointer-events-none" />

      <div
        ref={containerRef}
        onScroll={handleScroll}
        className="h-full overflow-y-auto scrollbar-hide snap-y snap-mandatory relative z-20"
        style={{ scrollBehavior: "auto" }}
      >
        <div style={{ height: padding }} />

        {options.map((option, index) => (
          <div
            key={option.value}
            onClick={() => handleClick(index)}
            className={`flex items-center justify-center snap-center cursor-pointer transition-all duration-200 text-lg ${
              value === option.value
                ? "text-primary-foreground font-bold scale-110"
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

interface OptionSheetProps {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  options: Option[];
  selectedValue: string;
  onSelect: (value: string) => void;
  confirmText?: string;
}

const OptionSheet: React.FC<OptionSheetProps> = ({
  isOpen,
  onClose,
  title,
  options,
  selectedValue,
  onSelect,
  confirmText = "Confirm",
}) => {
  const [isMounted, setIsMounted] = useState(false);
  const [isVisible, setIsVisible] = useState(false);

  useEffect(() => {
    if (isOpen && options.length > 0) {
      if (!selectedValue) {
        onSelect(options[0].value);
      }
    }
  }, [isOpen]);

  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape" && isOpen) {
        onClose();
      }
    };

    document.addEventListener("keydown", handleKeyDown);
    return () => document.removeEventListener("keydown", handleKeyDown);
  }, [isOpen, onClose]);

  useEffect(() => {
    if (isOpen) {
      setIsMounted(true);
      requestAnimationFrame(() => {
        requestAnimationFrame(() => {
          setIsVisible(true);
        });
      });
    } else {
      setIsVisible(false);
      const timer = setTimeout(() => {
        setIsMounted(false);
      }, 500);
      return () => clearTimeout(timer);
    }
  }, [isOpen]);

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
            className={`w-full max-w-md bg-primary rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500 h-[min(56vh,32rem)] max-h-[85dvh] min-h-[300px] ${
              isVisible ? "translate-y-0" : "translate-y-full"
            }`}
            style={{
              transitionTimingFunction: "cubic-bezier(0.32, 0.72, 0, 1)",
            }}
          >
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden p-6 pb-4">
              <div className="flex items-center justify-between mb-2">
                <h3 className="text-xl font-bold text-primary-foreground">
                  {title}
                </h3>
                <Button
                  type="button"
                  onClick={onClose}
                  className="p-3 bg-gray-100 hover:bg-gray-200 rounded-full transition-colors"
                >
                  <X className="w-5 h-5" />
                </Button>
              </div>

              <div className="min-h-[220px] flex-1 basis-0">
                <ScrollPicker
                  options={options}
                  value={selectedValue}
                  onChange={onSelect}
                />
              </div>
            </div>

            <div className="shrink-0 p-6 pt-0 border-t border-gray-100 bg-primary rounded-b-3xl">
              <Button
                type="button"
                variant="tertiary"
                onClick={onClose}
                className="w-full py-7 rounded-full text-lg font-bold"
              >
                {confirmText}
              </Button>
            </div>
          </div>
        </div>
      )}
    </>
  );
};

export default function CompleteProfilePage() {
  const router = useRouter();
  const theme = useContext(ThemeContext);

  const [genderSheetOpen, setGenderSheetOpen] = useState(false);
  const [stateSheetOpen, setStateSheetOpen] = useState(false);
  const [districtSheetOpen, setDistrictSheetOpen] = useState(false);
  const [incomeSheetOpen, setIncomeSheetOpen] = useState(false);

  const [selectedGender, setSelectedGender] = useState("");
  const [selectedState, setSelectedState] = useState("");
  const [selectedDistrict, setSelectedDistrict] = useState("");
  const [selectedIncome, setSelectedIncome] = useState("");

  const getLabelByValue = (options: Option[], value: string) =>
    options.find((o) => o.value === value)?.label ?? "";

  const genderOptions = useMemo(
    () => [
      { value: "male", label: "Male" },
      { value: "female", label: "Female" },
      { value: "other", label: "Other" },
    ],
    [],
  );

  const stateOptions = useMemo(
    () => [
      { value: "selangor", label: "Selangor" },
      { value: "kl", label: "Kuala Lumpur" },
      { value: "penang", label: "Penang" },
      { value: "johor", label: "Johor" },
      { value: "kedah", label: "Kedah" },
      { value: "sabah", label: "Sabah" },
      { value: "sarawak", label: "Sarawak" },
    ],
    [],
  );

  const districtOptions = useMemo(
    () => [
      { value: "pj", label: "Petaling Jaya" },
      { value: "subang", label: "Subang Jaya" },
      { value: "damansara", label: "Damansara" },
      { value: "klang", label: "Klang" },
      { value: "shahalam", label: "Shah Alam" },
      { value: "cheras", label: "Cheras" },
      { value: "ampang", label: "Ampang" },
    ],
    [],
  );

  const incomeOptions = useMemo(
    () => [
      { value: "low", label: "Below RM1,700" },
      { value: "mid", label: "RM1,701 - RM2,999" },
      { value: "mid-high", label: "RM3,000 - RM4,999" },
      { value: "high", label: "RM5,000 - RM7,999" },
      { value: "premium", label: "Above RM10,000" },
    ],
    [],
  );

  return (
    <div className="flex flex-col mx-auto w-full max-w-md h-screen bg-primary relative overflow-hidden">
      <div className="flex-1 overflow-y-auto scrollbar-hide">
        <header className="bg-tertiary px-4 py-4 flex items-center text-primary sticky top-0 z-10">
          <button
            type="button"
            onClick={() => router.back()}
            className="p-1 mr-4"
          >
            <ChevronLeft size={24} />
          </button>
          <div className="flex-1 flex justify-center pr-8">
            <div className="flex items-center">
              <span className="text-tertiary-foreground font-bold italic text-2xl tracking-tighter">
                SUBWAY
              </span>
              <span className="text-primary font-bold italic text-2xl tracking-tighter">
                ®
              </span>
            </div>
          </div>
        </header>
        <div className="bg-tertiary pb-6 flex justify-center">
          <span className="text-primary font-medium tracking-[0.2em] text-sm">
            REWARDS
          </span>
        </div>

        <main className="flex-1 px-6 py-8">
          <h1 className="text-center text-3xl font-bold text-primary-foreground mb-4">
            Complete Your Profile
          </h1>
          <p className="text-center text-primary-foreground font-medium text-lg leading-snug mb-8">
            Finish setting up your profile now to receive a 100 points reward!
          </p>

          <div className="bg-gray-50 rounded-2xl p-4 mb-8">
            <div className="flex items-center justify-between mb-3">
              <span className="text-[#1A1A1A] font-bold">Profile 20%</span>
              <div className="flex items-center gap-1.5">
                <img src={theme?.data?.pointIcon} alt="Subway Logo" />
                <span className="text-primary-foreground font-bold text-xs">
                  Get 100 Points
                </span>
              </div>
            </div>
            <div className="h-2.5 w-full bg-primary rounded-full overflow-hidden">
              <div className="h-full bg-gradient-to-r from-[#76D72F] to-tertiary w-[20%] rounded-full" />
            </div>
          </div>

          <form className="space-y-6" onSubmit={(e) => e.preventDefault()}>
            <div>
              <label className="block text-primary-foreground font-bold text-base mb-2">
                Gender *
              </label>
              <Button
                type="button"
                variant="outline"
                onClick={() => setGenderSheetOpen(true)}
                className="w-full flex items-center justify-between bg-primary border-2 border-tertiary rounded-xl px-4 py-3.5 h-auto hover:bg-primary"
              >
                <span
                  className={
                    selectedGender
                      ? "text-primary-foreground font-medium"
                      : "text-gray-400 font-medium"
                  }
                >
                  {getLabelByValue(genderOptions, selectedGender) ||
                    "Choose your gender"}
                </span>
                <ChevronDown size={20} className="text-primary-foreground" />
              </Button>
            </div>

            <div>
              <label className="block text-primary-foreground font-bold text-base mb-2">
                Email*
              </label>
              <input
                type="email"
                placeholder="Enter your email address"
                className="w-full bg-primary border border-gray-300 rounded-xl px-4 py-3.5 text-primary-foreground placeholder:text-gray-400 focus:outline-none focus:border-tertiary focus:ring-1 focus:ring-tertiary"
              />
            </div>

            <div>
              <label className="block text-primary-foreground font-bold text-base mb-2">
                Where do you live? *
              </label>
              <div className="space-y-3">
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => setStateSheetOpen(true)}
                  className="w-full flex items-center justify-between bg-primary border border-gray-300 rounded-xl px-4 py-3.5 h-auto hover:bg-primary"
                >
                  <span
                    className={
                      selectedState
                        ? "text-primary-foreground font-medium"
                        : "text-gray-400 font-medium"
                    }
                  >
                    {getLabelByValue(stateOptions, selectedState) || "State"}
                  </span>
                  <ChevronDown size={20} className="text-primary-foreground" />
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => setDistrictSheetOpen(true)}
                  className="w-full flex items-center justify-between bg-primary border border-gray-300 rounded-xl px-4 py-3.5 h-auto hover:bg-primary"
                >
                  <span
                    className={
                      selectedDistrict
                        ? "text-primary-foreground font-medium"
                        : "text-gray-400 font-medium"
                    }
                  >
                    {getLabelByValue(districtOptions, selectedDistrict) ||
                      "District"}
                  </span>
                  <ChevronDown size={20} className="text-primary-foreground" />
                </Button>
              </div>
            </div>

            <div>
              <label className="block text-primary-foreground font-bold text-base mb-2">
                Income range*
              </label>
              <Button
                type="button"
                variant="outline"
                onClick={() => setIncomeSheetOpen(true)}
                className="w-full flex items-center justify-between bg-primary border border-gray-300 rounded-xl px-4 py-3.5 h-auto hover:bg-primary"
              >
                <span
                  className={
                    selectedIncome
                      ? "text-primary-foreground font-medium"
                      : "text-gray-400 font-medium"
                  }
                >
                  {getLabelByValue(incomeOptions, selectedIncome) ||
                    "Your income range"}
                </span>
                <ChevronDown size={20} className="text-primary-foreground" />
              </Button>
            </div>

            <div className="pt-4 pb-8">
              <Button
                variant="default"
                type="submit"
                className="w-full font-bold text-xl py-7 rounded-full hover:bg-tertiary hover:text-primary active:scale-[0.98] transition-all duration-200"
              >
                Submit
              </Button>
            </div>
          </form>
        </main>
      </div>

      <OptionSheet
        isOpen={genderSheetOpen}
        onClose={() => setGenderSheetOpen(false)}
        title="Select Gender"
        options={genderOptions}
        selectedValue={selectedGender}
        onSelect={(value) => setSelectedGender(value)}
      />

      <OptionSheet
        isOpen={stateSheetOpen}
        onClose={() => setStateSheetOpen(false)}
        title="Select State"
        options={stateOptions}
        selectedValue={selectedState}
        onSelect={(value) => setSelectedState(value)}
      />

      <OptionSheet
        isOpen={districtSheetOpen}
        onClose={() => setDistrictSheetOpen(false)}
        title="Select District"
        options={districtOptions}
        selectedValue={selectedDistrict}
        onSelect={(value) => setSelectedDistrict(value)}
      />

      <OptionSheet
        isOpen={incomeSheetOpen}
        onClose={() => setIncomeSheetOpen(false)}
        title="Select Income Range"
        options={incomeOptions}
        selectedValue={selectedIncome}
        onSelect={(value) => setSelectedIncome(value)}
      />
    </div>
  );
}

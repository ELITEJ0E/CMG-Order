"use client";

import React, { useState, useEffect, useMemo, useContext } from "react";
import { X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { useRouter } from "next/navigation";
import { ThemeContext } from "@/app/context/ThemeContext";
import { useAppContext } from "@/app/context/AppContext";

type ComboMealResponse = {
  productId: string;
  productName: string;
  productGroupId: number;
  productGroupName: string;
  optionName: string;
  optionSubName: string;
  meals: {
    mealId: string;
    mealName: string;
    mealCategory: string;
    mealPrice: number;
  }[];
};

interface MealOptionSheetProps {
  isOpen: boolean;
  onClose: () => void;
  item: {
    id: string;
    name: string;
    price: number;
    image?: string;
  };
  comboMeals?: ComboMealResponse[] | null;
}

interface MealOption {
  id: string;
  name: string;
  price: number;
  image?: string;
}

const MealCard = ({
  option,
  isSelected,
  onSelect,
}: {
  option: MealOption;
  isSelected: boolean;
  onSelect: () => void;
}) => (
  <button
    onClick={onSelect}
    className={cn(
      "group relative flex items-center gap-2 rounded-2xl border-2 p-2 transition-all duration-200 text-left w-full",
      "hover:shadow-md active:scale-95",
      "md:gap-2 gap-1.5", // Smaller gap on mobile
      isSelected
        ? "border-tertiary bg-tertiary/5"
        : "border-gray-200 bg-primary hover:border-gray-300",
    )}
  >
    {isSelected && (
      <div className="absolute top-1 right-1 w-5 h-5 bg-tertiary rounded-full flex items-center justify-center z-10">
        <svg
          className="w-3 h-3 text-primary"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
        >
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={3}
            d="M5 13l4 4L19 7"
          />
        </svg>
      </div>
    )}

    <div className="h-14 md:w-11 md:h-14 w-9 rounded-xl overflow-hidden bg-gray-50 flex-shrink-0">
      <img
        src={option.image}
        alt={option.name}
        className="w-full h-full object-contain"
      />
    </div>

    <div className="flex-1 min-w-0">
      <h4 className="font-medium text-primary-foreground text-xs md:text-sm leading-tight line-clamp-2">
        {option.name}
      </h4>

      {/* Price badge - smaller on mobile */}
      <span className="text-[10px] md:text-[10px] font-medium text-primary bg-tertiary rounded-full px-1 md:px-1.5 py-0.5 inline-block mt-0.5 md:mt-0 whitespace-nowrap">
        ADD ONLY + RM {(option.price ?? 0).toFixed(2)}
      </span>
    </div>
  </button>
);

export const MealOptionSheet: React.FC<MealOptionSheetProps> = ({
  isOpen,
  onClose,
  item,
  comboMeals,
}) => {
  const router = useRouter();
  const theme = useContext(ThemeContext);
  const {
    setComboMealsDataCache,
    setPendingMenuMode,
    setPendingSelectedComboMeal,
  } = useAppContext();
  const [isMounted, setIsMounted] = useState(false);
  const [isVisible, setIsVisible] = useState(false);
  const [selectedMeal, setSelectedMeal] = useState<string | null>(null);

  const dynamicMealOptions: MealOption[] = useMemo(() => {
    if (!comboMeals || comboMeals.length === 0) return [];

    return comboMeals.flatMap((combo) =>
      combo.meals.map((meal) => ({
        id: meal.mealId,
        name: meal.mealName,
        price: meal.mealPrice,
        image: theme?.data?.pointIcon,
      })),
    );
  }, [comboMeals, theme?.data?.pointIcon]);

  const getSelectedMealCombo = (mealName: string) => {
    if (!comboMeals) return null;
    for (const combo of comboMeals) {
      const meal = combo.meals.find((m) => m.mealName === mealName);
      if (meal) return { combo, meal };
    }
    return null;
  };

  useEffect(() => {
    if (!isOpen) return;
    const handlePopState = () => onClose();
    window.history.pushState({ MealOptionSheet: true }, "");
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

  useEffect(() => {
    if (selectedMeal) {
      const selectedCombo = getSelectedMealCombo(selectedMeal);

      if (selectedCombo) {
        setPendingMenuMode("meal");
        sessionStorage.setItem("selectedMenuItem", JSON.stringify(item));
        setPendingSelectedComboMeal(selectedCombo);

        onClose();
        router.replace(`/menudetail?item=${item.id}`);
      }
    }
  }, [selectedMeal, item, router, onClose]);

  const handleSelectAlaCarte = () => {
    setPendingMenuMode("ala-carte");
    sessionStorage.setItem("selectedMenuItem", JSON.stringify(item));
    onClose();
    router.replace(`/menudetail?item=${item.id}`);
  };

  useEffect(() => {
    if (isOpen) {
      setComboMealsDataCache(
        comboMeals && comboMeals.length > 0 ? comboMeals : null,
      );
    }
  }, [isOpen, comboMeals, setComboMealsDataCache]);

  if (!isMounted) return null;

  return (
    <div className="fixed inset-0 z-[60] flex items-end justify-center pointer-events-none">
      <div
        className={`fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity duration-500 ease-out pointer-events-auto ${
          isVisible ? "opacity-100" : "opacity-0"
        }`}
        onClick={onClose}
      />

      <div
        className={`w-full max-w-md bg-primary rounded-t-3xl shadow-2xl pointer-events-auto flex flex-col transition-transform duration-500  ${
          isVisible ? "translate-y-0" : "translate-y-full"
        }`}
        style={{
          maxHeight: "85dvh",
          transitionTimingFunction: "cubic-bezier(0.32, 0.72, 0, 1)",
        }}
      >
        <div className="flex min-h-0 flex-1 flex-col overflow-hidden px-4 py-5 pb-4">
          <div className="flex items-center justify-center mb-3">
            <h3 className="text-2xl font-bold text-primary-foreground">
              Make it a meal?
            </h3>
          </div>

          <div className="flex-1 overflow-y-auto scrollbar-hide">
            {dynamicMealOptions.length > 0 && (
              <div className="grid grid-cols-2 gap-2">
                {dynamicMealOptions.map((option) => (
                  <MealCard
                    key={option.id}
                    option={option}
                    isSelected={selectedMeal === option.name}
                    onSelect={() => setSelectedMeal(option.name)}
                  />
                ))}
              </div>
            )}

            <div className="flex items-center gap-3 my-4">
              <div className="flex-1 h-px bg-gray-300" />
              <span className="text-base font-normal text-primary-foreground">
                Or
              </span>
              <div className="flex-1 h-px bg-gray-300" />
            </div>

            <Button
              onClick={handleSelectAlaCarte}
              className="text-base font-medium w-full py-6 rounded-full bg-secondary/20 hover:bg-secondary/40 flex items-center justify-center gap-4"
            >
              Ala Carte
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};
